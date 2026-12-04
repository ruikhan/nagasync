<script setup>
/**
 * Treasury ledger inside the command frame: what was collected, what needs follow-up, and every
 * transaction. Open a transaction to see its details in the right-hand panel. Numbers refresh on
 * their own; the status bar shows how fresh they are.
 */
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import KpiCard from '@/Components/KpiCard.vue';
import Pagination from '@/Components/Pagination.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head } from '@inertiajs/vue3';
import { ChevronRight, Receipt, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({ summary: Object, byType: Array, payments: Object });

useLiveData({ only: ['summary', 'byType', 'payments'], interval: 15000 });

// Amounts arrive in centavos
const php = (c) => peso((c ?? 0) / 100);

const STATUS = {
    pending: { label: 'Not completed', tone: 'bg-amber-100 text-amber-900', meaning: 'Started but not completed' },
    paid: { label: 'Paid', tone: 'bg-emerald-100 text-emerald-900', meaning: 'Payment received' },
    failed: { label: 'Failed', tone: 'bg-red-100 text-red-800', meaning: 'Did not go through' },
    expired: { label: 'Expired', tone: 'bg-slate-200 text-slate-700', meaning: 'Session ended without payment' },
    refunded: { label: 'Refunded', tone: 'bg-sky-100 text-sky-900', meaning: 'Money returned' },
};
const stat = (s) => STATUS[s] ?? { label: String(s ?? ''), tone: 'bg-slate-100 text-slate-700', meaning: '' };

const maxType = computed(() => Math.max(1, ...props.byType.map((r) => r.amount)));

// ---- Search and filter (these work on the transactions loaded on this page) ----
const tab = ref('all');
const q = ref('');
const matchesSearch = (p) => {
    const s = q.value.trim().toLowerCase();
    return !s || [p.reference_no, p.citizen, p.label, p.barangay].some((v) => String(v ?? '').toLowerCase().includes(s));
};
const searched = computed(() => props.payments.data.filter(matchesSearch));
const rows = computed(() => (tab.value === 'all' ? searched.value : searched.value.filter((p) => p.status === tab.value)));
const tabs = computed(() => [
    { key: 'all', label: 'All', count: searched.value.length },
    ...['paid', 'pending', 'failed', 'expired', 'refunded'].map((k) => ({
        key: k, label: stat(k).label, count: searched.value.filter((p) => p.status === k).length,
    })),
]);
const filtering = computed(() => tab.value !== 'all' || q.value.trim() !== '');
const clearFilters = () => { tab.value = 'all'; q.value = ''; };

// ---- Selected transaction (opens the right-hand panel) ----
const selectedId = ref(null);
const selected = computed(() => props.payments.data.find((p) => p.id === selectedId.value) ?? null);
watch(() => props.payments.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });
</script>

