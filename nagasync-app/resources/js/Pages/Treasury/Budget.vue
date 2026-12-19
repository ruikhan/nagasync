<script setup>
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import KpiCard from '@/Components/KpiCard.vue';
import Modal from '@/Components/Modal.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso, pesoWhole } from '@/utils/money';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    BadgeCheck,
    Building2,
    CheckCircle2,
    ChevronRight,
    Download,
    FileCheck2,
    Gavel,
    Landmark,
    PieChart,
    Plus,
    Receipt,
    Scale,
    Search,
    Send,
    SlidersHorizontal,
    Trash2,
    Users,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    summary: Object,
    ordinance: Object,
    proposals: Array,
    whereItGoes: Array,
    departments: Array,
    programs: Array,
    departmentOptions: Array,
    recipients: Object,
    barangays: Array,
    filters: Object,
    permissions: Object,
});

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const pageErrors = computed(() => Object.values(usePage().props.errors ?? {}));
const perms = computed(() => props.permissions ?? {});

const q = ref(props.filters?.q ?? '');
const source = ref(props.filters?.source || 'all');
const department = ref(props.filters?.department || 'all');

const sourceTabs = [
    { key: 'all', label: 'All Expenses & OBRs' },
    { key: 'department', label: 'Department OBRs & Expenses' },
    { key: 'assistance', label: 'Assistance Grants' },
    { key: 'sectoral', label: 'Sectoral Pensions' },
];

