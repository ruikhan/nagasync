<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import CameraCapture from '@/Components/CameraCapture.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { checkFile } from '@/utils/documentForm';
import { beginAuthTransition, cancelAuthTransition, playAuthZoomOut } from '@/utils/useAuthLaunch';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, FileCheck2, LogIn, ShieldCheck, Trash2, Upload, UserRound } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    barangays: { type: Array, default: () => [] },
    civilStatuses: { type: Array, default: () => ['Single', 'Married', 'Widowed', 'Separated'] },
    validIdTypes: { type: Array, default: () => [] },
});

const step = ref(1);
const steps = [
    { num: 1, label: 'Account' },
    { num: 2, label: 'Personal Info' },
    { num: 3, label: 'Valid ID' },
];

const form = useForm({
    name: '',
    email: '',
    phone: '',
    barangay_id: '',
    password: '',
    password_confirmation: '',
    birth_date: '',
    civil_status: '',
    address: '',
    years_of_residency: '',
    household_members: '',
    monthly_income: '',
    occupation: '',
    valid_id_type: props.validIdTypes[0] ?? 'PhilSys / National ID',
    valid_id: null,
    id_photo: null,
    privacy_consent: false,
});

// Split legal name -> automatically synced into form.name
const firstName = ref('');
const middleName = ref('');
const lastName = ref('');
watch([firstName, middleName, lastName], ([f, m, l]) => {
    form.name = [f, m, l].map((s) => s.trim()).filter(Boolean).join(' ');
});

// Country code + local mobile number -> automatically synced into form.phone
const PHONE_COUNTRIES = [
    { code: '+63', label: 'PH +63', placeholder: '917 123 4567' },
    { code: '+1', label: 'US +1', placeholder: '415 555 0123' },
    { code: '+65', label: 'SG +65', placeholder: '8123 4567' },
    { code: '+971', label: 'AE +971', placeholder: '50 123 4567' },
    { code: '+966', label: 'SA +966', placeholder: '50 123 4567' },
    { code: '+852', label: 'HK +852', placeholder: '9123 4567' },
    { code: '+81', label: 'JP +81', placeholder: '90 1234 5678' },
    { code: '+44', label: 'UK +44', placeholder: '7700 900077' },
    { code: '+61', label: 'AU +61', placeholder: '412 345 678' },
];
const phoneCountry = ref('+63');
const phoneLocal = ref('');
const phonePlaceholder = computed(() => PHONE_COUNTRIES.find((c) => c.code === phoneCountry.value)?.placeholder ?? '917 123 4567');
watch([phoneCountry, phoneLocal], ([country, local]) => {
    const digits = local.replace(/\D/g, '');
    if (!digits) {
        form.phone = '';
        return;
    }
    const stripped = country === '+63' && digits.startsWith('0') ? digits.slice(1) : digits;
    form.phone = `${country}${stripped}`;
});

// Auto-computed age from Date of birth
const computedAge = computed(() => {
    if (!form.birth_date) return null;
    const dob = new Date(`${form.birth_date}T00:00:00`);
    if (Number.isNaN(dob.getTime())) return null;
    const today = new Date();
    let age = today.getFullYear() - dob.getFullYear();
    const m = today.getMonth() - dob.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;
    return age >= 0 && age <= 130 ? age : null;
});

// Synchronized Street / Purok / Zone with chosen Barangay
const ZONES = ['Zone 1', 'Zone 2', 'Zone 3', 'Zone 4', 'Zone 5', 'Zone 6', 'Zone 7', 'Purok 1', 'Purok 2', 'Purok 3', 'Purok 4', 'Purok 5'];
const selectedBarangayName = computed(() => props.barangays.find((b) => String(b.id) === String(form.barangay_id))?.name ?? '');
const zonePrefix = ref('');
const streetDetail = ref('');
watch([zonePrefix, streetDetail], ([zone, street]) => {
    const parts = [zone.trim(), street.trim()].filter(Boolean);
    form.address = parts.join(', ');
});

