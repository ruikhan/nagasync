<?php

namespace App\Services;

use App\Models\AssistanceApplication;
use App\Models\AssistanceProgram;
use App\Models\MunicipalPayment;
use App\Models\SectoralPayrollItem;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages the City of Naga municipal budget lifecycle in compliance with the Philippine
 * Local Government Code of 1991 (Republic Act No. 7160):
 *   1. Preparation: Department Budget Proposals -> City Budget Office LEP Consolidation -> Mayor's Submission
 *   2. Authorization: Sangguniang Panlungsod (City Council) Appropriation Ordinance Approval
 *   3. Execution: Budget Office Allotment Releases & OBR Certification -> City Treasurer Cash Release
 */
class MunicipalBudgetService
{
    public const STORAGE_PATH = 'municipal_budget.json';

    public const ORDINANCES_STATUSES = [
        'preparation',
        'lep_consolidated',
        'submitted_to_council',
        'ordinance_approved',
    ];

    public const EXTRA_DEPARTMENTS = [
        'barangay_fund' => [
            'label'     => 'Barangay Operations & Grants Fund',
            'category'  => 'Barangay & Reserve',
            'allocated' => 18000000.00,
            'head_note' => 'Annual IRA counterparts, barangay hall projects & community clearances subsidy',
        ],
        'contingency' => [
            'label'     => 'DRRMO / Calamity & Quick Response Reserve',
            'category'  => 'Barangay & Reserve',
            'allocated' => 6000000.00,
            'head_note' => '5% statutory disaster risk reduction, rescue dispatch & emergency relief reserve',
        ],
    ];

    public const DEFAULT_ALLOCATIONS = [
        'mayor'       => 12000000.00,
        'treasurer'   => 7500000.00,
        'bplo'        => 4500000.00,
        'budget'      => 3500000.00,
        'cswdo'       => 14000000.00,
        'lingkod'     => 6500000.00,
        'health'      => 11000000.00,
        'engineering' => 13500000.00,
        'zoning'      => 3200000.00,
        'bfp'         => 4000000.00,
        'osca'        => 5500000.00,
        'pdao'        => 3800000.00,
        'general'     => 4000000.00,
    ];

    public const OFFICE_CATEGORIES = [
        'mayor'       => 'City Hall Executive & Finance',
        'treasurer'   => 'City Hall Executive & Finance',
        'budget'      => 'City Hall Executive & Finance',
        'bplo'        => 'Regulatory, Health & Infrastructure',
        'zoning'      => 'Regulatory, Health & Infrastructure',
        'health'      => 'Regulatory, Health & Infrastructure',
        'engineering' => 'Regulatory, Health & Infrastructure',
        'bfp'         => 'Regulatory, Health & Infrastructure',
        'general'     => 'City Hall Executive & Finance',
        'cswdo'       => 'Social Welfare & Sectoral Services',
        'lingkod'     => 'Social Welfare & Sectoral Services',
        'osca'        => 'Social Welfare & Sectoral Services',
        'pdao'        => 'Social Welfare & Sectoral Services',
    ];

    public const OFFICE_NOTES = [
        'mayor'       => 'Executive governance, LEP submission to City Council & citywide directives',
        'treasurer'   => 'Cash custody, fee collections & final disbursement release after Budget OBR certification',
        'budget'      => 'LEP consolidation, quarterly allotment releases & OBR fund availability verification',
        'bplo'        => 'Business permit licensing, enterprise inspections & trade development',
        'zoning'      => 'Comprehensive land use, locational clearances & urban planning',
        'health'      => 'City Health Office, sanitation permits & medical outreach',
        'engineering' => 'Public works, road maintenance & building structural inspections',
        'bfp'         => 'Fire safety enforcement, rescue gear & station readiness',
        'general'     => 'City Hall facilities, utilities, supplies & fleet operations',
        'cswdo'       => 'Social case management, AICS, 4Ps & community welfare',
        'lingkod'     => 'Livelihood, scholarships & citizen frontline desk services',
        'osca'        => 'Senior citizen welfare, IDs & local pension support',
        'pdao'        => 'Persons with Disability affairs, assistive devices & pensions',
    ];

    public static function departmentLabels(): array
    {
        $labels = [];
        foreach (DepartmentAccess::CITY_LABELS as $key => $meta) {
            $labels[$key] = is_array($meta) ? ($meta['name'] ?? $key) : (string) $meta;
        }
        foreach (self::EXTRA_DEPARTMENTS as $key => $meta) {
            $labels[$key] = $meta['label'];
        }

        return $labels;
    }

