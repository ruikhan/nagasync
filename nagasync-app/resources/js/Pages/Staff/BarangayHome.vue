<script setup>
/**
 * Barangay desk: who is waiting to be verified, which requests need review, and what is ready
 * for the counter. Verify a resident from the right-hand panel without leaving the page.
 * Everything here is limited to the staff member's own barangay on the server.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import KpiCard from '@/Components/KpiCard.vue';
import ResidentVerificationCard from '@/Components/ResidentVerificationCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useLiveData } from '@/utils/useLiveData';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, ChevronRight, FileText, Home, Landmark, MapPinOff, ShieldAlert, UserCheck, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    barangay: String,
    stats: Object,
    unverifiedResidents: Array,
    queue: Array,
});

useLiveData({ only: ['stats', 'unverifiedResidents', 'queue'], interval: 15000 });

// ---- Resident panel ----
const selectedId = ref(null);
const selected = computed(() => props.unverifiedResidents.find((r) => r.id === selectedId.value) ?? null);

const confirming = ref(false);
const busy = ref(false);
const error = ref('');

const verify = () => {
    router.patch(route('staff.residents.update', selected.value.id), { verified: true }, {
        preserveScroll: true,
        onStart: () => { busy.value = true; error.value = ''; },
        onFinish: () => { busy.value = false; },
        onSuccess: () => { confirming.value = false; selectedId.value = null; },
        onError: () => { error.value = 'Could not verify this resident. Open the residents list to try again.'; },
    });
};
</script>

<template>
    <Head title="Barangay Desk" />
    <AuthenticatedLayout>
        <template #header>Barangay Desk<template v-if="barangay"> · {{ barangay }}</template></template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- No barangay: every number would be zero, so say why -->
            <div v-if="!barangay" role="alert" class="flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200">
                <MapPinOff class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                <p class="text-sm"><strong>Your account is not assigned to a barangay yet.</strong>
                    You will see residents and requests once an administrator assigns one.</p>
            </div>

            <!-- Desk banner + quick actions -->
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">
                        Barangay Operations<template v-if="barangay"> · {{ barangay }}</template>
                    </p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">Daily Triage &amp; Resident Verification</h1>
                    <p class="mt-0.5 text-sm text-slate-400">Review resident IDs, process incoming clearances, and hand over paid certificates at the counter.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="route('staff.documents.index', { status: 'open' })"
                          class="cc-btn cc-btn-primary">
                        <FileText class="h-4 w-4" aria-hidden="true" /> Review queue
                    </Link>
                    <Link :href="route('staff.index')"
                          class="cc-btn cc-btn-ghost">
                        <Landmark class="h-4 w-4" aria-hidden="true" /> Counter
                    </Link>
                    <Link :href="route('staff.households.index')"
                          class="cc-btn cc-btn-ghost">
                        <Home class="h-4 w-4" aria-hidden="true" /> Households
                    </Link>
                    <Link :href="route('staff.assistance.index')"
                          class="cc-btn cc-btn-ghost">
                        <Users class="h-4 w-4" aria-hidden="true" /> Assistance
                    </Link>
                    <Link :href="route('staff.sectoral.index')"
                          class="cc-btn cc-btn-ghost">
                        <UserCheck class="h-4 w-4" aria-hidden="true" /> Sectoral IDs
                    </Link>
                    <Link :href="route('relief.index')"
                          class="cc-btn cc-btn-ghost">
                        <ShieldAlert class="h-4 w-4" aria-hidden="true" /> DRRMO Relief
                    </Link>
                </div>
            </section>

            <!-- Key numbers: residents first, since verifying unlocks a citizen's account -->
            <section aria-label="Key numbers" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Unverified residents" :value="stats.unverified" :tone="stats.unverified > 0 ? 'warning' : 'normal'"
                         hint="cannot use services until verified"
                         :href="route('staff.residents.index', { status: 'unverified' })" action="Verify residents" />
                <KpiCard label="Awaiting review" :value="stats.awaiting" :tone="stats.awaiting > 0 ? 'warning' : 'normal'"
                         hint="pending or being reviewed"
                         :href="route('staff.documents.index', { status: 'open' })" action="Review queue" />
                <KpiCard label="Ready for the counter" :value="stats.ready" hint="approved, waiting for payment and hand-over"
                         :href="route('staff.index')" action="Open counter" />
                <KpiCard label="Released today" :value="stats.releasedToday" hint="handed over to residents" />
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <!-- Residents waiting -->
                <section aria-label="Residents waiting for verification" class="cc-card flex flex-col p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-slate-100">
                            <UserCheck class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Waiting for verification
                        </h2>
                        <span class="text-xs text-slate-400">Longest waiting first</span>
                    </div>

                    <ul v-if="unverifiedResidents.length" class="mt-2 divide-y divide-white/[0.06]">
                        <li v-for="r in unverifiedResidents" :key="r.id" class="py-1">
                            <button type="button" :aria-pressed="selectedId === r.id" @click="selectedId = r.id"
                                    :class="['flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none',
                                             selectedId === r.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/30' : 'hover:bg-white/[0.04]']">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-slate-100">{{ r.name }}</span>
                                    <span class="block truncate text-xs text-slate-400">registered {{ r.registered_human }}</span>
                                </span>
                                <ChevronRight class="h-4 w-4 shrink-0 text-slate-500" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                    <div v-else class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3.5 text-emerald-300">
                        <div class="flex items-center gap-2.5">
                            <CheckCircle2 class="h-5 w-5 shrink-0" aria-hidden="true" />
                            <p class="text-sm font-semibold">Everyone in your barangay is verified.</p>
                        </div>
                        <Link :href="route('staff.residents.index')" class="shrink-0 text-xs font-semibold text-emerald-200 hover:underline">Directory</Link>
                    </div>

                    <Link v-if="stats.unverified > unverifiedResidents.length" :href="route('staff.residents.index', { status: 'unverified' })"
                          class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-indigo-300 hover:underline">
                        See all {{ stats.unverified }} <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </section>

                <!-- Requests waiting -->
                <section aria-label="Requests waiting for review" class="cc-card flex flex-col p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-slate-100">
                            <FileText class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Requests waiting for review
                        </h2>
                        <span class="text-xs text-slate-400">Longest waiting first</span>
                    </div>

                    <ul v-if="queue.length" class="mt-2 divide-y divide-white/[0.06]">
                        <li v-for="d in queue" :key="d.id" class="py-1">
                            <Link :href="route('staff.documents.index', { q: d.tracking_number })"
                                  class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 transition hover:bg-white/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-slate-100">{{ d.document_type }}</span>
                                    <span class="block truncate text-xs text-slate-400">{{ d.citizen }} · {{ d.created_human }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <StatusBadge :status="d.status" />
                                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <div v-else class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3.5 text-emerald-300">
                        <div class="flex items-center gap-2.5">
                            <CheckCircle2 class="h-5 w-5 shrink-0" aria-hidden="true" />
                            <p class="text-sm font-semibold">No requests are waiting for review.</p>
                        </div>
                        <Link :href="route('staff.documents.index')" class="shrink-0 text-xs font-semibold text-emerald-200 hover:underline">All requests</Link>
                    </div>

                    <Link v-if="stats.awaiting > queue.length" :href="route('staff.documents.index', { status: 'open' })"
                          class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-indigo-300 hover:underline">
                        See all {{ stats.awaiting }} <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </section>
            </div>

            <!-- Desk shortcuts -->
            <section aria-label="Desk shortcuts" class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <Link :href="route('staff.documents.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/15 text-indigo-300 ring-1 ring-inset ring-indigo-400/25">
                            <FileText class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Document Queue</p>
                            <p class="text-xs text-slate-400">Filter, review files, and approve</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
                <Link :href="route('staff.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-300 ring-1 ring-inset ring-emerald-400/25">
                            <Landmark class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Counter Release</p>
                            <p class="text-xs text-slate-400">Scan QR or issue paid documents</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
                <Link :href="route('staff.residents.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-300 ring-1 ring-inset ring-amber-400/25">
                            <Users class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Resident Directory</p>
                            <p class="text-xs text-slate-400">Verify IDs and walk-in intake</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
                <Link :href="route('staff.households.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-300 ring-1 ring-inset ring-sky-400/25">
                            <Home class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Household Registry</p>
                            <p class="text-xs text-slate-400">Families, LRNs and hazard tags</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
            </section>
        </div>

        <!-- Verify a resident without leaving the desk -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.name" subtitle="Resident awaiting verification" @close="selectedId = null">
                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-500">Email</dt><dd class="break-all text-right font-semibold text-ns-ink">{{ selected.email }}</dd></div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-500">Phone</dt><dd class="font-semibold text-ns-ink">{{ selected.phone || 'Not given' }}</dd></div>
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-slate-500">Registered</dt><dd class="font-semibold text-ns-ink">{{ selected.registered }}</dd></div>
                </dl>

                <ResidentVerificationCard :resident="selected" compact />

                <p class="rounded-xl bg-sky-50 p-3 text-sm text-sky-900 ring-1 ring-inset ring-sky-200">
                    Verify after checking this person's uploaded Valid ID (or in person) and confirming they live in your barangay.
                    Verified residents can request documents in one tap and join polls.
                </p>

                <template #actions>
                    <button type="button" @click="confirming = true"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400">
                        <UserCheck class="h-4 w-4" aria-hidden="true" /> Verify resident
                    </button>
                    <Link :href="route('staff.residents.index', { status: 'unverified' })"
                          class="inline-flex items-center gap-1.5 rounded-xl bg-white/[0.06] px-4 py-2 text-sm font-semibold text-slate-200 ring-1 ring-inset ring-white/15 hover:bg-white/[0.12] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                        Residents list
                    </Link>
                </template>
            </ContextPanel>
        </template>

        <ConfirmDialog :open="confirming && !!selected" title="Verify this resident?"
                       :message="selected ? `${selected.name} will be able to request documents and join polls. You can undo this later from the residents list.` : ''"
                       confirm-label="Yes, verify" :busy="busy" @confirm="verify" @cancel="confirming = false">
            <p v-if="error" role="alert" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>