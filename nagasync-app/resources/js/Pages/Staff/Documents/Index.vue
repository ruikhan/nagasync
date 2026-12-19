<script setup>
/**
 * Document queue inside the command frame: scan the list, open a request in the right-hand panel,
 * and approve / reject / send back without leaving the page. Filters and search run on the server,
 * so counts and results cover every page of the queue.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head, Link, router } from '@inertiajs/vue3';
import { BadgeCheck, Ban, Check, ChevronRight, Download, ExternalLink, FileSearch, Inbox, Info, Landmark, Play, RotateCcw, Search, UserCheck, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({ documents: Object, transitions: Object, counts: Object, filters: Object });

useLiveData({ only: ['documents', 'counts'], interval: 15000 });

const label = (s) => String(s ?? '').replace(/_/g, ' ');

// ---- Filters and search (server side) ----
const TAB_DEFS = [
    ['all', 'All'], ['open', 'Awaiting review'], ['pending', 'Pending'], ['processing', 'Processing'],
    ['needs_resubmission', 'Needs resubmission'], ['approved', 'Approved'], ['released', 'Released'],
    ['rejected', 'Rejected'], ['revoked', 'Revoked'],
];
const status = ref(props.filters.status || 'all');
const q = ref(props.filters.q ?? '');
const tabs = computed(() => TAB_DEFS.map(([key, text]) => ({ key, label: text, count: props.counts?.[key] ?? 0 })));

const apply = () => router.get(route('staff.documents.index'), {
    status: status.value === 'all' ? undefined : status.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });
const setStatus = (key) => { status.value = key; apply(); };
const clearSearch = () => { q.value = ''; apply(); };

// ---- Selected request (opens the right-hand panel) ----
const selectedId = ref(null);
const selected = computed(() => props.documents.data.find((d) => d.id === selectedId.value) ?? null);
watch(() => props.documents.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });

const feeText = (d) => (d.fee_total == null ? 'Not assessed' : Number(d.fee_total) > 0 ? peso(d.fee_total) : 'Free');
// A City Hall request cannot be approved until its fee is assessed, so say so before the click
const needsAssessment = (d) => d.level === 'city' && d.fee_total == null;
const needsEndorsements = (d) => d.is_business_permit && d.endorsements_cleared < d.endorsements_total;
const isOpen = (st) => ['pending', 'processing', 'needs_resubmission'].includes(st);

// ---- Actions ----
const actions = {
    processing: { label: 'Start processing', icon: Play, cls: 'bg-indigo-500 text-white hover:bg-indigo-400' },
    approved: { label: 'Approve', icon: Check, cls: 'bg-emerald-600 text-white hover:bg-emerald-500' },
    rejected: { label: 'Reject', icon: X, cls: 'bg-red-500/15 text-red-300 ring-1 ring-inset ring-red-400/35 hover:bg-red-500/25' },
    revoked: { label: 'Revoke', icon: Ban, cls: 'bg-white/[0.06] text-slate-200 ring-1 ring-inset ring-white/15 hover:bg-white/[0.12]' },
    needs_resubmission: { label: 'Ask to resubmit', icon: RotateCcw, cls: 'bg-amber-500/15 text-amber-300 ring-1 ring-inset ring-amber-400/35 hover:bg-amber-500/25' },
};
// Safe lookup: an unknown status can never crash the page
const actionFor = (s) => actions[s] ?? { label: label(s), icon: null, cls: 'bg-white/[0.06] text-slate-200 ring-1 ring-inset ring-white/15 hover:bg-white/[0.12]' };
const needsReason = ['rejected', 'revoked', 'needs_resubmission'];
const confirmText = {
    approved: 'The resident will see this document as approved. A free document is issued immediately; a paid one is released at the counter.',
    rejected: 'The resident will see your reason. They can submit a new request.',
    revoked: 'The document will no longer be valid. The resident will see your reason.',
    needs_resubmission: 'The resident will see what to fix and can send the request again.',
};
const reasonChips = ['Incomplete information', 'Cannot verify residency', 'Duplicate request', 'Blurry or missing attachment'];

const dialog = ref(null); // { doc, status }
const remarks = ref('');
const busy = ref(false);
const error = ref('');

function send(doc, newStatus, text) {
    router.patch(route('staff.documents.update', doc.id), { status: newStatus, remarks: text }, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => { dialog.value = null; error.value = ''; },
        onError: (errs) => { error.value = errs.status ?? errs.remarks ?? 'Could not update this request.'; },
    });
}
function choose(doc, newStatus) {
    if (newStatus === 'processing') return send(doc, newStatus, null); // low-risk step, no confirmation needed
    remarks.value = '';
    error.value = '';
    dialog.value = { doc, status: newStatus };
}
const reasonMissing = computed(() => !!dialog.value && needsReason.includes(dialog.value.status) && !remarks.value.trim());
function confirm() {
    if (!dialog.value || reasonMissing.value) return;
    const { doc, status: s } = dialog.value;
    send(doc, s, needsReason.includes(s) ? remarks.value.trim() : null);
}
</script>

<template>
    <Head title="Document Queue" />
    <AuthenticatedLayout>
        <template #header>Document Queue</template>

        <div class="mx-auto max-w-7xl space-y-5">
            <!-- Compact operational guidance bar -->
            <div class="flex items-start gap-2.5 rounded-xl border border-indigo-400/20 bg-indigo-500/10 px-4 py-2.5 text-xs leading-relaxed text-slate-300">
                <Info class="mt-0.5 h-4 w-4 shrink-0 text-indigo-300" aria-hidden="true" />
                <p>
                    Open a request to inspect it on the right. <strong class="font-semibold text-white">Start processing</strong> notifies the resident you're reviewing it;
                    <strong class="font-semibold text-white">Approve</strong> issues free documents immediately or queues paid ones for the counter.
                </p>
            </div>

            <!-- Search + status filter toolbar -->
            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search requests</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search by tracking number, resident name, document, or barangay…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-9 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="clearSearch" aria-label="Clear search"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 transition hover:bg-white/10 hover:text-white">
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                    <FilterTabs :model-value="status" :tabs="tabs" label="Filter by status" @update:model-value="setStatus" />
                </div>
            </div>

            <!-- Requests table/list -->
            <section v-if="documents.data.length" aria-label="Requests" class="cc-card overflow-hidden">
                <div class="hidden grid-cols-12 items-center gap-3 border-b border-white/[0.07] bg-white/[0.02] px-5 py-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 md:grid">
                    <span class="col-span-5">Request &amp; Resident</span>
                    <span class="col-span-3">Tracking #</span>
                    <span class="col-span-2 text-right">Fee / Age</span>
                    <span class="col-span-2 text-right">Status</span>
                </div>
                <ul class="divide-y divide-white/[0.06] p-1.5">
                    <li v-for="d in documents.data" :key="d.id">
                        <button type="button" :aria-pressed="selectedId === d.id" @click="selectedId = d.id"
                                :class="['group grid w-full grid-cols-1 items-center gap-2 rounded-xl px-3.5 py-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none md:grid-cols-12 md:gap-3',
                                         selectedId === d.id
                                             ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35'
                                             : 'hover:bg-white/[0.04]']">
                            <span class="min-w-0 md:col-span-5">
                                <span class="block truncate text-sm font-semibold text-slate-100">{{ d.document_type }}</span>
                                <span class="mt-0.5 block truncate text-xs text-slate-400">
                                    {{ d.citizen }}<template v-if="d.barangay"> · {{ d.barangay }}</template>
                                </span>
                            </span>
                            <span class="hidden md:col-span-3 md:block">
                                <span class="inline-block rounded-md border border-white/[0.08] bg-white/[0.04] px-2 py-0.5 font-mono text-xs text-slate-300">{{ d.tracking_number }}</span>
                            </span>
                            <span class="hidden text-right md:col-span-2 md:block">
                                <span class="block text-sm font-semibold tabular-nums text-slate-100">{{ feeText(d) }}</span>
                                <span class="block text-xs text-slate-400">{{ d.created_human }}</span>
                            </span>
                            <span class="flex items-center justify-between gap-2 md:col-span-2 md:justify-end">
                                <span class="font-mono text-xs text-slate-400 md:hidden">{{ d.tracking_number }} · {{ feeText(d) }}</span>
                                <span class="flex items-center gap-2">
                                    <StatusBadge :status="d.status" />
                                    <ChevronRight class="h-4 w-4 text-slate-500 transition group-hover:translate-x-0.5 group-hover:text-slate-300 motion-reduce:transition-none" aria-hidden="true" />
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="cc-card border-2 border-dashed border-white/15 p-10 text-center">
                <Inbox class="mx-auto h-8 w-8 text-indigo-300/60" aria-hidden="true" />
                <p class="mt-3 font-semibold text-slate-100">{{ (filters.status || filters.q) ? 'No requests match your filters' : 'The queue is empty' }}</p>
                <p class="mt-1 text-sm text-slate-400">{{ (filters.status || filters.q) ? 'Try a different filter or search term.' : 'New requests from residents will appear here.' }}</p>
            </div>

            <Pagination :links="documents.links" />
        </div>

        <!-- Request details and actions, without leaving the list -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.document_type" :subtitle="selected.tracking_number" @close="selectedId = null">
                <div class="rounded-xl border border-white/[0.07] bg-white/[0.03] p-3.5 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <StatusBadge :status="selected.status" />
                        <span class="text-xs font-medium text-slate-400">{{ selected.level === 'city' ? 'City Hall' : 'Barangay' }}</span>
                    </div>
                    <p class="text-sm text-slate-300"><span class="text-slate-500">Purpose:</span> {{ selected.purpose }}</p>
                </div>

                <dl class="divide-y divide-white/[0.07] text-sm">
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="text-slate-400">Resident</dt>
                        <dd class="flex items-center gap-1.5 font-semibold text-slate-100">
                            <span>{{ selected.citizen }}</span>
                            <BadgeCheck v-if="selected.resident?.verified" class="h-4 w-4 text-emerald-400" aria-label="Verified resident" />
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-400">Barangay</dt><dd class="font-semibold text-slate-100">{{ selected.barangay }}</dd></div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-400">Office</dt><dd class="font-semibold text-slate-100">{{ selected.level === 'city' ? 'City Hall' : 'Barangay' }}</dd></div>
                    <div v-if="selected.is_business_permit" class="flex justify-between gap-4 py-2.5">
                        <dt class="text-slate-400">Endorsements</dt>
                        <dd class="font-semibold tabular-nums text-slate-100">{{ selected.endorsements_cleared }} / {{ selected.endorsements_total }} cleared</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-400">Fee</dt><dd class="font-semibold tabular-nums text-slate-100">{{ feeText(selected) }}</dd></div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-400">Requested</dt><dd class="font-semibold text-slate-100">{{ selected.created_human }}</dd></div>
                </dl>

                <!-- Automatically displayed Personal Information required for this specific document process -->
                <div v-if="selected.required_personal_info?.length" class="space-y-2 rounded-xl border border-indigo-400/25 bg-indigo-500/10 p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-indigo-200">
                            <UserCheck class="h-3.5 w-3.5" aria-hidden="true" />
                            Required Details ({{ selected.document_type }})
                        </p>
                        <a v-if="selected.resident?.valid_id_url" :href="selected.resident.valid_id_url" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-300 hover:underline">
                            View Valid ID <ExternalLink class="h-3 w-3" aria-hidden="true" />
                        </a>
                    </div>
                    <dl class="divide-y divide-white/[0.08] text-xs">
                        <div v-for="info in selected.required_personal_info" :key="info.key" class="flex items-baseline justify-between gap-3 py-1.5">
                            <dt class="text-slate-300">{{ info.label }}</dt>
                            <dd class="text-right font-semibold text-white">{{ info.display_value || 'Missing' }}</dd>
                        </div>
                    </dl>
                </div>

                <p v-if="!selected.requirements_complete && isOpen(selected.status)" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-inset ring-amber-300">
                    Some attached requirements still need review. Open <strong>Review files</strong> before approving.
                </p>

                <p v-if="selected.remarks" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-inset ring-amber-300">
                    <span class="font-semibold">{{ selected.status === 'needs_resubmission' ? 'Sent back' : 'Note' }}:</span> {{ selected.remarks }}
                </p>

                <p v-if="needsAssessment(selected) && isOpen(selected.status)" class="rounded-xl bg-sky-50 p-3 text-sm text-sky-900 ring-1 ring-inset ring-sky-300">
                    This City Hall request cannot be approved until its fee is assessed. Open the file review to assess it.
                </p>

                <p v-if="needsEndorsements(selected) && isOpen(selected.status)" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-inset ring-amber-300">
                    Waiting for all departmental endorsements (Zoning, Health, Engineering, BFP) before approval.
                </p>

                <div class="space-y-2 border-t border-white/[0.07] pt-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Files &amp; Certificate</p>
                    <div class="flex flex-wrap gap-2">
                        <Link :href="route('staff.documents.review', selected.id)"
                              class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3.5 py-2 text-xs font-semibold text-indigo-200 transition hover:bg-indigo-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                            <FileSearch class="h-4 w-4" aria-hidden="true" /> {{ isOpen(selected.status) ? 'Review files' : 'View files' }}
                        </Link>
                        <!-- A released barangay doc or business permit has a printable PDF certificate/permit -->
                        <a v-if="selected.status === 'released' && (selected.level !== 'city' || selected.is_business_permit)" :href="route('documents.pdf', selected.id)" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400">
                            <Download class="h-4 w-4" aria-hidden="true" /> {{ selected.is_business_permit ? 'Download PDF permit' : 'Download PDF certificate' }}
                        </a>
                        <Link v-if="selected.status === 'approved'" :href="route('staff.index', { q: selected.tracking_number })"
                              class="inline-flex items-center gap-1.5 rounded-xl border border-white/15 bg-white/[0.06] px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/[0.12] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                            <Landmark class="h-4 w-4" aria-hidden="true" /> Release at counter
                        </Link>
                    </div>
                </div>

                <p v-if="!(transitions[selected.status] ?? []).length" class="text-xs text-slate-500">No further status actions for this request.</p>

                <template v-if="(transitions[selected.status] ?? []).length" #actions>
                    <button v-for="s in transitions[selected.status]" :key="s" type="button" @click="choose(selected, s)"
                            :disabled="busy || (s === 'approved' && (needsAssessment(selected) || needsEndorsements(selected) || !selected.requirements_complete))"
                            :title="s === 'approved' && !selected.requirements_complete ? 'Verify attached requirements first' : (s === 'approved' && needsEndorsements(selected) ? 'Clear all departmental endorsements first' : (s === 'approved' && needsAssessment(selected) ? 'Assess the fee first' : undefined))"
                            :class="['inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:cursor-not-allowed disabled:opacity-50', actionFor(s).cls]">
                        <component :is="actionFor(s).icon" v-if="actionFor(s).icon" class="h-3.5 w-3.5" aria-hidden="true" /> {{ actionFor(s).label }}
                    </button>
                </template>
            </ContextPanel>
        </template>

        <!-- Confirmation (with a reason where the resident needs one) -->
        <ConfirmDialog :open="!!dialog" :title="dialog ? `${actionFor(dialog.status).label} this request?` : ''"
                       :message="dialog ? `${dialog.doc.document_type} · ${dialog.doc.citizen}. ${confirmText[dialog.status] ?? ''}` : ''"
                       :confirm-label="dialog ? `Yes, ${actionFor(dialog.status).label.toLowerCase()}` : 'Confirm'"
                       :tone="dialog && ['rejected', 'revoked'].includes(dialog.status) ? 'danger' : 'default'"
                       :busy="busy" :disabled="reasonMissing" focus-field
                       @confirm="confirm" @cancel="dialog = null">
            <div v-if="dialog && needsReason.includes(dialog.status)">
                <label class="text-sm font-bold text-ns-ink" for="reason">Reason (shown to the resident)</label>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button v-for="c in reasonChips" :key="c" type="button" @click="remarks = c"
                            class="rounded-full bg-ns-violet/15 px-3 py-1 text-xs font-semibold text-ns-navy transition hover:bg-ns-violet/25">{{ c }}</button>
                </div>
                <textarea id="reason" v-model="remarks" rows="3" placeholder="Explain briefly so the resident knows what to do next"
                          class="mt-2 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
            </div>
            <p v-if="error" role="alert" class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">
                {{ error }}
                <Link v-if="dialog" :href="route('staff.documents.review', dialog.doc.id)" class="ml-1 font-bold underline">Open the file review</Link>
            </p>
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>