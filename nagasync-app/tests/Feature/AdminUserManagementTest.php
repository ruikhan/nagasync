<?php

namespace Tests\Feature;

use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => []])]);
    }

    public static function rolesProvider(): array
    {
        return array_combine(User::ROLES, array_map(fn ($r) => [$r], User::ROLES));
    }

    public function test_guests_cannot_create_users(): void
    {
        $this->post('/admin/users', [])->assertRedirect('/login');
    }

    public function test_non_admin_roles_cannot_create_users(): void
    {
        $barangay = $this->barangay('Concepcion Grande');

        foreach (User::ROLES as $role) {
            if ($role === 'admin') {
                continue;
            }

            $this->actingAs($this->userWithRole($role, $barangay))
                ->post('/admin/users', [
                    'name'                  => 'Unauthorized Attempt',
                    'email'                 => "unauth-{$role}@nagasync.test",
                    'role'                  => 'citizen',
                    'barangay_id'           => $barangay->id,
                    'password'              => 'Password123!',
                    'password_confirmation' => 'Password123!',
                ])
                ->assertForbidden();
        }
    }

    #[DataProvider('rolesProvider')]
    public function test_admin_can_create_user_with_any_role(string $role): void
    {
        $admin = $this->userWithRole('admin');
        $barangay = $this->barangay('Triangulo');
        $email = "created-{$role}@nagasync.test";

        $payload = [
            'name'                  => "Test {$role}",
            'email'                 => $email,
            'phone'                 => '0917 123 4567',
            'role'                  => $role,
            'barangay_id'           => in_array($role, ['citizen', 'barangay_staff'], true) ? $barangay->id : null,
            'office'                => $role === 'city_staff' ? 'bplo' : 'bplo',
            'verify_resident'       => $role === 'citizen',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        $this->actingAs($admin)
            ->post('/admin/users', $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $created = User::where('email', $email)->firstOrFail();

        $this->assertSame($role, $created->role);
        $this->assertSame('+639171234567', $created->phone);
        $this->assertNotNull($created->email_verified_at);
        $this->assertSame($role === 'city_staff' ? 'bplo' : null, $created->office);

        if ($role === 'citizen') {
            $this->assertNotNull($created->resident_verified_at);
            $this->assertSame($admin->id, $created->resident_verified_by);
        } else {
            $this->assertNull($created->resident_verified_at);
        }

        $this->assertDatabaseHas('audit_logs', [
            'user_id'        => $admin->id,
            'action'         => 'user_created',
            'auditable_type' => User::class,
            'auditable_id'   => $created->id,
        ]);
    }

    public function test_admin_can_create_unverified_citizen_and_requires_barangay_for_citizen_or_barangay_staff(): void
    {
        $admin = $this->userWithRole('admin');
        $barangay = $this->barangay('Dayangdang');

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name'                  => 'Missing Barangay',
                'email'                 => 'missing-bgy@nagasync.test',
                'role'                  => 'barangay_staff',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertSessionHasErrors('barangay_id');

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name'                  => 'Unverified Citizen',
                'email'                 => 'unverified@nagasync.test',
                'role'                  => 'citizen',
                'barangay_id'           => $barangay->id,
                'verify_resident'       => false,
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $citizen = User::where('email', 'unverified@nagasync.test')->firstOrFail();
        $this->assertNull($citizen->resident_verified_at);
        $this->assertNull($citizen->resident_verified_by);
    }

    public function test_rejects_invalid_role_and_invalid_office(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name'                  => 'Bad Role',
                'email'                 => 'badrole@nagasync.test',
                'role'                  => 'superadmin',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name'                  => 'Bad Office',
                'email'                 => 'badoffice@nagasync.test',
                'role'                  => 'city_staff',
                'office'                => 'invalid_office',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertSessionHasErrors('office');
    }

    public function test_admin_dashboard_receives_user_creation_form_data_and_non_admins_do_not(): void
    {
        $barangay = $this->barangay('Sabang');
        $admin = $this->userWithRole('admin', $barangay);
        $verifiedCitizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('adminUserForm.roles', count(User::ROLES))
                ->has('adminUserForm.offices', count(DocumentRequest::OFFICES))
                ->has('adminUserForm.barangays', 1));

        $this->actingAs($verifiedCitizen)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->missing('adminUserForm'));
    }

    public function test_admin_created_accounts_can_access_dashboard_immediately(): void
    {
        $admin = $this->userWithRole('admin');
        $barangay = $this->barangay('Peñafrancia');

        $this->actingAs($admin)
            ->post('/admin/users', [
                'name'                  => 'Ready Staff',
                'email'                 => 'ready-staff@nagasync.test',
                'role'                  => 'barangay_staff',
                'barangay_id'           => $barangay->id,
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $staff = User::where('email', 'ready-staff@nagasync.test')->firstOrFail();

        $this->actingAs($staff)
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_only_admin_can_open_staff_and_accounts_operational_dashboard(): void
    {
        $admin = $this->userWithRole('admin');
        $barangay = $this->barangay('Bagumbayan Sur');
        $staff = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);
        $citizen = $this->userWithRole('citizen', $barangay);

        $this->get('/admin/users')->assertRedirect('/login');
        $this->actingAs($staff)->get('/admin/users')->assertForbidden();
        $this->actingAs($citizen)->get('/admin/users')->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->has('counts.staff')
                ->has('users.data', 3)
                ->has('formData.roles', count(User::ROLES)));

        $this->actingAs($admin)
            ->get('/admin/users?role=staff&q=' . urlencode($staff->email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->has('users.data', 1)
                ->where('users.data.0.email', $staff->email));
    }

    public function test_admin_can_update_user_role_and_assignment_but_cannot_demote_self(): void
    {
        $admin = $this->userWithRole('admin');
        $barangay = $this->barangay('Abella');
        $user = $this->userWithRole('citizen', $barangay);

        $this->actingAs($admin)
            ->patch("/admin/users/{$user->id}", [
                'role'        => 'city_staff',
                'barangay_id' => $barangay->id,
                'office'      => 'treasurer',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('city_staff', $fresh->role);
        $this->assertSame('treasurer', $fresh->office);
        $this->assertNull($fresh->resident_verified_at);

        $this->assertDatabaseHas('audit_logs', [
            'user_id'        => $admin->id,
            'action'         => 'user_updated',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
        ]);

        $this->actingAs($admin)
            ->patch("/admin/users/{$admin->id}", [
                'role' => 'citizen',
                'barangay_id' => $barangay->id,
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_created_staff_roles_each_get_their_operational_dashboard(): void
    {
        $barangay = $this->barangay('Calauag');
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $barangayStaff = $this->userWithRole('barangay_staff', $barangay);
        $bploClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);
        $treasury = $this->userWithRole('treasury', $barangay);
        $mdrrmo = $this->userWithRole('mdrrmo', $barangay);

        // One BPLO request and one Mayor request to verify City Hall office scoping
        DocumentRequest::create([
            'user_id'         => $citizen->id,
            'barangay_id'     => $barangay->id,
            'document_type'   => 'Business Permit (New)',
            'level'           => DocumentRequest::LEVEL_CITY,
            'office'          => 'bplo',
            'purpose'         => 'New permit',
            'tracking_number' => DocumentRequest::generateTrackingNumber(),
            'status'          => 'pending',
        ]);
        DocumentRequest::create([
            'user_id'         => $citizen->id,
            'barangay_id'     => $barangay->id,
            'document_type'   => "Mayor's Clearance",
            'level'           => DocumentRequest::LEVEL_CITY,
            'office'          => 'mayor',
            'purpose'         => 'Employment',
            'tracking_number' => DocumentRequest::generateTrackingNumber(),
            'status'          => 'pending',
        ]);

        $this->actingAs($barangayStaff)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/BarangayHome'));

        $this->actingAs($bploClerk)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/CityHome')
                ->where('office', 'bplo')
                ->where('stats.awaiting', 1)
                ->has('queue', 1));

        $this->actingAs($treasury)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));

        $this->actingAs($mdrrmo)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }
}
