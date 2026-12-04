<script setup>
/**
 * Barangay & Admin Unified Household Registry:
 * groups citizens & dependents by household, tracks LRN / 4Ps / sectoral flags / hazard zones,
 * and powers walk-in kiosk registration at the barangay hall.
 */
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import InputError from '@/Components/InputError.vue';
import KpiCard from '@/Components/KpiCard.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import WalkInResidentModal from '@/Components/WalkInResidentModal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, BadgeCheck, ChevronRight, Home, Plus, Search, Trash2, UserPlus, Users, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    households: Object,
    filters: Object,
    counts: Object,
    residents: Array,
    barangays: Array,
    hazardZones: Array,
    relationships: Array,
    sectorFlags: Array,
});

const HAZARD_LABELS = {
    none: 'No hazard',
    flood: 'Flood zone',
    landslide: 'Landslide zone',
    coastal: 'Coastal hazard',
    multi: 'Multiple hazards',
};

const FLAG_LABELS = {
    senior: 'Senior Citizen',
    pwd: 'PWD',
    solo_parent: 'Solo Parent',
    '4ps_monitored': '4Ps Monitored',
    infant: 'Infant',
    bedridden: 'Bedridden',
    pregnant: 'Pregnant',
};

const REL_LABELS = {
    head: 'Head',
    spouse: 'Spouse',
    child: 'Child / Student',
    parent: 'Parent',
    sibling: 'Sibling',
    dependent: 'Dependent',
    other: 'Other',
};

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const bannerDismissed = ref(false);
watch(flashSuccess, () => { bannerDismissed.value = false; });

// ---- Search & Filters ----
const q = ref(props.filters?.q ?? '');
const filter = ref(props.filters?.filter || 'all');

const tabs = computed(() => [
    { key: 'all', label: 'All', count: props.counts?.all ?? 0 },
    { key: 'verified', label: 'Verified', count: props.counts?.verified ?? 0 },
    { key: 'unverified', label: 'Unverified', count: props.counts?.unverified ?? 0 },
    { key: '4ps', label: '4Ps', count: props.counts?.four_ps ?? 0 },
    { key: 'hazard', label: 'Hazard-tagged', count: props.counts?.hazard ?? 0 },
]);

const apply = () => router.get(route('staff.households.index'), {
    filter: filter.value === 'all' ? undefined : filter.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setFilter = (key) => { filter.value = key; apply(); };
const clearSearch = () => { q.value = ''; apply(); };

// ---- Modals ----
const walkInOpen = ref(false);
const createHouseholdOpen = ref(false);
const needsBarangaySelect = computed(() => (props.barangays?.length ?? 0) > 0);

const createForm = useForm({
    barangay_id: '',
    head_user_id: '',
    head_name: '',
    address_line: '',
    purok_zone: '',
    hazard_zone: 'none',
    is_4ps: false,
    monthly_income: '',
    verify_household: true,
});

const submitHousehold = () => {
    createForm.post(route('staff.households.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
            createForm.hazard_zone = 'none';
            createForm.verify_household = true;
            createHouseholdOpen.value = false;
        },
    });
};

// ---- Selected Household ContextPanel ----
const selectedId = ref(null);
const selected = computed(() => props.households?.data?.find((h) => h.id === selectedId.value) ?? null);
watch(() => props.households?.data, () => {
    if (selectedId.value && !selected.value) selectedId.value = null;
});

const editForm = useForm({
    address_line: '',
    purok_zone: '',
    hazard_zone: 'none',
    is_4ps: false,
    monthly_income: '',
    verified: true,
});

const memberForm = useForm({
    user_id: '',
    full_name: '',
    relationship: 'child',
    birth_date: '',
    student_lrn: '',
    sector_flags: [],
});

watch(selected, (h) => {
    editForm.clearErrors();
    memberForm.clearErrors();
    if (!h) return;
    editForm.address_line = h.address_line ?? '';
    editForm.purok_zone = h.purok_zone ?? '';
    editForm.hazard_zone = h.hazard_zone ?? 'none';
    editForm.is_4ps = !!h.is_4ps;
    editForm.monthly_income = h.monthly_income ?? '';
    editForm.verified = !!h.verified;
});

const updateHousehold = () => {
    if (!selected.value) return;
    editForm.patch(route('staff.households.update', selected.value.id), { preserveScroll: true });
};

const addMember = () => {
    if (!selected.value) return;
    memberForm.post(route('staff.households.members.store', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            memberForm.reset();
            memberForm.relationship = 'child';
            memberForm.sector_flags = [];
        },
    });
};

