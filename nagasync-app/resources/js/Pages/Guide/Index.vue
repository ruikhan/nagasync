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
        title: 'Get your residency verified',
        where: 'Barangay Hall',
        text: 'Visit your barangay desk with a valid government or school ID showing your Naga City address. Staff verify your account in person once.',
        tip: 'You only need to do this once — after verification, every online service unlocks.',
    },
    {
        title: 'Pick your document & check requirements',
        where: 'In NagaSync',
        text: 'Open Services or Activity to choose a Barangay or City Hall document, and review what files you need in the checklist below.',
        tip: 'Prepare clear photos or PDFs beforehand so your request passes review on the first try.',
    },
    {
        title: 'Submit & link existing certificates',
        where: 'Online form',
        text: 'Fill out your purpose, upload required files, or link any valid Barangay document you already earned inside NagaSync.',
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
        text: 'Free barangay documents are issued right away with a downloadable PDF and QR code. Paid requests move to the counter for payment.',
        tip: 'You can pay online (where supported) or directly at the official counter.',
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
            'Free certificates can be downloaded immediately once approved',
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
const q = ref('');
const entries = computed(() => Object.entries(props.requirements ?? {}));
const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    return term ? entries.value.filter(([type]) => type.toLowerCase().includes(term)) : entries.value;
});
const requiredCount = (items) => items.filter((r) => r.is_required).length;
const slug = (t) => String(t).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const toggle = (type) => (openType.value = openType.value === type ? null : type);
</script>

