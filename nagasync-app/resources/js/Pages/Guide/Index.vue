<script setup>
// Place at: resources/js/Pages/Guide/Index.vue
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight, BadgeCheck, Building2, Check, ChevronDown, Clock, FileText, Hash,
    HelpCircle, Home, Link2, ListChecks, Newspaper, Search, ShieldAlert, ShieldCheck,
    Siren, Sparkles, Upload, UserCheck, Wallet, X,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    requirements: { type: [Object, Array], default: () => ({}) },
});

const page = usePage();
const verified = computed(() => !!page.props.auth.resident_verified);
const hasValidId = computed(() => !!page.props.auth.has_valid_id);
const rejectionRemarks = computed(() => page.props.auth.resident_rejection_remarks ?? null);
const user = computed(() => page.props.auth.user);

// ---- Tabs (deep-linkable: /guide#howto, /guide#guidelines) --------------------
// News now lives on its own page (route 'news.index').
const tabs = [
    { key: 'howto', label: 'Step-by-step guide', icon: ListChecks },
    { key: 'guidelines', label: 'Rules & safety', icon: ShieldCheck },
];
const tab = ref('howto');
onMounted(() => {
    const h = window.location.hash.slice(1);
    // Old links to /guide#news still work: send them to the News page
    if (h === 'news') { router.replace(route('news.index')); return; }
    if (tabs.some((t) => t.key === h)) tab.value = h;
});
function setTab(key) {
    tab.value = key;
    window.history.replaceState(window.history.state, '', `#${key}`);
}

// ---- Step-by-step citizen journey ---------------------------------------------
const steps = [
    {
        title: 'Register with your Valid ID & personal details',
        where: 'Registration / Profile',
        text: 'During registration, fill in your birth date, civil status, address, years of residency, and attach your Valid ID. Barangay staff verify your account from your submission (or in person at the hall).',
        tip: 'You only do this once — after verification, your personal details and Valid ID auto-attach to future barangay requests.',
    },
    {
        title: 'Pick your document & purpose in one tap',
        where: 'In NagaSync',
        text: 'Open Services or Activity, pick a Barangay certificate or permit, choose your purpose, and review your pre-filled profile summary.',
        tip: 'Your verified Valid ID and personal info are preloaded automatically so there is no need to re-type or re-upload them.',
    },
    {
        title: 'Submit & link existing certificates',
        where: 'One-tap submit',
        text: 'Submit right away for standard barangay certificates. For City Hall permits or Business Clearance, attach any business-specific files or link an approved NagaSync certificate.',
        tip: 'Reusing an approved NagaSync certificate skips extra uploads and speeds up review.',
    },
    {
        title: 'Staff review & assessment',
        where: 'Barangay / City Hall',
        text: 'A clerk checks each uploaded file. For City Hall permits, staff also assess the official fee. If anything is blurry, they ask you to resubmit.',
        tip: 'Watch your Activity cabinet — items needing fixes appear under "Needs your action".',
    },
    {
        title: 'Approval & verification QR code',
        where: 'Ready to claim',
        text: 'Free barangay documents are approved right away with a downloadable verification QR code. Paid requests move to the counter for payment.',
        tip: 'Settle fees directly at the official Barangay or City Hall counter when claiming.',
    },
    {
        title: 'Claim your official document',
        where: 'Release counter',
        text: 'Show your tracking number or QR code along with one valid ID at the counter to settle any remaining fee and receive your printed copy.',
        tip: 'Keep your tracking number or QR screenshot handy even offline.',
    },
];

const officeComparison = [
    {
        title: 'Barangay Documents',
        icon: Home,
        tone: 'bg-ns-orange/20 text-orange-700',
        badge: 'Issued by your Barangay Hall',
        points: [
            'Examples: Barangay Clearance, Certificate of Indigency, Residency',
            'Reviewed directly by your Barangay Staff',
            'Claim official printed copies at your Barangay Hall using your QR code',
        ],
    },
    {
        title: 'City Hall Documents',
        icon: Building2,
        tone: 'bg-ns-teal/25 text-teal-800',
        badge: 'Issued by Naga City Hall',
        points: [
            'Examples: Business Permit, Mayor\'s Clearance, Sanitary / Police clearances',
            'Can reuse your approved NagaSync Barangay Clearance automatically',
            'Requires official fee assessment before final approval and counter release',
        ],
    },
];

