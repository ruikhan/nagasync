<script setup>
/**
 * Admin Department Access & Authorization Control:
 * Authorize or revoke workflow access for every City Hall office and Barangay department desk.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import KpiCard from '@/Components/KpiCard.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck, Building2, Check, History, Home, RotateCcw, Search,
    ShieldCheck, Users, X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    cityDepartments: { type: Array, default: () => [] },
    cityCapabilities: { type: Object, default: () => ({}) },
    barangayDesks: { type: Array, default: () => [] },
    barangays: { type: Array, default: () => [] },
    totalBrgyStaff: { type: Number, default: 0 },
    totalCityStaff: { type: Number, default: 0 },
    recentAudit: { type: Array, default: () => [] },
});

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const activeTab = ref('city'); // 'city' | 'barangay' | 'audit'
const citySearch = ref('');
const brgySearch = ref('');
const busyKey = ref('');
const resetConfirmOpen = ref(false);

const capabilityList = computed(() =>
    Object.entries(props.cityCapabilities ?? {}).map(([key, label]) => ({ key, label })),
);

const filteredCityDepartments = computed(() => {
    const term = citySearch.value.trim().toLowerCase();
    return term
        ? props.cityDepartments.filter((d) =>
            d.name.toLowerCase().includes(term)
            || d.key.toLowerCase().includes(term)
            || d.hint.toLowerCase().includes(term))
        : props.cityDepartments;
});

const filteredBarangays = computed(() => {
    const term = brgySearch.value.trim().toLowerCase();
    return term ? props.barangays.filter((b) => b.name.toLowerCase().includes(term)) : props.barangays;
});

const cityEnabledCount = computed(() => props.cityDepartments.filter((d) => d.permissions?.enabled).length);
const desksEnabledCount = computed(() => props.barangayDesks.filter((d) => d.enabled).length);
const authorizedBarangaysCount = computed(() => props.barangays.filter((b) => b.authorized).length);

const sendUpdate = (payload, busyTag) => {
    busyKey.value = busyTag;
    router.patch(route('admin.access.update'), payload, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busyKey.value = '';
        },
    });
};

const toggleCity = (deptKey, capKey, currentVal) => {
    sendUpdate({ scope: 'city', target: deptKey, capability: capKey, enabled: !currentVal }, `city:${deptKey}:${capKey}`);
};

const toggleDesk = (deskKey, currentVal) => {
    sendUpdate({ scope: 'barangay_desk', target: deskKey, enabled: !currentVal }, `desk:${deskKey}`);
};

const toggleBarangay = (b) => {
    sendUpdate({ scope: 'barangay', target: String(b.id), enabled: !b.authorized }, `brgy:${b.id}`);
};

const confirmReset = () => {
    resetConfirmOpen.value = false;
    sendUpdate({ scope: 'reset' }, 'reset');
};
</script>

<template>
    <Head title="Department Access Control" />
    <AuthenticatedLayout>
        <template #header>Department &amp; Office Authorization</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- Header card -->
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">Administration · Access Control</p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">City Hall &amp; Barangay Department Authorization</h1>
                    <p class="mt-0.5 text-sm text-slate-400">
                        Control which City Hall offices and Barangay departments are authorized to process queues, permits, assessments, and registry approvals.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2.5">
                    <Link :href="route('admin.users.index')"
                          class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/[0.06] px-4 py-2.5 text-xs font-bold text-slate-200 transition hover:bg-white/[0.12]">
                        <Users class="h-4 w-4" aria-hidden="true" /> Staff &amp; Accounts
                    </Link>
                    <button type="button" @click="resetConfirmOpen = true" :disabled="busyKey === 'reset'"
                            class="inline-flex items-center gap-2 rounded-xl border border-amber-400/30 bg-amber-500/15 px-4 py-2.5 text-xs font-bold text-amber-200 transition hover:bg-amber-500/25 disabled:opacity-50">
                        <RotateCcw class="h-4 w-4" aria-hidden="true" /> Reset defaults
                    </button>
                </div>
            </section>

            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2.5 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <!-- KPIs -->
            <section aria-label="Authorization summary" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="City Hall offices" :value="`${cityEnabledCount} / ${cityDepartments.length}`"
                         :hint="`${totalCityStaff} assigned city staff account(s)`" />
                <KpiCard label="Barangay desks" :value="`${desksEnabledCount} / ${barangayDesks.length}`"
                         :hint="`${totalBrgyStaff} assigned barangay staff account(s)`" />
                <KpiCard label="Authorized barangays" :value="`${authorizedBarangaysCount} / ${barangays.length}`"
                         :tone="authorizedBarangaysCount < barangays.length ? 'warning' : 'normal'"
                         hint="active barangay hall portals" />
                <KpiCard label="Policy updates logged" :value="recentAudit.length"
                         hint="recorded in Admin audit trail" />
            </section>

            <!-- Segmented View Tabs -->
            <div class="relative grid grid-cols-3 rounded-2xl border border-white/10 bg-[#0d1326] p-1.5" role="tablist" aria-label="Department sections">
                <button type="button" role="tab" :aria-selected="activeTab === 'city'" @click="activeTab = 'city'"
                        :class="['flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition sm:text-sm',
                                 activeTab === 'city' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-slate-200']">
                    <Building2 class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">City Hall Offices</span>
                </button>
                <button type="button" role="tab" :aria-selected="activeTab === 'barangay'" @click="activeTab = 'barangay'"
                        :class="['flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition sm:text-sm',
                                 activeTab === 'barangay' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-slate-200']">
                    <Home class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">Barangay Departments</span>
                </button>
                <button type="button" role="tab" :aria-selected="activeTab === 'audit'" @click="activeTab = 'audit'"
                        :class="['flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition sm:text-sm',
                                 activeTab === 'audit' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-slate-200']">
                    <History class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">Audit Log</span>
                </button>
            </div>

            <!-- TAB 1: CITY HALL OFFICES -->
            <section v-if="activeTab === 'city'" class="space-y-4">
                <div class="cc-card p-4">
                    <label class="relative block">
                        <span class="sr-only">Filter City Hall departments</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="citySearch" placeholder="Search City Hall office (e.g. BPLO, CSWDO, Zoning, Mayor)…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="citySearch" type="button" @click="citySearch = ''" aria-label="Clear filter"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white">
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </label>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <article v-for="dept in filteredCityDepartments" :key="dept.key"
                             :class="['cc-card flex flex-col justify-between gap-4 p-5 transition',
                                      dept.permissions?.enabled ? '' : 'opacity-70 ring-1 ring-amber-400/30']">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-bold text-slate-100">{{ dept.name }}</h2>
                                    <span class="rounded-full bg-indigo-500/20 px-2.5 py-0.5 text-[11px] font-bold text-indigo-200">
                                        {{ dept.staff_count }} staff
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-400">{{ dept.hint }}</p>
                            </div>

                            <button type="button"
                                    :disabled="busyKey === `city:${dept.key}:enabled`"
                                    @click="toggleCity(dept.key, 'enabled', dept.permissions?.enabled)"
                                    :class="['shrink-0 rounded-full px-3 py-1 text-xs font-bold transition ring-1 ring-inset',
                                             dept.permissions?.enabled
                                                 ? 'bg-emerald-500/20 text-emerald-200 ring-emerald-400/35 hover:bg-emerald-500/30'
                                                 : 'bg-red-500/20 text-red-200 ring-red-400/35 hover:bg-red-500/30']">
                                {{ dept.permissions?.enabled ? 'Portal Active' : 'Suspended' }}
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-2 border-t border-white/[0.06] pt-3.5 sm:grid-cols-2">
                            <button v-for="cap in capabilityList" :key="cap.key"
                                    type="button"
                                    :disabled="!dept.permissions?.enabled || busyKey === `city:${dept.key}:${cap.key}`"
                                    @click="toggleCity(dept.key, cap.key, dept.permissions?.[cap.key])"
                                    :class="['flex items-center justify-between gap-2 rounded-xl border px-3 py-2 text-left text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-45',
                                             dept.permissions?.[cap.key]
                                                 ? 'border-emerald-400/30 bg-emerald-500/15 text-emerald-100 hover:bg-emerald-500/25'
                                                 : 'border-white/10 bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-slate-200']">
                                <span class="truncate">{{ cap.label }}</span>
                                <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-md',
                                               dept.permissions?.[cap.key] ? 'bg-emerald-500 text-white' : 'bg-white/10 text-slate-500']">
                                    <Check v-if="dept.permissions?.[cap.key]" class="h-3 w-3" aria-hidden="true" />
                                    <X v-else class="h-3 w-3" aria-hidden="true" />
                                </span>
                            </button>
                        </div>
                    </article>
                </div>
            </section>

            <!-- TAB 2: BARANGAY DEPARTMENTS & HALLS -->
            <section v-else-if="activeTab === 'barangay'" class="space-y-6">
                <!-- Barangay Staff Functional Desks -->
                <div class="cc-card space-y-4 p-5">
                    <div>
                        <h2 class="text-base font-bold text-slate-100">Barangay Department Modules</h2>
                        <p class="mt-0.5 text-xs text-slate-400">Authorize which operational desks Barangay Staff accounts can access across active barangays.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <button v-for="desk in barangayDesks" :key="desk.key"
                                type="button"
                                :disabled="busyKey === `desk:${desk.key}`"
                                @click="toggleDesk(desk.key, desk.enabled)"
                                :class="['flex items-start justify-between gap-3 rounded-2xl border p-4 text-left transition',
                                         desk.enabled
                                             ? 'border-emerald-400/30 bg-emerald-500/10 hover:bg-emerald-500/15'
                                             : 'border-red-400/25 bg-red-500/10 hover:bg-red-500/15']">
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-slate-100">{{ desk.label }}</p>
                                <p class="mt-1 text-xs leading-snug text-slate-400">{{ desk.hint }}</p>
                            </div>
                            <span :class="['shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                           desk.enabled ? 'bg-emerald-500 text-white' : 'bg-red-500/30 text-red-200']">
                                {{ desk.enabled ? 'Enabled' : 'Disabled' }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Individual Barangay Hall Authorization -->
                <div class="cc-card space-y-4 p-5">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <h2 class="text-base font-bold text-slate-100">Barangay Hall Access ({{ barangays.length }} Barangays)</h2>
                            <p class="mt-0.5 text-xs text-slate-400">Authorize or suspend staff operations per Barangay Hall.</p>
                        </div>
                        <label class="relative block sm:w-72">
                            <span class="sr-only">Filter barangays</span>
                            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input v-model="brgySearch" placeholder="Filter barangay…"
                                   class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2 pl-9 pr-8 text-xs text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        </label>
                    </div>

                    <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="b in filteredBarangays" :key="b.id"
                             class="flex items-center justify-between gap-3 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-100">Brgy. {{ b.name }}</p>
                                <p class="text-[11px] text-slate-400">{{ b.staff_count }} barangay staff</p>
                            </div>
                            <button type="button"
                                    :disabled="busyKey === `brgy:${b.id}`"
                                    @click="toggleBarangay(b)"
                                    :class="['shrink-0 rounded-full px-3 py-1 text-xs font-bold ring-1 ring-inset transition',
                                             b.authorized
                                                 ? 'bg-emerald-500/20 text-emerald-200 ring-emerald-400/35 hover:bg-emerald-500/30'
                                                 : 'bg-red-500/20 text-red-200 ring-red-400/35 hover:bg-red-500/30']">
                                {{ b.authorized ? 'Authorized' : 'Suspended' }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- TAB 3: AUDIT LOG -->
            <section v-else class="cc-card p-5">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-100">
                    <ShieldCheck class="h-4 w-4 text-indigo-300" aria-hidden="true" />
                    Recent Authorization Changes
                </h2>
                <ul v-if="recentAudit.length" class="divide-y divide-white/[0.06] text-sm">
                    <li v-for="a in recentAudit" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                        <span class="text-slate-200">
                            <strong class="font-semibold text-white">{{ a.summary }}</strong>
                            <span class="text-slate-400"> · by {{ a.by }}</span>
                        </span>
                        <span class="text-xs text-slate-500">{{ a.at }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-400">No department access policy edits recorded yet.</p>
            </section>
        </div>

        <ConfirmDialog :open="resetConfirmOpen"
                       title="Reset department access defaults?"
                       message="This restores default City Hall and Barangay permissions (with Business Permits restricted to BPLO and all Barangay desks enabled)."
                       confirm-label="Yes, reset defaults"
                       tone="danger"
                       @confirm="confirmReset"
                       @cancel="resetConfirmOpen = false" />
    </AuthenticatedLayout>
</template>
