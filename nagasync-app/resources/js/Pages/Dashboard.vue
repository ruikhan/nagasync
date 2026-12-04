<script setup>
import CreateUserModal from '@/Components/CreateUserModal.vue';
import MetricCard from '@/Components/MetricCard.vue';
import { iconFor } from '@/icons';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, BadgeCheck, CalendarDays, ChevronLeft, ChevronRight, FileText, Info, Landmark, ListChecks, MapPin, Newspaper, Store, UserPlus, Users } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    hero: { type: Object, default: () => ({ title: '', subtitle: '', cta: null }) },
    metrics: { type: Array, default: () => [] },
    // Still sent by DashboardController but no longer shown (Progress and weekly chart were removed).
    // Declared so Inertia does not pass them down as stray attributes.
    gauges: { type: Array, default: () => [] },
    week: { type: Array, default: () => [] },
    rangeLabel: String,
    activityLabel: String,
    // Things the resident should act on: [{ key, title, detail?, href, cta?, tone: 'warn' | 'ok' | 'info' }]
    attention: { type: Array, default: () => [] },
    openPolls: { type: Array, default: () => [] },
    canVote: { type: Boolean, default: false },
    system: { type: Array, default: null },
    adminUserForm: { type: Object, default: null },
    // Same items as the Guide page: { title, date?, tag?, image? }. The panel is hidden when empty.
    news: { type: Array, default: () => [] },
});

// ---- Role + services ----------------------------------------------------------------------
// Visibility is cosmetic; the route middleware is the real access control (see routes/web.php)
const allServices = [
    { title: 'Request Documents', sub: 'Request and track', href: route('services.index', {}, false), icon: 'file', primary: true, roles: ['citizen', 'barangay_staff', 'admin'] },
    { title: 'Assistance & Aid', sub: 'Education & AICS', href: route('assistance.index', {}, false), icon: 'check', roles: ['citizen', 'admin'] },
    { title: 'Sectoral IDs', sub: 'Senior, PWD, Solo Parent', href: route('sectoral.index', {}, false), icon: 'users', roles: ['citizen', 'admin'] },
    { title: 'Payments', sub: 'Pay municipal fees', href: route('payments.index', {}, false), icon: 'wallet', roles: ['barangay_staff', 'admin'] },
    { title: 'Emergency', sub: 'Hold to send an alert', href: route('emergency.index', {}, false), icon: 'siren', roles: ['barangay_staff', 'admin'] },
    { title: 'Market Prices', sub: 'Today\'s prices', href: route('market.index', {}, false), icon: 'store', roles: ['citizen', 'admin'] },
    { title: 'Community Polls', sub: 'Have your say', href: route('polls.index', {}, false), icon: 'vote', roles: ['citizen', 'admin'] },
    { title: 'Explore Market', sub: 'Local businesses', href: route('explore.index', {}, false), icon: 'compass', roles: ['citizen', 'barangay_staff', 'admin'] },
    { title: 'Document Queues', sub: 'Review incoming requests', href: route('staff.documents.index', {}, false), icon: 'list', roles: ['barangay_staff', 'admin'] },
    { title: 'DRRMO Relief', sub: 'Damage tagging & QR aid', href: route('relief.index', {}, false), icon: 'siren', roles: ['barangay_staff', 'mdrrmo', 'admin'] },
];

const ROLE_LABELS = {
    citizen: 'Citizen', barangay_staff: 'Barangay Staff', city_staff: 'City Hall Staff',
    treasury: 'Treasury Office', mdrrmo: 'MDRRMO Responder', admin: 'Administrator',
};

const role = computed(() => usePage().props.auth.user?.role);
const roleLabel = computed(() => ROLE_LABELS[role.value] ?? 'Account');
const services = computed(() => allServices.filter((s) => s.roles.includes(role.value)));

// Mobile citizen view: the hub shows only Request Documents, Guide and News.
// Other roles, and tablet/desktop, keep the full list above.
const guideService = { title: 'Guide', sub: 'News and how-to', href: route('guide.index', {}, false), icon: 'clipboard' };
const newsService = { title: 'News', sub: 'City updates', href: route('news.index', {}, false), icon: 'newspaper' };
const isCitizen = computed(() => role.value === 'citizen');
const isAdmin = computed(() => role.value === 'admin');
const isVerified = computed(() => usePage().props.auth.resident_verified !== false);
const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const createUserOpen = ref(false);
const createdUser = ref(null);
const bannerDismissed = ref(false);
watch([flashSuccess, createdUser], () => { bannerDismissed.value = false; });
const secondaryServices = computed(() => services.value.filter((s) => s.title !== 'Request Documents'));
const mobileServices = computed(() => (isCitizen.value
    ? [allServices.find((s) => s.title === 'Request Documents'), guideService, newsService].filter(Boolean)
    : services.value));
const canSeePolls = computed(() => ['citizen', 'admin'].includes(role.value));

