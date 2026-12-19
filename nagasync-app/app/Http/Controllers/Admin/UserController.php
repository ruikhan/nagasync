<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\DocumentRequest;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public const STAFF_ROLES = ['barangay_staff', 'city_staff', 'treasury', 'mdrrmo'];

    /**
     * Operational dashboard for all created staff and citizen accounts.
     */
    public function index(Request $request): Response
    {
        $term = trim((string) $request->query('q', ''));
        $roleFilter = (string) $request->query('role', ''); // '' | 'staff' | one of User::ROLES

        $allowedFilters = ['staff', ...User::ROLES];
        if ($roleFilter !== '' && ! in_array($roleFilter, $allowedFilters, true)) {
            $roleFilter = '';
        }

        $roleCountsRaw = User::select('role', DB::raw('count(*) as total'))
            ->groupBy('role')
            ->pluck('total', 'role');

        $byRole = collect(User::ROLES)
            ->mapWithKeys(fn ($r) => [$r => (int) ($roleCountsRaw[$r] ?? 0)])
            ->all();

        $staffTotal = collect(self::STAFF_ROLES)->sum(fn ($r) => $byRole[$r] ?? 0);

        $counts = [
            'all'               => (int) array_sum($byRole),
            'staff'             => (int) $staffTotal,
            'unassigned_bgy'    => User::where('role', 'barangay_staff')->whereNull('barangay_id')->count(),
            'citizen_verified'  => User::where('role', 'citizen')->whereNotNull('resident_verified_at')->count(),
            'citizen_unverified'=> User::where('role', 'citizen')->whereNull('resident_verified_at')->count(),
            'byRole'            => $byRole,
        ];

        $like = '%' . addcslashes($term, '%_\\') . '%';

        $users = User::query()
            ->with(['barangay:id,name', 'verifier:id,name'])
            ->when($roleFilter === 'staff', fn ($q) => $q->whereIn('role', self::STAFF_ROLES))
            ->when(in_array($roleFilter, User::ROLES, true), fn ($q) => $q->where('role', $roleFilter))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)))
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'city_staff' THEN 2 WHEN 'barangay_staff' THEN 3 WHEN 'treasury' THEN 4 WHEN 'mdrrmo' THEN 5 ELSE 6 END")
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $ids = $users->getCollection()->pluck('id');

        $processedCounts = $ids->isEmpty()
            ? collect()
            : DocumentRequest::whereIn('processed_by', $ids)
                ->select('processed_by', DB::raw('count(*) as total'))
                ->groupBy('processed_by')
                ->pluck('total', 'processed_by');

        $releasedCounts = $ids->isEmpty()
            ? collect()
            : DocumentRequest::whereIn('released_by', $ids)
                ->select('released_by', DB::raw('count(*) as total'))
                ->groupBy('released_by')
                ->pluck('total', 'released_by');

        $users->through(fn (User $u) => [
            'id'               => $u->id,
            'name'             => $u->name,
            'email'            => $u->email,
            'phone'            => $u->phone,
            'role'             => $u->role,
            'office'           => $u->office,
            'barangay_id'      => $u->barangay_id,
            'barangay'         => $u->barangay?->name,
            'email_verified'   => $u->email_verified_at !== null,
            'resident_verified'=> $u->resident_verified_at !== null,
            'verified_at'      => $u->resident_verified_at?->toFormattedDateString(),
            'verified_by'      => $u->verifier?->name,
            'processed_count'  => (int) ($processedCounts[$u->id] ?? 0),
            'released_count'   => (int) ($releasedCounts[$u->id] ?? 0),
            'created_at'       => $u->created_at?->toFormattedDateString(),
            'created_human'    => $u->created_at?->diffForHumans(),
        ]);

        return Inertia::render('Admin/Users/Index', [
            'users'    => $users,
            'filters'  => ['q' => $term, 'role' => $roleFilter],
            'counts'   => $counts,
            'formData' => [
                'roles'     => User::ROLES,
                'offices'   => DocumentRequest::OFFICES,
                'barangays' => Barangay::orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    /**
     * Create a new user account with any system role from the admin dashboard.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'phone'  => PhoneNumber::clean($request->input('phone')),
            'office' => $request->input('office') ?: null,
        ]);

        $data = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'email'           => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'role'            => ['required', 'string', Rule::in(User::ROLES)],
            'phone'           => ['nullable', 'regex:' . PhoneNumber::REGEX],
            'barangay_id'     => [
                'nullable',
                Rule::requiredIf(fn () => in_array($request->input('role'), ['citizen', 'barangay_staff'], true)),
                'exists:barangays,id',
            ],
            'office'          => ['nullable', 'string', Rule::in(DocumentRequest::OFFICES)],
            'verify_resident' => ['nullable', 'boolean'],
            'password'        => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'phone.regex'          => 'Enter a valid Philippine mobile number, e.g. 0917 123 4567.',
            'barangay_id.required' => 'Select a barangay for citizen and barangay staff accounts.',
        ]);

        $actor = $request->user();
        $isCitizen = $data['role'] === 'citizen';
        $verifyResident = $isCitizen && $request->boolean('verify_resident');

        $user = new User([
            'name'        => trim($data['name']),
            'email'       => $data['email'],
            'phone'       => PhoneNumber::normalize($data['phone']),
            'barangay_id' => $data['barangay_id'] ?? null,
            'password'    => Hash::make($data['password']),
        ]);

        // Role, office, and verification flags are not mass-assignable
        $user->forceFill([
            'role'                   => $data['role'],
            'office'                 => $data['role'] === 'city_staff' ? ($data['office'] ?? null) : null,
            'email_verified_at'      => now(),
            'resident_verified_at'   => $verifyResident ? now() : null,
            'resident_verified_by'   => $verifyResident ? $actor->id : null,
            'privacy_consent_at'     => now(),
            'privacy_notice_version' => config('nagasync.privacy_notice_version'),
        ])->save();

        AuditLog::create([
            'user_id'        => $actor->id,
            'action'         => 'user_created',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => [
                'role'        => $user->role,
                'office'      => $user->office,
                'barangay_id' => $user->barangay_id,
                'verified'    => $verifyResident,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "Account created for {$user->name} ({$user->role}).");
    }

    /**
     * Update an existing user's role, barangay, office, or citizen verification from the operational dashboard.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $request->merge([
            'office'      => $request->input('office') ?: null,
            'barangay_id' => $request->input('barangay_id') ?: null,
        ]);

        $data = $request->validate([
            'role'            => ['required', 'string', Rule::in(User::ROLES)],
            'barangay_id'     => [
                'nullable',
                Rule::requiredIf(fn () => in_array($request->input('role'), ['citizen', 'barangay_staff'], true)),
                'exists:barangays,id',
            ],
            'office'          => ['nullable', 'string', Rule::in(DocumentRequest::OFFICES)],
            'verify_resident' => ['nullable', 'boolean'],
        ], [
            'barangay_id.required' => 'Select a barangay for citizen and barangay staff accounts.',
        ]);

        $actor = $request->user();

        if ($user->id === $actor->id && $data['role'] !== 'admin') {
            throw ValidationException::withMessages([
                'role' => 'You cannot remove your own administrator role.',
            ]);
        }

        $old = [
            'role'        => $user->role,
            'office'      => $user->office,
            'barangay_id' => $user->barangay_id,
            'verified'    => $user->resident_verified_at !== null,
        ];

        $isCitizen = $data['role'] === 'citizen';
        $nextOffice = $data['role'] === 'city_staff' ? ($data['office'] ?? null) : null;

        $fill = [
            'role'        => $data['role'],
            'barangay_id' => $data['barangay_id'] ?? null,
            'office'      => $nextOffice,
        ];

        if ($isCitizen && $request->has('verify_resident')) {
            $verify = $request->boolean('verify_resident');
            if ($verify && $user->resident_verified_at === null) {
                $fill['resident_verified_at'] = now();
                $fill['resident_verified_by'] = $actor->id;
            } elseif (! $verify && $user->resident_verified_at !== null) {
                $fill['resident_verified_at'] = null;
                $fill['resident_verified_by'] = null;
            }
        } elseif (! $isCitizen) {
            $fill['resident_verified_at'] = null;
            $fill['resident_verified_by'] = null;
        }

        $user->forceFill($fill)->save();

        AuditLog::create([
            'user_id'        => $actor->id,
            'action'         => 'user_updated',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'old_values'     => $old,
            'new_values'     => [
                'role'        => $user->role,
                'office'      => $user->office,
                'barangay_id' => $user->barangay_id,
                'verified'    => $user->resident_verified_at !== null,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "Updated {$user->name} ({$user->role}).");
    }
}