    /**
     * Resolve fine-grained RA 7160 separation-of-duties permissions for the authenticated user.
     */
    public static function permissionsFor(?User $user): array
    {
        if (!$user) {
            return [
                'can_propose'           => false,
                'can_consolidate_lep'   => false,
                'can_submit_council'    => false,
                'can_enact_ordinance'   => false,
                'can_release_allotment' => false,
                'can_submit_obr'        => false,
                'can_certify_obr'       => false,
                'can_release_cash'      => false,
                'can_edit_allocations'  => false,
                'user_department'       => null,
                'role_badge'            => 'Viewer',
            ];
        }

        $role = (string) $user->role;
        $office = (string) ($user->office ?: 'general');
        $isAdmin = $role === 'admin';
        $isBudgetOffice = $role === 'city_staff' && $office === 'budget';
        $isMayorOffice = $role === 'city_staff' && $office === 'mayor';
        $isTreasurer = $role === 'treasury' || ($role === 'city_staff' && $office === 'treasurer');

        $roleBadge = match (true) {
            $isAdmin        => 'City Administrator (Full Governance)',
            $isBudgetOffice => 'City Budget Office (LEP · Allotments · OBR Certification)',
            $isMayorOffice  => 'Office of the Mayor (LEP Review & Council Submission)',
            $isTreasurer    => 'City Treasurer (Cash Custody & Disbursement Release)',
            $role === 'city_staff' => (self::departmentLabels()[$office] ?? 'City Hall Department') . ' (Proposal & OBR Originator)',
            default         => ucfirst(str_replace('_', ' ', $role)),
        };

        return [
            'can_propose'           => $isAdmin || in_array($role, ['city_staff', 'barangay_staff'], true),
            'can_consolidate_lep'   => $isAdmin || $isBudgetOffice,
            'can_submit_council'    => $isAdmin || $isMayorOffice,
            'can_enact_ordinance'   => $isAdmin,
            'can_release_allotment' => $isAdmin || $isBudgetOffice,
            'can_submit_obr'        => $isAdmin || $isBudgetOffice || $role === 'city_staff' || $isTreasurer,
            'can_certify_obr'       => $isAdmin || $isBudgetOffice,
            'can_release_cash'      => $isAdmin || $isTreasurer,
            'can_edit_allocations'  => $isAdmin || $isBudgetOffice,
            'user_department'       => $role === 'city_staff' ? $office : ($role === 'barangay_staff' ? 'barangay_fund' : null),
            'role_badge'            => $roleBadge,
        ];
    }