// The controller sends the same cards to everyone. Drop the ones that link to a module this role
// cannot open (they would 403): path prefix -> roles allowed. Keep in sync with routes/web.php.
const MODULE_ROLES = {
    '/payments': ['barangay_staff', 'admin'],
    '/emergency': ['barangay_staff', 'admin'],
    '/polls': ['citizen', 'admin'],
    '/market': ['citizen', 'admin'],
    '/documents': ['citizen', 'barangay_staff', 'admin'],
    '/assistance': ['citizen', 'admin'],
    '/sectoral-id': ['citizen', 'admin'],
};
const canOpen = (href) => {
    let path = '';
    try { path = new URL(href ?? '', window.location.origin).pathname; } catch { return true; }
    const hit = Object.entries(MODULE_ROLES).find(([prefix]) => path.startsWith(prefix));
    return !hit || hit[1].includes(role.value);
};
const visibleMetrics = computed(() => props.metrics.filter((m) => canOpen(m.href)));

// ---- Needs your attention -----------------------------------------------------------------
// Server items (requests sent back, documents ready to claim) first, then any poll open for a vote.
const ATTENTION_STYLE = {
    warn: { bar: 'border-l-ns-coral', chip: 'bg-ns-coral/15 text-ns-coral', icon: AlertTriangle },
    ok: { bar: 'border-l-ns-teal', chip: 'bg-ns-teal/25 text-ns-ink', icon: BadgeCheck },
    info: { bar: 'border-l-ns-violet', chip: 'bg-ns-violet/15 text-ns-violet', icon: Info },
};
const attentionStyle = (a) => ATTENTION_STYLE[a.tone] ?? ATTENTION_STYLE.info;

const attentionItems = computed(() => {
    const polls = canSeePolls.value
        ? props.openPolls.slice(0, 3).map((p) => ({
            key: `poll-${p.id}`,
            tone: 'info',
            title: p.title,
            detail: props.canVote
                ? `Poll closes ${p.closes_at}`
                : `Poll closes ${p.closes_at}. Your barangay must verify you as a resident before you can vote.`,
            href: route('polls.index', {}, false),
            cta: props.canVote ? 'Vote' : 'View',
        }))
        : [];
    return [...props.attention, ...polls].filter((a) => canOpen(a.href));
});

// ---- Header + news ------------------------------------------------------------------------
// Photos live in public/images/naga/. The header photo follows the role, so each office feels like its own space.
const ROLE_PHOTOS = {
    citizen: '/images/naga/plaza-monument.webp',
    barangay_staff: '/images/naga/city-hall.webp',
    city_staff: '/images/naga/city-hall.webp',
    treasury: '/images/naga/city-hall.webp',
    mdrrmo: '/images/naga/rotonda.webp',
    admin: '/images/naga/porta-mariae.webp',
};
const heroPhoto = computed(() => ROLE_PHOTOS[role.value] ?? '/images/naga/porta-mariae.webp');
const today = new Date().toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric' });

// Latest news panel: the three newest stories, each with a thumbnail
const NEWS_FALLBACKS = ['/images/naga/plaza-monument.webp', '/images/naga/city-hall.webp', '/images/naga/rotonda.webp'];
const latestNews = computed(() => props.news.slice(0, 3).map((n, i) => ({
    ...n,
    img: n.image ?? NEWS_FALLBACKS[i % NEWS_FALLBACKS.length],
    focus: n.focus ?? 'center',
})));
const NEWS_TAGS = { 'City news': 'bg-ns-orange text-ns-ink', Economy: 'bg-ns-teal text-ns-ink', Technology: 'bg-ns-violet text-white', Explainer: 'bg-ns-mist text-ns-navy' };
const newsTag = (t) => NEWS_TAGS[t] ?? 'bg-ns-navy text-white';

const panel = 'ns-glass-card rounded-[1.5rem]';
const focusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet';

const SERVICE_TINTS = {
    check: 'bg-gradient-to-br from-emerald-500/15 to-teal-500/20 text-emerald-700 ring-1 ring-emerald-500/20',
    users: 'bg-gradient-to-br from-indigo-500/15 to-violet-500/20 text-indigo-700 ring-1 ring-indigo-500/20',
    wallet: 'bg-gradient-to-br from-amber-500/15 to-orange-500/20 text-amber-700 ring-1 ring-amber-500/20',
    siren: 'bg-gradient-to-br from-rose-500/15 to-red-500/20 text-rose-700 ring-1 ring-rose-500/20',
    store: 'bg-gradient-to-br from-sky-500/15 to-blue-500/20 text-sky-700 ring-1 ring-sky-500/20',
    vote: 'bg-gradient-to-br from-purple-500/15 to-fuchsia-500/20 text-purple-700 ring-1 ring-purple-500/20',
    compass: 'bg-gradient-to-br from-cyan-500/15 to-teal-500/20 text-cyan-700 ring-1 ring-cyan-500/20',
    list: 'bg-gradient-to-br from-slate-500/15 to-slate-600/20 text-slate-700 ring-1 ring-slate-500/20',
};
const serviceTint = (icon) => SERVICE_TINTS[icon] ?? 'bg-ns-mist/70 text-ns-navy ring-1 ring-ns-navy/10';

const activeCitizenCategory = ref('all');
const CITIZEN_CATEGORIES = [
    { key: 'all', label: 'All' },
    { key: 'welfare', label: 'IDs & Aid' },
    { key: 'community', label: 'Community' },
];

