<script setup>
/**
 * Admin operational dashboard for created staff and citizen accounts.
 * Filter by role, inspect staff workload and assignments, create new accounts,
 * or update role / barangay / City Hall office assignments in the context panel.
 */
import ContextPanel from '@/Components/ContextPanel.vue';
import CreateUserModal from '@/Components/CreateUserModal.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import InputError from '@/Components/InputError.vue';
import KpiCard from '@/Components/KpiCard.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { officeLabel } from '@/utils/offices';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, ChevronRight, Search, ShieldCheck, UserCog, UserPlus, Users, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    users: Object,
    filters: Object,
    counts: Object,
    formData: Object,
});

const ROLE_LABELS = {
    admin: 'Administrator',
    city_staff: 'City Hall Staff',
    barangay_staff: 'Barangay Staff',
    treasury: 'Treasury Office',
    mdrrmo: 'MDRRMO Responder',
    citizen: 'Citizen',
};

const ROLE_TONES = {
    admin: 'bg-indigo-500/20 text-indigo-200 ring-indigo-400/35',
    city_staff: 'bg-sky-500/15 text-sky-200 ring-sky-400/30',
    barangay_staff: 'bg-emerald-500/15 text-emerald-200 ring-emerald-400/30',
    treasury: 'bg-amber-500/15 text-amber-200 ring-amber-400/30',
    mdrrmo: 'bg-red-500/15 text-red-200 ring-red-400/30',
    citizen: 'bg-slate-500/15 text-slate-300 ring-white/15',
};

const roleLabel = (r) => ROLE_LABELS[r] ?? r;
const initials = (name = '') => name.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('');

// ---- Search & role filters (server-side) ----
const q = ref(props.filters?.q ?? '');
const roleFilter = ref(props.filters?.role || 'all');

const tabs = computed(() => {
    const by = props.counts?.byRole ?? {};
    return [
        { key: 'all', label: 'All', count: props.counts?.all ?? 0 },
        { key: 'staff', label: 'All Staff', count: props.counts?.staff ?? 0 },
        { key: 'barangay_staff', label: 'Barangay Staff', count: by.barangay_staff ?? 0 },
        { key: 'city_staff', label: 'City Hall Staff', count: by.city_staff ?? 0 },
        { key: 'treasury', label: 'Treasury', count: by.treasury ?? 0 },
        { key: 'mdrrmo', label: 'MDRRMO', count: by.mdrrmo ?? 0 },
        { key: 'admin', label: 'Admins', count: by.admin ?? 0 },
        { key: 'citizen', label: 'Citizens', count: by.citizen ?? 0 },
    ];
});

