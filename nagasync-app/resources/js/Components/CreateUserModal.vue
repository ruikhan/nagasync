<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { officeLabel } from '@/utils/offices';
import { useForm } from '@inertiajs/vue3';
import { ShieldCheck, UserPlus, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    data: { type: Object, required: true }, // { roles, offices, barangays }
});

const emit = defineEmits(['close', 'created']);

const ROLE_META = {
    citizen: { label: 'Citizen', hint: 'Can request barangay & City Hall documents and vote in polls once verified.' },
    barangay_staff: { label: 'Barangay Staff', hint: 'Reviews barangay-level requests, verifies residents, and handles counter releases for their barangay.' },
    city_staff: { label: 'City Hall Staff', hint: 'Reviews City Hall requests, market prices, and business listings (scoped to an office or all offices).' },
    treasury: { label: 'Treasury Office', hint: 'Views the municipal payments ledger and daily collections.' },
    mdrrmo: { label: 'MDRRMO Responder', hint: 'Monitors and dispatches emergency alerts.' },
    admin: { label: 'Administrator', hint: 'Full access to Command Center, polls, queues, treasury, dispatch, and account creation.' },
};

const roles = computed(() => (props.data?.roles ?? []).map((r) => ({
    value: r,
    label: ROLE_META[r]?.label ?? r,
})));

const form = useForm({
    name: '',
    email: '',
    phone: '',
    role: 'barangay_staff',
    barangay_id: '',
    office: '',
    verify_resident: true,
    password: '',
    password_confirmation: '',
});

const dialog = ref(null);
const firstInput = ref(null);
let opener = null;

const requiresBarangay = computed(() => ['citizen', 'barangay_staff'].includes(form.role));
const isCityStaff = computed(() => form.role === 'city_staff');
const isCitizen = computed(() => form.role === 'citizen');
const roleHint = computed(() => ROLE_META[form.role]?.hint ?? '');

const offices = computed(() => (props.data?.offices ?? []).map((o) => ({
    value: o,
    label: officeLabel(o),
})));

const lockScroll = (on) => document.documentElement.classList.toggle('overflow-hidden', on);

watch(() => form.role, (nextRole) => {
    if (nextRole !== 'city_staff') {
        form.office = '';
    }
});

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        opener = document.activeElement;
        form.clearErrors();
        lockScroll(true);
        await nextTick();
        firstInput.value?.focus?.() ?? dialog.value?.focus();
    } else {
        lockScroll(false);
        opener?.focus?.();
        opener = null;
    }
}, { immediate: true });

onBeforeUnmount(() => lockScroll(false));

const close = () => {
    if (!form.processing) {
        emit('close');
    }
};

