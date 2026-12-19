<script setup>
/**
 * Admin Mission Control: what is happening now, what needs attention, and what can I do about it.
 * Runs inside the command frame (CommandLayout), so live status lives in the bottom status bar
 * and details open in the right context panel instead of sending the admin to another page.
 * Only numbers the system really tracks are shown.
 */
import ContextPanel from '@/Components/ContextPanel.vue';
import KpiCard from '@/Components/KpiCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { pesoWhole } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head, Link } from '@inertiajs/vue3';
import { Activity, AlertTriangle, ArrowRight, CheckCircle2, ChevronRight, FileText, ShieldCheck, Siren, Store, Users, Wallet } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    statuses: Object, total: Number, avgHours: Number,
    byBarangay: Array, trend: Array, activity: Array, operations: Object,
});

// Refresh only what changes quickly; the status bar shows how fresh it is
useLiveData({ only: ['statuses', 'total', 'avgHours', 'activity', 'operations'], interval: 10000 });

const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const ops = computed(() => props.operations);
const paidGross = computed(() => pesoWhole(ops.value.payments.grossToday / 100)); // stored in centavos

const maxTrend = computed(() => Math.max(1, ...props.trend.map((t) => t.total)));
const maxBgy = computed(() => Math.max(1, ...props.byBarangay.map((b) => b.total)));

// Every KPI leads somewhere. The `status` filter is ignored harmlessly if the queue does not read it yet.
const kpis = computed(() => [
    { label: 'Pending requests', value: props.statuses.pending ?? 0, tone: (props.statuses.pending ?? 0) > 0 ? 'warning' : 'normal',
      hint: `${props.statuses.processing ?? 0} being reviewed`, href: route('staff.documents.index', { status: 'pending' }), action: 'Review queue' },
    { label: 'Emergencies awaiting', value: ops.value.emergencies.active, tone: ops.value.emergencies.active > 0 ? 'critical' : 'normal',
      hint: `${ops.value.emergencies.open} open including dispatched`, href: route('dispatch.index'), action: 'Open dispatch' },
    { label: 'Payments not completed', value: ops.value.payments.pending, tone: ops.value.payments.pending > 0 ? 'warning' : 'normal',
      hint: `${ops.value.payments.paidToday} paid today`, href: route('treasury.payments'), action: 'View payments' },
    { label: 'Collected today', value: paidGross.value, tone: 'normal',
      hint: plural(ops.value.payments.paidToday, 'paid transaction'), href: route('treasury.payments'), action: 'See transactions' },
    { label: 'Market flags', value: ops.value.market.available ? ops.value.market.flagged.length : '-',
      tone: ops.value.market.available && ops.value.market.flagged.length ? 'warning' : 'normal',
      hint: ops.value.market.available ? 'commodities with unusual prices' : 'analysis unavailable', href: route('market.index'), action: 'See prices' },
    { label: 'Avg. time to issue', value: props.avgHours ?? '-', tone: 'normal',
      hint: 'hours, lower is faster' },
]);

const STATUS_ORDER = ['pending', 'processing', 'approved', 'rejected', 'revoked'];

// Priority queue ("Needs your attention"), most urgent first
const attention = computed(() => {
    const items = [];
    if (ops.value.emergencies.active > 0) {
        items.push({ key: 'emg', urgent: true, icon: Siren, text: `${plural(ops.value.emergencies.active, 'emergency alert')} awaiting response` });
    }
    if ((props.statuses.pending ?? 0) > 0) {
        items.push({ key: 'docs', urgent: false, icon: FileText, text: `${plural(props.statuses.pending, 'document request')} waiting for review` });
    }
    if (ops.value.payments.pending > 0) {
        items.push({ key: 'pay', urgent: false, icon: Wallet, text: `${plural(ops.value.payments.pending, 'payment')} not yet completed` });
    }
    if (ops.value.market.available && ops.value.market.flagged.length > 0) {
        items.push({ key: 'mkt', urgent: false, icon: Store, text: `${plural(ops.value.market.flagged.length, 'commodity')} flagged for unusual prices` });
    }
    return items;
});

// Clicking a row opens its details here instead of navigating away
const selectedKey = ref(null);
const selected = computed(() => attention.value.find((a) => a.key === selectedKey.value) ?? null);

