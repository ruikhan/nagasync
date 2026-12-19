<?php

namespace Tests\Feature;

use App\Models\AssistanceProgram;
use App\Services\MunicipalBudgetService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MunicipalBudgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_role_and_ra7160_separation_of_duties_are_enforced(): void
    {
        $barangay = $this->barangay('Abella');
        $citizen = $this->userWithRole('citizen', $barangay);
        $mdrrmo = $this->userWithRole('mdrrmo', $barangay);
        $bploClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);
        $budgetOfficer = $this->userWithRole('city_staff', $barangay, ['office' => 'budget']);
        $treasury = $this->userWithRole('treasury', $barangay);
        $admin = $this->userWithRole('admin', $barangay);

        // Citizens and MDRRMO cannot open Municipal Budget dashboard
        $this->actingAs($citizen)->get('/treasury/budget')->assertForbidden();
        $this->actingAs($mdrrmo)->get('/treasury/budget')->assertForbidden();

        // City Hall clerks, Budget Office, Treasury, and Admin can open the dashboard
        $this->actingAs($bploClerk)->get('/treasury/budget')->assertOk();
        $this->actingAs($budgetOfficer)->get('/treasury/budget')->assertOk();
        $this->actingAs($treasury)->get('/treasury/budget')->assertOk();
        $this->actingAs($admin)->get('/treasury/budget')->assertOk();

        // General department clerk cannot edit allocations, consolidate LEP, certify OBRs, or release cash
        $this->actingAs($bploClerk)->patch('/treasury/budget/allocations', [])->assertForbidden();
        $this->actingAs($bploClerk)->post('/treasury/budget/allotments/release', [])->assertForbidden();
        $this->actingAs($bploClerk)->post('/treasury/budget/expenses/EXP-1/certify-obr')->assertForbidden();
        $this->actingAs($bploClerk)->post('/treasury/budget/expenses/EXP-1/release-cash')->assertForbidden();

        // Budget Office cannot enact Appropriation Ordinance or release actual Treasurer cash
        $this->actingAs($budgetOfficer)->post('/treasury/budget/enact-ordinance', ['ordinance_number' => 'ORD-1'])->assertForbidden();
        $this->actingAs($budgetOfficer)->post('/treasury/budget/expenses/EXP-1/release-cash')->assertForbidden();

        // Treasury cannot release allotments or certify OBRs (separation of duties)
        $this->actingAs($treasury)->post('/treasury/budget/allotments/release', [])->assertForbidden();
        $this->actingAs($treasury)->post('/treasury/budget/expenses/EXP-1/certify-obr')->assertForbidden();
    }

    public function test_full_ra7160_budget_cycle_from_department_proposal_to_treasury_cash_release(): void
    {
        $barangay = $this->barangay('Triangulo');
        $healthStaff = $this->userWithRole('city_staff', $barangay, ['office' => 'health']);
        $budgetOfficer = $this->userWithRole('city_staff', $barangay, ['office' => 'budget']);
        $mayorStaff = $this->userWithRole('city_staff', $barangay, ['office' => 'mayor']);
        $treasurer = $this->userWithRole('treasury', $barangay);
        $admin = $this->userWithRole('admin', $barangay);

        // 0. Open FY 2027 Preparation Cycle
        $this->actingAs($budgetOfficer)->post('/treasury/budget/start-cycle', [
            'fiscal_year' => 'FY 2027',
        ])->assertRedirect();

        // Legal limit check: Budget Office CANNOT release allotment before Council Ordinance approval
        $this->actingAs($budgetOfficer)->post('/treasury/budget/allotments/release', [
            'department' => 'health',
            'amount'     => 1000000,
            'quarter'    => 'Q1',
        ])->assertSessionHasErrors('allotment');

        // 1. Department Proposal: City Health Office submits budget proposal
        $this->actingAs($healthStaff)->post('/treasury/budget/proposals', [
            'fiscal_year'     => 'FY 2027',
            'department'      => 'health',
            'proposed_amount' => 8000000,
            'purpose'         => 'Medicines, sanitation kits & barangay clinic supplies',
            'justification'   => 'Expanded primary health care coverage',
        ])->assertRedirect();

        $service = app(MunicipalBudgetService::class);
        $proposals = $service->buildDashboard()['proposals'];
        $this->assertCount(1, $proposals);
        $proposalId = $proposals[0]['id'];

        // 2. Budget Office consolidates proposal into LEP (recommended PHP 7,500,000)
        $this->actingAs($budgetOfficer)->patch("/treasury/budget/proposals/{$proposalId}/review", [
            'decision'           => 'consolidate',
            'recommended_amount' => 7500000,
            'review_note'        => 'Adjusted to align with AIP revenue ceiling',
        ])->assertRedirect();

        // 3. Office of the Mayor submits consolidated LEP to Sangguniang Panlungsod
        $this->actingAs($mayorStaff)->post('/treasury/budget/submit-to-council', [
            'fiscal_year' => 'FY 2027',
        ])->assertRedirect();
        $this->assertSame('submitted_to_council', $service->buildDashboard()['ordinance']['status']);

        // 4. Sangguniang Panlungsod / Admin enacts Appropriation Ordinance (initializes Q1 25% = 1,875,000)
        $this->actingAs($admin)->post('/treasury/budget/enact-ordinance', [
            'ordinance_number'   => 'Ordinance No. 2027-015',
            'initialize_quarter' => true,
        ])->assertRedirect();

        $dashboardAfterOrd = $service->buildDashboard();
        $this->assertSame('ordinance_approved', $dashboardAfterOrd['ordinance']['status']);
        $healthDept = collect($dashboardAfterOrd['departments'])->firstWhere('key', 'health');
        $this->assertSame(7500000.0, $healthDept['allocated']);
        $this->assertSame(1875000.0, $healthDept['allotted']);

        // 5. Budget Office cannot release allotment exceeding the Ordinance-approved cap
        $this->actingAs($budgetOfficer)->post('/treasury/budget/allotments/release', [
            'department' => 'health',
            'amount'     => 9000000,
            'quarter'    => 'Q1-Q4',
        ])->assertSessionHasErrors('amount');

        // Budget Office releases Q1-Q2 allotment (3,750,000)
        $this->actingAs($budgetOfficer)->post('/treasury/budget/allotments/release', [
            'department' => 'health',
            'amount'     => 3750000,
            'quarter'    => 'Q1-Q2 (50%)',
        ])->assertRedirect();

        // 6. Health clerk submits Obligation Request (forced to obr_pending even if tampered to disbursed)
        $this->actingAs($healthStaff)->post('/treasury/budget/expenses', [
            'department' => 'health',
            'recipient'  => 'Bicol Pharma Inc.',
            'purpose'    => 'Vaccines & cold-chain storage',
            'amount'     => 500000,
            'status'     => 'disbursed',
        ])->assertRedirect();

        $rows = $service->buildDashboard(['department' => 'health'])['recipients'];
        $this->assertCount(1, $rows);
        $obrId = $rows[0]['id'];
        $this->assertSame('obr_pending', $rows[0]['status']);

        // Treasurer cannot release cash BEFORE Budget Office certifies OBR
        $this->actingAs($treasurer)->post("/treasury/budget/expenses/{$obrId}/release-cash", [
            'cash_ref' => 'CHK-PREMATURE',
        ])->assertSessionHasErrors('cash');

        // 7. Budget Office certifies OBR (moves obr_pending -> obligated)
        $this->actingAs($budgetOfficer)->post("/treasury/budget/expenses/{$obrId}/certify-obr")->assertRedirect();
        $certifiedRow = $service->buildDashboard(['department' => 'health'])['recipients'][0];
        $this->assertSame('obligated', $certifiedRow['status']);

        // 8. City Treasurer releases actual cash (moves obligated -> disbursed)
        $this->actingAs($treasurer)->post("/treasury/budget/expenses/{$obrId}/release-cash", [
            'cash_ref' => 'CHK-2027-00123',
        ])->assertRedirect();

        $disbursedRow = $service->buildDashboard(['department' => 'health'])['recipients'][0];
        $this->assertSame('disbursed', $disbursedRow['status']);
        $this->assertSame('CHK-2027-00123', $disbursedRow['treasury_cash_ref']);
    }

    public function test_admin_can_set_municipal_ceiling_and_export_csv(): void
    {
        $barangay = $this->barangay('Concepcion Grande');
        $admin = $this->userWithRole('admin', $barangay);
        $treasury = $this->userWithRole('treasury', $barangay);

        $program = AssistanceProgram::create([
            'code'             => 'EDU-TEST-2026',
            'name'             => 'Naga Educational Assistance',
            'module'           => 'educational',
            'agency'           => 'Lingkod Naga',
            'budget_allocated' => 500000.00,
            'is_active'        => true,
        ]);

        $this->actingAs($admin)->patch('/treasury/budget/allocations', [
            'fiscal_year' => 'FY 2026',
            'ceiling'     => 150000000,
            'allocations' => [
                'bplo'          => 6000000,
                'barangay_fund' => 22000000,
            ],
            'program_allocations' => [
                $program->id => 1250000,
            ],
        ])->assertRedirect();

        $this->assertEquals(1250000.00, (float) $program->fresh()->budget_allocated);

        $this->actingAs($treasury)->post('/treasury/budget/expenses', [
            'department' => 'bplo',
            'recipient'  => 'Naga Print Shop',
            'purpose'    => 'Business permit stickers',
            'reference'  => 'OBR-2026-088',
            'amount'     => 120000,
            'status'     => 'disbursed',
        ])->assertRedirect();

        $exportResponse = $this->actingAs($treasury)->get('/treasury/budget/export');
        $exportResponse->assertOk();
        $csvContent = $exportResponse->streamedContent();
        $this->assertStringContainsString('Naga Print Shop', $csvContent);
        $this->assertStringContainsString('OBR-2026-088', $csvContent);
    }
}
