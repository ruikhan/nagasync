<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\User;
use App\Services\ResidentDocumentStorage;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register', [
            'barangays'     => Barangay::orderBy('name')->get(['id', 'name']),
            'civilStatuses' => User::CIVIL_STATUSES,
            'validIdTypes'  => User::VALID_ID_TYPES,
        ]);
    }

    public function store(Request $request, ResidentDocumentStorage $storage): RedirectResponse
    {
        // Accept "0917 123 4567", "0917-123-4567", "+63 917 123 4567", ...
        $request->merge(['phone' => PhoneNumber::clean($request->input('phone'))]);

        $data = $request->validate([
            'name'               => ['required', 'string', 'max:255'],
            'email'              => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone'              => ['required', 'regex:' . PhoneNumber::REGEX],
            'barangay_id'        => ['required', 'exists:barangays,id'],
            'birth_date'         => ['required', 'date', 'before_or_equal:today'],
            'civil_status'       => ['required', Rule::in(User::CIVIL_STATUSES)],
            'address'            => ['required', 'string', 'max:255'],
            'years_of_residency' => ['required', 'integer', 'min:0', 'max:120'],
            'household_members'  => ['nullable', 'integer', 'min:1', 'max:50'],
            'monthly_income'     => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'occupation'         => ['nullable', 'string', 'max:120'],
            'valid_id_type'      => ['required', Rule::in(User::VALID_ID_TYPES)],
            'valid_id'           => ['required', ...ResidentDocumentStorage::FILE_RULES],
            'id_photo'           => ['nullable', ...ResidentDocumentStorage::PHOTO_RULES],
            'privacy_consent'    => ['accepted'],
            'password'           => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'phone.regex'              => 'Enter a valid mobile number (e.g. 917 123 4567 for PH +63).',
            'privacy_consent.accepted' => 'You must accept the privacy notice to register.',
            'valid_id.required'        => 'Please attach a clear photo or PDF of your valid ID.',
        ]);

        $storedPaths = [];

        try {
            $user = DB::transaction(function () use ($data, $request, $storage, &$storedPaths) {
                $user = new User([
                    'name'               => trim($data['name']),
                    'email'              => $data['email'],
                    'phone'              => PhoneNumber::normalize($data['phone']),
                    'barangay_id'        => $data['barangay_id'],
                    'birth_date'         => $data['birth_date'],
                    'civil_status'       => $data['civil_status'],
                    'address'            => trim($data['address']),
                    'years_of_residency' => (int) $data['years_of_residency'],
                    'household_members'  => isset($data['household_members']) && $data['household_members'] !== '' ? (int) $data['household_members'] : null,
                    'monthly_income'     => isset($data['monthly_income']) && $data['monthly_income'] !== '' ? $data['monthly_income'] : null,
                    'occupation'         => filled($data['occupation'] ?? null) ? trim($data['occupation']) : null,
                    'valid_id_type'      => $data['valid_id_type'],
                    'password'           => Hash::make($data['password']),
                ]);

                // Server-controlled fields are not mass-assignable
                $user->forceFill([
                    'privacy_consent_at'     => now(),
                    'privacy_notice_version' => config('nagasync.privacy_notice_version'),
                ])->save();

                $storedPaths[] = $storage->storeValidId($user, $request->file('valid_id'), $data['valid_id_type']);

                if ($request->hasFile('id_photo')) {
                    $storedPaths[] = $storage->storeIdPhoto($user, $request->file('id_photo'));
                }

                return $user;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPaths);
            throw $e;
        }

        event(new Registered($user));
        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
