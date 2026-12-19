<?php

use App\Models\SectoralRegistration;
use App\Notifications\SectoralRenewalReminder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sectoral:send-renewal-reminders', function () {
    $due = SectoralRegistration::with('user')
        ->whereIn('sector_type', ['pwd', 'solo_parent'])
        ->whereIn('status', ['verified_member', 'id_issued', 'payroll_active'])
        ->whereNotNull('renewal_due_at')
        ->whereDate('renewal_due_at', '<=', now()->addDays(30))
        ->where(fn ($q) => $q->whereNull('last_reminder_sent_at')
            ->orWhere('last_reminder_sent_at', '<', now()->subDays(14)))
        ->get();

    $count = 0;
    foreach ($due as $reg) {
        $reg->user?->notify(new SectoralRenewalReminder($reg));
        $reg->forceFill(['last_reminder_sent_at' => now()])->save();
        $count++;
    }

    $this->info("Sent {$count} sectoral ID renewal reminder(s).");
})->purpose('Send SMS renewal reminders for Solo Parent and PWD IDs expiring within 30 days');

Schedule::command('nagasync:prune')->dailyAt('03:00');
Schedule::command('sectoral:send-renewal-reminders')->dailyAt('08:00');