const applyFilters = () => {
    router.get(route('treasury.budget'), {
        q: q.value.trim() || undefined,
        source: source.value === 'all' ? undefined : source.value,
        department: department.value === 'all' ? undefined : department.value,
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const setSource = (val) => {
    source.value = val;
    applyFilters();
};

const filterByDepartment = (deptKey) => {
    department.value = deptKey;
    applyFilters();
    document.getElementById('recipients-ledger')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const exportHref = computed(() => route('treasury.budget.export', {
    q: q.value.trim() || undefined,
    source: source.value === 'all' ? undefined : source.value,
    department: department.value === 'all' ? undefined : department.value,
}));

const selectedId = ref(null);
const selected = computed(() => props.recipients?.data?.find((r) => r.id === selectedId.value) ?? null);
watch(() => props.recipients?.data, () => {
    if (selectedId.value && !selected.value) selectedId.value = null;
});

const utilTone = (pct) => {
    if (pct >= 95) return 'bg-rose-500';
    if (pct >= 75) return 'bg-amber-400';
    return 'bg-emerald-400';
};

const ordinanceBadge = computed(() => {
    const map = {
        preparation:          { label: 'Stage 1 · Dept Proposals & Prep', tone: 'border-amber-400/30 bg-amber-500/15 text-amber-200' },
        lep_consolidated:     { label: 'Stage 1 · LEP Consolidated by Budget', tone: 'border-cyan-400/30 bg-cyan-500/15 text-cyan-200' },
        submitted_to_council: { label: 'Stage 2 · Pending City Council Ordinance', tone: 'border-indigo-400/30 bg-indigo-500/15 text-indigo-200' },
        ordinance_approved:   { label: `Active · ${props.ordinance?.ordinance_number || 'Ordinance Approved'}`, tone: 'border-emerald-400/30 bg-emerald-500/15 text-emerald-200' },
    };
    return map[props.ordinance?.status] ?? map.preparation;
});

const statusBadgeForRow = (row) => {
    if (row.status === 'disbursed') return { status: 'released', label: 'Cash Disbursed' };
    if (row.status === 'obligated') return { status: 'approved', label: 'OBR Certified' };
    return { status: 'pending', label: 'OBR Pending Budget' };
};

const proposalBadge = (status) => {
    const map = {
        submitted:            'bg-amber-500/20 text-amber-200 border-amber-400/30',
        returned:             'bg-rose-500/20 text-rose-200 border-rose-400/30',
        consolidated_lep:     'bg-cyan-500/20 text-cyan-200 border-cyan-400/30',
        submitted_to_council: 'bg-indigo-500/20 text-indigo-200 border-indigo-400/30',
        ordinance_approved:   'bg-emerald-500/20 text-emerald-200 border-emerald-400/30',
    };
    return map[status] ?? 'bg-white/10 text-slate-300 border-white/10';
};

const proposalStatusLabel = (status) => ({
    submitted:            'Submitted to Budget Office',
    returned:             'Returned for Revision',
    consolidated_lep:     'Consolidated in LEP',
    submitted_to_council: 'Submitted to City Council',
    ordinance_approved:   'Ordinance Enacted',
}[status] ?? status);

// --- 1. Department Proposal Modal ---
const proposalOpen = ref(false);
const proposalForm = useForm({
    fiscal_year: props.summary?.fiscal_year ?? 'FY 2026',
    department: perms.value.user_department || props.departmentOptions?.[0]?.key || 'health',
    proposed_amount: '',
    purpose: '',
    justification: '',
});

const openProposalModal = (presetDept = null) => {
    proposalForm.clearErrors();
    proposalForm.fiscal_year = props.summary?.fiscal_year ?? 'FY 2026';
    proposalForm.department = (!perms.value.can_consolidate_lep && perms.value.user_department)
        ? perms.value.user_department
        : (presetDept || perms.value.user_department || props.departmentOptions?.[0]?.key || 'health');
    proposalOpen.value = true;
};

const submitProposal = () => {
    proposalForm.post(route('treasury.budget.proposals.store'), {
        preserveScroll: true,
        onSuccess: () => {
            proposalOpen.value = false;
            proposalForm.reset('proposed_amount', 'purpose', 'justification');
        },
    });
};

// --- 2. Budget Office LEP Proposal Review Modal ---
const reviewOpen = ref(false);
const activeProposal = ref(null);
const reviewForm = useForm({
    decision: 'consolidate',
    recommended_amount: '',
    review_note: '',
});

const openReviewModal = (prop, decision = 'consolidate') => {
    activeProposal.value = prop;
    reviewForm.decision = decision;
    reviewForm.recommended_amount = prop.budget_office_recommended ?? prop.proposed_amount;
    reviewForm.review_note = prop.review_note ?? '';
    reviewForm.clearErrors();
    reviewOpen.value = true;
};

const submitProposalReview = () => {
    if (!activeProposal.value) return;
    reviewForm.patch(route('treasury.budget.proposals.review', activeProposal.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            reviewOpen.value = false;
            activeProposal.value = null;
        },
    });
};

// --- 3. Mayor Submit LEP to Sangguniang Panlungsod ---
const submitToCouncil = () => {
    if (!confirm('Submit the consolidated Local Expenditure Program (LEP) to the Sangguniang Panlungsod?')) return;
    router.post(route('treasury.budget.submit-council'), {
        fiscal_year: props.summary?.fiscal_year,
    }, { preserveScroll: true });
};

// --- 4. Admin / City Council Enact Appropriation Ordinance Modal ---
const ordinanceOpen = ref(false);
const ordinanceForm = useForm({
    ordinance_number: props.ordinance?.ordinance_number || 'Ordinance No. 2027-001',
    initialize_quarter: true,
});

const enactOrdinance = () => {
    ordinanceForm.post(route('treasury.budget.enact-ordinance'), {
        preserveScroll: true,
        onSuccess: () => {
            ordinanceOpen.value = false;
        },
    });
};

// --- 5. Start Next Fiscal Year Preparation Modal ---
const cycleOpen = ref(false);
const cycleForm = useForm({
    fiscal_year: 'FY 2027',
});

const startCycle = () => {
    cycleForm.post(route('treasury.budget.start-cycle'), {
        preserveScroll: true,
        onSuccess: () => {
            cycleOpen.value = false;
        },
    });
};

// --- 6. Budget Office Allotment Release Modal ---
const allotmentOpen = ref(false);
const allotmentTarget = ref(null);
const allotmentForm = useForm({
    department: '',
    amount: 0,
    quarter: 'Q1-Q2 (50%)',
});

const openAllotmentModal = (dept) => {
    allotmentTarget.value = dept;
    allotmentForm.department = dept.key;
    allotmentForm.amount = Number(dept.allocated ?? 0);
    allotmentForm.quarter = 'Q1-Q4 (100%)';
    allotmentForm.clearErrors();
    allotmentOpen.value = true;
};

const submitAllotment = () => {
    allotmentForm.post(route('treasury.budget.allotments.release'), {
        preserveScroll: true,
        onSuccess: () => {
            allotmentOpen.value = false;
            allotmentTarget.value = null;
        },
    });
};

// --- 7. Allocation Editor Modal (Ceiling + Appropriations) ---
const allocateOpen = ref(false);

const buildInitialAllocForm = () => {
    const allocMap = {};
    for (const d of props.departments || []) {
        allocMap[d.key] = Number(d.allocated ?? 0);
    }
    const progMap = {};
    for (const p of props.programs || []) {
        progMap[p.id] = Number(p.budget_allocated ?? 0);
    }
    return {
        fiscal_year: props.summary?.fiscal_year ?? 'FY 2026',
        ceiling: Number(props.summary?.ceiling ?? 120000000),
        allocations: allocMap,
        program_allocations: progMap,
    };
};

const allocForm = useForm(buildInitialAllocForm());

const openAllocateModal = (focusDeptKey = null) => {
    const fresh = buildInitialAllocForm();
    allocForm.fiscal_year = fresh.fiscal_year;
    allocForm.ceiling = fresh.ceiling;
    allocForm.allocations = fresh.allocations;
    allocForm.program_allocations = fresh.program_allocations;
    allocForm.clearErrors();
    allocateOpen.value = true;

    if (focusDeptKey) {
        setTimeout(() => {
            document.getElementById(`alloc-input-${focusDeptKey}`)?.focus();
        }, 80);
    }
};

const draftTotalAllocated = computed(() => {
    const deptSum = Object.values(allocForm.allocations || {}).reduce((acc, v) => acc + (Number(v) || 0), 0);
    const progSum = Object.values(allocForm.program_allocations || {}).reduce((acc, v) => acc + (Number(v) || 0), 0);
    return deptSum + progSum;
});

const draftRemaining = computed(() => (Number(allocForm.ceiling) || 0) - draftTotalAllocated.value);

const submitAllocations = () => {
    allocForm.patch(route('treasury.budget.allocate'), {
        preserveScroll: true,
        onSuccess: () => {
            allocateOpen.value = false;
        },
    });
};

// --- 8. Obligation Request (OBR) & Expense Modal ---
const expenseOpen = ref(false);
const defaultExpenseStatus = () => {
    if (perms.value.can_release_cash) return 'disbursed';
    if (perms.value.can_certify_obr) return 'obligated';
    return 'obr_pending';
};

const expenseForm = useForm({
    department: perms.value.user_department || props.departmentOptions?.[0]?.key || 'general',
    recipient: '',
    recipient_type: 'Vendor / Supplier',
    purpose: '',
    reference: '',
    barangay: 'Citywide',
    amount: '',
    status: defaultExpenseStatus(),
    spent_at: new Date().toISOString().slice(0, 10),
});

const openExpenseModal = (presetDept = null) => {
    expenseForm.clearErrors();
    expenseForm.department = (!perms.value.can_certify_obr && !perms.value.can_release_cash && perms.value.user_department)
        ? perms.value.user_department
        : (presetDept || perms.value.user_department || props.departmentOptions?.[0]?.key || 'general');
    expenseForm.status = defaultExpenseStatus();
    expenseOpen.value = true;
};

const submitExpense = () => {
    expenseForm.post(route('treasury.budget.expenses.store'), {
        preserveScroll: true,
        onSuccess: () => {
            expenseOpen.value = false;
            expenseForm.reset('recipient', 'purpose', 'reference', 'amount');
        },
    });
};

const certifyObrEntry = (id) => {
    router.post(route('treasury.budget.expenses.certify', id), {}, { preserveScroll: true });
};

// --- 9. City Treasurer Cash Release Modal ---
const cashOpen = ref(false);
const cashTarget = ref(null);
const cashForm = useForm({
    cash_ref: '',
});

const openCashModal = (row) => {
    cashTarget.value = row;
    cashForm.cash_ref = '';
    cashForm.clearErrors();
    cashOpen.value = true;
};

const submitCashRelease = () => {
    if (!cashTarget.value) return;
    cashForm.post(route('treasury.budget.expenses.release-cash', cashTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            cashOpen.value = false;
            cashTarget.value = null;
        },
    });
};

const deleteExpenseEntry = (id) => {
    if (!confirm('Remove this recorded departmental expense entry?')) return;
    router.delete(route('treasury.budget.expenses.destroy', id), {
        preserveScroll: true,
        onSuccess: () => {
            selectedId.value = null;
        },
    });
};
</script>

<template>
    <Head title="Municipal Budget & Expenditures" />
    <AuthenticatedLayout>
        <template #header>Municipal Budget &amp; RA 7160 Lifecycle</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- Header Card -->
            <section class="cc-card ns-enter flex flex-col justify-between gap-4 p-5 lg:flex-row lg:items-center">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="ns-hero-spectrum rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-white">
                            {{ summary.fiscal_year }}
                        </span>
                        <span :class="['rounded-full border px-2.5 py-0.5 text-[11px] font-bold', ordinanceBadge.tone]">
                            {{ ordinanceBadge.label }}
                        </span>
                    </div>
                    <h1 class="mt-1.5 text-xl font-bold tracking-tight text-slate-100">
                        Municipal Budget, Office Proposals &amp; Expense Ledger
                    </h1>
                    <p class="mt-0.5 text-xs text-slate-400">
                        Acting Desk: <strong class="text-indigo-300">{{ perms.role_badge }}</strong>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button v-if="perms.can_propose" type="button" @click="openProposalModal()"
                            class="cc-btn border border-cyan-400/30 bg-cyan-500/15 text-cyan-200 hover:bg-cyan-500/25">
                        <Send class="h-4 w-4" aria-hidden="true" /> Propose Dept Budget
                    </button>
                    <button v-if="perms.can_edit_allocations" type="button" @click="openAllocateModal()"
                            class="cc-btn border border-white/15 bg-white/[0.06] text-slate-100 hover:bg-white/[0.12]">
                        <SlidersHorizontal class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Set Ceiling &amp; Shares
                    </button>
                    <button v-if="perms.can_submit_obr" type="button" @click="openExpenseModal()"
                            class="cc-btn cc-btn-primary">
                        <Plus class="h-4 w-4" aria-hidden="true" /> {{ perms.can_release_cash ? 'Log OBR / Expense' : 'Submit OBR' }}
                    </button>
                    <a :href="exportHref"
                       class="cc-btn border border-emerald-400/30 bg-emerald-500/15 text-emerald-200 hover:bg-emerald-500/25">
                        <Download class="h-4 w-4" aria-hidden="true" /> Export CSV
                    </a>
                </div>
            </section>

            <!-- Flash Success & Validation Errors -->
            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <div v-if="pageErrors.length" role="alert"
                 class="flex items-start gap-2.5 rounded-2xl border border-rose-400/30 bg-rose-500/15 px-4 py-3 text-sm text-rose-200">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-rose-300" aria-hidden="true" />
                <ul class="space-y-0.5">
                    <li v-for="(err, idx) in pageErrors" :key="idx" class="font-semibold">{{ err }}</li>
                </ul>
            </div>

            <!-- RA 7160 Three-Stage Legal Governance Stepper -->
            <section class="cc-card space-y-4 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <Scale class="h-4 w-4 text-amber-300" aria-hidden="true" />
                        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">
                            Philippine Local Government Code (RA 7160) Budget Process
                        </h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button v-if="perms.can_submit_council && ordinance.status !== 'submitted_to_council' && ordinance.status !== 'ordinance_approved'"
                                type="button" @click="submitToCouncil"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-indigo-500">
                            <Send class="h-3.5 w-3.5" aria-hidden="true" /> Mayor: Submit LEP to City Council
                        </button>
                        <button v-if="perms.can_enact_ordinance && ordinance.status !== 'ordinance_approved'"
                                type="button" @click="ordinanceOpen = true"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-emerald-500">
                            <Gavel class="h-3.5 w-3.5" aria-hidden="true" /> City Council: Enact Appropriation Ordinance
                        </button>
                        <button v-if="perms.can_edit_allocations && ordinance.status === 'ordinance_approved'"
                                type="button" @click="cycleOpen = true"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-white/15 bg-white/[0.06] px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-white/[0.12]">
                            Start Next FY Preparation
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 lg:grid-cols-3">
                    <!-- Stage 1 -->
                    <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-cyan-300">1. Preparation (Pre-Approval)</span>
                            <CheckCircle2 v-if="['lep_consolidated', 'submitted_to_council', 'ordinance_approved'].includes(ordinance.status)"
                                          class="h-4 w-4 text-emerald-400" aria-hidden="true" />
                        </div>
                        <p class="text-xs font-semibold text-slate-200">
                            Dept Proposals → Budget Office LEP Consolidation → Mayor's Submission (by Oct 16)
                        </p>
                        <p class="text-[11px] text-slate-400">
                            {{ proposals.length }} proposal(s) logged · Consolidated by {{ ordinance.lep_consolidated_by || 'Pending' }}
                        </p>
                    </div>

                    <!-- Stage 2 -->
                    <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-300">2. Legislative Authorization</span>
                            <CheckCircle2 v-if="ordinance.status === 'ordinance_approved'"
                                          class="h-4 w-4 text-emerald-400" aria-hidden="true" />
                        </div>
                        <p class="text-xs font-semibold text-slate-200">
                            Sangguniang Panlungsod passes Appropriation Ordinance before any funds are spent
                        </p>
                        <p class="text-[11px] text-slate-400">
                            {{ ordinance.ordinance_number || 'Awaiting Council enactment' }}
                            <template v-if="ordinance.approved_at"> · Approved {{ ordinance.approved_at }}</template>
                        </p>
                    </div>

                    <!-- Stage 3 -->
                    <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-300">3. Execution &amp; Separation of Duties</span>
                            <Landmark class="h-4 w-4 text-emerald-300" aria-hidden="true" />
                        </div>
                        <p class="text-xs font-semibold text-slate-200">
                            Budget Office releases allotments &amp; certifies OBRs · City Treasurer releases actual cash
                        </p>
                        <p class="text-[11px] text-slate-400">
                            Allotted: {{ pesoWhole(summary.total_allotted) }} · Pending OBRs: {{ pesoWhole(summary.total_obr_pending) }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Department Budget Proposals & LEP Queue -->
            <section v-if="proposals.length || ordinance.status !== 'ordinance_approved'" class="cc-card space-y-4 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <FileCheck2 class="h-4 w-4 text-cyan-300" aria-hidden="true" />
                        <div>
                            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">
                                Department Budget Proposals &amp; Local Expenditure Program (LEP)
                            </h2>
                            <p class="text-xs text-slate-400">
                                Departments propose budgets → City Budget Office consolidates into the LEP → Mayor submits to Council.
                            </p>
                        </div>
                    </div>
                    <button v-if="perms.can_propose" type="button" @click="openProposalModal()"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-cyan-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-cyan-500">
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" /> Submit Department Proposal
                    </button>
                </div>

                <div v-if="proposals.length" class="divide-y divide-white/[0.06] overflow-hidden rounded-2xl border border-white/10">
                    <div v-for="prop in proposals" :key="prop.id"
                         class="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-cyan-300">{{ prop.id }}</span>
                                <span class="text-sm font-bold text-slate-100">{{ prop.department_label }}</span>
                                <span class="rounded-md bg-white/[0.06] px-2 py-0.5 text-[10px] font-bold text-slate-300">{{ prop.fiscal_year }}</span>
                                <span :class="['rounded-full border px-2.5 py-0.5 text-[10px] font-bold', proposalBadge(prop.status)]">
                                    {{ proposalStatusLabel(prop.status) }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-300">{{ prop.purpose }}</p>
                            <p v-if="prop.justification" class="text-[11px] text-slate-400">{{ prop.justification }}</p>
                            <p class="text-[11px] text-slate-500">
                                Proposed by {{ prop.submitted_by }} ({{ prop.submitted_at }})
                                <template v-if="prop.reviewed_by"> · Budget Review: {{ prop.reviewed_by }}</template>
                                <template v-if="prop.review_note"> — "{{ prop.review_note }}"</template>
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-col items-end gap-2">
                            <div class="text-right">
                                <p class="text-xs text-slate-400">
                                    Proposed: <strong class="text-slate-100 tabular-nums">{{ pesoWhole(prop.proposed_amount) }}</strong>
                                </p>
                                <p class="text-xs text-cyan-300">
                                    LEP Recommended: <strong class="tabular-nums">{{ pesoWhole(prop.budget_office_recommended) }}</strong>
                                </p>
                            </div>
                            <div v-if="perms.can_consolidate_lep && ['submitted', 'returned'].includes(prop.status)"
                                 class="flex flex-wrap items-center gap-2">
                                <button type="button" @click="openReviewModal(prop, 'consolidate')"
                                        class="rounded-xl bg-cyan-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-cyan-500">
                                    Consolidate into LEP
                                </button>
                                <button type="button" @click="openReviewModal(prop, 'return')"
                                        class="rounded-xl border border-rose-400/30 bg-rose-500/15 px-3 py-1.5 text-xs font-bold text-rose-200 hover:bg-rose-500/25">
                                    Return
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="rounded-2xl border border-dashed border-white/15 p-6 text-center text-xs text-slate-400">
                    No department proposals queued yet for {{ summary.fiscal_year }}. Each department can submit its proposal above.
                </div>
            </section>

            <!-- Over-allocated Warning -->
            <div v-if="summary.over_allocated > 0" role="alert"
                 class="flex items-center justify-between gap-3 rounded-2xl border border-amber-400/30 bg-amber-500/15 px-4 py-3 text-sm text-amber-200">
                <div class="flex items-center gap-2.5">
                    <AlertTriangle class="h-5 w-5 shrink-0 text-amber-300" aria-hidden="true" />
                    <span>
                        Allocated office &amp; program budgets exceed the municipal ceiling by
                        <strong class="font-extrabold">{{ peso(summary.over_allocated) }}</strong>.
                    </span>
                </div>
                <button v-if="perms.can_edit_allocations" type="button" @click="openAllocateModal()"
                        class="shrink-0 rounded-xl bg-amber-400/20 px-3 py-1.5 text-xs font-bold text-amber-100 hover:bg-amber-400/30">
                    Rebalance now
                </button>
            </div>

            <!-- KPI Summary Row -->
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <KpiCard label="Ordinance Ceiling"
                         :value="pesoWhole(summary.ceiling)"
                         :tone="summary.over_allocated > 0 ? 'warning' : 'normal'"
                         :hint="summary.over_allocated > 0 ? `Over by ${pesoWhole(summary.over_allocated)}` : `${pesoWhole(summary.unallocated)} unallocated reserve`" />
                <KpiCard label="Released Allotments"
                         :value="pesoWhole(summary.total_allotted)"
                         :hint="`Approved Offices: ${pesoWhole(summary.total_department_allocated)} · Programs: ${pesoWhole(summary.total_program_allocated)}`" />
                <KpiCard label="Cash Paid &amp; Certified OBR"
                         :value="pesoWhole(summary.total_disbursed + summary.total_obligated)"
                         :tone="summary.utilization_pct >= 90 ? 'warning' : 'normal'"
                         :hint="`${pesoWhole(summary.total_disbursed)} Treasurer paid · ${pesoWhole(summary.total_obligated)} OBR certified`" />
                <KpiCard label="Municipal Collections"
                         :value="pesoWhole(summary.collections_total)"
                         :hint="`${summary.collections_count} paid fee transaction(s)`"
                         :href="perms.can_release_cash ? route('treasury.payments') : undefined"
                         action="View fee ledger" />
            </section>

            <!-- Where the Budget Goes -->
            <section class="cc-card space-y-4 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <PieChart class="h-4 w-4 text-indigo-300" aria-hidden="true" />
                        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">Where the Municipal Budget Goes</h2>
                    </div>
                    <span class="text-xs text-slate-400">
                        Total Ordinance appropriations: <strong class="text-slate-100">{{ pesoWhole(summary.total_allocated) }}</strong>
                    </span>
                </div>

                <div class="flex h-4 w-full overflow-hidden rounded-full bg-white/[0.06] ring-1 ring-white/10" aria-label="Budget allocation distribution bar">
                    <div v-for="bucket in whereItGoes" :key="bucket.label"
                         :class="[bucket.color, 'h-full transition-all duration-300']"
                         :style="{ width: `${Math.max(bucket.share_pct, bucket.allocated > 0 ? 1.5 : 0)}%` }"
                         :title="`${bucket.label}: ${pesoWhole(bucket.allocated)} (${bucket.share_pct}%)`"></div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div v-for="bucket in whereItGoes" :key="bucket.label"
                         class="rounded-2xl border border-white/10 bg-white/[0.03] p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 text-xs font-semibold text-slate-300">
                                <span :class="[bucket.color, 'h-2.5 w-2.5 shrink-0 rounded-full']" aria-hidden="true"></span>
                                <span class="line-clamp-1">{{ bucket.label }}</span>
                            </span>
                            <span class="font-mono text-xs font-bold text-slate-200">{{ bucket.share_pct }}%</span>
                        </div>
                        <p class="mt-2 text-base font-extrabold tabular-nums text-slate-100">{{ pesoWhole(bucket.allocated) }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400">Spent/OBR: {{ pesoWhole(bucket.spent) }}</p>
                    </div>
                </div>
            </section>

            <!-- Department & Office Budgets + Assistance Programs -->
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <!-- Left 2 cols: City Hall & Barangay Office Budgets -->
                <section class="cc-card xl:col-span-2 p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <Building2 class="h-4 w-4 text-cyan-300" aria-hidden="true" />
                            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">
                                Office Appropriations &amp; Budget Office Allotments ({{ departments.length }})
                            </h2>
                        </div>
                        <button v-if="perms.can_edit_allocations" type="button" @click="openAllocateModal()"
                                class="text-xs font-bold text-indigo-300 hover:text-indigo-200 hover:underline">
                            Adjust ordinance shares →
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <article v-for="dept in departments" :key="dept.key"
                                 class="flex flex-col justify-between rounded-2xl border border-white/10 bg-white/[0.03] p-4 transition hover:border-indigo-400/30 hover:bg-white/[0.05]">
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="text-[10px] font-semibold uppercase tracking-wider text-indigo-300">
                                            {{ dept.category }}
                                        </span>
                                        <h3 class="truncate text-sm font-bold text-slate-100">{{ dept.label }}</h3>
                                    </div>
                                    <span class="shrink-0 rounded-full border border-white/10 bg-white/[0.06] px-2 py-0.5 text-[11px] font-semibold text-slate-300">
                                        {{ dept.allotment_quarter }}
                                    </span>
                                </div>
                                <p class="mt-1 line-clamp-2 text-xs text-slate-400">{{ dept.note }}</p>
                            </div>

                            <div class="mt-4 space-y-2">
                                <div class="grid grid-cols-2 gap-2 rounded-xl bg-white/[0.03] p-2.5 text-[11px]">
                                    <div>
                                        <span class="block text-slate-400">Ordinance Share</span>
                                        <strong class="text-slate-100 tabular-nums">{{ pesoWhole(dept.allocated) }}</strong>
                                    </div>
                                    <div class="text-right">
                                        <span class="block text-slate-400">Allotment Released</span>
                                        <strong class="text-cyan-300 tabular-nums">{{ pesoWhole(dept.allotted) }}</strong>
                                    </div>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-white/10">
                                    <div :class="[utilTone(dept.utilization), 'h-full rounded-full transition-all']"
                                         :style="{ width: `${Math.min(100, dept.utilization)}%` }"></div>
                                </div>
                                <div class="flex items-center justify-between gap-2 text-[11px]">
                                    <span class="text-slate-400">
                                        Used: <strong class="text-slate-200">{{ pesoWhole(dept.disbursed + dept.obligated) }}</strong>
                                    </span>
                                    <span :class="dept.remaining_allotment < 0 ? 'text-rose-300 font-bold' : 'text-emerald-300 font-semibold'">
                                        Unobligated: {{ pesoWhole(dept.remaining_allotment) }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px]">
                                    <button type="button" @click="filterByDepartment(dept.key)"
                                            class="font-semibold text-cyan-300 hover:underline">
                                        Recipients ({{ dept.recipient_count }})
                                    </button>
                                    <template v-if="perms.can_release_allotment && ordinance.status === 'ordinance_approved'">
                                        <span class="text-slate-600">·</span>
                                        <button type="button" @click="openAllotmentModal(dept)"
                                                class="font-semibold text-amber-300 hover:underline">
                                            Release Allotment
                                        </button>
                                    </template>
                                    <template v-if="perms.can_submit_obr && (!perms.user_department || perms.can_certify_obr || perms.can_release_cash || perms.user_department === dept.key)">
                                        <span class="text-slate-600">·</span>
                                        <button type="button" @click="openExpenseModal(dept.key)"
                                                class="font-semibold text-emerald-300 hover:underline">
                                            + OBR
                                        </button>
                                    </template>
                                    <template v-if="perms.can_edit_allocations">
                                        <span class="text-slate-600">·</span>
                                        <button type="button" @click="openAllocateModal(dept.key)"
                                                class="font-semibold text-indigo-300 hover:underline">
                                            Edit Share
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <!-- Right col: Assistance Program Budgets -->
                <section class="cc-card p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <Users class="h-4 w-4 text-amber-300" aria-hidden="true" />
                            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">
                                Assistance Program Funds
                            </h2>
                        </div>
                        <button v-if="perms.can_edit_allocations" type="button" @click="openAllocateModal()"
                                class="text-xs font-bold text-indigo-300 hover:underline">
                            Set
                        </button>
                    </div>

                    <div v-if="programs.length" class="space-y-3">
                        <div v-for="prog in programs" :key="prog.id"
                             class="rounded-2xl border border-white/10 bg-white/[0.03] p-3.5 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-amber-300">{{ prog.module }} · {{ prog.agency || 'Naga City' }}</p>
                                    <h3 class="truncate text-sm font-bold text-slate-100">{{ prog.name }}</h3>
                                </div>
                                <span :class="['shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold', prog.is_active ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-500/20 text-slate-300']">
                                    {{ prog.is_active ? 'Active' : 'Paused' }}
                                </span>
                            </div>
                            <div class="grid grid-cols-3 gap-2 text-[11px] pt-1">
                                <div>
                                    <span class="block text-slate-400">Budget</span>
                                    <strong class="text-slate-100 tabular-nums">{{ pesoWhole(prog.budget_allocated) }}</strong>
                                </div>
                                <div>
                                    <span class="block text-slate-400">Disbursed</span>
                                    <strong class="text-emerald-300 tabular-nums">{{ pesoWhole(prog.budget_disbursed) }}</strong>
                                </div>
                                <div>
                                    <span class="block text-slate-400">Remaining</span>
                                    <strong class="text-cyan-300 tabular-nums">{{ pesoWhole(prog.remaining) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="rounded-2xl border border-dashed border-white/15 p-6 text-center text-xs text-slate-400">
                        No assistance program fund lines configured yet.
                    </div>
                </section>
            </div>

            <!-- Unified Recipients of Every Expense & OBR Queue -->
            <section id="recipients-ledger" class="cc-card space-y-4 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <Receipt class="h-4 w-4 text-emerald-300" aria-hidden="true" />
                        <div>
                            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-200">
                                Recipients of Every Expense &amp; Obligation Request (OBR) Queue
                            </h2>
                            <p class="text-xs text-slate-400">
                                Dept submits OBR → Budget Office verifies unobligated allotment &amp; certifies → City Treasurer releases actual cash.
                            </p>
                        </div>
                    </div>
                    <button v-if="perms.can_submit_obr" type="button" @click="openExpenseModal()"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-indigo-500">
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" /> {{ perms.can_release_cash ? 'Log Expense / OBR' : 'New Obligation Request' }}
                    </button>
                </div>

                <!-- Filters -->
                <div class="space-y-3">
                    <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="applyFilters">
                        <label class="relative block flex-1">
                            <span class="sr-only">Search recipients</span>
                            <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input v-model="q"
                                   placeholder="Search recipient name, OBR/check ref, purpose, or barangay…"
                                   class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                            <button v-if="q" type="button" @click="q = ''; applyFilters()"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10">
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </label>
                        <select v-model="department" @change="applyFilters"
                                class="rounded-xl border border-white/15 bg-[#0c1122] px-3.5 py-2.5 text-sm text-slate-100 focus:border-indigo-400 focus:ring-indigo-400/30 sm:w-64">
                            <option value="all">All Departments / Offices</option>
                            <option v-for="opt in departmentOptions" :key="opt.key" :value="opt.key">
                                {{ opt.label }}
                            </option>
                        </select>
                        <button type="submit" class="cc-btn cc-btn-primary h-[2.625rem] px-5">Filter</button>
                    </form>

                    <FilterTabs :model-value="source" :tabs="sourceTabs" label="Expense source filter" @update:model-value="setSource" />
                </div>

                <!-- Ledger Rows -->
                <div v-if="recipients.data?.length" class="overflow-hidden rounded-2xl border border-white/10">
                    <ul class="divide-y divide-white/[0.06]">
                        <li v-for="row in recipients.data" :key="row.id"
                            :class="['flex flex-col gap-3 px-4 py-3.5 transition sm:flex-row sm:items-center sm:justify-between',
                                     selectedId === row.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <button type="button"
                                    :aria-pressed="selectedId === row.id"
                                    @click="selectedId = row.id"
                                    class="min-w-0 flex-1 text-left">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-indigo-300">{{ row.reference }}</span>
                                    <span class="truncate text-sm font-bold text-slate-100">{{ row.recipient }}</span>
                                    <span class="rounded-md bg-white/[0.07] px-2 py-0.5 text-[10px] font-semibold text-slate-300">
                                        {{ row.recipient_type }}
                                    </span>
                                </span>
                                <span class="mt-0.5 block truncate text-xs text-slate-400">
                                    <strong class="text-slate-300">{{ row.department_label }}</strong>
                                    · {{ row.program_or_purpose }}
                                    · {{ row.barangay }} · {{ row.date }}
                                </span>
                            </button>

                            <div class="flex shrink-0 flex-wrap items-center gap-2.5">
                                <!-- Quick RA 7160 stage actions -->
                                <button v-if="row.source === 'department' && row.status === 'obr_pending' && perms.can_certify_obr"
                                        type="button" @click.stop="certifyObrEntry(row.id)"
                                        class="rounded-xl bg-cyan-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-cyan-500">
                                    Certify OBR
                                </button>
                                <button v-if="row.source === 'department' && row.status === 'obligated' && perms.can_release_cash"
                                        type="button" @click.stop="openCashModal(row)"
                                        class="rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-500">
                                    Release Cash
                                </button>

                                <span class="text-sm font-extrabold tabular-nums text-emerald-300">{{ peso(row.amount) }}</span>
                                <StatusBadge :status="statusBadgeForRow(row).status"
                                             :label="statusBadgeForRow(row).label" />
                                <button type="button" @click="selectedId = row.id" aria-label="Inspect expense">
                                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                                </button>
                            </div>
                        </li>
                    </ul>
                </div>

                <div v-else class="rounded-2xl border border-dashed border-white/15 p-10 text-center text-sm text-slate-400">
                    No matching expense recipients found. Click <strong class="text-slate-200">Submit OBR</strong> or adjust your filters.
                </div>

                <Pagination :links="recipients.links" />
            </section>
        </div>

        <!-- Right Context Panel -->
        <template #context>
            <ContextPanel v-if="selected"
                          :title="selected.recipient"
                          :subtitle="`${selected.reference} · ${selected.source_label}`"
                          @close="selectedId = null">
                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Amount</dt>
                        <dd class="font-extrabold tabular-nums text-emerald-700">{{ peso(selected.amount) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Stage Status</dt>
                        <dd class="font-semibold text-ns-ink">{{ statusBadgeForRow(selected).label }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Department / Office</dt>
                        <dd class="text-right font-semibold text-ns-ink">{{ selected.department_label }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Purpose / Program</dt>
                        <dd class="text-right font-semibold text-ns-ink">{{ selected.program_or_purpose }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Barangay</dt>
                        <dd class="text-right font-semibold text-ns-ink">{{ selected.barangay }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Originated By</dt>
                        <dd class="text-right font-semibold text-ns-ink">{{ selected.recorded_by }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Budget OBR Verification</dt>
                        <dd class="text-right font-semibold text-ns-ink">
                            {{ selected.obr_certified_by || 'Pending Budget Office check' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Treasurer Cash Release</dt>
                        <dd class="text-right font-semibold text-ns-ink">
                            <template v-if="selected.disbursed_by">
                                {{ selected.disbursed_by }}
                                <span v-if="selected.treasury_cash_ref" class="block font-mono text-xs text-slate-500">{{ selected.treasury_cash_ref }}</span>
                            </template>
                            <template v-else>Awaiting City Treasurer</template>
                        </dd>
                    </div>
                </dl>

                <template #actions>
                    <button v-if="selected.source === 'department' && selected.status === 'obr_pending' && perms.can_certify_obr"
                            type="button" @click="certifyObrEntry(selected.id)"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-cyan-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-cyan-700">
                        <FileCheck2 class="h-3.5 w-3.5" aria-hidden="true" /> Certify OBR (Budget)
                    </button>
                    <button v-if="selected.source === 'department' && selected.status === 'obligated' && perms.can_release_cash"
                            type="button" @click="openCashModal(selected)"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                        <Wallet class="h-3.5 w-3.5" aria-hidden="true" /> Release Cash (Treasurer)
                    </button>
                    <button v-if="selected.can_delete && (perms.can_edit_allocations || perms.can_release_cash)"
                            type="button" @click="deleteExpenseEntry(selected.id)"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-rose-700">
                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" /> Remove
                    </button>
                </template>
            </ContextPanel>
        </template>

        <!-- Modal: Submit Department Budget Proposal -->
        <Modal :show="proposalOpen" max-width="lg" @close="proposalOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="submitProposal">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">Submit Department Budget Proposal</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            RA 7160 Stage 1: Departments submit proposals for City Budget Office consolidation into the Local Expenditure Program.
                        </p>
                    </div>
                    <button type="button" @click="proposalOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Department / Office</label>
                        <select v-model="proposalForm.department"
                                :disabled="!perms.can_consolidate_lep && !!perms.user_department"
                                class="mt-1 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100">
                            <option v-for="opt in departmentOptions" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Target Fiscal Year</label>
                        <input v-model="proposalForm.fiscal_year" type="text" required class="mt-1 w-full rounded-xl border-slate-300 text-sm font-semibold" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Proposed Annual Budget (PHP)</label>
                        <input v-model="proposalForm.proposed_amount" type="number" step="1000" min="1" required placeholder="e.g. 5000000"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold tabular-nums" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Programs / Objects of Expenditure (PS, MOOE, Capital Outlay)</label>
                        <input v-model="proposalForm.purpose" type="text" required placeholder="e.g. Health station supplies, vaccines & personnel augmentation"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Line-Item Justification (Optional)</label>
                        <textarea v-model="proposalForm.justification" rows="3"
                                  placeholder="Explain impact on City of Naga constituents and priority outcomes…"
                                  class="mt-1 w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="proposalOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="proposalForm.processing" class="rounded-xl bg-cyan-600 px-5 py-2 text-sm font-bold text-white hover:bg-cyan-700 disabled:opacity-50">
                        {{ proposalForm.processing ? 'Submitting…' : 'Submit to Budget Office' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Modal: Budget Office LEP Proposal Review -->
        <Modal :show="reviewOpen" max-width="md" @close="reviewOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="submitProposalReview">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">
                            {{ reviewForm.decision === 'consolidate' ? 'Consolidate into LEP' : 'Return Proposal for Revision' }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">{{ activeProposal?.department_label }} ({{ activeProposal?.id }})</p>
                    </div>
                    <button type="button" @click="reviewOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100"><X class="h-5 w-5" /></button>
                </div>

                <div v-if="reviewForm.decision === 'consolidate'">
                    <label class="block text-xs font-bold text-slate-700">LEP Recommended Amount (PHP)</label>
                    <input v-model="reviewForm.recommended_amount" type="number" step="1000" min="0" required
                           class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold tabular-nums" />
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700">Budget Office Evaluation Note</label>
                    <textarea v-model="reviewForm.review_note" rows="3" placeholder="e.g. Aligned with AIP ceiling and revenue projection"
                              class="mt-1 w-full rounded-xl border-slate-300 text-sm"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="reviewOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="reviewForm.processing"
                            :class="['rounded-xl px-5 py-2 text-sm font-bold text-white disabled:opacity-50', reviewForm.decision === 'consolidate' ? 'bg-cyan-600 hover:bg-cyan-700' : 'bg-rose-600 hover:bg-rose-700']">
                        {{ reviewForm.decision === 'consolidate' ? 'Consolidate into LEP' : 'Return Proposal' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Modal: Sangguniang Panlungsod Enact Appropriation Ordinance -->
        <Modal :show="ordinanceOpen" max-width="md" @close="ordinanceOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="enactOrdinance">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">Enact Appropriation Ordinance</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            RA 7160 Stage 2: Sangguniang Panlungsod authorizes the master LEP so the Budget Office can legally release allotments.
                        </p>
                    </div>
                    <button type="button" @click="ordinanceOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100"><X class="h-5 w-5" /></button>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700">City Council Ordinance Number</label>
                    <input v-model="ordinanceForm.ordinance_number" type="text" required class="mt-1 w-full rounded-xl border-slate-300 text-sm font-mono font-bold" />
                </div>

                <label class="flex items-center gap-2 rounded-xl bg-slate-50 p-3 text-xs font-semibold text-slate-700 border border-slate-200">
                    <input v-model="ordinanceForm.initialize_quarter" type="checkbox" class="rounded border-slate-300 text-emerald-600" />
                    Initialize department allotments at Q1 (25%) for Budget Office tranche control
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="ordinanceOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="ordinanceForm.processing" class="rounded-xl bg-emerald-600 px-5 py-2 text-sm font-bold text-white hover:bg-emerald-700">
                        Enact Ordinance
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Modal: Start Next Fiscal Year Cycle -->
        <Modal :show="cycleOpen" max-width="sm" @close="cycleOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="startCycle">
                <h2 class="text-lg font-extrabold text-ns-ink">Start New Budget Preparation Cycle</h2>
                <p class="text-xs text-slate-500">Opens Stage 1 so departments can submit budget proposals before LEP consolidation.</p>
                <div>
                    <label class="block text-xs font-bold text-slate-700">New Fiscal Year</label>
                    <input v-model="cycleForm.fiscal_year" type="text" required class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold" />
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cycleOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="cycleForm.processing" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-bold text-white">Open Preparation</button>
                </div>
            </form>
        </Modal>

        <!-- Modal: Budget Office Release Allotment -->
        <Modal :show="allotmentOpen" max-width="md" @close="allotmentOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="submitAllotment">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">Release Department Allotment</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ allotmentTarget?.label }} · Ordinance Share: <strong>{{ pesoWhole(allotmentTarget?.allocated ?? 0) }}</strong>
                        </p>
                    </div>
                    <button type="button" @click="allotmentOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100"><X class="h-5 w-5" /></button>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700">Release Tranche / Quarter</label>
                    <select v-model="allotmentForm.quarter" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        <option value="Q1 (25%)">Q1 (25%)</option>
                        <option value="Q1-Q2 (50%)">Q1-Q2 (50%)</option>
                        <option value="Q1-Q3 (75%)">Q1-Q3 (75%)</option>
                        <option value="Q1-Q4 (100%)">Q1-Q4 (100%)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700">Total Released Allotment (PHP, max {{ pesoWhole(allotmentTarget?.allocated ?? 0) }})</label>
                    <input v-model="allotmentForm.amount" type="number" step="1000" min="0" required
                           class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold tabular-nums" />
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="allotmentOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="allotmentForm.processing" class="rounded-xl bg-amber-600 px-5 py-2 text-sm font-bold text-white hover:bg-amber-700">
                        Release Allotment
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Set Office & Program Budgets Modal -->
        <Modal :show="allocateOpen" max-width="2xl" @close="allocateOpen = false">
            <form class="p-6 space-y-5 max-h-[85vh] overflow-y-auto" @submit.prevent="submitAllocations">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">Set Municipal Ceiling &amp; Ordinance Shares</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Assign legally authorized shares per City Hall department, Barangay fund, and Assistance program.
                        </p>
                    </div>
                    <button type="button" @click="allocateOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-2xl bg-slate-50 p-4 sm:grid-cols-3 border border-slate-200">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">Fiscal Year</label>
                        <input v-model="allocForm.fiscal_year" type="text"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm font-semibold" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Municipal Ceiling (PHP)</label>
                        <input v-model.number="allocForm.ceiling" type="number" step="1000" min="0"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold tabular-nums" />
                    </div>
                    <div class="flex flex-col justify-center">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Draft Balance vs Ceiling</span>
                        <span :class="['mt-1 text-sm font-extrabold tabular-nums', draftRemaining < 0 ? 'text-rose-600' : 'text-emerald-700']">
                            {{ draftRemaining < 0 ? `Over by ${pesoWhole(Math.abs(draftRemaining))}` : `${pesoWhole(draftRemaining)} unallocated` }}
                        </span>
                        <span class="text-[11px] text-slate-500">Total assigned: {{ pesoWhole(draftTotalAllocated) }}</span>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">City Hall Offices &amp; Barangay Funds</h3>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div v-for="dept in departments" :key="dept.key"
                             class="rounded-xl border border-slate-200 p-3">
                            <label :for="`alloc-input-${dept.key}`" class="block text-xs font-bold text-ns-ink truncate">
                                {{ dept.label }}
                            </label>
                            <input :id="`alloc-input-${dept.key}`"
                                   v-model.number="allocForm.allocations[dept.key]"
                                   type="number" step="1000" min="0"
                                   class="mt-1.5 w-full rounded-lg border-slate-300 text-sm font-semibold tabular-nums" />
                        </div>
                    </div>
                </div>

                <div v-if="programs.length" class="space-y-2.5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">Assistance Program Budgets</h3>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div v-for="prog in programs" :key="prog.id"
                             class="rounded-xl border border-slate-200 p-3">
                            <label :for="`prog-input-${prog.id}`" class="block text-xs font-bold text-ns-ink truncate">
                                {{ prog.name }} <span class="font-normal text-slate-500">({{ prog.module }})</span>
                            </label>
                            <input :id="`prog-input-${prog.id}`"
                                   v-model.number="allocForm.program_allocations[prog.id]"
                                   type="number" step="1000" min="0"
                                   class="mt-1.5 w-full rounded-lg border-slate-300 text-sm font-semibold tabular-nums" />
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="allocateOpen = false"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="submit" :disabled="allocForm.processing"
                            class="rounded-xl bg-ns-violet px-5 py-2 text-sm font-bold text-white hover:brightness-110 disabled:opacity-50">
                        {{ allocForm.processing ? 'Saving…' : 'Save Budget Allocations' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Record Obligation Request / Expense Modal -->
        <Modal :show="expenseOpen" max-width="lg" @close="expenseOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="submitExpense">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-ns-ink">Submit Obligation Request (OBR) / Expense</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Budget Office verifies unobligated allotment; City Treasurer releases cash upon certification.
                        </p>
                    </div>
                    <button type="button" @click="expenseOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Department / Office</label>
                        <select v-model="expenseForm.department"
                                :disabled="!perms.can_certify_obr && !perms.can_release_cash && !!perms.user_department"
                                required class="mt-1 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100">
                            <option v-for="opt in departmentOptions" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
                        </select>
                        <p v-if="expenseForm.errors.department" class="mt-1 text-xs text-rose-600">{{ expenseForm.errors.department }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">Recipient / Payee Name</label>
                        <input v-model="expenseForm.recipient" type="text" required placeholder="e.g. Bicol Medical Supply / Brgy. Abella"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm" />
                        <p v-if="expenseForm.errors.recipient" class="mt-1 text-xs text-rose-600">{{ expenseForm.errors.recipient }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">Recipient Type</label>
                        <select v-model="expenseForm.recipient_type" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            <option value="Vendor / Supplier">Vendor / Supplier</option>
                            <option value="Citizen / Beneficiary">Citizen / Beneficiary</option>
                            <option value="Barangay LGU">Barangay LGU</option>
                            <option value="Utility / Partner">Utility / Partner</option>
                            <option value="Personnel / Operations">Personnel / Operations</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Purpose / Expense Line Item</label>
                        <input v-model="expenseForm.purpose" type="text" required placeholder="e.g. Purchase of rescue radios & emergency kits"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm" />
                        <p v-if="expenseForm.errors.purpose" class="mt-1 text-xs text-rose-600">{{ expenseForm.errors.purpose }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">Amount (PHP)</label>
                        <input v-model="expenseForm.amount" type="number" step="0.01" min="1" required placeholder="0.00"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm font-bold tabular-nums" />
                        <p v-if="expenseForm.errors.amount" class="mt-1 text-xs text-rose-600">{{ expenseForm.errors.amount }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">OBR / Voucher Ref. (Optional)</label>
                        <input v-model="expenseForm.reference" type="text" placeholder="Auto-generated if blank"
                               class="mt-1 w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">Processing Stage</label>
                        <select v-model="expenseForm.status" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            <option value="obr_pending">OBR Pending Budget Verification</option>
                            <option v-if="perms.can_certify_obr" value="obligated">Budget-Certified Obligation (Ready for Treasurer)</option>
                            <option v-if="perms.can_release_cash" value="disbursed">Disbursed / Cash Released (Treasury)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700">Date</label>
                        <input v-model="expenseForm.spent_at" type="date" class="mt-1 w-full rounded-xl border-slate-300 text-sm" />
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700">Barangay / Coverage</label>
                        <select v-model="expenseForm.barangay" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            <option value="Citywide">Citywide</option>
                            <option v-for="b in barangays" :key="b" :value="b">Brgy. {{ b }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" @click="expenseOpen = false"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="submit" :disabled="expenseForm.processing"
                            class="rounded-xl bg-ns-violet px-5 py-2 text-sm font-bold text-white hover:brightness-110 disabled:opacity-50">
                        {{ expenseForm.processing ? 'Submitting…' : 'Submit Request' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- City Treasurer Release Cash Modal -->
        <Modal :show="cashOpen" max-width="sm" @close="cashOpen = false">
            <form class="p-6 space-y-4" @submit.prevent="submitCashRelease">
                <h2 class="text-lg font-extrabold text-ns-ink">Treasury Cash Release</h2>
                <p class="text-xs text-slate-500">
                    Release <strong>{{ peso(cashTarget?.amount ?? 0) }}</strong> to <strong>{{ cashTarget?.recipient }}</strong>
                    (certified by {{ cashTarget?.obr_certified_by || 'Budget Office' }}).
                </p>
                <div>
                    <label class="block text-xs font-bold text-slate-700">Check / Disbursement Voucher Ref.</label>
                    <input v-model="cashForm.cash_ref" type="text" placeholder="e.g. CHK-2026-00412 (optional)"
                           class="mt-1 w-full rounded-xl border-slate-300 text-sm font-mono" />
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cashOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="cashForm.processing" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">
                        Confirm Cash Release
                    </button>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
