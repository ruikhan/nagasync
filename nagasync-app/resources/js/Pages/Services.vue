<script setup>
import RequestDocumentModal from '@/Components/RequestDocumentModal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useNavigation } from '@/navigation';
import { hintFor } from '@/utils/documentForm';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Building2, ChevronRight, FileText, Landmark, LogOut, Search, Sparkles, UserRound, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

// The document request form (types, requirements, purposes...). Sent by ServicesController
// to verified citizens only; null for everyone else.
const props = defineProps({
    requestForm: { type: Object, default: null },
});

const { items, verified } = useNavigation();
const isCitizen = computed(() => usePage().props.auth.user?.role === 'citizen');

// Citizens: the "Requests" list row is replaced by one button per kind of request.
// A City Hall type with no requirements set up yet cannot be requested online, so it is shown but not clickable.
const requestSections = computed(() => {
    const form = props.requestForm;
    if (!form) return [];
    const count = (t) => form.requirements?.[t]?.length ?? 0;
    const neededCount = (t) => (form.requirements?.[t] ?? []).filter((r) => r.is_required && !form.profileSatisfied?.[r.id]).length;
    return [
        { key: 'barangay', title: 'Barangay requests', icon: Landmark, tone: 'bg-ns-orange/20',
          types: (form.groups?.barangay ?? []).map((type) => ({ type, requirements: count(type), uploadsNeeded: neededCount(type), ready: true })) },
        { key: 'city_hall', title: 'Municipal City Hall', icon: Building2, tone: 'bg-ns-teal/25',
          types: (form.groups?.city ?? []).map((type) => ({ type, requirements: count(type), uploadsNeeded: neededCount(type), ready: count(type) > 0 })) },
    ].filter((sec) => sec.types.length);
});
const showRequestGrid = computed(() => isCitizen.value && verified.value && requestSections.value.length > 0);

// The request form opens in a popup instead of sending the resident to the Documents page
const request = ref({ open: false, type: null });
const openRequest = (type) => { request.value = { open: true, type }; };
const closeRequest = () => { request.value = { ...request.value, open: false }; };

// What each menu item is for, shown under its name
const DESC = {
    guide: 'News, guidelines and how to request',
    documents: 'Request and track barangay documents',
    assistance: 'Apply for Educational Assistance and AICS crisis aid',
    sectoral: 'Senior Citizen, PWD & Solo Parent Digital QR IDs',
    queue: 'Review incoming document requests',
    'assistance-queue': 'Endorse, assess (GIS) and approve assistance grants',
    'sectoral-queue': 'Validate Senior, PWD & Solo Parent IDs and PVC queue',
    counter: 'Collect payment and release documents',
    residents: 'Verify resident accounts',
    households: 'Manage household profiles, LRNs and hazard tags',
    payments: 'Collect and review municipal fees',
    emergency: 'Send a GPS-tagged emergency alert',
    dispatch: 'Respond to emergency alerts',
    relief: 'DRRMO hazard profiling, damage tagging & QR relief waves',
    treasury: 'Payments ledger',
    disbursements: 'Release educational grants & AICS Guarantee Letters',
    payrolls: 'Quarterly social pension payrolls for indigent Seniors & PWDs',
    market: 'Today\'s prices in the public market',
    prices: 'Enter market prices',
    polls: 'Have your say on local concerns',
    explore: 'Browse local businesses',
    mybiz: 'Manage business listings',
    bizreview: 'Review business listings',
    command: 'Live city-wide overview',
    users: 'Create and manage staff and citizen accounts',
    'manage-polls': 'Create and publish polls',
};

const GROUPS = [
    { title: 'Requests', keys: ['documents', 'assistance', 'sectoral', 'queue', 'assistance-queue', 'sectoral-queue', 'counter', 'residents', 'households'] },
    { title: 'Payments & Safety', keys: ['payments', 'emergency', 'dispatch', 'treasury', 'disbursements', 'payrolls'] },
    { title: 'Community', keys: ['guide', 'market', 'polls', 'explore', 'mybiz', 'bizreview', 'prices'] },
    { title: 'Administration', keys: ['command', 'users', 'manage-polls'] },
];

