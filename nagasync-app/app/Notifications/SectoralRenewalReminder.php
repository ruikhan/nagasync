<?php

namespace App\Notifications;

use App\Models\SectoralRegistration;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class SectoralRenewalReminder extends Notification implements ShouldQueue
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
        $due = $r->renewal_due_at?->toFormattedDateString() ?? 'soon';

        return "NagaSync Reminder: Your {$sector} ID ({$r->id_number}) is due for renewal on {$due}. Visit your barangay or OSCA/PDAO/CSWDO desk to renew.";
    }
}
