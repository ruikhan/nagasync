<script setup>
// Place at: resources/js/Pages/News/Index.vue
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays, ChevronDown, Compass, ListChecks, Maximize2, Newspaper, Sparkles, Store, X } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    news: { type: Array, default: () => [] },
});

// Quick links under the page heading. Visibility is cosmetic; route middleware is the real access
// control (routes/web.php): Market Prices is citizen/admin only, Explore is open to everyone.
const role = computed(() => usePage().props.auth.user?.role);
const quickLinks = computed(() => [
    { key: 'market', title: 'Market Prices', sub: 'Public market watch', href: route('market.index'), icon: Store, tone: 'bg-ns-violet/15 text-ns-violet', roles: ['citizen', 'admin'] },
    { key: 'explore', title: 'Explore Naga', sub: 'Local businesses', href: route('explore.index'), icon: Compass, tone: 'bg-ns-teal/25 text-teal-800', roles: null },
].filter((l) => !l.roles || l.roles.includes(role.value)));

// Each item: { title, body, date?, tag?, image?, focus?, source? }. Items without an `image`
// get one of the city photos so every card still has a picture.
const FALLBACKS = ['/images/naga/plaza-monument.webp', '/images/naga/city-hall.webp', '/images/naga/rotonda.webp', '/images/naga/porta-mariae.webp'];
const items = computed(() => (props.news ?? []).map((n, i) => ({
    ...n,
    key: `${i}-${n.title}`,
    tag: n.tag ?? 'Update',
    img: n.image ?? FALLBACKS[i % FALLBACKS.length],
    focus: n.focus ?? 'center', // CSS object-position: keeps the photo part of a graphic in the thumbnail
    hasGraphic: !!n.image,
})));

// Category filter chips derived from available tags
const activeTag = ref('all');
const availableTags = computed(() => [...new Set(items.value.map((n) => n.tag).filter(Boolean))]);
const filteredItems = computed(() => (activeTag.value === 'all' ? items.value : items.value.filter((n) => n.tag === activeTag.value)));

const featured = computed(() => filteredItems.value[0] ?? null);
const rest = computed(() => filteredItems.value.slice(1));
const meta = (n) => [n.date, n.source].filter(Boolean).join(' · ');

const TAG_TONES = {
    'City news': 'bg-[#dd6161] text-white',
    Economy: 'bg-[#4a59d0] text-white',
    Technology: 'bg-[#825ca7] text-white',
    Explainer: 'bg-white/95 text-ns-ink',
    NagaSync: 'ns-hero-spectrum text-white',
};
const tagTone = (t) => TAG_TONES[t] ?? 'ns-hero-spectrum text-white';

const openNews = ref(null);
const toggleNews = (key) => (openNews.value = openNews.value === key ? null : key);
function imgFallback(e) {
    if (e.target.dataset.fb) return;
    e.target.dataset.fb = '1';
    e.target.src = '/images/naga/porta-mariae.webp';
}

// Full-graphic viewer: thumbnails crop the graphic, this shows all of it
const viewer = ref(null);
const closeBtn = ref(null);
const onKey = (e) => { if (e.key === 'Escape') viewer.value = null; };
watch(viewer, async (v) => {
    document.body.style.overflow = v ? 'hidden' : '';
    if (v) { await nextTick(); closeBtn.value?.focus(); }
});
onMounted(() => window.addEventListener('keydown', onKey));
onUnmounted(() => { window.removeEventListener('keydown', onKey); document.body.style.overflow = ''; });
</script>

