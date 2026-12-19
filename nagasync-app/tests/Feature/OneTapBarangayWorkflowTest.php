<?php

namespace Tests\Feature;

use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\User;
use Database\Seeders\DocumentRequirementSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OneTapBarangayWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DocumentRequirementSeeder::class);
    }

    public function test_end_to_end_registration_id_verification_one_tap_request_and_staff_review(): void
    {
        $barangay = $this->barangay('Triangulo');
        $staff = $this->userWithRole('barangay_staff', $barangay);
        $outsiderStaff = $this->userWithRole('barangay_staff', $this->barangay('Concepcion Pequena'));

        // 1. Citizen registers once with personal info, Valid ID, and 1x1 photo
        $this->post('/register', [
            'name'                  => 'Maria Clara',
            'email'                 => 'maria@example.com',
            'phone'                 => '0917 555 0101',
            'barangay_id'           => $barangay->id,
            'birth_date'            => '1999-03-21',
            'civil_status'          => 'Single',
            'address'               => 'Zone 2, Magsaysay Ave.',
            'years_of_residency'    => 10,
            'household_members'     => 3,
            'monthly_income'        => 9500,
            'valid_id_type'         => 'PhilSys / National ID',
            'valid_id'              => UploadedFile::fake()->image('national-id.jpg'),
            'id_photo'              => UploadedFile::fake()->image('photo-1x1.jpg'),
            'privacy_consent'       => true,
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $citizen = User::where('email', 'maria@example.com')->firstOrFail();

        // 2. Staff from same barangay can inspect the uploaded Valid ID; outsider staff cannot
        $this->actingAs($outsiderStaff)->get(route('residents.valid-id', $citizen))->assertForbidden();
        $this->actingAs($staff)->get(route('residents.valid-id', $citizen))->assertOk();

        // 3. Staff verifies the resident after inspecting their uploaded ID
        $this->actingAs($staff)
            ->patch(route('staff.residents.update', $citizen), ['verified' => true])
            ->assertRedirect();
        $this->assertNotNull($citizen->fresh()->resident_verified_at);

        // 4. RequestFormData indicates Valid ID and 1x1 photo are pre-satisfied & personal info prefilled
        $this->actingAs($citizen->fresh())
            ->get(route('documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('residentProfile.verified', true)
                ->where('residentProfile.prefill.Barangay Clearance.address', 'Zone 2, Magsaysay Ave.')
                ->where('residentProfile.prefill.Barangay Clearance.civil_status', 'Single')
                ->where('residentProfile.prefill.Certificate of Residency.years_of_residency', 10)
            );

        // 5. Citizen submits Barangay Clearance (school = free, no cedula) with ONLY document_type & purpose_key
        $this->actingAs($citizen->fresh())
            ->post(route('documents.store'), [
                'document_type' => 'Barangay Clearance',
                'purpose_key'   => 'school',
            ])
            ->assertSessionHasNoErrors();

        $doc = DocumentRequest::where('user_id', $citizen->id)->firstOrFail();
        $this->assertSame('School enrollment', $doc->purpose);
        $this->assertSame('1999-03-21', $doc->personal_info['birth_date']);
        $this->assertSame('Single', $doc->personal_info['civil_status']);
        $this->assertSame('Zone 2, Magsaysay Ave.', $doc->personal_info['address']);
        $this->assertTrue($doc->requirementsComplete());
        $this->assertSame(2, $doc->attachments()->where('review_status', 'verified')->count());

        // 6. Staff review page automatically displays the exact required personal info for Barangay Clearance
        $this->actingAs($staff)
            ->get(route('staff.documents.review', $doc))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_approve', true)
                ->where('resident.verified', true)
                ->has('required_personal_info', 3)
                ->where('required_personal_info.0.key', 'birth_date')
                ->where('required_personal_info.0.matches_profile', true)
                ->where('required_personal_info.1.key', 'civil_status')
                ->where('required_personal_info.2.key', 'address')
            );

        // 7. Staff queue also includes required_personal_info & allows immediate approval/auto-release (free doc)
        $this->actingAs($staff)
            ->get(route('staff.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('documents.data.0.requirements_complete', true)
                ->has('documents.data.0.required_personal_info', 3)
            );

        $this->actingAs($staff)
            ->patch(route('staff.documents.update', $doc), ['status' => 'approved'])
            ->assertRedirect();

        $this->assertSame('released', $doc->fresh()->status);

        // 8. Citizens cannot download raw PDF certificates directly; authorized barangay staff can print using the saved 1x1 photo
        $this->actingAs($citizen->fresh())
            ->get(route('documents.pdf', $doc))
            ->assertForbidden();

        $this->actingAs($staff)
            ->get(route('documents.pdf', $doc))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_staff_can_request_id_reupload_and_profile_identity_change_resets_verification(): void
    {
        $barangay = $this->barangay('Tinago');
        $staff = $this->userWithRole('barangay_staff', $barangay);
        $citizen = $this->userWithRole('citizen', $barangay, [
            'address'            => 'Old Address',
            'birth_date'         => '1995-01-01',
            'civil_status'       => 'Single',
            'years_of_residency' => 4,
            'valid_id_path'      => 'residents/sample/old.jpg',
        ]);

        // Staff requests clearer ID
        $this->actingAs($staff)
            ->patch(route('staff.residents.update', $citizen), [
                'action'  => 'request_reupload',
                'remarks' => 'ID photo is blurry, please retake.',
            ])
            ->assertRedirect();

        $this->assertSame('ID photo is blurry, please retake.', $citizen->fresh()->resident_rejection_remarks);

        // Staff verifies citizen, then citizen changes address in Profile -> triggers re-verification
        $this->actingAs($staff)
            ->patch(route('staff.residents.update', $citizen), ['verified' => true])
            ->assertRedirect();
        $this->assertNotNull($citizen->fresh()->resident_verified_at);

        $this->actingAs($citizen->fresh())
            ->post(route('profile.update'), [
                '_method' => 'patch',
                'name'    => $citizen->name,
                'email'   => $citizen->email,
                'address' => 'New Address in Tinago',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($citizen->fresh()->resident_verified_at);
    }

    public function test_one_tap_certificate_of_indigency_and_residency_work_without_uploads(): void
    {
        $barangay = $this->barangay('Dayangdang');
        $staff = $this->userWithRole('barangay_staff', $barangay);
        $citizen = $this->userWithRole('citizen', $barangay, [
            'birth_date'           => '1990-08-12',
            'civil_status'         => 'Married',
            'address'              => 'Purok 4, Dayangdang',
            'years_of_residency'   => 15,
            'household_members'    => 5,
            'monthly_income'       => 6000,
            'valid_id_type'        => 'PhilSys / National ID',
            'valid_id_path'        => 'residents/1/id.jpg',
            'valid_id_mime_type'   => 'image/jpeg',
            'resident_verified_at' => now(),
            'resident_verified_by' => $staff->id,
        ]);
        Storage::disk('local')->put('residents/1/id.jpg', 'fake-image');

        $this->actingAs($citizen)
            ->post(route('documents.store'), [
                'document_type' => 'Certificate of Indigency',
                'purpose'       => 'Medical assistance',
            ])
            ->assertSessionHasNoErrors();

        $indigency = DocumentRequest::where('document_type', 'Certificate of Indigency')->firstOrFail();
        $this->assertTrue($indigency->requirementsComplete());
        $this->assertSame('Purok 4, Dayangdang', $indigency->personal_info['address']);
        $this->assertSame(5, $indigency->personal_info['household_members']);
        $this->assertEquals(6000, $indigency->personal_info['monthly_income']);

        $this->actingAs($citizen)
            ->post(route('documents.store'), [
                'document_type' => 'Certificate of Residency',
                'purpose'       => 'School',
            ])
            ->assertSessionHasNoErrors();

        $residency = DocumentRequest::where('document_type', 'Certificate of Residency')->firstOrFail();
        $this->assertTrue($residency->requirementsComplete());
        $this->assertSame(15, $residency->personal_info['years_of_residency']);

        $reqCount = DocumentRequirement::where('document_type', 'Certificate of Residency')->required()->count();
        $this->assertSame($reqCount, $residency->attachments()->where('review_status', 'verified')->count());
    }
}
