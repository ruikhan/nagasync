<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import GovBanner from '@/Components/GovBanner.vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight, BadgeCheck, CalendarDays, ChevronLeft, ChevronRight, Compass, FileText,
    Landmark, Layers, MapPinned, Newspaper, QrCode, ScanSearch, ShieldCheck,
    ShoppingBasket, Siren, Sparkles, Store, UserRound, Users, Vote, Wallet,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    canLogin: { type: Boolean },
    canRegister: { type: Boolean },
    news: { type: Array, default: () => [] },
});

// Photos live in public/images/naga/
const img = {
    hero: '/images/naga/porta-mariae.webp',
    rotonda: '/images/naga/rotonda.webp',
    cityHall: '/images/naga/city-hall.webp',
    plaza: '/images/naga/plaza-monument.webp',
    huc: '/images/naga/huc-declaration.webp',
    hucExplainer: '/images/naga/huc-explainer.webp',
    aiPlanner: '/images/naga/ai-city-planner.webp',
    itBpm: '/images/naga/it-bpm-expansion.webp',
};

// City of Naga visual showcase gallery
const nagaGallery = [
    {
        src: img.hero,
        title: 'Porta Mariae',
        place: 'Pilgrim Gateway',
        caption: 'Historic Marian arch welcoming residents, pilgrims, and visitors into the Heart of Bicol.',
        span: 'md:col-span-7 md:row-span-2',
        minH: 'min-h-[16rem] md:min-h-[24rem]',
    },
    {
        src: img.cityHall,
        title: 'Naga City Hall',
        place: 'Civic Governance',
        caption: 'Where City Hall staff assess permits, coordinate offices, and release official certificates.',
        span: 'md:col-span-5',
        minH: 'min-h-[13rem]',
    },
    {
        src: img.plaza,
        title: 'Plaza Quezon & Monument',
        place: 'Community Hub',
        caption: 'Cultural crossroads connecting local businesses, public markets, and civic gatherings.',
        span: 'md:col-span-3',
        minH: 'min-h-[12rem]',
    },
    {
        src: img.rotonda,
        title: 'Naga Rotonda by Night',
        place: 'Connected City',
        caption: '24/7 digital public service linking every barangay to responsive emergency dispatch.',
        span: 'md:col-span-2',
        minH: 'min-h-[12rem]',
        topCrop: true,
    },
];

// Overview pillars of the NagaSync platform
const overviewPillars = [
    {
        icon: Layers,
        tag: 'Citizen Experience',
        tone: 'bg-ns-orange/20 text-orange-700',
        title: 'Guided document filing & QR cabinet',
        text: 'Citizens apply from their phone, reuse already-approved barangay clearances, and track every review step in a live cabinet.',
    },
    {
        icon: ShieldCheck,
        tag: 'Staff & Counter Ops',
        tone: 'bg-ns-violet/15 text-ns-violet',
        title: 'Fast desk verification & counter release',
        text: 'Barangay and City Hall clerks verify resident IDs, review uploaded files, assess fees, and release documents via QR scan.',
    },
    {
        icon: Compass,
        tag: 'City Pulse',
        tone: 'bg-ns-teal/25 text-teal-800',
        title: 'Market watch, local directory & dispatch',
        text: 'Daily public market price tracking, a curated local business directory, community polls, and GPS-tagged emergency alerts.',
    },
];

// Latest news carousel: combines live NewsFeed items with local civic feature cards
const NEWS_FEATURES = [
    {
        tag: 'NagaSync',
        title: 'One unified portal for Barangay & City Hall services',
        body: 'Track clearances, link approved requirements automatically, and claim documents faster with scannable QR verification.',
        img: img.huc,
    },
    {
        tag: 'Technology',
        title: 'Smart city planning & digital service modernization',
        body: 'Digital queues, real-time analytics, and automated fee transparency help offices process citizen requests cleanly.',
        img: img.aiPlanner,
    },
    {
        tag: 'Economy',
        title: 'Supporting local commerce & market transparency',
        body: 'Daily market price monitoring and the Explore Naga directory connect households with neighborhood shops and stalls.',
        img: img.itBpm,
    },
    {
        tag: 'Explainer',
        title: 'How QR verification protects official certificates',
        body: 'Every released barangay and City Hall certificate includes a signed verification link anyone can scan on the spot.',
        img: img.hucExplainer,
    },
];