<template>
    <Head title="Latest News" />
    <AuthenticatedLayout>
        <template #header>Latest News</template>

        <div class="mx-auto max-w-4xl space-y-5">
            <!-- Quick links: Market Prices and Explore Naga -->
            <nav v-if="quickLinks.length" aria-label="Quick links"
                 :class="['grid gap-3', quickLinks.length > 1 ? 'grid-cols-2' : 'grid-cols-1']">
                <Link v-for="l in quickLinks" :key="l.key" :href="l.href"
                      class="group flex items-center gap-3 rounded-2xl border border-ns-mist bg-white p-3.5 shadow-card transition hover:-translate-y-0.5 hover:border-ns-violet/40 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none">
                    <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', l.tone]">
                        <component :is="l.icon" class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-ns-ink">{{ l.title }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ l.sub }}</span>
                    </span>
                    <ArrowRight class="hidden h-4 w-4 shrink-0 text-ns-violet opacity-60 transition group-hover:translate-x-0.5 group-hover:opacity-100 sm:block" aria-hidden="true" />
                </Link>
            </nav>

            <!-- Editorial header + tag filter -->
            <div v-if="items.length" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-ns-mist text-ns-navy">
                        <Newspaper class="h-4 w-4" aria-hidden="true" />
                    </span>
                    <div>
                        <h1 class="text-base font-extrabold tracking-tight text-ns-ink">Naga City Dispatch</h1>
                        <p class="text-xs text-slate-500">{{ filteredItems.length }} {{ filteredItems.length === 1 ? 'story' : 'stories' }} available</p>
                    </div>
                </div>

                <div v-if="availableTags.length > 1" class="scrollbar-none -mx-4 flex gap-1.5 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0 sm:pb-0" role="group" aria-label="Filter stories by topic">
                    <button type="button" @click="activeTag = 'all'" :aria-pressed="activeTag === 'all'"
                            :class="['shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-royal',
                                     activeTag === 'all' ? 'mac-accent-btn shadow-sm' : 'border border-white/80 bg-white/80 text-slate-600 hover:bg-white']">
                        All updates
                    </button>
                    <button v-for="t in availableTags" :key="t" type="button" @click="activeTag = t" :aria-pressed="activeTag === t"
                            :class="['shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-royal',
                                     activeTag === t ? 'mac-accent-btn shadow-sm' : 'border border-white/80 bg-white/80 text-slate-600 hover:bg-white']">
                        {{ t }}
                    </button>
                </div>
            </div>

            <div v-if="!items.length" class="rounded-3xl border-2 border-dashed border-ns-mist bg-white p-10 text-center">
                <Newspaper class="mx-auto h-8 w-8 text-slate-400" aria-hidden="true" />
                <p class="mt-2 font-semibold text-ns-ink">No news yet</p>
                <p class="mt-0.5 text-sm text-slate-500">City advisories and stories will appear here soon.</p>
            </div>

            <!-- Featured story: full-bleed photo under a navy wash -->
            <article v-if="featured" class="news-in group relative isolate overflow-hidden rounded-3xl bg-ns-navy text-white shadow-card" style="--d: 0ms">
                <img :src="featured.img" :style="{ objectPosition: featured.focus }" alt="" aria-hidden="true" fetchpriority="high" @error="imgFallback"
                     class="absolute inset-0 -z-20 h-full w-full object-cover transition-transform duration-700 group-hover:scale-105 motion-reduce:transition-none" />
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-[#130d2e] via-[#130d2e]/75 to-[#130d2e]/15" aria-hidden="true"></div>
                <div class="absolute inset-x-0 bottom-0 flex h-1" aria-hidden="true">
                    <span class="flex-1 bg-ns-orange"></span><span class="flex-1 bg-ns-teal"></span><span class="flex-1 bg-ns-violet"></span>
                </div>

                <div class="flex min-h-[320px] flex-col justify-end gap-3 p-5 pb-7 sm:min-h-[370px] sm:p-8">
                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold uppercase tracking-wide">
                        <span class="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-ns-navy shadow-sm">
                            <Sparkles class="h-3 w-3 text-ns-orange" aria-hidden="true" /> Featured
                        </span>
                        <span :class="['rounded-full px-2.5 py-1', tagTone(featured.tag)]">{{ featured.tag }}</span>
                    </div>
                    <h2 class="text-2xl font-extrabold leading-tight tracking-tight sm:text-3xl">{{ featured.title }}</h2>
                    <p class="max-w-2xl text-sm leading-relaxed text-white/85" :class="openNews === featured.key ? '' : 'line-clamp-3'">{{ featured.body }}</p>
                    <p v-if="meta(featured)" class="flex items-center gap-1.5 text-xs text-white/70">
                        <CalendarDays v-if="featured.date" class="h-3.5 w-3.5" aria-hidden="true" /> {{ meta(featured) }}
                    </p>
                    <div class="mt-1 flex flex-wrap gap-2.5">
                        <button type="button" :aria-expanded="openNews === featured.key" @click="toggleNews(featured.key)"
                                class="rounded-xl bg-white/15 px-4 py-2 text-sm font-bold ring-1 ring-white/30 transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            {{ openNews === featured.key ? 'Show less' : 'Read full story' }}
                        </button>
                        <button v-if="featured.hasGraphic" type="button" @click="viewer = featured"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-ns-orange px-4 py-2 text-sm font-bold text-ns-ink shadow-card transition hover:brightness-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            <Maximize2 class="h-4 w-4" aria-hidden="true" /> View graphic
                        </button>
                    </div>
                </div>
            </article>

            <!-- More stories: responsive grid/cards -->
            <div v-if="rest.length" class="grid gap-3.5 md:grid-cols-2">
                <article v-for="(n, i) in rest" :key="n.key"
                         class="news-in flex flex-col overflow-hidden rounded-2xl border bg-white shadow-card transition-all"
                         :class="openNews === n.key ? 'border-ns-violet/50 md:col-span-2' : 'border-ns-mist hover:border-ns-violet/35'"
                         :style="{ '--d': `${Math.min(i * 25, 100)}ms` }">
                    <button type="button" :id="`news-btn-${i}`" :aria-expanded="openNews === n.key" :aria-controls="`news-${i}`" @click="toggleNews(n.key)"
                            class="flex w-full flex-1 items-stretch gap-3.5 p-3.5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ns-violet">
                        <span class="relative h-24 w-24 shrink-0 overflow-hidden rounded-xl bg-ns-mist sm:h-28 sm:w-28">
                            <img :src="n.img" :style="{ objectPosition: n.focus }" alt="" aria-hidden="true" loading="lazy" @error="imgFallback"
                                 class="h-full w-full object-cover" />
                            <span v-if="n.hasGraphic" class="absolute bottom-1.5 right-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-black/60 text-white" aria-hidden="true">
                                <Maximize2 class="h-3 w-3" />
                            </span>
                        </span>
                        <span class="flex min-w-0 flex-1 flex-col justify-between py-0.5">
                            <span>
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide', tagTone(n.tag)]">{{ n.tag }}</span>
                                    <span v-if="n.date" class="text-[11px] text-slate-500">{{ n.date }}</span>
                                </span>
                                <span class="mt-1.5 line-clamp-3 block text-sm font-bold leading-snug text-ns-ink sm:text-base">{{ n.title }}</span>
                            </span>
                            <span class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-ns-violet">
                                {{ openNews === n.key ? 'Collapse' : 'Read story' }}
                                <ChevronDown class="h-3.5 w-3.5 transition-transform duration-200 motion-reduce:transition-none" :class="openNews === n.key ? 'rotate-180' : ''" aria-hidden="true" />
                            </span>
                        </span>
                    </button>

                    <div :id="`news-${i}`" role="region" :aria-labelledby="`news-btn-${i}`"
                         class="grid transition-[grid-template-rows] duration-200 motion-reduce:transition-none"
                         :class="openNews === n.key ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                         :inert="openNews === n.key ? undefined : ''">
                        <div class="overflow-hidden">
                            <div class="border-t border-ns-mist px-4 pb-4 pt-3.5">
                                <p class="text-sm leading-relaxed text-slate-600">{{ n.body }}</p>
                                <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2">
                                    <p v-if="n.source" class="text-xs text-slate-500">Source: {{ n.source }}</p>
                                    <button v-if="n.hasGraphic" type="button" @click="viewer = n"
                                            class="inline-flex items-center gap-1.5 rounded-xl bg-ns-mist px-3 py-1.5 text-xs font-bold text-ns-violet transition hover:bg-ns-violet/15 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                                        <Maximize2 class="h-3.5 w-3.5" aria-hidden="true" /> View graphic
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Cross-link to the Guide -->
            <Link :href="route('guide.index')"
                  class="group flex items-center gap-3 rounded-2xl border border-ns-mist bg-white p-4 shadow-card transition hover:border-ns-violet/40 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ns-mist text-ns-violet">
                    <ListChecks class="h-5 w-5" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-ns-ink">Need help requesting a document?</span>
                    <span class="block text-xs text-slate-500">Read the step-by-step guide and requirement checklist.</span>
                </span>
                <ArrowRight class="h-4 w-4 shrink-0 text-ns-violet transition group-hover:translate-x-0.5" aria-hidden="true" />
            </Link>
        </div>

        <!-- Full-graphic viewer -->
        <Teleport to="body">
            <div v-if="viewer" class="fixed inset-0 z-[70] flex flex-col items-center justify-center bg-black/90 p-4"
                 role="dialog" aria-modal="true" :aria-label="viewer.title" @click.self="viewer = null">
                <button ref="closeBtn" type="button" aria-label="Close" @click="viewer = null"
                        class="absolute right-3 top-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/30 transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
                <img :src="viewer.img" :alt="viewer.title" class="max-h-[78vh] max-w-full rounded-2xl object-contain shadow-2xl" />
                <p class="mt-3 max-w-md text-center text-sm text-white/80">{{ viewer.title }}<template v-if="viewer.source"> · {{ viewer.source }}</template></p>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>

<style scoped>
/* Cards fade and rise in one after another when the page opens */
.news-in { animation: news-in 0.18s ease-out both; animation-delay: var(--d, 0ms); }
@keyframes news-in {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}
@media (prefers-reduced-motion: reduce) {
    .news-in { animation: none; }
}
</style>