    public function loadState(): array
    {
        $defaults = $this->defaultState();

        if (!Storage::disk('local')->exists(self::STORAGE_PATH)) {
            return $defaults;
        }

        $decoded = json_decode(Storage::disk('local')->get(self::STORAGE_PATH), true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $allocations = array_merge(
            $defaults['allocations'],
            is_array($decoded['allocations'] ?? null) ? $decoded['allocations'] : []
        );

        // Ensure existing deployments without `allotments` keep their active allocations released
        $allotments = [];
        $rawAllotments = is_array($decoded['allotments'] ?? null) ? $decoded['allotments'] : null;
        foreach (array_keys(self::departmentLabels()) as $key) {
            if ($rawAllotments !== null && isset($rawAllotments[$key]) && is_array($rawAllotments[$key])) {
                $allotments[$key] = [
                    'released' => round(max(0.0, (float) ($rawAllotments[$key]['released'] ?? 0)), 2),
                    'quarter'  => (string) ($rawAllotments[$key]['quarter'] ?? 'Q1-Q4'),
                ];
            } else {
                $allotments[$key] = [
                    'released' => round(max(0.0, (float) ($allocations[$key] ?? 0)), 2),
                    'quarter'  => 'Q1-Q4',
                ];
            }
        }

        $ordinance = array_merge(
            $defaults['ordinance'],
            is_array($decoded['ordinance'] ?? null) ? $decoded['ordinance'] : []
        );

        return [
            'fiscal_year' => (string) ($decoded['fiscal_year'] ?? $defaults['fiscal_year']),
            'ceiling'     => max(0.0, (float) ($decoded['ceiling'] ?? $defaults['ceiling'])),
            'ordinance'   => $ordinance,
            'allocations' => $allocations,
            'allotments'  => $allotments,
            'proposals'   => is_array($decoded['proposals'] ?? null) ? array_values($decoded['proposals']) : [],
            'expenses'    => is_array($decoded['expenses'] ?? null) ? array_values($decoded['expenses']) : [],
        ];
    }

    public function saveState(array $state): array
    {
        $clean = [
            'fiscal_year' => (string) ($state['fiscal_year'] ?? 'FY 2026'),
            'ceiling'     => round(max(0.0, (float) ($state['ceiling'] ?? 120000000.0)), 2),
            'ordinance'   => $state['ordinance'] ?? $this->defaultState()['ordinance'],
            'allocations' => collect($state['allocations'] ?? [])
                ->map(fn ($v) => round(max(0.0, (float) $v), 2))
                ->all(),
            'allotments'  => collect($state['allotments'] ?? [])
                ->map(fn ($a) => [
                    'released' => round(max(0.0, (float) ($a['released'] ?? 0)), 2),
                    'quarter'  => (string) ($a['quarter'] ?? 'Q1'),
                ])
                ->all(),
            'proposals'   => array_values($state['proposals'] ?? []),
            'expenses'    => array_values($state['expenses'] ?? []),
        ];

        Storage::disk('local')->put(self::STORAGE_PATH, json_encode($clean, JSON_PRETTY_PRINT));

        return $clean;
    }

    /**
     * Direct update of ordinance ceiling and per-department allocations (used by Admin / Budget Office).
     */
    public function setCeilingAndAllocations(float $ceiling, array $allocations, ?string $fiscalYear = null): array
    {
        $state = $this->loadState();
        $state['ceiling'] = round(max(0.0, $ceiling), 2);
        if ($fiscalYear !== null && trim($fiscalYear) !== '') {
            $state['fiscal_year'] = trim($fiscalYear);
        }

        $validKeys = array_keys(self::departmentLabels());
        foreach ($allocations as $key => $amount) {
            if (in_array($key, $validKeys, true) && is_numeric($amount)) {
                $val = round(max(0.0, (float) $amount), 2);
                $state['allocations'][$key] = $val;
                // Keep released allotment bounded to new appropriation; initialize if matching full mode
                if (($state['allotments'][$key]['quarter'] ?? 'Q1-Q4') === 'Q1-Q4') {
                    $state['allotments'][$key]['released'] = $val;
                } else {
                    $state['allotments'][$key]['released'] = min($state['allotments'][$key]['released'] ?? 0.0, $val);
                }
            }
        }

        return $this->saveState($state);
    }

    // -------------------------------------------------------------------------
    // Stage 1: Preparation (Department Proposals -> Budget Office LEP -> Mayor)
    // -------------------------------------------------------------------------

    public function submitProposal(array $payload, string $submittedBy): array
    {
        $state = $this->loadState();
        $labels = self::departmentLabels();
        $dept = (string) $payload['department'];
        $proposed = round((float) $payload['proposed_amount'], 2);

        $proposal = [
            'id'                        => 'PROP-' . strtoupper(Str::random(6)),
            'fiscal_year'               => trim((string) ($payload['fiscal_year'] ?? $state['fiscal_year'])),
            'department'                => $dept,
            'department_label'          => $labels[$dept] ?? $dept,
            'proposed_amount'           => $proposed,
            'budget_office_recommended' => $proposed,
            'ordinance_approved_amount' => null,
            'purpose'                   => trim((string) $payload['purpose']),
            'justification'             => trim((string) ($payload['justification'] ?? '')),
            'status'                    => 'submitted',
            'submitted_by'              => $submittedBy,
            'submitted_at'              => now()->format('Y-m-d H:i'),
            'reviewed_by'               => null,
            'review_note'               => null,
        ];

        array_unshift($state['proposals'], $proposal);
        $this->saveState($state);

        return $proposal;
    }

    public function reviewProposalByBudgetOffice(string $proposalId, string $decision, ?float $recommendedAmount, ?string $note, string $reviewer): array
    {
        $state = $this->loadState();
        $found = null;

        foreach ($state['proposals'] as &$prop) {
            if (($prop['id'] ?? '') === $proposalId) {
                if ($decision === 'consolidate') {
                    $prop['status'] = 'consolidated_lep';
                    $prop['budget_office_recommended'] = round(max(0.0, $recommendedAmount ?? (float) $prop['proposed_amount']), 2);
                } else {
                    $prop['status'] = 'returned';
                }
                $prop['reviewed_by'] = $reviewer;
                $prop['review_note'] = $note ? trim($note) : null;
                $found = $prop;
                break;
            }
        }
        unset($prop);

        if (!$found) {
            throw ValidationException::withMessages(['proposal' => 'Budget proposal record not found.']);
        }

        if ($decision === 'consolidate' && $state['ordinance']['status'] === 'preparation') {
            $state['ordinance']['status'] = 'lep_consolidated';
            $state['ordinance']['lep_consolidated_by'] = $reviewer;
            $state['ordinance']['lep_consolidated_at'] = now()->format('Y-m-d H:i');
        }

        $this->saveState($state);
        return $found;
    }

    public function submitLepToCouncil(string $mayorName, ?string $fiscalYear = null): array
    {
        $state = $this->loadState();

        $consolidated = array_filter($state['proposals'], fn ($p) => ($p['status'] ?? '') === 'consolidated_lep');
        if (empty($consolidated) && $state['ordinance']['status'] !== 'lep_consolidated') {
            // Allow Mayor to advance consolidated proposals or existing LEP draft
            foreach ($state['proposals'] as &$p) {
                if (($p['status'] ?? '') === 'submitted') {
                    $p['status'] = 'submitted_to_council';
                }
            }
            unset($p);
        } else {
            foreach ($state['proposals'] as &$p) {
                if (($p['status'] ?? '') === 'consolidated_lep') {
                    $p['status'] = 'submitted_to_council';
                }
            }
            unset($p);
        }

        if ($fiscalYear) {
            $state['fiscal_year'] = trim($fiscalYear);
        }
        $state['ordinance']['status'] = 'submitted_to_council';
        $state['ordinance']['submitted_by_mayor'] = $mayorName;
        $state['ordinance']['submitted_to_council_at'] = now()->format('Y-m-d H:i');

        return $this->saveState($state);
    }

    // -------------------------------------------------------------------------
    // Stage 2: Authorization (Sangguniang Panlungsod Appropriation Ordinance)
    // -------------------------------------------------------------------------

    public function enactAppropriationOrdinance(string $ordinanceNumber, array $approvedAmounts = [], bool $resetAllotmentsToFirstQuarter = true): array
    {
        $state = $this->loadState();
        $validKeys = array_keys(self::departmentLabels());

        // Apply consolidated proposals waiting for council if not explicitly overridden
        foreach ($state['proposals'] as &$p) {
            if (in_array($p['status'] ?? '', ['consolidated_lep', 'submitted_to_council'], true)) {
                $dept = (string) $p['department'];
                $amt = isset($approvedAmounts[$dept])
                    ? round(max(0.0, (float) $approvedAmounts[$dept]), 2)
                    : (float) ($p['budget_office_recommended'] ?? $p['proposed_amount']);
                $p['ordinance_approved_amount'] = $amt;
                $p['status'] = 'ordinance_approved';
                if (!isset($approvedAmounts[$dept])) {
                    $approvedAmounts[$dept] = $amt;
                }
            }
        }
        unset($p);

        foreach ($approvedAmounts as $key => $amount) {
            if (in_array((string) $key, $validKeys, true) && is_numeric($amount)) {
                $cap = round(max(0.0, (float) $amount), 2);
                $state['allocations'][$key] = $cap;
                if ($resetAllotmentsToFirstQuarter) {
                    $state['allotments'][$key] = [
                        'released' => round($cap * 0.25, 2),
                        'quarter'  => 'Q1 (25%)',
                    ];
                }
            }
        }

        $totalAuthorized = round(array_sum(array_map('floatval', $state['allocations'])), 2);
        if ($totalAuthorized > $state['ceiling']) {
            $state['ceiling'] = $totalAuthorized;
        }

        $state['ordinance']['status'] = 'ordinance_approved';
        $state['ordinance']['ordinance_number'] = trim($ordinanceNumber) ?: ('Ordinance No. ' . now()->format('Y') . '-001');
        $state['ordinance']['approved_at'] = now()->format('Y-m-d H:i');

        return $this->saveState($state);
    }

    public function startNewPreparationCycle(string $newFiscalYear): array
    {
        $state = $this->loadState();
        $state['fiscal_year'] = trim($newFiscalYear);
        $state['ordinance'] = [
            'status'                  => 'preparation',
            'ordinance_number'        => null,
            'lep_consolidated_by'     => null,
            'lep_consolidated_at'     => null,
            'submitted_by_mayor'      => null,
            'submitted_to_council_at' => null,
            'approved_at'             => null,
        ];

        return $this->saveState($state);
    }

    // -------------------------------------------------------------------------
    // Stage 3: Execution (Budget Office Allotments & OBR -> Treasurer Cash)
    // -------------------------------------------------------------------------

    public function releaseAllotment(string $deptKey, float $amount, string $quarter): array
    {
        $state = $this->loadState();
        if (($state['ordinance']['status'] ?? '') !== 'ordinance_approved') {
            throw ValidationException::withMessages([
                'allotment' => 'RA 7160 Legal Limit: Funds cannot be allotted until the Sangguniang Panlungsod enacts the Appropriation Ordinance.',
            ]);
        }

        $ordinanceCap = (float) ($state['allocations'][$deptKey] ?? 0.0);
        if ($ordinanceCap <= 0) {
            throw ValidationException::withMessages([
                'allotment' => 'This department has no authorized appropriation in the current Appropriation Ordinance.',
            ]);
        }

        $rounded = round(max(0.0, $amount), 2);
        if ($rounded > $ordinanceCap) {
            throw ValidationException::withMessages([
                'amount' => 'Allotment release cannot exceed the Ordinance-approved ceiling of ₱' . number_format($ordinanceCap, 2) . '.',
            ]);
        }

        $state['allotments'][$deptKey] = [
            'released' => $rounded,
            'quarter'  => trim($quarter) ?: 'Q1-Q4',
        ];

        return $this->saveState($state);
    }

    public function recordExpense(array $payload, string $recordedBy, bool $strictOrdinanceCheck = true): array
    {
        $state = $this->loadState();
        $labels = self::departmentLabels();
        $dept = (string) $payload['department'];
        $amount = round((float) $payload['amount'], 2);
        $status = in_array($payload['status'] ?? 'obr_pending', ['obr_pending', 'obligated', 'disbursed'], true)
            ? $payload['status']
            : 'obr_pending';

        if ($strictOrdinanceCheck && in_array($status, ['obligated', 'disbursed'], true)) {
            $this->assertSufficientAllotment($state, $dept, $amount);
        }

        $entry = [
            'id'                 => 'EXP-' . strtoupper(Str::random(6)),
            'reference'          => trim((string) ($payload['reference'] ?? '')) ?: ('OBR-' . now()->format('Ymd') . '-' . rand(100, 999)),
            'department'         => $dept,
            'department_label'   => $labels[$dept] ?? $dept,
            'recipient'          => trim((string) $payload['recipient']),
            'recipient_type'     => trim((string) ($payload['recipient_type'] ?? 'Vendor / Supplier')),
            'purpose'            => trim((string) $payload['purpose']),
            'barangay'           => trim((string) ($payload['barangay'] ?? '')) ?: 'Citywide',
            'amount'             => $amount,
            'status'             => $status,
            'spent_at'           => (string) ($payload['spent_at'] ?? now()->format('Y-m-d')),
            'recorded_by'        => $recordedBy,
            'obr_certified_by'   => $status === 'obr_pending' ? null : $recordedBy,
            'obr_certified_at'   => $status === 'obr_pending' ? null : now()->format('Y-m-d H:i'),
            'treasury_cash_ref'  => $status === 'disbursed' ? (trim((string) ($payload['reference'] ?? '')) ?: 'CHK-' . rand(10000, 99999)) : null,
            'disbursed_by'       => $status === 'disbursed' ? $recordedBy : null,
            'disbursed_at'       => $status === 'disbursed' ? now()->format('Y-m-d H:i') : null,
            'created_at'         => now()->toIso8601String(),
        ];

        array_unshift($state['expenses'], $entry);
        $this->saveState($state);

        return $entry;
    }

    public function certifyObr(string $expenseId, string $budgetOfficerName): array
    {
        $state = $this->loadState();
        $found = null;

        foreach ($state['expenses'] as &$exp) {
            if (($exp['id'] ?? '') === $expenseId) {
                if (($exp['status'] ?? '') !== 'obr_pending') {
                    throw ValidationException::withMessages(['obr' => 'Only pending Obligation Requests can be certified.']);
                }
                $this->assertSufficientAllotment($state, (string) $exp['department'], (float) $exp['amount']);
                $exp['status'] = 'obligated';
                $exp['obr_certified_by'] = $budgetOfficerName;
                $exp['obr_certified_at'] = now()->format('Y-m-d H:i');
                $found = $exp;
                break;
            }
        }
        unset($exp);

        if (!$found) {
            throw ValidationException::withMessages(['obr' => 'Obligation Request not found.']);
        }

        $this->saveState($state);
        return $found;
    }

    public function releaseCashForObr(string $expenseId, ?string $cashRef, string $treasurerName): array
    {
        $state = $this->loadState();
        $found = null;

        foreach ($state['expenses'] as &$exp) {
            if (($exp['id'] ?? '') === $expenseId) {
                if (($exp['status'] ?? '') !== 'obligated') {
                    throw ValidationException::withMessages([
                        'cash' => 'City Treasurer can only release cash after the City Budget Office has certified the Obligation Request (OBR).',
                    ]);
                }
                $exp['status'] = 'disbursed';
                $exp['treasury_cash_ref'] = trim((string) $cashRef) ?: ('CHK-' . now()->format('Ymd') . '-' . rand(100, 999));
                $exp['disbursed_by'] = $treasurerName;
                $exp['disbursed_at'] = now()->format('Y-m-d H:i');
                $found = $exp;
                break;
            }
        }
        unset($exp);

        if (!$found) {
            throw ValidationException::withMessages(['cash' => 'Certified OBR entry not found.']);
        }

        $this->saveState($state);
        return $found;
    }

    public function deleteExpense(string $id): bool
    {
        $state = $this->loadState();
        $before = count($state['expenses']);
        $state['expenses'] = array_values(array_filter(
            $state['expenses'],
            fn ($item) => (string) ($item['id'] ?? '') !== $id
        ));

        if (count($state['expenses']) === $before) {
            return false;
        }

        $this->saveState($state);
        return true;
    }

    /**
     * Build complete municipal budget overview, RA 7160 workflow state, department breakdown, program funds, and recipients ledger.
     */
    public function buildDashboard(array $filters = []): array
    {
        $state = $this->loadState();
        $labels = self::departmentLabels();

        $programs = AssistanceProgram::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->map(fn (AssistanceProgram $p) => [
                'id'               => $p->id,
                'code'             => $p->code,
                'name'             => $p->name,
                'module'           => $p->module,
                'agency'           => $p->agency,
                'is_active'        => (bool) $p->is_active,
                'budget_allocated' => (float) $p->budget_allocated,
                'budget_reserved'  => (float) $p->budget_reserved,
                'budget_disbursed' => (float) $p->budget_disbursed,
                'remaining'        => $p->remainingBudget(),
            ])
            ->values();

        $allRecipients = $this->collectAllRecipients($state['expenses']);

        $deptSpent = [];
        $deptObligated = [];
        $deptPendingObr = [];
        $deptRecipientCount = [];

        foreach ($allRecipients as $item) {
            $k = $item['department_key'];
            $deptRecipientCount[$k] = ($deptRecipientCount[$k] ?? 0) + 1;
            if ($item['status'] === 'disbursed') {
                $deptSpent[$k] = ($deptSpent[$k] ?? 0.0) + $item['amount'];
            } elseif ($item['status'] === 'obligated') {
                $deptObligated[$k] = ($deptObligated[$k] ?? 0.0) + $item['amount'];
            } else {
                $deptPendingObr[$k] = ($deptPendingObr[$k] ?? 0.0) + $item['amount'];
            }
        }

        $departments = [];
        foreach ($labels as $key => $label) {
            $allocated = (float) ($state['allocations'][$key] ?? 0.0);
            $allotted = (float) ($state['allotments'][$key]['released'] ?? $allocated);
            $quarter = (string) ($state['allotments'][$key]['quarter'] ?? 'Q1-Q4');
            $disbursed = round((float) ($deptSpent[$key] ?? 0.0), 2);
            $obligated = round((float) ($deptObligated[$key] ?? 0.0), 2);
            $pendingObr = round((float) ($deptPendingObr[$key] ?? 0.0), 2);
            $remainingAllotment = round($allotted - $disbursed - $obligated, 2);
            $remaining = round($allocated - $disbursed - $obligated, 2);
            $utilization = $allocated > 0 ? round((($disbursed + $obligated) / $allocated) * 100, 1) : 0.0;

            $category = self::EXTRA_DEPARTMENTS[$key]['category']
                ?? (self::OFFICE_CATEGORIES[$key] ?? 'City Hall Executive & Finance');
            $note = self::EXTRA_DEPARTMENTS[$key]['head_note']
                ?? (self::OFFICE_NOTES[$key] ?? 'Municipal department operations');

            $departments[] = [
                'key'                 => $key,
                'label'               => $label,
                'category'            => $category,
                'note'                => $note,
                'allocated'           => $allocated,
                'allotted'            => $allotted,
                'allotment_quarter'   => $quarter,
                'disbursed'           => $disbursed,
                'obligated'           => $obligated,
                'pending_obr'         => $pendingObr,
                'remaining_allotment' => $remainingAllotment,
                'remaining'           => $remaining,
                'utilization'         => $utilization,
                'recipient_count'     => $deptRecipientCount[$key] ?? 0,
            ];
        }

        $totalDepartmentAllocated = round(collect($departments)->sum('allocated'), 2);
        $totalAllotted = round(collect($departments)->sum('allotted'), 2);
        $totalProgramAllocated = round($programs->sum('budget_allocated'), 2);
        $totalAllocated = round($totalDepartmentAllocated + $totalProgramAllocated, 2);

        $totalDisbursed = round(collect($allRecipients)->where('status', 'disbursed')->sum('amount'), 2);
        $totalObligated = round(collect($allRecipients)->where('status', 'obligated')->sum('amount'), 2);
        $totalObrPending = round(collect($allRecipients)->where('status', 'obr_pending')->sum('amount'), 2);

        $ceiling = (float) $state['ceiling'];
        $unallocated = round(max(0.0, $ceiling - $totalAllocated), 2);
        $overAllocated = round(max(0.0, $totalAllocated - $ceiling), 2);

        $whereItGoes = $this->buildWhereItGoes($departments, $programs->all(), $totalAllocated);

        $paidRevenueCentavos = (int) MunicipalPayment::where('status', 'paid')->sum('amount');
        $paidCount = (int) MunicipalPayment::where('status', 'paid')->count();

        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $source = (string) ($filters['source'] ?? 'all');
        $deptFilter = (string) ($filters['department'] ?? 'all');

        $filteredRecipients = array_values(array_filter($allRecipients, function (array $row) use ($q, $source, $deptFilter) {
            if ($source !== 'all' && $source !== '' && $row['source'] !== $source) {
                return false;
            }
            if ($deptFilter !== 'all' && $deptFilter !== '' && $row['department_key'] !== $deptFilter) {
                return false;
            }
            if ($q !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row['recipient'],
                    $row['reference'],
                    $row['department_label'],
                    $row['program_or_purpose'],
                    $row['barangay'],
                    $row['recipient_type'],
                ]));
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        }));

