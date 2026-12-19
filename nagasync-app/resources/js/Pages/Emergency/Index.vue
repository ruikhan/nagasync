<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { defineProps, onMounted, onUnmounted, ref } from 'vue';

defineProps({ types: Array, alerts: Array });

const form = useForm({ alert_type: 'other', latitude: null, longitude: null, accuracy_m: null, note: '' });
const HOLD_MS = 1500;
const progress = ref(0);
const busy = ref(false);
const geoMessage = ref('');
let holdTimer = null;
let holdStart = 0;
let poll;

function startHold() {
    if (busy.value || form.processing) return;
    holdStart = performance.now();
    holdTimer = setInterval(() => {
        progress.value = Math.min(100, ((performance.now() - holdStart) / HOLD_MS) * 100);
        if (progress.value >= 100) {
            cancelHold();
            send();
        }
    }, 30);
}

function cancelHold() {
    clearInterval(holdTimer);
    holdTimer = null;
    progress.value = 0;
}

function send() {
    busy.value = true;
    geoMessage.value = 'Getting your location...';

    const submit = () => form.post(route('emergency.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('note'),
        onFinish: () => (busy.value = false),
    });

    // An alert must never wait on GPS: if location fails, send anyway
    if (!navigator.geolocation) {
        geoMessage.value = 'Location unavailable. Alert sent without it.';
        return submit();
    }
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            form.latitude = pos.coords.latitude;
            form.longitude = pos.coords.longitude;
            form.accuracy_m = Math.round(pos.coords.accuracy);
            geoMessage.value = 'Location captured.';
            submit();
        },
        () => {
            geoMessage.value = 'Could not get your location. Alert sent without it.';
            submit();
        },
        { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 },
    );
}

onMounted(() => {
    poll = setInterval(() => {
        if (!document.hidden) router.reload({ only: ['alerts'], preserveScroll: true, preserveState: true });
    }, 10000);
});
onUnmounted(() => { clearInterval(poll); cancelHold(); });

const badge = {
    active: 'bg-red-100 text-red-800', dispatched: 'bg-blue-100 text-blue-800',
    resolved: 'bg-green-100 text-green-800', false_alarm: 'bg-gray-200 text-gray-700',
};
</script>

<template>
    <Head title="Emergency" />
    <AuthenticatedLayout>
        <template #header><h2 class="text-xl font-extrabold tracking-tight text-white">Emergency Alert</h2></template>

        <div class="ns-enter mx-auto max-w-xl space-y-5 p-4 sm:p-6">
            <div class="mac-window rounded-2xl border border-amber-200/90 bg-amber-50/90 p-3.5 text-sm text-amber-950">
                In a life-threatening emergency, also call <strong>911</strong> or your local emergency hotline.
                This alert goes to your local responders and shares your location with them.
            </div>

            <div class="mac-window space-y-5 rounded-[1.75rem] p-6 text-center">
                <div class="flex flex-wrap justify-center gap-2">
                    <button v-for="t in types" :key="t" type="button" @click="form.alert_type = t"
                            :class="form.alert_type === t ? 'bg-ns-navy text-white shadow-sm' : 'bg-white/80 text-slate-700 ring-1 ring-slate-200/80 hover:bg-slate-50'"
                            class="rounded-full px-3.5 py-1.5 text-xs font-bold capitalize transition">{{ t }}</button>
                </div>

                <button type="button"
                        @pointerdown.prevent="startHold" @pointerup="cancelHold"
                        @pointerleave="cancelHold" @pointercancel="cancelHold"
                        :disabled="busy || form.processing"
                        class="relative mx-auto flex h-44 w-44 select-none items-center justify-center overflow-hidden rounded-full bg-[linear-gradient(135deg,#dd6161_0%,#b91c1c_100%)] text-base font-extrabold tracking-wide text-white shadow-[0_18px_40px_-10px_rgba(221,97,97,0.65)] ring-4 ring-rose-500/20 transition active:scale-95 disabled:opacity-60">
                    <span class="absolute bottom-0 left-0 w-full bg-rose-950/60" :style="{ height: progress + '%' }"></span>
                    <span class="relative px-3">{{ busy ? 'SENDING...' : 'HOLD TO SEND ALERT' }}</span>
                </button>

                <input v-model="form.note" maxlength="255" placeholder="Optional note (e.g. landmark, what happened)"
                       class="w-full rounded-xl border-slate-200/90 bg-white/85 text-sm text-ns-ink shadow-sm focus:border-ns-violet focus:ring-ns-violet" />
                <p v-if="geoMessage" class="text-xs font-medium text-slate-600">{{ geoMessage }}</p>
                <p v-if="form.recentlySuccessful" class="text-sm font-semibold text-emerald-700">
                    Alert sent. Stay where you are if it is safe.
                </p>
                <p v-if="form.errors.alert_type || form.errors.note" class="text-sm font-medium text-red-600">
                    {{ form.errors.alert_type || form.errors.note }}
                </p>
            </div>

            <div v-for="a in alerts" :key="a.id" class="mac-window flex items-center justify-between rounded-2xl p-4">
                <div>
                    <p class="font-bold capitalize text-ns-ink">{{ a.type }}</p>
                    <p class="text-xs text-slate-500">{{ a.at }} · {{ a.located ? 'location shared' : 'no location' }}</p>
                </div>
                <span :class="badge[a.status]" class="rounded-full px-3 py-1 text-xs font-bold capitalize">{{ a.status.replace('_', ' ') }}</span>
            </div>
        </div>
    </AuthenticatedLayout>
</template>