const localIdError = ref('');
const localPhotoError = ref('');
const idPreviewUrl = ref(null);

watch(() => form.valid_id, (file) => {
    if (idPreviewUrl.value) URL.revokeObjectURL(idPreviewUrl.value);
    idPreviewUrl.value = file && file.type?.startsWith('image/') ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => {
    if (idPreviewUrl.value) URL.revokeObjectURL(idPreviewUrl.value);
});

const STEP1_FIELDS = ['name', 'email', 'phone', 'barangay_id', 'password', 'password_confirmation'];
const STEP2_FIELDS = ['birth_date', 'civil_status', 'address', 'years_of_residency', 'household_members', 'monthly_income', 'occupation'];

const step1Ready = computed(() =>
    firstName.value.trim() !== ''
    && lastName.value.trim() !== ''
    && form.email.trim() !== ''
    && phoneLocal.value.trim() !== ''
    && !!form.barangay_id
    && form.password.length >= 8
    && form.password === form.password_confirmation,
);

const step2Ready = computed(() =>
    !!form.birth_date
    && !!form.civil_status
    && form.address.trim() !== ''
    && form.years_of_residency !== ''
    && Number(form.years_of_residency) >= 0,
);

function pickValidId(event) {
    const file = event.target.files?.[0];
    const err = checkFile(file);
    if (!file || err) {
        form.valid_id = null;
        localIdError.value = err ?? '';
        event.target.value = '';
        return;
    }
    localIdError.value = '';
    form.valid_id = file;
}

function removeValidId() {
    form.valid_id = null;
    localIdError.value = '';
}

function setCapturedPhoto(file) {
    const err = checkFile(file);
    if (err || file.type === 'application/pdf') {
        localPhotoError.value = err || 'Use a JPG or PNG image for your 1x1 photo.';
        return;
    }
    localPhotoError.value = '';
    form.id_photo = file;
}

function clearCapturedPhoto() {
    form.id_photo = null;
    localPhotoError.value = '';
}

const fmtSize = (bytes) => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`);

const submit = () => {
    if (!step1Ready.value) {
        step.value = 1;
        return;
    }
    if (!step2Ready.value) {
        step.value = 2;
        return;
    }

    beginAuthTransition('Setting up your account');
    form.post(route('register'), {
        forceFormData: true,
        onSuccess: () => playAuthZoomOut(),
        onError: (errors) => {
            cancelAuthTransition();
            const keys = Object.keys(errors);
            if (keys.some((k) => STEP1_FIELDS.includes(k))) step.value = 1;
            else if (keys.some((k) => STEP2_FIELDS.includes(k))) step.value = 2;
            else step.value = 3;
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

const selectCls = 'mt-1 block w-full rounded-2xl border border-white/[0.08] bg-[#1a1a1f] text-sm text-white shadow-sm focus:border-[#825ca7]/70 focus:ring-[#825ca7]/25';
</script>

<template>
    <Head title="Sign Up — NagaSync" />

    <!-- Full-bleed obsidian on mobile; centered sleek phone frame on desktop matching Login & Welcome -->
    <div class="cz-canvas relative flex min-h-[100dvh] w-full flex-col items-center justify-center sm:p-6">
        <div class="pointer-events-none fixed inset-0 hidden overflow-hidden sm:block" aria-hidden="true">
            <div class="animate-float-slow absolute -left-24 top-16 h-96 w-96 rounded-full bg-[#dd6161]/20 blur-3xl"></div>
            <div class="animate-float-slow absolute -right-24 bottom-10 h-[28rem] w-[28rem] rounded-full bg-[#2957ea]/20 blur-3xl" style="animation-delay: -3s;"></div>
        </div>

        <main class="ns-enter relative flex min-h-[100dvh] w-full flex-col overflow-hidden bg-[#050508] text-white sm:min-h-[760px] sm:max-w-[460px] sm:rounded-[2.5rem] sm:border sm:border-white/10 sm:shadow-[0_36px_100px_-20px_rgba(0,0,0,0.88)]">
            <!-- Top Stark Pure-White Curved Cap with Centered Small Logo -->
            <header class="relative bg-white px-6 pb-2 pt-5 text-[#0a0a0f] sm:px-7 sm:pt-6">
                <div class="flex items-center justify-end">
                    <Link :href="route('login')"
                          class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-[#0a0a0f] transition hover:bg-slate-100 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <LogIn class="h-4 w-4 text-slate-500" aria-hidden="true" />
                        <span>Sign In</span>
                    </Link>
                </div>

                <div class="flex flex-col items-center pb-3 pt-1 text-center">
                    <Link :href="route('home')" aria-label="NagaSync home"
                          class="rounded-[1.15rem] transition duration-200 hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <ApplicationLogo framed class="h-14 w-14 !rounded-[1.15rem] shadow-[0_12px_28px_-10px_rgba(41,87,234,0.36)]" />
                    </Link>
                    <h1 class="mt-2.5 text-lg font-extrabold tracking-[-0.025em] text-[#0a0a0f]">Create Account</h1>
                    <p class="mt-0.5 max-w-[300px] text-[11px] font-medium leading-snug text-slate-500">
                        Save your details &amp; Valid ID once for one-tap barangay requests.
                    </p>
                </div>
            </header>

            <!-- Organic Asymmetric Wave Divider -->
            <div class="relative -mt-px w-full bg-[#050508]" aria-hidden="true">
                <svg viewBox="0 0 460 66" preserveAspectRatio="none" class="block h-12 w-full sm:h-14">
                    <path d="M0,0 L460,0 L460,8 C416,22 396,46 336,52 C268,58 232,42 174,58 C120,72 62,38 0,26 Z" fill="#ffffff" />
                </svg>
            </div>

            <!-- Obsidian Pitch-Black Form Wizard Body -->
            <div class="cz-auth-dark flex flex-1 flex-col px-6 pb-8 pt-1 sm:px-7">
                <!-- Solid-White Active Pill Step Progress -->
                <div class="mb-5 grid grid-cols-3 gap-1 rounded-full border border-white/10 bg-white/[0.06] p-1 text-[11px] font-bold">
                    <button v-for="s in steps" :key="s.num" type="button" @click="step = s.num"
                            :class="['flex items-center justify-center gap-1.5 rounded-full px-2 py-2 transition-all duration-200',
                                     step === s.num ? 'bg-white text-[#0a0a0f] shadow-sm' : step > s.num ? 'bg-emerald-500/20 text-emerald-300' : 'text-slate-400 hover:text-white']">
                        <span :class="['flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[9px] font-extrabold',
                                       step > s.num ? 'bg-emerald-400 text-[#0a0a0f]' : step === s.num ? 'bg-[#0a0a0f] text-white' : 'bg-white/15 text-slate-300']">
                            <Check v-if="step > s.num" class="h-2.5 w-2.5" aria-hidden="true" />
                            <template v-else>{{ s.num }}</template>
                        </span>
                        <span class="truncate">{{ s.label }}</span>
                    </button>
                </div>

                <form novalidate @submit.prevent="submit" class="flex-1 space-y-4">
                    <!-- Step 1: Account & Barangay -->
                    <div v-show="step === 1" class="space-y-3.5">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <InputLabel for="first_name" value="First name" />
                                <TextInput id="first_name" type="text" class="mt-1 block w-full" v-model="firstName" :required="step === 1" autofocus autocomplete="given-name" placeholder="Juan" />
                            </div>
                            <div>
                                <InputLabel for="middle_name" value="Middle (opt.)" />
                                <TextInput id="middle_name" type="text" class="mt-1 block w-full" v-model="middleName" autocomplete="additional-name" placeholder="Santos" />
                            </div>
                            <div>
                                <InputLabel for="last_name" value="Last name" />
                                <TextInput id="last_name" type="text" class="mt-1 block w-full" v-model="lastName" :required="step === 1" autocomplete="family-name" placeholder="Dela Cruz" />
                            </div>
                        </div>
                        <InputError class="-mt-1.5 text-rose-400" :message="form.errors.name" />

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <InputLabel for="barangay_id" value="Barangay" />
                                <select id="barangay_id" v-model="form.barangay_id" :required="step === 1" :class="selectCls">
                                    <option value="" disabled>Select barangay</option>
                                    <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                                <InputError class="mt-1 text-rose-400" :message="form.errors.barangay_id" />
                            </div>

                            <div>
                                <InputLabel for="email" value="Email" />
                                <TextInput id="email" type="email" class="mt-1 block w-full" v-model="form.email" :required="step === 1" autocomplete="username" placeholder="you@example.com" />
                                <InputError class="mt-1 text-rose-400" :message="form.errors.email" />
                            </div>
                        </div>

                        <div>
                            <InputLabel for="phone" value="Mobile number" />
                            <div class="mt-1 flex gap-2">
                                <select id="phone_country" v-model="phoneCountry" aria-label="Country code"
                                        class="w-28 shrink-0 rounded-2xl border border-white/[0.08] bg-[#1a1a1f] text-xs font-semibold text-white shadow-sm focus:border-[#825ca7]/70 focus:ring-[#825ca7]/25">
                                    <option v-for="c in PHONE_COUNTRIES" :key="c.code" :value="c.code">{{ c.label }}</option>
                                </select>
                                <TextInput id="phone" type="tel" class="block w-full" v-model="phoneLocal" :required="step === 1" :placeholder="phonePlaceholder" autocomplete="tel-national" />
                            </div>
                            <InputError class="mt-1 text-rose-400" :message="form.errors.phone" />
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <InputLabel for="password" value="Password (8+ chars)" />
                                <TextInput id="password" type="password" class="mt-1 block w-full" v-model="form.password" :required="step === 1" autocomplete="new-password" placeholder="••••••••" />
                                <InputError class="mt-1 text-rose-400" :message="form.errors.password" />
                            </div>

                            <div>
                                <InputLabel for="password_confirmation" value="Confirm password" />
                                <TextInput id="password_confirmation" type="password" class="mt-1 block w-full" v-model="form.password_confirmation" :required="step === 1" autocomplete="new-password" placeholder="••••••••" />
                                <InputError class="mt-1 text-rose-400" :message="form.errors.password_confirmation" />
                            </div>
                        </div>

                        <div class="space-y-3 pt-2">
                            <button type="button" :disabled="!step1Ready" @click="step = 2"
                                    class="ns-auth-cta flex w-full items-center justify-center gap-2 rounded-full py-3.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40">
                                <span>Personal Info</span> <ArrowRight class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <p class="text-center text-xs text-slate-400">
                                Already registered?
                                <Link :href="route('login')" class="font-semibold text-white underline underline-offset-2 hover:text-indigo-200">
                                    Sign In
                                </Link>
                            </p>
                        </div>
                    </div>

                    <!-- Step 2: Personal Information for Barangay Requirements -->
                    <div v-show="step === 2" class="space-y-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-white/10 bg-white/[0.05] p-3 text-xs text-slate-300">
                            <UserRound class="mt-0.5 h-4 w-4 shrink-0 text-[#d8b4fe]" aria-hidden="true" />
                            <p>Verified once by your barangay and auto-filled whenever you request a clearance or certificate.</p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-1">
                                <InputLabel for="birth_date" value="Date of birth" />
                                <TextInput id="birth_date" type="date" class="mt-1 block w-full" v-model="form.birth_date" :required="step === 2" />
                                <InputError class="mt-1 text-rose-400" :message="form.errors.birth_date" />
                            </div>

                            <div>
                                <InputLabel for="computed_age" value="Age (auto)" />
                                <input id="computed_age" type="text" readonly tabindex="-1"
                                       :value="computedAge !== null ? `${computedAge} yrs old` : '—'"
                                       class="mt-1 block w-full rounded-2xl border border-white/[0.08] bg-[#141419] text-sm font-semibold text-slate-200 shadow-sm" />
                            </div>

                            <div>
                                <InputLabel for="civil_status" value="Civil status" />
                                <select id="civil_status" v-model="form.civil_status" :required="step === 2" :class="selectCls">
                                    <option value="" disabled>Select status</option>
                                    <option v-for="cs in civilStatuses" :key="cs" :value="cs">{{ cs }}</option>
                                </select>
                                <InputError class="mt-1 text-rose-400" :message="form.errors.civil_status" />
                            </div>
                        </div>

                        <div class="space-y-2 rounded-2xl border border-white/10 bg-white/[0.04] p-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <InputLabel for="street_detail" value="Street / Purok / Zone" />
                                <span v-if="selectedBarangayName" class="rounded-full bg-[#825ca7]/25 px-2.5 py-0.5 text-[10px] font-bold text-[#e9d5ff]">
                                    Brgy. {{ selectedBarangayName }}, Naga City
                                </span>
                            </div>
                            <div class="grid gap-2.5 sm:grid-cols-3">
                                <select id="zone_prefix" v-model="zonePrefix" aria-label="Zone or Purok"
                                        class="rounded-2xl border border-white/[0.08] bg-[#1a1a1f] text-sm text-white shadow-sm focus:border-[#825ca7]/70 focus:ring-[#825ca7]/25">
                                    <option value="">Zone / Purok</option>
                                    <option v-for="z in ZONES" :key="z" :value="z">{{ z }}</option>
                                </select>
                                <TextInput id="street_detail" type="text" class="block w-full sm:col-span-2" v-model="streetDetail" :required="step === 2 && !zonePrefix.trim()"
                                           placeholder="House No. & Street" />
                            </div>
                            <p v-if="form.address" class="text-[11px] text-slate-400">
                                Synced address: <strong class="font-semibold text-white">{{ form.address }}<template v-if="selectedBarangayName">, Brgy. {{ selectedBarangayName }}, Naga City</template></strong>
                            </p>
                            <InputError class="text-rose-400" :message="form.errors.address" />
                        </div>

                        <div>
                            <InputLabel for="years_of_residency" value="Years of residency" />
                            <TextInput id="years_of_residency" type="number" min="0" max="120" class="mt-1 block w-full" v-model="form.years_of_residency" :required="step === 2" placeholder="5" />
                            <InputError class="mt-1 text-rose-400" :message="form.errors.years_of_residency" />
                        </div>

                        <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-3.5">
                            <p class="text-xs font-bold text-white">Optional details (Indigency / Cedula)</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">Save now so those requests also skip manual entry.</p>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <div>
                                    <InputLabel for="household_members" value="Household" />
                                    <TextInput id="household_members" type="number" min="1" max="50" class="mt-1 block w-full" v-model="form.household_members" placeholder="4" />
                                    <InputError class="mt-1 text-rose-400" :message="form.errors.household_members" />
                                </div>
                                <div>
                                    <InputLabel for="monthly_income" value="Income (PHP)" />
                                    <TextInput id="monthly_income" type="number" min="0" step="0.01" class="mt-1 block w-full" v-model="form.monthly_income" placeholder="12000" />
                                    <InputError class="mt-1 text-rose-400" :message="form.errors.monthly_income" />
                                </div>
                                <div>
                                    <InputLabel for="occupation" value="Occupation" />
                                    <TextInput id="occupation" type="text" class="mt-1 block w-full" v-model="form.occupation" placeholder="Student" />
                                    <InputError class="mt-1 text-rose-400" :message="form.errors.occupation" />
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 pt-2">
                            <button type="button" @click="step = 1"
                                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-full bg-[#1a1a1f] px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-[#24242c]">
                                <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Back
                            </button>
                            <button type="button" :disabled="!step2Ready" @click="step = 3"
                                    class="ns-auth-cta flex flex-1 items-center justify-center gap-2 rounded-full py-3.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40">
                                <span>Attach Valid ID</span> <ArrowRight class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <!-- Step 3: Valid ID Upload, Optional 1x1 Photo & Consent -->
                    <div v-show="step === 3" class="space-y-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 p-3 text-xs text-emerald-100">
                            <ShieldCheck class="mt-0.5 h-4 w-4 shrink-0 text-emerald-300" aria-hidden="true" />
                            <p>Barangay staff verify your ID once—no need to re-upload it for every certificate request.</p>
                        </div>

                        <div>
                            <InputLabel for="valid_id_type" value="Valid ID type" />
                            <select id="valid_id_type" v-model="form.valid_id_type" :required="step === 3" :class="selectCls">
                                <option v-for="t in validIdTypes" :key="t" :value="t">{{ t }}</option>
                            </select>
                            <InputError class="mt-1 text-rose-400" :message="form.errors.valid_id_type" />
                        </div>

                        <div>
                            <InputLabel value="Attach Valid Government or School ID (JPG, PNG, PDF · max 5 MB)" />
                            <div v-if="form.valid_id" class="mt-1.5 flex items-center justify-between gap-3 rounded-2xl border border-emerald-400/30 bg-emerald-500/10 p-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <img v-if="idPreviewUrl" :src="idPreviewUrl" alt="Selected ID preview" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-white/20" />
                                    <span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-emerald-500/20 text-emerald-300">
                                        <FileCheck2 class="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-white">{{ form.valid_id.name }}</p>
                                        <p class="text-xs text-slate-400">{{ fmtSize(form.valid_id.size) }}</p>
                                    </div>
                                </div>
                                <button type="button" @click="removeValidId" aria-label="Remove valid ID"
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 hover:bg-rose-500/20 hover:text-rose-300">
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                            <label v-else
                                   class="mt-1.5 flex cursor-pointer items-center justify-center gap-2 rounded-2xl border border-dashed border-white/20 bg-[#141419] px-4 py-4 text-sm font-bold text-slate-200 transition hover:border-[#825ca7]/70 hover:bg-[#1a1a22]">
                                <Upload class="h-4 w-4 text-[#d8b4fe]" aria-hidden="true" />
                                <span>Tap to attach Valid ID</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="pickValidId" />
                            </label>
                            <InputError class="mt-1 text-rose-400" :message="localIdError || form.errors.valid_id" />
                        </div>

                        <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-3.5">
                            <p class="text-xs font-bold text-white">Optional: 1x1 ID Photo (for Barangay Clearance)</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">Capture or upload a square photo now.</p>
                            <CameraCapture class="mt-2.5" :file="form.id_photo" allow-fallback
                                           @captured="setCapturedPhoto" @cleared="clearCapturedPhoto" />
                            <InputError class="mt-1 text-rose-400" :message="localPhotoError || form.errors.id_photo" />
                        </div>

                        <div>
                            <label class="flex items-start gap-2.5 text-xs text-slate-300">
                                <input type="checkbox" v-model="form.privacy_consent"
                                       class="mt-0.5 rounded border-white/20 bg-[#1a1a1f] text-[#825ca7] shadow-sm focus:ring-[#825ca7]/40 focus:ring-offset-0" />
                                <span>
                                    I have read and agree to the
                                    <a :href="route('privacy')" target="_blank" class="font-semibold text-[#d8b4fe] underline">Privacy Notice</a>.
                                </span>
                            </label>
                            <InputError class="mt-1 text-rose-400" :message="form.errors.privacy_consent" />
                        </div>

                        <div class="flex items-center gap-3 pt-2">
                            <button type="button" @click="step = 2"
                                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-full bg-[#1a1a1f] px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-[#24242c]">
                                <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Back
                            </button>

                            <button type="submit" :disabled="form.processing || !form.valid_id || !form.privacy_consent"
                                    class="ns-auth-cta flex flex-1 items-center justify-center gap-2 rounded-full py-3.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40">
                                {{ form.processing ? 'Creating account…' : 'Register & Submit ID' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </main>
    </div>
</template>