const removeMember = (memberId) => {
    if (!selected.value) return;
    router.delete(route('staff.households.members.destroy', [selected.value.id, memberId]), { preserveScroll: true });
};

const toggleFlag = (flag) => {
    const idx = memberForm.sector_flags.indexOf(flag);
    if (idx === -1) memberForm.sector_flags.push(flag);
    else memberForm.sector_flags.splice(idx, 1);
};
</script>

<template>
    <Head title="Household Registry" />
    <AuthenticatedLayout>
        <template #header>Household Registry</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">Unified Citizen &amp; Household Registry</p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">Households, Dependents &amp; Walk-In Kiosk</h1>
                    <p class="mt-0.5 text-sm text-slate-400">
                        Group residents into households, record student LRNs and sectoral/hazard flags, and enroll walk-in applicants.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="walkInOpen = true" class="cc-btn cc-btn-ghost">
                        <UserPlus class="h-4 w-4" aria-hidden="true" /> Walk-in resident
                    </button>
                    <button type="button" @click="createHouseholdOpen = true" class="cc-btn cc-btn-primary">
                        <Plus class="h-4 w-4" aria-hidden="true" /> Register household
                    </button>
                </div>
            </section>

            <div v-if="!bannerDismissed && flashSuccess" role="status"
                 class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm text-emerald-200">
                <span class="flex items-center gap-2 font-semibold">
                    <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                    {{ flashSuccess }}
                </span>
                <button type="button" @click="bannerDismissed = true" class="text-xs font-bold underline">Dismiss</button>
            </div>

            <!-- KPIs -->
            <section aria-label="Household summary" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Total households" :value="counts.all" hint="registered in registry" />
                <KpiCard label="Verified households" :value="counts.verified" :hint="`${counts.unverified} awaiting check`" />
                <KpiCard label="4Ps households" :value="counts.four_ps" hint="active DSWD 4Ps households" />
                <KpiCard label="Hazard-tagged" :value="counts.hazard" :tone="counts.hazard > 0 ? 'warning' : 'normal'"
                         hint="flood, landslide or coastal risk" />
            </section>

            <!-- Search & filter -->
            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search households</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search household code, address, member name, or student LRN…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="clearSearch" aria-label="Clear search"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white">
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                    <FilterTabs :model-value="filter" :tabs="tabs" label="Filter households" @update:model-value="setFilter" />
                    <span class="text-xs tabular-nums text-slate-400">
                        Showing {{ households.from ?? 0 }}–{{ households.to ?? 0 }} of {{ households.total }}
                    </span>
                </div>
            </div>

            <!-- Households list -->
            <section v-if="households.data.length" aria-label="Households" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="h in households.data" :key="h.id">
                        <button type="button" :aria-pressed="selectedId === h.id" @click="selectedId = h.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400',
                                         selectedId === h.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/25">
                                    <Home class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-indigo-300">{{ h.household_code }}</span>
                                        <span class="truncate text-sm font-semibold text-slate-100">{{ h.head_name || h.address_line }}</span>
                                        <span v-if="h.is_4ps" class="rounded-full bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-300 ring-1 ring-inset ring-sky-400/30">4Ps</span>
                                        <span v-if="h.hazard_zone !== 'none'" class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-300 ring-1 ring-inset ring-amber-400/30">
                                            <AlertTriangle class="h-3 w-3" aria-hidden="true" /> {{ HAZARD_LABELS[h.hazard_zone] ?? h.hazard_zone }}
                                        </span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs text-slate-400">
                                        {{ h.address_line }}<template v-if="h.purok_zone"> ({{ h.purok_zone }})</template>
                                        <template v-if="h.barangay"> · Brgy. {{ h.barangay }}</template>
                                        · {{ h.members_count }} {{ h.members_count === 1 ? 'member' : 'members' }}
                                    </span>
                                </span>
                            </span>

                            <span class="flex shrink-0 items-center gap-3">
                                <StatusBadge :status="h.verified ? 'verified' : 'unverified'" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center">
                <Users class="mx-auto h-8 w-8 text-ns-violet/50" aria-hidden="true" />
                <p class="mt-3 font-semibold text-ns-ink">{{ (filters.q || filters.filter) ? 'No households match your filters' : 'No households registered yet' }}</p>
                <p class="text-sm text-slate-500">Use “Register household” or “Walk-in resident” above to add households.</p>
            </div>

            <Pagination :links="households.links" />
        </div>

        <!-- Household details & members panel -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.household_code" :subtitle="selected.barangay ? `Barangay ${selected.barangay}` : ''" @close="selectedId = null">
                <form class="space-y-3 border-b pb-4" @submit.prevent="updateHousehold">
                    <div>
                        <label for="hh-address" class="block text-xs font-semibold text-slate-600">Address</label>
                        <input id="hh-address" v-model="editForm.address_line" type="text" required
                               class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet" />
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="hh-purok" class="block text-xs font-semibold text-slate-600">Purok / Zone</label>
                            <input id="hh-purok" v-model="editForm.purok_zone" type="text"
                                   class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet" />
                        </div>
                        <div>
                            <label for="hh-income" class="block text-xs font-semibold text-slate-600">Monthly income (PHP)</label>
                            <input id="hh-income" v-model="editForm.monthly_income" type="number" min="0"
                                   class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet" />
                        </div>
                    </div>
                    <div>
                        <label for="hh-hazard" class="block text-xs font-semibold text-slate-600">Hazard zone</label>
                        <select id="hh-hazard" v-model="editForm.hazard_zone"
                                class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option v-for="hz in hazardZones" :key="hz" :value="hz">{{ HAZARD_LABELS[hz] ?? hz }}</option>
                        </select>
                    </div>
                    <div class="flex flex-wrap gap-4 pt-1 text-xs font-semibold text-ns-ink">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input v-model="editForm.is_4ps" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                            4Ps Household
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input v-model="editForm.verified" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                            Verified
                        </label>
                    </div>
                    <button type="submit" :disabled="editForm.processing"
                            class="w-full rounded-xl bg-ns-violet px-4 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50">
                        {{ editForm.processing ? 'Saving…' : 'Save household' }}
                    </button>
                </form>

                <!-- Members list -->
                <div class="space-y-3 pt-1">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">
                        Household members ({{ selected.members.length }})
                    </h3>
                    <ul v-if="selected.members.length" class="space-y-2">
                        <li v-for="m in selected.members" :key="m.id" class="flex items-start justify-between gap-2 rounded-2xl bg-ns-canvas p-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-ns-ink">{{ m.full_name }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ REL_LABELS[m.relationship] ?? m.relationship }}
                                    <template v-if="m.student_lrn"> · LRN: <span class="font-mono">{{ m.student_lrn }}</span></template>
                                </p>
                                <div v-if="m.sector_flags?.length" class="mt-1 flex flex-wrap gap-1">
                                    <span v-for="f in m.sector_flags" :key="f"
                                          class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                        {{ FLAG_LABELS[f] ?? f }}
                                    </span>
                                </div>
                            </div>
                            <button type="button" @click="removeMember(m.id)" aria-label="Remove member"
                                    class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600">
                                <Trash2 class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>

                    <!-- Add member form -->
                    <form class="space-y-2.5 rounded-2xl border border-ns-mist p-3" @submit.prevent="addMember">
                        <p class="text-xs font-bold text-ns-ink">Add household member</p>
                        <select v-model="memberForm.user_id"
                                class="w-full rounded-xl border-ns-mist text-xs focus:border-ns-violet focus:ring-ns-violet">
                            <option value="">Or enter name manually below…</option>
                            <option v-for="r in residents" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                        <input v-if="!memberForm.user_id" v-model="memberForm.full_name" type="text" required placeholder="Member full name"
                               class="w-full rounded-xl border-ns-mist text-xs focus:border-ns-violet focus:ring-ns-violet" />
                        <InputError :message="memberForm.errors.full_name || memberForm.errors.user_id" />

                        <div class="grid grid-cols-2 gap-2">
                            <select v-model="memberForm.relationship"
                                    class="rounded-xl border-ns-mist text-xs focus:border-ns-violet focus:ring-ns-violet">
                                <option v-for="rel in relationships" :key="rel" :value="rel">{{ REL_LABELS[rel] ?? rel }}</option>
                            </select>
                            <input v-model="memberForm.student_lrn" type="text" placeholder="Student LRN (opt.)"
                                   class="rounded-xl border-ns-mist text-xs focus:border-ns-violet focus:ring-ns-violet" />
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <button v-for="flag in sectorFlags" :key="flag" type="button" @click="toggleFlag(flag)"
                                    :class="['rounded-full px-2.5 py-1 text-[11px] font-semibold transition',
                                             memberForm.sector_flags.includes(flag)
                                                 ? 'bg-ns-violet text-white'
                                                 : 'bg-ns-canvas text-slate-600 hover:bg-ns-mist']">
                                {{ FLAG_LABELS[flag] ?? flag }}
                            </button>
                        </div>

                        <button type="submit" :disabled="memberForm.processing"
                                class="w-full rounded-xl bg-ns-navy px-3 py-2 text-xs font-bold text-white hover:brightness-110 disabled:opacity-50">
                            {{ memberForm.processing ? 'Adding…' : 'Add member' }}
                        </button>
                    </form>
                </div>
            </ContextPanel>
        </template>

        <!-- Register Household Modal -->
        <Teleport to="body">
            <div v-if="createHouseholdOpen" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-6" @keydown.esc.stop.prevent="createHouseholdOpen = false">
                <button type="button" tabindex="-1" aria-label="Close" class="absolute inset-0 bg-[#1e1b3a]/65" @click="createHouseholdOpen = false"></button>
                <div role="dialog" aria-modal="true" aria-labelledby="new-hh-title"
                     class="relative w-full overflow-hidden rounded-t-3xl border border-ns-mist bg-white p-5 text-ns-ink shadow-2xl sm:max-w-lg sm:rounded-3xl">
                    <div class="flex items-center justify-between border-b border-ns-mist pb-3">
                        <h2 id="new-hh-title" class="text-lg font-extrabold">Register household</h2>
                        <button type="button" @click="createHouseholdOpen = false" class="rounded-lg p-1 text-slate-500 hover:bg-ns-mist">
                            <X class="h-5 w-5" aria-hidden="true" />
                        </button>
                    </div>
                    <form class="mt-4 space-y-3.5" @submit.prevent="submitHousehold">
                        <div v-if="needsBarangaySelect">
                            <label class="block text-xs font-semibold text-slate-600">Barangay</label>
                            <select v-model="createForm.barangay_id" required class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                <option value="" disabled>Select barangay</option>
                                <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                            <InputError class="mt-1" :message="createForm.errors.barangay_id" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600">Registered citizen head (optional)</label>
                            <select v-model="createForm.head_user_id" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                <option value="">Or enter head name below…</option>
                                <option v-for="r in residents" :key="r.id" :value="r.id">{{ r.name }}</option>
                            </select>
                            <InputError class="mt-1" :message="createForm.errors.head_user_id" />
                        </div>

                        <div v-if="!createForm.head_user_id">
                            <label class="block text-xs font-semibold text-slate-600">Household head full name</label>
                            <input v-model="createForm.head_name" type="text" required class="mt-1 w-full rounded-xl border-ns-mist text-sm" placeholder="Juan Dela Cruz" />
                            <InputError class="mt-1" :message="createForm.errors.head_name" />
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600">Address</label>
                                <input v-model="createForm.address_line" type="text" required class="mt-1 w-full rounded-xl border-ns-mist text-sm" placeholder="123 Rizal St." />
                                <InputError class="mt-1" :message="createForm.errors.address_line" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600">Purok / Zone</label>
                                <input v-model="createForm.purok_zone" type="text" class="mt-1 w-full rounded-xl border-ns-mist text-sm" placeholder="Zone 2" />
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600">Hazard zone</label>
                                <select v-model="createForm.hazard_zone" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                    <option v-for="hz in hazardZones" :key="hz" :value="hz">{{ HAZARD_LABELS[hz] ?? hz }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600">Monthly income (PHP)</label>
                                <input v-model="createForm.monthly_income" type="number" min="0" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-4 text-xs font-semibold">
                            <label class="flex cursor-pointer items-center gap-2">
                                <input v-model="createForm.is_4ps" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                                4Ps Household
                            </label>
                            <label class="flex cursor-pointer items-center gap-2">
                                <input v-model="createForm.verify_household" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                                Verify household immediately
                            </label>
                        </div>

                        <div class="flex justify-end gap-2 border-t border-ns-mist pt-3">
                            <button type="button" @click="createHouseholdOpen = false" class="rounded-xl border border-ns-mist px-4 py-2 text-sm font-semibold">Cancel</button>
                            <button type="submit" :disabled="createForm.processing" class="rounded-xl bg-ns-navy px-5 py-2 text-sm font-bold text-white disabled:opacity-50">
                                {{ createForm.processing ? 'Saving…' : 'Register household' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <WalkInResidentModal :open="walkInOpen" :barangays="barangays" @close="walkInOpen = false" />
    </AuthenticatedLayout>
</template>
