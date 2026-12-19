<script setup>
import InputError from '@/Components/InputError.vue';
import KpiCard from '@/Components/KpiCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Download, Landmark, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    payrolls: Array,
    eligibleCount: Number,
    defaultQuarter: String,
    activePayroll: Object,
});

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);

const form = useForm({
    quarter: props.defaultQuarter ?? '2026-Q4',
    stipend_amount: 1500,
});

const generate = () => form.post(route('treasury.payrolls.store'), { preserveScroll: true });

const disburse = (itemId) => router.post(route('treasury.payrolls.disburse', itemId), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Quarterly Pension Payrolls" />
    <AuthenticatedLayout>
        <template #header>Quarterly Social Pension Payrolls</template>

        <div class="mx-auto max-w-7xl space-y-6">
            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-400/25 bg-emerald-500/15 px-4 py-3 text-sm font-semibold text-emerald-200">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-300" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard label="Eligible Seniors &amp; PWDs" :value="eligibleCount" hint="auto-synced indigent IDs" />
                <KpiCard label="Payroll batches" :value="payrolls.length" hint="quarterly stipend runs" />
                <KpiCard label="Active batch items" :value="activePayroll?.items?.length ?? 0" :hint="activePayroll?.quarter ?? 'None selected'" />
                <KpiCard label="Pending payouts" :value="activePayroll?.items?.filter((i) => i.status === 'pending').length ?? 0" hint="in selected batch" />
            </section>

            <!-- Generate Quarterly Payroll -->
            <section class="cc-card p-5">
                <h2 class="flex items-center gap-2 text-sm font-bold text-slate-100">
                    <Landmark class="h-4 w-4 text-indigo-300" aria-hidden="true" /> Auto-Sync Quarterly Pension Payroll
                </h2>
                <p class="mt-1 text-xs text-slate-400">
                    Automatically pulls every active indigent Senior Citizen and PWD ID not yet paid for the selected quarter without repeat applications.
                </p>

                <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="generate">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">Quarter (YYYY-Q#)</label>
                        <input v-model="form.quarter" type="text" required class="mt-1 rounded-xl border border-white/15 bg-[#0c1122] px-3 py-2 text-sm text-slate-100" />
                        <InputError class="mt-1" :message="form.errors.quarter" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">Quarterly stipend (PHP)</label>
                        <input v-model="form.stipend_amount" type="number" min="100" step="0.01" required class="mt-1 rounded-xl border border-white/15 bg-[#0c1122] px-3 py-2 text-sm text-slate-100" />
                        <InputError class="mt-1" :message="form.errors.stipend_amount" />
                    </div>
                    <button type="submit" :disabled="form.processing" class="cc-btn cc-btn-primary h-[2.5rem]">
                        {{ form.processing ? 'Generating…' : 'Sync & generate payroll' }}
                    </button>
                </form>
            </section>

            <!-- Payroll Batches + Selected Items -->
            <div class="grid gap-6 lg:grid-cols-3">
                <section class="cc-card p-4 space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Payroll Batches</h3>
                    <ul v-if="payrolls.length" class="space-y-2">
                        <li v-for="p in payrolls" :key="p.id">
                            <Link :href="route('treasury.payrolls', { payroll_id: p.id })"
                                  :class="['block rounded-xl border p-3 transition',
                                           activePayroll?.id === p.id ? 'border-indigo-400/50 bg-indigo-500/15' : 'border-white/[0.08] hover:bg-white/[0.04]']">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono text-xs font-bold text-indigo-300">{{ p.payroll_code }}</span>
                                    <StatusBadge :status="p.status === 'completed' ? 'released' : 'pending'" :label="p.status" />
                                </div>
                                <p class="mt-1 text-sm font-semibold text-slate-100">{{ p.quarter }} · {{ peso(p.total_amount) }}</p>
                                <p class="text-xs text-slate-400">{{ p.disbursed_count }}/{{ p.items_count }} disbursed</p>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-slate-400">No quarterly payrolls generated yet.</p>
                </section>

                <section class="cc-card p-5 lg:col-span-2">
                    <div v-if="activePayroll">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/[0.08] pb-3.5">
                            <div>
                                <h3 class="text-sm font-bold text-slate-100">{{ activePayroll.payroll_code }} ({{ activePayroll.quarter }})</h3>
                                <p class="text-xs text-slate-400">{{ activePayroll.items.length }} synced indigent beneficiary(ies)</p>
                            </div>
                            <a :href="route('treasury.payrolls.export', activePayroll.id)" class="cc-btn cc-btn-ghost">
                                <Download class="h-4 w-4" aria-hidden="true" /> Export COA CSV
                            </a>
                        </div>

                        <ul class="mt-3 divide-y divide-white/[0.06]">
                            <li v-for="item in activePayroll.items" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-100">{{ item.full_name }}</p>
                                    <p class="text-xs text-slate-400">
                                        <span class="font-mono">{{ item.id_number }}</span> · {{ item.sector_type }} · Brgy. {{ item.barangay }}
                                        <template v-if="item.disbursement_ref"> · Ref: {{ item.disbursement_ref }}</template>
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-bold tabular-nums text-emerald-300">{{ peso(item.amount) }}</span>
                                    <StatusBadge :status="item.status === 'disbursed' ? 'released' : 'pending'" :label="item.status" />
                                    <button v-if="item.status === 'pending'" type="button" @click="disburse(item.id)"
                                            class="cc-btn cc-btn-primary h-8 px-3 text-xs">
                                        <Wallet class="h-3.5 w-3.5" aria-hidden="true" /> Disburse
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </div>
                    <p v-else class="text-sm text-slate-400">Generate or select a quarterly payroll batch to disburse stipends.</p>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
