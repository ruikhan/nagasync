<script setup>
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import InputError from '@/Components/InputError.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useLiveData } from '@/utils/useLiveData';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, ChevronRight, CreditCard, ExternalLink, Search, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    registrations: Object,
    counts: Object,
    filters: Object,
    pvcStatuses: Array,
});

useLiveData({ only: ['registrations', 'counts'], interval: 15000 });

const SECTOR_LABELS = {
    senior: 'Senior Citizen',
    pwd: 'PWD',
    solo_parent: 'Solo Parent',
};

const STATUS_LABELS = {
    registry_pending: 'Barangay Check',
    brgy_confirmed: 'Sectoral Validation',
    verified_member: 'Ready to Issue',
    id_issued: 'ID Issued',
    payroll_active: 'Payroll Active',
    rejected: 'Rejected',
};

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const q = ref(props.filters?.q ?? '');
const status = ref(props.filters?.status || 'all');

const tabs = computed(() => [
    { key: 'all', label: 'All', count: props.counts?.all ?? 0 },
    { key: 'registry_pending', label: 'Barangay Check', count: props.counts?.registry_pending ?? 0 },
    { key: 'brgy_confirmed', label: 'OSCA / PDAO / CSWDO', count: props.counts?.brgy_confirmed ?? 0 },
    { key: 'verified_member', label: 'Print & Issue', count: props.counts?.verified_member ?? 0 },
    { key: 'active_ids', label: 'Active IDs', count: props.counts?.active_ids ?? 0 },
]);