        return [
            'summary' => [
                'fiscal_year'                => $state['fiscal_year'],
                'ceiling'                    => $ceiling,
                'total_allocated'            => $totalAllocated,
                'total_department_allocated' => $totalDepartmentAllocated,
                'total_allotted'             => $totalAllotted,
                'total_program_allocated'    => $totalProgramAllocated,
                'unallocated'                => $unallocated,
                'over_allocated'             => $overAllocated,
                'total_disbursed'            => $totalDisbursed,
                'total_obligated'            => $totalObligated,
                'total_obr_pending'          => $totalObrPending,
                'remaining_from_ceiling'     => round($ceiling - $totalDisbursed - $totalObligated, 2),
                'utilization_pct'            => $ceiling > 0 ? round((($totalDisbursed + $totalObligated) / $ceiling) * 100, 1) : 0.0,
                'recipient_total_count'      => count($allRecipients),
                'collections_total'          => round($paidRevenueCentavos / 100, 2),
                'collections_count'          => $paidCount,
            ],
            'ordinance'         => $state['ordinance'],
            'proposals'         => $state['proposals'],
            'whereItGoes'       => $whereItGoes,
            'departments'       => $departments,
            'programs'          => $programs->all(),
            'recipients'        => $filteredRecipients,
            'departmentOptions' => collect($labels)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ];
    }

    private function assertSufficientAllotment(array $state, string $deptKey, float $requestedAmount): void
    {
        if (($state['ordinance']['status'] ?? '') !== 'ordinance_approved') {
            throw ValidationException::withMessages([
                'amount' => 'RA 7160 Legal Limit: No public funds may be obligated or disbursed until an Appropriation Ordinance is approved.',
            ]);
        }

        $ordinanceAlloc = (float) ($state['allocations'][$deptKey] ?? 0.0);
        $releasedAllotment = (float) ($state['allotments'][$deptKey]['released'] ?? 0.0);

        if ($ordinanceAlloc <= 0 || $releasedAllotment <= 0) {
            throw ValidationException::withMessages([
                'department' => 'This department has no released allotment under the active Appropriation Ordinance.',
            ]);
        }

        $used = 0.0;
        foreach ($state['expenses'] as $exp) {
            if (($exp['department'] ?? '') === $deptKey && in_array($exp['status'] ?? '', ['obligated', 'disbursed'], true)) {
                $used += (float) ($exp['amount'] ?? 0.0);
            }
        }

        $available = round($releasedAllotment - $used, 2);
        if ($requestedAmount > $available) {
            throw ValidationException::withMessages([
                'amount' => 'Insufficient unobligated allotment for this department (Available: ₱' . number_format(max(0, $available), 2) . '). Release an allotment tranche or adjust within the Ordinance ceiling.',
            ]);
        }
    }

    private function collectAllRecipients(array $deptExpenses): array
    {
        $rows = [];
        $labels = self::departmentLabels();

        foreach ($deptExpenses as $exp) {
            $deptKey = (string) ($exp['department'] ?? 'general');
            $rows[] = [
                'id'                 => (string) ($exp['id'] ?? Str::random(8)),
                'source'             => 'department',
                'source_label'       => 'Department Expense',
                'reference'          => (string) ($exp['reference'] ?? ''),
                'treasury_cash_ref'  => $exp['treasury_cash_ref'] ?? null,
                'recipient'          => (string) ($exp['recipient'] ?? ''),
                'recipient_type'     => (string) ($exp['recipient_type'] ?? 'Vendor / Supplier'),
                'department_key'     => $deptKey,
                'department_label'   => $labels[$deptKey] ?? ($exp['department_label'] ?? $deptKey),
                'program_or_purpose' => (string) ($exp['purpose'] ?? ''),
                'barangay'           => (string) ($exp['barangay'] ?? 'Citywide'),
                'amount'             => round((float) ($exp['amount'] ?? 0), 2),
                'status'             => (string) ($exp['status'] ?? 'disbursed'),
                'date'               => (string) ($exp['spent_at'] ?? now()->format('Y-m-d')),
                'recorded_by'        => (string) ($exp['recorded_by'] ?? 'Department Staff'),
                'obr_certified_by'   => $exp['obr_certified_by'] ?? null,
                'obr_certified_at'   => $exp['obr_certified_at'] ?? null,
                'disbursed_by'       => $exp['disbursed_by'] ?? null,
                'disbursed_at'       => $exp['disbursed_at'] ?? null,
                'can_delete'         => true,
            ];
        }

        $applications = AssistanceApplication::query()
            ->with(['program:id,name,module,agency', 'barangay:id,name', 'disburser:id,name'])
            ->whereIn('status', ['approved', 'approved_gl_cash', 'disbursed', 'released'])
            ->latest('updated_at')
            ->limit(250)
            ->get();

        foreach ($applications as $app) {
            $isDisbursed = in_array($app->status, ['disbursed', 'released'], true);
            $deptKey = $app->program?->module === 'educational' ? 'lingkod' : 'cswdo';
            $rows[] = [
                'id'                 => 'AST-' . $app->id,
                'source'             => 'assistance',
                'source_label'       => 'Assistance Grant',
                'reference'          => (string) ($app->disbursement_ref ?: $app->tracking_number),
                'treasury_cash_ref'  => $isDisbursed ? $app->disbursement_ref : null,
                'recipient'          => (string) $app->beneficiary_name,
                'recipient_type'     => strtoupper((string) $app->category) . ' Beneficiary',
                'department_key'     => $deptKey,
                'department_label'   => $labels[$deptKey] ?? 'Social Welfare & Assistance',
                'program_or_purpose' => trim(($app->program?->name ?? ucfirst((string) $app->category))
                    . ($app->partner_facility ? ' — ' . $app->partner_facility : '')),
                'barangay'           => $app->barangay?->name ?? 'Citywide',
                'amount'             => round((float) ($app->grant_amount ?? 0), 2),
                'status'             => $isDisbursed ? 'disbursed' : 'obligated',
                'date'               => ($app->disbursed_at ?? $app->updated_at ?? $app->created_at)?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'recorded_by'        => $app->disburser?->name ?? 'Treasury / Program Staff',
                'obr_certified_by'   => 'City Budget Office',
                'obr_certified_at'   => null,
                'disbursed_by'       => $isDisbursed ? ($app->disburser?->name ?? 'City Treasurer') : null,
                'disbursed_at'       => $app->disbursed_at?->format('Y-m-d H:i'),
                'can_delete'         => false,
            ];
        }

        $payrollItems = SectoralPayrollItem::query()
            ->with(['registration:id,full_name,sector_type', 'payroll:id,title,period_label', 'barangay:id,name', 'disburser:id,name'])
            ->whereIn('status', ['disbursed', 'pending'])
            ->latest('updated_at')
            ->limit(250)
            ->get();

        foreach ($payrollItems as $item) {
            $sector = $item->registration?->sector_type ?? 'senior';
            $deptKey = $sector === 'pwd' ? 'pdao' : 'osca';
            $rows[] = [
                'id'                 => 'SEC-' . $item->id,
                'source'             => 'sectoral',
                'source_label'       => 'Sectoral Pension',
                'reference'          => (string) ($item->disbursement_ref ?: ($item->payroll?->period_label ?? 'PAYROLL-' . $item->id)),
                'treasury_cash_ref'  => $item->status === 'disbursed' ? $item->disbursement_ref : null,
                'recipient'          => (string) ($item->registration?->full_name ?? 'Sectoral Beneficiary'),
                'recipient_type'     => $sector === 'pwd' ? 'PWD Pensioner' : 'Senior Citizen Pensioner',
                'department_key'     => $deptKey,
                'department_label'   => $labels[$deptKey] ?? 'Sectoral Office',
                'program_or_purpose' => (string) ($item->payroll?->title ?? 'Sectoral Pension Payroll'),
                'barangay'           => $item->barangay?->name ?? 'Citywide',
                'amount'             => round((float) $item->amount, 2),
                'status'             => $item->status === 'disbursed' ? 'disbursed' : 'obligated',
                'date'               => ($item->disbursed_at ?? $item->updated_at ?? $item->created_at)?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'recorded_by'        => $item->disburser?->name ?? 'Treasury Payroll',
                'obr_certified_by'   => 'City Budget Office',
                'obr_certified_at'   => null,
                'disbursed_by'       => $item->status === 'disbursed' ? ($item->disburser?->name ?? 'City Treasurer') : null,
                'disbursed_at'       => $item->disbursed_at?->format('Y-m-d H:i'),
                'can_delete'         => false,
            ];
        }

        usort($rows, fn ($a, $b) => strcmp($b['date'] . '|' . $b['id'], $a['date'] . '|' . $a['id']));

        return $rows;
    }

    private function buildWhereItGoes(array $departments, array $programs, float $totalAllocated): array
    {
        $buckets = [
            'City Hall Executive & Finance'       => ['color' => 'bg-indigo-500',  'allocated' => 0.0, 'spent' => 0.0],
            'Regulatory, Health & Infrastructure' => ['color' => 'bg-cyan-500',    'allocated' => 0.0, 'spent' => 0.0],
            'Social Welfare & Sectoral Services'  => ['color' => 'bg-emerald-500', 'allocated' => 0.0, 'spent' => 0.0],
            'Assistance Programs (Edu/4Ps/AICS)'  => ['color' => 'bg-amber-500',   'allocated' => 0.0, 'spent' => 0.0],
            'Barangay & Reserve'                  => ['color' => 'bg-violet-500',  'allocated' => 0.0, 'spent' => 0.0],
        ];

        foreach ($departments as $d) {
            $cat = $d['category'];
            if (isset($buckets[$cat])) {
                $buckets[$cat]['allocated'] += $d['allocated'];
                $buckets[$cat]['spent'] += ($d['disbursed'] + $d['obligated']);
            }
        }

        foreach ($programs as $p) {
            $buckets['Assistance Programs (Edu/4Ps/AICS)']['allocated'] += $p['budget_allocated'];
            $buckets['Assistance Programs (Edu/4Ps/AICS)']['spent'] += ($p['budget_disbursed'] + $p['budget_reserved']);
        }

        $result = [];
        foreach ($buckets as $label => $data) {
            $alloc = round($data['allocated'], 2);
            $result[] = [
                'label'     => $label,
                'color'     => $data['color'],
                'allocated' => $alloc,
                'spent'     => round($data['spent'], 2),
                'share_pct' => $totalAllocated > 0 ? round(($alloc / $totalAllocated) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }

    private function defaultState(): array
    {
        $allocations = self::DEFAULT_ALLOCATIONS;
        foreach (self::EXTRA_DEPARTMENTS as $key => $meta) {
            $allocations[$key] = $meta['allocated'];
        }

        $allotments = [];
        foreach ($allocations as $key => $amount) {
            $allotments[$key] = [
                'released' => $amount,
                'quarter'  => 'Q1-Q4',
            ];
        }

        return [
            'fiscal_year' => 'FY 2026',
            'ceiling'     => 120000000.00,
            'ordinance'   => [
                'status'                  => 'ordinance_approved',
                'ordinance_number'        => 'Ordinance No. 2026-001',
                'lep_consolidated_by'     => 'City Budget Office',
                'lep_consolidated_at'     => '2026-01-05 09:00',
                'submitted_by_mayor'      => 'Office of the Mayor',
                'submitted_to_council_at' => '2026-01-08 10:00',
                'approved_at'             => '2026-01-15 14:00',
            ],
            'allocations' => $allocations,
            'allotments'  => $allotments,
            'proposals'   => [],
            'expenses'    => [],
        ];
    }
}
