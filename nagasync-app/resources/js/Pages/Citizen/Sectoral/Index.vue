<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextInput from '@/Components/TextInput.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, CreditCard, ExternalLink, Paperclip, Send, Upload } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    registrations: { type: Array, default: () => [] },
    household: { type: Object, default: null },
});

const SECTOR_LABELS = {
    senior: 'Senior Citizen (OSCA)',
    pwd: 'Person with Disability (PDAO)',
    solo_parent: 'Solo Parent (CSWDO)',
};

const STATUS_LABELS = {
    registry_pending: 'Pending Barangay Check',
    brgy_confirmed: 'Barangay Confirmed (Sectoral Review)',
    verified_member: 'Validated (ID Printing Queued)',
    id_issued: 'Digital QR ID Active',
    payroll_active: 'Active + Pension Payroll Synced',
    rejected: 'Not Approved',
};

const SECTORAL_STEPS = ['Submitted', 'Barangay', 'Validated', 'ID Issued', 'Payroll'];
const stepIndexFor = (status) => ({
    registry_pending: 0,
    brgy_confirmed: 1,
    verified_member: 2,
    id_issued: 3,
    payroll_active: 4,
    rejected: -1,
}[status] ?? 0);

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);

const form = useForm({
    sector_type: 'senior',
    full_name: usePage().props.auth.user?.name ?? '',
    birth_date: '',
    disability_type: '',
    solo_parent_reason: '',
    dependents_count: 0,
    is_indigent: false,
    attachment_labels: ['Supporting Document'],
    files: [],
});

const fileNames = ref([]);
const onFilesPicked = (e) => {
    const list = [...(e.target.files ?? [])];
    form.files = list;
    form.attachment_labels = list.map((f) => f.name);
    fileNames.value = list.map((f) => f.name);
};

const submit = () => {
    form.post(route('sectoral.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('birth_date', 'disability_type', 'solo_parent_reason', 'dependents_count', 'files');
            fileNames.value = [];
        },
    });
};
</script>