const detail = computed(() => {
    const e = ops.value.emergencies, p = ops.value.payments, m = ops.value.market, s = props.statuses;
    switch (selectedKey.value) {
        case 'emg': return {
            title: 'Emergency alerts', subtitle: plural(e.active, 'alert') + ' awaiting response',
            rows: [['Open (including dispatched)', e.open], ['Raised today', e.today], ['Average response', `${e.avgAckMinutes ?? '-'} min`]],
            href: route('dispatch.index'), label: 'Open dispatch',
        };
        case 'docs': return {
            title: 'Document requests', subtitle: plural(s.pending ?? 0, 'request') + ' waiting for review',
            rows: [['Being reviewed', s.processing ?? 0], ['Approved', s.approved ?? 0], ['Rejected', s.rejected ?? 0], ['Average time to issue', `${props.avgHours ?? '-'} hrs`]],
            href: route('staff.documents.index', { status: 'pending' }), label: 'Review requests',
        };
        case 'pay': return {
            title: 'Payments', subtitle: plural(p.pending, 'payment') + ' not yet completed',
            rows: [['Paid today', p.paidToday], ['Collected today', paidGross.value]],
            href: route('treasury.payments'), label: 'View payments',
        };
        case 'mkt': return {
            title: 'Market alerts', subtitle: plural(m.flagged.length, 'commodity') + ' flagged',
            rows: m.flagged.map((f) => [f.commodity, f.status === 'over_srp' ? 'Above SRP' : 'Unusually high']),
            href: route('market.index'), label: 'See prices',
        };
        default: return null;
    }
});
</script>

