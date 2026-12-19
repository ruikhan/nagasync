<script setup>
/**
 * Two-Tier Assistance Review Queue (Modules A & B):
 *   1. Barangay Staff: validate resident/household & endorse to CSWDO (with 4h SLA for crisis cases)
 *   2. CSWDO / Lingkod: complete digital General Intake Sheet (GIS) & set grant / GL mode
 *   3. Budget / Mayor: verify program fund availability & approve voucher / GL
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import InputError from '@/Components/InputError.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, BadgeCheck, CheckCircle2, ChevronRight, ExternalLink, Search, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    applications: Object,
    counts: Object,
    filters: Object,
    permissions: Object,
});

useLiveData({ only: ['applications', 'counts'], interval: 15000 });

const STATUS_LABEL = {
    eligibility_pending: 'Eligibility Check',
    eligibility_approved: 'Eligibility Approved',
    submitted: 'Pending Barangay',
    brgy_endorsed: 'Endorsed to CSWDO',
    brgy_verified: 'Indigency Verified',
    assessed: 'GIS Assessed',
    case_assessed: 'Case Assessed',
    approved: 'Approved',
    approved_gl_cash: 'Approved (GL / Cash)',
    disbursed: 'Disbursed',
    released: 'Released',
    rejected: 'Rejected',
};

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const q = ref(props.filters?.q ?? '');
const status = ref(props.filters?.status || 'all');

const tabs = computed(() => [
    { key: 'all', label: 'All', count: props.counts?.all ?? 0 },
    { key: 'eligibility_pending', label: 'Eligibility Check', count: props.counts?.eligibility ?? 0 },
    { key: 'submitted', label: 'Barangay Check', count: props.counts?.submitted ?? 0 },
    { key: 'to_assess', label: 'CSWDO GIS', count: props.counts?.to_assess ?? 0 },
    { key: 'to_approve', label: 'Budget & Mayor', count: props.counts?.to_approve ?? 0 },
]);

const apply = () => router.get(route('staff.assistance.index'), {
    status: status.value === 'all' ? undefined : status.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setStatus = (key) => { status.value = key; apply(); };

const selectedId = ref(null);
const selected = computed(() => props.applications?.data?.find((a) => a.id === selectedId.value) ?? null);
watch(() => props.applications?.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });

const gisForm = useForm({
    grant_amount: '',
    payout_mode: 'cash',
    release_schedule_status: 'tba',
    release_announcement: '',
    partner_facility: '',
    interview_mode: 'in_person',
    crisis_summary: '',
    recommendation: '',
});

watch(selected, (a) => {
    gisForm.clearErrors();
    if (!a) return;
    gisForm.grant_amount = a.grant_amount ?? '';
    gisForm.payout_mode = a.payout_mode ?? (a.module === 'aics' ? 'guarantee_letter' : (a.module === '4ps' ? 'landbank_atm' : 'cash'));
    gisForm.release_schedule_status = a.release_schedule_status ?? 'tba';
    gisForm.release_announcement = a.release_announcement ?? '';
    gisForm.partner_facility = a.partner_facility ?? '';
    gisForm.interview_mode = a.gis_data?.interview_mode ?? 'in_person';
    gisForm.crisis_summary = a.gis_data?.crisis_summary ?? '';
    gisForm.recommendation = a.gis_data?.recommendation ?? '';
});

const approveEligibilityApp = () => {
    if (!selected.value) return;
    router.patch(route('staff.assistance.approve-eligibility', selected.value.id), {}, { preserveScroll: true });
};

const endorseApp = () => {
    if (!selected.value) return;
    router.patch(route('staff.assistance.endorse', selected.value.id), {}, { preserveScroll: true });
};

const submitGis = () => {
    if (!selected.value) return;
    gisForm.patch(route('staff.assistance.assess', selected.value.id), { preserveScroll: true });
};

const approveApp = () => {
    if (!selected.value) return;
    router.patch(route('staff.assistance.approve', selected.value.id), {}, { preserveScroll: true });
};

const rejectOpen = ref(false);
const rejectForm = useForm({ remarks: '' });
const confirmReject = () => {
    if (!selected.value || !rejectForm.remarks.trim()) return;
    rejectForm.patch(route('staff.assistance.reject', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => { rejectOpen.value = false; rejectForm.reset(); },
    });
};

const canVerifyEligibilitySelected = computed(() => props.permissions?.canVerifyEligibility && selected.value?.status === 'eligibility_pending');
const canEndorseSelected = computed(() => props.permissions?.canEndorse && selected.value?.status === 'submitted');
const canAssessSelected = computed(() => props.permissions?.canAssess && ['brgy_endorsed', 'brgy_verified'].includes(selected.value?.status));
const canApproveSelected = computed(() => props.permissions?.canApprove && ['assessed', 'case_assessed'].includes(selected.value?.status));
const canRejectSelected = computed(() => selected.value && !['disbursed', 'released', 'rejected'].includes(selected.value.status));
</script>

<template>
    <Head title="Assistance Queue" />
    <AuthenticatedLayout>
        <template #header>Educational &amp; AICS Assistance Queue</template>

        <div class="mx-auto max-w-7xl space-y-5">
            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search applications</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search tracking number, beneficiary name, or student LRN…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="q = ''; apply()" aria-label="Clear search"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white"><X class="h-3.5 w-3.5" /></button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                    <FilterTabs :model-value="status" :tabs="tabs" label="Filter queue" @update:model-value="setStatus" />
                    <span v-if="counts.emergency > 0" class="inline-flex items-center gap-1.5 rounded-full bg-red-500/20 px-3 py-1 text-xs font-bold text-red-200">
                        <AlertTriangle class="h-3.5 w-3.5" aria-hidden="true" /> {{ counts.emergency }} urgent AICS SLA case(s)
                    </span>
                </div>
            </div>

            <section v-if="applications.data.length" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="a in applications.data" :key="a.id">
                        <button type="button" :aria-pressed="selectedId === a.id" @click="selectedId = a.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition',
                                         selectedId === a.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-indigo-300">{{ a.tracking_number }}</span>
                                    <span class="truncate text-sm font-semibold text-slate-100">{{ a.beneficiary_name }}</span>
                                    <span v-if="a.is_emergency" class="rounded-full bg-red-500/20 px-2 py-0.5 text-[10px] font-bold text-red-300">URGENT</span>
                                    <span v-if="a.is_4ps" class="rounded-full bg-sky-500/20 px-2 py-0.5 text-[10px] font-bold text-sky-300">4Ps</span>
                                </span>
                                <span class="mt-0.5 block truncate text-xs text-slate-400">
                                    {{ a.program_name }} · Brgy. {{ a.barangay }} · {{ a.created_human }}
                                    <template v-if="a.grant_amount"> · {{ peso(a.grant_amount) }}</template>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2.5">
                                <StatusBadge :status="a.status" :label="STATUS_LABEL[a.status] ?? a.status" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center text-sm text-slate-400">
                No assistance applications match your current filter.
            </div>

            <Pagination :links="applications.links" />
        </div>

        <template #context>
            <ContextPanel v-if="selected" :title="selected.beneficiary_name" :subtitle="selected.tracking_number" @close="selectedId = null">
                <StatusBadge :status="selected.status" :label="STATUS_LABEL[selected.status] ?? selected.status" />

                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Program</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.program_name }}</dd></div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Applicant</dt>
                        <dd class="text-right font-semibold text-ns-ink">
                            {{ selected.applicant_name }}
                            <span v-if="selected.resident_verified" class="ml-1 inline-block rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Verified Resident</span>
                        </dd>
                    </div>
                    <div v-if="selected.applicant_phone" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Mobile</dt><dd class="font-mono text-xs font-semibold text-ns-ink">{{ selected.applicant_phone }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Barangay</dt><dd class="font-semibold text-ns-ink">{{ selected.barangay }}</dd></div>
                    <div v-if="selected.household_code" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Household</dt><dd class="font-mono font-semibold text-ns-ink">{{ selected.household_code }}</dd></div>
                    <div v-if="selected.student_lrn" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">LRN</dt><dd class="font-mono font-semibold text-ns-ink">{{ selected.student_lrn }}</dd></div>
                    <div v-if="selected.education_level" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Level / School</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.education_level }} · {{ selected.school_name }}</dd></div>
                    <div v-if="selected.module === 'educational'" class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Other Nat'l Grant</dt>
                        <dd class="font-semibold text-ns-ink">{{ selected.has_other_national_grant ? 'Yes (declared)' : 'None declared' }}</dd>
                    </div>
                    <div v-if="selected.indigency_tracking" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Residency / Indigency</dt><dd class="font-mono text-emerald-700">{{ selected.indigency_tracking }}</dd></div>
                    <div v-if="selected.grant_amount" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Grant Amount</dt><dd class="font-bold tabular-nums text-ns-ink">{{ peso(selected.grant_amount) }}</dd></div>
                </dl>

                <p v-if="selected.supporting_notes" class="rounded-xl bg-ns-canvas p-3 text-xs text-slate-700">{{ selected.supporting_notes }}</p>

                <div v-if="selected.attachments?.length" class="space-y-1.5">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Uploaded documents</p>
                    <a v-for="f in selected.attachments" :key="f.id" :href="route('assistance.attachments.show', f.id)" target="_blank" rel="noopener"
                       class="flex items-center justify-between gap-2 rounded-xl bg-ns-canvas px-3 py-2 text-xs font-semibold text-ns-violet hover:underline">
                        <span class="flex min-w-0 items-center gap-2">
                            <span v-if="f.label" class="shrink-0 rounded-full bg-ns-violet/10 px-2 py-0.5 text-[10px] font-bold text-ns-violet">{{ f.label }}</span>
                            <span class="truncate">{{ f.name }}</span>
                        </span>
                        <ExternalLink class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    </a>
                </div>

                <!-- Stage 1: Educational Eligibility Verification (Unlocks Citizen Requirements Form) -->
                <div v-if="canVerifyEligibilitySelected" class="space-y-2 border-t pt-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Step 1 · Eligibility &amp; School ID Verification</p>
                    <p class="text-xs text-slate-600">Review the student’s program criteria and attached School ID above. Approving unlocks the full requirements upload form.</p>
                    <button type="button" @click="approveEligibilityApp"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-ns-violet px-4 py-2.5 text-sm font-bold text-white hover:opacity-95">
                        <CheckCircle2 class="h-4 w-4" aria-hidden="true" /> Approve Eligibility &amp; Unlock Form
                    </button>
                </div>

                <div v-else-if="selected.status === 'eligibility_approved'" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-900">
                    Eligibility approved. Waiting for the citizen to upload and submit their required documents.
                </div>

                <!-- Stage 2: Barangay Validation -->
                <div v-if="canEndorseSelected" class="border-t pt-4">
                    <button type="button" @click="endorseApp"
                            class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">
                        Endorse to CSWDO (auto-link residency/indigency)
                    </button>
                </div>

                <!-- Stage 3: CSWDO GIS Intake -->
                <form v-if="canAssessSelected" class="space-y-3 border-t pt-4" @submit.prevent="submitGis">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">CSWDO General Intake Sheet (GIS)</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600">Grant (PHP)</label>
                            <input v-model="gisForm.grant_amount" type="number" min="1" step="0.01" required class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            <InputError :message="gisForm.errors.grant_amount" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600">Payout mode</label>
                            <select v-model="gisForm.payout_mode" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                <option value="cash">Cash Claim Stub</option>
                                <option value="landbank_atm">Landbank ATM Card (4Ps)</option>
                                <option value="ewallet">E-Wallet / Bank</option>
                                <option value="guarantee_letter">Guarantee Letter (GL)</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600">Release Schedule</label>
                            <select v-model="gisForm.release_schedule_status" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                <option value="tba">To Be Announced</option>
                                <option value="announced">Announced</option>
                                <option value="released">Released</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600">Release Announcement</label>
                            <input v-model="gisForm.release_announcement" type="text" placeholder="e.g. Dec 15 via Landbank ATM" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                        </div>
                    </div>
                    <div v-if="gisForm.payout_mode === 'guarantee_letter'">
                        <label class="block text-xs font-semibold text-slate-600">Partner hospital / funeral home</label>
                        <input v-model="gisForm.partner_facility" type="text" required class="mt-1 w-full rounded-xl border-ns-mist text-sm" placeholder="Bicol Medical Center" />
                        <InputError :message="gisForm.errors.partner_facility" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Interview mode</label>
                        <select v-model="gisForm.interview_mode" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                            <option value="in_person">In-person</option>
                            <option value="video">Video interview</option>
                            <option value="phone">Phone interview</option>
                            <option value="document_review">Document review</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">GIS crisis / assessment summary</label>
                        <textarea v-model="gisForm.crisis_summary" rows="2" required class="mt-1 w-full rounded-xl border-ns-mist text-sm"></textarea>
                        <InputError :message="gisForm.errors.crisis_summary" />
                    </div>
                    <button type="submit" :disabled="gisForm.processing"
                            class="w-full rounded-xl bg-ns-violet px-4 py-2.5 text-sm font-bold text-white hover:opacity-90 disabled:opacity-50">
                        {{ gisForm.processing ? 'Saving…' : 'Complete GIS & forward to Budget/Mayor' }}
                    </button>
                </form>

                <!-- Stage 4: Budget & Mayor Approval -->
                <div v-if="canApproveSelected" class="space-y-2 border-t pt-4">
                    <p class="text-xs text-slate-600">
                        Remaining program fund: <strong class="tabular-nums">{{ peso(selected.program_remaining) }}</strong>
                    </p>
                    <button type="button" @click="approveApp"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">
                        <CheckCircle2 class="h-4 w-4" aria-hidden="true" /> Reserve budget &amp; approve voucher
                    </button>
                </div>

                <template v-if="canRejectSelected" #actions>
                    <button type="button" @click="rejectOpen = true"
                            class="rounded-xl bg-red-500/15 px-4 py-2 text-xs font-semibold text-red-300 ring-1 ring-inset ring-red-400/35 hover:bg-red-500/25">
                        Reject application
                    </button>
                </template>
            </ContextPanel>
        </template>

        <ConfirmDialog :open="rejectOpen" title="Reject this application?" message="The applicant will be notified with your reason."
                       confirm-label="Yes, reject" tone="danger" :busy="rejectForm.processing" :disabled="!rejectForm.remarks.trim()" focus-field
                       @confirm="confirmReject" @cancel="rejectOpen = false">
            <textarea v-model="rejectForm.remarks" rows="3" placeholder="Reason for rejection…" class="w-full rounded-xl border-ns-mist text-sm"></textarea>
            <InputError class="mt-1" :message="rejectForm.errors.remarks" />
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>
