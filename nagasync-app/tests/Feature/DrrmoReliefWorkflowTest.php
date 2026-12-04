<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\DisasterEvent;
use App\Models\Household;
use App\Models\ReliefClaim;
use App\Models\ReliefWave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DrrmoReliefWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createBarangay(string $name, string $code): Barangay
    {
        return Barangay::create([
            'name' => $name,
            'code' => $code,
        ]);
    }

    private function createUser(string $role, ?int $barangayId = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'barangay_id' => $barangayId,
            'resident_verified_at' => now(),
        ]);
    }

    public function test_role_access_control_on_drrmo_relief_routes(): void
    {
        $brgy = $this->createBarangay('Concepcion Grande', 'CG-01');
        $citizen = $this->createUser('citizen', $brgy->id);
        $cityStaff = $this->createUser('city_staff');
        $brgyStaff = $this->createUser('barangay_staff', $brgy->id);
        $mdrrmo = $this->createUser('mdrrmo');
        $admin = $this->createUser('admin');

        $this->actingAs($citizen)->get(route('relief.index'))->assertForbidden();
        $this->actingAs($cityStaff)->get(route('relief.index'))->assertForbidden();

        $this->actingAs($brgyStaff)->get(route('relief.index'))->assertOk();
        $this->actingAs($mdrrmo)->get(route('relief.index'))->assertOk();
        $this->actingAs($admin)->get(route('relief.index'))->assertOk();

        $this->actingAs($brgyStaff)->post(route('relief.events.store'), [
            'title' => 'Unauthorized Event',
            'event_type' => 'typhoon',
            'severity' => 'alert',
        ])->assertForbidden();
    }

    public function test_end_to_end_damage_tagging_duplicate_free_relief_claims_and_coa_export(): void
    {
        $brgy1 = $this->createBarangay('Triangulo', 'TRI-01');
        $brgy2 = $this->createBarangay('Sabang', 'SAB-01');

        $mdrrmo = $this->createUser('mdrrmo');
        $brgyStaff1 = $this->createUser('barangay_staff', $brgy1->id);

        $hh1 = Household::create([
            'household_code' => 'HH-TRI-0001',
            'barangay_id' => $brgy1->id,
            'purok' => 'Zone 3',
            'address_line' => '123 Diversion Rd',
            'hazard_zone' => 'flood',
        ]);

        $hh2 = Household::create([
            'household_code' => 'HH-SAB-0001',
            'barangay_id' => $brgy2->id,
            'purok' => 'Zone 1',
            'address_line' => '45 Sabang St',
            'hazard_zone' => 'coastal',
        ]);

        // 1. MDRRMO activates a disaster event
        $this->actingAs($mdrrmo)->post(route('relief.events.store'), [
            'title' => 'Typhoon Kristine Response',
            'incident_code' => 'TY-2026-01',
            'event_type' => 'typhoon',
            'severity' => 'calamity',
            'notes' => 'Bicol River basin flood monitoring',
        ])->assertRedirect();

        $event = DisasterEvent::firstOrFail();

        // 2. Barangay staff tags damage in own barangay (including offline-synced flag)
        $this->actingAs($brgyStaff1)->post(route('relief.damage.store'), [
            'disaster_event_id' => $event->id,
            'household_id' => $hh1->id,
            'damage_level' => 'severe',
            'evacuation_status' => 'evac_center',
            'evac_center_name' => 'Triangulo Covered Court',
            'gps_lat' => 13.6192,
            'gps_lng' => 123.1814,
            'synced_from_offline' => true,
            'notes' => 'Roof partially blown off',
        ])->assertRedirect();

        $this->assertDatabaseHas('damage_reports', [
            'disaster_event_id' => $event->id,
            'household_id' => $hh1->id,
            'barangay_id' => $brgy1->id,
            'damage_level' => 'severe',
            'synced_from_offline' => 1,
        ]);

        // Cross-barangay tagging blocked for barangay_staff
        $this->actingAs($brgyStaff1)->post(route('relief.damage.store'), [
            'disaster_event_id' => $event->id,
            'household_id' => $hh2->id,
            'damage_level' => 'minor',
            'evacuation_status' => 'home',
        ])->assertForbidden();

        // 3. MDRRMO creates Relief Wave 1 & Wave 2
        $this->actingAs($mdrrmo)->post(route('relief.waves.store'), [
            'disaster_event_id' => $event->id,
            'wave_name' => 'Wave 1 - Food Packs',
            'pack_contents' => '10kg Rice, Canned Goods, Water',
            'total_packs_allocated' => 10,
            'unit_cost' => 650,
        ])->assertRedirect();

        $this->actingAs($mdrrmo)->post(route('relief.waves.store'), [
            'disaster_event_id' => $event->id,
            'wave_name' => 'Wave 2 - Hygiene & Recovery',
            'pack_contents' => 'Hygiene Kit & Sleeping Mat',
            'total_packs_allocated' => 10,
            'unit_cost' => 450,
        ])->assertRedirect();

        $wave1 = ReliefWave::where('wave_name', 'Wave 1 - Food Packs')->firstOrFail();
        $wave2 = ReliefWave::where('wave_name', 'Wave 2 - Hygiene & Recovery')->firstOrFail();

        // 4. First QR/code claim succeeds
        $this->actingAs($brgyStaff1)->post(route('relief.waves.claim', $wave1), [
            'household_code' => 'HH-TRI-0001',
            'claim_method' => 'qr_scan',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals(1, $wave1->fresh()->packs_distributed);

        // Duplicate claim in same wave is blocked!
        $this->actingAs($brgyStaff1)->post(route('relief.waves.claim', $wave1), [
            'household_code' => 'HH-TRI-0001',
            'claim_method' => 'qr_scan',
        ])->assertSessionHasErrors('household_code');

        $this->assertEquals(1, $wave1->fresh()->packs_distributed);
        $this->assertEquals(1, ReliefClaim::where('relief_wave_id', $wave1->id)->count());

        // Same household CAN claim in Wave 2
        $this->actingAs($brgyStaff1)->post(route('relief.waves.claim', $wave2), [
            'household_code' => 'HH-TRI-0001',
            'claim_method' => 'household_code',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // 5. COA Calamity Fund Liquidation CSV Export
        $this->actingAs($brgyStaff1)->get(route('relief.liquidation.export'))->assertForbidden();

        $csvResponse = $this->actingAs($mdrrmo)->get(route('relief.liquidation.export', ['event_id' => $event->id]));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('HH-TRI-0001', $csvContent);
        $this->assertStringContainsString('Wave 1 - Food Packs', $csvContent);
        $this->assertStringContainsString('650.00', $csvContent);
    }
}
