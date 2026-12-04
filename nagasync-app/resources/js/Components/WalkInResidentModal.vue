<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { Home, UserPlus, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    barangays: { type: Array, default: () => [] }, // populated for admin; empty for barangay_staff
});

const emit = defineEmits(['close', 'created']);

const HAZARD_LABELS = {
    none: 'No identified hazard',
    flood: 'Flood-prone zone',
    landslide: 'Landslide-prone zone',
    coastal: 'Coastal / storm surge',
    multi: 'Multiple hazards',
};

const form = useForm({
    name: '',
    email: '',
    phone: '',
    barangay_id: '',
    password: '',
    password_confirmation: '',
    create_household: true,
    address_line: '',
    purok_zone: '',
    hazard_zone: 'none',
    is_4ps: false,
});

const needsBarangaySelect = computed(() => (props.barangays?.length ?? 0) > 0);
const firstInput = ref(null);
let opener = null;
const lockScroll = (on) => document.documentElement.classList.toggle('overflow-hidden', on);

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        opener = document.activeElement;
        form.clearErrors();
        lockScroll(true);
        await nextTick();
        firstInput.value?.focus?.();
    } else {
        lockScroll(false);
        opener?.focus?.();
        opener = null;
    }
}, { immediate: true });

onBeforeUnmount(() => lockScroll(false));

const close = () => {
    if (!form.processing) emit('close');
};

const submit = () => {
    form.post(route('staff.residents.walk-in'), {
        preserveScroll: true,
        onSuccess: () => {
            const name = form.name;
            form.reset();
            form.create_household = true;
            form.hazard_zone = 'none';
            emit('created', name);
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

            <div role="dialog" aria-modal="true" aria-labelledby="walkin-modal-title"
                 class="relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-3xl border border-ns-mist bg-white text-ns-ink shadow-[0_30px_80px_-20px_rgba(30,27,58,0.5)] sm:max-w-xl sm:rounded-3xl">
                <div class="h-1 shrink-0 bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

                <header class="flex shrink-0 items-center justify-between gap-3 border-b border-ns-mist bg-white px-5 py-3.5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                            <UserPlus class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-widest text-ns-violet">Barangay Kiosk Intake</p>
                            <h2 id="walkin-modal-title" class="text-lg font-extrabold tracking-tight text-ns-ink">
                                Register walk-in resident
                            </h2>
                        </div>
                    </div>
                    <button type="button" aria-label="Close" @click="close"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-ns-canvas text-slate-500 transition hover:bg-ns-mist hover:text-ns-ink">
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </header>

                <form class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-5" @submit.prevent="submit">
                    <p class="rounded-xl bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                        Walk-in residents registered after ID check are marked as <strong>verified immediately</strong> so they can access barangay and City Hall services right away.
                    </p>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="walkin-name" value="Full name" />
                            <TextInput id="walkin-name" ref="firstInput" v-model="form.name" type="text" required class="mt-1 block w-full" placeholder="Maria Santos" />
                            <InputError class="mt-1" :message="form.errors.name" />
                        </div>
                        <div>
                            <InputLabel for="walkin-email" value="Email address" />
                            <TextInput id="walkin-email" v-model="form.email" type="email" required class="mt-1 block w-full" placeholder="resident@example.com" />
                            <InputError class="mt-1" :message="form.errors.email" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="walkin-phone" value="Mobile number (optional)" />
                            <TextInput id="walkin-phone" v-model="form.phone" type="tel" class="mt-1 block w-full" placeholder="0917 123 4567" />
                            <InputError class="mt-1" :message="form.errors.phone" />
                        </div>
                        <div v-if="needsBarangaySelect">
                            <InputLabel for="walkin-barangay" value="Barangay" />
                            <select id="walkin-barangay" v-model="form.barangay_id" required
                                    class="mt-1 block w-full rounded-xl border-ns-mist text-sm text-ns-ink shadow-sm focus:border-ns-violet focus:ring-ns-violet">
                                <option value="" disabled>Select barangay</option>
                                <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.barangay_id" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="walkin-password" value="Temporary password" />
                            <TextInput id="walkin-password" v-model="form.password" type="password" required autocomplete="new-password" class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.password" />
                        </div>
                        <div>
                            <InputLabel for="walkin-password-confirm" value="Confirm password" />
                            <TextInput id="walkin-password-confirm" v-model="form.password_confirmation" type="password" required autocomplete="new-password" class="mt-1 block w-full" />
                            <InputError class="mt-1" :message="form.errors.password_confirmation" />
                        </div>
                    </div>

                    <div class="rounded-2xl border border-ns-mist bg-ns-canvas/60 p-4">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-bold text-ns-ink">
                            <input v-model="form.create_household" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                            <Home class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                            Also register household profile (head of family)
                        </label>

                        <div v-if="form.create_household" class="mt-3 space-y-3">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel for="walkin-address" value="Street / House address" />
                                    <TextInput id="walkin-address" v-model="form.address_line" type="text" required class="mt-1 block w-full" placeholder="123 Elias Angeles St." />
                                    <InputError class="mt-1" :message="form.errors.address_line" />
                                </div>
                                <div>
                                    <InputLabel for="walkin-purok" value="Purok / Zone (optional)" />
                                    <TextInput id="walkin-purok" v-model="form.purok_zone" type="text" class="mt-1 block w-full" placeholder="Zone 3" />
                                    <InputError class="mt-1" :message="form.errors.purok_zone" />
                                </div>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel for="walkin-hazard" value="DRRMO hazard tag" />
                                    <select id="walkin-hazard" v-model="form.hazard_zone"
                                            class="mt-1 block w-full rounded-xl border-ns-mist text-sm text-ns-ink focus:border-ns-violet focus:ring-ns-violet">
                                        <option v-for="(label, key) in HAZARD_LABELS" :key="key" :value="key">{{ label }}</option>
                                    </select>
                                </div>
                                <label class="flex cursor-pointer items-center gap-2 pt-6 text-xs font-semibold text-ns-ink">
                                    <input v-model="form.is_4ps" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                                    Active 4Ps beneficiary household
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-ns-mist pt-4">
                        <button type="button" @click="close" :disabled="form.processing"
                                class="rounded-xl border border-ns-mist bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-ns-canvas">
                            Cancel
                        </button>
                        <button type="submit" :disabled="form.processing"
                                class="inline-flex items-center gap-2 rounded-xl bg-ns-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:brightness-110 disabled:opacity-50">
                            <UserPlus class="h-4 w-4" aria-hidden="true" />
                            {{ form.processing ? 'Saving…' : 'Register & verify' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
