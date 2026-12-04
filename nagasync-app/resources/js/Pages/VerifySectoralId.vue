<script setup>
import GovBanner from '@/Components/GovBanner.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    valid: Boolean,
    expired: Boolean,
    status: String,
    sectorType: String,
    idNumber: String,
    trackingNumber: String,
    holder: String,
    barangay: String,
    issuedAt: String,
    renewalDueAt: String,
    pvcStatus: String,
});

const SECTOR_LABELS = {
    senior: 'Senior Citizen ID (OSCA)',
    pwd: 'Person with Disability ID (PDAO)',
    solo_parent: 'Solo Parent ID (CSWDO)',
};
</script>

<template>
    <Head title="Sectoral Digital ID Verification" />
    <div class="flex min-h-screen flex-col bg-ns-canvas">
        <GovBanner />

        <div class="flex flex-1 items-center justify-center p-4">
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-ns-mist bg-white shadow-card">
                <div class="bg-ns-navy px-6 py-4 text-center text-white">
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-white/60">Sectoral ID &amp; Merchant Discount Verification</p>
                    <p class="text-lg font-extrabold">NagaSync</p>
                </div>

                <div class="p-6">
                    <div v-if="valid" class="mb-4 rounded-xl bg-emerald-100 p-3 text-center text-emerald-900">
                        <p class="text-lg font-bold">ACTIVE SECTORAL ID</p>
                        <p class="mt-0.5 text-xs">Verified for statutory privileges and merchant discounts.</p>
                    </div>
                    <div v-else-if="expired" class="mb-4 rounded-xl bg-amber-100 p-3 text-center text-amber-900">
                        <p class="text-lg font-bold">EXPIRED / DUE FOR RENEWAL</p>
                        <p class="mt-0.5 text-xs">Renewal was due {{ renewalDueAt }}.</p>
                    </div>
                    <div v-else class="mb-4 rounded-xl bg-red-100 p-3 text-center text-lg font-bold text-red-800">
                        NOT ACTIVE ({{ String(status ?? '').replace(/_/g, ' ').toUpperCase() }})
                    </div>

                    <dl class="divide-y divide-ns-mist text-sm">
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Sector</dt><dd class="text-right font-semibold">{{ SECTOR_LABELS[sectorType] ?? sectorType }}</dd></div>
                        <div v-if="idNumber" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">ID Number</dt><dd class="font-mono font-extrabold text-ns-navy">{{ idNumber }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Holder</dt><dd class="font-semibold">{{ holder }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Barangay</dt><dd class="font-semibold">{{ barangay }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Issued</dt><dd>{{ issuedAt ?? '-' }}</dd></div>
                        <div v-if="renewalDueAt" class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Renewal Due</dt><dd>{{ renewalDueAt }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">PVC Card</dt><dd class="capitalize">{{ pvcStatus }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">Registry Ref</dt><dd class="font-mono text-xs">{{ trackingNumber }}</dd></div>
                    </dl>
                    <p class="mt-4 text-center text-xs text-slate-400">NagaSync unified sectoral ID verification</p>
                </div>
            </div>
        </div>
    </div>
</template>