const submit = () => {
    form.post(route('admin.users.store'), {
        preserveScroll: true,
        onSuccess: () => {
            const summary = { name: form.name, role: ROLE_META[form.role]?.label ?? form.role };
            form.reset();
            form.role = 'barangay_staff';
            form.verify_resident = true;
            emit('created', summary);
            emit('close');
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-6" @keydown.esc.stop.prevent="close">
            <button type="button" tabindex="-1" aria-label="Close" class="absolute inset-0 bg-[#1e1b3a]/65" @click="close"></button>

            <Transition appear
                        enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
                        enter-from-class="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-[0.98]"
                        enter-to-class="translate-y-0 opacity-100 sm:scale-100">
                <div ref="dialog" role="dialog" aria-modal="true" aria-labelledby="create-user-modal-title" tabindex="-1"
                     class="relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-3xl border border-ns-mist bg-white text-ns-ink shadow-[0_30px_80px_-20px_rgba(30,27,58,0.5)] focus:outline-none sm:max-w-xl sm:rounded-3xl">
                    <div class="h-1 shrink-0 bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

                    <header class="flex shrink-0 items-center justify-between gap-3 border-b border-ns-mist bg-white px-5 py-3.5">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ns-violet/15 text-ns-violet">
                                <UserPlus class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-widest text-ns-violet">Administration</p>
                                <h2 id="create-user-modal-title" class="text-lg font-extrabold tracking-tight text-ns-ink">
                                    Create user account
                                </h2>
                            </div>
                        </div>
                        <button type="button" aria-label="Close" @click="close"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-ns-canvas text-slate-500 transition hover:bg-ns-mist hover:text-ns-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            <X class="h-5 w-5" aria-hidden="true" />
                        </button>
                    </header>

                    <form class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-5" @submit.prevent="submit">
                        <div>
                            <InputLabel for="admin-user-role" value="Account role" />
                            <select id="admin-user-role" ref="firstInput" v-model="form.role" required
                                    class="mt-1 block w-full rounded-xl border-ns-mist text-sm text-ns-ink shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                                <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                            </select>
                            <p v-if="roleHint" class="mt-1.5 text-xs text-slate-600">{{ roleHint }}</p>
                            <InputError class="mt-1.5" :message="form.errors.role" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="admin-user-name" value="Full name" />
                                <TextInput id="admin-user-name" v-model="form.name" type="text" required autocomplete="name"
                                           placeholder="Juan Dela Cruz" class="mt-1 block w-full" />
                                <InputError class="mt-1.5" :message="form.errors.name" />
                            </div>

                            <div>
                                <InputLabel for="admin-user-email" value="Email address" />
                                <TextInput id="admin-user-email" v-model="form.email" type="email" required autocomplete="off"
                                           placeholder="name@nagasync.gov.ph" class="mt-1 block w-full" />
                                <InputError class="mt-1.5" :message="form.errors.email" />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="admin-user-phone" value="Mobile number (optional)" />
                                <TextInput id="admin-user-phone" v-model="form.phone" type="tel" autocomplete="tel"
                                           placeholder="0917 123 4567" class="mt-1 block w-full" />
                                <InputError class="mt-1.5" :message="form.errors.phone" />
                            </div>

                            <div>
                                <InputLabel for="admin-user-barangay" :value="requiresBarangay ? 'Barangay' : 'Barangay (optional)'" />
                                <select id="admin-user-barangay" v-model="form.barangay_id" :required="requiresBarangay"
                                        class="mt-1 block w-full rounded-xl border-ns-mist text-sm text-ns-ink shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                                    <option value="">{{ requiresBarangay ? 'Select a barangay' : 'None / City-wide' }}</option>
                                    <option v-for="b in data.barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                                <InputError class="mt-1.5" :message="form.errors.barangay_id" />
                            </div>
                        </div>

                        <div v-if="isCityStaff">
                            <InputLabel for="admin-user-office" value="City Hall office" />
                            <select id="admin-user-office" v-model="form.office"
                                    class="mt-1 block w-full rounded-xl border-ns-mist text-sm text-ns-ink shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                                <option value="">All City Hall offices</option>
                                <option v-for="o in offices" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-600">Leave as “All City Hall offices” to allow reviewing requests from any City Hall desk.</p>
                            <InputError class="mt-1.5" :message="form.errors.office" />
                        </div>

                        <label v-if="isCitizen" class="flex cursor-pointer items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5">
                            <input v-model="form.verify_resident" type="checkbox"
                                   class="mt-0.5 h-4 w-4 rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                            <span class="text-xs leading-relaxed text-emerald-950">
                                <span class="flex items-center gap-1.5 font-bold">
                                    <ShieldCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                                    Verify resident immediately
                                </span>
                                Unverified citizens can only view the Guide and Market Prices until verified by staff.
                            </span>
                        </label>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="admin-user-password" value="Temporary password" />
                                <TextInput id="admin-user-password" v-model="form.password" type="password" required autocomplete="new-password"
                                           class="mt-1 block w-full" />
                                <InputError class="mt-1.5" :message="form.errors.password" />
                            </div>

                            <div>
                                <InputLabel for="admin-user-password-confirm" value="Confirm password" />
                                <TextInput id="admin-user-password-confirm" v-model="form.password_confirmation" type="password" required autocomplete="new-password"
                                           class="mt-1 block w-full" />
                                <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-ns-mist pt-4">
                            <button type="button" @click="close" :disabled="form.processing"
                                    class="rounded-xl border border-ns-mist bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-ns-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet disabled:opacity-50">
                                Cancel
                            </button>
                            <button type="submit" :disabled="form.processing"
                                    class="inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:brightness-110 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 disabled:opacity-50">
                                <UserPlus class="h-4 w-4" aria-hidden="true" />
                                {{ form.processing ? 'Creating…' : 'Create account' }}
                            </button>
                        </div>
                    </form>
                </div>
            </Transition>
        </div>
    </Teleport>
</template>
