<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\DepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || ($actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'households')), 403);

        $term = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', ''); // '' | verified | unverified | 4ps | hazard

        $scoped = fn () => Household::query()
            ->when($actor->role !== 'admin', fn ($q) => $q->where('barangay_id', $actor->barangay_id));

        $counts = [
            'all'        => $scoped()->count(),
            'verified'   => $scoped()->whereNotNull('verified_at')->count(),
            'unverified' => $scoped()->whereNull('verified_at')->count(),
            'four_ps'    => $scoped()->where('is_4ps', true)->count(),
            'hazard'     => $scoped()->where('hazard_zone', '!=', 'none')->count(),
        ];

        $like = '%' . addcslashes($term, '%_\\') . '%';

        $households = $scoped()
            ->with(['barangay:id,name', 'head:id,name,email,phone', 'verifier:id,name', 'members.user:id,name,email'])
            ->when($filter === 'verified', fn ($q) => $q->whereNotNull('verified_at'))
            ->when($filter === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->when($filter === '4ps', fn ($q) => $q->where('is_4ps', true))
            ->when($filter === 'hazard', fn ($q) => $q->where('hazard_zone', '!=', 'none'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('household_code', 'like', $like)
                ->orWhere('address_line', 'like', $like)
                ->orWhere('purok_zone', 'like', $like)
                ->orWhereHas('head', fn ($u) => $u->where('name', 'like', $like))
                ->orWhereHas('members', fn ($m) => $m
                    ->where('full_name', 'like', $like)
                    ->orWhere('student_lrn', 'like', $like))))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $households->through(fn (Household $h) => [
            'id'             => $h->id,
            'household_code' => $h->household_code,
            'barangay_id'    => $h->barangay_id,
            'barangay'       => $h->barangay?->name,
            'head_user_id'   => $h->head_user_id,
            'head_name'      => $h->head?->name ?? $h->members->firstWhere('relationship', 'head')?->full_name,
            'address_line'   => $h->address_line,
            'purok_zone'     => $h->purok_zone,
            'hazard_zone'    => $h->hazard_zone,
            'is_4ps'         => $h->is_4ps,
            'monthly_income' => $h->monthly_income,
            'notes'          => $h->notes,
            'verified'       => $h->verified_at !== null,
            'verified_at'    => $h->verified_at?->toFormattedDateString(),
            'verified_by'    => $h->verifier?->name,
            'members_count'  => $h->members->count(),
            'members'        => $h->members->map(fn (HouseholdMember $m) => [
                'id'           => $m->id,
                'user_id'      => $m->user_id,
                'full_name'    => $m->full_name,
                'relationship' => $m->relationship,
                'birth_date'   => $m->birth_date?->toDateString(),
                'student_lrn'  => $m->student_lrn,
                'sector_flags' => $m->sector_flags ?? [],
            ])->values(),
        ]);

        $residents = User::where('role', 'citizen')
            ->when($actor->role !== 'admin', fn ($q) => $q->where('barangay_id', $actor->barangay_id))
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'barangay_id']);

        return Inertia::render('Staff/Households/Index', [
            'households'    => $households,
            'filters'       => ['q' => $term, 'filter' => $filter],
            'counts'        => $counts,
            'residents'     => $residents,
            'barangays'     => $actor->role === 'admin' ? Barangay::orderBy('name')->get(['id', 'name']) : [],
            'hazardZones'   => Household::HAZARD_ZONES,
            'relationships' => HouseholdMember::RELATIONSHIPS,
            'sectorFlags'   => HouseholdMember::SECTOR_FLAGS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || ($actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'households')), 403);

        $data = $request->validate([
            'barangay_id'      => [Rule::requiredIf($actor->role === 'admin'), 'nullable', 'exists:barangays,id'],
            'head_user_id'     => ['nullable', 'exists:users,id'],
            'head_name'        => ['nullable', 'string', 'max:255'],
            'address_line'     => ['required', 'string', 'max:255'],
            'purok_zone'       => ['nullable', 'string', 'max:100'],
            'hazard_zone'      => ['required', 'string', Rule::in(Household::HAZARD_ZONES)],
            'is_4ps'           => ['nullable', 'boolean'],
            'monthly_income'   => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'notes'            => ['nullable', 'string', 'max:1000'],
            'verify_household' => ['nullable', 'boolean'],
        ]);

        $barangayId = $actor->role === 'admin' ? (int) $data['barangay_id'] : (int) $actor->barangay_id;
        $head = null;

        if (! empty($data['head_user_id'])) {
            $head = User::whereKey($data['head_user_id'])->where('role', 'citizen')->first();
            if (! $head || (int) $head->barangay_id !== $barangayId) {
                throw ValidationException::withMessages([
                    'head_user_id' => 'The household head must be a citizen registered in the same barangay.',
                ]);
            }
        } elseif (blank($data['head_name'] ?? null)) {
            throw ValidationException::withMessages([
                'head_name' => 'Select a registered citizen or enter the household head name.',
            ]);
        }

        $verify = $request->boolean('verify_household', true);

        $household = DB::transaction(function () use ($data, $barangayId, $head, $verify, $actor) {
            $household = new Household([
                'household_code' => Household::generateCode(),
                'barangay_id'    => $barangayId,
                'head_user_id'   => $head?->id,
                'address_line'   => trim($data['address_line']),
                'purok_zone'     => filled($data['purok_zone'] ?? null) ? trim($data['purok_zone']) : null,
                'hazard_zone'    => $data['hazard_zone'],
                'is_4ps'         => (bool) ($data['is_4ps'] ?? false),
                'monthly_income' => $data['monthly_income'] ?? null,
                'notes'          => $data['notes'] ?? null,
            ]);

            $household->forceFill([
                'verified_at' => $verify ? now() : null,
                'verified_by' => $verify ? $actor->id : null,
            ])->save();

            HouseholdMember::create([
                'household_id' => $household->id,
                'user_id'      => $head?->id,
                'full_name'    => $head ? $head->name : trim((string) $data['head_name']),
                'relationship' => 'head',
            ]);

            return $household;
        });

        return back()->with('success', "Household {$household->household_code} registered.");
    }

    public function update(Request $request, Household $household): RedirectResponse
    {
        $this->authorizeHousehold($request->user(), $household);

        $data = $request->validate([
            'address_line'   => ['required', 'string', 'max:255'],
            'purok_zone'     => ['nullable', 'string', 'max:100'],
            'hazard_zone'    => ['required', 'string', Rule::in(Household::HAZARD_ZONES)],
            'is_4ps'         => ['required', 'boolean'],
            'monthly_income' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'notes'          => ['nullable', 'string', 'max:1000'],
            'verified'       => ['nullable', 'boolean'],
        ]);

        $fill = [
            'address_line'   => trim($data['address_line']),
            'purok_zone'     => filled($data['purok_zone'] ?? null) ? trim($data['purok_zone']) : null,
            'hazard_zone'    => $data['hazard_zone'],
            'is_4ps'         => (bool) $data['is_4ps'],
            'monthly_income' => $data['monthly_income'] ?? null,
            'notes'          => $data['notes'] ?? null,
        ];

        if ($request->has('verified')) {
            $verify = $request->boolean('verified');
            if ($verify && $household->verified_at === null) {
                $fill['verified_at'] = now();
                $fill['verified_by'] = $request->user()->id;
            } elseif (! $verify && $household->verified_at !== null) {
                $fill['verified_at'] = null;
                $fill['verified_by'] = null;
            }
        }

        $household->forceFill($fill)->save();

        return back()->with('success', "Household {$household->household_code} updated.");
    }

    public function storeMember(Request $request, Household $household): RedirectResponse
    {
        $this->authorizeHousehold($request->user(), $household);

        $data = $request->validate([
            'user_id'        => ['nullable', 'exists:users,id'],
            'full_name'      => ['required_without:user_id', 'nullable', 'string', 'max:255'],
            'relationship'   => ['required', 'string', Rule::in(HouseholdMember::RELATIONSHIPS)],
            'birth_date'     => ['nullable', 'date', 'before_or_equal:today'],
            'student_lrn'    => ['nullable', 'string', 'max:20'],
            'sector_flags'   => ['nullable', 'array'],
            'sector_flags.*' => ['string', Rule::in(HouseholdMember::SECTOR_FLAGS)],
        ]);

        $linkedUser = null;
        if (! empty($data['user_id'])) {
            $linkedUser = User::whereKey($data['user_id'])->where('role', 'citizen')->first();
            if (! $linkedUser || (int) $linkedUser->barangay_id !== (int) $household->barangay_id) {
                throw ValidationException::withMessages([
                    'user_id' => 'Linked resident must belong to this household\'s barangay.',
                ]);
            }
        }

        HouseholdMember::create([
            'household_id' => $household->id,
            'user_id'      => $linkedUser?->id,
            'full_name'    => $linkedUser ? $linkedUser->name : trim((string) $data['full_name']),
            'relationship' => $data['relationship'],
            'birth_date'   => $data['birth_date'] ?? null,
            'student_lrn'  => filled($data['student_lrn'] ?? null) ? trim($data['student_lrn']) : null,
            'sector_flags' => array_values(array_unique($data['sector_flags'] ?? [])),
        ]);

        AuditLog::create([
            'user_id'        => $request->user()->id,
            'action'         => 'household_member_added',
            'auditable_type' => Household::class,
            'auditable_id'   => $household->id,
            'new_values'     => ['full_name' => $linkedUser?->name ?? $data['full_name'], 'relationship' => $data['relationship']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', 'Household member added.');
    }

    public function destroyMember(Request $request, Household $household, HouseholdMember $member): RedirectResponse
    {
        $this->authorizeHousehold($request->user(), $household);
        abort_unless($member->household_id === $household->id, 404);

        $member->delete();

        return back()->with('success', 'Household member removed.');
    }

    private function authorizeHousehold(User $actor, Household $household): void
    {
        abort_unless(
            $actor->role === 'admin'
                || ($actor->barangay_id && (int) $actor->barangay_id === (int) $household->barangay_id && DepartmentAccess::barangayAllowed($actor, 'households')),
            403
        );
    }
}
