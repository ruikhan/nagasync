<script setup>
import CreateUserModal from '@/Components/CreateUserModal.vue';
import MetricCard from '@/Components/MetricCard.vue';
import { iconFor } from '@/icons';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, BadgeCheck, Bell, CalendarDays, CheckCircle2, ChevronLeft, ChevronRight, Clock, FileText, Info, Landmark, ListChecks, MapPin, Newspaper, ShieldCheck, Sparkles, Star, Store, UserPlus, Users, X } from 'lucide-vue-next';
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
const isAdminOrTreasury = computed(() => ['admin', 'treasury', 'city_staff', 'barangay_staff'].includes(role.value));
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

const panel = 'mac-window rounded-[1.6rem]';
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

const CITIZEN_CARD_IMAGES = {
    '/sectoral': '/images/services/sectoral-id.jpg',
    '/assistance': '/images/services/assistance-aid.jpg',
    '/market': '/images/services/market-prices.jpg',
    '/polls': '/images/naga/plaza-monument.webp',
    '/explore': '/images/services/explore-market.jpg',
};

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

// ---- Citizen Editorial Plum Dashboard (matches reference layout) ----
const citizenTab = ref('services'); // 'services' | 'progress'
const activeFilter = ref('all'); // 'all' | 'documents' | 'aid' | 'community' | 'info'
const notifOpen = ref(false);

const citizenCards = computed(() => [
    {
        key: 'documents',
        cat: 'documents',
        badge: 'Document Desks',
        tag: isVerified.value ? 'Active' : 'Verify ID',
        title: 'Request Documents',
        sub: 'Barangay & City Hall clearances',
        meta: ['Online', '1-Tap Ready', 'Naga City'],
        href: route('services.index', {}, false),
        image: '/images/services/request-document.jpg',
        icon: 'file',
    },
    {
        key: 'assistance',
        cat: 'aid',
        badge: 'Social Welfare',
        tag: 'Open',
        title: 'Assistance & Aid',
        sub: 'Educational grants & AICS crisis aid',
        meta: ['Eligibility Check', 'Verified', 'CSWDO'],
        href: route('assistance.index', {}, false),
        image: '/images/services/assistance-aid.jpg',
        icon: 'check',
    },
    {
        key: 'sectoral',
        cat: 'aid',
        badge: 'Digital Registry',
        tag: 'Digital ID',
        title: 'Sectoral IDs',
        sub: 'Senior, PWD & Solo Parent IDs',
        meta: ['QR Ready', 'Barangay', 'Official'],
        href: route('sectoral.index', {}, false),
        image: '/images/services/sectoral-id.jpg',
        icon: 'users',
    },
    {
        key: 'market',
        cat: 'community',
        badge: 'Live Prices',
        tag: 'Today',
        title: 'Market Prices',
        sub: "Today's public market price watch",
        meta: ['Daily Sync', 'NCMP', 'Public'],
        href: route('market.index', {}, false),
        image: '/images/services/market-prices.jpg',
        icon: 'store',
    },
    {
        key: 'explore',
        cat: 'community',
        badge: 'Local Directory',
        tag: 'Explore',
        title: 'Explore Market',
        sub: 'Discover local Naga City shops',
        meta: ['Directory', 'Verified', 'Naga'],
        href: route('explore.index', {}, false),
        image: '/images/services/explore-market.jpg',
        icon: 'compass',
    },
    {
        key: 'news',
        cat: 'info',
        badge: 'City Updates',
        tag: 'Latest',
        title: 'Latest News',
        sub: 'Schedules, ordinances & advisories',
        meta: ['Updated', 'Official', 'City Hall'],
        href: route('news.index', {}, false),
        image: '/images/naga/plaza-monument.webp',
        icon: 'newspaper',
    },
    {
        key: 'guide',
        cat: 'info',
        badge: 'How-to Guide',
        tag: 'Guide',
        title: 'Guidelines',
        sub: 'Requirements, checklists & FAQs',
        meta: ['6 Steps', 'FAQs', 'Support'],
        href: route('guide.index', {}, false),
        image: '/images/naga/porta-mariae.webp',
        icon: 'clipboard',
    },
]);

