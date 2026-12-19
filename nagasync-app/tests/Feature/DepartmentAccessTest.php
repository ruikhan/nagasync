<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Services\DepartmentAccess;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DepartmentAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_only_admin_can_view_and_update_department_access(): void
    {
        $barangay = $this->barangay('Abella');
        $admin = $this->userWithRole('admin', $barangay);
        $bplo = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);
        $citizen = $this->userWithRole('citizen', $barangay);

        $this->actingAs($citizen)->get('/admin/access')->assertForbidden();
        $this->actingAs($bplo)->get('/admin/access')->assertForbidden();
        $this->actingAs($bplo)->patch('/admin/access', ['scope' => 'reset'])->assertForbidden();

        $this->actingAs($admin)->get('/admin/access')->assertOk();
    }

    public function test_admin_can_authorize_or_revoke_city_hall_office_and_barangay_department_access(): void
    {
        $barangay = $this->barangay('Triangulo');
        $admin = $this->userWithRole('admin', $barangay);
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $mayorClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'mayor']);
        $brgyStaff = $this->userWithRole('barangay_staff', $barangay);

        $permit = DocumentRequest::create([
            'user_id'         => $citizen->id,
            'barangay_id'     => $barangay->id,
            'document_type'   => 'Business Permit (New)',
            'level'           => 'city',
            'office'          => 'bplo',
            'purpose'         => 'Business operation',
            'tracking_number' => DocumentRequest::generateTrackingNumber(),
            'status'          => 'pending',
        ]);

        // By default, Mayor clerk cannot review BPLO Business Permits
        $this->actingAs($mayorClerk)->get(route('staff.documents.review', $permit))->assertForbidden();

        // Admin grants Mayor office 'business_permits' access
        $this->actingAs($admin)->patch('/admin/access', [
            'scope'      => 'city',
            'target'     => 'mayor',
            'capability' => 'business_permits',
            'enabled'    => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(DepartmentAccess::cityAllowed($mayorClerk, 'business_permits'));
        $this->actingAs($mayorClerk)->get(route('staff.documents.review', $permit))->assertOk();

        // Admin revokes Resident Verification desk across Barangay Staff
        $this->actingAs($brgyStaff)->get(route('staff.residents.index'))->assertOk();

        $this->actingAs($admin)->patch('/admin/access', [
            'scope'   => 'barangay_desk',
            'target'  => 'residents',
            'enabled' => false,
        ])->assertSessionHasNoErrors();

        $this->assertFalse(DepartmentAccess::barangayAllowed($brgyStaff, 'residents'));
        $this->actingAs($brgyStaff)->get(route('staff.residents.index'))->assertForbidden();

        // Admin suspends a specific Barangay Hall portal entirely
        $this->actingAs($admin)->patch('/admin/access', [
            'scope'   => 'barangay',
            'target'  => (string) $barangay->id,
            'enabled' => false,
        ])->assertSessionHasNoErrors();

        $this->assertFalse(DepartmentAccess::barangayAllowed($brgyStaff, 'documents'));
        $this->assertTrue(AuditLog::where('action', 'department_access_updated')->count() >= 3);
    }
}
