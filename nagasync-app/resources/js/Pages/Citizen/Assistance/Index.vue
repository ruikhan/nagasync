<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextInput from '@/Components/TextInput.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { peso } from '@/utils/money';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, BadgeCheck, CheckCircle2, Clock, CreditCard, ExternalLink, FileCheck2, GraduationCap, HeartHandshake, IdCard, Lock, Paperclip, QrCode, Send, ShieldAlert, ShieldCheck, Sparkles, Trash2, Upload } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    programs: { type: Array, default: () => [] },
    applications: { type: Array, default: () => [] },
    usableResidencyCert: { type: Object, default: null },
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
    eligibility_pending: 'Eligibility Under Review',
    eligibility_approved: 'Eligibility Approved (Upload Docs)',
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
    eligibility_pending: -1,
    eligibility_approved: -1,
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
    school_id: null,
    attachment_labels: ['Supporting Document'],
    files: [],
});

const schoolIdName = ref('');
const schoolIdPreviewUrl = ref(null);
const localSchoolIdError = ref('');

watch(() => form.school_id, (file) => {
    if (schoolIdPreviewUrl.value) URL.revokeObjectURL(schoolIdPreviewUrl.value);
    schoolIdPreviewUrl.value = file && file.type?.startsWith('image/') ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => {
    if (schoolIdPreviewUrl.value) URL.revokeObjectURL(schoolIdPreviewUrl.value);
});

const onSchoolIdPicked = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const okTypes = ['image/jpeg', 'image/png', 'application/pdf'];
    if (!okTypes.includes(file.type)) {
        localSchoolIdError.value = 'School ID must be a JPG, PNG, or PDF file.';
        form.school_id = null;
        schoolIdName.value = '';
        e.target.value = '';
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        localSchoolIdError.value = 'School ID file must be 5 MB or smaller.';
        form.school_id = null;
        schoolIdName.value = '';
        e.target.value = '';
        return;
    }
    localSchoolIdError.value = '';
    form.school_id = file;
    schoolIdName.value = file.name;
};

const removeSchoolId = () => {
    form.school_id = null;
    schoolIdName.value = '';
    localSchoolIdError.value = '';
};

const selectedProgram = computed(() => props.programs.find((p) => p.id === Number(form.assistance_program_id)) ?? null);
const availableEduLevels = computed(() => (
    selectedProgram.value?.eligible_levels?.length
        ? selectedProgram.value.eligible_levels
        : Object.keys(LEVEL_LABELS)
));

watch(filteredPrograms, (list) => {
    if (!list.length) {
        form.assistance_program_id = '';
        return;
    }
    if (!list.some((p) => p.id === Number(form.assistance_program_id))) {
        form.assistance_program_id = list[0].id;
    }
}, { immediate: true });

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
    { label: 'Certificate of Residency / Indigency', copies: 3, required: true },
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

// Two-phase Educational Assistance state:
// 1) Citizen checks eligibility -> pending staff approval ('eligibility_pending')
// 2) Staff approves eligibility -> unlocks requirements form ('eligibility_approved')
const educationalApps = computed(() => props.applications.filter((a) => a.module === 'educational'));
const approvedEligibilityApp = computed(() => educationalApps.value.find((a) => a.status === 'eligibility_approved') ?? null);
const pendingEligibilityApp = computed(() => educationalApps.value.find((a) => a.status === 'eligibility_pending') ?? null);
const latestRejectedEduApp = computed(() => {
    const latest = educationalApps.value[0];
    return latest && latest.status === 'rejected' ? latest : null;
});

// Live client-side eligibility check feedback before submission
const clientEligibilityIssues = computed(() => {
    if (activeModule.value !== 'educational' || !selectedProgram.value) return [];
    const issues = [];
    const p = selectedProgram.value;
    if (p.eligible_levels?.length && !p.eligible_levels.includes(form.education_level)) {
        issues.push(`${p.name} does not cover ${LEVEL_LABELS[form.education_level] ?? form.education_level}.`);
    }
    if (p.requires_4ps && !props.household?.is_4ps) {
        issues.push(`${p.name} requires an active 4Ps-tagged household profile.`);
    }
    if (p.excludes_national_grant && form.has_other_national_grant) {
        issues.push(`${p.name} is unavailable to students already receiving another national grant.`);
    }
    return issues;
});