const citizenFilterChips = computed(() => [
    { key: 'all', label: 'All Services', count: citizenCards.value.length },
    { key: 'documents', label: 'Documents', count: citizenCards.value.filter((c) => c.cat === 'documents').length },
    { key: 'aid', label: 'Aid & IDs', count: citizenCards.value.filter((c) => c.cat === 'aid').length },
    { key: 'community', label: 'Market', count: citizenCards.value.filter((c) => c.cat === 'community').length },
    { key: 'info', label: 'Info & Guide', count: citizenCards.value.filter((c) => c.cat === 'info').length },
]);

const filteredCitizenCards = computed(() => (activeFilter.value === 'all'
    ? citizenCards.value
    : citizenCards.value.filter((c) => c.cat === activeFilter.value)));

const activeSlide = ref(0);
let carouselTimer = null;
let touchStartX = 0;

const activeSlideIdx = computed(() => {
    const total = filteredCitizenCards.value.length;
    return total ? ((activeSlide.value % total) + total) % total : 0;
});
const heroSlide = computed(() => filteredCitizenCards.value[activeSlideIdx.value] ?? citizenCards.value[0]);
const bottomPreviewCard = computed(() => {
    const list = filteredCitizenCards.value;
    if (list.length > 1) return list[(activeSlideIdx.value + 1) % list.length];
    return citizenCards.value.find((c) => c.key === 'news') ?? citizenCards.value[0];
});
const desktopGridCards = computed(() => filteredCitizenCards.value.filter((c) => c.key !== heroSlide.value?.key).slice(0, 4));

watch(activeFilter, () => { activeSlide.value = 0; });

const goToSlide = (idx) => {
    const total = filteredCitizenCards.value.length;
    if (!total) return;
    activeSlide.value = ((idx % total) + total) % total;
};
const nextSlide = () => goToSlide(activeSlide.value + 1);
const prevSlide = () => goToSlide(activeSlide.value - 1);

