<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextInput from '@/Components/TextInput.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, BadgeCheck, CreditCard, ExternalLink, FileCheck2, GraduationCap, HeartHandshake, Paperclip, QrCode, Send, Upload } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    programs: { type: Array, default: () => [] },
    applications: { type: Array, default: () => [] },
    household: { type: Object, default: null },
});

const LEVEL_LABELS = {
    elementary: 'Elementary',
    jhs: 'Junior High School',
    shs: 'Senior High School',
    vocational: 'Vocational / TVET',
    college: 'College / Tertiary',
};

const CATEGORY_LABELS = {
    medical: 'Medical Assistance',
    burial: 'Burial Assistance',
    food_transport: 'Food & Transportation Crisis Aid',
};

const STATUS_LABEL = {
    submitted: 'Submitted (Barangay check)',
    brgy_endorsed: 'Barangay Endorsed (to CSWDO)',
    brgy_verified: 'Barangay Indigency Verified',
    assessed: 'CSWDO GIS Assessed',
    case_assessed: 'Social Case Assessed',
    approved: 'Approved (Ready for Claim)',
    approved_gl_cash: 'Approved (GL / Cash Ready)',
    disbursed: 'Disbursed',
    released: 'Released',
    rejected: 'Not Approved',
};

const ASSISTANCE_STEPS = ['Submitted', 'Barangay', 'CSWDO GIS', 'Approved', 'Released'];
const stepIndexFor = (status) => ({
    submitted: 0,
    brgy_endorsed: 1,
    brgy_verified: 1,
    assessed: 2,
    case_assessed: 2,
    approved: 3,
    approved_gl_cash: 3,
    disbursed: 4,
    released: 4,
    rejected: -1,
}[status] ?? 0);

const flashSuccess = computed(() => usePage().props.flash?.success ?? null);
const activeModule = ref('educational');

const filteredPrograms = computed(() => props.programs.filter((p) => p.module === activeModule.value));

const form = useForm({
    assistance_program_id: filteredPrograms.value[0]?.id ?? '',
    category: 'educational',
    beneficiary_name: usePage().props.auth.user?.name ?? '',
    student_lrn: '',
    education_level: 'college',
    school_name: '',
    has_other_national_grant: false,
    is_emergency: false,
    payout_mode: 'cash',
    landbank_card_last4: '',
    supporting_notes: '',
    attachment_labels: ['Supporting Document'],
    files: [],
});

const selectedProgram = computed(() => props.programs.find((p) => p.id === Number(form.assistance_program_id)) ?? null);

watch(activeModule, (mod) => {
    const first = props.programs.find((p) => p.module === mod);
    form.assistance_program_id = first?.id ?? '';
    form.category = mod === 'educational' ? 'educational' : (mod === '4ps' ? '4ps' : 'medical');
    form.is_emergency = mod === 'aics';
    form.payout_mode = mod === '4ps' ? 'landbank_atm' : 'cash';
    form.clearErrors();
});

watch(selectedProgram, (p) => {
    if (!p) return;
    if (['educational', '4ps'].includes(p.module) && p.eligible_levels?.length && !p.eligible_levels.includes(form.education_level)) {
        form.education_level = p.eligible_levels[0];
    }
    if (p.code === 'aics-medical') form.category = 'medical';
    else if (p.code === 'aics-burial') form.category = 'burial';
    else if (p.code === 'aics-crisis') form.category = 'food_transport';
});

const DEFAULT_EDU_DOCS = [
    { label: 'Authenticated Matriculation of Student', copies: 3, required: true },
    { label: 'Valid ID / School ID', copies: 3, required: true },
    { label: 'Certificate of Indigency', copies: 3, required: true },
    { label: 'Letter of Intent', copies: 3, required: true },
];

const DEFAULT_4PS_DOCS = [
    { label: 'Birth Certificate', copies: 1, required: true },
    { label: 'Valid ID', copies: 1, required: true },
    { label: 'Marriage Contract', copies: 1, required: false },
    { label: 'School Enrollment of Students', copies: 1, required: true },
    { label: 'Member Household Verification', copies: 1, required: true },
];

