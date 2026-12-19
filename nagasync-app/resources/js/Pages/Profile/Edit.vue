<script setup>
import ResidentIdCard from '@/Components/ResidentIdCard.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { AlertTriangle, CreditCard, Lock, Pencil } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';

const props = defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
    barangays: { type: Array, default: () => [] },
    civilStatuses: { type: Array, default: () => [] },
    validIdTypes: { type: Array, default: () => [] },
    residentProfile: { type: Object, default: null },
});

const user = computed(() => usePage().props.auth.user);
const needsAttention = computed(() =>
    user.value?.role === 'citizen'
    && (!!props.residentProfile?.rejection_remarks || !props.residentProfile?.has_valid_id),
);

const activeTab = ref(needsAttention.value ? 'edit' : 'card');
const tabs = [
    { key: 'card', label: 'Personal ID Card', icon: CreditCard },
    { key: 'edit', label: 'Edit Details & ID', icon: Pencil },
    { key: 'security', label: 'Security', icon: Lock },
];
</script>

<template>
    <Head title="Profile" />

    <AuthenticatedLayout>
        <template #header>Personal ID &amp; Profile</template>

        <div class="mx-auto max-w-4xl space-y-5 pb-28 md:pb-8">
            <!-- Action alert when ID re-upload is requested or missing -->
            <div v-if="needsAttention"
                 class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-xs text-red-900 shadow-sm sm:text-sm">
                <div class="flex items-start gap-2.5">
                    <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-red-600" aria-hidden="true" />
                    <div>
                        <p class="font-bold">
                            {{ residentProfile?.rejection_remarks ? 'Valid ID re-upload requested' : 'Complete your Valid ID to unlock one-tap requests' }}
                        </p>
                        <p v-if="residentProfile?.rejection_remarks" class="mt-0.5 text-xs text-red-800">
                            {{ residentProfile.rejection_remarks }}
                        </p>
                    </div>
                </div>
                <button v-if="activeTab !== 'edit'" type="button" @click="activeTab = 'edit'"
                        class="rounded-xl bg-red-600 px-3.5 py-2 text-xs font-bold text-white shadow-sm hover:bg-red-700">
                    Update ID now
                </button>
            </div>

            <!-- Ref 1: Pill Segmented Control Tabs (Solid White Active Pill) -->
            <div role="tablist" aria-label="Profile sections"
                 :class="['grid grid-cols-3 gap-1 rounded-full p-1.5',
                          user?.role === 'citizen' ? 'cz-tab-track' : 'mac-window']">
                <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="activeTab === t.key"
                        @click="activeTab = t.key"
                        :class="['flex items-center justify-center gap-1.5 rounded-full px-2.5 py-2.5 text-xs font-bold transition-all duration-200 active:scale-[0.98] sm:text-sm',
                                 activeTab === t.key
                                     ? (user?.role === 'citizen' ? 'cz-tab-active' : 'mac-accent-btn text-white shadow-sm')
                                     : (user?.role === 'citizen' ? 'text-slate-300 hover:bg-white/10 hover:text-white' : 'text-slate-600 hover:bg-slate-900/[0.04] hover:text-ns-ink')]">
                    <component :is="t.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ t.label }}</span>
                </button>
            </div>

            <Transition mode="out-in"
                        enter-active-class="transition duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                        enter-from-class="opacity-0 translate-y-2"
                        enter-to-class="opacity-100 translate-y-0"
                        leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                        leave-from-class="opacity-100 translate-y-0"
                        leave-to-class="opacity-0 -translate-y-1">
            <!-- Tab 1: Personal ID Card -->
            <section v-if="activeTab === 'card'" key="card-tab" aria-label="Personal ID Card" class="space-y-4">
                <ResidentIdCard :user="user" :resident="residentProfile" @edit-profile="activeTab = 'edit'" />
            </section>

            <!-- Tab 2: Edit Profile & ID -->
            <section v-else-if="activeTab === 'edit'" key="edit-tab" aria-label="Edit Details and Valid ID"
                     class="mac-window rounded-3xl p-5 sm:p-8">
                <UpdateProfileInformationForm
                    :must-verify-email="mustVerifyEmail"
                    :status="status"
                    :barangays="barangays"
                    :civil-statuses="civilStatuses"
                    :valid-id-types="validIdTypes"
                    :resident-profile="residentProfile"
                    class="max-w-2xl"
                />
            </section>

            <!-- Tab 3: Password & Account Deletion -->
            <section v-else key="security-tab" aria-label="Account Security" class="space-y-5">
                <div class="mac-window rounded-3xl p-5 sm:p-8">
                    <UpdatePasswordForm class="max-w-xl" />
                </div>

                <div class="mac-window rounded-3xl p-5 sm:p-8">
                    <DeleteUserForm class="max-w-xl" />
                </div>
            </section>
            </Transition>
        </div>
    </AuthenticatedLayout>
</template>