const CITIZEN_CARD_IMAGES = {
    '/sectoral': '/images/services/sectoral-id.jpg',
    '/assistance': '/images/services/assistance-aid.jpg',
    '/market': '/images/services/market-prices.jpg',
    '/polls': '/images/naga/plaza-monument.webp',
    '/explore': '/images/services/explore-market.jpg',
};

const citizenCategorySections = computed(() => {
    const withImage = (fragment) => {
        const svc = secondaryServices.value.find((s) => s.href.includes(fragment));
        return svc ? { ...svc, image: CITIZEN_CARD_IMAGES[fragment] ?? null } : null;
    };

    const sections = [
        {
            key: 'welfare',
            title: 'Identity & Social Aid',
            items: [withImage('/sectoral'), withImage('/assistance')].filter(Boolean),
        },
        {
            key: 'community',
            title: 'City & Community',
            items: [withImage('/market'), withImage('/polls'), withImage('/explore')].filter(Boolean),
        },
    ].filter((sec) => sec.items.length > 0);

    if (activeCitizenCategory.value === 'all') {
        return sections;
    }
    return sections.filter((sec) => sec.key === activeCitizenCategory.value);
});

// ---- Citizen Sliding Services Spotlight Carousel ----
const carouselSlides = computed(() => [
    {
        key: 'documents',
        badge: 'Document Desks',
        title: 'Request Documents',
        sub: 'Barangay & City Hall clearances, permits, and certificates online.',
        cta: 'Request a document',
        href: route('services.index', {}, false),
        image: '/images/services/request-document.jpg',
        icon: 'file',
    },
    ...secondaryServices.value.map((s) => {
        const fragment = Object.keys(CITIZEN_CARD_IMAGES).find((k) => s.href.includes(k));
        return {
            key: s.href,
            badge: 'Featured Service',
            title: s.title,
            sub: s.sub,
            cta: `Open ${s.title}`,
            href: s.href,
            image: (fragment && CITIZEN_CARD_IMAGES[fragment]) || '/images/naga/porta-mariae.webp',
            icon: s.icon,
        };
    }),
]);

const activeSlide = ref(0);
let carouselTimer = null;
let touchStartX = 0;

const goToSlide = (idx) => {
    const total = carouselSlides.value.length;
    if (!total) return;
    activeSlide.value = ((idx % total) + total) % total;
};
const nextSlide = () => goToSlide(activeSlide.value + 1);
const prevSlide = () => goToSlide(activeSlide.value - 1);

