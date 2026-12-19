<script setup>
/**
 * Resident verification inside the command frame. Pick a resident to open the right-hand panel:
 * inspect their registered personal info & uploaded Valid ID, verify or request ID re-upload,
 * and download a PDF copy of any document already issued to them.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import Pagination from '@/Components/Pagination.vue';
import ResidentVerificationCard from '@/Components/ResidentVerificationCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import WalkInResidentModal from '@/Components/WalkInResidentModal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { BadgeCheck, ChevronRight, Download, RotateCcw, Search, ShieldAlert, ShieldCheck, UserPlus, UserX, Users, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    residents: Object,
    filters: Object,
    counts: Object,
    barangays: { type: Array, default: () => [] },
    civilStatuses: { type: Array, default: () => [] },
    validIdTypes: { type: Array, default: () => [] },
});
const walkInOpen = ref(false);
const flashSuccess = computed(() => usePage().props.flash?.success ?? null);

// ---- Search and filter (server side) ----
const q = ref(props.filters.q ?? '');
const status = ref(props.filters.status || 'all');
const tabs = computed(() => [
    { key: 'all', label: 'All', count: props.counts?.all ?? 0 },
    { key: 'unverified', label: 'Unverified', count: props.counts?.unverified ?? 0 },
    { key: 'verified', label: 'Verified', count: props.counts?.verified ?? 0 },
]);
const apply = () => router.get(route('staff.residents.index'), {
    status: status.value === 'all' ? undefined : status.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });
const setStatus = (key) => { status.value = key; apply(); };
const clear = () => { q.value = ''; apply(); };

const initials = (name = '') => name.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('');

// ---- Selected resident (right-hand panel) ----
const selectedId = ref(null);
const selected = computed(() => props.residents.data.find((r) => r.id === selectedId.value) ?? null);
watch(() => props.residents.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });

// ---- Verify / remove verification / request ID re-upload ----
const dialog = ref(null); // 'verify' | 'remove' | 'reupload'
const idChecked = ref(false);
const reuploadRemarks = ref('');
const busy = ref(false);
const error = ref('');
const reuploadChips = ['ID photo is blurry or unreadable', 'Address in this barangay is not visible', 'Name on ID does not match account', 'ID is expired'];

const ask = (kind) => {
    idChecked.value = false;
    reuploadRemarks.value = '';
    error.value = '';
    dialog.value = kind;
};
const confirmDisabled = computed(() =>
    (dialog.value === 'verify' && !idChecked.value)
    || (dialog.value === 'reupload' && reuploadRemarks.value.trim().length < 5),
);
const confirm = () => {
    if (!selected.value || confirmDisabled.value) return;

    const payload = dialog.value === 'reupload'
        ? { action: 'request_reupload', remarks: reuploadRemarks.value.trim() }
        : { verified: dialog.value === 'verify' };

    router.patch(route('staff.residents.update', selected.value.id), payload, {
        preserveScroll: true,
        onStart: () => { busy.value = true; error.value = ''; },
        onFinish: () => { busy.value = false; },
        onSuccess: () => { dialog.value = null; },
        onError: (errs) => { error.value = errs.remarks ?? 'Could not update this resident. Please try again.'; },
    });
};
</script>

<template>
    <Head title="Residents" />
    <AuthenticatedLayout>
        <template #header>Resident Verification</template>

        <div class="mx-auto max-w-7xl space-y-5">
            <!-- Why verification matters + Walk-in intake -->
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-amber-400/25 bg-amber-500/10 px-4 py-3 text-xs leading-relaxed text-amber-200 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5">
                    <ShieldAlert class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" aria-hidden="true" />
                    <p>
                        Review each citizen's uploaded <strong class="font-semibold text-amber-100">Valid ID and personal details</strong> (or check in person).
                        Once verified, citizens can request barangay certificates in one tap.
                    </p>
                </div>
                <button type="button" @click="walkInOpen = true" class="cc-btn cc-btn-primary shrink-0">
                    <UserPlus class="h-4 w-4" aria-hidden="true" /> Walk-in kiosk
                </button>
            </div>

            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <!-- Search + filter -->
            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search residents</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search name, email or phone…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="clear" aria-label="Clear search"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white"><X class="h-3.5 w-3.5" aria-hidden="true" /></button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                    <FilterTabs :model-value="status" :tabs="tabs" label="Filter by verification" @update:model-value="setStatus" />
                    <span class="text-xs tabular-nums text-slate-400">Showing {{ residents.from ?? 0 }}–{{ residents.to ?? 0 }} of {{ residents.total }}</span>
                </div>
            </div>

            <!-- Residents -->
            <section v-if="residents.data.length" aria-label="Residents" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="r in residents.data" :key="r.id">
                        <button type="button" :aria-pressed="selectedId === r.id" @click="selectedId = r.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none',
                                         selectedId === r.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="flex min-w-0 items-center gap-3">
                                <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-extrabold', r.verified ? 'bg-emerald-500/15 text-emerald-300 ring-1 ring-inset ring-emerald-400/30' : 'bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/25']">{{ initials(r.name) }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-slate-100">{{ r.name }}</span>
                                    <span class="block truncate text-xs text-slate-400">
                                        {{ r.email }}<template v-if="r.phone"> · {{ r.phone }}</template><template v-if="r.address"> · {{ r.address }}</template>
                                    </span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2.5">
                                <span v-if="r.has_valid_id && !r.verified" class="hidden rounded-full bg-sky-500/15 px-2 py-0.5 text-[11px] font-semibold text-sky-300 ring-1 ring-inset ring-sky-400/30 sm:inline">
                                    ID attached
                                </span>
                                <span v-if="r.documents.length" class="hidden text-xs text-slate-400 sm:inline">{{ r.documents.length }} issued</span>
                                <StatusBadge :status="r.verified ? 'verified' : 'unverified'" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center">
                <Users class="mx-auto h-8 w-8 text-ns-violet/50" aria-hidden="true" />
                <p class="mt-3 font-semibold text-ns-ink">{{ (filters.q || filters.status) ? 'No residents match your filters' : 'No residents found' }}</p>
                <p class="text-sm text-slate-500">{{ (filters.q || filters.status) ? 'Check the spelling, or try another filter.' : 'Registered residents will appear here.' }}</p>
            </div>

            <Pagination :links="residents.links" />
        </div>

        <!-- Resident details, verification and document copies -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.name" :subtitle="selected.barangay" @close="selectedId = null">
                <div class="space-y-1">
                    <StatusBadge :status="selected.verified ? 'verified' : 'unverified'" />
                    <p v-if="selected.verified" class="pt-1 text-xs text-emerald-700">Verified {{ selected.verified_at }} by {{ selected.verified_by ?? 'n/a' }}</p>
                    <p v-else-if="selected.rejection_remarks" class="mt-2 rounded-xl bg-amber-50 p-2.5 text-xs text-amber-900 ring-1 ring-amber-200">
                        <strong>ID re-upload requested:</strong> {{ selected.rejection_remarks }}
                    </p>
                </div>

                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Email</dt><dd class="break-all text-right font-semibold text-ns-ink">{{ selected.email }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Phone</dt><dd class="font-semibold text-ns-ink">{{ selected.phone || 'Not given' }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Registered</dt><dd class="font-semibold text-ns-ink">{{ selected.registered }}</dd></div>
                </dl>

                <ResidentVerificationCard :resident="selected" compact />

                <!-- Copies of issued documents, for residents who ask at the barangay hall -->
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Issued documents</h3>
                    <ul v-if="selected.documents.length" class="space-y-2">
                        <li v-for="d in selected.documents" :key="d.id" class="rounded-2xl bg-ns-canvas p-3">
                            <p class="text-sm font-semibold text-ns-ink">{{ d.document_type }}</p>
                            <p class="text-xs text-slate-500"><span class="font-mono">{{ d.tracking_number }}</span> · released {{ d.released }}</p>
                            <a :href="route('documents.pdf', d.id)" target="_blank" rel="noopener"
                               class="mt-2 inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">
                                <Download class="h-3.5 w-3.5" aria-hidden="true" /> Download PDF certificate
                            </a>
                        </li>
                    </ul>
                    <p v-else class="rounded-2xl bg-ns-canvas p-3 text-sm text-slate-500">No documents have been issued to this resident yet.</p>
                </div>

                <template #actions>
                    <button v-if="!selected.verified" type="button" @click="ask('verify')"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">
                        <ShieldCheck class="h-4 w-4" aria-hidden="true" /> Verify resident
                    </button>
                    <button v-if="!selected.verified && selected.has_valid_id" type="button" @click="ask('reupload')"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500/15 px-4 py-2 text-sm font-semibold text-amber-300 ring-1 ring-inset ring-amber-400/35 hover:bg-amber-500/25">
                        <RotateCcw class="h-4 w-4" aria-hidden="true" /> Ask to re-upload ID
                    </button>
                    <button v-if="selected.verified" type="button" @click="ask('remove')"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-red-500/15 px-4 py-2 text-sm font-semibold text-red-300 ring-1 ring-inset ring-red-400/35 hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400">
                        <UserX class="h-4 w-4" aria-hidden="true" /> Remove verification
                    </button>
                </template>
            </ContextPanel>
        </template>

        <ConfirmDialog :open="!!dialog && !!selected"
                       :title="dialog === 'verify' ? `Verify ${selected?.name}?` : dialog === 'reupload' ? `Request new Valid ID from ${selected?.name}?` : `Remove verification for ${selected?.name}?`"
                       :message="dialog === 'verify'
                           ? 'Verified residents can request documents in one tap and vote in community polls.'
                           : dialog === 'reupload'
                               ? 'The resident will see your note and can upload a clearer Valid ID from their Profile.'
                               : 'They will be marked as unverified and may no longer be able to request documents or vote in community polls.'"
                       :confirm-label="dialog === 'verify' ? 'Verify resident' : dialog === 'reupload' ? 'Send request' : 'Remove verification'"
                       :tone="dialog === 'remove' ? 'danger' : 'default'"
                       :busy="busy" :disabled="confirmDisabled"
                       @confirm="confirm" @cancel="dialog = null">
            <label v-if="dialog === 'verify'" class="flex cursor-pointer items-start gap-3 rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-200">
                <input v-model="idChecked" type="checkbox" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                <span class="text-sm font-semibold text-amber-900">
                    I have checked a valid ID (uploaded or in person) showing {{ selected?.name }}'s address in this barangay.
                </span>
            </label>
            <div v-else-if="dialog === 'reupload'" class="space-y-2">
                <div class="flex flex-wrap gap-1.5">
                    <button v-for="c in reuploadChips" :key="c" type="button" @click="reuploadRemarks = c"
                            class="rounded-full bg-ns-violet/15 px-3 py-1 text-xs font-semibold text-ns-navy transition hover:bg-ns-violet/25">{{ c }}</button>
                </div>
                <textarea v-model="reuploadRemarks" rows="3" placeholder="Explain why a new ID photo is needed…"
                          class="w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
            </div>
            <p v-if="error" role="alert" class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
        </ConfirmDialog>

        <WalkInResidentModal :open="walkInOpen" :barangays="barangays" :civil-statuses="civilStatuses" :valid-id-types="validIdTypes" @close="walkInOpen = false" />
    </AuthenticatedLayout>
</template>
