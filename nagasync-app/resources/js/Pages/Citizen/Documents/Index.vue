<script setup>
/**
 * Activity: where a resident tracks every request they have made, laid out like a filing cabinet.
 *   Drawers  = where a request stands (In progress, Ready to claim, Issued, Closed)
 *   Folders  = one per request, shelved newest first under its month
 *   Papers   = inside a folder: the requirements, fee, QR code and certificate
 * Starting a new request opens the same popup as the Services page.
 */
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import CabinetDrawers from '@/Components/CabinetDrawers.vue';
import RequestCalendar from '@/Components/RequestCalendar.vue';
import RequestDocumentModal from '@/Components/RequestDocumentModal.vue';
import RequestFolder from '@/Components/RequestFolder.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { DRAWERS, drawerOf, monthOf, needsAction, requestDate } from '@/utils/cabinet';
import { dayKey, fromKey, marksFrom } from '@/utils/dateKey';
import { peso } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, Archive, ArrowRight, CheckCircle2, Clock, CreditCard, ExternalLink, FileText, GraduationCap, HeartHandshake, Paperclip, Plus, QrCode, Search, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    // { barangay: [...types], city: [...types] }
    groups: { type: Object, default: () => ({ barangay: [], city: [] }) },
    documents: { type: Array, default: () => [] },
    assistanceApplications: { type: Array, default: () => [] },
    initialTab: { type: String, default: 'documents' },
    // { 'Business Permit (New)': [{ id, name, description, is_required, kind, satisfied_by_type, allow_upload_fallback, max_age_days }], ... }
    requirements: { type: Object, default: () => ({}) },
    // { [requirementId]: [{ id, tracking_number, document_type, issued_at }] }  approved docs the resident can reuse
    linkable: { type: Object, default: () => ({}) },
    // { [requirementId]: { id, tracking_number, status } | null }  a matching request already in progress
    inProgress: { type: Object, default: () => ({}) },
    // Types where the business itself is the purpose, so "What is it for?" is skipped
    purposeless: { type: Array, default: () => [] },
    // { [type]: [{ key, label, fee, student }] }  purposes the citizen picks from (empty = free-text purpose)
    purposes: { type: Object, default: () => ({}) },
    // { [type]: [{ key, label, type, required, options }] }  details printed on the certificate
    personalFields: { type: Object, default: () => ({}) },
    residentProfile: { type: Object, default: () => ({}) },
    profileSatisfied: { type: Object, default: () => ({}) },
    // Online payment surcharge in pesos
    convenienceFee: { type: Number, default: 0 },
    // Document type to open the request form on (?type=... from a link elsewhere in the app)
    preselect: { type: String, default: null },
});

// A tracker should not go stale: statuses refresh on their own (and when the tab is shown again)
useLiveData({ only: ['documents', 'assistanceApplications'], interval: 30000 });

const activeTab = ref(props.initialTab === 'assistance' ? 'assistance' : 'documents');
const setActivityTab = (next) => {
    activeTab.value = next;
    selectedDate.value = null;
    query.value = '';
};

const LEVEL_LABELS = {
    elementary: 'Elementary',
    jhs: 'Junior High School',
    shs: 'Senior High School',
    vocational: 'Vocational / TVET',
    college: 'College / Tertiary',
};

const ASSIST_STATUS_LABEL = {
    eligibility_pending: 'Eligibility Under Review',
    eligibility_approved: 'Eligibility Approved (Upload Docs)',
    submitted: 'Submitted (Barangay check)',
    brgy_endorsed: 'Barangay Endorsed (to CSWDO)',
    brgy_verified: 'Barangay Indigency Verified',
    assessed: 'CSWDO GIS Assessed',
    case_assessed: 'Social Case Assessed',
    approved: 'Approved (Ready for Claim)',
    approved_gl_cash: 'Approved (GL / Cash Ready)',
    disbursed: 'Disbursed',
    released: 'Released',
    rejected: 'Not Approved',
};

const ASSIST_STEPS = ['Submitted', 'Barangay', 'CSWDO GIS', 'Approved', 'Released'];
const assistStepIndex = (s) => ({
    eligibility_pending: -1,
    eligibility_approved: -1,
    submitted: 0,
    brgy_endorsed: 1,
    brgy_verified: 1,
    assessed: 2,
    case_assessed: 2,
    approved: 3,
    approved_gl_cash: 3,
    disbursed: 4,
    released: 4,
    rejected: -1,
}[s] ?? 0);

