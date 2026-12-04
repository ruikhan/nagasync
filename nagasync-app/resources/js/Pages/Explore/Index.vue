<script setup>
import BusinessCard from '@/Components/BusinessCard.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { CATEGORY, TAG_LABEL } from '@/categories';
import { Head, Link, router } from '@inertiajs/vue3';
import { MapPin, Search, Sparkles, Store, X } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

const props = defineProps({
    businesses: Object, featured: { type: Array, default: () => [] }, filters: Object,
    categories: Array, tags: Array, barangays: Array,
});

const state = reactive({
    q: props.filters.q ?? '', category: props.filters.category ?? '',
    tag: props.filters.tag ?? '', barangay: props.filters.barangay ?? '',
});
const hasFilters = computed(() => Object.values(state).some(Boolean));

function apply(patch = {}) {
    Object.assign(state, patch);
    const query = Object.fromEntries(Object.entries(state).filter(([, v]) => v));
    router.get(route('explore.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}
const clear = () => apply({ q: '', category: '', tag: '', barangay: '' });

const chip = (active) => [
    'inline-flex h-10 shrink-0 items-center gap-2 rounded-full px-4 text-sm font-semibold transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet',
    active ? 'bg-ns-navy text-white shadow-md' : 'border border-ns-mist bg-white text-ns-ink shadow-sm hover:border-ns-violet/40 hover:bg-ns-mist/40',
];
const select = 'h-10 rounded-xl border border-ns-mist bg-white px-3.5 text-sm font-medium text-ns-ink shadow-sm focus:border-ns-violet focus:ring-2 focus:ring-ns-violet/25';
</script>

<template>
    <Head title="Explore local businesses" />

    <PublicLayout>
        <section class="relative mt-2 overflow-hidden rounded-3xl bg-[linear-gradient(135deg,#1e1b3a_0%,#2a1f6e_55%,#4c1d95_100%)] p-6 text-white shadow-card sm:p-10">
            <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full border-[22px] border-white/5" aria-hidden="true"></div>
            <div class="relative max-w-2xl">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-widest text-white/90">
                    <MapPin class="h-3.5 w-3.5 text-ns-orange" aria-hidden="true" /> Naga City Local Directory
                </span>
                <h1 class="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">Discover local favourites</h1>
                <p class="mt-2 text-sm font-medium text-white/80 sm:text-base">Cafés, neighborhood shops, skilled services, and places to stay across Naga.</p>
                <form class="mt-5 flex flex-col gap-2.5 sm:flex-row" role="search" @submit.prevent="apply()">
                    <label for="explore-q" class="sr-only">Search businesses</label>
                    <div class="relative flex-1">
                        <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input id="explore-q" v-model="state.q" type="search" maxlength="80" placeholder="Search by shop name, food, or service…"
                               class="h-12 w-full rounded-xl border-0 bg-white pl-11 pr-10 text-sm text-ns-ink shadow-card placeholder:text-slate-400 focus:ring-2 focus:ring-ns-orange" />
                        <button v-if="state.q" type="button" aria-label="Clear search" @click="apply({ q: '' })"
                                class="absolute right-3 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                    <button class="h-12 rounded-xl bg-ns-orange px-6 text-sm font-bold text-ns-ink shadow-card transition hover:brightness-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">Search</button>
                </form>
            </div>
            <div class="absolute inset-x-0 bottom-0 flex h-1" aria-hidden="true">
                <span class="flex-1 bg-ns-orange"></span><span class="flex-1 bg-ns-teal"></span><span class="flex-1 bg-ns-violet"></span>
            </div>
        </section>

        <!-- Category chips -->
        <div class="scrollbar-none -mx-4 mt-5 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Categories">
            <button type="button" :class="chip(!state.category)" :aria-pressed="!state.category" @click="apply({ category: '' })">All</button>
            <button v-for="c in categories" :key="c" type="button" :class="chip(state.category === c)" :aria-pressed="state.category === c"
                    @click="apply({ category: c })">
                <component :is="CATEGORY[c].icon" class="h-4 w-4" aria-hidden="true" /> {{ CATEGORY[c].label }}
            </button>
        </div>

        <!-- Secondary filters -->
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <label class="sr-only" for="f-barangay">Barangay</label>
            <select id="f-barangay" :class="select" :value="state.barangay" @change="apply({ barangay: $event.target.value })">
                <option value="">All barangays</option>
                <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <label class="sr-only" for="f-tag">Feature</label>
            <select id="f-tag" :class="select" :value="state.tag" @change="apply({ tag: $event.target.value })">
                <option value="">Any feature</option>
                <option v-for="t in tags" :key="t" :value="t">{{ TAG_LABEL[t] }}</option>
            </select>
            <button v-if="hasFilters" type="button"
                    class="inline-flex h-10 items-center gap-1 rounded-xl border border-ns-mist bg-white px-3.5 text-xs font-bold text-ns-violet transition hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet"
                    @click="clear">
                <X class="h-3.5 w-3.5" aria-hidden="true" /> Clear filters
            </button>
        </div>

        <!-- Featured strip -->
        <section v-if="featured.length" class="mt-8" aria-label="Featured">
            <div class="mb-3 flex items-center gap-2">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-ns-orange/20 text-orange-700">
                    <Sparkles class="h-4 w-4" aria-hidden="true" />
                </span>
                <h2 class="text-lg font-extrabold tracking-tight text-ns-ink">Featured picks</h2>
            </div>
            <div class="scrollbar-none -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto overscroll-x-contain px-4 pb-3 [-webkit-overflow-scrolling:touch] sm:mx-0 sm:px-0">
                <div v-for="b in featured" :key="b.slug" class="w-72 shrink-0 snap-start"><BusinessCard :business="b" /></div>
            </div>
        </section>

        <!-- Directory grid -->
        <section class="mt-8" aria-label="Results">
            <div class="mb-3 flex items-baseline justify-between">
                <h2 class="text-lg font-extrabold tracking-tight text-ns-ink">
                    {{ hasFilters ? 'Matching businesses' : 'All local businesses' }}
                    <span class="ml-1 text-sm font-semibold text-slate-500">· {{ businesses.total }}</span>
                </h2>
            </div>

            <div v-if="businesses.data.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <BusinessCard v-for="b in businesses.data" :key="b.slug" :business="b" />
            </div>
            <div v-else class="rounded-3xl border border-ns-mist bg-white p-10 text-center shadow-card">
                <Store class="mx-auto h-9 w-9 text-slate-300" aria-hidden="true" />
                <p class="mt-3 font-bold text-ns-ink">Nothing matches those filters yet.</p>
                <p class="mt-1 text-sm text-slate-500">Try a different search keyword or reset your filters.</p>
                <button v-if="hasFilters" type="button" @click="clear"
                        class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-ns-navy px-4 py-2 text-sm font-bold text-white transition hover:opacity-95">
                    Reset all filters
                </button>
            </div>

            <div v-if="businesses.last_page > 1" class="mt-6 flex items-center justify-between text-sm">
                <span class="text-slate-500">Page {{ businesses.current_page }} of {{ businesses.last_page }}</span>
                <div class="flex gap-2">
                    <Link v-if="businesses.prev_page_url" :href="businesses.prev_page_url" preserve-scroll class="inline-flex h-10 items-center rounded-xl border border-ns-mist bg-white px-4 font-semibold shadow-sm hover:bg-ns-mist">Previous</Link>
                    <Link v-if="businesses.next_page_url" :href="businesses.next_page_url" preserve-scroll class="inline-flex h-10 items-center rounded-xl border border-ns-mist bg-white px-4 font-semibold shadow-sm hover:bg-ns-mist">Next</Link>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
