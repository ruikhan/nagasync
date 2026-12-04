<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import {
    AlertTriangle, ArrowDownRight, ArrowUpRight, LayoutGrid, Minus, Search,
    ShoppingBasket, Sparkles, Store, Table2, TrendingDown, TrendingUp, X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    available: Boolean,
    trends: { type: Array, default: () => [] },
    market: String,
});

const php = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const statusInfo = {
    stable: { label: 'Stable', cls: 'bg-emerald-100 text-emerald-800 ring-emerald-200', dot: 'bg-emerald-500' },
    rising: { label: 'Rising', cls: 'bg-amber-100 text-amber-800 ring-amber-200', dot: 'bg-amber-500' },
    falling: { label: 'Falling', cls: 'bg-sky-100 text-sky-800 ring-sky-200', dot: 'bg-sky-500' },
    alert_high: { label: 'Unusually high', cls: 'bg-red-100 text-red-800 ring-red-200', dot: 'bg-red-500' },
    over_srp: { label: 'Above SRP', cls: 'bg-red-100 text-red-800 ring-red-200', dot: 'bg-red-500' },
    unknown: { label: 'No analysis', cls: 'bg-slate-100 text-slate-700 ring-slate-200', dot: 'bg-slate-400' },
};
const statusOf = (s) => statusInfo[s] ?? { label: s ?? 'Recorded', cls: 'bg-slate-100 text-slate-700 ring-slate-200', dot: 'bg-slate-400' };

// Visual aisle grouping derived from commodity names for a public-market feel
const AISLE_RULES = [
    { aisle: 'Rice & Grains', re: /\b(rice|bigas|sinandomeng|dinorado|corn|mais|flour)\b/i },
    { aisle: 'Meat & Poultry', re: /\b(pork|baboy|beef|baka|chicken|manok|egg|itlog|liempo|kasim)\b/i },
    { aisle: 'Fish & Seafood', re: /\b(fish|bangus|tilapia|galunggong|tuna|shrimp|hipon|squid|pusit|crab|alimango)\b/i },
    { aisle: 'Vegetables & Produce', re: /\b(tomato|kamatis|onion|sibuyas|garlic|bawang|cabbage|repolyo|carrot|potato|patatas|eggplant|talong|ampalaya|pechay|calamansi|banana|saging|mango)\b/i },
];
const aisleOf = (name = '') => AISLE_RULES.find((r) => r.re.test(name))?.aisle ?? 'Pantry & Essentials';

const enriched = computed(() => (props.trends ?? []).map((t) => ({
    ...t,
    aisle: aisleOf(t.commodity),
    st: statusOf(t.status),
})));

// Summary counters for the market board header
const summary = computed(() => {
    const list = enriched.value;
    return {
        total: list.length,
        bestBuys: list.filter((t) => ['stable', 'falling'].includes(t.status)).length,
        watches: list.filter((t) => ['rising', 'alert_high', 'over_srp'].includes(t.status)).length,
    };
});

// Filters & view mode
const q = ref('');
const mood = ref('all'); // all | best | watch
const aisle = ref('all');
const view = ref('cards'); // cards | table

const aisles = computed(() => [...new Set(enriched.value.map((t) => t.aisle))]);

const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    return enriched.value.filter((t) => {
        if (term && !`${t.commodity} ${t.unit} ${t.aisle}`.toLowerCase().includes(term)) return false;
        if (mood.value === 'best' && !['stable', 'falling'].includes(t.status)) return false;
        if (mood.value === 'watch' && !['rising', 'alert_high', 'over_srp'].includes(t.status)) return false;
        if (aisle.value !== 'all' && t.aisle !== aisle.value) return false;
        return true;
    });
});

const hasFilters = computed(() => q.value.trim() !== '' || mood.value !== 'all' || aisle.value !== 'all');
const clearFilters = () => { q.value = ''; mood.value = 'all'; aisle.value = 'all'; };