<template>
    <Head title="Treasury Ledger" />
    <AuthenticatedLayout>
        <template #header>Treasury Ledger</template>

        <div class="mx-auto max-w-6xl space-y-6">
            <!-- Key numbers: money in, then what needs follow-up -->
            <section aria-label="Key numbers" class="grid grid-cols-2 gap-4 lg:grid-cols-3 2xl:grid-cols-6">
                <KpiCard label="Collected today" :value="php(summary.today)" hint="paid transactions today" />
                <KpiCard label="Gross collected" :value="php(summary.gross)" hint="all paid, including fees" />
                <KpiCard label="Municipal collections" :value="php(summary.collected)" hint="what the LGU keeps" />
                <KpiCard label="Convenience fees" :value="php(summary.fees)" hint="online payment charges" />
                <KpiCard label="Not completed" :value="summary.pending" :tone="summary.pending > 0 ? 'warning' : 'normal'"
                         hint="started, but not paid yet" />
                <KpiCard label="Failed" :value="summary.failed" :tone="summary.failed > 0 ? 'critical' : 'normal'"
                         hint="did not go through" />
            </section>

            <!-- By type -->
            <section aria-label="Collections by type" class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                <h2 class="font-bold text-ns-ink">Collections by type</h2>
                <p class="mb-4 text-xs text-slate-500">Paid payments only.</p>
                <ul v-if="byType.length" class="space-y-4">
                    <li v-for="r in byType" :key="r.label">
                        <div class="flex justify-between gap-4 text-sm">
                            <span class="font-medium text-ns-ink">{{ r.label }} <span class="text-slate-400">· {{ r.count }} payment{{ r.count === 1 ? '' : 's' }}</span></span>
                            <span class="font-bold tabular-nums text-ns-ink">{{ php(r.amount) }}</span>
                        </div>
                        <div class="mt-1 h-2.5 rounded-full bg-ns-mist" role="presentation">
                            <div class="h-2.5 rounded-full bg-[#5BC4C9]" :style="{ width: (r.amount / maxType) * 100 + '%' }"></div>
                        </div>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-500">No paid transactions yet.</p>
            </section>

            <!-- Transactions -->
            <section aria-label="All transactions" class="space-y-3">
                <h2 class="font-bold text-ns-ink">All transactions</h2>

                <label class="relative block">
                    <span class="sr-only">Search transactions</span>
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                    <input v-model="q" type="search" placeholder="Search by reference, name, type or barangay"
                           class="w-full rounded-xl border-ns-mist py-2.5 pl-10 text-sm focus:border-ns-violet focus:ring-ns-violet" />
                </label>
                <FilterTabs v-model="tab" :tabs="tabs" label="Filter by status" />
                <p class="text-xs text-slate-500">Search and filters apply to the transactions shown on this page.</p>

                <div v-if="rows.length" class="rounded-3xl bg-white p-2 shadow-sm ring-1 ring-black/5">
                    <ul class="divide-y">
                        <li v-for="p in rows" :key="p.id">
                            <button type="button" :aria-pressed="selectedId === p.id" @click="selectedId = p.id"
                                    :class="['flex w-full items-center justify-between gap-3 rounded-2xl px-4 py-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none',
                                             selectedId === p.id ? 'bg-ns-mist' : 'hover:bg-ns-canvas']">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-ns-ink">{{ p.label }}</span>
                                    <span class="block truncate text-xs text-slate-500">
                                        {{ p.citizen }}<template v-if="p.barangay"> · {{ p.barangay }}</template> · <span class="font-mono">{{ p.reference_no }}</span>
                                    </span>
                                </span>
                                <span class="flex shrink-0 items-center gap-3">
                                    <span class="hidden text-right sm:block">
                                        <span class="block text-sm font-semibold tabular-nums text-ns-ink">{{ php(p.total) }}</span>
                                        <span class="block text-xs text-slate-500">{{ p.when }}</span>
                                    </span>
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold', stat(p.status).tone]">{{ stat(p.status).label }}</span>
                                    <ChevronRight class="h-4 w-4 text-slate-400" aria-hidden="true" />
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>

                <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center">
                    <Receipt class="mx-auto h-8 w-8 text-ns-violet/50" aria-hidden="true" />
                    <p class="mt-3 font-semibold text-ns-ink">{{ payments.data.length ? 'No transactions match your search' : 'No transactions yet' }}</p>
                    <p class="text-sm text-slate-500">{{ payments.data.length ? 'Try a different filter or search term.' : 'Payments made by residents will appear here.' }}</p>
                    <button v-if="payments.data.length && filtering" type="button" @click="clearFilters"
                            class="mt-3 rounded-xl px-4 py-2 text-sm font-semibold text-ns-violet ring-1 ring-ns-violet/30 hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                        Show all
                    </button>
                </div>

                <Pagination :links="payments.links" />
            </section>
        </div>

        <!-- One transaction, without leaving the list -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.label" :subtitle="selected.reference_no" @close="selectedId = null">
                <div class="space-y-1">
                    <span :class="['inline-block rounded-full px-2.5 py-0.5 text-xs font-bold', stat(selected.status).tone]">{{ stat(selected.status).label }}</span>
                    <p v-if="stat(selected.status).meaning" class="pt-1 text-sm text-slate-600">{{ stat(selected.status).meaning }}</p>
                </div>
                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Resident</dt><dd class="font-semibold text-ns-ink">{{ selected.citizen }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Barangay</dt><dd class="font-semibold text-ns-ink">{{ selected.barangay || '-' }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Total</dt><dd class="font-semibold tabular-nums text-ns-ink">{{ php(selected.total) }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">When</dt><dd class="font-semibold text-ns-ink">{{ selected.when }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Reference</dt><dd class="select-all break-all text-right font-mono text-xs font-semibold text-ns-ink">{{ selected.reference_no }}</dd></div>
                </dl>
                <p v-if="selected.status === 'pending'" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                    The resident started this payment but has not finished it. It is not counted as collected.
                </p>
                <p v-else-if="selected.status === 'failed'" class="rounded-xl bg-red-50 p-3 text-sm text-red-800">
                    This payment did not go through. No money was collected; the resident can try again.
                </p>
            </ContextPanel>
        </template>
    </AuthenticatedLayout>
</template>