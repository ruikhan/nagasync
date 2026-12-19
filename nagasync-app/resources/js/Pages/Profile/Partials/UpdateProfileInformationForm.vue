<script setup>
import CameraCapture from '@/Components/CameraCapture.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { checkFile } from '@/utils/documentForm';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, BadgeCheck, ExternalLink, FileCheck2, ShieldAlert, Upload } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
    barangays: { type: Array, default: () => [] },
    civilStatuses: { type: Array, default: () => [] },
    validIdTypes: { type: Array, default: () => [] },
    residentProfile: { type: Object, default: null },
});

const user = usePage().props.auth.user;
const isCitizen = computed(() => user.role === 'citizen');

const form = useForm({
    _method: 'patch',
    name: user.name ?? '',
    email: user.email ?? '',
    phone: user.phone ?? '',
    barangay_id: user.barangay_id ?? '',
    birth_date: props.residentProfile?.birth_date ?? '',
    civil_status: user.civil_status ?? '',
    address: user.address ?? '',
    years_of_residency: user.years_of_residency != null ? String(user.years_of_residency) : '',
    household_members: user.household_members != null ? String(user.household_members) : '',
    monthly_income: user.monthly_income != null ? String(user.monthly_income) : '',
    occupation: user.occupation ?? '',
    valid_id_type: user.valid_id_type ?? (props.validIdTypes[0] ?? 'PhilSys / National ID'),
    valid_id: null,
    id_photo: null,
});

const localIdError = ref('');
const localPhotoError = ref('');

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

function setCapturedPhoto(file) {
    const err = checkFile(file);
    if (err || file.type === 'application/pdf') {
        localPhotoError.value = err || 'Use a JPG or PNG image for your 1x1 photo.';
        return;
    }
    localPhotoError.value = '';
    form.id_photo = file;
}