const spark = (vals) => {
    if (!vals || vals.length < 2) return '';
    const min = Math.min(...vals), max = Math.max(...vals), span = max - min || 1;
    return vals.map((v, i) => `${(i / (vals.length - 1)) * 100},${27 - ((v - min) / span) * 25}`).join(' ');
};
const sparkColor = (t) => {
    if (['alert_high', 'over_srp'].includes(t.status) || (t.change_pct ?? 0) > 0) return 'text-red-500';
    if (t.status === 'falling' || (t.change_pct ?? 0) < 0) return 'text-emerald-500';
    return 'text-teal-500';
};
</script>

<template>
    <Head title="Market Prices" />
    <AuthenticatedLayout>
        <template #header>Market Watch · {{ market || 'Public Market' }}</template>

        <div class="mx-auto max-w-6xl space-y-5">
            <!-- Public Market Hero Banner (inspired by Naga City People's Mall) -->
            <section class="relative overflow-hidden rounded-3xl bg-[linear-gradient(135deg,#064e3b_0%,#0f766e_52%,#1e1b4b_100%)] text-white shadow-card" aria-label="Market overview">
                <!-- Market stall awning stripe -->
                <div class="h-1.5 w-full opacity-90"
                     style="background: repeating-linear-gradient(90deg, #fdab4b 0 20px, rgba(255,255,255,0.9) 20px 40px);"
                     aria-hidden="true"></div>
                <div class="pointer-events-none absolute -right-10 -top-10 h-48 w-48 rounded-full border-[18px] border-white/5" aria-hidden="true"></div>

                <div class="relative flex flex-col justify-between gap-5 p-5 sm:p-7 lg:flex-row lg:items-center">
                    <div class="max-w-xl">
                        <div class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-widest text-amber-200">
                            <Store class="h-3.5 w-3.5" aria-hidden="true" /> Public Market Price Board
                        </div>
                        <h1 class="mt-2.5 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ market || 'Naga City Public Market' }}</h1>
                        <p class="mt-1 text-sm text-white/80">
                            Daily retail price monitoring across fresh produce, meat, seafood, rice, and pantry staples — helping households budget smartly.
                        </p>
                    </div>

                    <!-- Live price-board summary tiles -->
                    <div class="grid grid-cols-3 gap-2.5 sm:gap-3 lg:min-w-[22rem]">
                        <div class="rounded-2xl border border-white/15 bg-black/25 p-3">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-white/70">Tracked</p>
                            <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ summary.total }}</p>
                            <p class="text-[11px] text-white/70">commodities</p>
                        </div>
                        <div class="rounded-2xl border border-emerald-300/25 bg-emerald-950/45 p-3">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-200">Steady / Down</p>
                            <p class="mt-1 text-2xl font-extrabold tabular-nums text-emerald-300">{{ summary.bestBuys }}</p>
                            <p class="text-[11px] text-emerald-200/80">good buys</p>
                        </div>
                        <div class="rounded-2xl border border-amber-300/25 bg-amber-950/45 p-3">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-amber-200">Price Watch</p>
                            <p class="mt-1 text-2xl font-extrabold tabular-nums text-amber-300">{{ summary.watches }}</p>
                            <p class="text-[11px] text-amber-200/80">rising / high</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Analysis notice -->
            <div v-if="!available" role="status" class="flex items-start gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-900">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                <p>Trend analysis is temporarily unavailable. Showing the latest recorded market prices only.</p>
            </div>

            <!-- Search, mood chips, aisle chips & view toggle -->
            <div v-if="enriched.length" class="space-y-3 rounded-2xl border border-ns-mist bg-white p-4 shadow-card">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search commodities</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" type="search" placeholder="Search rice, pork, bangus, tomato, onion…"
                               class="w-full rounded-xl border-ns-mist py-2.5 pl-10 pr-9 text-sm focus:border-ns-violet focus:ring-ns-violet" />
                        <button v-if="q" type="button" aria-label="Clear search" @click="q = ''"
                                class="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-ns-mist">
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </label>

                    <!-- Mood filter + Cards/Table switcher -->
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="inline-flex rounded-xl border border-ns-mist bg-ns-canvas p-1" role="group" aria-label="Filter by price movement">
                            <button type="button" @click="mood = 'all'" :aria-pressed="mood === 'all'"
                                    :class="['rounded-lg px-3 py-1.5 text-xs font-bold transition', mood === 'all' ? 'bg-ns-navy text-white shadow-sm' : 'text-slate-600 hover:text-ns-ink']">
                                All
                            </button>
                            <button type="button" @click="mood = 'best'" :aria-pressed="mood === 'best'"
                                    :class="['inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-bold transition', mood === 'best' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:text-ns-ink']">
                                <TrendingDown class="h-3.5 w-3.5" aria-hidden="true" /> Steady
                            </button>
                            <button type="button" @click="mood = 'watch'" :aria-pressed="mood === 'watch'"
                                    :class="['inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-bold transition', mood === 'watch' ? 'bg-amber-500 text-ns-ink shadow-sm' : 'text-slate-600 hover:text-ns-ink']">
                                <TrendingUp class="h-3.5 w-3.5" aria-hidden="true" /> Watch
                            </button>
                        </div>

                        <div class="inline-flex rounded-xl border border-ns-mist bg-ns-canvas p-1" role="group" aria-label="Layout view">
                            <button type="button" @click="view = 'cards'" :aria-pressed="view === 'cards'" aria-label="Card view"
                                    :class="['rounded-lg p-1.5 transition', view === 'cards' ? 'bg-white text-ns-navy shadow-sm' : 'text-slate-500 hover:text-ns-ink']">
                                <LayoutGrid class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <button type="button" @click="view = 'table'" :aria-pressed="view === 'table'" aria-label="Table view"
                                    :class="['rounded-lg p-1.5 transition', view === 'table' ? 'bg-white text-ns-navy shadow-sm' : 'text-slate-500 hover:text-ns-ink']">
                                <Table2 class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Market aisle chips -->
                <div v-if="aisles.length > 1" class="scrollbar-none -mx-1 flex gap-1.5 overflow-x-auto border-t border-ns-mist px-1 pt-3 sm:flex-wrap" role="group" aria-label="Market aisles">
                    <button type="button" @click="aisle = 'all'" :aria-pressed="aisle === 'all'"
                            :class="['shrink-0 rounded-full px-3 py-1 text-xs font-semibold transition', aisle === 'all' ? 'bg-ns-ink text-white' : 'bg-ns-canvas text-slate-600 hover:bg-ns-mist']">
                        All stalls
                    </button>
                    <button v-for="a in aisles" :key="a" type="button" @click="aisle = a" :aria-pressed="aisle === a"
                            :class="['shrink-0 rounded-full px-3 py-1 text-xs font-semibold transition', aisle === a ? 'bg-ns-ink text-white' : 'bg-ns-canvas text-slate-600 hover:bg-ns-mist']">
                        {{ a }}
                    </button>
                </div>
            </div>

            <!-- Empty states -->
            <div v-if="!enriched.length" class="rounded-3xl border-2 border-dashed border-ns-mist bg-white p-10 text-center">
                <ShoppingBasket class="mx-auto h-9 w-9 text-slate-300" aria-hidden="true" />
                <p class="mt-3 font-bold text-ns-ink">No market prices recorded yet</p>
                <p class="mt-1 text-sm text-slate-500">Fresh daily price updates from market inspectors will appear here.</p>
            </div>

            <div v-else-if="!filtered.length" class="rounded-3xl border border-ns-mist bg-white p-10 text-center shadow-card">
                <p class="font-bold text-ns-ink">No commodities match your filters</p>
                <p class="mt-1 text-sm text-slate-500">Try clearing the search term or switching stalls.</p>
                <button v-if="hasFilters" type="button" @click="clearFilters"
                        class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-ns-navy px-4 py-2 text-sm font-bold text-white">
                    Show all prices
                </button>
            </div>

            <!-- CARD VIEW: Palengke Price Tag Cards -->
            <div v-else-if="view === 'cards'" class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="t in filtered" :key="t.commodity + t.unit"
                         class="group relative flex flex-col justify-between overflow-hidden rounded-2xl border border-ns-mist bg-white p-4 shadow-card transition hover:-translate-y-0.5 hover:border-ns-violet/40 hover:shadow-lg motion-reduce:transition-none">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <span class="rounded-md bg-ns-canvas px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                {{ t.aisle }}
                            </span>
                            <span :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 ring-inset', t.st.cls]">
                                <span :class="['h-1.5 w-1.5 rounded-full', t.st.dot]" aria-hidden="true"></span>
                                {{ t.st.label }}
                            </span>
                        </div>

                        <h2 class="mt-2.5 text-base font-extrabold leading-snug text-ns-ink">{{ t.commodity }}</h2>
                        <p class="text-xs text-slate-500">per {{ t.unit }} · updated {{ t.latest_date }}</p>
                    </div>

                    <div class="mt-4 flex items-end justify-between gap-3 border-t border-ns-mist pt-3">
                        <div>
                            <p class="text-2xl font-extrabold tracking-tight tabular-nums text-ns-ink">{{ php(t.latest_price) }}</p>
                            <p class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                <span>7d avg: <strong class="tabular-nums text-slate-700">{{ t.avg_7d !== null ? php(t.avg_7d) : '—' }}</strong></span>
                                <span v-if="t.change_pct !== null"
                                      :class="['inline-flex items-center gap-0.5 font-bold tabular-nums',
                                               t.change_pct > 0 ? 'text-red-600' : t.change_pct < 0 ? 'text-emerald-600' : 'text-slate-500']">
                                    <ArrowUpRight v-if="t.change_pct > 0" class="h-3.5 w-3.5" aria-hidden="true" />
                                    <ArrowDownRight v-else-if="t.change_pct < 0" class="h-3.5 w-3.5" aria-hidden="true" />
                                    <Minus v-else class="h-3 w-3" aria-hidden="true" />
                                    {{ Math.abs(t.change_pct) }}%
                                </span>
                            </p>
                        </div>

                        <svg v-if="t.sparkline && t.sparkline.length > 1" viewBox="0 0 100 28" :class="['h-8 w-24 shrink-0', sparkColor(t)]" aria-hidden="true">
                            <polyline :points="spark(t.sparkline)" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                </article>
            </div>

            <!-- TABLE VIEW: Compact comparison board -->
            <div v-else class="overflow-x-auto rounded-2xl border border-ns-mist bg-white shadow-card">
                <table class="min-w-full text-sm">
                    <thead class="border-b border-ns-mist bg-ns-canvas text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Commodity</th>
                            <th class="px-4 py-3 text-right">Latest price</th>
                            <th class="px-4 py-3 text-right">7-day avg</th>
                            <th class="px-4 py-3 text-right">Week change</th>
                            <th class="px-4 py-3">Trend</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ns-mist">
                        <tr v-for="t in filtered" :key="t.commodity + t.unit" class="transition hover:bg-ns-canvas">
                            <td class="px-4 py-3">
                                <span class="font-bold text-ns-ink">{{ t.commodity }}</span>
                                <span class="text-slate-400"> / {{ t.unit }}</span>
                                <div class="text-xs text-slate-500">{{ t.aisle }} · {{ t.latest_date }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold tabular-nums text-ns-ink">{{ php(t.latest_price) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums text-slate-600">{{ t.avg_7d !== null ? php(t.avg_7d) : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                <span v-if="t.change_pct !== null"
                                      :class="['font-bold', t.change_pct > 0 ? 'text-red-600' : t.change_pct < 0 ? 'text-emerald-600' : 'text-slate-500']">
                                    {{ t.change_pct > 0 ? '▲' : t.change_pct < 0 ? '▼' : '' }} {{ Math.abs(t.change_pct) }}%
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3">
                                <svg v-if="t.sparkline && t.sparkline.length > 1" viewBox="0 0 100 28" :class="['h-7 w-24', sparkColor(t)]" aria-hidden="true">
                                    <polyline :points="spark(t.sparkline)" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </td>
                            <td class="px-4 py-3">
                                <span :class="['inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-bold ring-1 ring-inset', t.st.cls]">
                                    <span :class="['h-1.5 w-1.5 rounded-full', t.st.dot]" aria-hidden="true"></span>
                                    {{ t.st.label }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="enriched.length" class="flex items-center justify-center gap-1.5 pb-2 text-center text-xs text-slate-500">
                <Sparkles class="h-3.5 w-3.5 text-amber-500" aria-hidden="true" />
                Prices reflect official market inspector recordings and may vary slightly by stall or quality grade.
            </p>
        </div>
    </AuthenticatedLayout>
</template>