const MODULE_META = {
    educational: { label: 'Educational Assistance', badge: 'bg-indigo-100 text-indigo-800', icon: GraduationCap },
    '4ps': { label: '4Ps Cash Grant', badge: 'bg-sky-100 text-sky-800', icon: CreditCard },
    aics: { label: 'AICS Crisis Aid', badge: 'bg-rose-100 text-rose-800', icon: HeartHandshake },
};

const assistFilter = ref('all');
const assistCounts = computed(() => {
    const list = props.assistanceApplications;
    return {
        all: list.length,
        action: list.filter((a) => a.status === 'eligibility_approved').length,
        review: list.filter((a) => ['eligibility_pending', 'submitted', 'brgy_endorsed', 'brgy_verified', 'assessed', 'case_assessed'].includes(a.status)).length,
        approved: list.filter((a) => ['approved', 'approved_gl_cash', 'disbursed', 'released'].includes(a.status)).length,
        closed: list.filter((a) => a.status === 'rejected').length,
    };
});
const assistFilters = computed(() => [
    { key: 'all', label: 'All', count: assistCounts.value.all },
    { key: 'action', label: 'Action Needed', count: assistCounts.value.action },
    { key: 'review', label: 'In Review', count: assistCounts.value.review },
    { key: 'approved', label: 'Approved / Released', count: assistCounts.value.approved },
    { key: 'closed', label: 'Closed', count: assistCounts.value.closed },
]);
const shownAssistance = computed(() => props.assistanceApplications.filter((a) => {
    if (assistFilter.value === 'action' && a.status !== 'eligibility_approved') return false;
    if (assistFilter.value === 'review' && !['eligibility_pending', 'submitted', 'brgy_endorsed', 'brgy_verified', 'assessed', 'case_assessed'].includes(a.status)) return false;
    if (assistFilter.value === 'approved' && !['approved', 'approved_gl_cash', 'disbursed', 'released'].includes(a.status)) return false;
    if (assistFilter.value === 'closed' && a.status !== 'rejected') return false;
    if (selectedDate.value && dayKey(a.created_at) !== selectedDate.value) return false;
    if (needle.value && ![a.tracking_number, a.program_name, a.beneficiary_name, a.student_lrn, a.school_name].some((v) => String(v ?? '').toLowerCase().includes(needle.value))) return false;
    return true;
}));

// ---- What is in the cabinet -------------------------------------------------
const time = (d) => new Date(requestDate(d) ?? 0).getTime() || 0;
const docs = computed(() => [...props.documents].sort((a, b) => time(b) - time(a))); // newest first

// Counts cover every request, so they stay put while the list below is filtered
const drawers = computed(() => DRAWERS.map((d) => {
    const inDrawer = docs.value.filter((x) => drawerOf(x.status) === d.key);
    return { key: d.key, label: d.label, hint: d.hint, count: inDrawer.length, attention: inDrawer.filter(needsAction).length };
}));
const attentionTotal = computed(() => docs.value.filter(needsAction).length);

// ---- Filters ----------------------------------------------------------------
const drawer = ref(null); // drawer key, or null = every drawer
const query = ref('');
const selectedDate = ref(null); // 'YYYY-MM-DD' (local time) from the calendar
const attentionOnly = ref(false);

const needle = computed(() => query.value.trim().toLowerCase());
const filtering = computed(() => !!(drawer.value || needle.value || selectedDate.value || attentionOnly.value));

const shown = computed(() => docs.value.filter((d) => (
    (!drawer.value || drawerOf(d.status) === drawer.value)
    && (!attentionOnly.value || needsAction(d))
    && (!selectedDate.value || dayKey(requestDate(d)) === selectedDate.value)
    && (!needle.value || [d.tracking_number, d.document_type, d.purpose].some((v) => String(v ?? '').toLowerCase().includes(needle.value)))
)));

// Shelve the folders by month, newest first
const months = computed(() => {
    const out = [];
    for (const d of shown.value) {
        const m = monthOf(requestDate(d));
        let group = out.find((g) => g.key === m.key);
        if (!group) {
            group = { ...m, docs: [] };
            out.push(group);
        }
        group.docs.push(d);
    }
    return out;
});