const apply = () => router.get(route('staff.sectoral.index'), {
    status: status.value === 'all' ? undefined : status.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setStatus = (key) => { status.value = key; apply(); };

const selectedId = ref(null);
const selected = computed(() => props.registrations?.data?.find((r) => r.id === selectedId.value) ?? null);
watch(() => props.registrations?.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });

const brgyForm = useForm({ dependents_count: 0, is_indigent: false });
const validateForm = useForm({ id_number: '', renewal_due_at: '', is_indigent: false });
const issueForm = useForm({ pvc_print_status: 'queued' });
const rejectForm = useForm({ remarks: '' });
const rejectOpen = ref(false);

watch(selected, (r) => {
    brgyForm.clearErrors();
    validateForm.clearErrors();
    issueForm.clearErrors();
    if (!r) return;
    brgyForm.dependents_count = r.dependents_count ?? 0;
    brgyForm.is_indigent = !!r.is_indigent;
    validateForm.id_number = r.id_number ?? '';
    validateForm.renewal_due_at = r.renewal_due_at ?? '';
    validateForm.is_indigent = !!r.is_indigent;
    issueForm.pvc_print_status = r.pvc_print_status === 'none' ? 'queued' : r.pvc_print_status;
});

const confirmBrgy = () => selected.value && brgyForm.patch(route('staff.sectoral.confirm-barangay', selected.value.id), { preserveScroll: true });
const validateSector = () => selected.value && validateForm.patch(route('staff.sectoral.validate', selected.value.id), { preserveScroll: true });
const issueId = () => selected.value && issueForm.patch(route('staff.sectoral.issue', selected.value.id), { preserveScroll: true });
const confirmReject = () => {
    if (!selected.value || !rejectForm.remarks.trim()) return;
    rejectForm.patch(route('staff.sectoral.reject', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => { rejectOpen.value = false; rejectForm.reset(); },
    });
};
</script>

<template>
    <Head title="Sectoral ID Registry" />
    <AuthenticatedLayout>
        <template #header>Sectoral ID Registry (OSCA / PDAO / CSWDO)</template>

        <div class="mx-auto max-w-7xl space-y-5">
            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search sectoral IDs</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Search tracking no., ID number, or member name…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400" />
                        <button v-if="q" type="button" @click="q = ''; apply()" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10"><X class="h-3.5 w-3.5" /></button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>

                <FilterTabs :model-value="status" :tabs="tabs" label="Filter registry" @update:model-value="setStatus" />
            </div>

            <section v-if="registrations.data.length" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="r in registrations.data" :key="r.id">
                        <button type="button" :aria-pressed="selectedId === r.id" @click="selectedId = r.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition',
                                         selectedId === r.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/25">
                                    <CreditCard class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-indigo-300">{{ r.id_number || r.tracking_number }}</span>
                                        <span class="truncate text-sm font-semibold text-slate-100">{{ r.full_name }}</span>
                                        <span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-bold text-slate-200">{{ SECTOR_LABELS[r.sector_type] }}</span>
                                        <span v-if="r.is_indigent" class="rounded-full bg-sky-500/20 px-2 py-0.5 text-[10px] font-bold text-sky-300">Indigent</span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs text-slate-400">
                                        Brgy. {{ r.barangay }} · PVC: {{ r.pvc_print_status }} · {{ r.created_human }}
                                    </span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2.5">
                                <StatusBadge :status="r.status" :label="STATUS_LABELS[r.status] ?? r.status" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center text-sm text-slate-400">
                No sectoral registrations match your filter.
            </div>

            <Pagination :links="registrations.links" />
        </div>

        <template #context>
            <ContextPanel v-if="selected" :title="selected.full_name" :subtitle="selected.id_number || selected.tracking_number" @close="selectedId = null">
                <StatusBadge :status="selected.status" :label="STATUS_LABELS[selected.status] ?? selected.status" />

                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Sector</dt><dd class="font-semibold text-ns-ink">{{ SECTOR_LABELS[selected.sector_type] }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Barangay</dt><dd class="font-semibold text-ns-ink">{{ selected.barangay }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Birth date</dt><dd class="font-semibold text-ns-ink">{{ selected.birth_date }}</dd></div>
                    <div v-if="selected.disability_type" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Disability</dt><dd class="font-semibold text-ns-ink">{{ selected.disability_type }}</dd></div>
                    <div v-if="selected.solo_parent_reason" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Solo parent</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.solo_parent_reason }} ({{ selected.dependents_count }} dep.)</dd></div>
                    <div v-if="selected.renewal_due_at" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Renewal due</dt><dd class="font-semibold text-ns-ink">{{ selected.renewal_due_at }}</dd></div>
                </dl>

                <div v-if="selected.attachments?.length" class="space-y-1.5">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Documents</p>
                    <a v-for="f in selected.attachments" :key="f.id" :href="route('sectoral.attachments.show', f.id)" target="_blank" rel="noopener"
                       class="flex items-center justify-between rounded-xl bg-ns-canvas px-3 py-2 text-xs font-semibold text-ns-violet hover:underline">
                        <span class="truncate">{{ f.name }}</span>
                        <ExternalLink class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    </a>
                </div>

                <!-- Stage 2: Barangay Residency & Dependency Check -->
                <form v-if="selected.can_confirm_brgy" class="space-y-3 border-t pt-4" @submit.prevent="confirmBrgy">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Barangay Residency &amp; Living Check</p>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Household dependents</label>
                        <input v-model="brgyForm.dependents_count" type="number" min="0" max="30" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-ns-ink">
                        <input v-model="brgyForm.is_indigent" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                        Confirm indigent household status
                    </label>
                    <button type="submit" :disabled="brgyForm.processing" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">
                        Confirm residency &amp; living check
                    </button>
                </form>

                <!-- Stage 3: OSCA / PDAO / CSWDO Validation -->
                <form v-if="selected.can_validate_sector" class="space-y-3 border-t pt-4" @submit.prevent="validateSector">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Sectoral Validation (OSCA / PDAO / CSWDO)</p>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Assigned ID Number (leave blank to auto-generate)</label>
                        <input v-model="validateForm.id_number" type="text" class="mt-1 w-full rounded-xl border-ns-mist text-sm" placeholder="Auto-generated if blank" />
                        <InputError :message="validateForm.errors.id_number" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Renewal due date (optional override)</label>
                        <input v-model="validateForm.renewal_due_at" type="date" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                        <InputError :message="validateForm.errors.renewal_due_at" />
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-ns-ink">
                        <input v-model="validateForm.is_indigent" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                        Eligible indigent member (sync to pension payroll)
                    </label>
                    <button type="submit" :disabled="validateForm.processing" class="w-full rounded-xl bg-ns-violet px-4 py-2.5 text-sm font-bold text-white hover:opacity-90">
                        Validate &amp; assign ID number
                    </button>
                </form>

                <!-- Stage 4: Digital QR & PVC Printing Hub -->
                <form v-if="selected.can_issue_id" class="space-y-3 border-t pt-4" @submit.prevent="issueId">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">QR Digital ID &amp; PVC Printing Hub</p>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">PVC card status</label>
                        <select v-model="issueForm.pvc_print_status" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                            <option value="queued">Queued for PVC print</option>
                            <option value="printed">PVC card printed</option>
                            <option value="claimed">PVC card claimed</option>
                        </select>
                    </div>
                    <button type="submit" :disabled="issueForm.processing" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">
                        {{ selected.status === 'verified_member' ? 'Activate QR Digital ID & Queue PVC' : 'Update PVC status' }}
                    </button>
                </form>

                <template v-if="selected.status !== 'rejected'" #actions>
                    <button type="button" @click="rejectOpen = true"
                            class="rounded-xl bg-red-500/15 px-4 py-2 text-xs font-semibold text-red-300 ring-1 ring-inset ring-red-400/35 hover:bg-red-500/25">
                        Reject
                    </button>
                </template>
            </ContextPanel>
        </template>

        <ConfirmDialog :open="rejectOpen" title="Reject sectoral registration?" message="The citizen will be notified with your reason."
                       confirm-label="Yes, reject" tone="danger" :busy="rejectForm.processing" :disabled="!rejectForm.remarks.trim()" focus-field
                       @confirm="confirmReject" @cancel="rejectOpen = false">
            <textarea v-model="rejectForm.remarks" rows="3" placeholder="Reason…" class="w-full rounded-xl border-ns-mist text-sm"></textarea>
            <InputError class="mt-1" :message="rejectForm.errors.remarks" />
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>
