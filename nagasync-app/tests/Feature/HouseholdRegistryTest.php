<?php

namespace Tests\Feature;

use App\Models\DocumentRequest;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HouseholdRegistryTest extends TestCase
{
    public function test_only_barangay_staff_and_admin_can_access_households(): void
    {
        $barangay = $this->barangay('Concepcion Pequeña');

        $this->get('/staff/households')->assertRedirect('/login');

        foreach (['citizen', 'city_staff', 'treasury', 'mdrrmo'] as $role) {
            $this->actingAs($this->userWithRole($role, $barangay))
                ->get('/staff/households')
                ->assertForbidden();
        }

        $unassignedStaff = User::factory()->create(['role' => 'barangay_staff', 'barangay_id' => null]);
        $this->actingAs($unassignedStaff)->get('/staff/households')->assertForbidden();

        $this->actingAs($this->userWithRole('barangay_staff', $barangay))
            ->get('/staff/households')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Staff/Households/Index'));

        $this->actingAs($this->userWithRole('admin', $barangay))
            ->get('/staff/households')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Staff/Households/Index'));
    }

    public function test_barangay_staff_can_register_household_add_members_and_filter_by_lrn_or_flags(): void
    {
        $barangay = $this->barangay('Triangulo');
        $staff = $this->userWithRole('barangay_staff', $barangay);
        $head = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);

        $this->actingAs($staff)
            ->post('/staff/households', [
                'head_user_id'     => $head->id,
                'address_line'     => '42 Mabolo St.',
                'purok_zone'       => 'Zone 4',
                'hazard_zone'      => 'flood',
                'is_4ps'           => true,
                'monthly_income'   => 8500,
                'verify_household' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $household = Household::firstOrFail();
        $this->assertSame($barangay->id, $household->barangay_id);
        $this->assertSame($head->id, $household->head_user_id);
        $this->assertTrue($household->is_4ps);
        $this->assertSame('flood', $household->hazard_zone);
        $this->assertNotNull($household->verified_at);
        $this->assertSame(1, $household->members()->count());

        // Add student dependent with LRN and sectoral flags
        $this->actingAs($staff)
            ->post("/staff/households/{$household->id}/members", [
                'full_name'    => 'Ana Dela Cruz',
                'relationship' => 'child',
                'student_lrn'  => '112233445566',
                'sector_flags' => ['4ps_monitored', 'pwd'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $member = HouseholdMember::where('student_lrn', '112233445566')->firstOrFail();
        $this->assertSame(['4ps_monitored', 'pwd'], $member->sector_flags);

        $this->assertDatabaseHas('audit_logs', [
            'user_id'        => $staff->id,
            'action'         => 'household_member_added',
            'auditable_type' => Household::class,
            'auditable_id'   => $household->id,
        ]);

        // Search by student LRN and filter by hazard
        $this->actingAs($staff)
            ->get('/staff/households?filter=hazard&q=112233445566')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->has('households.data', 1)
                ->where('households.data.0.household_code', $household->household_code));

        // Remove member
        $this->actingAs($staff)
            ->delete("/staff/households/{$household->id}/members/{$member->id}")
            ->assertRedirect();

        $this->assertSame(1, $household->members()->count());
    }

    public function test_barangay_staff_cannot_modify_another_barangays_household(): void
    {
        $bgyA = $this->barangay('Barangay A');
        $bgyB = $this->barangay('Barangay B');
        $staffA = $this->userWithRole('barangay_staff', $bgyA);
        $citizenB = $this->userWithRole('citizen', $bgyB);

        $householdB = Household::create([
            'household_code' => Household::generateCode(),
            'barangay_id'    => $bgyB->id,
            'head_user_id'   => $citizenB->id,
            'address_line'   => '99 B St.',
            'hazard_zone'    => 'none',
            'is_4ps'         => false,
        ]);

        $this->actingAs($staffA)
            ->patch("/staff/households/{$householdB->id}", [
                'address_line' => 'Hacked',
                'hazard_zone'  => 'flood',
                'is_4ps'       => false,
            ])
            ->assertForbidden();

        $this->actingAs($staffA)
            ->post("/staff/households/{$householdB->id}/members", [
                'full_name'    => 'Intruder',
                'relationship' => 'other',
            ])
            ->assertForbidden();
    }

    public function test_walk_in_kiosk_creates_verified_citizen_and_household_scoped_to_staff_barangay(): void
    {
        $bgyA = $this->barangay('San Felipe');
        $bgyB = $this->barangay('Pacol');
        $staff = $this->userWithRole('barangay_staff', $bgyA);

        // Staff tries to pass spoofed role/barangay_id; server must force citizen + staff's barangay
        $this->actingAs($staff)
            ->post('/staff/residents/walk-in', [
                'name'                  => 'Walk In Resident',
                'email'                 => 'walkin@nagasync.test',
                'phone'                 => '0917 555 1234',
                'role'                  => 'admin',
                'barangay_id'           => $bgyB->id,
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'create_household'      => true,
                'address_line'          => '10 Peñafrancia Ave',
                'purok_zone'            => 'Zone 1',
                'hazard_zone'           => 'landslide',
                'is_4ps'                => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $resident = User::where('email', 'walkin@nagasync.test')->firstOrFail();
        $this->assertSame('citizen', $resident->role);
        $this->assertSame($bgyA->id, $resident->barangay_id);
        $this->assertSame('+639175551234', $resident->phone);
        $this->assertNotNull($resident->email_verified_at);
        $this->assertNotNull($resident->resident_verified_at);
        $this->assertSame($staff->id, $resident->resident_verified_by);

        $household = Household::where('head_user_id', $resident->id)->firstOrFail();
        $this->assertSame($bgyA->id, $household->barangay_id);
        $this->assertSame('landslide', $household->hazard_zone);
        $this->assertTrue($household->is_4ps);
        $this->assertNotNull($household->verified_at);

        $this->assertDatabaseHas('audit_logs', [
            'user_id'        => $staff->id,
            'action'         => 'walkin_citizen_created',
            'auditable_type' => User::class,
            'auditable_id'   => $resident->id,
        ]);

        // City staff cannot use barangay walk-in kiosk endpoint
        $this->actingAs($this->userWithRole('city_staff', $bgyA))
            ->post('/staff/residents/walk-in', [])
            ->assertForbidden();
    }

    public function test_admin_can_assign_expanded_two_tier_city_hall_offices(): void
    {
        $admin = $this->userWithRole('admin');

        foreach (['zoning', 'health', 'engineering', 'bfp', 'osca', 'pdao', 'budget'] as $office) {
            $this->assertContains($office, DocumentRequest::OFFICES);

            $this->actingAs($admin)
                ->post('/admin/users', [
                    'name'                  => "Clerk {$office}",
                    'email'                 => "clerk-{$office}@nagasync.test",
                    'role'                  => 'city_staff',
                    'office'                => $office,
                    'password'              => 'Password123!',
                    'password_confirmation' => 'Password123!',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame($office, User::where('email', "clerk-{$office}@nagasync.test")->value('office'));
        }
    }
}