const startCarousel = () => {
    stopCarousel();
    if (typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    carouselTimer = setInterval(() => {
        if (isCitizen.value) nextSlide();
    }, 4500);
};
const stopCarousel = () => {
    if (carouselTimer) {
        clearInterval(carouselTimer);
        carouselTimer = null;
    }
};

const onTouchStart = (e) => {
    stopCarousel();
    touchStartX = e.changedTouches?.[0]?.clientX ?? 0;
};
const onTouchEnd = (e) => {
    const dx = (e.changedTouches?.[0]?.clientX ?? 0) - touchStartX;
    if (dx > 40) prevSlide();
    else if (dx < -40) nextSlide();
    startCarousel();
};

onMounted(startCarousel);
onBeforeUnmount(stopCarousel);
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout grid>
        <template #header>Dashboard</template>

        <!-- Main column: what to do first, then the numbers -->
        <div class="col-span-12 flex flex-col gap-5 pb-24 md:pb-4 lg:col-span-8">
            <!-- 1. Where you stand. Tablet / desktop: the city photo header (macOS glass depth) -->
            <section class="relative isolate hidden overflow-hidden rounded-[1.75rem] bg-ns-navy p-6 text-white shadow-[0_20px_50px_rgba(11,26,75,0.22)] ring-1 ring-white/20 md:block lg:p-8" aria-label="Welcome">
                <img :src="heroPhoto" alt="" aria-hidden="true" fetchpriority="high"
                     class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
                <div class="absolute inset-0 -z-10 bg-gradient-to-r from-ns-navy/95 via-ns-navy/80 to-ns-navy/30" aria-hidden="true"></div>
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ns-navy/75 via-transparent to-transparent" aria-hidden="true"></div>

                <div class="relative flex items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 backdrop-blur-md ring-1 ring-white/30 shadow-sm">
                        <Landmark class="h-6 w-6 text-ns-orange" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold uppercase tracking-widest">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/15 px-3 py-1 text-white/95 backdrop-blur-md">
                                <MapPin class="h-3 w-3 text-ns-orange" aria-hidden="true" /> {{ roleLabel }} · City of Naga
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-black/20 px-2.5 py-1 text-white/85 backdrop-blur-md">
                                <CalendarDays class="h-3 w-3" aria-hidden="true" /> {{ today }}
                            </span>
                        </div>
                        <h2 class="mt-3 text-2xl font-extrabold tracking-tight leading-tight lg:text-3xl">{{ hero.title }}</h2>
                        <p class="mt-1 max-w-xl text-base text-white/85">{{ hero.subtitle }}</p>
                        <div class="mt-5 flex flex-wrap items-center gap-3">
                            <Link v-if="hero.cta" :href="hero.cta.href"
                                  class="inline-flex h-11 items-center gap-2 rounded-2xl bg-ns-orange px-5 text-sm font-bold text-ns-ink shadow-lg transition-all duration-200 hover:-translate-y-0.5 hover:brightness-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                {{ hero.cta.label }} <ArrowRight class="h-4 w-4" aria-hidden="true" />
                            </Link>
                            <Link v-if="isCitizen" :href="route('documents.index')"
                                  class="inline-flex h-11 items-center rounded-2xl border border-white/30 bg-white/15 px-4 text-sm font-semibold text-white backdrop-blur-md transition-all duration-200 hover:bg-white/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                Track my requests
                            </Link>
                            <button v-if="isAdmin && adminUserForm" type="button" @click="createUserOpen = true"
                                    class="inline-flex h-11 items-center gap-2 rounded-2xl border border-white/30 bg-white/15 px-4 text-sm font-semibold text-white backdrop-blur-md transition-all duration-200 hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                <UserPlus class="h-4 w-4" aria-hidden="true" /> Create account
                            </button>
                            <Link v-if="isAdmin" :href="route('admin.users.index')"
                                  class="inline-flex h-11 items-center gap-2 rounded-2xl border border-white/30 bg-white/10 px-4 text-sm font-semibold text-white backdrop-blur-md transition-all duration-200 hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                <Users class="h-4 w-4" aria-hidden="true" /> Staff &amp; accounts
                            </Link>
                        </div>
                    </div>
                </div>
                <div class="absolute inset-x-0 bottom-0 flex h-1" aria-hidden="true">
                    <span class="flex-1 bg-ns-orange"></span><span class="flex-1 bg-ns-teal"></span><span class="flex-1 bg-ns-violet"></span>
                </div>
            </section>

<!-- Phone (Citizen): Sliding Services Spotlight Carousel -->
<section v-if="isCitizen && carouselSlides.length"
class="ns-glass-card ns-enter relative overflow-hidden rounded-[1.55rem] md:hidden !border-2 !border-indigo-400/40 !bg-none !bg-indigo-950"
        aria-label="Featured services carousel"
        @touchstart.passive="onTouchStart"
        @touchend.passive="onTouchEnd">
    <div class="flex items-center justify-between gap-2 px-4 pt-3.5">
        <p class="inline-flex items-center gap-1.5 rounded-full bg-white/90 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-ns-violet shadow-sm">
            <CalendarDays class="h-3.5 w-3.5 shrink-0 text-ns-orange" aria-hidden="true" />
            <span>{{ today }}</span>
        </p>
        <div class="flex items-center gap-1.5">
            <button type="button" @click="prevSlide(); startCarousel()" aria-label="Previous service"
                    class="flex h-7 w-7 items-center justify-center rounded-full bg-white/90 text-ns-ink shadow-sm ring-1 ring-black/5 transition active:scale-90">
                <ChevronLeft class="h-4 w-4" aria-hidden="true" />
            </button>
            <button type="button" @click="nextSlide(); startCarousel()" aria-label="Next service"
                    class="flex h-7 w-7 items-center justify-center rounded-full bg-white/90 text-ns-ink shadow-sm ring-1 ring-black/5 transition active:scale-90">
                <ChevronRight class="h-4 w-4" aria-hidden="true" />
            </button>
        </div>
    </div>

    <!-- Sliding Track -->
    <div class="mt-2.5 overflow-hidden">
        <div class="flex transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
             :style="{ transform: `translateX(-${activeSlide * 100}%)` }">
            <div v-for="slide in carouselSlides" :key="slide.key" class="w-full shrink-0 px-4 pb-3.5">
                <div class="relative flex h-64 flex-col justify-end overflow-hidden rounded-[1.25rem] border border-white/20 bg-slate-950 shadow-lg shadow-violet-950/30">
                    <!-- Background image -->
                    <img :src="slide.image" alt="" aria-hidden="true"
                         class="absolute inset-0 h-full w-full object-cover object-center" />

                    <!-- Dark gradient for text readability -->
                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-slate-950/95 via-slate-950/70 to-slate-950/30" aria-hidden="true"></div>

                    <!-- Content -->
                    <div class="relative z-10 p-4 pb-5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-ns-navy">
                                <component :is="iconFor(slide.icon)" class="h-3 w-3 text-ns-orange" aria-hidden="true" />
                                {{ slide.badge }}
                            </span>
                            <span v-if="slide.tag"
                                  class="rounded-full bg-ns-navy px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-white">
                                {{ slide.tag }}
                            </span>
                        </div>

                        <h2 class="mt-2.5 text-xl font-extrabold leading-tight tracking-tight text-white">{{ slide.title }}</h2>
                        <p class="mt-1.5 line-clamp-2 text-xs leading-snug text-white/80">{{ slide.sub }}</p>

                        <Link :href="slide.href"
                              class="mt-3 inline-flex items-center justify-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-4 py-2.5 text-xs font-bold text-white backdrop-blur-md transition active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            {{ slide.cta }} <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <!-- Tri-color strip -->
                    <div class="absolute inset-x-0 bottom-0 flex h-1" aria-hidden="true">
                        <span class="flex-1 bg-ns-orange"></span>
                        <span class="flex-1 bg-cyan-400"></span>
                        <span class="flex-1 bg-indigo-500"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pagination Dots -->
    <div class="flex items-center justify-center gap-1.5 pb-3.5" role="tablist" aria-label="Service slides">
        <button v-for="(slide, idx) in carouselSlides" :key="slide.key"
                type="button"
                role="tab"
                :aria-selected="activeSlide === idx"
                :aria-label="`Go to ${slide.title}`"
                @click="goToSlide(idx); startCarousel()"
                class="h-1.5 rounded-full transition-all duration-300"
                :class="activeSlide === idx ? 'w-6 bg-white' : 'w-1.5 bg-white/50 hover:bg-white/80'" />
    </div>
</section>

            <!-- Phone (Non-citizen): glassmorphic status & next-step card -->
            <section v-else-if="hero.subtitle || hero.cta"
                     class="ns-glass-card ns-enter relative overflow-hidden rounded-[1.5rem] p-4 text-ns-ink md:hidden"
                     aria-label="Next step">
                <div class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="inline-flex items-center gap-1.5 rounded-full bg-ns-violet/10 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-ns-violet">
                            <CalendarDays class="h-3.5 w-3.5 shrink-0 text-ns-orange" aria-hidden="true" />
                            <span>{{ today }}</span>
                        </p>
                        <span class="text-[11px] font-semibold text-slate-400">NagaSync</span>
                    </div>
                    <h2 v-if="hero.subtitle" class="text-[15px] font-bold leading-snug text-ns-ink">{{ hero.subtitle }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link v-if="hero.cta" :href="hero.cta.href"
                              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-2xl bg-gradient-to-r from-ns-navy to-indigo-900 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            {{ hero.cta.label }} <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                        <button v-if="isAdmin && adminUserForm" type="button" @click="createUserOpen = true"
                                class="inline-flex shrink-0 items-center gap-1 rounded-2xl border border-ns-mist bg-white px-3.5 py-2.5 text-xs font-bold text-ns-ink transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            <UserPlus class="h-3.5 w-3.5" aria-hidden="true" /> Create
                        </button>
                    </div>
                </div>
            </section>

            <!-- Admin account creation feedback -->
            <div v-if="isAdmin && !bannerDismissed && (flashSuccess || createdUser)" role="status"
                 class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                <span class="flex items-center gap-2.5 font-semibold">
                    <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                    {{ flashSuccess || `Account created for ${createdUser.name} (${createdUser.role}).` }}
                </span>
                <button type="button" @click="bannerDismissed = true; createdUser = null" class="text-xs font-bold underline">Dismiss</button>
            </div>

            <!-- Citizen Bento Hub (macOS Bento Glassmorphism) -->
            <section v-if="isCitizen" aria-label="Quick hub" class="space-y-3.5">
                <div class="grid min-h-[224px] grid-cols-2 grid-rows-2 gap-3 sm:min-h-[256px] sm:gap-4">
                    <!-- Left tall card: Request Documents -->
                    <Link :href="route('services.index', {}, false)"
                          class="group relative row-span-2 flex flex-col justify-between overflow-hidden rounded-[1.6rem] bg-[linear-gradient(155deg,#1260e0_0%,#0a45ad_60%,#072f78_100%)] p-4 text-white shadow-[0_14px_34px_rgba(10,69,173,0.28)] ring-1 ring-inset ring-white/25 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-[0_18px_40px_rgba(10,69,173,0.35)] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 motion-reduce:transition-none sm:p-5">
                        <FileText class="pointer-events-none absolute -bottom-4 -right-4 h-28 w-28 text-white/10 transition-transform duration-300 group-hover:scale-110 motion-reduce:transition-none sm:h-32 sm:w-32" aria-hidden="true" />
                        <div class="relative flex items-center justify-between gap-2">
                            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-white/20 backdrop-blur-md ring-1 ring-white/30 shadow-sm sm:h-11 sm:w-11">
                                <FileText class="h-5 w-5 text-white" aria-hidden="true" />
                            </span>
                            <span class="hidden rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white/95 backdrop-blur-md sm:inline-block">
                                Services
                            </span>
                        </div>
                        <div class="relative mt-auto pt-4">
                            <h3 class="text-lg font-extrabold leading-tight tracking-tight sm:text-2xl">
                                Request<br />Documents
                            </h3>
                            <p class="mt-1 text-xs leading-snug text-white/85 sm:text-sm">Barangay &amp; City Hall clearances</p>
                            <span class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-white/20 px-3.5 py-1.5 text-[11px] font-bold text-white backdrop-blur-md ring-1 ring-white/25 transition group-hover:bg-white/30">
                                Apply now <ArrowRight class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                            </span>
                        </div>
                    </Link>

                    <!-- Top-right card: Latest News -->
                    <Link :href="route('news.index', {}, false)"
                          class="group relative flex flex-col justify-between overflow-hidden rounded-[1.6rem] bg-[linear-gradient(145deg,#932992_0%,#6e1b72_65%,#4d1152_100%)] p-4 text-white shadow-[0_12px_28px_rgba(110,27,114,0.24)] ring-1 ring-inset ring-white/25 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-[0_16px_34px_rgba(110,27,114,0.32)] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 motion-reduce:transition-none sm:p-5">
                        <Newspaper class="pointer-events-none absolute -bottom-3 -right-3 h-20 w-20 text-white/10 transition-transform duration-200 group-hover:scale-110 motion-reduce:transition-none" aria-hidden="true" />
                        <div class="relative flex items-center justify-between gap-2">
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-white/20 backdrop-blur-md ring-1 ring-white/30 shadow-sm">
                                <Newspaper class="h-4 w-4 text-white" aria-hidden="true" />
                            </span>
                            <ArrowRight class="h-4 w-4 text-white/75 transition-transform group-hover:translate-x-0.5 group-hover:text-white" aria-hidden="true" />
                        </div>
                        <div class="relative pt-2">
                            <h3 class="text-base font-extrabold leading-tight tracking-tight sm:text-lg">Latest News</h3>
                            <p class="mt-0.5 text-[11px] leading-snug text-white/85 sm:text-xs">City updates &amp; advisories</p>
                        </div>
                    </Link>

                    <!-- Bottom-right card: Guidelines -->
                    <Link :href="route('guide.index', {}, false)"
                          class="group relative flex flex-col justify-between overflow-hidden rounded-[1.6rem] bg-[linear-gradient(145deg,#78182e_0%,#560e1f_65%,#3b0915_100%)] p-4 text-white shadow-[0_12px_28px_rgba(86,14,31,0.24)] ring-1 ring-inset ring-white/25 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-[0_16px_34px_rgba(86,14,31,0.32)] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 motion-reduce:transition-none sm:p-5">
                        <ListChecks class="pointer-events-none absolute -bottom-3 -right-3 h-20 w-20 text-white/10 transition-transform duration-200 group-hover:scale-110 motion-reduce:transition-none" aria-hidden="true" />
                        <div class="relative flex items-center justify-between gap-2">
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-white/20 backdrop-blur-md ring-1 ring-white/30 shadow-sm">
                                <ListChecks class="h-4 w-4 text-white" aria-hidden="true" />
                            </span>
                            <ArrowRight class="h-4 w-4 text-white/75 transition-transform group-hover:translate-x-0.5 group-hover:text-white" aria-hidden="true" />
                        </div>
                        <div class="relative pt-2">
                            <h3 class="text-base font-extrabold leading-tight tracking-tight sm:text-lg">Guidelines</h3>
                            <p class="mt-0.5 text-[11px] leading-snug text-white/85 sm:text-xs">Steps &amp; requirements</p>
                        </div>
                    </Link>
                </div>

                <!-- Categorical & User-Centered Citizen Directory (macOS Segmented Control) -->
                <div class="space-y-4 pt-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div role="tablist" aria-label="Service categories"
                             class="inline-flex w-full rounded-2xl bg-slate-200/70 p-1 backdrop-blur-md ring-1 ring-black/[0.04] sm:w-auto">
                            <button
                                v-for="cat in CITIZEN_CATEGORIES"
                                :key="cat.key"
                                type="button"
                                role="tab"
                                :aria-selected="activeCitizenCategory === cat.key"
                                @click="activeCitizenCategory = cat.key"
                                class="flex-1 rounded-xl px-3 py-1.5 text-xs font-bold transition-all duration-200 sm:flex-initial sm:px-3.5"
                                :class="activeCitizenCategory === cat.key ? 'bg-white text-ns-ink shadow-sm' : 'text-slate-600 hover:text-ns-ink'"
                            >
                                {{ cat.label }}
                            </button>
                        </div>
                        <Link :href="route('services.index', {}, false)"
                              class="hidden items-center gap-1 text-xs font-bold text-ns-violet hover:underline sm:inline-flex">
                            All services <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <div v-for="sec in citizenCategorySections" :key="sec.key" class="space-y-2">
                        <div class="flex items-center justify-between px-1">
                            <h4 class="ns-section-title text-[11px] font-bold uppercase tracking-widest">{{ sec.title }}</h4>
                            <span class="ns-count-pill rounded-full px-2.5 py-0.5 text-[10px] font-bold">
                                {{ sec.items.length }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <Link v-for="s in sec.items" :key="s.href" :href="s.href"
                                  :class="['ns-glass-btn ns-enter group flex flex-col overflow-hidden rounded-[1.45rem] text-left', focusRing]">
                                <div class="relative h-24 w-full overflow-hidden bg-slate-100 sm:h-28">
                                    <img v-if="s.image" :src="s.image" alt="" aria-hidden="true"
                                         class="h-full w-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none" />
                                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/25 via-transparent to-black/10" aria-hidden="true"></div>
                                    <span class="absolute left-2.5 top-2.5 flex h-8 w-8 items-center justify-center rounded-xl bg-white/85 text-ns-navy shadow-sm backdrop-blur-md ring-1 ring-white/80 transition-transform duration-200 group-hover:scale-105">
                                        <component :is="iconFor(s.icon)" class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <span class="absolute right-2.5 top-2.5 flex h-6 w-6 items-center justify-center rounded-full bg-slate-950/40 text-white backdrop-blur-md ring-1 ring-white/30 transition duration-200 group-hover:bg-ns-navy">
                                        <ArrowRight class="h-3.5 w-3.5 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                                    </span>
                                </div>
                                <div class="flex flex-1 flex-col justify-center bg-indigo-950/95 px-3.5 py-2.5 backdrop-blur-md">
                                    <span class="block text-[13px] font-extrabold leading-tight tracking-tight text-white">{{ s.title }}</span>
                                    <span class="mt-0.5 block text-[11px] font-medium leading-snug text-indigo-200">{{ s.sub }}</span>
                                </div>
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Needs your attention: only shown when there is something to do -->
            <section v-if="attentionItems.length" aria-label="Needs your attention">
                <h3 class="mb-2 flex items-center gap-2 text-base font-bold">
                    Needs your attention
                    <span class="rounded-full bg-ns-coral px-2 py-0.5 text-xs font-bold text-white">{{ attentionItems.length }}</span>
                </h3>
                <ul class="space-y-2">
                    <li v-for="a in attentionItems" :key="a.key">
                        <Link :href="a.href" :class="[panel, 'flex items-center gap-3 border-l-4 p-4 transition hover:shadow-md active:scale-[0.99]', attentionStyle(a).bar, focusRing]">
                            <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', attentionStyle(a).chip]">
                                <component :is="attentionStyle(a).icon" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-bold leading-snug">{{ a.title }}</span>
                                <span v-if="a.detail" class="mt-0.5 block text-xs text-slate-600">{{ a.detail }}</span>
                            </span>
                            <span class="shrink-0 text-sm font-semibold text-ns-violet">{{ a.cta ?? 'Open' }}</span>
                            <ChevronRight class="h-4 w-4 shrink-0 opacity-40" aria-hidden="true" />
                        </Link>
                    </li>
                </ul>
            </section>

            <!-- 3. Non-citizen fallback services grid -->
            <section v-if="!isCitizen && services.length" :class="[panel, 'p-4 md:p-5']" aria-label="Services">
                <div class="mb-3 flex items-baseline justify-between">
                    <h3 class="text-base font-bold">What would you like to do?</h3>
                    <span class="hidden text-xs text-slate-600 md:inline">{{ services.length }} services for you</span>
                    <Link :href="route('services.index')" class="text-sm font-semibold text-ns-violet md:hidden">See all ›</Link>
                </div>

                <!-- Mobile: icon tiles -->
                <div class="grid grid-cols-4 gap-2.5 md:hidden">
                    <button v-if="isAdmin && adminUserForm" type="button" @click="createUserOpen = true"
                            :class="['flex min-h-[5.5rem] flex-col items-center justify-center gap-2 rounded-2xl border border-ns-mist bg-ns-canvas/60 p-2.5 text-center transition hover:bg-ns-mist/60 active:scale-95', focusRing]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-ns-violet text-white shadow-sm">
                            <UserPlus class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="text-[11px] font-semibold leading-tight text-ns-ink">Create Account</span>
                    </button>
                    <Link v-if="isAdmin" :href="route('admin.users.index')"
                          :class="['flex min-h-[5.5rem] flex-col items-center justify-center gap-2 rounded-2xl border border-ns-mist bg-ns-canvas/60 p-2.5 text-center transition hover:bg-ns-mist/60 active:scale-95', focusRing]">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-ns-navy shadow-sm ring-1 ring-ns-mist">
                            <Users class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="text-[11px] font-semibold leading-tight text-ns-ink">Staff &amp; Accounts</span>
                    </Link>
                    <Link v-for="s in mobileServices" :key="s.href" :href="s.href"
                          :class="['flex min-h-[5.5rem] flex-col items-center justify-center gap-2 rounded-2xl border border-ns-mist bg-ns-canvas/60 p-2.5 text-center transition hover:bg-ns-mist/60 active:scale-95', focusRing]">
                        <span :class="['flex h-11 w-11 items-center justify-center rounded-xl shadow-sm', s.primary ? 'bg-ns-orange text-ns-ink' : 'bg-white text-ns-navy ring-1 ring-ns-mist']">
                            <component :is="iconFor(s.icon)" class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="text-[11px] font-semibold leading-tight text-ns-ink">{{ s.title }}</span>
                    </Link>
                </div>

                <!-- Tablet / desktop: rows -->
                <div class="hidden gap-3 md:grid md:grid-cols-2 xl:grid-cols-3">
                    <button v-if="isAdmin && adminUserForm" type="button" @click="createUserOpen = true"
                            :class="['group flex items-center gap-3 rounded-xl border border-ns-mist p-3 text-left transition hover:border-ns-violet/40 hover:shadow-md active:scale-[0.98]', focusRing]">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-ns-violet text-white">
                            <UserPlus class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">Create Account</span>
                            <span class="block truncate text-xs text-slate-600">Add staff, citizen or any role</span>
                        </span>
                        <ChevronRight class="h-4 w-4 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-80" aria-hidden="true" />
                    </button>
                    <Link v-if="isAdmin" :href="route('admin.users.index')"
                          :class="['group flex items-center gap-3 rounded-xl border border-ns-mist p-3 transition hover:border-ns-violet/40 hover:shadow-md active:scale-[0.98]', focusRing]">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-ns-mist text-ns-navy">
                            <Users class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">Staff &amp; Accounts</span>
                            <span class="block truncate text-xs text-slate-600">Operational staff directory</span>
                        </span>
                        <ChevronRight class="h-4 w-4 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-80" aria-hidden="true" />
                    </Link>
                    <Link v-for="s in services" :key="s.href" :href="s.href"
                          :class="['group flex items-center gap-3 rounded-xl border border-ns-mist p-3 transition hover:border-ns-violet/40 hover:shadow-md active:scale-[0.98]', focusRing]">
                        <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-lg', s.primary ? 'bg-ns-orange text-ns-ink' : 'bg-ns-mist text-ns-navy']">
                            <component :is="iconFor(s.icon)" class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">{{ s.title }}</span>
                            <span class="block truncate text-xs text-slate-600">{{ s.sub }}</span>
                        </span>
                        <ChevronRight class="h-4 w-4 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-80" aria-hidden="true" />
                    </Link>
                </div>
            </section>

            <!-- 4. At a glance: the numbers, under one heading -->
            <section v-if="visibleMetrics.length" aria-label="Key figures">
                <h3 class="ns-section-title mb-2.5 px-1 text-base font-extrabold">At a glance</h3>
                <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <MetricCard v-for="m in visibleMetrics" :key="m.label" :metric="m" />
                </div>
            </section>
        </div>

        <!-- Side column: city information -->
        <aside class="col-span-12 space-y-6 lg:col-span-4">
            <!-- Latest news -->
            <section v-if="latestNews.length" :class="[panel, 'overflow-hidden']" aria-label="Latest news">
                <div class="flex items-center justify-between gap-2 px-5 pb-2 pt-4">
                    <h3 class="flex items-center gap-2 text-base font-bold">
                        <Newspaper class="h-4 w-4 text-ns-violet" aria-hidden="true" /> Latest news
                    </h3>
                    <Link :href="route('news.index')" class="text-sm font-semibold text-ns-violet hover:underline">See all ›</Link>
                </div>
                <ul class="divide-y divide-ns-mist">
                    <li v-for="n in latestNews" :key="n.title">
                        <Link :href="route('news.index')"
                              :class="['group flex items-center gap-3 px-5 py-3 transition hover:bg-ns-mist/50 focus-visible:ring-inset', focusRing]">
                            <span class="h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-ns-mist">
                                <img :src="n.img" :style="{ objectPosition: n.focus }" alt="" aria-hidden="true" loading="lazy"
                                     class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 motion-reduce:transition-none" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide', newsTag(n.tag)]">{{ n.tag ?? 'Update' }}</span>
                                    <span v-if="n.date" class="text-xs text-slate-600">{{ n.date }}</span>
                                </span>
                                <span class="mt-1 line-clamp-2 block text-sm font-semibold leading-snug">{{ n.title }}</span>
                            </span>
                            <ChevronRight class="h-4 w-4 shrink-0 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-80" aria-hidden="true" />
                        </Link>
                    </li>
                </ul>
            </section>

            <!-- City spotlight: desktop only, so phones do not scroll past a photo to reach the footer -->
            <section :class="[panel, 'hidden overflow-hidden lg:block']" aria-label="Around Naga">
                <div class="relative isolate h-36">
                    <img src="/images/naga/plaza-monument.webp" alt="Naga plaza monument lit up at night" loading="lazy"
                         class="absolute inset-0 -z-10 h-full w-full object-cover" />
                    <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ns-navy/90 via-ns-navy/20 to-transparent" aria-hidden="true"></div>
                    <div class="absolute inset-x-0 bottom-0 p-4 text-white">
                        <p class="text-xs font-semibold uppercase tracking-widest text-ns-orange">Around Naga</p>
                        <h3 class="text-base font-bold leading-tight">Pilgrim City, lit up at night</h3>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3 p-4">
                    <p class="text-sm text-slate-600">Support your neighbors and browse local shops.</p>
                    <Link :href="route('explore.index')"
                          :class="['inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-ns-navy px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-ns-ink active:scale-95', focusRing]">
                        <Store class="h-4 w-4" aria-hidden="true" /> Explore
                    </Link>
                </div>
            </section>

            <section v-if="system" :class="[panel, 'p-5']" aria-label="System status">
                <h3 class="mb-3 text-base font-bold">System status</h3>
                <ul class="divide-y text-sm">
                    <li v-for="s in system" :key="s.label" class="flex items-center justify-between gap-2 py-2">
                        <span class="flex items-center gap-2">
                            <span :class="['h-2.5 w-2.5 rounded-full', s.ok ? 'bg-emerald-500' : 'bg-ns-coral']" aria-hidden="true"></span>
                            {{ s.label }}
                        </span>
                        <span class="text-xs text-slate-600">{{ s.ok ? s.detail : 'Check: ' + s.detail }}</span>
                    </li>
                </ul>
            </section>
        </aside>

        <CreateUserModal v-if="isAdmin && adminUserForm" :open="createUserOpen" :data="adminUserForm"
                         @close="createUserOpen = false" @created="(u) => (createdUser = u)" />
    </AuthenticatedLayout>
</template>