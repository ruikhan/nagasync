<?php

namespace App\Http\Controllers;

use App\Models\AssistanceApplication;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceVerificationController extends Controller
{
    public function show(AssistanceApplication $assistanceApplication): Response
    {
        $assistanceApplication->load(['program:id,name,agency,module', 'barangay:id,name']);

        $valid = $assistanceApplication->isApprovedForRelease() || $assistanceApplication->isReleased();

        return Inertia::render('VerifyAssistance', [
            'valid'            => $valid,
            'released'         => $assistanceApplication->isReleased(),
            'status'           => $assistanceApplication->status,
            'trackingNumber'   => $assistanceApplication->tracking_number,
            'disbursementRef'  => $assistanceApplication->disbursement_ref,
            'programName'      => $assistanceApplication->program?->name,
            'agency'           => $assistanceApplication->program?->agency,
            'payoutMode'       => $assistanceApplication->payout_mode,
            'partnerFacility'  => $assistanceApplication->partner_facility,
            'grantAmount'      => $valid && $assistanceApplication->grant_amount !== null ? (float) $assistanceApplication->grant_amount : null,
            'beneficiary'      => $this->maskName($assistanceApplication->beneficiary_name),
            'barangay'         => $assistanceApplication->barangay?->name,
            'approvedAt'       => $assistanceApplication->approved_at?->toFormattedDateString(),
            'disbursedAt'      => $assistanceApplication->disbursed_at?->toFormattedDateString(),
        ]);
    }

    private function maskName(string $name): string
    {
        return collect(explode(' ', trim($name)))
            ->map(fn ($p, $i) => $i === 0 ? $p : mb_substr($p, 0, 1) . '.')
            ->implode(' ');
    }
}