// Only what the signed-in role can open: the list comes from the same role-filtered navigation
const groups = computed(() => {
    const used = new Set(['dashboard']);
    const out = GROUPS.map((g) => ({
        title: g.title,
        rows: g.keys.map((k) => { used.add(k); return items.value.find((i) => i.key === k); }).filter(Boolean),
    }));
    const rest = items.value.filter((i) => !used.has(i.key));
    if (rest.length) out.push({ title: 'Other', rows: rest });
    return out.filter((g) => g.rows.length);
});

const row = 'flex items-center gap-3 px-4 py-3.5 transition duration-150 hover:bg-slate-900/[0.04] active:bg-slate-900/[0.07] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4a59d0]';

const searchQuery = ref('');
const activeTab = ref('all');
const pickerDesk = ref(null); // 'barangay' | 'city_hall' | null
const pickerSearch = ref('');

watch(pickerDesk, (val) => {
    if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle('overflow-hidden', !!val);
    }
});
onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.documentElement.classList.remove('overflow-hidden');
    }
});

const openDeskPicker = (deskKey) => {
    pickerSearch.value = '';
    pickerDesk.value = deskKey;
};
const closeDeskPicker = () => {
    pickerDesk.value = null;
};
const pickRequestType = (type) => {
    pickerDesk.value = null;
    openRequest(type);
};

const activePickerSection = computed(() =>
    requestSections.value.find((sec) => sec.key === pickerDesk.value) ?? null
);
const activePickerTypes = computed(() => {
    const sec = activePickerSection.value;
    if (!sec) return [];
    const q = pickerSearch.value.trim().toLowerCase();
    return q
        ? sec.types.filter((t) => t.type.toLowerCase().includes(q) || hintFor(t.type).toLowerCase().includes(q))
        : sec.types;
});

const DESK_META = {
    barangay: {
        eyebrow: 'Barangay Desk',
        title: 'Barangay',
        subtitle: 'Clearances, Residency, Indigency, Jobseeker & Business Clearance',
        image: '/images/naga/barangay_hall.jpg',
        badgeClass: 'bg-[#dd6161]/15 text-[#b95f7b] ring-[#dd6161]/30',
        iconBg: 'bg-gradient-to-br from-[#dd6161]/20 to-[#825ca7]/20 text-[#945d97] ring-1 ring-[#dd6161]/25',
    },
    city_hall: {
        eyebrow: 'Municipal Desk',
        title: 'Municipal City Hall',
        subtitle: 'Business Permits, Cedula, Sanitary, Building & Civil Registry',
        image: '/images/naga/city-hall.webp',
        badgeClass: 'bg-[#4a59d0]/15 text-[#2957ea] ring-[#4a59d0]/30',
        iconBg: 'bg-gradient-to-br from-[#825ca7]/20 to-[#2957ea]/20 text-[#4a59d0] ring-1 ring-[#4a59d0]/25',
    },
};

const SERVICE_TABS = computed(() => {
    if (showRequestGrid.value) {
        return [
            { key: 'all', label: 'All' },
            { key: 'desks', label: 'Document Desks' },
            { key: 'aid', label: 'Aid & IDs' },
            { key: 'community', label: 'Community' },
        ];
    }
    return [
        { key: 'all', label: 'All' },
        ...groups.value.map((g) => ({ key: g.title, label: g.title })),
    ];
});

const matchesQuery = (text) => !searchQuery.value.trim()
    || String(text).toLowerCase().includes(searchQuery.value.trim().toLowerCase());

const filteredRequestSections = computed(() => {
    if (showRequestGrid.value && !['all', 'desks'].includes(activeTab.value)) {
        return [];
    }
    return requestSections.value
        .map((sec) => ({
            ...sec,
            meta: DESK_META[sec.key] ?? { title: sec.title, subtitle: '', image: '/images/naga/city-hall.webp' },
            matchingTypes: sec.types.filter((t) => matchesQuery(t.type) || matchesQuery(sec.title) || matchesQuery(DESK_META[sec.key]?.title ?? '')),
        }))
        .filter((sec) => !searchQuery.value.trim() || sec.matchingTypes.length > 0);
});

const ITEM_IMAGES = {
    documents: '/images/services/request-document.jpg',
    guide: '/images/naga/porta-mariae.webp',
    assistance: '/images/services/assistance-aid.jpg',
    sectoral: '/images/services/sectoral-id.jpg',
    market: '/images/services/market-prices.jpg',
    polls: '/images/naga/plaza-monument.webp',
    explore: '/images/services/explore-market.jpg',
};

