<?php

namespace Tests\Feature;

use App\Models\AssistanceApplication;
use App\Models\AssistanceProgram;
use App\Models\DocumentRequest;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Notifications\AssistanceStatusChanged;
use Database\Seeders\AssistanceProgramSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssistanceWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(AssistanceProgramSeeder::class);
    }

    public function test_educational_eligibility_and_deduplication_rules_are_enforced(): void
    {
        $barangay = $this->barangay('Triangulo');
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $household = Household::create([
            'household_code' => Household::generateCode(),
            'barangay_id'    => $barangay->id,
            'head_user_id'   => $citizen->id,
            'address_line'   => '12 Penafrancia Ave',
            'is_4ps'         => false,
        ]);

        // 1. PCSO excludes SHS (College only)
        $pcso = AssistanceProgram::where('code', 'pcso-edu')->firstOrFail();
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $pcso->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Juan Student',
            'student_lrn'           => '111222333444',
            'education_level'       => 'shs',
            'school_name'           => 'Camarines Sur NHS',
        ])->assertSessionHasErrors('education_level');

        // 2. DSWD 4Ps requires 4Ps household
        $fourPs = AssistanceProgram::where('code', 'dswd-4ps-college')->firstOrFail();
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $fourPs->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Juan Student',
            'student_lrn'           => '111222333444',
            'education_level'       => 'college',
            'school_name'           => 'UNC',
        ])->assertSessionHasErrors('assistance_program_id');

        // 3. CHED/UniFAST excludes scholars with another national grant
        $ched = AssistanceProgram::where('code', 'ched-unifast')->firstOrFail();
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id'    => $ched->id,
            'category'                 => 'educational',
            'beneficiary_name'         => 'Juan Student',
            'student_lrn'              => '111222333444',
            'education_level'          => 'college',
            'school_name'              => 'UNC',
            'has_other_national_grant' => true,
        ])->assertSessionHasErrors('has_other_national_grant');

        // 4. Valid submission succeeds, then duplicate LRN in same term is rejected
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $pcso->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Scholar One',
            'student_lrn'           => '999888777666',
            'education_level'       => 'college',
            'school_name'           => 'Ateneo de Naga',
        ])->assertSessionHasNoErrors();

        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $ched->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Scholar One',
            'student_lrn'           => '999888777666',
            'education_level'       => 'college',
            'school_name'           => 'Ateneo de Naga',
        ])->assertSessionHasErrors('student_lrn');

        // 5. Household cap enforcement (pcso has household_cap = 2)
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $pcso->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Scholar Two',
            'student_lrn'           => '999888777667',
            'education_level'       => 'college',
            'school_name'           => 'Ateneo de Naga',
        ])->assertSessionHasNoErrors();

        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $pcso->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Scholar Three',
            'student_lrn'           => '999888777668',
            'education_level'       => 'college',
            'school_name'           => 'Ateneo de Naga',
        ])->assertSessionHasErrors('assistance_program_id');
    }

    public function test_full_five_stage_educational_lifecycle_and_treasury_coa_export(): void
    {
        Notification::fake();
        $bgyA = $this->barangay('Bagumbayan Norte');
        $bgyB = $this->barangay('Pacol');
        $citizen = $this->userWithRole('citizen', $bgyA, ['resident_verified_at' => now()]);
        $staffA = $this->userWithRole('barangay_staff', $bgyA);
        $staffB = $this->userWithRole('barangay_staff', $bgyB);
        $cswdo = $this->userWithRole('city_staff', $bgyA, ['office' => 'cswdo']);
        $zoning = $this->userWithRole('city_staff', $bgyA, ['office' => 'zoning']);
        $budget = $this->userWithRole('city_staff', $bgyA, ['office' => 'budget']);
        $treasury = $this->userWithRole('treasury', $bgyA);

        // Released Barangay Certificate of Indigency auto-links during barangay endorsement
        $indigency = DocumentRequest::create([
            'user_id'         => $citizen->id,
            'barangay_id'     => $bgyA->id,
            'document_type'   => 'Certificate of Indigency',
            'purpose'         => 'Educational Assistance',
            'tracking_number' => DocumentRequest::generateTrackingNumber(),
            'status'          => 'released',
            'issued_at'       => now(),
            'released_at'     => now(),
        ]);

        $dswd = AssistanceProgram::where('code', 'dswd-aics-edu')->firstOrFail();

        // Stage 1: Citizen submits with attachment
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $dswd->id,
            'category'              => 'educational',
            'beneficiary_name'      => 'Maria Scholar',
            'student_lrn'           => '123456789012',
            'education_level'       => 'shs',
            'school_name'           => 'Naga City Science High School',
            'files'                 => [UploadedFile::fake()->image('enrollment.jpg')],
            'attachment_labels'     => ['Proof of Enrollment'],
        ])->assertSessionHasNoErrors();

        $app = AssistanceApplication::firstOrFail();
        $this->assertSame('submitted', $app->status);
        $this->assertSame(1, $app->attachments()->count());

        // Stage 2: Barangay staff from B cannot endorse; Barangay A staff endorses & auto-links indigency
        $this->actingAs($staffB)->patch("/staff/assistance/{$app->id}/endorse")->assertForbidden();
        $this->actingAs($staffA)->patch("/staff/assistance/{$app->id}/endorse")->assertSessionHasNoErrors();
        $this->assertSame('brgy_endorsed', $app->fresh()->status);
        $this->assertSame($indigency->id, $app->fresh()->indigency_document_id);

        // Stage 3: Zoning cannot assess GIS; CSWDO assesses GIS and locks grant amount
        $this->actingAs($zoning)->patch("/staff/assistance/{$app->id}/assess", [
            'grant_amount'   => 3000,
            'payout_mode'    => 'cash',
            'interview_mode' => 'in_person',
            'crisis_summary' => 'Enrolled SHS student needing uniform and books.',
        ])->assertForbidden();

        $this->actingAs($cswdo)->patch("/staff/assistance/{$app->id}/assess", [
            'grant_amount'   => 3000,
            'payout_mode'    => 'cash',
            'interview_mode' => 'in_person',
            'crisis_summary' => 'Enrolled SHS student needing uniform and books.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('assessed', $app->fresh()->status);

        // Stage 4: Budget approves & reserves program funds
        $this->actingAs($budget)->patch("/staff/assistance/{$app->id}/approve")->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('approved', $app->status);
        $this->assertNotNull($app->disbursement_ref);
        $this->assertSame(3000.0, (float) $dswd->fresh()->budget_reserved);

        // Stage 5: Treasury releases payout, updates COA logs, and signed QR verifies
        $this->get($app->verificationUrl())->assertOk();
        $this->actingAs($treasury)->post("/treasury/disbursements/{$app->id}/release", [
            'id_checked' => true,
        ])->assertSessionHasNoErrors();

        $app->refresh();
        $this->assertSame('disbursed', $app->status);
        $this->assertSame(3000.0, (float) $dswd->fresh()->budget_disbursed);

        $export = $this->actingAs($treasury)->get('/treasury/disbursements/export');
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));

        Notification::assertSentTo($citizen, AssistanceStatusChanged::class);
    }

    public function test_aics_fast_track_crisis_and_guarantee_letter_lifecycle(): void
    {
        $barangay = $this->barangay('Abella');
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $staff = $this->userWithRole('barangay_staff', $barangay);
        $cswdo = $this->userWithRole('city_staff', $barangay, ['office' => 'cswdo']);
        $mayor = $this->userWithRole('city_staff', $barangay, ['office' => 'mayor']);
        $treasury = $this->userWithRole('treasury', $barangay);

        $medProgram = AssistanceProgram::where('code', 'aics-medical')->firstOrFail();

        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $medProgram->id,
            'category'              => 'medical',
            'beneficiary_name'      => 'Pedro Patient',
            'is_emergency'          => true,
            'supporting_notes'      => 'ICU confinement at Bicol Medical Center',
        ])->assertSessionHasNoErrors();

        $app = AssistanceApplication::firstOrFail();
        $this->assertTrue($app->is_emergency);
        $this->assertNotNull($app->sla_due_at);

        $this->actingAs($staff)->patch("/staff/assistance/{$app->id}/endorse")->assertSessionHasNoErrors();
        $this->assertSame('brgy_verified', $app->fresh()->status);

        $this->actingAs($cswdo)->patch("/staff/assistance/{$app->id}/assess", [
            'grant_amount'     => 10000,
            'payout_mode'      => 'guarantee_letter',
            'partner_facility' => 'Bicol Medical Center',
            'interview_mode'   => 'video',
            'crisis_summary'   => 'Hospital bill assistance for emergency surgery.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('case_assessed', $app->fresh()->status);

        $this->actingAs($mayor)->patch("/staff/assistance/{$app->id}/approve")->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('approved_gl_cash', $app->status);
        $this->assertStringStartsWith('GL-', (string) $app->disbursement_ref);

        // Partner hospital verifies GL via signed QR URL
        $this->get($app->verificationUrl())
            ->assertOk();

        $this->actingAs($treasury)->post("/treasury/disbursements/{$app->id}/release", [
            'id_checked' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('released', $app->fresh()->status);
    }

    public function test_barangay_and_city_hall_educational_tiers_and_4ps_landbank_workflow(): void
    {
        $barangay = $this->barangay('Sabang');
        $citizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $non4psCitizen = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $brgyStaff = $this->userWithRole('barangay_staff', $barangay);
        $cswdo = $this->userWithRole('city_staff', $barangay, ['office' => 'cswdo']);
        $budget = $this->userWithRole('city_staff', $barangay, ['office' => 'budget']);
        $treasury = $this->userWithRole('treasury', $barangay);

        $household = Household::create([
            'household_code' => 'HH-SAB-4PS1',
            'barangay_id'    => $barangay->id,
            'head_user_id'   => $citizen->id,
            'address_line'   => '12 Sabang St.',
            'is_4ps'         => true,
        ]);
        HouseholdMember::create([
            'household_id' => $household->id,
            'user_id'      => $citizen->id,
            'full_name'    => 'Juan 4Ps Student',
            'relationship' => 'head',
            'student_lrn'  => '400000000001',
        ]);

        // Verify Barangay (1,500-3,000) and City Hall (4,000-10,000) Educational programs & 3-xerox checklist
        $brgyEdu = AssistanceProgram::where('code', 'brgy-edu')->firstOrFail();
        $cityEdu = AssistanceProgram::where('code', 'city-edu')->firstOrFail();
        $fourPs = AssistanceProgram::where('code', '4ps-grant')->firstOrFail();

        $this->assertSame(1500.0, $brgyEdu->defaultGrantFor('elementary'));
        $this->assertSame(3000.0, $brgyEdu->defaultGrantFor('college'));
        $this->assertSame(4000.0, $cityEdu->defaultGrantFor('elementary'));
        $this->assertSame(10000.0, $cityEdu->defaultGrantFor('college'));
        $this->assertCount(4, $brgyEdu->required_documents);
        $this->assertSame(3, $brgyEdu->required_documents[0]['copies']);

        // Non-4Ps citizen cannot apply for 4Ps
        $this->actingAs($non4psCitizen)->post('/assistance', [
            'assistance_program_id' => $fourPs->id,
            'category'              => '4ps',
            'beneficiary_name'      => 'Non 4Ps',
            'education_level'       => 'jhs',
            'school_name'           => 'Naga High',
        ])->assertSessionHasErrors('assistance_program_id');

        // 4Ps citizen applies with Landbank ATM Card; release status starts as TBA
        $this->actingAs($citizen)->post('/assistance', [
            'assistance_program_id' => $fourPs->id,
            'category'              => '4ps',
            'beneficiary_name'      => 'Juan 4Ps Student',
            'education_level'       => 'college',
            'school_name'           => 'Bicol University',
            'payout_mode'           => 'landbank_atm',
            'landbank_card_last4'   => '4821',
        ])->assertSessionHasNoErrors();

        $app = AssistanceApplication::where('category', '4ps')->firstOrFail();
        $this->assertSame('landbank_atm', $app->payout_mode);
        $this->assertSame('4821', $app->landbank_card_last4);
        $this->assertSame('tba', $app->release_schedule_status);
        $this->assertStringContainsString('To be updated / announced', (string) $app->release_announcement);

        // Barangay endorses -> CSWDO announces Landbank ATM payout schedule -> Budget approves -> Treasury releases
        $this->actingAs($brgyStaff)->patch("/staff/assistance/{$app->id}/endorse")->assertSessionHasNoErrors();
        $this->actingAs($cswdo)->patch("/staff/assistance/{$app->id}/assess", [
            'grant_amount'            => 3000,
            'payout_mode'             => 'landbank_atm',
            'release_schedule_status' => 'announced',
            'release_announcement'    => 'Release on Dec 15 via Landbank ATM',
            'interview_mode'          => 'document_review',
            'crisis_summary'          => 'Verified 4Ps member household & school enrollment.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($budget)->patch("/staff/assistance/{$app->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($treasury)->post("/treasury/disbursements/{$app->id}/release", [
            'id_checked' => true,
        ])->assertSessionHasNoErrors();

        $app->refresh();
        $this->assertSame('disbursed', $app->status);
        $this->assertSame('released', $app->release_schedule_status);
    }

    public function test_two_phase_educational_eligibility_screening_before_requirements_submission(): void
    {
        Notification::fake();
        $bgyA = $this->barangay('Abella');
        $bgyB = $this->barangay('Pacol');
        $citizen = $this->userWithRole('citizen', $bgyA, ['resident_verified_at' => now()]);
        $staffA = $this->userWithRole('barangay_staff', $bgyA);
        $staffB = $this->userWithRole('barangay_staff', $bgyB);

        $brgyEdu = AssistanceProgram::where('code', 'brgy-edu')->firstOrFail();

        // Phase 1: Citizen submits Eligibility Check with School ID attached
        $this->actingAs($citizen)->post('/assistance/eligibility-check', [
            'assistance_program_id'    => $brgyEdu->id,
            'beneficiary_name'         => 'Pedro Scholar',
            'student_lrn'              => '555666777888',
            'education_level'          => 'college',
            'school_name'              => 'Ateneo de Naga University',
            'has_other_national_grant' => false,
            'school_id'                => UploadedFile::fake()->image('school-id.jpg'),
        ])->assertSessionHasNoErrors();

        $app = AssistanceApplication::where('student_lrn', '555666777888')->firstOrFail();
        $this->assertSame('eligibility_pending', $app->status);
        $this->assertSame(1, $app->attachments()->where('document_label', 'School ID')->count());

        // Citizen cannot submit requirements before staff approves eligibility
        $this->actingAs($citizen)->post("/assistance/{$app->id}/submit-requirements", [
            'files' => [UploadedFile::fake()->image('matriculation.jpg')],
        ])->assertStatus(422);

        // Phase 2: Staff from another barangay cannot approve; Staff from same barangay approves eligibility
        $this->actingAs($staffB)->patch("/staff/assistance/{$app->id}/approve-eligibility")->assertForbidden();
        $this->actingAs($staffA)->patch("/staff/assistance/{$app->id}/approve-eligibility")->assertSessionHasNoErrors();
        $this->assertSame('eligibility_approved', $app->fresh()->status);

        // Phase 3: Cannot submit requirements without Certificate of Residency / Indigency
        $this->actingAs($citizen)->post("/assistance/{$app->id}/submit-requirements", [
            'supporting_notes'  => '3 xerox copies attached.',
            'attachment_labels' => ['Authenticated Matriculation'],
            'files'             => [UploadedFile::fake()->image('matriculation.jpg')],
        ])->assertSessionHasErrors('residency_indigency_cert');

        // Upload Certificate of Residency / Indigency along with supporting documents
        $this->actingAs($citizen)->post("/assistance/{$app->id}/submit-requirements", [
            'supporting_notes'         => '3 xerox copies attached.',
            'residency_indigency_cert' => UploadedFile::fake()->image('residency-cert.jpg'),
            'attachment_labels'        => ['Authenticated Matriculation'],
            'files'                    => [UploadedFile::fake()->image('matriculation.jpg')],
        ])->assertSessionHasNoErrors();

        $app->refresh();
        $this->assertSame('submitted', $app->status);
        $this->assertSame(3, $app->attachments()->count());
        $this->assertSame(1, $app->attachments()->where('document_label', 'Certificate of Residency / Indigency')->count());

        Notification::assertSentTo($citizen, AssistanceStatusChanged::class);
    }

    public function test_educational_program_requirements_include_certificate_of_residency_indigency(): void
    {
        $edu = AssistanceProgram::where('code', 'brgy-edu')->firstOrFail();
        $labels = collect($edu->required_documents)->pluck('label')->all();
        $this->assertContains('Certificate of Residency / Indigency', $labels);
    }
}