const guidelines = [
    { icon: UserCheck, title: 'Use your real identity & barangay', text: 'Register with your full legal name and actual barangay. Staff match this against your physical ID during verification.' },
    { icon: Upload, title: 'Upload bright, uncropped files', text: 'Photograph documents flat in good light with all four corners readable. Blurry or cut-off files are sent back for resubmission.' },
    { icon: Hash, title: 'Save your tracking number', text: 'Every request gets a unique NS-YYYY-XXXXXXXX code. Use it to track progress or claim your certificate at the window.' },
    { icon: Wallet, title: 'Pay only through official channels', text: 'All fees are listed transparently inside your request before you pay. Never pay unverified fixers or unofficial accounts.' },
    { icon: Siren, title: 'In an emergency, act immediately', text: 'Hold the Emergency button to send a GPS-tagged alert to MDRRMO responders. It works even before your residency is verified.', alert: true },
];

const faqs = [
    { q: 'How long does verification take?', a: 'Once you present your ID at your Barangay Hall, staff can verify your account on the spot in under a minute.' },
    { q: 'What happens if an uploaded file is rejected?', a: 'Your request stays open under "Needs your action" with the staff member\'s note. Replace just that file and resubmit — no need to start over.' },
    { q: 'Can I still view news and market prices before verification?', a: 'Yes! You can read Latest News, browse Explore Naga businesses, check Market Prices, and trigger Emergency alerts right away.' },
];

// ---- What each document needs (accordion + filter) -------------------------------
const openType = ref(null);
const openFaq = ref(0);
const q = ref('');
const entries = computed(() => Object.entries(props.requirements ?? {}));
const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    return term ? entries.value.filter(([type]) => type.toLowerCase().includes(term)) : entries.value;
});
const requiredCount = (items) => items.filter((r) => r.is_required).length;
const slug = (t) => String(t).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const toggle = (type) => (openType.value = openType.value === type ? null : type);
const toggleFaq = (idx) => (openFaq.value = openFaq.value === idx ? null : idx);
</script>

