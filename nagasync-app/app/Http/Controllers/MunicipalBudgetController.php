<?php

namespace App\Http\Controllers;

use App\Models\AssistanceProgram;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Services\MunicipalBudgetService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MunicipalBudgetController extends Controller
{
    public function __construct(private readonly MunicipalBudgetService $budgetService)
    {
    }

    public function index(Request $request)
    {
        $filters = [
            'q'          => (string) $request->string('q', ''),
            'source'     => (string) $request->string('source', 'all'),
            'department' => (string) $request->string('department', 'all'),
        ];

        $dashboard = $this->budgetService->buildDashboard($filters);
        $permissions = MunicipalBudgetService::permissionsFor($request->user());

        $allRecipients = $dashboard['recipients'];
        $perPage = 15;
        $page = max(1, (int) $request->integer('page', 1));
        $offset = ($page - 1) * $perPage;
        $paginatedRecipients = new LengthAwarePaginator(
            array_slice($allRecipients, $offset, $perPage),
            count($allRecipients),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return Inertia::render('Treasury/Budget', [
            'summary'           => $dashboard['summary'],
            'ordinance'         => $dashboard['ordinance'],
            'proposals'         => $dashboard['proposals'],
            'whereItGoes'       => $dashboard['whereItGoes'],
            'departments'       => $dashboard['departments'],
            'programs'          => $dashboard['programs'],
            'departmentOptions' => $dashboard['departmentOptions'],
            'recipients'        => $paginatedRecipients,
            'barangays'         => Barangay::orderBy('name')->pluck('name')->values()->all(),
            'filters'           => $filters,
            'permissions'       => $permissions,
        ]);
    }

    public function updateAllocations(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_edit_allocations'], 403, 'Only the City Budget Office or Administrator can edit allocations.');

        $validDepartments = array_keys(MunicipalBudgetService::departmentLabels());

        $data = $request->validate([
            'fiscal_year'           => ['nullable', 'string', 'max:32'],
            'ceiling'               => ['required', 'numeric', 'min:0'],
            'allocations'           => ['required', 'array'],
            'allocations.*'         => ['required', 'numeric', 'min:0'],
            'program_allocations'   => ['nullable', 'array'],
            'program_allocations.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $filteredAllocations = [];
        foreach ($data['allocations'] as $key => $amount) {
            if (in_array((string) $key, $validDepartments, true)) {
                $filteredAllocations[(string) $key] = (float) $amount;
            }
        }

        $saved = $this->budgetService->setCeilingAndAllocations(
            (float) $data['ceiling'],
            $filteredAllocations,
            $data['fiscal_year'] ?? null
        );

        $updatedPrograms = [];
        foreach (($data['program_allocations'] ?? []) as $programId => $amount) {
            if ($amount === null) {
                continue;
            }
            $program = AssistanceProgram::find((int) $programId);
            if ($program) {
                $program->update(['budget_allocated' => round((float) $amount, 2)]);
                $updatedPrograms[$program->code] = (float) $amount;
            }
        }

        $this->audit($request, 'municipal_budget.allocations_updated', 'MunicipalBudget', [
            'fiscal_year'         => $saved['fiscal_year'],
            'ceiling'             => $saved['ceiling'],
            'allocations'         => $filteredAllocations,
            'program_allocations' => $updatedPrograms,
        ]);

        return back()->with('success', 'Municipal budget ceiling and department allocations updated.');
    }

    public function storeProposal(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_propose'], 403, 'You are not authorized to submit a department budget proposal.');

        $validDepartments = array_keys(MunicipalBudgetService::departmentLabels());

        $data = $request->validate([
            'fiscal_year'     => ['nullable', 'string', 'max:32'],
            'department'      => ['required', 'string', Rule::in($validDepartments)],
            'proposed_amount' => ['required', 'numeric', 'min:1'],
            'purpose'         => ['required', 'string', 'max:240'],
            'justification'   => ['nullable', 'string', 'max:1000'],
        ]);

        // Department clerks & barangay staff submit for their own assigned office unless Admin/Budget Office
        if (!$perms['can_consolidate_lep'] && $perms['user_department']) {
            $data['department'] = $perms['user_department'];
        }

        $proposal = $this->budgetService->submitProposal(
            $data,
            $request->user()?->name ?? 'Department Head'
        );

        $this->audit($request, 'municipal_budget.proposal_submitted', 'BudgetProposal', $proposal);

        return back()->with('success', "Budget proposal {$proposal['id']} submitted for {$proposal['department_label']}.");
    }

    public function reviewProposal(Request $request, string $id)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_consolidate_lep'], 403, 'Only the City Budget Office can review and consolidate proposals into the LEP.');

        $data = $request->validate([
            'decision'           => ['required', Rule::in(['consolidate', 'return'])],
            'recommended_amount' => ['nullable', 'numeric', 'min:0'],
            'review_note'        => ['nullable', 'string', 'max:300'],
        ]);

        $proposal = $this->budgetService->reviewProposalByBudgetOffice(
            $id,
            $data['decision'],
            isset($data['recommended_amount']) ? (float) $data['recommended_amount'] : null,
            $data['review_note'] ?? null,
            $request->user()?->name ?? 'City Budget Office'
        );

        $this->audit($request, 'municipal_budget.proposal_reviewed', 'BudgetProposal', $proposal);

        $verb = $data['decision'] === 'consolidate' ? 'consolidated into Local Expenditure Program (LEP)' : 'returned to department for revision';
        return back()->with('success', "Proposal {$proposal['id']} {$verb}.");
    }

    public function submitToCouncil(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_submit_council'], 403, "Only the Office of the Mayor or Administrator can submit the LEP to the Sangguniang Panlungsod.");

        $data = $request->validate([
            'fiscal_year' => ['nullable', 'string', 'max:32'],
        ]);

        $saved = $this->budgetService->submitLepToCouncil(
            $request->user()?->name ?? 'Office of the Mayor',
            $data['fiscal_year'] ?? null
        );

        $this->audit($request, 'municipal_budget.submitted_to_council', 'MunicipalBudget', $saved['ordinance']);

        return back()->with('success', 'Consolidated Local Expenditure Program (LEP) submitted to the Sangguniang Panlungsod.');
    }

    public function enactOrdinance(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_enact_ordinance'], 403, 'Only the Administrator / City Council Secretariat can enact the Appropriation Ordinance.');

        $validDepartments = array_keys(MunicipalBudgetService::departmentLabels());

        $data = $request->validate([
            'ordinance_number'    => ['required', 'string', 'max:80'],
            'approved_amounts'    => ['nullable', 'array'],
            'approved_amounts.*'  => ['nullable', 'numeric', 'min:0'],
            'initialize_quarter'  => ['nullable', 'boolean'],
        ]);

        $filtered = [];
        foreach (($data['approved_amounts'] ?? []) as $dept => $amt) {
            if (in_array((string) $dept, $validDepartments, true) && $amt !== null) {
                $filtered[(string) $dept] = (float) $amt;
            }
        }

        $saved = $this->budgetService->enactAppropriationOrdinance(
            $data['ordinance_number'],
            $filtered,
            (bool) ($data['initialize_quarter'] ?? true)
        );

        $this->audit($request, 'municipal_budget.ordinance_enacted', 'MunicipalBudget', $saved['ordinance']);

        return back()->with('success', "Appropriation Ordinance {$saved['ordinance']['ordinance_number']} enacted. City Budget Office may now release department allotments.");
    }

    public function startCycle(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_edit_allocations'], 403, 'Only the City Budget Office or Administrator can start a new preparation cycle.');

        $data = $request->validate([
            'fiscal_year' => ['required', 'string', 'max:32'],
        ]);

        $saved = $this->budgetService->startNewPreparationCycle($data['fiscal_year']);
        $this->audit($request, 'municipal_budget.cycle_started', 'MunicipalBudget', ['fiscal_year' => $saved['fiscal_year']]);

        return back()->with('success', "Opened {$saved['fiscal_year']} budget preparation cycle for department proposals.");
    }

    public function releaseAllotment(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_release_allotment'], 403, 'Only the City Budget Office can release department allotments.');

        $validDepartments = array_keys(MunicipalBudgetService::departmentLabels());

        $data = $request->validate([
            'department' => ['required', 'string', Rule::in($validDepartments)],
            'amount'     => ['required', 'numeric', 'min:0'],
            'quarter'    => ['required', 'string', 'max:40'],
        ]);

        $this->budgetService->releaseAllotment(
            $data['department'],
            (float) $data['amount'],
            $data['quarter']
        );

        $this->audit($request, 'municipal_budget.allotment_released', 'MunicipalAllotment', $data);

        $label = MunicipalBudgetService::departmentLabels()[$data['department']] ?? $data['department'];
        return back()->with('success', "Released {$data['quarter']} allotment for {$label}.");
    }

    public function storeExpense(Request $request)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_submit_obr'], 403, 'You are not authorized to submit Obligation Requests.');

        $validDepartments = array_keys(MunicipalBudgetService::departmentLabels());

        $data = $request->validate([
            'department'     => ['required', 'string', Rule::in($validDepartments)],
            'recipient'      => ['required', 'string', 'max:180'],
            'recipient_type' => ['nullable', 'string', 'max:80'],
            'purpose'        => ['required', 'string', 'max:240'],
            'reference'      => ['nullable', 'string', 'max:80'],
            'barangay'       => ['nullable', 'string', 'max:120'],
            'amount'         => ['required', 'numeric', 'min:1'],
            'status'         => ['nullable', Rule::in(['obr_pending', 'obligated', 'disbursed'])],
            'spent_at'       => ['nullable', 'date'],
        ]);

        // Enforce RA 7160 separation of powers on submitted status
        $requestedStatus = $data['status'] ?? 'obr_pending';
        if ($requestedStatus === 'disbursed' && !$perms['can_release_cash']) {
            $requestedStatus = $perms['can_certify_obr'] ? 'obligated' : 'obr_pending';
        } elseif ($requestedStatus === 'obligated' && !$perms['can_certify_obr']) {
            $requestedStatus = 'obr_pending';
        }
        $data['status'] = $requestedStatus;

        if (!$perms['can_certify_obr'] && !$perms['can_release_cash'] && $perms['user_department']) {
            $data['department'] = $perms['user_department'];
        }

        $entry = $this->budgetService->recordExpense(
            $data,
            $request->user()?->name ?? 'Treasury / Staff'
        );

        $this->audit($request, 'municipal_budget.expense_recorded', 'MunicipalExpense', $entry);

        $msg = match ($entry['status']) {
            'obr_pending' => "Obligation Request {$entry['reference']} submitted for City Budget Office fund verification.",
            'obligated'   => "OBR {$entry['reference']} certified by Budget Office and queued for City Treasurer cash release.",
            default       => "Recorded disbursed expense {$entry['reference']} to {$entry['recipient']}.",
        };

        return back()->with('success', $msg);
    }

    public function certifyObr(Request $request, string $id)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_certify_obr'], 403, 'Only the City Budget Office can certify Obligation Requests (OBR).');

        $entry = $this->budgetService->certifyObr(
            $id,
            $request->user()?->name ?? 'City Budget Office'
        );

        $this->audit($request, 'municipal_budget.obr_certified', 'MunicipalExpense', $entry);

        return back()->with('success', "OBR {$entry['reference']} certified as unobligated & ready for City Treasurer cash release.");
    }

    public function releaseCash(Request $request, string $id)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_release_cash'], 403, 'RA 7160 Cash Custody: Only the City Treasurer can release actual cash.');

        $data = $request->validate([
            'cash_ref' => ['nullable', 'string', 'max:80'],
        ]);

        $entry = $this->budgetService->releaseCashForObr(
            $id,
            $data['cash_ref'] ?? null,
            $request->user()?->name ?? 'City Treasurer'
        );

        $this->audit($request, 'municipal_budget.cash_released', 'MunicipalExpense', $entry);

        return back()->with('success', "Cash released ({$entry['treasury_cash_ref']}) to {$entry['recipient']}.");
    }

    public function destroyExpense(Request $request, string $id)
    {
        $perms = MunicipalBudgetService::permissionsFor($request->user());
        abort_unless($perms['can_edit_allocations'] || $perms['can_release_cash'], 403);

        if (!$this->budgetService->deleteExpense($id)) {
            return back()->withErrors(['expense' => 'Expense record could not be deleted or belongs to a locked program ledger.']);
        }

        $this->audit($request, 'municipal_budget.expense_deleted', 'MunicipalExpense', ['deleted_id' => $id]);

        return back()->with('success', 'Departmental expense entry removed.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'q'          => (string) $request->string('q', ''),
            'source'     => (string) $request->string('source', 'all'),
            'department' => (string) $request->string('department', 'all'),
        ];

        $dashboard = $this->budgetService->buildDashboard($filters);

        return response()->streamDownload(function () use ($dashboard) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Reference', 'Date', 'Source', 'Department / Office',
                'Recipient', 'Recipient Type', 'Purpose / Program',
                'Barangay', 'Status', 'Amount (PHP)', 'Budget Certifier', 'Treasury Disburser', 'Recorded By',
            ]);

            foreach ($dashboard['recipients'] as $row) {
                fputcsv($out, [
                    $row['reference'],
                    $row['date'],
                    $row['source_label'],
                    $row['department_label'],
                    $row['recipient'],
                    $row['recipient_type'],
                    $row['program_or_purpose'],
                    $row['barangay'],
                    $row['status'],
                    number_format((float) $row['amount'], 2, '.', ''),
                    $row['obr_certified_by'] ?? '',
                    $row['disbursed_by'] ?? '',
                    $row['recorded_by'],
                ]);
            }

            fclose($out);
        }, 'nagasync-municipal-budget-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function audit(Request $request, string $action, string $type, array $values): void
    {
        AuditLog::create([
            'user_id'        => $request->user()?->id,
            'action'         => $action,
            'auditable_type' => $type,
            'auditable_id'   => 1,
            'new_values'     => $values,
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);
    }
}