const activeChecklist = computed(() => {
    if (selectedProgram.value?.required_documents?.length) {
        return selectedProgram.value.required_documents;
    }
    if (activeModule.value === 'educational') return DEFAULT_EDU_DOCS;
    if (activeModule.value === '4ps') return DEFAULT_4PS_DOCS;
    return [];
});

const pickMember = (m) => {
    form.beneficiary_name = m.full_name;
    if (m.student_lrn) form.student_lrn = m.student_lrn;
};

const fileNames = ref([]);
const onFilesPicked = (e) => {
    const list = [...(e.target.files ?? [])];
    form.files = list;
    form.attachment_labels = list.map((f) => f.name);
    fileNames.value = list.map((f) => f.name);
};

const estimatedGrant = computed(() => {
    const tiers = selectedProgram.value?.grant_tiers;
    if (!tiers || !form.education_level) return null;
    return tiers[form.education_level] ?? null;
});

const submit = () => {
    form.post(route('assistance.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('student_lrn', 'school_name', 'supporting_notes', 'files');
            fileNames.value = [];
        },
    });
};
</script>

<template>
    <Head title="Educational Assistance & AICS" />
    <AuthenticatedLayout>
        <template #header>Assistance &amp; Crisis Aid</template>

        <div class="mx-auto max-w-5xl space-y-6">
            <!-- Gradient Hero Banner -->
            <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-ns-navy via-ns-indigo to-ns-violet p-6 text-white shadow-card">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-white/95 backdrop-blur">
                            <HeartHandshake class="h-3.5 w-3.5" aria-hidden="true" />
                            Two-Tier LGU Assistance Portal
                        </span>
                        <h1 class="mt-2.5 text-2xl font-extrabold tracking-tight">Educational Assistance &amp; AICS Crisis Aid</h1>
                        <p class="mt-1 max-w-2xl text-xs text-white/80 sm:text-sm">
                            Apply online with automatic Barangay endorsement, CSWDO social case assessment, and QR-verified Treasury or Guarantee Letter release.
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-3">
                        <div class="rounded-2xl bg-white/10 px-4 py-2.5 text-center backdrop-blur">
                            <p class="text-xl font-extrabold">{{ applications.length }}</p>
                            <p class="text-[11px] text-white/80">Applications</p>
                        </div>
                        <div class="rounded-2xl bg-white/10 px-4 py-2.5 text-center backdrop-blur">
                            <p class="text-xl font-extrabold">{{ applications.filter((a) => ['approved', 'approved_gl_cash', 'disbursed', 'released'].includes(a.status)).length }}</p>
                            <p class="text-[11px] text-white/80">Approved</p>
                        </div>
                    </div>
                </div>
            </section>

            <div v-if="flashSuccess" role="status"
                 class="flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">
                <BadgeCheck class="h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                {{ flashSuccess }}
            </div>

            <!-- Household link banner -->
            <div v-if="household" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-ns-mist bg-white p-4 shadow-card">
                <div class="text-sm">
                    <p class="font-bold text-ns-ink">
                        Linked Household: <span class="font-mono text-ns-violet">{{ household.household_code }}</span>
                        <span v-if="household.is_4ps" class="ml-2 rounded-full bg-sky-100 px-2 py-0.5 text-xs font-bold text-sky-900">4Ps Household</span>
                    </p>
                    <p class="text-xs text-slate-600">Select a household member below to pre-fill student details &amp; LRN.</p>
                </div>
                <div v-if="household.members?.length" class="flex flex-wrap gap-1.5">
                    <button v-for="m in household.members" :key="m.id" type="button" @click="pickMember(m)"
                            class="rounded-xl border border-ns-mist bg-ns-canvas px-3 py-1.5 text-xs font-semibold text-ns-ink hover:border-ns-violet/50">
                        {{ m.full_name }}<template v-if="m.student_lrn"> ({{ m.student_lrn }})</template>
                    </button>
                </div>
            </div>

            <!-- Module switcher & application form -->
            <section class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card sm:p-6">
                <div class="flex flex-wrap gap-2 border-b border-ns-mist pb-4">
                    <button type="button" @click="activeModule = 'educational'"
                            :class="['inline-flex items-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-bold transition',
                                     activeModule === 'educational' ? 'bg-ns-navy text-white shadow-sm' : 'bg-ns-canvas text-slate-700 hover:bg-ns-mist']">
                        <GraduationCap class="h-4 w-4" aria-hidden="true" /> Educational Assistance
                    </button>
                    <button type="button" @click="activeModule = '4ps'"
                            :class="['inline-flex items-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-bold transition',
                                     activeModule === '4ps' ? 'bg-sky-600 text-white shadow-sm' : 'bg-ns-canvas text-slate-700 hover:bg-ns-mist']">
                        <CreditCard class="h-4 w-4" aria-hidden="true" /> 4Ps (Landbank ATM)
                    </button>
                    <button type="button" @click="activeModule = 'aics'"
                            :class="['inline-flex items-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-bold transition',
                                     activeModule === 'aics' ? 'bg-ns-coral text-white shadow-sm' : 'bg-ns-canvas text-slate-700 hover:bg-ns-mist']">
                        <HeartHandshake class="h-4 w-4" aria-hidden="true" /> AICS Medical, Burial &amp; Crisis
                    </button>
                </div>

                <form class="mt-5 space-y-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="prog" value="Agency / Program" />
                            <select id="prog" v-model="form.assistance_program_id" required
                                    class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                <option v-for="p in filteredPrograms" :key="p.id" :value="p.id">
                                    {{ p.name }} ({{ p.agency }})
                                </option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.assistance_program_id" />
                        </div>

                        <div>
                            <InputLabel for="ben-name" :value="activeModule === 'educational' ? 'Student full name' : 'Beneficiary / Patient full name'" />
                            <TextInput id="ben-name" v-model="form.beneficiary_name" type="text" required class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.beneficiary_name" />
                        </div>
                    </div>

                    <template v-if="activeModule === 'educational'">
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <InputLabel for="edu-level" value="Education level" />
                                <select id="edu-level" v-model="form.education_level" required
                                        class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option v-for="lvl in (selectedProgram?.eligible_levels ?? [])" :key="lvl" :value="lvl">
                                        {{ LEVEL_LABELS[lvl] ?? lvl }}
                                    </option>
                                </select>
                                <InputError class="mt-1" :message="form.errors.education_level" />
                            </div>
                            <div>
                                <InputLabel for="lrn" value="Student LRN (for deduplication)" />
                                <TextInput id="lrn" v-model="form.student_lrn" type="text" required placeholder="12-digit LRN" class="mt-1 block w-full" />
                                <InputError class="mt-1" :message="form.errors.student_lrn" />
                            </div>
                            <div>
                                <InputLabel for="school" value="School / University" />
                                <TextInput id="school" v-model="form.school_name" type="text" required placeholder="e.g. Ateneo de Naga / UNC" class="mt-1 block w-full" />
                                <InputError class="mt-1" :message="form.errors.school_name" />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-ns-canvas p-3.5 text-xs">
                            <label class="flex cursor-pointer items-center gap-2 font-semibold text-ns-ink">
                                <input v-model="form.has_other_national_grant" type="checkbox" class="rounded border-slate-300 text-ns-violet" />
                                Currently receiving another national government scholarship/grant
                            </label>
                            <p v-if="estimatedGrant" class="font-bold text-ns-navy">
                                Benchmark grant tier: <span class="tabular-nums">{{ peso(estimatedGrant) }}</span>
                                <template v-if="selectedProgram?.household_cap"> · Cap: {{ selectedProgram.household_cap }} per household</template>
                            </p>
                        </div>
                        <InputError :message="form.errors.has_other_national_grant" />
                    </template>

                    <template v-else-if="activeModule === '4ps'">
                        <div class="rounded-2xl border border-sky-200 bg-sky-50/80 p-3.5 text-xs text-sky-950">
                            <p class="font-extrabold">4Ps Payout Schedule: To be updated / announced for releasing of money</p>
                            <p class="mt-0.5 text-sky-800">Claims are released via your registered <strong>Landbank ATM Card</strong> once the DSWD/Treasury release date is announced.</p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <InputLabel for="4ps-level" value="Student grade / year level" />
                                <select id="4ps-level" v-model="form.education_level"
                                        class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option v-for="(lbl, lvl) in LEVEL_LABELS" :key="lvl" :value="lvl">{{ lbl }}</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="4ps-school" value="School Enrollment of Student" />
                                <TextInput id="4ps-school" v-model="form.school_name" type="text" required placeholder="School name" class="mt-1 block w-full" />
                                <InputError class="mt-1" :message="form.errors.school_name" />
                            </div>
                            <div>
                                <InputLabel for="lbp-last4" value="Landbank ATM Card (Last 4 digits)" />
                                <TextInput id="lbp-last4" v-model="form.landbank_card_last4" type="text" maxlength="4" placeholder="e.g. 4821" class="mt-1 block w-full font-mono" />
                                <InputError class="mt-1" :message="form.errors.landbank_card_last4" />
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="aics-cat" value="Assistance category" />
                                <select id="aics-cat" v-model="form.category"
                                        class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option v-for="(lbl, key) in CATEGORY_LABELS" :key="key" :value="key">{{ lbl }}</option>
                                </select>
                            </div>
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                                <input v-model="form.is_emergency" type="checkbox" class="rounded border-slate-300 text-ns-coral" />
                                <AlertTriangle class="h-4 w-4 shrink-0 text-amber-700" aria-hidden="true" />
                                Flag as urgent hospital confinement / burial crisis (4-hour Barangay SLA)
                            </label>
                        </div>
                    </template>

                    <div>
                        <InputLabel for="notes" :value="activeModule === 'educational' ? 'Enrollment / household notes (optional)' : 'Hospital / crisis details (clinical abstract, hospital, or funeral info)'" />
                        <textarea id="notes" v-model="form.supporting_notes" rows="2"
                                  class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
                    </div>

                    <!-- Required Documents Checklist (3 Xerox Copies for Educational, 5-item for 4Ps) -->
                    <div v-if="activeChecklist.length" class="rounded-2xl border border-indigo-100 bg-indigo-50/60 p-4">
                        <p class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-ns-navy">
                            <FileCheck2 class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                            {{ activeModule === 'educational' ? 'Required Documents (Must have 3 Xerox Copies of each)' : '4Ps Required Documents & Household Checklist' }}
                        </p>
                        <ul class="mt-2.5 grid gap-2 sm:grid-cols-2">
                            <li v-for="doc in activeChecklist" :key="doc.label"
                                class="flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-ns-ink ring-1 ring-ns-mist">
                                <span>{{ doc.label }}</span>
                                <span v-if="doc.copies > 1" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                    {{ doc.copies }} Xerox Copies
                                </span>
                                <span v-else-if="!doc.required" class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                                    Optional
                                </span>
                                <span v-else class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                    Required
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <InputLabel value="Upload Supporting Documents (JPG, PNG, PDF)" />
                        <label class="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-mist px-4 py-2.5 text-xs font-bold text-ns-navy hover:bg-ns-violet/15">
                            <Upload class="h-4 w-4" aria-hidden="true" /> Choose file(s) (JPG, PNG, PDF)
                            <input type="file" multiple accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="onFilesPicked" />
                        </label>
                        <ul v-if="fileNames.length" class="mt-2 flex flex-wrap gap-2">
                            <li v-for="n in fileNames" :key="n" class="inline-flex items-center gap-1 rounded-full bg-ns-canvas px-3 py-1 text-xs font-semibold text-ns-ink ring-1 ring-ns-mist">
                                <Paperclip class="h-3 w-3" aria-hidden="true" /> {{ n }}
                            </li>
                        </ul>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button type="submit" :disabled="form.processing"
                                class="inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:brightness-110 disabled:opacity-50">
                            <Send class="h-4 w-4" aria-hidden="true" />
                            {{ form.processing ? 'Submitting…' : 'Submit application' }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- My applications -->
            <section class="space-y-3">
                <h2 class="text-base font-bold text-ns-ink">My Assistance Applications</h2>
                <div v-if="!applications.length" class="rounded-3xl border border-dashed border-ns-mist bg-white p-8 text-center text-sm text-slate-500">
                    No educational or AICS applications submitted yet.
                </div>

                <article v-for="a in applications" :key="a.id" class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-ns-violet">{{ a.tracking_number }}</span>
                                <span v-if="a.is_emergency" class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800">URGENT SLA</span>
                                <StatusBadge :status="a.status" :label="STATUS_LABEL[a.status] ?? a.status" />
                            </div>
                            <h3 class="mt-1 text-base font-extrabold text-ns-ink">{{ a.program_name }}</h3>
                            <p class="text-xs text-slate-600">
                                Beneficiary: <strong>{{ a.beneficiary_name }}</strong>
                                <template v-if="a.student_lrn"> · LRN: <span class="font-mono">{{ a.student_lrn }}</span></template>
                                <template v-if="a.grant_amount"> · Grant: <strong>{{ peso(a.grant_amount) }}</strong></template>
                            </p>
                        </div>
                        <span class="text-xs text-slate-500">{{ a.created_at }}</span>
                    </div>

                    <p v-if="a.remarks" class="mt-3 rounded-xl bg-red-50 p-3 text-xs font-semibold text-red-800">{{ a.remarks }}</p>

                    <div v-if="a.module === '4ps' || a.payout_mode === 'landbank_atm'" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-sky-200 bg-sky-50/80 px-3.5 py-2.5 text-xs">
                        <span class="font-bold text-sky-950">
                            Landbank ATM Card
                            <template v-if="a.landbank_card_last4"> (•••• {{ a.landbank_card_last4 }})</template>
                        </span>
                        <span class="rounded-full bg-white px-2.5 py-0.5 font-bold text-sky-800 ring-1 ring-sky-200">
                            {{ a.release_announcement || 'To be updated / announced for releasing of money' }}
                        </span>
                    </div>

                    <!-- 5-Stage Progress Stepper -->
                    <div v-if="a.status !== 'rejected'" class="mt-4 grid grid-cols-5 gap-1.5 rounded-2xl bg-ns-canvas p-3">
                        <div v-for="(stepLabel, idx) in ASSISTANCE_STEPS" :key="stepLabel" class="flex flex-col items-center text-center">
                            <div
                                class="flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold transition"
                                :class="idx <= stepIndexFor(a.status) ? 'bg-ns-navy text-white' : 'bg-ns-mist text-slate-500'"
                            >
                                {{ idx + 1 }}
                            </div>
                            <span
                                class="mt-1 text-[10px] font-semibold leading-tight"
                                :class="idx <= stepIndexFor(a.status) ? 'text-ns-ink' : 'text-slate-400'"
                            >
                                {{ stepLabel }}
                            </span>
                        </div>
                    </div>

                    <div v-if="a.verify_url" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs">
                        <div>
                            <p class="flex items-center gap-1.5 font-bold text-emerald-900">
                                <QrCode class="h-4 w-4 text-emerald-700" aria-hidden="true" />
                                {{ a.payout_mode === 'guarantee_letter' ? 'QR Guarantee Letter (GL)' : 'QR Claim Pass' }}
                                <span v-if="a.disbursement_ref" class="font-mono">({{ a.disbursement_ref }})</span>
                            </p>
                            <p v-if="a.partner_facility" class="mt-0.5 text-emerald-800">Partner Facility: {{ a.partner_facility }}</p>
                        </div>
                        <a :href="a.verify_url" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 font-bold text-white hover:bg-emerald-700">
                            Open QR pass <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                        </a>
                    </div>
                </article>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