const drawerLabel = computed(() => DRAWERS.find((d) => d.key === drawer.value)?.label ?? '');
const dateLabel = computed(() => (selectedDate.value
    ? fromKey(selectedDate.value).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })
    : ''));

// { 'YYYY-MM-DD': [status, ...] }, used by the calendar for its colored dots
const dateMarks = computed(() => (
    activeTab.value === 'assistance'
        ? marksFrom(props.assistanceApplications, (a) => a.created_at)
        : marksFrom(props.documents, requestDate)
));

function clearFilters() {
    drawer.value = null;
    assistFilter.value = 'all';
    query.value = '';
    selectedDate.value = null;
    attentionOnly.value = false;
}
function showAttention() {
    clearFilters();
    attentionOnly.value = true;
}

// ---- New request (the same popup as on the Services page) ---------------------
const formData = computed(() => ({
    groups: props.groups,
    requirements: props.requirements,
    profileSatisfied: props.profileSatisfied,
    residentProfile: props.residentProfile,
    linkable: props.linkable,
    inProgress: props.inProgress,
    purposeless: props.purposeless,
    purposes: props.purposes,
    personalFields: props.personalFields,
}));

const modal = ref({ open: false, type: null, resumeFor: null });
const openRequest = (type = null, resumeFor = null) => { modal.value = { open: true, type, resumeFor }; };
const closeRequest = () => { modal.value = { ...modal.value, open: false }; };

// Once sent, show everything so the new folder is easy to find
const onSubmitted = () => clearFilters();

onMounted(() => {
    if (window.location.hash === '#assistance') activeTab.value = 'assistance';
    if (props.preselect) openRequest(props.preselect);
});

const steps = [
    { t: 'Choose', d: 'Barangay or City Hall document.' },
    { t: 'Attach', d: 'Upload requirements or reuse your approved barangay documents.' },
    { t: 'Staff check', d: 'Staff verify your uploads and confirm the fee before approving.' },
    { t: 'Claim', d: 'Free documents are issued on approval. Otherwise show your QR code at the counter and pay.' },
];
</script>