const reqForm = useForm({
    supporting_notes: '',
    use_linked_cert: Boolean(props.usableResidencyCert),
    residency_indigency_cert: null,
    attachment_labels: [],
    files: [],
});
const reqFileNames = ref([]);
const residencyCertName = ref('');
const localResidencyCertError = ref('');

const onResidencyCertPicked = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const okTypes = ['image/jpeg', 'image/png', 'application/pdf'];
    if (!okTypes.includes(file.type)) {
        localResidencyCertError.value = 'Certificate of Residency / Indigency must be a JPG, PNG, or PDF file.';
        reqForm.residency_indigency_cert = null;
        residencyCertName.value = '';
        e.target.value = '';
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        localResidencyCertError.value = 'File must be 5 MB or smaller.';
        reqForm.residency_indigency_cert = null;
        residencyCertName.value = '';
        e.target.value = '';
        return;
    }
    localResidencyCertError.value = '';
    reqForm.residency_indigency_cert = file;
    reqForm.use_linked_cert = false;
    residencyCertName.value = file.name;
};

const removeResidencyCert = () => {
    reqForm.residency_indigency_cert = null;
    residencyCertName.value = '';
    localResidencyCertError.value = '';
};

const onReqFilesPicked = (e) => {
    const list = [...(e.target.files ?? [])];
    reqForm.files = list;
    reqForm.attachment_labels = list.map((f) => f.name);
    reqFileNames.value = list.map((f) => f.name);
};

const hasResidencyCertProvided = computed(() => Boolean(reqForm.use_linked_cert && props.usableResidencyCert) || Boolean(reqForm.residency_indigency_cert));
const canSubmitRequirements = computed(() => !reqForm.processing && hasResidencyCertProvided.value && (reqForm.files.length > 0 || Boolean(reqForm.residency_indigency_cert) || Boolean(reqForm.use_linked_cert)));

const unlockedDocsChecklist = computed(() => {
    if (approvedEligibilityApp.value?.required_documents?.length) {
        return approvedEligibilityApp.value.required_documents;
    }
    return DEFAULT_EDU_DOCS;
});

const submitEligibilityCheck = () => {
    form.post(route('assistance.eligibility-check'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('student_lrn', 'school_name', 'supporting_notes', 'school_id');
            schoolIdName.value = '';
            localSchoolIdError.value = '';
        },
    });
};

