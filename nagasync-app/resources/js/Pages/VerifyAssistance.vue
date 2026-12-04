<script setup>
import GovBanner from '@/Components/GovBanner.vue';
import { peso } from '@/utils/money';
import { Head } from '@inertiajs/vue3';

defineProps({
    valid: Boolean,
    released: Boolean,
    status: String,
    trackingNumber: String,
    disbursementRef: String,
    programName: String,
    agency: String,
    payoutMode: String,
    partnerFacility: String,
    grantAmount: Number,
    beneficiary: String,
    barangay: String,
    approvedAt: String,
    disbursedAt: String,
});

const MODE_LABELS = {
    cash: 'Over-the-Counter Cash Claim',
    ewallet: 'E-Wallet / Bank Transfer',
    guarantee_letter: 'Partner Facility Guarantee Letter (GL)',
};
</script>

<template>
    <Head title="Assistance & Guarantee Letter Verification" />
    <div class="flex min-h-screen flex-col bg-ns-canvas">
        <GovBanner />

        <div class="flex flex-1 items-center justify-center p-4">
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-ns-mist bg-white shadow-card">
                <div class="bg-ns-navy px-6 py-4 text-center text-white">
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-white/60">LGU Assistance &amp; GL Verification</p>
                    <p class="text-lg font-extrabold">NagaSync</p>
                </div>

                <div class="p-6">
                    <div v-if="released" class="mb-4 rounded-xl bg-emerald-100 p-3 text-center text-emerald-900">
                        <p class="text-lg font-bold">DISBURSED / RELEASED</p>
                        <p class="mt-0.5 text-xs">Released on {{ disbursedAt ?? '-' }}</p>
                    </div>
                    <div v-else-if="valid" class="mb-4 rounded-xl bg-sky-100 p-3 text-center text-sky-900">
                        <p class="text-lg font-bold">APPROVED CLAIM / GL PASS</p>
                        <p class="mt-0.5 text-xs">Authorized for release at City Treasury or partner hospital/funeral home.</p>
                    </div>
                    <div v-else class="mb-4 rounded-xl bg-red-100 p-3 text-center text-lg font-bold text-red-800">
                        NOT AUTHORIZED ({{ String(status ?? '').replace(/_/g, ' ').toUpperCase() }})
                    </div>

                    <dl class="divide-y divide-ns-mist text-sm">
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Program</dt><dd class="text-right font-semibold">{{ programName }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Agency</dt><dd class="font-semibold">{{ agency }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Beneficiary</dt><dd class="font-semibold">{{ beneficiary }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Barangay</dt><dd class="font-semibold">{{ barangay }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Mode</dt><dd class="text-right font-semibold">{{ MODE_LABELS[payoutMode] ?? payoutMode }}</dd></div>
                        <div v-if="partnerFacility" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Partner Facility</dt><dd class="text-right font-semibold">{{ partnerFacility }}</dd></div>
                        <div v-if="grantAmount !== null" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Authorized Grant</dt><dd class="font-extrabold tabular-nums text-ns-navy">{{ peso(grantAmount) }}</dd></div>
                        <div v-if="disbursementRef" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Voucher / GL Ref</dt><dd class="font-mono font-semibold">{{ disbursementRef }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Tracking No.</dt><dd class="font-mono">{{ trackingNumber }}</dd></div>
                    </dl>
                    <p class="mt-4 text-center text-xs text-slate-400">NagaSync live assistance verification</p>
                </div>
            </div>
        </div>
    </div>
</template>