const NEWS_TAG_TONES = {
    'City news': 'bg-ns-orange text-ns-ink',
    Economy: 'bg-ns-teal text-ns-ink',
    Technology: 'bg-ns-violet text-white',
    Explainer: 'bg-white text-ns-navy ring-1 ring-ns-mist',
    NagaSync: 'bg-ns-navy text-white',
};

const newsSlides = computed(() => {
    const serverItems = (props.news ?? []).map((n, i) => ({
        title: n.title,
        body: n.body,
        date: n.date,
        tag: n.tag ?? 'City news',
        img: n.image ?? [img.cityHall, img.plaza, img.hero, img.rotonda][i % 4],
    }));
    const seen = new Set(serverItems.map((s) => s.title));
    return [...serverItems, ...NEWS_FEATURES.filter((f) => !seen.has(f.title))];
});

const newsTrack = ref(null);
const scrollNews = (dir) => {
    newsTrack.value?.scrollBy({ left: dir * 340, behavior: 'smooth' });
};

// One portal, organised by who it serves
const audiences = [
    {
        key: 'citizens', icon: UserRound, title: 'Citizens', tone: 'bg-ns-orange/20 text-orange-700',
        blurb: 'Request documents, check market prices, and have your say from your phone.',
        items: [['Request Documents', FileText], ['Market Prices', ShoppingBasket], ['Community Polls', Vote], ['Explore Naga', Store]],
    },
    {
        key: 'barangay', icon: Users, title: 'Barangay Staff', tone: 'bg-ns-teal/25 text-teal-800',
        blurb: 'Verify residents, process clearances, and release certificates at the desk.',
        items: [['Verify Residents', Users], ['Document Queue', ShieldCheck], ['Counter Release', QrCode], ['Emergency Alerts', Siren]],
    },
    {
        key: 'city', icon: Landmark, title: 'City Hall & Administration', tone: 'bg-ns-violet/15 text-ns-violet',
        blurb: 'City-wide mission control for oversight, fee assessment, treasury, and dispatch.',
        items: [['Command Center', Landmark], ['Treasury Ledger', Wallet], ['MDRRMO Dispatch', Siren], ['Market Analytics', ShoppingBasket]],
    },
];

const active = ref('citizens');
const current = computed(() => audiences.find((a) => a.key === active.value));

const stats = [
    { value: '24/7', label: 'Online citizen access' },
    { value: '1', label: 'Unified city portal' },
    { value: 'QR', label: 'Verified certificates' },
    { value: 'Live', label: 'Queue & price tracking' },
];

const steps = [
    { icon: FileText, title: 'Request', text: 'File a barangay or City Hall document request online, anytime.' },
    { icon: ScanSearch, title: 'Track', text: 'Follow every stage in your filing cabinet, from review to counter readiness.' },
    { icon: QrCode, title: 'Verify', text: 'Every released certificate carries a signed QR code anyone can validate.' },
];

const ring = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet';
const btnPrimary = `inline-flex w-full items-center justify-center gap-2 rounded-xl bg-ns-orange px-6 py-3.5 sm:w-auto text-base font-bold text-ns-ink shadow-card transition hover:brightness-105 active:scale-95 ${ring}`;
const btnSecondary = `inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/35 bg-white/15 px-6 py-3.5 sm:w-auto text-base font-bold text-white transition hover:bg-white/25 active:scale-95 ${ring}`;
</script>