<template>
    <Head title="Citizen Guide" />
    <AuthenticatedLayout>
        <template #header>Citizen Guide</template>

        <div class="mx-auto max-w-4xl space-y-5">
            <!-- Onboarding / Readiness Banner -->
            <section class="relative overflow-hidden rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6" aria-label="Your readiness">
                <div class="absolute inset-x-0 top-0 h-1 bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div class="flex items-start gap-3.5">
                        <span :class="['flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl', verified ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700']">
                            <BadgeCheck v-if="verified" class="h-6 w-6" aria-hidden="true" />
                            <ShieldAlert v-else class="h-6 w-6" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-widest text-ns-violet">
                                {{ verified ? 'Account ready' : 'Step 1 of 6 · Residency check' }}
                            </p>
                            <h1 class="mt-0.5 text-lg font-extrabold tracking-tight text-ns-ink sm:text-xl">
                                {{ verified ? 'You are verified and ready to request documents' : 'Verify your residency to unlock document requests' }}
                            </h1>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ verified
                                    ? 'Follow the steps below anytime you need a Barangay or City Hall certificate.'
                                    : 'Visit your Barangay Hall with a valid ID showing your Naga address. While waiting, you can browse requirements, news, and market prices.' }}
                            </p>
                            <p v-if="user?.email && !verified" class="mt-1 truncate text-xs text-slate-400">Signed in as {{ user.email }}</p>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap gap-2">
                        <Link v-if="verified" :href="route('documents.index')"
                              class="inline-flex items-center gap-1.5 rounded-xl bg-ns-violet px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:opacity-95 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            Request document <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('services.index')"
                              class="inline-flex items-center gap-1.5 rounded-xl border border-ns-mist bg-ns-canvas px-4 py-2.5 text-sm font-semibold text-ns-ink transition hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            Browse services
                        </Link>
                    </div>
                </div>

                <!-- 3-milestone mini progress bar -->
                <div class="mt-5 grid grid-cols-3 gap-2 border-t border-ns-mist pt-4 text-xs">
                    <div class="flex items-center gap-2 font-semibold text-emerald-700">
                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                            <Check class="h-3 w-3" aria-hidden="true" />
                        </span>
                        <span class="truncate">1. Account created</span>
                    </div>
                    <div :class="['flex items-center gap-2 font-semibold', verified ? 'text-emerald-700' : 'text-amber-700']">
                        <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold', verified ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800']">
                            <Check v-if="verified" class="h-3 w-3" aria-hidden="true" />
                            <template v-else>2</template>
                        </span>
                        <span class="truncate">2. Barangay ID check</span>
                    </div>
                    <div :class="['flex items-center gap-2 font-semibold', verified ? 'text-ns-violet' : 'text-slate-400']">
                        <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold', verified ? 'bg-ns-mist text-ns-violet' : 'bg-slate-100 text-slate-400']">3</span>
                        <span class="truncate">3. Request &amp; claim</span>
                    </div>
                </div>
            </section>

            <!-- Quick jump to Latest News -->
            <Link :href="route('news.index')"
                  class="group flex items-center gap-3 rounded-2xl border border-ns-mist bg-white p-3.5 shadow-card transition hover:border-ns-violet/40 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ns-mist text-ns-navy">
                    <Newspaper class="h-5 w-5" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-ns-ink">Latest city news &amp; advisories</span>
                    <span class="block text-xs text-slate-500">Announcements, ordinances, and service schedules</span>
                </span>
                <ArrowRight class="h-4 w-4 shrink-0 text-ns-violet transition group-hover:translate-x-0.5" aria-hidden="true" />
            </Link>

            <!-- Segmented tabs -->
            <div class="sticky top-2 z-20 md:static" role="tablist" aria-label="Guide sections">
                <div class="grid grid-cols-2 gap-1.5 rounded-2xl border border-ns-mist bg-white p-1.5 shadow-card">
                    <button v-for="t in tabs" :key="t.key" type="button" role="tab" :id="`tab-${t.key}`"
                            :aria-selected="tab === t.key" :aria-controls="`panel-${t.key}`" @click="setTab(t.key)"
                            class="flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:text-sm"
                            :class="tab === t.key ? 'bg-ns-navy text-white shadow-sm' : 'text-slate-600 hover:bg-ns-mist hover:text-ns-ink'">
                        <component :is="t.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ t.label }}</span>
                    </button>
                </div>
            </div>

            <!-- HOW TO REQUEST (STEP-BY-STEP JOURNEY) -->
            <section v-if="tab === 'howto'" id="panel-howto" role="tabpanel" aria-labelledby="tab-howto" class="space-y-5">
                <!-- Detailed 6-step walkthrough -->
                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6">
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
                        <li v-for="(s, i) in steps" :key="s.title" class="relative pb-6 pl-12 last:pb-0">
                            <span v-if="i < steps.length - 1" class="absolute bottom-0 left-[15px] top-9 w-0.5 rounded bg-ns-mist" aria-hidden="true"></span>
                            <span class="absolute left-0 top-0 flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold shadow-sm"
                                  :class="i === 0 && verified ? 'bg-emerald-500 text-white' : i === 0 ? 'bg-ns-orange text-ns-ink' : 'bg-ns-navy text-white'">
                                <Check v-if="i === 0 && verified" class="h-4 w-4" aria-hidden="true" /><template v-else>{{ i + 1 }}</template>
                            </span>

                            <div class="rounded-2xl border border-ns-mist bg-ns-canvas p-3.5 sm:p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-extrabold text-ns-ink sm:text-base">{{ s.title }}</p>
                                        <span v-if="i === 0 && verified" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">Completed</span>
                                        <span v-else-if="i === 0" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">Start here</span>
                                    </div>
                                    <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-slate-500 ring-1 ring-ns-mist">{{ s.where }}</span>
                                </div>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ s.text }}</p>
                                <p class="mt-2.5 flex items-start gap-1.5 rounded-xl bg-white px-3 py-2 text-xs text-slate-600 ring-1 ring-ns-mist">
                                    <Sparkles class="mt-0.5 h-3.5 w-3.5 shrink-0 text-ns-violet" aria-hidden="true" />
                                    <span><strong class="font-semibold text-ns-ink">Tip:</strong> {{ s.tip }}</span>
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>

                <!-- Barangay vs City Hall comparison -->
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="o in officeComparison" :key="o.title" class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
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
                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6">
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

                <!-- Quick FAQ -->
                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6">
                    <h2 class="flex items-center gap-2 text-base font-extrabold text-ns-ink">
                        <HelpCircle class="h-4 w-4 text-ns-violet" aria-hidden="true" /> Common questions
                    </h2>
                    <dl class="mt-3 divide-y divide-ns-mist">
                        <div v-for="f in faqs" :key="f.q" class="py-3 first:pt-1 last:pb-0">
                            <dt class="text-sm font-bold text-ns-ink">{{ f.q }}</dt>
                            <dd class="mt-1 text-xs leading-relaxed text-slate-600 sm:text-sm">{{ f.a }}</dd>
                        </div>
                    </dl>
                </div>

                <!-- Next action CTA -->
                <Link v-if="verified" :href="route('documents.index')"
                      class="flex items-center justify-between gap-3 rounded-2xl bg-[linear-gradient(135deg,#2a1f6e_0%,#5b4bdb_100%)] p-5 text-white shadow-card transition hover:brightness-105 active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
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
                         class="flex items-start gap-3.5 rounded-2xl border p-4 shadow-card"
                         :class="g.alert ? 'border-red-200 bg-red-50 sm:col-span-2' : 'border-ns-mist bg-white'">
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
        </div>
    </AuthenticatedLayout>
</template>
