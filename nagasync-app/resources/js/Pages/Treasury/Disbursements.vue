<script setup>
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ContextPanel from '@/Components/ContextPanel.vue';
import FilterTabs from '@/Components/FilterTabs.vue';
import KpiCard from '@/Components/KpiCard.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { useLiveData } from '@/utils/useLiveData';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, ChevronRight, Download, ExternalLink, Search, Wallet, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    summary: Object,
    programs: Array,
    applications: Object,
    filters: Object,
});

useLiveData({ only: ['summary', 'programs', 'applications'], interval: 15000 });

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const q = ref(props.filters?.q ?? '');
const status = ref(props.filters?.status || 'all');

const tabs = [
    { key: 'all', label: 'All' },
    { key: 'ready', label: 'Awaiting payout / GL' },
    { key: 'done', label: 'Released / Disbursed' },
];

const apply = () => router.get(route('treasury.disbursements'), {
    status: status.value === 'all' ? undefined : status.value,
    q: q.value.trim() || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setStatus = (key) => { status.value = key; apply(); };

const selectedId = ref(null);
const selected = computed(() => props.applications?.data?.find((a) => a.id === selectedId.value) ?? null);
watch(() => props.applications?.data, () => { if (selectedId.value && !selected.value) selectedId.value = null; });

const releaseDialog = ref(false);
const releaseForm = useForm({ disbursement_ref: '', id_checked: false });
watch(selected, (a) => {
    releaseForm.clearErrors();
    releaseForm.disbursement_ref = a?.disbursement_ref ?? '';
    releaseForm.id_checked = false;
});

const confirmRelease = () => {
    if (!selected.value || !releaseForm.id_checked) return;
    releaseForm.post(route('treasury.disbursements.release', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => { releaseDialog.value = false; },
    });
};

const isReady = (a) => ['approved', 'approved_gl_cash'].includes(a?.status);
</script>

<template>
    <Head title="Treasury Disbursements" />
    <AuthenticatedLayout>
        <template #header>Treasury Disbursements &amp; Liquidation</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <section class="cc-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-indigo-300">Treasury &amp; QR Disbursement Hub</p>
                    <h1 class="mt-1 text-xl font-bold tracking-tight text-slate-100">Grant Payouts, Guarantee Letters &amp; COA Logs</h1>
                    <p class="mt-0.5 text-sm text-slate-400">Verify QR claim stubs, release cash/e-wallet/GL disbursements, and export COA liquidation reports.</p>
                </div>
                <a :href="route('treasury.disbursements.export')" class="cc-btn cc-btn-primary shrink-0">
                    <Download class="h-4 w-4" aria-hidden="true" /> Export COA CSV
                </a>
            </section>

            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Ready for release" :value="summary.readyCount" :tone="summary.readyCount > 0 ? 'warning' : 'normal'"
                         :hint="`${peso(summary.readyAmount)} approved`" />
                <KpiCard label="Disbursed today" :value="peso(summary.disbursedTodayAmount)" :hint="`${summary.disbursedTodayCount} payout(s) today`" />
                <KpiCard label="Total disbursed" :value="peso(summary.totalDisbursed)" hint="cumulative COA-logged payouts" />
                <KpiCard label="Active programs" :value="programs.length" hint="tracked budget lines" />
            </section>

            <div class="cc-card space-y-3.5 p-4">
                <form class="flex gap-2" @submit.prevent="apply">
                    <label class="relative block flex-1">
                        <span class="sr-only">Search disbursements</span>
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                        <input v-model="q" placeholder="Scan QR or search tracking no., voucher/GL ref, or beneficiary…"
                               class="w-full rounded-xl border border-white/15 bg-[#0c1122] py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-400 focus:ring-indigo-400/30" />
                        <button v-if="q" type="button" @click="q = ''; apply()" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-white/10"><X class="h-3.5 w-3.5" /></button>
                    </label>
                    <button class="cc-btn cc-btn-primary h-[2.625rem] px-5">Search</button>
                </form>
                <FilterTabs :model-value="status" :tabs="tabs" label="Filter payouts" @update:model-value="setStatus" />
            </div>

            <section v-if="applications.data.length" class="cc-card p-1.5">
                <ul class="divide-y divide-white/[0.06]">
                    <li v-for="a in applications.data" :key="a.id">
                        <button type="button" :aria-pressed="selectedId === a.id" @click="selectedId = a.id"
                                :class="['flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left transition',
                                         selectedId === a.id ? 'bg-indigo-500/15 ring-1 ring-inset ring-indigo-400/35' : 'hover:bg-white/[0.04]']">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-indigo-300">{{ a.disbursement_ref || a.tracking_number }}</span>
                                    <span class="truncate text-sm font-semibold text-slate-100">{{ a.beneficiary_name }}</span>
                                </span>
                                <span class="mt-0.5 block truncate text-xs text-slate-400">
                                    {{ a.program_name }} · Brgy. {{ a.barangay }} · {{ a.payout_mode }}
                                    <template v-if="a.partner_facility"> ({{ a.partner_facility }})</template>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-3">
                                <span class="text-sm font-extrabold tabular-nums text-emerald-300">{{ peso(a.grant_amount) }}</span>
                                <StatusBadge :status="isReady(a) ? 'approved' : 'released'" :label="isReady(a) ? 'Ready' : 'Released'" />
                                <ChevronRight class="h-4 w-4 text-slate-500" aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <div v-else class="rounded-3xl border-2 border-dashed border-ns-violet/20 p-10 text-center text-sm text-slate-400">
                No approved or disbursed grants yet.
            </div>

            <Pagination :links="applications.links" />
        </div>

        <template #context>
            <ContextPanel v-if="selected" :title="selected.beneficiary_name" :subtitle="selected.disbursement_ref || selected.tracking_number" @close="selectedId = null">
                <dl class="divide-y text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Program</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.program_name }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Grant Amount</dt><dd class="font-extrabold tabular-nums text-ns-ink">{{ peso(selected.grant_amount) }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Payout Mode</dt><dd class="font-semibold text-ns-ink">{{ selected.payout_mode }}</dd></div>
                    <div v-if="selected.partner_facility" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Partner Facility</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.partner_facility }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Approved</dt><dd class="text-right font-semibold text-ns-ink">{{ selected.approved_at }}</dd></div>
                    <div v-if="selected.disbursed_at" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Disbursed</dt><dd class="text-right font-semibold text-emerald-700">{{ selected.disbursed_at }} ({{ selected.disbursed_by }})</dd></div>
                </dl>

                <a :href="selected.verify_url" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 text-xs font-bold text-ns-violet hover:underline">
                    Open QR verification page <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                </a>

                <template v-if="isReady(selected)" #actions>
                    <button type="button" @click="releaseDialog = true"
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">
                        <Wallet class="h-4 w-4" aria-hidden="true" /> Release / Disburse
                    </button>
                </template>
            </ContextPanel>
        </template>

        <ConfirmDialog :open="releaseDialog && !!selected" title="Confirm grant disbursement"
                       :message="selected ? `Release ${peso(selected.grant_amount)} (${selected.payout_mode}) to ${selected.beneficiary_name}?` : ''"
                       confirm-label="Confirm release" :busy="releaseForm.processing" :disabled="!releaseForm.id_checked"
                       @confirm="confirmRelease" @cancel="releaseDialog = false">
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600">Voucher / E-Wallet / GL Reference</label>
                    <input v-model="releaseForm.disbursement_ref" type="text" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                </div>
                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                    <input v-model="releaseForm.id_checked" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                    I verified the claimant's valid ID / QR claim stub.
                </label>
            </div>
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>
