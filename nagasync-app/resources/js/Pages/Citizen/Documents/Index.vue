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
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { DRAWERS, drawerOf, monthOf, needsAction, requestDate } from '@/utils/cabinet';
import { dayKey, fromKey, marksFrom } from '@/utils/dateKey';
import { useLiveData } from '@/utils/useLiveData';
import { Head } from '@inertiajs/vue3';
import { AlertTriangle, Archive, Plus, Search, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    // { barangay: [...types], city: [...types] }
    groups: { type: Object, default: () => ({ barangay: [], city: [] }) },
    documents: { type: Array, default: () => [] },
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
    // Online payment surcharge in pesos
    convenienceFee: { type: Number, default: 0 },
    // Document type to open the request form on (?type=... from a link elsewhere in the app)
    preselect: { type: String, default: null },
});

// A tracker should not go stale: statuses refresh on their own (and when the tab is shown again)
useLiveData({ only: ['documents'], interval: 30000 });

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
const dateMarks = computed(() => marksFrom(props.documents, requestDate));

function clearFilters() {
    drawer.value = null;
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
            <!-- Activity toolbar: #1E1B4B glass command bar -->
            <div class="ns-glass-card ns-enter rounded-[1.5rem] p-4 sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-extrabold tracking-tight text-white sm:text-lg">Request History &amp; Tracking</h2>
                        <p class="text-xs text-indigo-200">Follow every barangay or City Hall application from submission to release.</p>
                    </div>
                    <button type="button" aria-haspopup="dialog" @click="openRequest()"
                            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-2xl bg-[linear-gradient(110deg,#7C3AAE_0%,#FF2B1F_65%,#FDAB4B_100%)] px-4 py-2.5 text-sm font-bold text-white shadow-[0_8px_20px_-8px_rgba(255,43,31,0.55)] transition hover:brightness-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none">
                        <Plus class="h-4 w-4" aria-hidden="true" /> Request a document
                    </button>
                </div>

                <label v-if="docs.length" class="relative mt-3.5 block">
                    <span class="sr-only">Search your requests</span>
                    <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-indigo-300" aria-hidden="true" />
                    <input v-model="query" type="search" placeholder="Search tracking no., type, or purpose…"
                           class="w-full rounded-2xl border-white/15 bg-indigo-900/50 py-2.5 pl-10 pr-10 text-sm text-white placeholder:text-indigo-200/70 focus:border-indigo-300 focus:bg-indigo-900/80 focus:ring-indigo-300" />
                    <button v-if="query" type="button" aria-label="Clear search" @click="query = ''"
                            class="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-ns-mist hover:text-ns-ink">
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </label>
            </div>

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

            <!-- Nothing filed yet -->
            <section v-if="!docs.length" class="rounded-3xl border border-ns-mist bg-white p-8 text-center shadow-card sm:p-10">
                <ApplicationLogo framed class="mx-auto h-16 w-16" />
                <h2 class="mt-4 text-lg font-extrabold text-ns-ink">Your cabinet is empty</h2>
                <p class="mx-auto mt-1 max-w-sm text-sm text-slate-600">Every request you make is filed here as a trackable folder, from your first upload to the day you claim your document.</p>
                <button type="button" aria-haspopup="dialog" @click="openRequest()"
                        class="mt-5 inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:opacity-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                    <Plus class="h-4 w-4" aria-hidden="true" /> Start your first request
                </button>
            </section>

            <template v-else>
                <!-- Drawers -->
                <CabinetDrawers v-model="drawer" :drawers="drawers" :total="docs.length" />

                <!-- Desktop: the calendar lives here (on mobile it is in the header) -->
                <RequestCalendar v-model="selectedDate" :marks="dateMarks" variant="light" class="hidden md:block" />

                <!-- What the list is narrowed to -->
                <div v-if="filtering" class="flex flex-wrap items-center gap-2 rounded-2xl border border-ns-mist bg-white px-4 py-2.5 text-xs font-semibold text-ns-ink shadow-sm sm:text-sm">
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

                <div v-if="!shown.length" role="status" class="rounded-3xl border border-ns-mist bg-white p-8 text-center shadow-card">
                    <Archive class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-bold text-ns-ink">No requests match</p>
                    <p class="mt-1 text-sm text-slate-500">Try another drawer, calendar date, or search term.</p>
                    <button type="button" @click="clearFilters"
                            class="mt-4 inline-flex items-center rounded-xl bg-ns-navy px-4 py-2 text-xs font-bold text-white transition hover:opacity-95">
                        Show all requests
                    </button>
                </div>
            </template>

            <!-- The four steps, tucked away once the resident knows them -->
            <details class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                <summary class="cursor-pointer text-sm font-extrabold text-ns-navy focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:text-base">
                    How requests work
                </summary>
                <ol class="mt-4 grid gap-4 border-t border-ns-mist pt-4 sm:grid-cols-4">
                    <li v-for="(s, i) in steps" :key="s.t" class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-ns-navy text-xs font-bold text-white">{{ i + 1 }}</span>
                        <div>
                            <p class="text-sm font-bold text-ns-ink">{{ s.t }}</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-600">{{ s.d }}</p>
                        </div>
                    </li>
                </ol>
            </details>
        </div>

        <RequestDocumentModal :open="modal.open" :data="formData" :type="modal.type" :resume-for="modal.resumeFor"
                              :show-track-link="false" @close="closeRequest" @submitted="onSubmitted" />
    </AuthenticatedLayout>
</template>