const apply = () => router.get(route('admin.users.index'), {
    role: roleFilter.value === 'all' ? undefined : roleFilter.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setRoleFilter = (key) => {
    roleFilter.value = key;
    apply();
};
const clearSearch = () => {
    q.value = '';
    apply();
};

// ---- Create modal & flash feedback ----
const createOpen = ref(false);
const createdNotice = ref('');
const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const bannerDismissed = ref(false);
watch([flashSuccess, createdNotice], () => { bannerDismissed.value = false; });

// ---- Selected user in ContextPanel ----
const selectedId = ref(null);
const selected = computed(() => props.users?.data?.find((u) => u.id === selectedId.value) ?? null);
watch(() => props.users?.data, () => {
    if (selectedId.value && !selected.value) selectedId.value = null;
});

const editForm = useForm({
    role: 'citizen',
    barangay_id: '',
    office: '',
    verify_resident: false,
});

watch(selected, (u) => {
    editForm.clearErrors();
    if (!u) return;
    editForm.role = u.role;
    editForm.barangay_id = u.barangay_id ?? '';
    editForm.office = u.office ?? '';
    editForm.verify_resident = !!u.resident_verified;
});

watch(() => editForm.role, (next) => {
    if (next !== 'city_staff') {
        editForm.office = '';
    }
});

const editRequiresBarangay = computed(() => ['citizen', 'barangay_staff'].includes(editForm.role));

const saveUser = () => {
    if (!selected.value) return;
    editForm.patch(route('admin.users.update', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            createdNotice.value = `Updated ${selected.value?.name ?? 'account'}.`;
        },
    });
};

const staffSummary = computed(() => {
    const by = props.counts?.byRole ?? {};
    return `${by.barangay_staff ?? 0} barangay · ${by.city_staff ?? 0} city · ${(by.treasury ?? 0) + (by.mdrrmo ?? 0)} ops`;
});
</script>

<template>
    <Head title="Staff & Accounts" />
    <AuthenticatedLayout>
        <template #header>Staff &amp; Account Operations</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <!-- Operational header -->
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">Administration</p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">Created Staff &amp; User Accounts</h1>
                    <p class="mt-0.5 text-sm text-slate-400">
                        Provision staff, citizen, or administrator accounts and monitor role assignments and document activity.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2.5">
                    <Link :href="route('admin.access.index')"
                          class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/[0.06] px-4 py-2.5 text-xs font-bold text-slate-200 transition hover:bg-white/[0.12]">
                        <ShieldCheck class="h-4 w-4" aria-hidden="true" /> Department access
                    </Link>
                    <button type="button" @click="createOpen = true" class="cc-btn cc-btn-primary shrink-0">
                        <UserPlus class="h-4 w-4" aria-hidden="true" /> Create account
                    </button>
                </div>
            </section>

            <div v-if="!bannerDismissed && (flashSuccess || createdNotice)" role="status"
                 class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm text-emerald-200">
                <span class="flex items-center gap-2 font-semibold">
                    <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                    {{ flashSuccess || createdNotice }}
                </span>
                <button type="button" @click="bannerDismissed = true; createdNotice = ''" class="text-xs font-bold underline">Dismiss</button>
            </div>

            <!-- Operational KPIs -->
            <section aria-label="Account summary" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Staff accounts" :value="counts.staff" :hint="staffSummary"
                         @click.prevent="setRoleFilter('staff')" :href="route('admin.users.index', { role: 'staff' })" action="Filter staff" />
                <KpiCard label="Total accounts" :value="counts.all" :hint="`${counts.byRole?.admin ?? 0} administrator(s)`" />
                <KpiCard label="Verified citizens" :value="counts.citizen_verified"
                         :hint="`${counts.citizen_unverified} awaiting verification`"
                         :href="route('admin.users.index', { role: 'citizen' })" action="View citizens" />
                <KpiCard label="Unassigned barangay staff" :value="counts.unassigned_bgy"
                         :tone="counts.unassigned_bgy > 0 ? 'warning' : 'normal'"
                         hint="need a barangay to review requests"
                         :href="route('admin.users.index', { role: 'barangay_staff' })" action="Check staff" />
            </section>

            <!-- Search + Role Filter Tabs -->
            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search accounts</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search name, email, or mobile number…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="clearSearch" aria-label="Clear search"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white">
                            <X class="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                    <FilterTabs :model-value="roleFilter" :tabs="tabs" label="Filter by role" @update:model-value="setRoleFilter" />
                    <span class="text-xs tabular-nums text-slate-400">
                        Showing {{ users.from ?? 0 }}–{{ users.to ?? 0 }} of {{ users.total }}
                    </span>
                </div>
            </div>

            <!-- Accounts List -->
            <section v-if="users.data.length" aria-label="Accounts" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="u in users.data" :key="u.id">
                        <button type="button" :aria-pressed="selectedId === u.id" @click="selectedId = u.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 motion-reduce:transition-none',
                                         selectedId === u.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-500/15 text-sm font-extrabold text-indigo-200 ring-1 ring-inset ring-indigo-400/25">
                                    {{ initials(u.name) }}
                                </span>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="truncate text-sm font-semibold text-slate-100">{{ u.name }}</span>
                                        <span :class="['inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset', ROLE_TONES[u.role] ?? ROLE_TONES.citizen]">
                                            {{ roleLabel(u.role) }}
                                        </span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs text-slate-400">
                                        {{ u.email }}
                                        <template v-if="u.role === 'city_staff'"> · {{ officeLabel(u.office) }}</template>
                                        <template v-else-if="u.barangay"> · Brgy. {{ u.barangay }}</template>
                                        <template v-else-if="u.role === 'barangay_staff'"> · <span class="text-amber-300">No barangay assigned</span></template>
                                    </span>
                                </span>
                            </span>

                            <span class="flex shrink-0 items-center gap-3">
                                <span v-if="u.processed_count || u.released_count" class="hidden text-xs tabular-nums text-slate-400 sm:inline">
                                    {{ u.processed_count }} reviewed · {{ u.released_count }} released
                                </span>
                                <StatusBadge v-if="u.role === 'citizen'" :status="u.resident_verified ? 'verified' : 'unverified'" />
                                <StatusBadge v-else status="ready" label="Active" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center">
                <Users class="mx-auto h-8 w-8 text-ns-violet/50" aria-hidden="true" />
                <p class="mt-3 font-semibold text-ns-ink">{{ (filters.q || filters.role) ? 'No accounts match your filters' : 'No accounts found' }}</p>
                <p class="text-sm text-slate-500">Create a new staff or citizen account to get started.</p>
            </div>

            <Pagination :links="users.links" />
        </div>

        <!-- Account inspection & assignment management -->
        <template #context>
            <ContextPanel v-if="selected" :title="selected.name" :subtitle="roleLabel(selected.role)" @close="selectedId = null">
                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Email</dt><dd class="break-all text-right font-semibold text-ns-ink">{{ selected.email }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Phone</dt><dd class="font-semibold text-ns-ink">{{ selected.phone || 'Not given' }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Created</dt><dd class="font-semibold text-ns-ink">{{ selected.created_at }} ({{ selected.created_human }})</dd></div>
                    <div v-if="['admin', 'barangay_staff', 'city_staff'].includes(selected.role)" class="flex justify-between gap-4 py-2">
                        <dt class="text-slate-500">Documents</dt>
                        <dd class="font-semibold tabular-nums text-ns-ink">{{ selected.processed_count }} reviewed · {{ selected.released_count }} released</dd>
                    </div>
                </dl>

                <form class="space-y-3 border-t pt-4" @submit.prevent="saveUser">
                    <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-500">
                        <UserCog class="h-3.5 w-3.5" aria-hidden="true" /> Role &amp; Assignment
                    </h3>

                    <div>
                        <label for="edit-role" class="block text-xs font-semibold text-slate-600">Role</label>
                        <select id="edit-role" v-model="editForm.role"
                                class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option v-for="r in formData.roles" :key="r" :value="r">{{ roleLabel(r) }}</option>
                        </select>
                        <InputError class="mt-1" :message="editForm.errors.role" />
                    </div>

                    <div>
                        <label for="edit-barangay" class="block text-xs font-semibold text-slate-600">
                            {{ editRequiresBarangay ? 'Barangay' : 'Barangay (optional)' }}
                        </label>
                        <select id="edit-barangay" v-model="editForm.barangay_id" :required="editRequiresBarangay"
                                class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option value="">{{ editRequiresBarangay ? 'Select a barangay' : 'None / City-wide' }}</option>
                            <option v-for="b in formData.barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                        </select>
                        <InputError class="mt-1" :message="editForm.errors.barangay_id" />
                    </div>

                    <div v-if="editForm.role === 'city_staff'">
                        <label for="edit-office" class="block text-xs font-semibold text-slate-600">City Hall office</label>
                        <select id="edit-office" v-model="editForm.office"
                                class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option value="">All City Hall offices</option>
                            <option v-for="o in formData.offices" :key="o" :value="o">{{ officeLabel(o) }}</option>
                        </select>
                        <InputError class="mt-1" :message="editForm.errors.office" />
                    </div>

                    <label v-if="editForm.role === 'citizen'" class="flex cursor-pointer items-center gap-2.5 rounded-xl bg-emerald-50 p-3 text-xs font-semibold text-emerald-900">
                        <input v-model="editForm.verify_resident" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                        <ShieldCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                        Resident verified
                    </label>

                    <button type="submit" :disabled="editForm.processing"
                            class="w-full rounded-xl bg-ns-violet px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-50">
                        {{ editForm.processing ? 'Saving…' : 'Save changes' }}
                    </button>
                </form>
            </ContextPanel>
        </template>

        <CreateUserModal :open="createOpen" :data="formData"
                         @close="createOpen = false"
                         @created="(u) => { createdNotice = `Account created for ${u.name} (${u.role}).`; }" />
    </AuthenticatedLayout>
</template>
