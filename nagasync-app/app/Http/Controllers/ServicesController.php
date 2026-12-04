<?php

namespace App\Http\Controllers;

use App\Services\RequestFormData;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The Services page (the mobile bottom bar's "Services" tab). For verified citizens it also carries
 * the document request form, so a request can be started in a popup without leaving the page.
 * The form data comes from the same builder the Documents page uses, so the two always agree.
 */
class ServicesController extends Controller
{
    public function __invoke(Request $request, RequestFormData $form)
    {
        $user = $request->user();

        // Same rule as the `resident.verified` middleware that guards POST /documents:
        // only verified residents can submit, so only they are sent the form.
        $canRequest = $user->role === 'citizen' && $user->resident_verified_at !== null;

        return Inertia::render('Services', [
            'requestForm' => $canRequest ? $form->for($user) : null,
        ]);
    }
}