<template>
    <Head title="Welcome" />

    <div class="min-h-screen bg-ns-canvas font-sans text-ns-ink">
        <a href="#main" class="sr-only z-[60] rounded-full bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        <GovBanner />

        <!-- Top bar -->
        <header class="sticky top-0 z-30 border-b border-ns-mist bg-white/95">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-2 px-4 sm:px-6">
                <Link :href="route('home')" :class="['flex items-center gap-2.5 rounded-xl', ring]" aria-label="NagaSync home">
                    <ApplicationLogo framed class="h-10 w-10 !rounded-xl [&>span]:!rounded-[0.65rem] [&>span]:!p-0.5" />
                    <span class="text-lg font-extrabold tracking-tight text-ns-navy sm:text-xl">NagaSync</span>
                </Link>

                <nav class="flex items-center gap-1 text-sm font-semibold sm:gap-2" aria-label="Site">
                    <a href="#overview" :class="['hidden rounded-xl px-3 py-2 text-slate-600 transition hover:bg-ns-mist hover:text-ns-ink md:block', ring]">Overview</a>
                    <a href="#naga" :class="['hidden rounded-xl px-3 py-2 text-slate-600 transition hover:bg-ns-mist hover:text-ns-ink md:block', ring]">Naga City</a>
                    <a href="#news" :class="['hidden rounded-xl px-3 py-2 text-slate-600 transition hover:bg-ns-mist hover:text-ns-ink sm:block', ring]">News</a>
                    <Link :href="route('explore.index')" :class="['hidden rounded-xl px-3 py-2 text-slate-600 transition hover:bg-ns-mist hover:text-ns-ink sm:block', ring]">Explore</Link>

                    <template v-if="canLogin">
                        <Link v-if="$page.props.auth.user" :href="route('dashboard')"
                              :class="['rounded-xl bg-ns-navy px-4 py-2 text-white transition hover:bg-ns-ink sm:px-5', ring]">Dashboard</Link>
                        <template v-else>
                            <Link :href="route('login')" :class="['whitespace-nowrap rounded-xl px-3 py-2 text-ns-ink hover:bg-ns-mist', ring]">Log in</Link>
                            <Link v-if="canRegister" :href="route('register')"
                                  :class="['whitespace-nowrap rounded-xl bg-[linear-gradient(110deg,#7C3AAE_0%,#FF2B1F_65%,#FDAB4B_100%)] px-4 py-2 text-white shadow-sm transition hover:brightness-105 sm:px-5', ring]">Register</Link>
                        </template>
                    </template>
                </nav>
            </div>
        </header>

        <main id="main">
            <!-- Hero: Porta Mariae at dusk with MyNaga aura -->
            <section class="relative isolate overflow-hidden bg-ns-navy text-white">
                <img :src="img.hero" alt="" aria-hidden="true" fetchpriority="high"
                     class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
                <div class="absolute inset-0 -z-10 bg-gradient-to-r from-[#171238] via-[#2a1f6e]/85 to-[#2a1f6e]/35 md:via-[#2a1f6e]/75" aria-hidden="true"></div>
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-[#171238]/85 via-transparent to-transparent" aria-hidden="true"></div>

                <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 pb-24 pt-12 sm:px-6 sm:pb-32 sm:pt-20 md:grid-cols-5 md:gap-12 md:pt-24">
                    <div class="md:col-span-3 motion-safe:animate-fade-in">
                        <p class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3.5 py-1 text-xs font-bold uppercase tracking-widest text-ns-orange">
                            <MapPinned class="h-3.5 w-3.5" aria-hidden="true" /> Pilgrim City of Naga
                        </p>
                        <h1 class="mt-5 text-4xl font-extrabold leading-[1.06] tracking-tight sm:text-6xl">
                            One portal for every<br class="hidden sm:block" />
                            <span class="text-ns-orange">Naga City</span> service
                        </h1>
                        <p class="mt-5 max-w-lg text-base leading-relaxed text-white/85 sm:mt-6 sm:text-lg">
                            Citizens, barangay staff, City Hall, and emergency responders connected in one modern civic platform — making local services faster, transparent, and mobile-ready.
                        </p>

                        <div class="mt-7 flex flex-col gap-3 sm:mt-9 sm:flex-row sm:flex-wrap">
                            <template v-if="canLogin && !$page.props.auth.user">
                                <Link :href="route('login')" :class="btnPrimary">Log in <ArrowRight class="h-5 w-5" aria-hidden="true" /></Link>
                                <Link v-if="canRegister" :href="route('register')" :class="btnSecondary">Create account</Link>
                            </template>
                            <Link v-else-if="$page.props.auth.user" :href="route('dashboard')" :class="btnPrimary">
                                Go to dashboard <ArrowRight class="h-5 w-5" aria-hidden="true" />
                            </Link>
                            <Link :href="route('explore.index')" :class="btnSecondary">
                                <Store class="h-5 w-5" aria-hidden="true" /> Explore businesses
                            </Link>
                        </div>
                    </div>

                    <!-- Glass hub card -->
                    <div class="md:col-span-2">
                        <div class="rounded-3xl border border-white/25 bg-[#1e1b4b]/80 p-5 shadow-2xl sm:p-6">
                            <div class="flex items-center gap-3.5">
                                <ApplicationLogo framed class="h-14 w-14 !rounded-2xl [&>span]:!rounded-[0.8rem] [&>span]:!p-1" />
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-widest text-white/70">Centralized Governance</p>
                                    <p class="text-lg font-extrabold tracking-tight">City of Naga</p>
                                </div>
                            </div>

                            <ul class="mt-5 space-y-2 text-sm font-semibold">
                                <li v-for="[label, Icon] in [['Document requests & QR', FileText], ['Market watch & directory', ShoppingBasket], ['Payments & treasury', Wallet], ['Emergency dispatch', Siren]]"
                                    :key="label"
                                    class="flex items-center gap-3 rounded-xl border border-white/10 bg-white/10 px-3.5 py-2.5">
                                    <component :is="Icon" class="h-4 w-4 shrink-0 text-ns-orange" aria-hidden="true" />
                                    <span class="flex-1 truncate">{{ label }}</span>
                                    <span class="flex items-center gap-1.5 text-[11px] font-medium text-white/75">
                                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span> Live
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="flex h-1" aria-hidden="true">
                    <span class="flex-1 bg-ns-orange"></span><span class="flex-1 bg-ns-teal"></span><span class="flex-1 bg-ns-violet"></span>
                </div>
            </section>

            <!-- Stats strip overlapping the hero -->
            <section class="relative z-10 mx-auto -mt-12 max-w-6xl px-4 sm:-mt-14 sm:px-6" aria-label="At a glance">
                <dl class="grid grid-cols-2 divide-x divide-y divide-ns-mist rounded-2xl border border-ns-mist bg-white py-4 text-center shadow-card sm:grid-cols-4 sm:divide-y-0 sm:py-6">
                    <div v-for="s in stats" :key="s.label" class="px-3 py-2 sm:px-4 sm:py-0">
                        <dt class="text-2xl font-extrabold tracking-tight text-ns-violet sm:text-3xl">{{ s.value }}</dt>
                        <dd class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">{{ s.label }}</dd>
                    </div>
                </dl>
            </section>

            <!-- APPLICATION OVERVIEW -->
            <section id="overview" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6 sm:py-20">
                <div class="max-w-2xl">
                    <p class="text-xs font-bold uppercase tracking-widest text-ns-violet">Application Overview</p>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-ns-ink sm:text-4xl">
                        Built for residents, clerks, and city leaders
                    </h2>
                    <p class="mt-2.5 text-sm leading-relaxed text-slate-600 sm:text-base">
                        Every workflow inside NagaSync connects citizen convenience with accountable barangay and City Hall operations.
                    </p>
                </div>

                <div class="mt-8 grid gap-4 md:grid-cols-3">
                    <article v-for="p in overviewPillars" :key="p.title"
                             class="flex flex-col justify-between rounded-3xl border border-ns-mist bg-white p-6 shadow-card transition hover:-translate-y-0.5 hover:border-ns-violet/35 motion-reduce:transition-none">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span :class="['flex h-11 w-11 items-center justify-center rounded-2xl', p.tone]">
                                    <component :is="p.icon" class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span class="rounded-full bg-ns-canvas px-3 py-1 text-[11px] font-bold text-slate-600 ring-1 ring-ns-mist">{{ p.tag }}</span>
                            </div>
                            <h3 class="mt-4 text-lg font-extrabold leading-snug text-ns-ink">{{ p.title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ p.text }}</p>
                        </div>
                    </article>
                </div>

                <!-- Role-focused modules tabs -->
                <div id="services" class="mt-10 grid gap-6 md:grid-cols-5">
                    <div class="flex gap-2 overflow-x-auto pb-1 md:col-span-2 md:flex-col md:overflow-visible md:pb-0" role="tablist" aria-label="Choose your role">
                        <button v-for="a in audiences" :key="a.key" type="button" role="tab"
                                :aria-selected="active === a.key" :aria-controls="`panel-${a.key}`"
                                :class="['flex shrink-0 items-center gap-3 rounded-2xl border p-3.5 text-left transition sm:p-4 md:shrink',
                                         active === a.key ? 'border-ns-navy bg-ns-navy text-white shadow-card' : 'border-ns-mist bg-white hover:bg-ns-mist/60', ring]"
                                @click="active = a.key">
                            <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', active === a.key ? 'bg-white/15 text-white' : a.tone]">
                                <component :is="a.icon" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <span>
                                <span class="block whitespace-nowrap font-bold md:whitespace-normal">{{ a.title }}</span>
                                <span :class="['hidden text-xs md:mt-0.5 md:block', active === a.key ? 'text-white/80' : 'text-slate-500']">{{ a.blurb }}</span>
                            </span>
                        </button>
                    </div>

                    <div :id="`panel-${current.key}`" role="tabpanel" class="md:col-span-3">
                        <div :key="current.key" class="h-full rounded-3xl border border-ns-mist bg-white p-5 shadow-card motion-safe:animate-fade-in sm:p-7">
                            <div class="flex items-center gap-3">
                                <span :class="['flex h-12 w-12 items-center justify-center rounded-xl', current.tone]">
                                    <component :is="current.icon" class="h-6 w-6" aria-hidden="true" />
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Role workspace</p>
                                    <h3 class="text-xl font-extrabold text-ns-ink">{{ current.title }}</h3>
                                </div>
                            </div>
                            <p class="mt-3 text-sm text-slate-600 md:hidden">{{ current.blurb }}</p>
                            <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                                <li v-for="[label, Icon] in current.items" :key="label"
                                    class="flex items-center gap-3 rounded-2xl border border-ns-mist bg-ns-canvas px-4 py-3.5 text-sm font-semibold text-ns-ink">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white shadow-sm">
                                        <component :is="Icon" class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                                    </span>
                                    {{ label }}
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <!-- PORTRAYING NAGA: PHOTO GALLERY -->
            <section id="naga" class="scroll-mt-20 border-y border-ns-mist bg-white py-12 sm:py-20">
                <div class="mx-auto max-w-6xl px-4 sm:px-6">
                    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                        <div class="max-w-2xl">
                            <p class="text-xs font-bold uppercase tracking-widest text-ns-violet">The Pilgrim City</p>
                            <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-ns-ink sm:text-4xl">
                                Built for the Heart of Bicol
                            </h2>
                            <p class="mt-2 text-sm text-slate-600 sm:text-base">
                                From Porta Mariae and Plaza Quezon to Naga City Hall and every barangay desk, NagaSync reflects the civic life of Nagueños.
                            </p>
                        </div>
                        <ul class="flex flex-wrap gap-3 text-xs font-semibold text-slate-600">
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-ns-canvas px-3 py-1.5 ring-1 ring-ns-mist">
                                <BadgeCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" /> QR-verified
                            </li>
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-ns-canvas px-3 py-1.5 ring-1 ring-ns-mist">
                                <BadgeCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" /> Live tracking
                            </li>
                        </ul>
                    </div>

                    <div class="mt-8 grid gap-4 md:grid-cols-12">
                        <figure v-for="g in nagaGallery" :key="g.title"
                                :class="['group relative isolate overflow-hidden rounded-3xl bg-ns-navy shadow-card', g.span, g.minH]">
                            <img :src="g.src" :alt="g.title" loading="lazy"
                                 :class="['absolute inset-0 -z-20 w-full object-cover transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none',
                                          g.topCrop ? 'h-[118%] object-top' : 'h-full object-center']" />
                            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-[#140e2f]/90 via-[#140e2f]/25 to-transparent" aria-hidden="true"></div>
                            <figcaption class="flex h-full flex-col justify-end p-5 text-white">
                                <span class="mb-1 inline-flex w-fit rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-ns-orange">
                                    {{ g.place }}
                                </span>
                                <h3 class="text-lg font-extrabold leading-tight sm:text-xl">{{ g.title }}</h3>
                                <p class="mt-1 max-w-md text-xs leading-relaxed text-white/80 sm:text-sm">{{ g.caption }}</p>
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </section>

            <!-- LATEST NEWS CAROUSEL -->
            <section id="news" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6 sm:py-20" aria-label="Latest news carousel">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-widest text-ns-violet">
                            <Sparkles class="h-3.5 w-3.5 text-ns-orange" aria-hidden="true" /> City Highlights &amp; Updates
                        </p>
                        <h2 class="mt-1.5 text-2xl font-extrabold tracking-tight text-ns-ink sm:text-4xl">Latest News &amp; Advisories</h2>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" aria-label="Scroll news left" @click="scrollNews(-1)"
                                :class="['flex h-10 w-10 items-center justify-center rounded-full border border-ns-mist bg-white text-ns-ink shadow-sm transition hover:bg-ns-mist active:scale-95', ring]">
                            <ChevronLeft class="h-5 w-5" aria-hidden="true" />
                        </button>
                        <button type="button" aria-label="Scroll news right" @click="scrollNews(1)"
                                :class="['flex h-10 w-10 items-center justify-center rounded-full border border-ns-mist bg-white text-ns-ink shadow-sm transition hover:bg-ns-mist active:scale-95', ring]">
                            <ChevronRight class="h-5 w-5" aria-hidden="true" />
                        </button>
                        <Link v-if="$page.props.auth.user" :href="route('news.index')"
                              :class="['ml-1 hidden items-center gap-1 rounded-full bg-ns-navy px-4 py-2 text-xs font-bold text-white transition hover:opacity-95 sm:inline-flex', ring]">
                            Open News <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>
                </div>

                <div ref="newsTrack"
                     class="scrollbar-none -mx-4 mt-7 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto overscroll-x-contain px-4 pb-3 [-webkit-overflow-scrolling:touch] sm:mx-0 sm:px-0">
                    <article v-for="slide in newsSlides" :key="slide.title"
                             class="group flex w-[82vw] max-w-[21rem] shrink-0 snap-start flex-col overflow-hidden rounded-3xl border border-ns-mist bg-white shadow-card transition duration-150 hover:-translate-y-0.5 hover:border-ns-violet/40 hover:shadow-lg sm:w-80">
                        <div class="relative aspect-[16/10] w-full overflow-hidden bg-ns-mist">
                            <img :src="slide.img" :alt="slide.title" loading="lazy"
                                 class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                            <span :class="['absolute left-3 top-3 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide shadow-sm', NEWS_TAG_TONES[slide.tag] ?? 'bg-ns-navy text-white']">
                                {{ slide.tag }}
                            </span>
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <p v-if="slide.date" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-slate-400">
                                <CalendarDays class="h-3.5 w-3.5" aria-hidden="true" /> {{ slide.date }}
                            </p>
                            <h3 class="line-clamp-2 text-base font-extrabold leading-snug text-ns-ink">{{ slide.title }}</h3>
                            <p class="mt-2 line-clamp-3 flex-1 text-sm leading-relaxed text-slate-600">{{ slide.body }}</p>
                            <Link :href="$page.props.auth.user ? route('news.index') : route('login')"
                                  class="mt-4 inline-flex items-center gap-1 text-xs font-bold text-ns-violet hover:underline">
                                <Newspaper class="h-3.5 w-3.5" aria-hidden="true" />
                                {{ $page.props.auth.user ? 'Read in News' : 'Sign in for full advisories' }}
                                <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                        </div>
                    </article>
                </div>
            </section>

            <!-- How it works -->
            <section class="mx-auto max-w-6xl px-4 pb-12 sm:px-6 sm:pb-20">
                <p class="text-xs font-bold uppercase tracking-widest text-ns-violet">How it works</p>
                <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-ns-ink sm:text-4xl">From request to verified document</h2>
                <ol class="mt-8 grid gap-4 md:grid-cols-3">
                    <li v-for="(s, i) in steps" :key="s.title" class="relative rounded-3xl border border-ns-mist bg-white p-6 shadow-card">
                        <span class="absolute right-5 top-4 text-5xl font-extrabold text-ns-mist" aria-hidden="true">{{ i + 1 }}</span>
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-ns-orange/20 text-orange-700">
                            <component :is="s.icon" class="h-6 w-6" aria-hidden="true" />
                        </span>
                        <h3 class="mt-4 text-xl font-extrabold text-ns-ink">{{ s.title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ s.text }}</p>
                    </li>
                </ol>
            </section>

            <!-- Explore call-to-action -->
            <section>
                <div class="mx-auto max-w-6xl px-4 pb-12 sm:px-6 sm:pb-20">
                    <div class="relative isolate overflow-hidden rounded-3xl bg-ns-navy p-6 text-white shadow-card sm:p-10">
                        <img :src="img.plaza" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
                        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-[#171238] via-[#2a1f6e]/80 to-[#2a1f6e]/25" aria-hidden="true"></div>
                        <div class="flex flex-col items-start justify-between gap-6 md:flex-row md:items-center">
                            <div class="max-w-xl">
                                <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Discover local businesses</h2>
                                <p class="mt-2 text-white/85">Browse shops, eateries, and services registered in Naga City, and support your neighbors.</p>
                            </div>
                            <Link :href="route('explore.index')" :class="btnPrimary">
                                <Store class="h-5 w-5" aria-hidden="true" /> Explore businesses
                            </Link>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-ns-mist bg-white py-8 text-center text-sm text-slate-500">
            <div class="mx-auto flex max-w-6xl flex-col items-center gap-2 px-4">
                <ApplicationLogo framed class="h-10 w-10 !rounded-xl [&>span]:!rounded-[0.65rem] [&>span]:!p-0.5" />
                <p class="mt-1 font-semibold text-slate-600">City of Naga · Centralized Governance Portal</p>
                <Link :href="route('privacy')" class="underline decoration-slate-300 underline-offset-2 hover:text-ns-ink">Privacy notice</Link>
                <p class="text-xs">&copy; {{ new Date().getFullYear() }} NagaSync. Your barangay, connected.</p>
            </div>
        </footer>
    </div>
</template>