const startCarousel = () => {
    stopCarousel();
    if (typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    carouselTimer = setInterval(() => {
        if (isCitizen.value && citizenTab.value === 'services' && filteredCitizenCards.value.length > 1) nextSlide();
    }, 5500);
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

        <!-- Citizen Mobile Bell button with live attention indicator -->
        <template v-if="isCitizen" #mobile-bell>
            <button type="button" aria-label="Notifications and updates" :aria-expanded="notifOpen"
                    @click="notifOpen = !notifOpen"
                    class="cz-circle-btn relative flex h-11 w-11 shrink-0 items-center justify-center rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                <Bell class="h-5 w-5" aria-hidden="true" />
                <span v-if="attentionItems.length || !isVerified"
                      class="absolute right-2.5 top-2.5 h-2.5 w-2.5 rounded-full bg-[#e879b3] ring-2 ring-[#160d18]" aria-hidden="true"></span>
            </button>
        </template>

        <!-- Main column: what to do first, then the numbers -->
        <div :class="['col-span-12 flex flex-col lg:col-span-8', isCitizen ? 'gap-4 md:gap-5 md:pb-4' : 'gap-5 pb-24 md:pb-4']">
            <!-- ==================== CITIZEN PLUM-GLASS EDITORIAL DASHBOARD ==================== -->
            <template v-if="isCitizen">
                <!-- Centered compact segmented switcher (matches "My Courses | Progress") -->
                <div class="cz-pill-track mx-auto grid w-fit grid-cols-2 items-center rounded-full p-1" role="tablist" aria-label="Dashboard view">
                    <button type="button" role="tab" :aria-selected="citizenTab === 'services'"
                            @click="citizenTab = 'services'"
                            :class="['rounded-full px-5 py-1.5 text-xs font-bold tracking-tight transition-all duration-200',
                                     citizenTab === 'services' ? 'cz-pill-active' : 'text-slate-300/75 hover:text-white']">
                        My Services
                    </button>
                    <button type="button" role="tab" :aria-selected="citizenTab === 'progress'"
                            @click="citizenTab = 'progress'"
                            :class="['flex items-center justify-center gap-1.5 rounded-full px-5 py-1.5 text-xs font-bold tracking-tight transition-all duration-200',
                                     citizenTab === 'progress' ? 'cz-pill-active' : 'text-slate-300/75 hover:text-white']">
                        <span>Progress</span>
                        <span v-if="attentionItems.length" class="h-1.5 w-1.5 rounded-full bg-[#e879b3]" aria-hidden="true"></span>
                    </button>
                </div>

                <Transition mode="out-in"
                            enter-active-class="transition duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                            enter-from-class="opacity-0 translate-y-2"
                            enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                            leave-from-class="opacity-100 translate-y-0"
                            leave-to-class="opacity-0 -translate-y-1">
                    <!-- TAB 1: MY SERVICES (Exact reference layout: Plum Hero Card -> Filter Pills -> Split Editorial Card) -->
                    <div v-if="citizenTab === 'services'" key="cz-services" class="space-y-4">
                        <!-- Large Featured Plum-Orchid Gradient Card -->
                        <section v-if="heroSlide"
                                 class="group relative isolate flex h-[300px] flex-col justify-between overflow-hidden rounded-[2rem] border border-white/15 p-5 text-white shadow-[0_28px_64px_-22px_rgba(0,0,0,0.82)] sm:h-[330px] sm:p-7"
                                 aria-label="Featured citizen service"
                                 @touchstart.passive="onTouchStart"
                                 @touchend.passive="onTouchEnd">
                            <!-- Full-bleed background photo -->
                            <img :src="heroSlide.image" :alt="heroSlide.title" fetchpriority="high"
                                 class="absolute inset-0 -z-20 h-full w-full object-cover object-center transition-transform duration-700 ease-out group-hover:scale-105 motion-reduce:transition-none" />
                            <!-- Plum-Mauve-Obsidian gradient blend (matches reference card tint) -->
                            <div class="cz-plum-hero pointer-events-none absolute inset-0 -z-10" aria-hidden="true"></div>
                            <div class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-[#120b16]/90 via-[#2a152e]/30 to-transparent" aria-hidden="true"></div>

                            <!-- Top Row: Left stacked badge pill + Right crisp white Active pill -->
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/15 py-1 pl-1 pr-3 text-[11px] font-bold text-white backdrop-blur-md">
                                    <span class="flex -space-x-1.5" aria-hidden="true">
                                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[linear-gradient(135deg,#dd6161,#945d97)] ring-1 ring-white/40">
                                            <component :is="iconFor(heroSlide.icon)" class="h-3 w-3 text-white" />
                                        </span>
                                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[linear-gradient(135deg,#825ca7,#2957ea)] ring-1 ring-white/40">
                                            <Sparkles class="h-3 w-3 text-white" />
                                        </span>
                                    </span>
                                    <span>{{ heroSlide.badge }}</span>
                                </span>

                                <div class="flex items-center gap-2">
                                    <div v-if="filteredCitizenCards.length > 1" class="hidden items-center gap-1 sm:flex">
                                        <button type="button" @click="prevSlide(); startCarousel()" aria-label="Previous featured service"
                                                class="flex h-7 w-7 items-center justify-center rounded-full bg-black/25 text-white backdrop-blur-md transition hover:bg-black/40">
                                            <ChevronLeft class="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                        <button type="button" @click="nextSlide(); startCarousel()" aria-label="Next featured service"
                                                class="flex h-7 w-7 items-center justify-center rounded-full bg-black/25 text-white backdrop-blur-md transition hover:bg-black/40">
                                            <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    </div>
                                    <span class="rounded-full bg-white px-3 py-1 text-[11px] font-extrabold text-[#160d18] shadow-sm">
                                        {{ heroSlide.tag }}
                                    </span>
                                </div>
                            </div>

                            <!-- Lower Content: Bold Title, Metadata Strip, Footer Divider -->
                            <div class="space-y-3">
                                <div>
                                    <h2 class="text-[1.85rem] font-extrabold leading-[1.08] tracking-[-0.03em] text-white sm:text-[2.3rem]">
                                        {{ heroSlide.title }}
                                    </h2>
                                    <p class="mt-1 line-clamp-1 text-xs font-medium text-white/80 sm:text-sm">{{ heroSlide.sub }}</p>
                                    <div class="mt-2.5 flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[11px] font-semibold text-white/85">
                                        <span class="inline-flex items-center gap-1">
                                            <Clock class="h-3.5 w-3.5 text-white/75" aria-hidden="true" /> {{ heroSlide.meta[0] }}
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <Star class="h-3.5 w-3.5 fill-amber-300 text-amber-300" aria-hidden="true" /> {{ heroSlide.meta[1] }}
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <MapPin class="h-3.5 w-3.5 text-white/75" aria-hidden="true" /> {{ heroSlide.meta[2] }}
                                        </span>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between border-t border-white/15 pt-3 text-xs font-bold">
                                    <span class="tabular-nums text-white/80">{{ activeSlideIdx + 1 }} of {{ filteredCitizenCards.length }}</span>
                                    <Link :href="heroSlide.href"
                                          class="inline-flex items-center gap-1 text-white transition hover:text-[#f8c6dc] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                        <span>Continue</span>
                                        <ChevronRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                                    </Link>
                                </div>
                            </div>
                        </section>

                        <!-- Horizontal Frosted Pill Filter Strip (mirrors "All Courses 14 | Completed 8 | ...") -->
                        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden md:mx-0 md:px-0"
                             role="tablist" aria-label="Filter citizen services">
                            <button v-for="chip in citizenFilterChips" :key="chip.key" type="button" role="tab"
                                    :aria-selected="activeFilter === chip.key"
                                    @click="activeFilter = chip.key; startCarousel()"
                                    :class="['inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-bold whitespace-nowrap transition-all duration-200 active:scale-95',
                                             activeFilter === chip.key
                                                 ? 'cz-chip-active'
                                                 : 'border border-white/10 bg-white/[0.05] text-slate-300/80 hover:border-white/20 hover:bg-white/10 hover:text-white']">
                                <span>{{ chip.label }}</span>
                                <span class="tabular-nums text-white/60">{{ chip.count }}</span>
                            </button>
                        </div>

                        <!-- Bottom Split Editorial Card (Mobile single card matching "From Line to Layout") -->
                        <Link v-if="bottomPreviewCard" :href="bottomPreviewCard.href"
                              class="group flex items-center gap-3.5 rounded-[1.75rem] border border-white/10 bg-white/[0.04] p-2.5 backdrop-blur-xl transition hover:border-white/20 hover:bg-white/[0.07] active:scale-[0.99] md:hidden">
                            <div class="relative h-[108px] w-[108px] shrink-0 overflow-hidden rounded-[1.35rem] bg-[#241628]">
                                <img :src="bottomPreviewCard.image" :alt="bottomPreviewCard.title"
                                     class="h-full w-full object-cover object-center transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                                <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(155deg,rgba(196,108,162,0.22)_0%,transparent_55%,rgba(16,10,20,0.45)_100%)]" aria-hidden="true"></div>
                            </div>
                            <div class="min-w-0 flex-1 py-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="flex -space-x-1.5" aria-hidden="true">
                                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[linear-gradient(135deg,#b95f7b,#825ca7)] ring-1 ring-[#0d0a12]">
                                            <component :is="iconFor(bottomPreviewCard.icon)" class="h-3 w-3 text-white" />
                                        </span>
                                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-white/15 ring-1 ring-[#0d0a12] backdrop-blur-sm">
                                            <ArrowRight class="h-2.5 w-2.5 text-white" />
                                        </span>
                                    </span>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-300/80">{{ bottomPreviewCard.badge }}</span>
                                </div>
                                <h3 class="mt-2 line-clamp-2 text-[1.05rem] font-extrabold leading-tight tracking-tight text-white">
                                    {{ bottomPreviewCard.title }}
                                </h3>
                                <p class="mt-0.5 truncate text-[11px] text-slate-300/75">{{ bottomPreviewCard.sub }}</p>
                            </div>
                            <span class="cz-circle-btn mr-1 flex h-9 w-9 shrink-0 items-center justify-center rounded-full">
                                <ChevronRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                            </span>
                        </Link>

                        <!-- Desktop / Tablet: 2-Column Split Editorial Cards Grid -->
                        <div class="hidden gap-3.5 md:grid md:grid-cols-2">
                            <Link v-for="card in desktopGridCards" :key="card.key" :href="card.href"
                                  class="group flex items-center gap-3.5 rounded-[1.75rem] border border-white/10 bg-white/[0.04] p-2.5 backdrop-blur-xl transition hover:border-white/25 hover:bg-white/[0.08] active:scale-[0.99]">
                                <div class="relative h-24 w-24 shrink-0 overflow-hidden rounded-[1.35rem] bg-[#241628]">
                                    <img :src="card.image" :alt="card.title"
                                         class="h-full w-full object-cover object-center transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(155deg,rgba(196,108,162,0.22)_0%,transparent_55%,rgba(16,10,20,0.45)_100%)]" aria-hidden="true"></div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-200">
                                        {{ card.badge }}
                                    </span>
                                    <h3 class="mt-1.5 truncate text-base font-extrabold tracking-tight text-white">{{ card.title }}</h3>
                                    <p class="mt-0.5 truncate text-xs text-slate-300/75">{{ card.sub }}</p>
                                </div>
                                <span class="cz-circle-btn mr-1 flex h-9 w-9 shrink-0 items-center justify-center rounded-full">
                                    <ChevronRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                                </span>
                            </Link>
                        </div>
                    </div>

                    <!-- TAB 2: PROGRESS (Readiness + Action Alerts + Quick Shortcuts) -->
                    <div v-else key="cz-progress" class="space-y-3.5">
                        <section class="cz-plum-hero relative overflow-hidden rounded-[2rem] border border-white/15 p-5 text-white sm:p-6">
                            <div class="flex items-center justify-between gap-4">
                                <div class="min-w-0 flex-1">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white/95">
                                        <CheckCircle2 v-if="isVerified" class="h-3 w-3 text-emerald-300" aria-hidden="true" />
                                        <Clock v-else class="h-3 w-3 text-amber-300" aria-hidden="true" />
                                        {{ isVerified ? 'Verified Resident' : 'Pending Verification' }}
                                    </span>
                                    <h2 class="mt-2 text-2xl font-extrabold leading-tight tracking-[-0.03em]">
                                        {{ isVerified ? 'Ready for 1-Tap Requests' : 'Complete Your Profile ID' }}
                                    </h2>
                                    <p class="mt-1 text-xs leading-relaxed text-white/80 sm:text-sm">
                                        {{ isVerified ? 'Your ID and personal details auto-fill barangay clearances and certificates.' : 'Upload a Valid ID so barangay staff can verify your resident profile.' }}
                                    </p>
                                </div>
                                <div class="relative flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-black/20 backdrop-blur-md">
                                    <svg class="h-20 w-20 -rotate-90" viewBox="0 0 80 80" aria-hidden="true">
                                        <circle cx="40" cy="40" r="34" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="5" />
                                        <circle cx="40" cy="40" r="34" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round"
                                                :stroke-dasharray="213.6" :stroke-dashoffset="isVerified ? 0 : 106.8" />
                                    </svg>
                                    <span class="absolute text-sm font-extrabold tabular-nums">{{ isVerified ? '100%' : '50%' }}</span>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap gap-2 border-t border-white/15 pt-3.5">
                                <Link :href="route('documents.index')"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-extrabold text-[#160d18] shadow-sm transition hover:opacity-95 active:scale-95">
                                    View Activity <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                                </Link>
                                <Link :href="route('profile.edit')"
                                      class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/15 px-4 py-2 text-xs font-bold text-white backdrop-blur-md transition hover:bg-white/25 active:scale-95">
                                    Personal ID Card
                                </Link>
                            </div>
                        </section>

                        <div v-if="attentionItems.length" class="space-y-2">
                            <Link v-for="a in attentionItems" :key="a.key" :href="a.href"
                                  class="cz-glass-card flex items-center gap-3 rounded-2xl p-3.5 transition hover:bg-white/10 active:scale-[0.99]">
                                <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', attentionStyle(a).chip]">
                                    <component :is="attentionStyle(a).icon" class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-bold text-white">{{ a.title }}</span>
                                    <span v-if="a.detail" class="mt-0.5 block truncate text-xs text-slate-300/80">{{ a.detail }}</span>
                                </span>
                                <span class="cz-circle-btn flex h-8 w-8 shrink-0 items-center justify-center rounded-full">
                                    <ChevronRight class="h-4 w-4" aria-hidden="true" />
                                </span>
                            </Link>
                        </div>
                        <div v-else class="cz-glass-card flex items-center justify-between gap-3 rounded-2xl p-4">
                            <div>
                                <p class="text-sm font-extrabold text-white">You're all caught up</p>
                                <p class="mt-0.5 text-xs text-slate-300/80">No pending actions or urgent alerts right now.</p>
                            </div>
                            <Link :href="route('guide.index')"
                                  class="cz-circle-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-full" aria-label="Open guide">
                                <ChevronRight class="h-4 w-4" aria-hidden="true" />
                            </Link>
                        </div>
                    </div>
                </Transition>

                <!-- Mobile Bell Notification Sheet -->
                <Teleport to="body">
                    <Transition
                        enter-active-class="transition duration-200 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        enter-from-class="opacity-0"
                        enter-to-class="opacity-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0">
                        <div v-if="notifOpen" class="fixed inset-0 z-50 bg-black/55 backdrop-blur-sm" @click.self="notifOpen = false">
                            <div class="cz-glass-card ns-sheet-enter absolute inset-x-3 top-16 rounded-[1.75rem] p-4 shadow-2xl" role="dialog" aria-label="Updates and notifications">
                                <div class="mb-3 flex items-center justify-between">
                                    <h3 class="text-sm font-extrabold text-white">Updates &amp; Alerts</h3>
                                    <button type="button" @click="notifOpen = false" aria-label="Close notifications"
                                            class="cz-circle-btn flex h-8 w-8 items-center justify-center rounded-full">
                                        <X class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                                <div v-if="attentionItems.length" class="space-y-2">
                                    <Link v-for="a in attentionItems" :key="a.key + '-n'" :href="a.href" @click="notifOpen = false"
                                          class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.06] p-3 transition hover:bg-white/10">
                                        <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', attentionStyle(a).chip]">
                                            <component :is="attentionStyle(a).icon" class="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-xs font-bold text-white">{{ a.title }}</span>
                                            <span v-if="a.detail" class="mt-0.5 block truncate text-[11px] text-slate-300/80">{{ a.detail }}</span>
                                        </span>
                                        <ChevronRight class="h-4 w-4 shrink-0 text-white/60" aria-hidden="true" />
                                    </Link>
                                </div>
                                <p v-else class="rounded-2xl bg-white/[0.05] px-4 py-5 text-center text-xs text-slate-300/80">
                                    All caught up — no pending document updates or polls.
                                </p>
                            </div>
                        </div>
                    </Transition>
                </Teleport>
            </template>

            <!-- 1b. Non-citizen Tablet / desktop: macOS Sonoma Frosted Hero Window -->
            <section v-else class="relative isolate hidden overflow-hidden rounded-[1.85rem] bg-ns-navy p-6 text-white shadow-[0_24px_60px_-18px_rgba(41,87,234,0.34)] ring-1 ring-white/25 md:block lg:p-8" aria-label="Welcome">
                <img :src="heroPhoto" alt="" aria-hidden="true" fetchpriority="high"
                     class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
                <div class="absolute inset-0 -z-10 bg-[linear-gradient(130deg,rgba(22,22,46,0.92)_0%,rgba(130,92,167,0.74)_54%,rgba(41,87,234,0.58)_100%)]" aria-hidden="true"></div>
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-[#16162e]/80 via-transparent to-transparent" aria-hidden="true"></div>

                <div class="relative flex items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 backdrop-blur-md ring-1 ring-white/30 shadow-sm">
                        <Landmark class="h-6 w-6 text-[#dd6161]" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold uppercase tracking-widest">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/15 px-3 py-1 text-white/95 backdrop-blur-md">
                                <MapPin class="h-3 w-3 text-[#dd6161]" aria-hidden="true" /> {{ roleLabel }} · City of Naga
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-black/20 px-2.5 py-1 text-white/85 backdrop-blur-md">
                                <CalendarDays class="h-3 w-3" aria-hidden="true" /> {{ today }}
                            </span>
                        </div>
                        <h2 class="mt-3 text-2xl font-extrabold tracking-tight leading-tight lg:text-3xl">{{ hero.title }}</h2>
                        <p class="mt-1 max-w-xl text-base text-white/85">{{ hero.subtitle }}</p>
                        <div class="mt-5 flex flex-wrap items-center gap-3">
                            <Link v-if="hero.cta" :href="hero.cta.href"
                                  class="mac-accent-btn inline-flex h-11 items-center gap-2 rounded-2xl px-5 text-sm font-bold shadow-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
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
                            <Link v-if="isAdmin" :href="route('admin.access.index')"
                                  class="inline-flex h-11 items-center gap-2 rounded-2xl border border-white/30 bg-white/10 px-4 text-sm font-semibold text-white backdrop-blur-md transition-all duration-200 hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                <ShieldCheck class="h-4 w-4" aria-hidden="true" /> Department access
                            </Link>
                            <Link v-if="isAdminOrTreasury" :href="route('treasury.budget')"
                                  class="inline-flex h-11 items-center gap-2 rounded-2xl border border-white/30 bg-white/10 px-4 text-sm font-semibold text-white backdrop-blur-md transition-all duration-200 hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                <Landmark class="h-4 w-4" aria-hidden="true" /> Municipal budget
                            </Link>
                        </div>
                    </div>
                </div>
                <div class="ns-spectrum-line absolute inset-x-0 bottom-0 h-1" aria-hidden="true"></div>
            </section>

            <!-- Phone (Non-citizen): glassmorphic status & next-step card -->
            <section v-if="!isCitizen && (hero.subtitle || hero.cta)"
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

            <!-- 2. Needs your attention: non-citizen only (citizen view uses the Bell + Progress tab) -->
            <section v-if="!isCitizen && attentionItems.length" aria-label="Needs your attention">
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

            <!-- 4. At a glance: the numbers, under one heading (non-citizen roles only) -->
            <section v-if="!isCitizen && visibleMetrics.length" aria-label="Key figures">
                <h3 class="ns-section-title mb-2.5 px-1 text-base font-extrabold">At a glance</h3>
                <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <MetricCard v-for="m in visibleMetrics" :key="m.label" :metric="m" />
                </div>
            </section>
        </div>

        <!-- Side column: city information -->
        <aside class="col-span-12 space-y-6 lg:col-span-4">
            <!-- Latest news (desktop sidebar for citizens since mobile already has Latest News bento card) -->
            <section v-if="latestNews.length" :class="[panel, 'overflow-hidden', isCitizen ? 'hidden lg:block' : '']" aria-label="Latest news">
                <div class="flex items-center justify-between gap-2 px-5 pb-2 pt-4">
                    <h3 class="flex items-center gap-2 text-base font-bold">
                        <Newspaper class="h-4 w-4 text-ns-violet" aria-hidden="true" /> Latest news
                    </h3>
                    <Link :href="route('news.index')" class="text-sm font-semibold text-ns-violet hover:underline">See all ›</Link>
                </div>
                <ul class="divide-y divide-ns-mist">
                    <li v-for="n in latestNews" :key="n.title">
                        <Link :href="route('news.index')"
                              :class="['group flex items-center gap-3 px-5 py-3 transition hover:bg-slate-900/[0.04] focus-visible:ring-inset', focusRing]">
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