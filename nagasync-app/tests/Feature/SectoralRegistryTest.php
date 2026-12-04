<?php

namespace Tests\Feature;

use App\Models\SectoralPayroll;
use App\Models\SectoralPayrollItem;
use App\Models\SectoralRegistration;
use App\Notifications\SectoralIdStatusChanged;
use App\Notifications\SectoralRenewalReminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SectoralRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_sector_validation_rules_and_duplicate_prevention(): void
    {
        $barangay = $this->barangay('Triangulo');
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);

        // PWD requires disability_type
        $this->actingAs($citizen)->post('/sectoral-id', [
            'sector_type' => 'pwd',
            'full_name'   => 'Juan PWD',
            'birth_date'  => '1990-05-01',
        ])->assertSessionHasErrors('disability_type');

        // Solo parent requires solo_parent_reason
        $this->actingAs($citizen)->post('/sectoral-id', [
            'sector_type' => 'solo_parent',
            'full_name'   => 'Maria Solo',
            'birth_date'  => '1992-07-12',
        ])->assertSessionHasErrors('solo_parent_reason');

        // Valid enrollment succeeds; duplicate same-sector enrollment is blocked
        $this->actingAs($citizen)->post('/sectoral-id', [
            'sector_type'       => 'pwd',
            'full_name'         => 'Juan PWD',
            'birth_date'        => '1990-05-01',
            'disability_type'   => 'Orthopedic',
            'is_indigent'       => true,
            'files'             => [UploadedFile::fake()->image('med-cert.jpg')],
            'attachment_labels' => ['Medical Assessment'],
        ])->assertSessionHasNoErrors();

        $this->actingAs($citizen)->post('/sectoral-id', [
            'sector_type'     => 'pwd',
            'full_name'       => 'Juan PWD',
            'birth_date'      => '1990-05-01',
            'disability_type' => 'Orthopedic',
        ])->assertSessionHasErrors('sector_type');
    }

    public function test_full_five_stage_sectoral_id_and_quarterly_pension_payroll_sync(): void
    {
        Notification::fake();
        $bgyA = $this->barangay('Abella');
        $bgyB = $this->barangay('Sabang');
        $senior = $this->userWithRole('citizen', $bgyA, ['resident_verified_at' => now()]);
        $nonIndigentPwd = $this->userWithRole('citizen', $bgyA, ['resident_verified_at' => now()]);
        $staffA = $this->userWithRole('barangay_staff', $bgyA);
        $staffB = $this->userWithRole('barangay_staff', $bgyB);
        $osca = $this->userWithRole('city_staff', $bgyA, ['office' => 'osca']);
        $pdao = $this->userWithRole('city_staff', $bgyA, ['office' => 'pdao']);
        $treasury = $this->userWithRole('treasury', $bgyA);

        // Stage 1: Indigent Senior enrolls
        $this->actingAs($senior)->post('/sectoral-id', [
            'sector_type' => 'senior',
            'full_name'   => 'Lolo Jose',
            'birth_date'  => '1955-03-10',
            'is_indigent' => true,
        ])->assertSessionHasNoErrors();

        $reg = SectoralRegistration::firstOrFail();
        $this->assertSame('registry_pending', $reg->status);

        // Stage 2: Barangay B cannot confirm; Barangay A confirms living/residency
        $this->actingAs($staffB)->patch("/staff/sectoral/{$reg->id}/confirm-barangay")->assertForbidden();
        $this->actingAs($staffA)->patch("/staff/sectoral/{$reg->id}/confirm-barangay", [
            'dependents_count' => 1,
            'is_indigent'      => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('brgy_confirmed', $reg->fresh()->status);

        // Stage 3: PDAO cannot validate Senior; OSCA validates and assigns OSCA ID
        $this->actingAs($pdao)->patch("/staff/sectoral/{$reg->id}/validate")->assertForbidden();
        $this->actingAs($osca)->patch("/staff/sectoral/{$reg->id}/validate")->assertSessionHasNoErrors();

        $reg->refresh();
        $this->assertSame('verified_member', $reg->status);
        $this->assertStringStartsWith('OSCA-', (string) $reg->id_number);

        // Stage 4: Activate Digital QR ID & Queue PVC Printing
        $this->actingAs($osca)->patch("/staff/sectoral/{$reg->id}/issue", [
            'pvc_print_status' => 'queued',
        ])->assertSessionHasNoErrors();

        $reg->refresh();
        $this->assertSame('id_issued', $reg->status);
        $this->assertSame('queued', $reg->pvc_print_status);

        $this->actingAs($senior)->get(route('sectoral.qr', $reg))->assertOk();
        $this->get($reg->verificationUrl())->assertOk();

        // Non-indigent PWD with issued ID must NOT be pulled into indigent pension payroll
        $pwdReg = SectoralRegistration::create([
            'tracking_number' => SectoralRegistration::generateTrackingNumber(),
            'user_id'         => $nonIndigentPwd->id,
            'barangay_id'     => $bgyA->id,
            'sector_type'     => 'pwd',
            'status'          => 'id_issued',
            'full_name'       => 'Non Indigent PWD',
            'birth_date'      => '1988-01-01',
            'disability_type' => 'Visual',
            'is_indigent'     => false,
            'id_number'       => SectoralRegistration::generateSectoralIdNumber('pwd'),
            'issued_at'       => now(),
        ]);

        // Stage 5: Treasury auto-syncs eligible indigent Senior/PWD into quarterly payroll
        $this->actingAs($treasury)->post('/treasury/payrolls', [
            'quarter'        => '2026-Q4',
            'stipend_amount' => 1500,
        ])->assertSessionHasNoErrors();

        $payroll = SectoralPayroll::firstOrFail();
        $this->assertSame(1, $payroll->items()->count());
        $this->assertSame('payroll_active', $reg->fresh()->status);
        $this->assertSame('id_issued', $pwdReg->fresh()->status);

        // Disburse & export COA payroll CSV
        $item = SectoralPayrollItem::firstOrFail();
        $this->actingAs($treasury)->post("/treasury/payrolls/items/{$item->id}/disburse")->assertSessionHasNoErrors();

        $this->assertSame('disbursed', $item->fresh()->status);
        $this->assertSame('completed', $payroll->fresh()->status);

        $csv = $this->actingAs($treasury)->get("/treasury/payrolls/{$payroll->id}/export");
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        Notification::assertSentTo($senior, SectoralIdStatusChanged::class);
    }

    public function test_solo_parent_renewal_reminder_command_sends_sms_once(): void
    {
        Notification::fake();
        $barangay = $this->barangay('Peñafrancia');
        $soloParent = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);

        $reg = SectoralRegistration::create([
            'tracking_number'    => SectoralRegistration::generateTrackingNumber(),
            'user_id'            => $soloParent->id,
            'barangay_id'        => $barangay->id,
            'sector_type'        => 'solo_parent',
            'status'             => 'id_issued',
            'full_name'          => 'Solo Parent Member',
            'birth_date'         => '1991-04-20',
            'solo_parent_reason' => 'Widowed',
            'dependents_count'   => 2,
            'id_number'          => SectoralRegistration::generateSectoralIdNumber('solo_parent'),
            'renewal_due_at'     => now()->addDays(10)->toDateString(),
            'issued_at'          => now()->subMonths(11),
        ]);

        Artisan::call('sectoral:send-renewal-reminders');
        Notification::assertSentToTimes($soloParent, SectoralRenewalReminder::class, 1);
        $this->assertNotNull($reg->fresh()->last_reminder_sent_at);

        // Second immediate run skips duplicate reminder
        Artisan::call('sectoral:send-renewal-reminders');
        Notification::assertSentToTimes($soloParent, SectoralRenewalReminder::class, 1);
    }
}
