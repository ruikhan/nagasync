<script setup>
/**
 * City Hall operational desk: incoming city-level requests scoped by assigned office,
 * requests needing fee assessment, approved items waiting at the counter, and quick desk tools.
 */
import KpiCard from '@/Components/KpiCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { officeLabel as formatOffice } from '@/utils/offices';
import { useLiveData } from '@/utils/useLiveData';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, ChevronRight, FileText, Landmark, Tag } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    office: { type: String, default: null },
    stats: Object,
    queue: Array,
    readyCounter: Array,
});

useLiveData({ only: ['stats', 'queue', 'readyCounter'], interval: 15000 });

const officeLabel = computed(() => formatOffice(props.office));
</script>

<template>
    <Head title="City Hall Desk" />
    <AuthenticatedLayout>
        <template #header>City Hall Desk · {{ officeLabel }}</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- Operational banner + primary actions -->
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">
                        City Hall Operations · {{ officeLabel }}
                    </p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">City-Level Review, Fees &amp; Counter Release</h1>
                    <p class="mt-0.5 text-sm text-slate-400">
                        Verify attached requirements, assess City Hall fees, and release approved documents at the counter.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="route('staff.documents.index', { status: 'open' })" class="cc-btn cc-btn-primary">
                        <FileText class="h-4 w-4" aria-hidden="true" /> Review queue
                    </Link>
                    <Link :href="route('staff.index')" class="cc-btn cc-btn-ghost">
                        <Landmark class="h-4 w-4" aria-hidden="true" /> Counter
                    </Link>
                    <Link :href="route('staff.assistance.index')" class="cc-btn cc-btn-ghost">
                        <FileText class="h-4 w-4" aria-hidden="true" /> Assistance
                    </Link>
                    <Link :href="route('staff.sectoral.index')" class="cc-btn cc-btn-ghost">
                        <FileText class="h-4 w-4" aria-hidden="true" /> Sectoral IDs
                    </Link>
                </div>
            </section>

            <!-- Operational KPIs -->
            <section aria-label="Key numbers" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Awaiting review" :value="stats.awaiting" :tone="stats.awaiting > 0 ? 'warning' : 'normal'"
                         hint="pending or being reviewed"
                         :href="route('staff.documents.index', { status: 'open' })" action="Review queue" />
                <KpiCard label="Fees to assess" :value="stats.toAssess" :tone="stats.toAssess > 0 ? 'warning' : 'normal'"
                         hint="cannot be approved without a fee"
                         :href="route('staff.documents.index', { status: 'open' })" action="Assess fees" />
                <KpiCard label="Ready for counter" :value="stats.ready" :tone="stats.ready > 0 ? 'warning' : 'normal'"
                         hint="approved, awaiting pickup &amp; OR"
                         :href="route('staff.index')" action="Open counter" />
                <KpiCard label="Released today" :value="stats.releasedToday" hint="handed over at City Hall" />
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <!-- Incoming requests -->
                <section aria-label="Incoming City Hall queue" class="cc-card flex flex-col p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-slate-100">
                            <FileText class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Incoming City Hall requests
                        </h2>
                        <span class="text-xs text-slate-400">Longest waiting first</span>
                    </div>

                    <ul v-if="queue.length" class="mt-2 divide-y divide-white/[0.06]">
                        <li v-for="d in queue" :key="d.id" class="py-1">
                            <Link :href="route('staff.documents.review', d.id)"
                                  class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 transition hover:bg-white/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-slate-100">{{ d.document_type }}</span>
                                    <span class="block truncate text-xs text-slate-400">
                                        {{ d.citizen }}<template v-if="d.barangay"> · {{ d.barangay }}</template> · {{ d.created_human }}
                                    </span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span v-if="d.needs_fee" class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-300 ring-1 ring-inset ring-amber-400/30">
                                        Needs fee
                                    </span>
                                    <StatusBadge :status="d.status" />
                                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <div v-else class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3.5 text-emerald-300">
                        <div class="flex items-center gap-2.5">
                            <CheckCircle2 class="h-5 w-5 shrink-0" aria-hidden="true" />
                            <p class="text-sm font-semibold">No City Hall requests are waiting for review.</p>
                        </div>
                        <Link :href="route('staff.documents.index')" class="shrink-0 text-xs font-semibold text-emerald-200 hover:underline">All requests</Link>
                    </div>

                    <Link v-if="stats.awaiting > queue.length" :href="route('staff.documents.index', { status: 'open' })"
                          class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-indigo-300 hover:underline">
                        See all {{ stats.awaiting }} <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </section>

                <!-- Ready at Counter -->
                <section aria-label="Ready at counter" class="cc-card flex flex-col p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-slate-100">
                            <Landmark class="h-4 w-4 text-emerald-300" aria-hidden="true" /> Ready for counter release
                        </h2>
                        <span class="text-xs text-slate-400">Open to collect OR &amp; release</span>
                    </div>

                    <ul v-if="readyCounter.length" class="mt-2 divide-y divide-white/[0.06]">
                        <li v-for="d in readyCounter" :key="d.id" class="py-1">
                            <Link :href="route('staff.index', { q: d.tracking_number })"
                                  class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 transition hover:bg-white/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-slate-100">{{ d.document_type }}</span>
                                    <span class="block truncate text-xs text-slate-400">{{ d.citizen }} · {{ d.tracking_number }} · {{ d.waiting_human }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span v-if="d.fee_total !== null" class="text-xs font-bold tabular-nums text-emerald-300">
                                        {{ peso(d.fee_total) }}
                                    </span>
                                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <div v-else class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3.5 text-emerald-300">
                        <div class="flex items-center gap-2.5">
                            <CheckCircle2 class="h-5 w-5 shrink-0" aria-hidden="true" />
                            <p class="text-sm font-semibold">No approved documents waiting at the counter.</p>
                        </div>
                        <Link :href="route('staff.index')" class="shrink-0 text-xs font-semibold text-emerald-200 hover:underline">Open counter</Link>
                    </div>
                </section>
            </div>

            <!-- Desk shortcuts -->
            <section aria-label="Desk shortcuts" class="grid gap-4 md:grid-cols-3">
                <Link :href="route('staff.documents.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/15 text-indigo-300 ring-1 ring-inset ring-indigo-400/25">
                            <FileText class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Document Queue</p>
                            <p class="text-xs text-slate-400">Verify files, assess fees, and approve</p>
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
                            <p class="text-xs text-slate-400">Scan QR, record OR, and release</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
                <Link :href="route('staff.market.index')" class="cc-card cc-card-hover flex items-center justify-between gap-4 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-300 ring-1 ring-inset ring-amber-400/25">
                            <Tag class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-slate-100">Market Price Entry</p>
                            <p class="text-xs text-slate-400">Record today's commodity prices</p>
                        </div>
                    </div>
                    <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                </Link>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
