<?php

namespace App\Notifications;

use App\Models\AssistanceApplication;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class AssistanceStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public AssistanceApplication $application)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        $a = $this->application;
        $ref = "{$a->tracking_number} ({$a->beneficiary_name})";
        $amt = $a->grant_amount !== null ? 'PHP ' . number_format((float) $a->grant_amount, 2) : 'approved grant';

        return match ($a->status) {
            'eligibility_approved'           => "NagaSync: Your educational assistance eligibility ({$ref}) is APPROVED. Open Assistance & Aid in the portal to upload your requirements.",
            'brgy_endorsed', 'brgy_verified' => "NagaSync: Assistance request {$ref} has been endorsed by your barangay to CSWDO.",
            'assessed', 'case_assessed'      => "NagaSync: Assistance request {$ref} has completed CSWDO intake ({$amt}) and is queued for budget approval.",
            'approved'                       => "NagaSync: Educational aid {$ref} for {$amt} is APPROVED. Show your QR claim pass ({$a->disbursement_ref}) at City Treasury.",
            'approved_gl_cash'               => $a->payout_mode === 'guarantee_letter'
                ? "NagaSync: AICS Guarantee Letter {$ref} ({$amt}) for {$a->partner_facility} is APPROVED. Present QR ref {$a->disbursement_ref}."
                : "NagaSync: AICS cash aid {$ref} ({$amt}) is APPROVED. Show your QR claim pass ({$a->disbursement_ref}) at City Treasury.",
            'disbursed', 'released'          => "NagaSync: Assistance {$ref} ({$amt}) has been released/disbursed (Ref: {$a->disbursement_ref}).",
            'rejected'                       => "NagaSync: Assistance request {$ref} was not approved. Reason: " . ($a->remarks ?: 'see portal') . '.',
            default                          => "NagaSync: Assistance request {$ref} is now {$a->status}.",
        };
    }
}