const citizenAidItems = computed(() => {
    if (!isCitizen.value) return [];
    const keys = ['documents', 'assistance', 'sectoral'];
    return keys
        .map((k) => items.value.find((i) => i.key === k))
        .filter(Boolean)
        .filter((i) => matchesQuery(i.label) || matchesQuery(DESC[i.key] ?? ''));
});

const filteredGroups = computed(() => {
    return groups.value
        .filter((g) => !(showRequestGrid.value && g.title === 'Requests'))
        .filter((g) => {
            if (activeTab.value === 'all') return true;
            if (showRequestGrid.value) {
                return activeTab.value === 'community' && g.title === 'Community';
            }
            return g.title === activeTab.value;
        })
        .map((g) => ({
            ...g,
            rows: g.rows.filter((i) => matchesQuery(i.label) || matchesQuery(DESC[i.key] ?? '')),
        }))
        .filter((g) => g.rows.length > 0);
});
</script>

<template>
    <Head title="Services" />

    <AuthenticatedLayout>
        <template #header>Services</template>

        <div class="mx-auto max-w-4xl space-y-5 pb-24 md:pb-8">
            <!-- Filter & Ref 1 Solid-Pill Segmented Category Control -->
            <section :class="['ns-enter rounded-[1.75rem] p-4', isCitizen ? 'cz-glass-card' : 'mac-window']">
                <div class="relative">
                    <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Filter clearances, business permits, AICS aid, or sectoral IDs..."
                        :class="['w-full rounded-full py-2.5 pl-11 pr-4 text-sm transition',
                                 isCitizen ? 'cz-input' : 'border-slate-200/90 bg-white/80 text-ns-ink placeholder:text-slate-400 focus:border-[#4a59d0] focus:bg-white focus:ring-2 focus:ring-[#4a59d0]/25']"
                    />
                </div>
                <div role="tablist" aria-label="Service category filter"
                     :class="['mt-3 flex gap-1 overflow-x-auto rounded-full p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
                              isCitizen ? 'cz-tab-track' : 'border border-slate-200/70 bg-slate-100/90']">
                    <button
                        v-for="tab in SERVICE_TABS"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        @click="activeTab = tab.key"
                        class="flex-1 shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-[11px] font-bold transition-all duration-200 sm:flex-initial sm:px-4 sm:text-xs"
                        :class="activeTab === tab.key
                            ? (isCitizen ? 'cz-tab-active' : 'mac-accent-btn shadow-sm')
                            : (isCitizen ? 'text-slate-300 hover:text-white' : 'text-slate-600 hover:bg-white/70 hover:text-ns-ink')"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </section>

            <!-- Citizens: 2 Desk Buttons (Barangay & Municipal City Hall) -> Opens Request Picker Popup -->
            <div v-if="showRequestGrid" class="space-y-6">
                <section v-if="filteredRequestSections.length" aria-label="Document Request Desks">
                    <div class="mb-2.5 flex items-center justify-between px-1">
                        <h2 class="ns-section-title text-xs font-bold uppercase tracking-widest">Document Request Desks</h2>
                        <span class="ns-count-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold">
                            2 Desks
                        </span>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <button
                            v-for="sec in filteredRequestSections"
                            :key="sec.key"
                            type="button"
                            aria-haspopup="dialog"
                            @click="openDeskPicker(sec.key)"
                            class="mac-window ns-enter group flex w-full flex-col overflow-hidden rounded-[1.5rem] text-left hover:-translate-y-1 hover:shadow-xl active:scale-[0.985] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-royal"
                        >
                            <div class="relative h-28 w-full overflow-hidden bg-slate-100 sm:h-32">
                                <img :src="sec.meta.image" alt="" aria-hidden="true"
                                     class="h-full w-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none" />
                                <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_20%,rgba(22,22,46,0.55)_100%)]" aria-hidden="true"></div>
                                <span class="absolute left-3 top-3 flex h-9 w-9 items-center justify-center rounded-xl bg-white/90 text-[#0a0a0f] shadow-sm backdrop-blur-md ring-1 ring-white/80 transition-transform duration-200 group-hover:scale-105">
                                    <component :is="sec.icon" class="h-4 w-4" aria-hidden="true" />
                                </span>
                                <span :class="['absolute right-3 top-3 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-bold',
                                               isCitizen ? 'bg-white text-[#0a0a0f] shadow-md' : 'mac-accent-btn']">
                                    {{ sec.types.length }} services
                                    <ArrowRight class="h-3 w-3 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                                </span>
                            </div>
                            <div class="flex flex-1 flex-col justify-center px-4 py-3.5">
                                <span class="block text-base font-extrabold tracking-tight text-ns-ink">{{ sec.meta.title }}</span>
                                <span class="mt-0.5 block text-xs leading-snug text-slate-600">{{ sec.meta.subtitle }}</span>
                            </div>
                        </button>
                    </div>
                </section>

                <!-- Dedicated Social Welfare, Digital IDs & Tracking Category (Apple/eGov Split Cards) -->
                <section v-if="(activeTab === 'all' || activeTab === 'aid') && citizenAidItems.length" aria-label="Aid, Digital IDs & Tracking">
                    <div class="mb-2.5 flex items-center justify-between px-1">
                        <h2 class="ns-section-title text-xs font-bold uppercase tracking-widest">Aid, Digital IDs &amp; Tracking</h2>
                        <span class="ns-count-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold">
                            {{ citizenAidItems.length }}
                        </span>
                    </div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <Link v-for="i in citizenAidItems" :key="i.key" :href="route(i.route)"
                              class="mac-window ns-enter group flex flex-col overflow-hidden rounded-[1.45rem] hover:-translate-y-1 hover:shadow-lg active:scale-[0.985]">
                            <div class="relative h-24 w-full overflow-hidden bg-slate-100 sm:h-28">
                                <img v-if="ITEM_IMAGES[i.key]" :src="ITEM_IMAGES[i.key]" alt="" aria-hidden="true"
                                     class="h-full w-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none" />
                                <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_25%,rgba(22,22,46,0.45)_100%)]" aria-hidden="true"></div>
                                <span class="absolute left-2.5 top-2.5 flex h-8 w-8 items-center justify-center rounded-xl bg-white/90 text-[#0a0a0f] shadow-sm backdrop-blur-md ring-1 ring-white/80 transition-transform duration-200 group-hover:scale-105">
                                    <component :is="i.icon" class="h-4 w-4" aria-hidden="true" />
                                </span>
                                <span :class="['absolute right-2.5 top-2.5 flex h-6 w-6 items-center justify-center rounded-full',
                                               isCitizen ? 'bg-white text-[#0a0a0f] shadow-md' : 'mac-accent-btn']">
                                    <ArrowRight class="h-3.5 w-3.5 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                                </span>
                            </div>
                            <div class="flex flex-1 flex-col justify-center px-3.5 py-2.5">
                                <span class="block text-[13px] font-extrabold leading-tight tracking-tight text-ns-ink">{{ i.label }}</span>
                                <span v-if="DESC[i.key]" class="mt-0.5 block text-[11px] font-medium leading-snug text-slate-600">{{ DESC[i.key] }}</span>
                            </div>
                        </Link>
                    </div>
                </section>
            </div>

            <section v-for="g in filteredGroups" :key="g.title" :aria-label="g.title">
                <div class="mb-2.5 flex items-center justify-between px-1">
                    <h2 class="ns-section-title text-xs font-bold uppercase tracking-widest">{{ g.title }}</h2>
                    <span class="ns-count-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold">
                        {{ g.rows.length }}
                    </span>
                </div>
                <div v-if="isCitizen && g.title === 'Community'" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <Link v-for="i in g.rows" :key="i.key" :href="route(i.route)"
                          class="mac-window ns-enter group flex flex-col overflow-hidden rounded-[1.45rem] hover:-translate-y-1 hover:shadow-lg active:scale-[0.985]">
                        <div class="relative h-24 w-full overflow-hidden bg-slate-100 sm:h-28">
                            <img v-if="ITEM_IMAGES[i.key]" :src="ITEM_IMAGES[i.key]" alt="" aria-hidden="true"
                                 class="h-full w-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none" />
                            <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_25%,rgba(22,22,46,0.45)_100%)]" aria-hidden="true"></div>
                            <span class="absolute left-2.5 top-2.5 flex h-8 w-8 items-center justify-center rounded-xl bg-white/90 text-[#0a0a0f] shadow-sm backdrop-blur-md ring-1 ring-white/80 transition-transform duration-200 group-hover:scale-105">
                                <component :is="i.icon" class="h-4 w-4" aria-hidden="true" />
                            </span>
                            <span class="absolute right-2.5 top-2.5 flex h-6 w-6 items-center justify-center rounded-full bg-white text-[#0a0a0f] shadow-md">
                                <ArrowRight class="h-3.5 w-3.5 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                            </span>
                        </div>
                        <div class="flex flex-1 flex-col justify-center px-3.5 py-2.5">
                            <span class="block text-[13px] font-extrabold leading-tight tracking-tight text-ns-ink">{{ i.label }}</span>
                            <span v-if="DESC[i.key]" class="mt-0.5 block text-[11px] font-medium leading-snug text-slate-600">{{ DESC[i.key] }}</span>
                        </div>
                    </Link>
                </div>
                <ul v-else class="mac-window divide-y divide-slate-200/70 overflow-hidden rounded-[1.45rem]">
                    <li v-for="i in g.rows" :key="i.key">
                        <Link :href="route(i.route)" :class="row">
                            <img v-if="ITEM_IMAGES[i.key]" :src="ITEM_IMAGES[i.key]" alt="" aria-hidden="true"
                                 class="h-11 w-11 shrink-0 rounded-2xl object-cover ring-1 ring-black/5 shadow-sm" />
                            <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[linear-gradient(135deg,rgba(221,97,97,0.14),rgba(74,89,208,0.14))] text-[#4a59d0]">
                                <component :is="i.icon" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-bold text-ns-ink">{{ i.label }}</span>
                                <span v-if="DESC[i.key]" class="block text-xs text-slate-600">{{ DESC[i.key] }}</span>
                            </span>
                            <ChevronRight class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                        </Link>
                    </li>
                </ul>
            </section>

            <section aria-label="Account">
                <h2 class="ns-section-title mb-2.5 px-1 text-xs font-bold uppercase tracking-widest">Account</h2>
                <ul class="mac-window divide-y divide-slate-200/70 overflow-hidden rounded-[1.45rem]">
                    <li>
                        <Link :href="route('profile.edit')" :class="row">
                            <UserRound class="h-5 w-5 text-[#4a59d0]" aria-hidden="true" />
                            <span class="flex-1 text-sm font-semibold text-ns-ink">Profile</span>
                            <ChevronRight class="h-4 w-4 text-slate-400" aria-hidden="true" />
                        </Link>
                    </li>
                    <li>
                        <Link :href="route('logout')" method="post" as="button" :class="[row, 'w-full text-left']">
                            <LogOut class="h-5 w-5 text-[#dd6161]" aria-hidden="true" />
                            <span class="flex-1 text-sm font-semibold text-ns-ink">Log out</span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Apple-Premium Desk Request Picker Sheet (Barangay / Municipal City Hall) -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="pickerDesk && activePickerSection"
                     class="fixed inset-0 z-[60] flex items-end justify-center bg-[#0c0820]/50 backdrop-blur-xl sm:items-center sm:p-6"
                     role="dialog"
                     aria-modal="true"
                     :aria-label="DESK_META[pickerDesk]?.title ?? activePickerSection.title"
                     @keydown.esc.stop="closeDeskPicker"
                     @click.self="closeDeskPicker">
                    <div class="ns-sheet-enter flex max-h-[90dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-[2rem] border border-white/85 bg-[#f5f6fc] text-ns-ink shadow-mac-sheet ring-1 ring-white/50 sm:rounded-[2rem]">
                        <div class="ns-spectrum-line hidden h-1 sm:block" aria-hidden="true"></div>
                        <!-- Mobile grabber pill -->
                        <div class="flex justify-center bg-white/90 pt-2.5 sm:hidden" aria-hidden="true">
                            <span class="h-1 w-10 rounded-full bg-slate-300/90"></span>
                        </div>

                        <!-- Frosted Cupertino Header with subtle desk backdrop -->
                        <div class="relative shrink-0 overflow-hidden border-b border-slate-200/80 bg-white/95 px-5 pb-4 pt-3.5 backdrop-blur-xl sm:px-6 sm:pt-5">
                            <img :src="DESK_META[pickerDesk]?.image" alt="" aria-hidden="true"
                                 class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-[0.07]" />
                            <div class="relative flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3.5">
                                    <span :class="['flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl shadow-sm', DESK_META[pickerDesk]?.iconBg ?? 'bg-ns-violet/15 text-ns-violet']">
                                        <component :is="activePickerSection.icon" class="h-6 w-6" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider ring-1', DESK_META[pickerDesk]?.badgeClass ?? 'bg-ns-mist text-ns-navy ring-ns-mist']">
                                                <Sparkles class="h-2.5 w-2.5" aria-hidden="true" />
                                                {{ DESK_META[pickerDesk]?.eyebrow ?? 'Document Desk' }}
                                            </span>
                                            <span class="text-[11px] font-semibold text-slate-500">
                                                {{ activePickerSection.types.filter((t) => t.ready).length }} available online
                                            </span>
                                        </div>
                                        <h3 class="mt-1 truncate text-lg font-extrabold tracking-tight text-ns-ink sm:text-xl">
                                            {{ DESK_META[pickerDesk]?.title ?? activePickerSection.title }}
                                        </h3>
                                        <p class="mt-0.5 text-xs text-slate-500">Choose the certificate or permit you want to request.</p>
                                    </div>
                                </div>
                                <button type="button" @click="closeDeskPicker" aria-label="Close"
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100/90 text-slate-500 ring-1 ring-slate-200/80 transition hover:bg-slate-200/80 hover:text-ns-ink active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                                    <X class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>

                            <!-- Spotlight Search Bar -->
                            <div class="relative mt-4">
                                <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                                <input v-model="pickerSearch" type="search" placeholder="Search document or permit..."
                                       class="w-full rounded-2xl border border-slate-200/90 bg-slate-100/80 py-2.5 pl-10 pr-9 text-sm font-medium text-ns-ink placeholder:text-slate-400 transition focus:border-ns-violet focus:bg-white focus:outline-none focus:ring-2 focus:ring-ns-violet/20" />
                                <button v-if="pickerSearch" type="button" @click="pickerSearch = ''" aria-label="Clear search"
                                        class="absolute right-2.5 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded-full bg-slate-200/80 text-slate-500 transition hover:bg-slate-300 hover:text-ns-ink">
                                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <!-- Scrollable Inset Card List -->
                        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] sm:px-6">
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <template v-for="t in activePickerTypes" :key="t.type">
                                    <button v-if="t.ready" type="button" @click="pickRequestType(t.type)"
                                            class="group flex items-center gap-3.5 rounded-[1.25rem] border border-slate-200/85 bg-white p-3.5 text-left shadow-[0_2px_10px_-4px_rgba(15,12,41,0.07)] transition duration-200 hover:-translate-y-0.5 hover:border-ns-violet/40 hover:shadow-[0_12px_26px_-10px_rgba(91,75,219,0.2)] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none">
                                        <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-transform duration-200 group-hover:scale-105', DESK_META[pickerDesk]?.iconBg ?? 'bg-ns-mist text-ns-navy']">
                                            <FileText class="h-4.5 w-4.5" aria-hidden="true" />
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <span class="block text-[14px] font-bold leading-snug tracking-tight text-ns-ink">{{ t.type }}</span>
                                            <span class="mt-0.5 line-clamp-1 block text-[11px] text-slate-500">{{ hintFor(t.type) }}</span>
                                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                                <span v-if="t.uploadsNeeded === 0 && t.requirements > 0"
                                                      class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                                    One-tap ready
                                                </span>
                                                <span v-else class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                                                    {{ t.uploadsNeeded ? `${t.uploadsNeeded} ${t.uploadsNeeded === 1 ? 'upload' : 'uploads'} needed` : 'No requirements' }}
                                                </span>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 ring-1 ring-emerald-200/80">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                                                    Online
                                                </span>
                                            </div>
                                        </div>
                                        <ChevronRight class="h-4 w-4 shrink-0 text-slate-300 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-ns-violet" aria-hidden="true" />
                                    </button>
                                    <div v-else class="flex items-center gap-3.5 rounded-[1.25rem] border border-dashed border-slate-200 bg-slate-100/80 p-3.5 opacity-75">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-200/80 text-slate-400">
                                            <FileText class="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <span class="block text-sm font-semibold text-ns-ink">{{ t.type }}</span>
                                            <span class="mt-0.5 block text-xs text-slate-500">Not available online yet</span>
                                        </div>
                                    </div>
                                </template>
                                <div v-if="!activePickerTypes.length" class="col-span-full rounded-2xl border border-slate-200/80 bg-white px-4 py-8 text-center">
                                    <p class="text-sm font-bold text-ns-ink">No matching documents</p>
                                    <p class="mt-1 text-xs text-slate-500">Try searching with another keyword.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <RequestDocumentModal v-if="requestForm" :open="request.open" :data="requestForm" :type="request.type" @close="closeRequest" />
    </AuthenticatedLayout>
</template>