const submitApprovedRequirements = () => {
    if (!approvedEligibilityApp.value) return;
    reqForm.post(route('assistance.submit-requirements', approvedEligibilityApp.value.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            reqForm.reset();
            reqForm.use_linked_cert = Boolean(props.usableResidencyCert);
            reqFileNames.value = [];
            residencyCertName.value = '';
            localResidencyCertError.value = '';
        },
    });
};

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
            <!-- Unified Reference Spectrum Hero Banner -->
            <section class="ns-hero-spectrum ns-enter relative overflow-hidden rounded-[1.85rem] p-6 text-white">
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

            <!-- Module switcher & application form (Ref 1+2 Obsidian Glass + White Pill Active Tabs) -->
            <section class="cz-glass-card rounded-[2rem] p-5 sm:p-6">
                <div class="cz-tab-track flex flex-wrap gap-1.5 rounded-full p-1.5">
                    <button type="button" @click="activeModule = 'educational'"
                            :class="['inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-bold transition sm:text-sm',
                                     activeModule === 'educational' ? 'cz-tab-active' : 'text-slate-300 hover:bg-white/10 hover:text-white']">
                        <GraduationCap class="h-4 w-4" aria-hidden="true" /> Educational Assistance
                    </button>
                    <button type="button" @click="activeModule = '4ps'"
                            :class="['inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-bold transition sm:text-sm',
                                     activeModule === '4ps' ? 'cz-tab-active' : 'text-slate-300 hover:bg-white/10 hover:text-white']">
                        <CreditCard class="h-4 w-4" aria-hidden="true" /> 4Ps (Landbank ATM)
                    </button>
                    <button type="button" @click="activeModule = 'aics'"
                            :class="['inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-bold transition sm:text-sm',
                                     activeModule === 'aics' ? 'cz-tab-active' : 'text-slate-300 hover:bg-white/10 hover:text-white']">
                        <HeartHandshake class="h-4 w-4" aria-hidden="true" /> AICS Medical, Burial &amp; Crisis
                    </button>
                </div>

                <!-- EDUCATIONAL ASSISTANCE: Two-Phase Gated Flow (mirrors Unverified Citizen -> Staff Verification -> Unlocked Form) -->
                <div v-if="activeModule === 'educational'" class="mt-5 space-y-5">
                    <!-- 3-step Educational Flow Indicator -->
                    <div class="grid grid-cols-3 gap-1.5 rounded-full border border-white/10 bg-white/[0.06] p-1 text-xs font-bold">
                        <div :class="['flex items-center gap-2 rounded-full px-3 py-2',
                                      pendingEligibilityApp || approvedEligibilityApp ? 'bg-emerald-400/20 text-emerald-200' : 'bg-white text-[#0a0a0f] shadow-sm']">
                            <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px]',
                                           pendingEligibilityApp || approvedEligibilityApp ? 'bg-emerald-400 text-[#0a0a0f]' : 'bg-[#0a0a0f] text-white']">1</span>
                            <span class="truncate">Eligibility Check</span>
                        </div>
                        <div :class="['flex items-center gap-2 rounded-full px-3 py-2',
                                      approvedEligibilityApp ? 'bg-emerald-400/20 text-emerald-200' : pendingEligibilityApp ? 'bg-amber-400/20 text-amber-200 ring-1 ring-amber-300/30' : 'text-slate-400']">
                            <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px]',
                                           approvedEligibilityApp ? 'bg-emerald-400 text-[#0a0a0f]' : pendingEligibilityApp ? 'bg-amber-400 text-[#0a0a0f]' : 'bg-white/10 text-slate-300']">2</span>
                            <span class="truncate">Staff Verify</span>
                        </div>
                        <div :class="['flex items-center gap-2 rounded-full px-3 py-2',
                                      approvedEligibilityApp ? 'bg-white text-[#0a0a0f] shadow-sm' : 'text-slate-400']">
                            <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px]',
                                           approvedEligibilityApp ? 'bg-[#0a0a0f] text-white' : 'bg-white/10 text-slate-300']">3</span>
                            <span class="truncate">Fill Requirements</span>
                        </div>
                    </div>

                    <!-- STATE C: STAFF APPROVED ELIGIBILITY -> UNLOCKED REQUIREMENTS SUBMISSION UI -->
                    <template v-if="approvedEligibilityApp">
                        <div class="relative overflow-hidden rounded-3xl bg-[linear-gradient(135deg,#065f46_0%,#0f766e_65%,#115e59_100%)] p-5 text-white shadow-card">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/20 backdrop-blur-md">
                                        <CheckCircle2 class="h-6 w-6 text-emerald-200" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/20 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider">
                                            Step 2 Approved · Requirements Unlocked
                                        </span>
                                        <h2 class="mt-1.5 text-lg font-extrabold tracking-tight">Your eligibility is approved — complete your requirements</h2>
                                        <p class="mt-0.5 text-xs text-emerald-100 sm:text-sm">
                                            Staff verified your eligibility for <strong>{{ approvedEligibilityApp.program_name }}</strong>. Upload the required documents below to submit for final approval.
                                        </p>
                                    </div>
                                </div>
                                <span class="rounded-xl bg-white/15 px-3 py-1.5 font-mono text-xs font-bold backdrop-blur-md">
                                    {{ approvedEligibilityApp.tracking_number }}
                                </span>
                            </div>

                            <div class="mt-4 grid gap-2 rounded-2xl bg-white/10 p-3 text-xs backdrop-blur-md sm:grid-cols-4">
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-emerald-200">Student</p>
                                    <p class="font-bold">{{ approvedEligibilityApp.beneficiary_name }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-emerald-200">LRN</p>
                                    <p class="font-mono font-bold">{{ approvedEligibilityApp.student_lrn }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-emerald-200">Level / School</p>
                                    <p class="truncate font-bold">{{ LEVEL_LABELS[approvedEligibilityApp.education_level] ?? approvedEligibilityApp.education_level }} · {{ approvedEligibilityApp.school_name }}</p>
                                </div>
                                <div v-if="approvedEligibilityApp.grant_amount">
                                    <p class="text-[10px] uppercase tracking-wider text-emerald-200">Benchmark Tier</p>
                                    <p class="font-bold tabular-nums">{{ peso(approvedEligibilityApp.grant_amount) }}</p>
                                </div>
                            </div>

                            <div v-if="approvedEligibilityApp.attachments?.length" class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                <span class="rounded-full bg-white/15 px-3 py-1 font-semibold text-emerald-100 ring-1 ring-white/25">
                                    School ID verified on file: {{ approvedEligibilityApp.attachments[0].name }}
                                </span>
                            </div>
                        </div>

                        <form class="space-y-4" @submit.prevent="submitApprovedRequirements">
                            <!-- Required Documents Checklist -->
                            <div class="rounded-2xl border border-indigo-100 bg-indigo-50/60 p-4">
                                <p class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-ns-navy">
                                    <FileCheck2 class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                                    Required Documents (Must have 3 Xerox Copies of each)
                                </p>
                                <ul class="mt-2.5 grid gap-2 sm:grid-cols-2">
                                    <li v-for="doc in unlockedDocsChecklist" :key="doc.label"
                                        class="flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-ns-ink ring-1 ring-ns-mist">
                                        <span>{{ doc.label }}</span>
                                        <span v-if="doc.copies > 1" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                            {{ doc.copies }} Xerox Copies
                                        </span>
                                        <span v-else class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                            Required
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <!-- Dedicated Certificate of Residency / Indigency Section -->
                            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-3">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-wider text-emerald-950">
                                            <ShieldCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                                            Certificate of Residency / Indigency (Required)
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-emerald-900/80">
                                            Attach a copy of your Barangay Certificate of Residency or Certificate of Indigency, or link your approved digital certificate.
                                        </p>
                                    </div>
                                    <Link v-if="!usableResidencyCert" :href="route('services.index')"
                                          class="shrink-0 rounded-xl bg-white px-3 py-1.5 text-[11px] font-bold text-ns-violet shadow-sm ring-1 ring-emerald-200 hover:bg-emerald-50">
                                        Request from Barangay →
                                    </Link>
                                </div>

                                <!-- One-Tap Approved Barangay Certificate -->
                                <label v-if="usableResidencyCert"
                                       class="flex cursor-pointer items-center justify-between gap-3 rounded-xl bg-white p-3 text-xs ring-1 ring-emerald-300">
                                    <span class="flex items-center gap-2.5">
                                        <input v-model="reqForm.use_linked_cert" type="checkbox"
                                               @change="reqForm.use_linked_cert && removeResidencyCert()"
                                               class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                                        <span>
                                            <strong class="block text-emerald-950">Use verified {{ usableResidencyCert.document_type }}</strong>
                                            <span class="font-mono text-[11px] text-emerald-700">
                                                {{ usableResidencyCert.tracking_number }}
                                                <template v-if="usableResidencyCert.issued_at"> · Issued {{ usableResidencyCert.issued_at }}</template>
                                            </span>
                                        </span>
                                    </span>
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">
                                        1-Tap Verified
                                    </span>
                                </label>

                                <!-- Upload File Option -->
                                <div class="flex flex-wrap items-center gap-3">
                                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-3.5 py-2 text-xs font-bold text-ns-navy shadow-sm ring-1 ring-slate-200 hover:bg-slate-50">
                                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                                        {{ residencyCertName ? 'Replace Certificate File' : 'Upload Residency / Indigency Copy' }}
                                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="onResidencyCertPicked" />
                                    </label>
                                    <span v-if="residencyCertName"
                                          class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-xs font-semibold text-emerald-900 ring-1 ring-emerald-300">
                                        <Paperclip class="h-3 w-3" aria-hidden="true" /> {{ residencyCertName }}
                                        <button type="button" @click="removeResidencyCert" class="ml-1 text-rose-600 hover:text-rose-800" aria-label="Remove file">
                                            <Trash2 class="h-3 w-3" />
                                        </button>
                                    </span>
                                </div>
                                <InputError :message="localResidencyCertError || reqForm.errors.residency_indigency_cert" />
                            </div>

                            <div>
                                <InputLabel value="Upload Other Required Documents (Matriculation &amp; Letter of Intent — JPG, PNG, PDF)" />
                                <label class="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-mist px-4 py-2.5 text-xs font-bold text-ns-navy hover:bg-ns-violet/15">
                                    <Upload class="h-4 w-4" aria-hidden="true" /> Choose file(s) (JPG, PNG, PDF)
                                    <input type="file" multiple accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="onReqFilesPicked" />
                                </label>
                                <InputError class="mt-1" :message="reqForm.errors.files" />
                                <ul v-if="reqFileNames.length" class="mt-2 flex flex-wrap gap-2">
                                    <li v-for="n in reqFileNames" :key="n" class="inline-flex items-center gap-1 rounded-full bg-ns-canvas px-3 py-1 text-xs font-semibold text-ns-ink ring-1 ring-ns-mist">
                                        <Paperclip class="h-3 w-3" aria-hidden="true" /> {{ n }}
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <InputLabel for="req-notes" value="Enrollment / household notes (optional)" />
                                <textarea id="req-notes" v-model="reqForm.supporting_notes" rows="2"
                                          placeholder="Add any extra school, enrollment, or household context…"
                                          class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                                <p v-if="!hasResidencyCertProvided" class="text-xs font-semibold text-amber-700">
                                    Attach or link your Certificate of Residency / Indigency above to continue.
                                </p>
                                <span v-else></span>
                                <button type="submit" :disabled="!canSubmitRequirements"
                                        class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50">
                                    <Send class="h-4 w-4" aria-hidden="true" />
                                    {{ reqForm.processing ? 'Submitting requirements…' : 'Submit Educational Requirements' }}
                                </button>
                            </div>
                        </form>
                    </template>

                    <!-- STATE B: PENDING STAFF ELIGIBILITY REVIEW (UNVERIFIED CITIZEN-STYLE LOCKED VIEW) -->
                    <template v-else-if="pendingEligibilityApp">
                        <div class="ns-hero-spectrum relative overflow-hidden rounded-[1.5rem] p-5 text-white shadow-card">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex items-start gap-3.5">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-400/20 text-amber-200 ring-1 ring-white/20">
                                        <Clock class="h-6 w-6" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-400/20 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-100 ring-1 ring-amber-300/30">
                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-300" aria-hidden="true"></span>
                                            Waiting Staff Eligibility Approval
                                        </span>
                                        <h2 class="mt-1.5 text-lg font-extrabold tracking-tight sm:text-xl">
                                            Your Educational Eligibility Check is under staff review
                                        </h2>
                                        <p class="mt-1 text-xs leading-relaxed text-white/85 sm:text-sm">
                                            Staff are verifying your program eligibility and student record. Once approved, this page will automatically unlock the requirements upload form.
                                        </p>
                                    </div>
                                </div>
                                <span class="rounded-xl bg-white/15 px-3 py-1.5 font-mono text-xs font-bold backdrop-blur-md">
                                    {{ pendingEligibilityApp.tracking_number }}
                                </span>
                            </div>

                            <div class="mt-4 grid gap-2 rounded-2xl border border-white/15 bg-white/10 p-3.5 text-xs backdrop-blur-md sm:grid-cols-4">
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-white/65">Program</p>
                                    <p class="font-bold">{{ pendingEligibilityApp.program_name }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-white/65">Student</p>
                                    <p class="font-bold">{{ pendingEligibilityApp.beneficiary_name }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-white/65">Student LRN</p>
                                    <p class="font-mono font-bold">{{ pendingEligibilityApp.student_lrn }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wider text-white/65">School &amp; Level</p>
                                    <p class="font-bold">{{ LEVEL_LABELS[pendingEligibilityApp.education_level] ?? pendingEligibilityApp.education_level }} · {{ pendingEligibilityApp.school_name }}</p>
                                </div>
                            </div>

                            <div v-if="pendingEligibilityApp.attachments?.length" class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                <span class="rounded-full bg-emerald-400/20 px-3 py-1 font-semibold text-emerald-100 ring-1 ring-emerald-300/30">
                                    School ID attached: {{ pendingEligibilityApp.attachments[0].name }}
                                </span>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4">
                            <div class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-slate-600">
                                <Lock class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                                Locked until staff approves eligibility — prepare these requirements while waiting:
                            </div>
                            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                                <li v-for="doc in DEFAULT_EDU_DOCS" :key="doc.label"
                                    class="flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">
                                    <span>{{ doc.label }}</span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                                        {{ doc.copies }} Xerox Copies
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </template>

                    <!-- STATE A: ELIGIBILITY CHECK & PRE-SCREENING SUBMISSION FORM -->
                    <form v-else class="space-y-4" @submit.prevent="submitEligibilityCheck">
                        <div v-if="latestRejectedEduApp" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-xs text-red-900">
                            <p class="flex items-center gap-1.5 font-extrabold">
                                <ShieldAlert class="h-4 w-4 text-red-600" aria-hidden="true" />
                                Previous Eligibility Check Not Approved ({{ latestRejectedEduApp.tracking_number }})
                            </p>
                            <p v-if="latestRejectedEduApp.remarks" class="mt-1">Staff note: <strong>{{ latestRejectedEduApp.remarks }}</strong></p>
                            <p class="mt-1 text-red-700">You may adjust your program or student details below and re-check eligibility.</p>
                        </div>

                        <div class="flex items-start gap-2.5 rounded-2xl bg-indigo-50/80 p-3.5 text-xs text-indigo-950 ring-1 ring-indigo-200/70">
                            <Sparkles class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" />
                            <p>
                                <strong>Step 1 — Check Program Eligibility:</strong> Verify your program, education level, LRN, and school first. Once staff verify your eligibility, the full requirements upload form unlocks here.
                            </p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="prog" value="Agency / Program" />
                                <select id="prog" v-model="form.assistance_program_id" required
                                        class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option value="" disabled>Select an educational program</option>
                                    <option v-for="p in filteredPrograms" :key="p.id" :value="p.id">
                                        {{ p.name }} ({{ p.agency }})
                                    </option>
                                </select>
                                <InputError class="mt-1" :message="form.errors.assistance_program_id" />
                            </div>

                            <div>
                                <InputLabel for="ben-name" value="Student full name" />
                                <TextInput id="ben-name" v-model="form.beneficiary_name" type="text" required class="mt-1 block w-full" />
                                <InputError class="mt-1" :message="form.errors.beneficiary_name" />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <InputLabel for="edu-level" value="Education level" />
                                <select id="edu-level" v-model="form.education_level" required
                                        class="mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option value="" disabled>Select education level</option>
                                    <option v-for="lvl in availableEduLevels" :key="lvl" :value="lvl">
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

                        <!-- Attach School ID for Eligibility Verification -->
                        <div class="rounded-2xl border border-ns-mist bg-ns-canvas/70 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-ns-violet/15 text-ns-violet">
                                        <IdCard class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <InputLabel for="edu-school-id" value="Attach Student / School ID (Required)" />
                                        <p class="text-[11px] text-slate-500">Upload a clear front photo or PDF of your School ID so staff can verify your enrollment.</p>
                                    </div>
                                </div>

                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-navy px-3.5 py-2 text-xs font-bold text-white shadow-sm hover:brightness-110">
                                    <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                                    {{ schoolIdName ? 'Replace School ID' : 'Upload School ID' }}
                                    <input id="edu-school-id" type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="onSchoolIdPicked" />
                                </label>
                            </div>

                            <div v-if="schoolIdName" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-white p-2.5 text-xs">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <img v-if="schoolIdPreviewUrl" :src="schoolIdPreviewUrl" alt="School ID preview"
                                         class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-ns-mist" />
                                    <span class="truncate font-semibold text-ns-ink">{{ schoolIdName }}</span>
                                </div>
                                <button type="button" @click="removeSchoolId" aria-label="Remove School ID"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">
                                    <Trash2 class="h-3.5 w-3.5" aria-hidden="true" /> Remove
                                </button>
                            </div>
                            <InputError class="mt-1.5" :message="localSchoolIdError || form.errors.school_id" />
                        </div>

                        <!-- Live Eligibility Pre-Check Feedback -->
                        <div v-if="clientEligibilityIssues.length"
                             class="rounded-2xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950">
                            <p class="flex items-center gap-1.5 font-extrabold">
                                <AlertTriangle class="h-4 w-4 text-amber-700" aria-hidden="true" />
                                Eligibility issue detected:
                            </p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                <li v-for="iss in clientEligibilityIssues" :key="iss">{{ iss }}</li>
                            </ul>
                        </div>
                        <div v-else-if="selectedProgram"
                             class="flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs font-semibold text-emerald-900">
                            <ShieldCheck class="h-4 w-4 shrink-0 text-emerald-700" aria-hidden="true" />
                            {{ form.school_id ? 'Initial program criteria and School ID are ready. Submit for staff verification.' : 'Initial program criteria look good. Attach your School ID above to submit for review.' }}
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit" :disabled="form.processing || clientEligibilityIssues.length > 0 || !form.school_id"
                                    class="inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-50">
                                <Send class="h-4 w-4" aria-hidden="true" />
                                {{ form.processing ? 'Checking eligibility…' : 'Check Eligibility & Submit for Review' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- 4Ps & AICS: Existing Direct Form -->
                <form v-else class="mt-5 space-y-4" @submit.prevent="submit">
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
                            <InputLabel for="ben-name" value="Beneficiary / Patient full name" />
                            <TextInput id="ben-name" v-model="form.beneficiary_name" type="text" required class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.beneficiary_name" />
                        </div>
                    </div>

                    <template v-if="activeModule === '4ps'">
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
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-ns-ink">My Assistance Applications</h2>
                    <Link :href="route('documents.index', { tab: 'assistance' })"
                          class="inline-flex items-center gap-1 rounded-full bg-white/85 px-3 py-1 text-xs font-bold text-ns-violet shadow-sm ring-1 ring-ns-mist hover:bg-white">
                        Track in Activity <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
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

                    <!-- Pre-Submission Eligibility Notice OR 5-Stage Progress Stepper -->
                    <div v-if="a.status === 'eligibility_pending'" class="mt-3 rounded-2xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs font-semibold text-amber-900">
                        Eligibility check is awaiting staff verification. Requirements upload unlocks once approved.
                    </div>
                    <div v-else-if="a.status === 'eligibility_approved'" class="mt-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs font-semibold text-emerald-900">
                        Eligibility approved! Select Educational Assistance above to upload and submit your required documents.
                    </div>
                    <div v-else-if="a.status !== 'rejected'" class="mt-4 grid grid-cols-5 gap-1.5 rounded-2xl bg-ns-canvas p-3">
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
