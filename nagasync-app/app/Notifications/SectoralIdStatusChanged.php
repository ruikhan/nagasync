<?php

namespace App\Notifications;

use App\Models\SectoralRegistration;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class SectoralIdStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SectoralRegistration $registration)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        $r = $this->registration;
        $sector = strtoupper(str_replace('_', ' ', $r->sector_type));
        $ref = "{$sector} ({$r->tracking_number})";

        return match ($r->status) {
            'brgy_confirmed'  => "NagaSync: Your {$ref} residency and household check was confirmed by your barangay.",
            'verified_member' => "NagaSync: Your {$ref} is validated! Assigned ID No: {$r->id_number}. Queued for QR & PVC ID issuance.",
            'id_issued'       => "NagaSync: Your QR Digital {$sector} ID ({$r->id_number}) is now ACTIVE in NagaSync. PVC status: {$r->pvc_print_status}.",
            'payroll_active'  => "NagaSync: Your {$ref} ({$r->id_number}) has been synced into the active quarterly social pension payroll.",
            'rejected'        => "NagaSync: Your {$ref} application was not approved. Reason: " . ($r->remarks ?: 'see portal') . '.',
            default           => "NagaSync: Your {$ref} status is now {$r->status}.",
        };
    }
}