<template>
    <Head title="Activity" />
    <AuthenticatedLayout>
        <template #header>Activity</template>

        <!-- Mobile header: request history calendar (on desktop it sits above the folders) -->
        <template #mobile-extra>
            <RequestCalendar v-model="selectedDate" :marks="dateMarks" />
        </template>

        <div class="mx-auto max-w-4xl space-y-5 pb-24 md:pb-8">
            <!-- Ref 1: Separated Activity Pill Switcher (Solid White Active Pill + Dark Count Chip) -->
            <div class="cz-tab-track relative grid grid-cols-2 rounded-full p-1.5" role="tablist" aria-label="Activity view">
                <span aria-hidden="true"
                      class="cz-tab-active pointer-events-none absolute bottom-1.5 left-1.5 top-1.5 w-[calc(50%-0.375rem)] rounded-full transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                      :class="activeTab === 'assistance' ? 'translate-x-full' : 'translate-x-0'" />
                <button type="button" role="tab" :aria-selected="activeTab === 'documents'" @click="setActivityTab('documents')"
                        class="relative z-10 flex items-center justify-center gap-2 rounded-full px-3 py-2.5 text-xs font-bold transition-colors sm:text-sm"
                        :class="activeTab === 'documents' ? 'text-[#0a0a0f]' : 'text-slate-300 hover:text-white'">
                    <FileText class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">Documents</span>
                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums',
                                   activeTab === 'documents' ? 'bg-[#0a0a0f] text-white' : 'bg-white/15 text-white']">{{ docs.length }}</span>
                </button>
                <button type="button" role="tab" :aria-selected="activeTab === 'assistance'" @click="setActivityTab('assistance')"
                        class="relative z-10 flex items-center justify-center gap-2 rounded-full px-3 py-2.5 text-xs font-bold transition-colors sm:text-sm"
                        :class="activeTab === 'assistance' ? 'text-[#0a0a0f]' : 'text-slate-300 hover:text-white'">
                    <GraduationCap class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">Educational &amp; Aid</span>
                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums',
                                   activeTab === 'assistance' ? 'bg-[#0a0a0f] text-white' : assistCounts.action > 0 ? 'bg-emerald-400 text-[#0a0a0f]' : 'bg-white/15 text-white']">{{ assistanceApplications.length }}</span>
                </button>
            </div>

            <!-- Ref 2: Velvet Plum-Glass Activity Command Bar + Ref 1 Gradient-Outline CTA -->
            <div class="cz-glass-card ns-enter rounded-[1.75rem] p-4 sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-extrabold tracking-tight text-white sm:text-lg">
                            {{ activeTab === 'documents' ? 'Document Request History' : 'Educational & Assistance History' }}
                        </h2>
                        <p class="text-xs text-slate-300/80">
                            {{ activeTab === 'documents'
                                ? 'Follow every barangay or City Hall certificate from submission to release.'
                                : 'Track eligibility checks, requirement submissions, and grant disbursements.' }}
                        </p>
                    </div>
                    <button v-if="activeTab === 'documents'" type="button" aria-haspopup="dialog" @click="openRequest()"
                            class="cz-btn-gradient-outline inline-flex shrink-0 items-center justify-center gap-2 rounded-full px-5 py-2.5 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <Plus class="h-4 w-4" aria-hidden="true" /> Request a document
                    </button>
                    <Link v-else :href="route('assistance.index')"
                          class="cz-btn-gradient-outline inline-flex shrink-0 items-center justify-center gap-2 rounded-full px-5 py-2.5 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <Plus class="h-4 w-4" aria-hidden="true" /> Apply for assistance
                    </Link>
                </div>

                <label v-if="(activeTab === 'documents' && docs.length) || (activeTab === 'assistance' && assistanceApplications.length)" class="relative mt-3.5 block">
                    <span class="sr-only">Search your activity</span>
                    <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-300/75" aria-hidden="true" />
                    <input v-model="query" type="search"
                           :placeholder="activeTab === 'documents' ? 'Search tracking no., type, or purpose…' : 'Search tracking no., program, student, or LRN…'"
                           class="cz-input w-full rounded-full py-2.5 pl-11 pr-10 text-sm" />
                    <button v-if="query" type="button" aria-label="Clear search" @click="query = ''"
                            class="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-300 hover:bg-white/10 hover:text-white">
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </label>
            </div>

            <Transition mode="out-in"
                        enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
                        enter-from-class="opacity-0 translate-y-2"
                        enter-to-class="opacity-100 translate-y-0"
                        leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                        leave-from-class="opacity-100 translate-y-0"
                        leave-to-class="opacity-0 -translate-y-1">
            <!-- ==================== TAB 1: DOCUMENT REQUESTS ==================== -->
            <div v-if="activeTab === 'documents'" key="documents-tab" class="space-y-5">
            <!-- Something needs the resident -->
            <div v-if="attentionTotal && !attentionOnly" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-orange-200 bg-orange-50 p-4 text-orange-950 shadow-sm">
                <p class="flex items-center gap-2.5 text-sm font-bold">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-orange-100 text-ns-coral">
                        <AlertTriangle class="h-4 w-4" aria-hidden="true" />
                    </span>
                    {{ attentionTotal }} {{ attentionTotal === 1 ? 'request needs' : 'requests need' }} your action
                </p>
                <button type="button" @click="showAttention"
                        class="rounded-full bg-ns-coral px-4 py-1.5 text-xs font-bold text-white shadow-sm transition hover:brightness-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-coral focus-visible:ring-offset-2">
                    Show action items
                </button>
            </div>

            <!-- Nothing filed yet (Ref 3 Stark White Focus Card) -->
            <section v-if="!docs.length" class="cz-focus-card rounded-[2rem] p-8 text-center sm:p-10">
                <ApplicationLogo framed class="mx-auto h-16 w-16" />
                <h2 class="mt-4 text-xl font-extrabold tracking-tight text-[#0a0a0f]">Your document cabinet is empty</h2>
                <p class="mx-auto mt-1.5 max-w-sm text-sm text-slate-600">Every document request you make is filed here as a trackable folder, from your first upload to the day you claim your document.</p>
                <button type="button" aria-haspopup="dialog" @click="openRequest()"
                        class="cz-btn-dark mt-5 inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    <Plus class="h-4 w-4" aria-hidden="true" /> Start your first request
                </button>
            </section>

            <template v-else>
                <!-- Drawers -->
                <CabinetDrawers v-model="drawer" :drawers="drawers" :total="docs.length" />

                <!-- Desktop: the calendar lives here (on mobile it is in the header) -->
                <RequestCalendar v-model="selectedDate" :marks="dateMarks" variant="light" class="hidden md:block" />

                <!-- What the list is narrowed to -->
                <div v-if="filtering" class="mac-window flex flex-wrap items-center gap-2 rounded-2xl px-4 py-2.5 text-xs font-semibold text-ns-ink sm:text-sm">
                    <span class="text-slate-600">Showing <strong class="text-ns-ink">{{ shown.length }}</strong> of {{ docs.length }}</span>
                    <span v-if="drawer" class="rounded-full bg-ns-mist px-2.5 py-0.5 text-xs font-bold text-ns-navy">{{ drawerLabel }}</span>
                    <span v-if="attentionOnly" class="rounded-full bg-orange-100 px-2.5 py-0.5 text-xs font-bold text-orange-900">Needs your action</span>
                    <span v-if="selectedDate" class="rounded-full bg-ns-mist px-2.5 py-0.5 text-xs font-bold text-ns-navy">{{ dateLabel }}</span>
                    <span v-if="needle" class="rounded-full bg-ns-mist px-2.5 py-0.5 text-xs font-bold text-ns-navy">"{{ query.trim() }}"</span>
                    <button type="button" @click="clearFilters"
                            class="ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-bold text-ns-violet transition hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                        <X class="h-3.5 w-3.5" aria-hidden="true" /> Show all
                    </button>
                </div>

                <!-- Folders, shelved by month -->
                <section v-for="m in months" :key="m.key" :aria-labelledby="`month-${m.key}`" class="space-y-3">
                    <div class="flex items-center gap-3 px-1">
                        <h3 :id="`month-${m.key}`" class="ns-section-title text-xs font-extrabold uppercase tracking-wider">
                            {{ m.label }}
                        </h3>
                        <span class="ns-count-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums">{{ m.docs.length }}</span>
                        <span class="h-px flex-1 bg-white/30" aria-hidden="true"></span>
                    </div>
                    <RequestFolder v-for="d in m.docs" :key="d.id" :doc="d"
                                   :requirements="requirements" :linkable="linkable" :in-progress="inProgress"
                                   :purposeless="purposeless" :convenience-fee="convenienceFee"
                                   :default-open="needsAction(d)"
                                   @request-first="(from, prerequisite) => openRequest(prerequisite, from)" />
                </section>

                <div v-if="!shown.length" role="status" class="mac-window rounded-[1.75rem] p-8 text-center">
                    <Archive class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-bold text-ns-ink">No requests match</p>
                    <p class="mt-1 text-sm text-slate-500">Try another drawer, calendar date, or search term.</p>
                    <button type="button" @click="clearFilters"
                            class="mac-accent-btn mt-4 inline-flex items-center rounded-xl px-4 py-2 text-xs font-bold">
                        Show all requests
                    </button>
                </div>
            </template>

            <!-- The four steps, tucked away once the resident knows them -->
            <details class="mac-window rounded-[1.75rem] p-5">
                <summary class="cursor-pointer text-sm font-extrabold text-ns-navy focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:text-base">
                    How requests work
                </summary>
                <ol class="mt-4 grid gap-4 border-t border-slate-200/70 pt-4 sm:grid-cols-4">
                    <li v-for="(s, i) in steps" :key="s.t" class="flex items-start gap-3">
                        <span class="ns-hero-spectrum flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white shadow-sm">{{ i + 1 }}</span>
                        <div>
                            <p class="text-sm font-bold text-ns-ink">{{ s.t }}</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-600">{{ s.d }}</p>
                        </div>
                    </li>
                </ol>
            </details>
            </div>

            <!-- ==================== TAB 2: EDUCATIONAL & ASSISTANCE HISTORY ==================== -->
            <div v-else key="assistance-tab" class="space-y-4">
                <!-- Action alert when staff approved eligibility and citizen needs to upload requirements -->
                <div v-if="assistCounts.action > 0"
                     class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950 shadow-sm">
                    <p class="flex items-center gap-2.5 text-sm font-bold">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                            <CheckCircle2 class="h-4 w-4" aria-hidden="true" />
                        </span>
                        Eligibility approved! Complete and upload your educational requirements.
                    </p>
                    <Link :href="route('assistance.index')"
                          class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700">
                        Upload requirements <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>

                <!-- Empty state (Ref 3 Stark White Focus Card) -->
                <section v-if="!assistanceApplications.length" class="cz-focus-card rounded-[2rem] p-8 text-center sm:p-10">
                    <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-slate-100 text-[#0a0a0f]">
                        <GraduationCap class="h-8 w-8" aria-hidden="true" />
                    </span>
                    <h2 class="mt-4 text-xl font-extrabold tracking-tight text-[#0a0a0f]">No educational or crisis aid history yet</h2>
                    <p class="mx-auto mt-1.5 max-w-sm text-sm text-slate-600">
                        Check your Educational Assistance eligibility or submit a 4Ps / AICS application to track every stage here.
                    </p>
                    <Link :href="route('assistance.index')"
                          class="cz-btn-dark mt-5 inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <Plus class="h-4 w-4" aria-hidden="true" /> Start assistance application
                    </Link>
                </section>

                <template v-else>
                    <!-- Ref 2: Frosted status filter pills -->
                    <div class="cz-tab-track flex flex-wrap gap-1.5 rounded-full p-1.5">
                        <button v-for="f in assistFilters" :key="f.key" type="button" @click="assistFilter = f.key"
                                :class="['inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition',
                                         assistFilter === f.key ? 'cz-tab-active' : 'text-slate-300 hover:bg-white/10 hover:text-white']">
                            <span>{{ f.label }}</span>
                            <span :class="['rounded-full px-1.5 py-0.5 text-[10px] tabular-nums',
                                           assistFilter === f.key ? 'bg-[#0a0a0f] text-white' : 'bg-white/15 text-white']">{{ f.count }}</span>
                        </button>
                    </div>

                    <!-- Desktop calendar -->
                    <RequestCalendar v-model="selectedDate" :marks="dateMarks" variant="light" class="hidden md:block" />

                    <!-- Active date / search indicator -->
                    <div v-if="selectedDate || needle || assistFilter !== 'all'"
                         class="flex flex-wrap items-center gap-2 rounded-2xl border border-ns-mist bg-white px-4 py-2.5 text-xs font-semibold text-ns-ink shadow-sm">
                        <span class="text-slate-600">Showing <strong class="text-ns-ink">{{ shownAssistance.length }}</strong> of {{ assistanceApplications.length }}</span>
                        <span v-if="selectedDate" class="rounded-full bg-ns-mist px-2.5 py-0.5 text-xs font-bold text-ns-navy">{{ dateLabel }}</span>
                        <span v-if="needle" class="rounded-full bg-ns-mist px-2.5 py-0.5 text-xs font-bold text-ns-navy">"{{ query.trim() }}"</span>
                        <button type="button" @click="clearFilters"
                                class="ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-bold text-ns-violet hover:bg-ns-mist">
                            <X class="h-3.5 w-3.5" aria-hidden="true" /> Show all
                        </button>
                    </div>

                    <!-- Assistance timeline cards -->
                    <div v-if="shownAssistance.length" class="space-y-3">
                        <article v-for="a in shownAssistance" :key="a.id"
                                 class="mac-window rounded-[1.75rem] p-5 transition hover:border-ns-violet/30">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-ns-violet">{{ a.tracking_number }}</span>
                                        <span :class="['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold',
                                                       (MODULE_META[a.module] ?? MODULE_META.educational).badge]">
                                            {{ (MODULE_META[a.module] ?? MODULE_META.educational).label }}
                                        </span>
                                        <StatusBadge :status="a.status" :label="ASSIST_STATUS_LABEL[a.status] ?? a.status" />
                                    </div>
                                    <h3 class="mt-1.5 text-base font-extrabold text-ns-ink">{{ a.program_name }}</h3>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Beneficiary: <strong>{{ a.beneficiary_name }}</strong>
                                        <template v-if="a.student_lrn"> · LRN: <span class="font-mono">{{ a.student_lrn }}</span></template>
                                        <template v-if="a.education_level"> · {{ LEVEL_LABELS[a.education_level] ?? a.education_level }}</template>
                                        <template v-if="a.school_name"> · {{ a.school_name }}</template>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p v-if="a.grant_amount" class="text-sm font-extrabold tabular-nums text-ns-navy">{{ peso(a.grant_amount) }}</p>
                                    <p class="text-[11px] text-slate-500">{{ a.created_display }}</p>
                                </div>
                            </div>

                            <!-- Pre-submission state notices -->
                            <div v-if="a.status === 'eligibility_pending'"
                                 class="mt-3 flex items-center gap-2 rounded-2xl border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-xs font-semibold text-amber-900">
                                <Clock class="h-4 w-4 shrink-0 text-amber-700" aria-hidden="true" />
                                Awaiting staff verification of your eligibility &amp; School ID.
                            </div>
                            <div v-else-if="a.status === 'eligibility_approved'"
                                 class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-3.5 py-2.5 text-xs">
                                <span class="font-semibold text-emerald-900">Eligibility verified! Upload your required documents to submit for approval.</span>
                                <Link :href="route('assistance.index')" class="inline-flex items-center gap-1 font-extrabold text-emerald-700 underline hover:text-emerald-900">
                                    Fill requirements form <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                                </Link>
                            </div>
                            <div v-else-if="a.status !== 'rejected'" class="mt-4 grid grid-cols-5 gap-1.5 rounded-2xl bg-ns-canvas p-3">
                                <div v-for="(stepLabel, idx) in ASSIST_STEPS" :key="stepLabel" class="flex flex-col items-center text-center">
                                    <div class="flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold transition"
                                         :class="idx <= assistStepIndex(a.status) ? 'bg-ns-navy text-white' : 'bg-ns-mist text-slate-500'">
                                        {{ idx + 1 }}
                                    </div>
                                    <span class="mt-1 text-[10px] font-semibold leading-tight"
                                          :class="idx <= assistStepIndex(a.status) ? 'text-ns-ink' : 'text-slate-400'">
                                        {{ stepLabel }}
                                    </span>
                                </div>
                            </div>

                            <p v-if="a.remarks" class="mt-3 rounded-xl bg-red-50 p-3 text-xs font-semibold text-red-800">{{ a.remarks }}</p>

                            <!-- Uploaded files strip -->
                            <div v-if="a.attachments?.length" class="mt-3 flex flex-wrap gap-1.5">
                                <a v-for="f in a.attachments" :key="f.id" :href="route('assistance.attachments.show', f.id)" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 rounded-xl bg-ns-canvas px-2.5 py-1 text-[11px] font-semibold text-ns-violet ring-1 ring-ns-mist hover:bg-ns-mist">
                                    <Paperclip class="h-3 w-3 shrink-0" aria-hidden="true" />
                                    <span v-if="f.label" class="font-bold">{{ f.label }}:</span>
                                    <span class="max-w-[140px] truncate">{{ f.name }}</span>
                                </a>
                            </div>

                            <!-- QR Claim Pass / Release Link -->
                            <div v-if="a.verify_url" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs">
                                <div>
                                    <p class="flex items-center gap-1.5 font-bold text-emerald-900">
                                        <QrCode class="h-4 w-4 text-emerald-700" aria-hidden="true" />
                                        {{ a.payout_mode === 'guarantee_letter' ? 'QR Guarantee Letter (GL)' : 'QR Claim Pass' }}
                                        <span v-if="a.disbursement_ref" class="font-mono">({{ a.disbursement_ref }})</span>
                                    </p>
                                    <p v-if="a.partner_facility" class="mt-0.5 text-emerald-800">Partner Facility: {{ a.partner_facility }}</p>
                                </div>
                                <a :href="a.verify_url" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 font-bold text-white hover:bg-emerald-700">
                                    Open QR pass <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                                </a>
                            </div>
                        </article>
                    </div>

                    <div v-else role="status" class="mac-window rounded-[1.75rem] p-8 text-center">
                        <Archive class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                        <p class="mt-2 font-bold text-ns-ink">No matching assistance applications</p>
                        <p class="mt-1 text-sm text-slate-500">Try another filter, calendar date, or search term.</p>
                        <button type="button" @click="clearFilters"
                                class="mac-accent-btn mt-4 inline-flex items-center rounded-xl px-4 py-2 text-xs font-bold">
                            Show all applications
                        </button>
                    </div>
                </template>
            </div>
            </Transition>
        </div>

        <RequestDocumentModal :open="modal.open" :data="formData" :type="modal.type" :resume-for="modal.resumeFor"
                              :show-track-link="false" @close="closeRequest" @submitted="onSubmitted" />
    </AuthenticatedLayout>
</template>