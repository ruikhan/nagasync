<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Barangay;
use App\Models\User;
use App\Services\DocumentProfileResolver;
use App\Services\ResidentDocumentStorage;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, DocumentProfileResolver $resolver): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status'          => session('status'),
            'barangays'       => Barangay::orderBy('name')->get(['id', 'name']),
            'civilStatuses'   => User::CIVIL_STATUSES,
            'validIdTypes'    => User::VALID_ID_TYPES,
            'residentProfile' => $resolver->residentSummary($request->user(), true),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(
        ProfileUpdateRequest $request,
        ResidentDocumentStorage $storage
    ): RedirectResponse {
        $user = $request->user();
        $validated = $request->validated();

        $attributes = Arr::except($validated, ['valid_id', 'id_photo']);
        if (array_key_exists('phone', $attributes)) {
            $attributes['phone'] = PhoneNumber::normalize($attributes['phone']);
        }

        $user->fill($attributes);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $hasNewId = $request->hasFile('valid_id');
        $identityChanged = $user->isDirty(['name', 'barangay_id', 'birth_date', 'address']) || $hasNewId;

        if ($user->role === 'citizen' && $user->resident_verified_at !== null && $identityChanged) {
            $user->forceFill([
                'resident_verified_at'       => null,
                'resident_verified_by'       => null,
                'resident_rejection_remarks' => null,
            ]);
        } elseif ($hasNewId) {
            $user->forceFill(['resident_rejection_remarks' => null]);
        }

        $user->save();

        if ($hasNewId) {
            $storage->storeValidId($user, $request->file('valid_id'), $validated['valid_id_type'] ?? null);
        }

        if ($request->hasFile('id_photo')) {
            $storage->storeIdPhoto($user, $request->file('id_photo'));
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