<template>
    <Head title="Sectoral IDs & Digital Card" />
    <AuthenticatedLayout>
        <template #header>Senior Citizen, PWD &amp; Solo Parent IDs</template>

        <div class="mx-auto max-w-5xl space-y-6">
            <!-- Gradient Hero Banner -->
            <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-ns-navy via-ns-indigo to-ns-violet p-6 text-white shadow-card">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-white/95 backdrop-blur">
                            <CreditCard class="h-3.5 w-3.5" aria-hidden="true" />
                            Module D · OSCA · PDAO · CSWDO
                        </span>
                        <h1 class="mt-2.5 text-2xl font-extrabold tracking-tight">Sectoral Registry &amp; Digital QR IDs</h1>
                        <p class="mt-1 max-w-2xl text-xs text-white/80 sm:text-sm">
                            Enroll for Senior Citizen, PWD, or Solo Parent IDs with instant QR merchant verification and automatic quarterly pension sync.
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-3">
                        <div class="rounded-2xl bg-white/10 px-4 py-2.5 text-center backdrop-blur">
                            <p class="text-xl font-extrabold">{{ registrations.length }}</p>
                            <p class="text-[11px] text-white/80">Enrollments</p>
                        </div>
                        <div class="rounded-2xl bg-white/10 px-4 py-2.5 text-center backdrop-blur">
                            <p class="text-xl font-extrabold">{{ registrations.filter((r) => ['id_issued', 'payroll_active'].includes(r.status)).length }}</p>
                            <p class="text-[11px] text-white/80">Active IDs</p>
                        </div>
                    </div>
                </div>
            </section>

            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <!-- Enrollment form -->
            <section class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6">
                <div class="flex items-center gap-3 border-b border-ns-mist pb-4">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ns-violet/15 text-ns-violet">
                        <CreditCard class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="text-base font-extrabold text-ns-ink">Enroll for Sectoral Digital &amp; PVC ID</h2>
                        <p class="text-xs text-slate-600">
                            Validated by your Barangay and OSCA / PDAO / CSWDO. Eligible indigent Seniors &amp; PWDs auto-sync into quarterly pension payrolls.
                        </p>
                    </div>
                </div>

                <form class="mt-5 space-y-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <InputLabel for="sec-type" value="Sectoral category" />
                            <select id="sec-type" v-model="form.sector_type"
                                    class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                <option value="senior">Senior Citizen (OSCA)</option>
                                <option value="pwd">Person with Disability (PDAO)</option>
                                <option value="solo_parent">Solo Parent (CSWDO)</option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.sector_type" />
                        </div>
                        <div>
                            <InputLabel for="sec-name" value="Full name (as printed on ID)" />
                            <TextInput id="sec-name" v-model="form.full_name" type="text" required class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.full_name" />
                        </div>
                        <div>
                            <InputLabel for="sec-dob" value="Date of birth" />
                            <TextInput id="sec-dob" v-model="form.birth_date" type="date" required class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.birth_date" />
                        </div>
                    </div>

                    <div v-if="form.sector_type === 'pwd'">
                        <InputLabel for="pwd-type" value="Disability classification (Medical assessment)" />
                        <TextInput id="pwd-type" v-model="form.disability_type" type="text" required placeholder="e.g. Visual, Orthopedic, Psychosocial" class="mt-1 block w-full" />
                        <InputError class="mt-1" :message="form.errors.disability_type" />
                    </div>

                    <div v-if="form.sector_type === 'solo_parent'" class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="sp-reason" value="Solo parent circumstance (RA 11861)" />
                            <TextInput id="sp-reason" v-model="form.solo_parent_reason" type="text" required placeholder="e.g. Widowed, Unmarried parent, Abandonment" class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.solo_parent_reason" />
                        </div>
                        <div>
                            <InputLabel for="sp-deps" value="Number of dependent children" />
                            <TextInput id="sp-deps" v-model="form.dependents_count" type="number" min="0" max="30" class="mt-1 block w-full" />
                        </div>
                    </div>

                    <label class="flex cursor-pointer items-center gap-2.5 rounded-2xl bg-ns-canvas p-3.5 text-xs font-semibold text-ns-ink">
                        <input v-model="form.is_indigent" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                        Indigent household (eligible for Barangay living check &amp; quarterly social pension payroll auto-sync for Seniors/PWDs)
                    </label>

                    <div>
                        <InputLabel value="Supporting documents (Birth certificate, Medical disability certificate, or Solo Parent affidavit/civil registry)" />
                        <label class="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-mist px-4 py-2.5 text-xs font-bold text-ns-navy hover:bg-ns-violet/15">
                            <Upload class="h-4 w-4" aria-hidden="true" /> Upload files (JPG, PNG, PDF)
                            <input type="file" multiple accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="onFilesPicked" />
                        </label>
                        <ul v-if="fileNames.length" class="mt-2 flex flex-wrap gap-2">
                            <li v-for="n in fileNames" :key="n" class="inline-flex items-center gap-1 rounded-full bg-ns-canvas px-3 py-1 text-xs font-semibold">
                                <Paperclip class="h-3 w-3" aria-hidden="true" /> {{ n }}
                            </li>
                        </ul>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" :disabled="form.processing"
                                class="inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:brightness-110 disabled:opacity-50">
                            <Send class="h-4 w-4" aria-hidden="true" />
                            {{ form.processing ? 'Submitting…' : 'Submit enrollment' }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Active Digital IDs & Registrations -->
            <section class="space-y-4">
                <h2 class="text-base font-bold text-ns-ink">My Sectoral Registrations &amp; Digital QR IDs</h2>
                <div v-if="!registrations.length" class="rounded-3xl border border-dashed border-ns-mist bg-white p-8 text-center text-sm text-slate-500">
                    No sectoral ID enrollments yet.
                </div>

                <article v-for="r in registrations" :key="r.id" class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-ns-violet">{{ r.tracking_number }}</span>
                                <StatusBadge :status="r.status" :label="STATUS_LABELS[r.status] ?? r.status" />
                            </div>
                            <h3 class="mt-1 text-base font-extrabold text-ns-ink">
                                {{ SECTOR_LABELS[r.sector_type] ?? r.sector_type }} — {{ r.full_name }}
                            </h3>
                            <p class="text-xs text-slate-600">
                                <template v-if="r.id_number">ID No.: <strong class="font-mono text-ns-navy">{{ r.id_number }}</strong> · </template>
                                PVC Card: <span class="capitalize font-semibold">{{ r.pvc_print_status }}</span>
                                <template v-if="r.renewal_due_at"> · Renewal due: {{ r.renewal_due_at }}</template>
                            </p>
                        </div>
                        <span class="text-xs text-slate-500">{{ r.created_at }}</span>
                    </div>

                    <p v-if="r.remarks" class="mt-3 rounded-xl bg-red-50 p-3 text-xs font-semibold text-red-800">{{ r.remarks }}</p>

                    <!-- 5-Stage Progress Stepper -->
                    <div v-if="r.status !== 'rejected'" class="mt-4 grid grid-cols-5 gap-1.5 rounded-2xl bg-ns-canvas p-3">
                        <div v-for="(stepLabel, idx) in SECTORAL_STEPS" :key="stepLabel" class="flex flex-col items-center text-center">
                            <div
                                class="flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold transition"
                                :class="idx <= stepIndexFor(r.status) ? 'bg-ns-navy text-white' : 'bg-ns-mist text-slate-500'"
                            >
                                {{ idx + 1 }}
                            </div>
                            <span
                                class="mt-1 text-[10px] font-semibold leading-tight"
                                :class="idx <= stepIndexFor(r.status) ? 'text-ns-ink' : 'text-slate-400'"
                            >
                                {{ stepLabel }}
                            </span>
                        </div>
                    </div>

                    <!-- Premium Digital QR ID Card -->
                    <div v-if="r.verify_url" class="mt-4 overflow-hidden rounded-2xl border border-indigo-900/30 bg-gradient-to-br from-slate-900 via-ns-navy to-indigo-950 p-5 text-white shadow-lg">
                        <div class="flex flex-wrap items-center gap-5">
                            <img :src="r.qr_url" alt="Sectoral QR Digital ID" class="h-28 w-28 rounded-xl bg-white p-1.5 shadow-md" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-emerald-400/20 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-300 border border-emerald-400/30">
                                        City of Naga · Official Digital ID
                                    </span>
                                    <span v-if="r.status === 'payroll_active'" class="rounded-full bg-amber-400/20 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-200 border border-amber-400/30">
                                        Pension Payroll Active
                                    </span>
                                </div>
                                <p class="mt-2 text-lg font-extrabold tracking-tight text-white">{{ r.full_name }}</p>
                                <p class="text-xs text-indigo-200">
                                    {{ SECTOR_LABELS[r.sector_type] ?? r.sector_type }}
                                    <template v-if="r.id_number"> · ID: <span class="font-mono font-bold text-white">{{ r.id_number }}</span></template>
                                </p>
                                <p class="mt-1 text-[11px] text-indigo-200/80">
                                    Present this QR code to partner merchants for statutory discount verification or at City Hall.
                                </p>
                                <a :href="r.verify_url" target="_blank" rel="noopener"
                                   class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-white px-3.5 py-1.5 text-xs font-bold text-ns-navy shadow-sm hover:bg-indigo-50">
                                    Open Live Verification Card <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Synced Pension Payouts -->
                    <div v-if="r.payouts?.length" class="mt-3 rounded-2xl bg-ns-canvas p-3 text-xs">
                        <p class="font-bold text-ns-ink">Synced Quarterly Stipend Payrolls</p>
                        <ul class="mt-1.5 space-y-1">
                            <li v-for="p in r.payouts" :key="p.quarter" class="flex justify-between gap-3">
                                <span>{{ p.quarter }} ({{ p.status }})<template v-if="p.ref"> · {{ p.ref }}</template></span>
                                <span class="font-bold tabular-nums">{{ peso(p.amount) }}</span>
                            </li>
                        </ul>
                    </div>
                </article>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