<template>
    <Head title="Citizen Guide" />
    <AuthenticatedLayout>
        <template #header>Citizen Guide</template>

        <div class="mx-auto max-w-4xl space-y-4 sm:space-y-5">
            <!-- Promotional Onboarding / Readiness Showcase -->
            <section class="ns-enter relative overflow-hidden rounded-[1.85rem] bg-[#16162e] p-5 text-white shadow-[0_24px_60px_-18px_rgba(41,87,234,0.34)] ring-1 ring-inset ring-white/25 sm:p-6"
                     aria-label="Your readiness">
                <!-- City Hall image background + uniform Coral-Plum-Cobalt gradient overlay -->
                <img src="/images/naga/city-hall.webp" alt="" aria-hidden="true"
                     class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-40" />
                <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(135deg,rgba(22,22,46,0.92)_0%,rgba(130,92,167,0.78)_52%,rgba(41,87,234,0.68)_100%)]" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-[#2957ea]/30 blur-2xl" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -bottom-16 -left-10 h-44 w-44 rounded-full bg-[#dd6161]/25 blur-2xl" aria-hidden="true"></div>

                <div class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div class="flex items-start gap-3.5">
                        <span :class="[
                            'flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ring-1 ring-white/25 backdrop-blur-md shadow-sm',
                            verified ? 'bg-emerald-400/20 text-emerald-200' : rejectionRemarks ? 'bg-red-400/25 text-red-100' : 'bg-amber-400/20 text-amber-200',
                        ]">
                            <BadgeCheck v-if="verified" class="h-6 w-6" aria-hidden="true" />
                            <ShieldAlert v-else class="h-6 w-6" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span :class="[
                                    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider ring-1',
                                    verified
                                        ? 'bg-emerald-400/20 text-emerald-100 ring-emerald-300/30'
                                        : rejectionRemarks
                                            ? 'bg-red-500/30 text-red-100 ring-red-300/35'
                                            : 'bg-amber-400/20 text-amber-100 ring-amber-300/30',
                                ]">
                                    <span v-if="!verified && !rejectionRemarks" class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-300" aria-hidden="true"></span>
                                    {{ verified ? 'Verified Resident · Ready' : rejectionRemarks ? 'Action Needed · Re-upload' : hasValidId ? 'Residency Check · Under Review' : 'Welcome to NagaSync · Step 1' }}
                                </span>
                            </div>

                            <h1 class="mt-2 text-xl font-extrabold leading-tight tracking-tight text-white sm:text-2xl">
                                {{ verified
                                    ? 'You are verified and ready for one-tap requests'
                                    : rejectionRemarks
                                        ? 'Your Valid ID needs a clearer re-upload'
                                        : hasValidId
                                            ? 'Your Valid ID is under barangay review'
                                            : 'Upload your Valid ID to unlock one-tap services' }}
                            </h1>
                            <p class="mt-1.5 text-sm leading-relaxed text-white/85">
                                <template v-if="verified">
                                    Follow the steps below anytime you need a Barangay or City Hall certificate.
                                </template>
                                <template v-else-if="rejectionRemarks">
                                    Staff note: <strong class="text-amber-200">{{ rejectionRemarks }}</strong> — open your Profile to upload a clearer ID.
                                </template>
                                <template v-else-if="hasValidId">
                                    Once your barangay approves your ID, you’ll unlock one-tap clearances with auto-filled details—no repeat forms.
                                </template>
                                <template v-else>
                                    Submit your Valid ID and personal details once to unlock one-tap Barangay &amp; City Hall requests.
                                </template>
                            </p>
                            <p v-if="user?.email && !verified" class="mt-1.5 truncate text-xs text-white/60">Signed in as {{ user.email }}</p>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap gap-2.5">
                        <Link v-if="verified" :href="route('documents.index')"
                              class="mac-accent-btn inline-flex items-center gap-1.5 rounded-2xl px-4 py-2.5 text-sm font-extrabold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            Request document <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link v-else :href="route('profile.edit')"
                              class="mac-accent-btn inline-flex items-center gap-1.5 rounded-2xl px-4 py-2.5 text-sm font-extrabold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            {{ rejectionRemarks || !hasValidId ? 'Update ID & Info' : 'View Profile & ID' }} <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('explore.index')"
                              class="inline-flex items-center gap-1.5 rounded-2xl border border-white/25 bg-white/15 px-4 py-2.5 text-sm font-semibold text-white backdrop-blur-md transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            Look for Places to Visit?
                        </Link>
                    </div>
                </div>

                <!-- 3-milestone glass progress bar -->
                <div class="relative mt-5 grid grid-cols-3 gap-2 rounded-2xl border border-white/15 bg-white/10 p-2.5 text-[11px] backdrop-blur-md sm:text-xs">
                    <div class="flex items-center gap-1.5 font-semibold text-emerald-200">
                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-400/25 text-emerald-200 ring-1 ring-emerald-300/30">
                            <Check class="h-3 w-3" aria-hidden="true" />
                        </span>
                        <span class="truncate">Signed up</span>
                    </div>
                    <div :class="['flex items-center gap-1.5 font-semibold', verified ? 'text-emerald-200' : 'text-amber-200']">
                        <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ring-1', verified ? 'bg-emerald-400/25 text-emerald-200 ring-emerald-300/30' : 'bg-amber-400/25 text-amber-100 ring-amber-300/40']">
                            <Check v-if="verified" class="h-3 w-3" aria-hidden="true" />
                            <template v-else>2</template>
                        </span>
                        <span class="truncate">ID review</span>
                    </div>
                    <div :class="['flex items-center gap-1.5 font-semibold', verified ? 'text-white' : 'text-white/55']">
                        <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ring-1', verified ? 'bg-white/25 text-white ring-white/40' : 'bg-white/10 text-white/55 ring-white/15']">3</span>
                        <span class="truncate">One-tap</span>
                    </div>
                </div>

                <!-- Spectrum accent strip -->
                <div class="ns-spectrum-line absolute inset-x-0 bottom-0 h-1" aria-hidden="true"></div>
            </section>

            <!-- Promotional Teaser Strip for Unverified Citizens -->
            <section v-if="!verified" aria-label="What unlocks after verification" class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3.5">
                <div class="relative overflow-hidden rounded-2xl bg-[#0a45ad] p-3.5 text-white shadow-card ring-1 ring-inset ring-white/20">
                    <img src="/images/services/sectoral-id.jpg" alt="" aria-hidden="true"
                         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-35" />
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(155deg,rgba(7,47,120,0.92)_0%,rgba(10,69,173,0.84)_65%,rgba(18,96,224,0.75)_100%)]" aria-hidden="true"></div>
                    <Sparkles class="pointer-events-none absolute -bottom-2 -right-2 h-14 w-14 text-white/10" aria-hidden="true" />
                    <div class="relative">
                        <span class="inline-flex rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider backdrop-blur-sm">Coming up</span>
                        <p class="mt-2 text-sm font-extrabold leading-snug">One-Tap Clearances</p>
                        <p class="mt-0.5 text-[11px] leading-snug text-white/85">Auto-filled profile &amp; Valid ID on every request</p>
                    </div>
                </div>

                <div class="relative overflow-hidden rounded-2xl bg-[#1e214d] p-3.5 text-white shadow-card ring-1 ring-inset ring-white/20">
                    <img src="/images/services/assistance-aid.jpg" alt="" aria-hidden="true"
                         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-35" />
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(145deg,rgba(41,87,234,0.88)_0%,rgba(111,91,178,0.82)_100%)]" aria-hidden="true"></div>
                    <BadgeCheck class="pointer-events-none absolute -bottom-2 -right-2 h-14 w-14 text-white/10" aria-hidden="true" />
                    <div class="relative">
                        <span class="inline-flex rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider backdrop-blur-sm">Instant QR</span>
                        <p class="mt-2 text-sm font-extrabold leading-snug">Official Print &amp; QR</p>
                        <p class="mt-0.5 text-[11px] leading-snug text-white/85">Claim hall-printed certificates with tamper-proof QR verification</p>
                    </div>
                </div>

                <Link :href="route('news.index')"
                      class="group relative col-span-2 flex items-center justify-between gap-3 overflow-hidden rounded-2xl bg-[#4c2452] p-3.5 text-white shadow-card ring-1 ring-inset ring-white/20 transition hover:-translate-y-0.5 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:col-span-1 sm:flex-col sm:items-start sm:justify-between">
                    <img src="/images/naga/plaza-monument.webp" alt="" aria-hidden="true"
                         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-40 transition-transform duration-300 group-hover:scale-105" />
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(135deg,rgba(221,97,97,0.88)_0%,rgba(130,92,167,0.84)_100%)]" aria-hidden="true"></div>
                    <Newspaper class="pointer-events-none absolute -bottom-3 -right-3 h-16 w-16 text-white/10 transition-transform group-hover:scale-110" aria-hidden="true" />
                    <div class="relative">
                        <span class="inline-flex rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider backdrop-blur-sm">Open now</span>
                        <p class="mt-1.5 text-sm font-extrabold leading-snug">City News &amp; Advisories</p>
                        <p class="mt-0.5 text-[11px] leading-snug text-white/85">Schedules, ordinances &amp; market updates</p>
                    </div>
                    <span class="relative inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/20 backdrop-blur-md transition group-hover:bg-white/30 sm:mt-2 sm:h-7 sm:w-auto sm:gap-1 sm:px-2.5 sm:text-[11px] sm:font-bold">
                        <span class="hidden sm:inline">Read news</span>
                        <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5 sm:h-3.5 sm:w-3.5" aria-hidden="true" />
                    </span>
                </Link>
            </section>

            <!-- Quick jump to Latest News (verified citizens) -->
            <Link v-else :href="route('news.index')"
                  class="ns-hero-spectrum group relative flex items-center gap-3 overflow-hidden rounded-2xl p-4 text-white ring-1 ring-inset ring-white/25 transition hover:-translate-y-0.5 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/20 backdrop-blur-md ring-1 ring-white/25">
                    <Newspaper class="h-5 w-5 text-white" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-extrabold">Latest city news &amp; advisories</span>
                    <span class="block text-xs text-white/80">Announcements, ordinances, and service schedules</span>
                </span>
                <ArrowRight class="h-4 w-4 shrink-0 text-white/85 transition group-hover:translate-x-0.5" aria-hidden="true" />
            </Link>

            <!-- Segmented tabs with animated sliding indicator -->
            <div class="sticky top-2 z-20 md:static" role="tablist" aria-label="Guide sections">
                <div class="mac-window relative grid grid-cols-2 rounded-2xl p-1.5">
                    <span aria-hidden="true"
                          class="ns-hero-spectrum pointer-events-none absolute bottom-1.5 left-1.5 top-1.5 w-[calc(50%-0.375rem)] rounded-xl shadow-md transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                          :class="tab === 'guidelines' ? 'translate-x-full' : 'translate-x-0'" />
                    <button v-for="t in tabs" :key="t.key" type="button" role="tab" :id="`tab-${t.key}`"
                            :aria-selected="tab === t.key" :aria-controls="`panel-${t.key}`" @click="setTab(t.key)"
                            class="relative z-10 flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:text-sm"
                            :class="tab === t.key ? 'text-white' : 'text-slate-600 hover:text-ns-ink'">
                        <component :is="t.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ t.label }}</span>
                    </button>
                </div>
            </div>

            <Transition mode="out-in"
                        enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
                        enter-from-class="opacity-0 translate-y-2"
                        enter-to-class="opacity-100 translate-y-0"
                        leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                        leave-from-class="opacity-100 translate-y-0"
                        leave-to-class="opacity-0 -translate-y-1">
                <!-- HOW TO REQUEST (STEP-BY-STEP JOURNEY) -->
                <section v-if="tab === 'howto'" id="panel-howto" role="tabpanel" aria-labelledby="tab-howto" class="space-y-5">
                <!-- Detailed 6-step walkthrough -->
                <div class="mac-window rounded-[1.75rem] p-5 sm:p-6">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-ns-mist pb-4">
                        <div>
                            <h2 class="text-base font-extrabold text-ns-ink sm:text-lg">6 clear steps from signup to claim</h2>
                            <p class="mt-0.5 text-xs text-slate-500">Follow each step in order so your request moves smoothly without delays.</p>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full bg-ns-mist px-3 py-1 text-xs font-semibold text-ns-navy">
                            <Clock class="h-3.5 w-3.5" aria-hidden="true" /> Approx. 2–5 min to apply
                        </span>
                    </div>

                    <ol class="mt-5">
                        <li v-for="(s, i) in steps" :key="s.title" class="group relative pb-5 pl-12 last:pb-0">
                            <span v-if="i < steps.length - 1" class="absolute bottom-0 left-[15px] top-9 w-0.5 rounded bg-gradient-to-b from-ns-violet/30 to-ns-mist" aria-hidden="true"></span>
                            <span class="absolute left-0 top-0 flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold shadow-sm transition-transform duration-200 group-hover:scale-105 motion-reduce:transition-none"
                                  :class="i === 0 && verified ? 'bg-emerald-500 text-white' : i === 0 ? 'bg-ns-coral text-white ring-2 ring-rose-300/60' : 'ns-hero-spectrum text-white'">
                                <Check v-if="i === 0 && verified" class="h-4 w-4" aria-hidden="true" /><template v-else>{{ i + 1 }}</template>
                            </span>

                            <div class="rounded-2xl border border-ns-mist bg-ns-canvas/80 p-3.5 transition-all duration-200 group-hover:border-ns-violet/35 group-hover:bg-white group-hover:shadow-sm sm:p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-extrabold text-ns-ink sm:text-base">{{ s.title }}</p>
                                        <span v-if="i === 0 && verified" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">Completed</span>
                                        <span v-else-if="i === 0" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">In progress</span>
                                    </div>
                                    <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-slate-500 ring-1 ring-ns-mist">{{ s.where }}</span>
                                </div>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ s.text }}</p>
                                <p class="mt-2.5 flex items-start gap-1.5 rounded-xl bg-violet-50/75 px-3 py-2 text-xs text-slate-700 ring-1 ring-violet-200/70">
                                    <Sparkles class="mt-0.5 h-3.5 w-3.5 shrink-0 text-ns-violet" aria-hidden="true" />
                                    <span><strong class="font-semibold text-ns-ink">Tip:</strong> {{ s.tip }}</span>
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>

                <!-- Barangay vs City Hall comparison -->
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="o in officeComparison" :key="o.title" class="mac-window rounded-[1.75rem] p-5">
                        <div class="flex items-center gap-3">
                            <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', o.tone]">
                                <component :is="o.icon" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h3 class="text-sm font-extrabold text-ns-ink">{{ o.title }}</h3>
                                <p class="text-xs text-slate-500">{{ o.badge }}</p>
                            </div>
                        </div>
                        <ul class="mt-3.5 space-y-2 border-t border-ns-mist pt-3 text-xs leading-relaxed text-slate-600">
                            <li v-for="pt in o.points" :key="pt" class="flex items-start gap-2">
                                <Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-ns-violet" aria-hidden="true" />
                                <span>{{ pt }}</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Interactive requirement checklist -->
                <div class="mac-window rounded-[1.75rem] p-5 sm:p-6">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h2 class="text-base font-extrabold text-ns-ink sm:text-lg">Requirement checklist by document</h2>
                            <p class="mt-0.5 text-xs text-slate-500">Tap any certificate or permit to see what files to prepare before starting.</p>
                        </div>
                        <span v-if="entries.length" class="text-xs font-semibold text-slate-400">{{ entries.length }} document types</span>
                    </div>

                    <p v-if="!entries.length" class="mt-4 rounded-2xl bg-ns-canvas p-4 text-sm text-slate-500">Requirement lists will appear here soon.</p>

                    <template v-else>
                        <div v-if="entries.length > 4" class="relative mt-4">
                            <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input v-model="q" type="search" placeholder="Search a document (e.g. Barangay Clearance, Business Permit…)" aria-label="Find a document"
                                   class="w-full rounded-xl border-ns-mist py-2.5 pl-10 pr-10 text-sm focus:border-ns-violet focus:ring-ns-violet" />
                            <button v-if="q" type="button" aria-label="Clear" @click="q = ''"
                                    class="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-500 hover:bg-ns-mist">
                                <X class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>

                        <p v-if="!filtered.length" class="mt-4 rounded-2xl bg-ns-canvas p-4 text-center text-sm text-slate-500">No document matches “{{ q }}”.</p>

                        <div class="mt-4 space-y-2.5">
                            <div v-for="[type, items] in filtered" :key="type"
                                 class="overflow-hidden rounded-2xl border transition-colors"
                                 :class="openType === type ? 'border-ns-violet/40 bg-ns-mist' : 'border-ns-mist bg-white'">
                                <button type="button" :id="`req-btn-${slug(type)}`" :aria-expanded="openType === type" :aria-controls="`req-${slug(type)}`"
                                        @click="toggle(type)"
                                        class="flex w-full items-center gap-3 p-3.5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ns-violet">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-ns-mist text-ns-navy">
                                        <FileText class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-bold leading-snug text-ns-ink">{{ type }}</span>
                                        <span class="block text-xs text-slate-500">
                                            {{ items.length }} {{ items.length === 1 ? 'requirement' : 'requirements' }}<template v-if="requiredCount(items) !== items.length"> · {{ requiredCount(items) }} required</template>
                                        </span>
                                    </span>
                                    <ChevronDown class="h-5 w-5 shrink-0 text-ns-violet transition-transform duration-200 motion-reduce:transition-none"
                                                 :class="openType === type ? 'rotate-180' : ''" aria-hidden="true" />
                                </button>

                                <div :id="`req-${slug(type)}`" role="region" :aria-labelledby="`req-btn-${slug(type)}`"
                                     class="grid transition-[grid-template-rows] duration-200 motion-reduce:transition-none"
                                     :class="openType === type ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                                     :inert="openType === type ? undefined : ''">
                                    <div class="overflow-hidden">
                                        <ul class="space-y-3 border-t border-ns-mist bg-white px-4 py-3.5">
                                            <li v-for="r in items" :key="r.name" class="flex items-start gap-2.5">
                                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full"
                                                      :class="r.is_required ? 'bg-ns-navy text-white' : 'bg-slate-200 text-slate-600'">
                                                    <Check class="h-3 w-3" aria-hidden="true" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-ns-ink">
                                                        {{ r.name }}
                                                        <span v-if="!r.is_required" class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">Optional</span>
                                                        <span v-if="r.kind === 'issued_document'"
                                                              class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                                                            <Link2 class="h-3 w-3" aria-hidden="true" /> Link your approved NagaSync document
                                                        </span>
                                                    </p>
                                                    <p v-if="r.description" class="mt-0.5 text-xs leading-relaxed text-slate-600 sm:text-sm">{{ r.description }}</p>
                                                </div>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Interactive FAQ Accordion -->
                <div class="mac-window rounded-[1.75rem] p-5 sm:p-6">
                    <h2 class="flex items-center gap-2 text-base font-extrabold text-ns-ink sm:text-lg">
                        <HelpCircle class="h-4 w-4 text-ns-violet" aria-hidden="true" /> Common questions
                    </h2>
                    <div class="mt-3.5 space-y-2">
                        <div v-for="(f, idx) in faqs" :key="f.q"
                             class="overflow-hidden rounded-2xl border transition-colors duration-200"
                             :class="openFaq === idx ? 'border-ns-violet/35 bg-violet-50/50' : 'border-ns-mist bg-white'">
                            <button type="button" :aria-expanded="openFaq === idx" @click="toggleFaq(idx)"
                                    class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm font-bold text-ns-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ns-violet">
                                <span>{{ f.q }}</span>
                                <ChevronDown class="h-4 w-4 shrink-0 text-ns-violet transition-transform duration-200 motion-reduce:transition-none"
                                             :class="openFaq === idx ? 'rotate-180' : ''" aria-hidden="true" />
                            </button>
                            <div class="grid transition-[grid-template-rows] duration-200 ease-out motion-reduce:transition-none"
                                 :class="openFaq === idx ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                                 :inert="openFaq === idx ? undefined : ''">
                                <div class="overflow-hidden">
                                    <p class="border-t border-ns-mist/80 px-4 py-3 text-xs leading-relaxed text-slate-600 sm:text-sm">{{ f.a }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Next action CTA -->
                <Link v-if="verified" :href="route('documents.index')"
                      class="ns-hero-spectrum flex items-center justify-between gap-3 rounded-[1.5rem] p-5 text-white ring-1 ring-inset ring-white/25 transition hover:brightness-105 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                    <span>
                        <span class="block text-base font-extrabold">Ready to apply? Start your request</span>
                        <span class="mt-0.5 block text-sm text-white/80">Choose a document, attach or link requirements, and track it live.</span>
                    </span>
                    <ArrowRight class="h-5 w-5 shrink-0" aria-hidden="true" />
                </Link>
            </section>

            <!-- RULES & SAFETY (GUIDELINES) -->
            <section v-else id="panel-guidelines" role="tabpanel" aria-labelledby="tab-guidelines" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-for="g in guidelines" :key="g.title"
                         class="flex items-start gap-3.5 rounded-2xl border p-4 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md motion-reduce:transition-none"
                         :class="g.alert ? 'border-red-200 bg-red-50/95 shadow-card sm:col-span-2' : 'mac-window'">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                              :class="g.alert ? 'bg-red-100 text-red-600' : 'bg-ns-mist text-ns-navy'">
                            <component :is="g.icon" class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <p class="font-bold" :class="g.alert ? 'text-red-800' : 'text-ns-ink'">{{ g.title }}</p>
                            <p class="mt-1 text-sm leading-relaxed" :class="g.alert ? 'text-red-900/80' : 'text-slate-600'">{{ g.text }}</p>
                        </div>
                    </div>
                </div>
            </section>
            </Transition>
        </div>
    </AuthenticatedLayout>
</template>