<template>
    <Head title="Mission Control" />
    <AuthenticatedLayout>
        <template #header>Mission Control</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- Governance quick shortcuts -->
            <div class="cc-card ns-enter flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Governance &amp; Authorization</span>
                <div class="flex flex-wrap gap-2">
                    <Link :href="route('admin.access.index')"
                          class="cc-btn cc-btn-primary">
                        <ShieldCheck class="h-3.5 w-3.5" aria-hidden="true" /> Department Access Control
                    </Link>
                    <Link :href="route('treasury.budget')"
                          class="cc-btn cc-btn-ghost">
                        <Wallet class="h-3.5 w-3.5 text-[#dd6161]" aria-hidden="true" /> Municipal Budget &amp; Expenses
                    </Link>
                    <Link :href="route('admin.users.index')"
                          class="cc-btn cc-btn-ghost">
                        <Users class="h-3.5 w-3.5 text-[#4a59d0]" aria-hidden="true" /> Staff &amp; Accounts
                    </Link>
                </div>
            </div>

            <!-- What needs attention -->
            <section aria-label="Needs attention">
                <div v-if="attention.length" class="cc-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-bold uppercase tracking-wider text-slate-200">
                        <AlertTriangle class="h-4 w-4 text-amber-400" aria-hidden="true" /> Needs your attention
                    </h2>
                    <ul class="mt-3.5 grid gap-3 md:grid-cols-2">
                        <li v-for="i in attention" :key="i.key">
                            <button type="button" :aria-pressed="selectedKey === i.key" @click="selectedKey = i.key"
                                    :class="['flex w-full items-center justify-between gap-3 rounded-xl border p-3.5 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none',
                                             selectedKey === i.key
                                                 ? 'border-indigo-400/50 bg-indigo-500/15'
                                                 : i.urgent
                                                     ? 'border-red-400/30 bg-red-500/[0.08] hover:border-red-400/50 hover:bg-red-500/[0.12]'
                                                     : 'border-white/[0.07] bg-white/[0.03] hover:border-white/15 hover:bg-white/[0.06]']">
                                <span class="flex items-center gap-3">
                                    <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', i.urgent ? 'bg-red-500/20 text-red-300' : 'bg-indigo-500/15 text-indigo-300']">
                                        <component :is="i.icon" class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <span class="text-sm font-semibold text-slate-100">{{ i.text }}</span>
                                </span>
                                <ChevronRight class="h-4 w-4 shrink-0 text-slate-500" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>
                <div v-else class="flex items-center gap-3 rounded-2xl border border-emerald-400/20 bg-emerald-500/10 p-4 text-emerald-300">
                    <CheckCircle2 class="h-5 w-5 shrink-0" aria-hidden="true" />
                    <p class="text-sm font-semibold">All clear. Nothing needs your attention right now.</p>
                </div>
            </section>

            <!-- KPI row: each card links to the filtered list -->
            <section aria-label="Key numbers" class="grid grid-cols-2 gap-4 lg:grid-cols-3 2xl:grid-cols-6">
                <KpiCard v-for="k in kpis" :key="k.label" v-bind="k" />
            </section>

            <!-- Document pipeline -->
            <section aria-label="Document requests" class="cc-card p-5">
                <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-white/[0.07] pb-3.5">
                    <h2 class="text-sm font-bold text-slate-100">Document requests</h2>
                    <p class="text-xs text-slate-400 tabular-nums">{{ total }} in total</p>
                </div>
                <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <li v-for="s in STATUS_ORDER" :key="s" class="rounded-xl border border-white/[0.06] bg-white/[0.03] p-4">
                        <StatusBadge :status="s" />
                        <p class="mt-2.5 text-3xl font-extrabold tabular-nums text-slate-100">{{ statuses[s] ?? 0 }}</p>
                    </li>
                </ul>
            </section>

            <!-- Charts -->
            <section class="grid gap-6 lg:grid-cols-2">
                <div class="cc-card p-5">
                    <h2 class="text-sm font-bold text-slate-100">Requests, last 14 days</h2>
                    <p class="mb-4 mt-0.5 text-xs text-slate-400">Number of document requests received each day.</p>
                    <div v-if="trend.length" class="flex h-40 items-end gap-1.5">
                        <div v-for="t in trend" :key="t.day" :title="`${t.day}: ${t.total}`" class="flex h-full flex-1 flex-col items-center justify-end">
                            <span class="mb-1 text-[10px] tabular-nums text-slate-400">{{ t.total || '' }}</span>
                            <div class="w-full rounded-t bg-gradient-to-t from-indigo-600 to-indigo-400 transition-opacity hover:opacity-90"
                                 :style="{ height: (t.total / maxTrend) * 80 + '%', minHeight: t.total ? '4px' : '1px' }"></div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-slate-400">No data yet.</p>
                    <div v-if="trend.length" class="mt-2 flex justify-between text-[10px] text-slate-500">
                        <span>{{ trend[0].day }}</span><span>{{ trend[trend.length - 1].day }}</span>
                    </div>
                </div>

                <div class="cc-card p-5">
                    <h2 class="text-sm font-bold text-slate-100">Top barangays by requests</h2>
                    <p class="mb-4 mt-0.5 text-xs text-slate-400">Where most document requests come from.</p>
                    <div v-for="b in byBarangay" :key="b.name" class="mb-3 last:mb-0">
                        <div class="flex justify-between text-sm"><span class="font-medium text-slate-200">{{ b.name }}</span><span class="font-semibold tabular-nums text-slate-100">{{ b.total }}</span></div>
                        <div class="mt-1.5 h-2 rounded-full bg-white/[0.06]">
                            <div class="h-2 rounded-full bg-gradient-to-r from-indigo-500 to-cyan-400" :style="{ width: (b.total / maxBgy) * 100 + '%' }"></div>
                        </div>
                    </div>
                    <p v-if="!byBarangay.length" class="text-sm text-slate-400">No data yet.</p>
                </div>
            </section>

            <!-- Activity feed -->
            <section class="cc-card p-5">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-100"><Activity class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Recent activity</h2>
                <ul class="divide-y divide-white/[0.06] text-sm">
                    <li v-for="a in activity" :key="a.id" class="flex flex-wrap justify-between gap-x-4 py-2.5">
                        <span class="text-slate-200"><span class="font-semibold capitalize text-white">{{ a.action }}</span> {{ a.what }} <span class="text-slate-400">by {{ a.by }}</span></span>
                        <span class="text-xs text-slate-500">{{ a.at }}</span>
                    </li>
                </ul>
                <p v-if="!activity.length" class="text-sm text-slate-400">No activity yet.</p>
            </section>
        </div>

        <!-- Details of the selected priority item, without leaving the page -->
        <template #context>
            <ContextPanel v-if="selected && detail" :title="detail.title" :subtitle="detail.subtitle" @close="selectedKey = null">
                <dl class="divide-y text-sm">
                    <div v-for="[label, value] in detail.rows" :key="label" class="flex justify-between gap-4 py-2.5">
                        <dt class="text-slate-500">{{ label }}</dt>
                        <dd class="font-semibold tabular-nums text-ns-ink">{{ value }}</dd>
                    </div>
                </dl>
                <p v-if="!detail.rows.length" class="text-sm text-slate-500">No details to show.</p>
                <template #actions>
                    <Link :href="detail.href"
                          class="inline-flex items-center gap-1.5 rounded-xl bg-ns-violet px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2">
                        {{ detail.label }} <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </template>
            </ContextPanel>
        </template>
    </AuthenticatedLayout>
</template>