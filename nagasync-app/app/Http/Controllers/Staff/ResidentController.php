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
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;

class ResidentController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || $actor->barangay_id, 403);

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
        // copy when a resident asks at the barangay hall. Limited by ReviewAccess to what this
        // staff member may handle, and capped per resident to the 10 most recent.
        $issued = ReviewAccess::scopeQueue($actor, DocumentRequest::query())
            ->whereIn('user_id', $residents->getCollection()->pluck('id'))
            ->where('status', 'released')
            ->latest('released_at')
            ->get()
            ->reject(fn ($d) => $d->isCityLevel()) // City Hall documents have no PDF certificate (in-person pickup)
            ->groupBy('user_id');

        $residents->through(fn ($u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone,
            'barangay' => $u->barangay?->name,
            'registered' => $u->created_at->toFormattedDateString(),
            'verified' => $u->resident_verified_at !== null,
            'verified_at' => $u->resident_verified_at?->toFormattedDateString(),
            'verified_by' => $u->verifier?->name,
            'documents' => ($issued[$u->id] ?? collect())->take(10)->map(fn ($d) => [
                'id' => $d->id,
                'document_type' => $d->document_type,
                'tracking_number' => $d->tracking_number,
                'released' => $d->released_at?->toFormattedDateString(),
            ])->values(),
        ]);

        return Inertia::render('Staff/Residents/Index', [
            'residents' => $residents,
            'filters'   => ['q' => $term, 'status' => $status],
            'counts'    => $counts,
            'barangays' => $actor->role === 'admin' ? Barangay::orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    /**
     * Walk-in kiosk intake: allows barangay staff (in their own barangay) or admins to register
     * and verify a resident who is physically present with ID at the barangay desk.
     */
    public function storeWalkIn(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'admin' || $actor->barangay_id, 403);

        $request->merge([
            'phone' => PhoneNumber::clean($request->input('phone')),
        ]);

        $data = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone'            => ['nullable', 'regex:' . PhoneNumber::REGEX],
            'barangay_id'      => [Rule::requiredIf($actor->role === 'admin'), 'nullable', 'exists:barangays,id'],
            'password'         => ['required', 'confirmed', Rules\Password::defaults()],
            'create_household' => ['nullable', 'boolean'],
            'address_line'     => ['required_if:create_household,1,true', 'nullable', 'string', 'max:255'],
            'purok_zone'       => ['nullable', 'string', 'max:100'],
            'hazard_zone'      => ['nullable', 'string', Rule::in(Household::HAZARD_ZONES)],
            'is_4ps'           => ['nullable', 'boolean'],
        ], [
            'phone.regex' => 'Enter a valid Philippine mobile number, e.g. 0917 123 4567.',
        ]);

        $barangayId = $actor->role === 'admin' ? (int) $data['barangay_id'] : (int) $actor->barangay_id;

        $resident = DB::transaction(function () use ($data, $barangayId, $actor, $request) {
            $resident = new User([
                'name'        => trim($data['name']),
                'email'       => $data['email'],
                'phone'       => PhoneNumber::normalize($data['phone'] ?? null),
                'barangay_id' => $barangayId,
                'password'    => Hash::make($data['password']),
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

            if ($request->boolean('create_household')) {
                $household = new Household([
                    'household_code' => Household::generateCode(),
                    'barangay_id'    => $barangayId,
                    'head_user_id'   => $resident->id,
                    'address_line'   => trim((string) $data['address_line']),
                    'purok_zone'     => filled($data['purok_zone'] ?? null) ? trim($data['purok_zone']) : null,
                    'hazard_zone'    => $data['hazard_zone'] ?? 'none',
                    'is_4ps'         => (bool) ($data['is_4ps'] ?? false),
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

        return back()->with('success', "Walk-in resident {$resident->name} registered and verified.");
    }

    public function update(Request $request, User $resident)
    {
        $actor = $request->user();

        abort_unless($resident->role === 'citizen', 404); // staff can't verify other staff
        abort_unless(
            $actor->role === 'admin'
                || ($actor->barangay_id && (int) $actor->barangay_id === (int) $resident->barangay_id),
            403
        );

        $verify = (bool) $request->validate(['verified' => ['required', 'boolean']])['verified'];

        // Nothing to do (also keeps the original verifier on record)
        if ($verify === ($resident->resident_verified_at !== null)) {
            return back();
        }

        $resident->forceFill([
            'resident_verified_at' => $verify ? now() : null,
            'resident_verified_by' => $verify ? $actor->id : null,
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