<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviewAccess;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\DocumentRequest;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\DepartmentAccess;
use App\Services\DocumentProfileResolver;
use App\Services\ResidentDocumentStorage;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;

class ResidentController extends Controller
{
    public function index(Request $request, DocumentProfileResolver $resolver)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || ($actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'residents')), 403);

        $term = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', ''); // unverified | verified | '' (all)

        // Everything this staff member may see: admin all residents, barangay staff their own barangay
        $scoped = fn () => User::where('role', 'citizen')
            ->when($actor->role !== 'admin', fn ($q) => $q->where('barangay_id', $actor->barangay_id));

        $counts = [
            'all'        => $scoped()->count(),
            'unverified' => $scoped()->whereNull('resident_verified_at')->count(),
            'verified'   => $scoped()->whereNotNull('resident_verified_at')->count(),
        ];

        $like = '%' . addcslashes($term, '%_\\') . '%';

        $residents = $scoped()
            ->with(['barangay:id,name', 'verifier:id,name'])
            ->when($status === 'unverified', fn ($q) => $q->whereNull('resident_verified_at'))
            ->when($status === 'verified', fn ($q) => $q->whereNotNull('resident_verified_at'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)))
            ->orderByRaw('resident_verified_at is not null') // unverified first
            ->latest()
            ->paginate(25)
            ->withQueryString();

        // Documents already issued (released) to the residents on this page, so staff can print a
        // copy when a resident asks at the barangay hall.
        $issued = ReviewAccess::scopeQueue($actor, DocumentRequest::query())
            ->whereIn('user_id', $residents->getCollection()->pluck('id'))
            ->where('status', 'released')
            ->latest('released_at')
            ->get()
            ->reject(fn ($d) => $d->isCityLevel()) // City Hall documents have no PDF certificate (in-person pickup)
            ->groupBy('user_id');

        $residents->through(fn ($u) => $resolver->residentSummary($u, true) + [
            'documents' => ($issued[$u->id] ?? collect())->take(10)->map(fn ($d) => [
                'id'              => $d->id,
                'document_type'   => $d->document_type,
                'tracking_number' => $d->tracking_number,
                'released'        => $d->released_at?->toFormattedDateString(),
            ])->values(),
        ]);

        return Inertia::render('Staff/Residents/Index', [
            'residents'     => $residents,
            'filters'       => ['q' => $term, 'status' => $status],
            'counts'        => $counts,
            'barangays'     => $actor->role === 'admin' ? Barangay::orderBy('name')->get(['id', 'name']) : [],
            'civilStatuses' => User::CIVIL_STATUSES,
            'validIdTypes'  => User::VALID_ID_TYPES,
        ]);
    }

    /**
     * Walk-in kiosk intake: allows barangay staff (in their own barangay) or admins to register
     * and verify a resident who is physically present with ID at the barangay desk.
     */
    public function storeWalkIn(Request $request, ResidentDocumentStorage $storage): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || ($actor->barangay_id && DepartmentAccess::barangayAllowed($actor, 'residents')), 403);

        $request->merge([
            'phone' => PhoneNumber::clean($request->input('phone')),
        ]);

        $data = $request->validate([
            'name'               => ['required', 'string', 'max:255'],
            'email'              => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone'              => ['nullable', 'regex:' . PhoneNumber::REGEX],
            'barangay_id'        => [Rule::requiredIf($actor->role === 'admin'), 'nullable', 'exists:barangays,id'],
            'password'           => ['required', 'confirmed', Rules\Password::defaults()],
            'birth_date'         => ['nullable', 'date', 'before_or_equal:today'],
            'civil_status'       => ['nullable', Rule::in(User::CIVIL_STATUSES)],
            'address'            => ['nullable', 'string', 'max:255'],
            'years_of_residency' => ['nullable', 'integer', 'min:0', 'max:120'],
            'household_members'  => ['nullable', 'integer', 'min:1', 'max:50'],
            'monthly_income'     => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'valid_id_type'      => ['nullable', Rule::in(User::VALID_ID_TYPES)],
            'valid_id'           => ['nullable', ...ResidentDocumentStorage::FILE_RULES],
            'create_household'   => ['nullable', 'boolean'],
            'address_line'       => ['required_if:create_household,1,true', 'nullable', 'string', 'max:255'],
            'purok_zone'         => ['nullable', 'string', 'max:100'],
            'hazard_zone'        => ['nullable', 'string', Rule::in(Household::HAZARD_ZONES)],
            'is_4ps'             => ['nullable', 'boolean'],
        ], [
            'phone.regex' => 'Enter a valid Philippine mobile number, e.g. 0917 123 4567.',
        ]);

        $barangayId = $actor->role === 'admin' ? (int) $data['barangay_id'] : (int) $actor->barangay_id;
        $storedPaths = [];

        try {
            $resident = DB::transaction(function () use ($data, $barangayId, $actor, $request, $storage, &$storedPaths) {
                $address = filled($data['address'] ?? null)
                    ? trim((string) $data['address'])
                    : (filled($data['address_line'] ?? null)
                        ? trim($data['address_line'] . (filled($data['purok_zone'] ?? null) ? ", {$data['purok_zone']}" : ''))
                        : null);

                $resident = new User([
                    'name'               => trim($data['name']),
                    'email'              => $data['email'],
                    'phone'              => PhoneNumber::normalize($data['phone'] ?? null),
                    'barangay_id'        => $barangayId,
                    'birth_date'         => $data['birth_date'] ?? null,
                    'civil_status'       => $data['civil_status'] ?? null,
                    'address'            => $address,
                    'years_of_residency' => isset($data['years_of_residency']) && $data['years_of_residency'] !== '' ? (int) $data['years_of_residency'] : null,
                    'household_members'  => isset($data['household_members']) && $data['household_members'] !== '' ? (int) $data['household_members'] : null,
                    'monthly_income'     => isset($data['monthly_income']) && $data['monthly_income'] !== '' ? $data['monthly_income'] : null,
                    'valid_id_type'      => $data['valid_id_type'] ?? null,
                    'password'           => Hash::make($data['password']),
                ]);

                // Walk-in intake always creates a verified citizen account, never staff/admin
                $resident->forceFill([
                    'role'                   => 'citizen',
                    'office'                 => null,
                    'email_verified_at'      => now(),
                    'resident_verified_at'   => now(),
                    'resident_verified_by'   => $actor->id,
                    'privacy_consent_at'     => now(),
                    'privacy_notice_version' => config('nagasync.privacy_notice_version'),
                ])->save();

                if ($request->hasFile('valid_id')) {
                    $storedPaths[] = $storage->storeValidId($resident, $request->file('valid_id'), $data['valid_id_type'] ?? null);
                }

                if ($request->boolean('create_household')) {
                    $household = new Household([
                        'household_code' => Household::generateCode(),
                        'barangay_id'    => $barangayId,
                        'head_user_id'   => $resident->id,
                        'address_line'   => trim((string) $data['address_line']),
                        'purok_zone'     => filled($data['purok_zone'] ?? null) ? trim($data['purok_zone']) : null,
                        'hazard_zone'    => $data['hazard_zone'] ?? 'none',
                        'is_4ps'         => (bool) ($data['is_4ps'] ?? false),
                        'monthly_income' => isset($data['monthly_income']) && $data['monthly_income'] !== '' ? (int) round((float) $data['monthly_income']) : null,
                    ]);
                    $household->forceFill([
                        'verified_at' => now(),
                        'verified_by' => $actor->id,
                    ])->save();

                    HouseholdMember::create([
                        'household_id' => $household->id,
                        'user_id'      => $resident->id,
                        'full_name'    => $resident->name,
                        'relationship' => 'head',
                        'birth_date'   => $data['birth_date'] ?? null,
                    ]);
                }

                AuditLog::create([
                    'user_id'        => $actor->id,
                    'action'         => 'walkin_citizen_created',
                    'auditable_type' => User::class,
                    'auditable_id'   => $resident->id,
                    'new_values'     => ['barangay_id' => $barangayId, 'household_created' => $request->boolean('create_household')],
                    'ip_address'     => $request->ip(),
                    'user_agent'     => $request->userAgent(),
                ]);

                return $resident;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPaths);
            throw $e;
        }

        return back()->with('success', "Walk-in resident {$resident->name} registered and verified.");
    }

    public function update(Request $request, User $resident)
    {
        $actor = $request->user();

        abort_unless($resident->role === 'citizen', 404); // staff can't verify other staff
        abort_unless(
            $actor->role === 'admin'
                || ($actor->barangay_id && (int) $actor->barangay_id === (int) $resident->barangay_id && DepartmentAccess::barangayAllowed($actor, 'residents')),
            403
        );

        if ($request->input('action') === 'request_reupload') {
            $data = $request->validate([
                'remarks' => ['required', 'string', 'min:5', 'max:500'],
            ]);

            $resident->forceFill([
                'resident_verified_at'       => null,
                'resident_verified_by'       => null,
                'resident_rejection_remarks' => trim($data['remarks']),
            ])->save();

            AuditLog::create([
                'user_id'        => $actor->id,
                'action'         => 'resident_id_rejected',
                'auditable_type' => User::class,
                'auditable_id'   => $resident->id,
                'new_values'     => ['remarks' => trim($data['remarks'])],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);

            return back()->with('success', 'Resident asked to re-upload a clearer Valid ID.');
        }

        $verify = (bool) $request->validate(['verified' => ['required', 'boolean']])['verified'];

        // Nothing to do (also keeps the original verifier on record)
        if ($verify === ($resident->resident_verified_at !== null)) {
            return back();
        }

        $resident->forceFill([
            'resident_verified_at'       => $verify ? now() : null,
            'resident_verified_by'       => $verify ? $actor->id : null,
            'resident_rejection_remarks' => $verify ? null : $resident->resident_rejection_remarks,
        ])->save();

        AuditLog::create([
            'user_id'        => $actor->id,
            'action'         => $verify ? 'resident_verified' : 'resident_unverified',
            'auditable_type' => User::class,
            'auditable_id'   => $resident->id,
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', $verify ? 'Resident verified.' : 'Verification removed.');
    }
}