const submit = () => {
    form.post(route('profile.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.valid_id = null;
            form.id_photo = null;
        },
    });
};
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-medium text-gray-900">
                Profile &amp; Resident Verification Details
            </h2>
            <p class="mt-1 text-sm text-gray-600">
                Keep your personal information and Valid ID up to date for one-tap barangay certificate requests.
            </p>
        </header>

        <!-- Citizen Verification Status Banner -->
        <div v-if="isCitizen && residentProfile" class="mt-4">
            <div v-if="residentProfile.verified"
                 class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-900 sm:text-sm">
                <BadgeCheck class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                <div>
                    <p class="font-bold">Verified Resident ({{ residentProfile.barangay }})</p>
                    <p class="text-xs text-emerald-800">
                        Verified {{ residentProfile.verified_at }}<template v-if="residentProfile.verified_by"> by {{ residentProfile.verified_by }}</template>.
                        Changing your legal name, birth date, address, barangay, or uploading a new Valid ID will require re-verification.
                    </p>
                </div>
            </div>
            <div v-else-if="residentProfile.rejection_remarks"
                 class="flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs text-red-900 sm:text-sm">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-red-600" aria-hidden="true" />
                <div>
                    <p class="font-bold">Valid ID needs re-upload</p>
                    <p class="mt-0.5 text-xs text-red-800">{{ residentProfile.rejection_remarks }}</p>
                </div>
            </div>
            <div v-else
                 class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 sm:text-sm">
                <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                <div>
                    <p class="font-bold">Pending Barangay Verification</p>
                    <p class="text-xs text-amber-800">
                        {{ residentProfile.has_valid_id
                            ? 'Your Valid ID and details are waiting for review by your barangay staff.'
                            : 'Upload a Valid ID and complete your barangay details below so staff can verify your account.' }}
                    </p>
                </div>
            </div>
        </div>

        <form @submit.prevent="submit" class="mt-6 space-y-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="name" value="Full Legal Name" />
                    <TextInput id="name" type="text" class="mt-1 block w-full" v-model="form.name" required autofocus autocomplete="name" />
                    <InputError class="mt-1.5" :message="form.errors.name" />
                </div>

                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput id="email" type="email" class="mt-1 block w-full" v-model="form.email" required autocomplete="username" />
                    <InputError class="mt-1.5" :message="form.errors.email" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="phone" value="Mobile Number" />
                    <TextInput id="phone" type="tel" class="mt-1 block w-full" v-model="form.phone" placeholder="0917 123 4567" />
                    <InputError class="mt-1.5" :message="form.errors.phone" />
                </div>

                <div v-if="isCitizen || barangays.length">
                    <InputLabel for="barangay_id" value="Barangay" />
                    <select id="barangay_id" v-model="form.barangay_id"
                            class="mt-1 block w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                        <option value="">Select barangay</option>
                        <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                    <InputError class="mt-1.5" :message="form.errors.barangay_id" />
                </div>
            </div>

            <!-- Resident Barangay Profile -->
            <div class="space-y-4 border-t border-gray-100 pt-4">
                <h3 class="text-sm font-bold text-gray-900">Barangay Certificate Profile</h3>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="birth_date" value="Date of Birth" />
                        <TextInput id="birth_date" type="date" class="mt-1 block w-full" v-model="form.birth_date" />
                        <InputError class="mt-1.5" :message="form.errors.birth_date" />
                    </div>

                    <div>
                        <InputLabel for="civil_status" value="Civil Status" />
                        <select id="civil_status" v-model="form.civil_status"
                                class="mt-1 block w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option value="">Select civil status</option>
                            <option v-for="cs in civilStatuses" :key="cs" :value="cs">{{ cs }}</option>
                        </select>
                        <InputError class="mt-1.5" :message="form.errors.civil_status" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <InputLabel for="address" value="Street / Purok / Zone Address" />
                        <TextInput id="address" type="text" class="mt-1 block w-full" v-model="form.address" placeholder="Zone 3, Elias Angeles St." />
                        <InputError class="mt-1.5" :message="form.errors.address" />
                    </div>

                    <div>
                        <InputLabel for="years_of_residency" value="Years of Residency" />
                        <TextInput id="years_of_residency" type="number" min="0" max="120" class="mt-1 block w-full" v-model="form.years_of_residency" />
                        <InputError class="mt-1.5" :message="form.errors.years_of_residency" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <InputLabel for="household_members" value="Household Members" />
                        <TextInput id="household_members" type="number" min="1" max="50" class="mt-1 block w-full" v-model="form.household_members" />
                        <InputError class="mt-1.5" :message="form.errors.household_members" />
                    </div>
                    <div>
                        <InputLabel for="monthly_income" value="Monthly Income (PHP)" />
                        <TextInput id="monthly_income" type="number" min="0" step="0.01" class="mt-1 block w-full" v-model="form.monthly_income" />
                        <InputError class="mt-1.5" :message="form.errors.monthly_income" />
                    </div>
                    <div>
                        <InputLabel for="occupation" value="Occupation" />
                        <TextInput id="occupation" type="text" class="mt-1 block w-full" v-model="form.occupation" />
                        <InputError class="mt-1.5" :message="form.errors.occupation" />
                    </div>
                </div>
            </div>

            <!-- Valid ID & 1x1 Photo -->
            <div class="space-y-4 border-t border-gray-100 pt-4">
                <h3 class="text-sm font-bold text-gray-900">Registered Valid ID &amp; 1x1 Photo</h3>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="valid_id_type" value="Valid ID Type" />
                        <select id="valid_id_type" v-model="form.valid_id_type"
                                class="mt-1 block w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                            <option v-for="t in validIdTypes" :key="t" :value="t">{{ t }}</option>
                        </select>
                        <InputError class="mt-1.5" :message="form.errors.valid_id_type" />
                    </div>

                    <div class="flex flex-col justify-end">
                        <div v-if="residentProfile?.valid_id_url" class="flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-xs">
                            <span class="flex min-w-0 items-center gap-2 font-medium text-gray-700">
                                <FileCheck2 class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                                <span class="truncate">{{ residentProfile.valid_id_original_name || 'Valid ID on file' }}</span>
                            </span>
                            <a :href="residentProfile.valid_id_url" target="_blank" rel="noopener"
                               class="inline-flex shrink-0 items-center gap-1 font-bold text-ns-violet hover:underline">
                                View <ExternalLink class="h-3 w-3" aria-hidden="true" />
                            </a>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-3 text-xs font-semibold text-gray-700 transition hover:border-ns-violet hover:bg-indigo-50/40">
                        <Upload class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                        <span>{{ form.valid_id ? `Selected: ${form.valid_id.name}` : (residentProfile?.has_valid_id ? 'Replace Valid ID (JPG, PNG, PDF · max 5 MB)' : 'Upload Valid ID (JPG, PNG, PDF · max 5 MB)') }}</span>
                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" @change="pickValidId" />
                    </label>
                    <InputError class="mt-1.5" :message="localIdError || form.errors.valid_id" />
                </div>

                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-bold text-gray-800">1x1 Photo (reused on Barangay Clearance)</p>
                        <a v-if="residentProfile?.id_photo_url" :href="residentProfile.id_photo_url" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 text-xs font-bold text-ns-violet hover:underline">
                            View saved photo <ExternalLink class="h-3 w-3" aria-hidden="true" />
                        </a>
                    </div>
                    <CameraCapture class="mt-2.5" :file="form.id_photo" allow-fallback
                                   @captured="setCapturedPhoto" @cleared="form.id_photo = null" />
                    <InputError class="mt-1.5" :message="localPhotoError || form.errors.id_photo" />
                </div>
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-sm text-gray-800">
                    Your email address is unverified.
                    <Link :href="route('verification.send')" method="post" as="button"
                          class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div v-show="status === 'verification-link-sent'" class="mt-2 text-sm font-medium text-green-600">
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Save</PrimaryButton>

                <Transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0"
                            leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                    <p v-if="form.recentlySuccessful" class="text-sm text-gray-600">Saved.</p>
                </Transition>
            </div>
        </form>
    </section>
</template>
