<?php

namespace App\Http\Controllers;

use App\Models\SectoralRegistration;
use Inertia\Inertia;
use Inertia\Response;

class SectoralVerificationController extends Controller
{
    public function show(SectoralRegistration $sectoralRegistration): Response
    {
        $sectoralRegistration->load('barangay:id,name');

        $expired = $sectoralRegistration->renewal_due_at !== null && $sectoralRegistration->renewal_due_at->isPast();
        $valid = $sectoralRegistration->hasActiveId() && ! $expired;

        return Inertia::render('VerifySectoralId', [
            'valid'          => $valid,
            'expired'        => $expired,
            'status'         => $sectoralRegistration->status,
            'sectorType'     => $sectoralRegistration->sector_type,
            'idNumber'       => $sectoralRegistration->id_number,
            'trackingNumber' => $sectoralRegistration->tracking_number,
            'holder'         => $this->maskName($sectoralRegistration->full_name),
            'barangay'       => $sectoralRegistration->barangay?->name,
            'issuedAt'       => $sectoralRegistration->issued_at?->toFormattedDateString(),
            'renewalDueAt'   => $sectoralRegistration->renewal_due_at?->toFormattedDateString(),
            'pvcStatus'      => $sectoralRegistration->pvc_print_status,
        ]);
    }

    private function maskName(string $name): string
    {
        return collect(explode(' ', trim($name)))
            ->map(fn ($p, $i) => $i === 0 ? $p : mb_substr($p, 0, 1) . '.')
            ->implode(' ');
    }
}
