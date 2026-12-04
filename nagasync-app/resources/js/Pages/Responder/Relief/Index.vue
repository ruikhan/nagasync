<script setup>
import QrScanner from '@/Components/QrScanner.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    enqueueOfflineReport,
    getOfflineQueue,
    syncOfflineQueue,
} from '@/utils/offlineQueue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    Home,
    MapPin,
    Package,
    Plus,
    QrCode,
    RefreshCw,
    ShieldAlert,
    Truck,
    Users,
    Wifi,
    WifiOff,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    events: { type: Array, default: () => [] },
    selectedEventId: { type: Number, default: null },
    hazardStats: { type: Object, default: () => ({}) },
    households: { type: Array, default: () => [] },
    damageReports: { type: Array, default: () => [] },
    reliefWaves: { type: Array, default: () => [] },
    barangays: { type: Array, default: () => [] },
    isScopedBarangay: { type: Boolean, default: false },
    userBarangayId: { type: Number, default: null },
});

const page = usePage();
const userRole = computed(() => page.props.auth.user?.role);
const canManageEventsAndWaves = computed(() => ['mdrrmo', 'admin'].includes(userRole.value));
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const selectedEvent = computed(() => props.events.find((e) => e.id === props.selectedEventId) ?? null);

// ---- Connectivity & Offline Sync Queue ----
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const offlineQueue = ref(getOfflineQueue());
const syncing = ref(false);
const syncMessage = ref('');

const refreshOnline = () => {
    isOnline.value = navigator.onLine;
    if (isOnline.value && offlineQueue.value.length > 0) {
        runSync();
    }
};

const runSync = async () => {
    if (syncing.value || !offlineQueue.value.length) return;
    syncing.value = true;
    syncMessage.value = '';
    const result = await syncOfflineQueue(route('relief.damage.store'));
    offlineQueue.value = result.remaining;
    syncing.value = false;
    if (result.synced > 0) {
        syncMessage.value = `Synced ${result.synced} offline assessment(s).`;
        router.reload({ only: ['damageReports'] });
    } else if (result.failed > 0) {
        syncMessage.value = `${result.failed} queued assessment(s) could not sync yet.`;
    }
};

onMounted(() => {
    window.addEventListener('online', refreshOnline);
    window.addEventListener('offline', refreshOnline);
});

onBeforeUnmount(() => {
    window.removeEventListener('online', refreshOnline);
    window.removeEventListener('offline', refreshOnline);
});

// ---- Event selector & creation ----
const switchEvent = (eventId) => {
    router.get(route('relief.index'), { event_id: eventId }, { preserveState: true, preserveScroll: true });
};

const showEventForm = ref(false);
const eventForm = useForm({
    title: '',
    incident_code: '',
    event_type: 'typhoon',
    severity: 'emergency',
    notes: '',
});

const submitEvent = () => {
    eventForm.post(route('relief.events.store'), {
        preserveScroll: true,
        onSuccess: () => {
            eventForm.reset();
            showEventForm.value = false;
        },
    });
};

// ---- Stage 2: Damage & Evacuation Tagging ----
const damageForm = useForm({
    disaster_event_id: props.selectedEventId ?? '',
    household_id: '',
    barangay_id: props.userBarangayId ?? '',
    damage_level: 'moderate',
    evacuation_status: 'evac_center',
    evac_center_name: '',
    gps_lat: '',
    gps_lng: '',
    notes: '',
    photo: null,
});

const gpsStatus = ref('');
const captureGps = () => {
    if (!navigator.geolocation) {
        gpsStatus.value = 'Geolocation unavailable on this device.';
        return;
    }
    gpsStatus.value = 'Acquiring GPS fix...';
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            damageForm.gps_lat = Number(pos.coords.latitude.toFixed(6));
            damageForm.gps_lng = Number(pos.coords.longitude.toFixed(6));
            gpsStatus.value = `Pinned (${damageForm.gps_lat}, ${damageForm.gps_lng})`;
        },
        () => {
            gpsStatus.value = 'Could not read GPS location.';
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
};

const onSelectHousehold = () => {
    const hh = props.households.find((h) => String(h.id) === String(damageForm.household_id));
    if (hh) {
        damageForm.barangay_id = hh.barangay_id;
    }
};

const submitDamage = () => {
    damageForm.disaster_event_id = props.selectedEventId ?? damageForm.disaster_event_id;
    if (!isOnline.value) {
        enqueueOfflineReport({
            disaster_event_id: damageForm.disaster_event_id,
            household_id: damageForm.household_id || null,
            barangay_id: damageForm.barangay_id || null,
            damage_level: damageForm.damage_level,
            evacuation_status: damageForm.evacuation_status,
            evac_center_name: damageForm.evac_center_name || null,
            gps_lat: damageForm.gps_lat || null,
            gps_lng: damageForm.gps_lng || null,
            notes: damageForm.notes || null,
        });
        offlineQueue.value = getOfflineQueue();
        syncMessage.value = 'Saved offline. Will auto-sync when connection returns.';
        damageForm.reset('household_id', 'evac_center_name', 'notes', 'photo');
        return;
    }

    damageForm.post(route('relief.damage.store'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            damageForm.reset('household_id', 'evac_center_name', 'notes', 'photo');
            gpsStatus.value = '';
        },
    });
};

// ---- Stage 3: Relief Wave Creation ----
const showWaveForm = ref(false);
const waveForm = useForm({
    disaster_event_id: props.selectedEventId ?? '',
    barangay_id: '',
    wave_name: '',
    pack_contents: '10kg Rice, Canned Goods, Hygiene Kit, Drinking Water',
    total_packs_allocated: 100,
    unit_cost: 650,
});

const submitWave = () => {
    waveForm.disaster_event_id = props.selectedEventId ?? waveForm.disaster_event_id;
    waveForm.post(route('relief.waves.store'), {
        preserveScroll: true,
        onSuccess: () => {
            waveForm.reset('wave_name', 'barangay_id');
            showWaveForm.value = false;
        },
    });
};

// ---- Stage 4: Duplicate-Free QR Pack Claiming ----
const claimInputs = ref({});
const claimMethodInputs = ref({});
const claimErrors = ref({});
const scanningWaveId = ref(null);
const expandedWaveId = ref(null);

const getClaimCode = (waveId) => claimInputs.value[waveId] ?? '';
const setClaimCode = (waveId, val) => {
    claimInputs.value[waveId] = val;
};

const submitClaim = (waveId, methodOverride = null) => {
    const code = (claimInputs.value[waveId] ?? '').trim();
    if (!code) return;
    claimErrors.value[waveId] = '';

    router.post(
        route('relief.waves.claim', waveId),
        {
            household_code: code,
            packs_count: 1,
            claim_method: methodOverride ?? claimMethodInputs.value[waveId] ?? 'household_code',
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                claimInputs.value[waveId] = '';
            },
            onError: (errors) => {
                claimErrors.value[waveId] = errors.household_code ?? 'Could not release relief pack.';
            },
        }
    );
};

const onQrDetected = (rawText) => {
    const waveId = scanningWaveId.value;
    scanningWaveId.value = null;
    if (!waveId || !rawText) return;
    const match = String(rawText).match(/HH-[A-Z0-9-]+/i);
    const extracted = match ? match[0].toUpperCase() : String(rawText).trim();
    claimInputs.value[waveId] = extracted;
    submitClaim(waveId, 'qr_scan');
};

const damageBadgeClass = (level) => ({
    minor: 'bg-sky-50 text-sky-700 border-sky-200',
    moderate: 'bg-amber-50 text-amber-800 border-amber-200',
    severe: 'bg-orange-50 text-orange-800 border-orange-200',
    total: 'bg-rose-50 text-rose-800 border-rose-200',
}[level] ?? 'bg-slate-50 text-slate-700 border-slate-200');

const severityBadgeClass = (sev) => ({
    advisory: 'bg-sky-50 text-sky-700 border-sky-200',
    alert: 'bg-amber-50 text-amber-800 border-amber-200',
    emergency: 'bg-orange-50 text-orange-800 border-orange-200',
    calamity: 'bg-rose-50 text-rose-800 border-rose-200',
}[sev] ?? 'bg-slate-50 text-slate-700 border-slate-200');
</script>

<template>
    <Head title="DRRMO Relief & Damage Tagging" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <!-- Top Operations Header -->
            <section class="rounded-3xl border border-ns-mist bg-white p-6 shadow-card">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700 border border-rose-200">
                                <ShieldAlert class="h-3.5 w-3.5" aria-hidden="true" />
                                Module E · Local DRRMO Operations
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold border"
                                :class="isOnline ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'"
                            >
                                <Wifi v-if="isOnline" class="h-3.5 w-3.5" aria-hidden="true" />
                                <WifiOff v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                {{ isOnline ? 'Online · Live Sync' : 'Offline Mode · Local Queue Active' }}
                            </span>
                        </div>
                        <h1 class="mt-2 text-2xl font-bold tracking-tight text-ns-ink">
                            Disaster Profiling, Damage Tagging &amp; QR Relief Distribution
                        </h1>
                        <p class="mt-1 text-sm text-ns-slate">
                            Pre-disaster hazard tracking, GPS/offline damage assessment, and duplicate-free family relief pack scanning.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            v-if="offlineQueue.length > 0"
                            type="button"
                            @click="runSync"
                            :disabled="syncing || !isOnline"
                            class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-amber-600 disabled:opacity-50"
                        >
                            <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': syncing }" aria-hidden="true" />
                            Sync {{ offlineQueue.length }} Offline
                        </button>

                        <a
                            v-if="canManageEventsAndWaves"
                            :href="route('relief.liquidation.export', selectedEventId ? { event_id: selectedEventId } : {})"
                            class="inline-flex items-center gap-2 rounded-xl border border-ns-mist bg-white px-3.5 py-2 text-xs font-semibold text-ns-ink hover:bg-ns-cloud"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            COA Liquidation CSV
                        </a>

                        <button
                            v-if="canManageEventsAndWaves"
                            type="button"
                            @click="showEventForm = !showEventForm"
                            class="inline-flex items-center gap-2 rounded-xl bg-ns-ink px-4 py-2 text-xs font-semibold text-white hover:opacity-90"
                        >
                            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                            Activate Disaster Event
                        </button>
                    </div>
                </div>

                <!-- Event selector strip -->
                <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-ns-mist pt-4">
                    <span class="text-xs font-semibold uppercase tracking-wider text-ns-slate mr-1">Active Incident:</span>
                    <button
                        v-for="ev in events"
                        :key="ev.id"
                        type="button"
                        @click="switchEvent(ev.id)"
                        class="inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold transition"
                        :class="ev.id === selectedEventId ? 'border-ns-ink bg-ns-ink text-white' : 'border-ns-mist bg-ns-cloud/60 text-ns-ink hover:bg-ns-cloud'"
                    >
                        <span>{{ ev.title }}</span>
                        <span
                            class="rounded-full border px-2 py-0.5 text-[10px] uppercase"
                            :class="ev.id === selectedEventId ? 'border-white/30 bg-white/15 text-white' : severityBadgeClass(ev.severity)"
                        >
                            {{ ev.severity }}
                        </span>
                    </button>
                    <span v-if="!events.length" class="text-xs text-ns-slate">
                        No disaster events activated yet.
                    </span>
                </div>

                <!-- New Disaster Event Form -->
                <form v-if="showEventForm && canManageEventsAndWaves" @submit.prevent="submitEvent" class="mt-4 grid gap-3 rounded-2xl border border-ns-mist bg-ns-cloud/50 p-4 sm:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-ns-ink">Event Title</label>
                        <input v-model="eventForm.title" type="text" required placeholder="e.g. Typhoon Kristine Response" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ns-ink">Incident Code</label>
                        <input v-model="eventForm.incident_code" type="text" placeholder="TY-2026-01" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ns-ink">Severity</label>
                        <select v-model="eventForm.severity" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                            <option value="advisory">Advisory</option>
                            <option value="alert">Alert</option>
                            <option value="emergency">Emergency</option>
                            <option value="calamity">State of Calamity</option>
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-semibold text-ns-ink">Operational Notes</label>
                        <input v-model="eventForm.notes" type="text" placeholder="Affected barangays or command post instructions" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                    </div>
                    <div class="flex items-end justify-end gap-2">
                        <button type="button" @click="showEventForm = false" class="rounded-xl border border-ns-mist px-3 py-2 text-xs font-semibold text-ns-slate">Cancel</button>
                        <button type="submit" :disabled="eventForm.processing" class="rounded-xl bg-ns-ink px-4 py-2 text-xs font-semibold text-white">Create Event</button>
                    </div>
                </form>
            </section>

            <!-- Flash / Sync Alerts -->
            <div v-if="flashSuccess || syncMessage" class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                <span>{{ flashSuccess || syncMessage }}</span>
            </div>

            <!-- Stage 1: Pre-Disaster Hazard & Vulnerable Household Profiling -->
            <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-ns-slate">Registered Households</span>
                        <Home class="h-4 w-4 text-ns-slate" aria-hidden="true" />
                    </div>
                    <p class="mt-2 text-2xl font-bold text-ns-ink">{{ hazardStats.total_households ?? 0 }}</p>
                    <p class="mt-1 text-xs text-ns-slate">Pre-disaster census registry</p>
                </div>

                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-ns-slate">Hazard-Exposed</span>
                        <AlertTriangle class="h-4 w-4 text-amber-500" aria-hidden="true" />
                    </div>
                    <p class="mt-2 text-2xl font-bold text-amber-600">{{ hazardStats.hazard_exposed ?? 0 }}</p>
                    <p class="mt-1 text-xs text-ns-slate">
                        Flood: {{ hazardStats.flood_zone ?? 0 }} · Landslide: {{ hazardStats.landslide_zone ?? 0 }} · Coastal: {{ hazardStats.coastal_zone ?? 0 }}
                    </p>
                </div>

                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-ns-slate">Vulnerable Members</span>
                        <Users class="h-4 w-4 text-rose-500" aria-hidden="true" />
                    </div>
                    <p class="mt-2 text-2xl font-bold text-rose-600">{{ hazardStats.vulnerable_members ?? 0 }}</p>
                    <p class="mt-1 text-xs text-ns-slate">Seniors, PWDs, infants &amp; bedridden</p>
                </div>

                <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-ns-slate">Damage Reports</span>
                        <Truck class="h-4 w-4 text-indigo-500" aria-hidden="true" />
                    </div>
                    <p class="mt-2 text-2xl font-bold text-ns-ink">{{ damageReports.length }}</p>
                    <p class="mt-1 text-xs text-ns-slate">
                        {{ selectedEvent ? `Tagged under ${selectedEvent.title}` : 'Select an active event' }}
                    </p>
                </div>
            </section>

            <!-- Main Two-Column DRRMO Workspace -->
            <div class="grid gap-6 lg:grid-cols-12">
                <!-- Left Column: Stage 2 Damage & Evacuation Tagging -->
                <section class="space-y-5 lg:col-span-5">
                    <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                        <div class="flex items-center justify-between">
                            <div>
                                <h2 class="text-base font-bold text-ns-ink">Rapid Damage &amp; Evacuation Tagging</h2>
                                <p class="text-xs text-ns-slate">GPS-pinned field check-in with automatic offline queue fallback.</p>
                            </div>
                        </div>

                        <form v-if="selectedEventId" @submit.prevent="submitDamage" class="mt-4 space-y-3.5">
                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Household (Optional)</label>
                                <select v-model="damageForm.household_id" @change="onSelectHousehold" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                    <option value="">-- Area / Unlisted Household --</option>
                                    <option v-for="hh in households" :key="hh.id" :value="hh.id">
                                        {{ hh.household_code }} · {{ hh.head_name }} ({{ hh.purok || hh.barangay_name }})
                                    </option>
                                </select>
                            </div>

                            <div v-if="!isScopedBarangay">
                                <label class="block text-xs font-semibold text-ns-ink">Barangay</label>
                                <select v-model="damageForm.barangay_id" required class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                    <option value="">Select barangay...</option>
                                    <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-ns-ink">Damage Level</label>
                                    <select v-model="damageForm.damage_level" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                        <option value="minor">Minor</option>
                                        <option value="moderate">Moderate</option>
                                        <option value="severe">Severe</option>
                                        <option value="total">Totally Damaged</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-ns-ink">Evacuation Status</label>
                                    <select v-model="damageForm.evacuation_status" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                        <option value="home">Stayed at Home</option>
                                        <option value="evac_center">Evacuation Center</option>
                                        <option value="relatives">With Relatives</option>
                                        <option value="missing">Missing / Rescue Needed</option>
                                    </select>
                                </div>
                            </div>

                            <div v-if="damageForm.evacuation_status === 'evac_center'">
                                <label class="block text-xs font-semibold text-ns-ink">Evacuation Center Name</label>
                                <input v-model="damageForm.evac_center_name" type="text" placeholder="e.g. Barangay Covered Court" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-ns-mist bg-ns-cloud/50 p-3">
                                <div class="text-xs text-ns-slate">
                                    <span class="font-semibold text-ns-ink">GPS Coordinates:</span>
                                    <span class="ml-1">{{ gpsStatus || (damageForm.gps_lat ? `${damageForm.gps_lat}, ${damageForm.gps_lng}` : 'Not pinned') }}</span>
                                </div>
                                <button type="button" @click="captureGps" class="inline-flex items-center gap-1.5 rounded-xl border border-ns-mist bg-white px-3 py-1.5 text-xs font-semibold text-ns-ink hover:bg-ns-cloud">
                                    <MapPin class="h-3.5 w-3.5 text-rose-500" aria-hidden="true" />
                                    Pin GPS
                                </button>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Photo Evidence (Online)</label>
                                <input type="file" accept="image/*" @change="damageForm.photo = $event.target.files[0] ?? null" class="mt-1 block w-full text-xs text-ns-slate" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Field Notes</label>
                                <textarea v-model="damageForm.notes" rows="2" placeholder="Structural damage, medical needs, or access road status" class="mt-1 w-full rounded-xl border-ns-mist text-sm"></textarea>
                            </div>

                            <button
                                type="submit"
                                :disabled="damageForm.processing"
                                class="w-full rounded-xl bg-ns-ink px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50"
                            >
                                {{ isOnline ? 'Submit Damage Assessment' : 'Queue Offline Assessment' }}
                            </button>
                        </form>

                        <p v-else class="mt-4 rounded-2xl border border-dashed border-ns-mist p-4 text-center text-xs text-ns-slate">
                            Activate or select a disaster event above to begin damage tagging.
                        </p>
                    </div>

                    <!-- Recent Damage Reports -->
                    <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                        <h3 class="text-sm font-bold text-ns-ink">Recent Field Reports ({{ damageReports.length }})</h3>
                        <div class="mt-3 max-h-96 space-y-2.5 overflow-y-auto pr-1">
                            <div
                                v-for="rep in damageReports"
                                :key="rep.id"
                                class="rounded-2xl border border-ns-mist bg-ns-cloud/40 p-3 text-xs"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-ns-ink">
                                        {{ rep.household?.household_code || rep.barangay?.name }}
                                    </span>
                                    <span class="rounded-full border px-2 py-0.5 text-[11px] font-semibold uppercase" :class="damageBadgeClass(rep.damage_level)">
                                        {{ rep.damage_level }}
                                    </span>
                                </div>
                                <p class="mt-1 text-ns-slate">
                                    {{ rep.barangay?.name }} · Status: <strong class="text-ns-ink">{{ rep.evacuation_status.replace('_', ' ') }}</strong>
                                    <span v-if="rep.evac_center_name"> ({{ rep.evac_center_name }})</span>
                                </p>
                                <p v-if="rep.notes" class="mt-1 text-ns-slate">{{ rep.notes }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] text-ns-slate">
                                    <span v-if="rep.gps_lat">GPS: {{ rep.gps_lat }}, {{ rep.gps_lng }}</span>
                                    <span v-if="rep.synced_from_offline" class="rounded bg-amber-100 px-1.5 py-0.5 font-semibold text-amber-800">Offline Synced</span>
                                </div>
                            </div>
                            <p v-if="!damageReports.length" class="py-4 text-center text-xs text-ns-slate">
                                No damage assessments logged for this event yet.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Right Column: Stage 3 & 4 Relief Waves & Duplicate-Free QR Scanner -->
                <section class="space-y-5 lg:col-span-7">
                    <div class="rounded-3xl border border-ns-mist bg-white p-5 shadow-card">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-ns-ink">Relief Distribution Waves &amp; QR Pack Scanner</h2>
                                <p class="text-xs text-ns-slate">One claim per household per wave — duplicate scans are blocked automatically.</p>
                            </div>
                            <button
                                v-if="canManageEventsAndWaves && selectedEventId"
                                type="button"
                                @click="showWaveForm = !showWaveForm"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-ns-ink px-3.5 py-2 text-xs font-semibold text-white hover:opacity-90"
                            >
                                <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                                New Relief Wave
                            </button>
                        </div>

                        <!-- Create Wave Form -->
                        <form v-if="showWaveForm && canManageEventsAndWaves" @submit.prevent="submitWave" class="mt-4 grid gap-3 rounded-2xl border border-ns-mist bg-ns-cloud/50 p-4 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Wave Name</label>
                                <input v-model="waveForm.wave_name" type="text" required placeholder="e.g. Wave 1 - Emergency Food Packs" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Target Barangay</label>
                                <select v-model="waveForm.barangay_id" class="mt-1 w-full rounded-xl border-ns-mist text-sm">
                                    <option value="">Citywide (All Barangays)</option>
                                    <option v-for="b in barangays" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-ns-ink">Pack Contents</label>
                                <input v-model="waveForm.pack_contents" type="text" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Total Packs Allocated</label>
                                <input v-model="waveForm.total_packs_allocated" type="number" min="1" required class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ns-ink">Unit Cost (PHP)</label>
                                <input v-model="waveForm.unit_cost" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-ns-mist text-sm" />
                            </div>
                            <div class="flex justify-end gap-2 sm:col-span-2">
                                <button type="button" @click="showWaveForm = false" class="rounded-xl border border-ns-mist px-3 py-2 text-xs font-semibold text-ns-slate">Cancel</button>
                                <button type="submit" :disabled="waveForm.processing" class="rounded-xl bg-ns-ink px-4 py-2 text-xs font-semibold text-white">Launch Relief Wave</button>
                            </div>
                        </form>

                        <!-- Relief Wave Cards -->
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="wave in reliefWaves"
                                :key="wave.id"
                                class="rounded-2xl border border-ns-mist bg-ns-cloud/30 p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <Package class="h-4 w-4 text-indigo-600" aria-hidden="true" />
                                            <h3 class="text-sm font-bold text-ns-ink">{{ wave.wave_name }}</h3>
                                            <span
                                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase"
                                                :class="wave.status === 'open' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200'"
                                            >
                                                {{ wave.status }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-ns-slate">
                                            {{ wave.barangay?.name || 'Citywide' }} · {{ wave.pack_contents }}
                                            <span v-if="wave.unit_cost > 0"> · ₱{{ Number(wave.unit_cost).toLocaleString() }}/pack</span>
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-bold text-ns-ink">
                                            {{ wave.packs_distributed }} / {{ wave.total_packs_allocated }}
                                        </p>
                                        <p class="text-[11px] text-ns-slate">packs distributed</p>
                                    </div>
                                </div>

                                <!-- Inventory depletion bar -->
                                <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-ns-mist">
                                    <div
                                        class="h-full rounded-full bg-indigo-600 transition-all"
                                        :style="{ width: `${Math.min(100, Math.round((wave.packs_distributed / Math.max(1, wave.total_packs_allocated)) * 100))}%` }"
                                    />
                                </div>

                                <!-- Claim / QR Scan Form -->
                                <div v-if="wave.status === 'open'" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <input
                                        :value="getClaimCode(wave.id)"
                                        @input="setClaimCode(wave.id, $event.target.value)"
                                        type="text"
                                        list="household-codes-list"
                                        placeholder="Enter or scan Household Code (e.g. HH-001-0001)"
                                        class="flex-1 rounded-xl border-ns-mist bg-white text-sm"
                                        @keydown.enter.prevent="submitClaim(wave.id)"
                                    />
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="scanningWaveId = wave.id"
                                            class="inline-flex items-center gap-1.5 rounded-xl border border-ns-mist bg-white px-3 py-2 text-xs font-semibold text-ns-ink hover:bg-ns-cloud"
                                        >
                                            <QrCode class="h-3.5 w-3.5 text-indigo-600" aria-hidden="true" />
                                            Scan QR
                                        </button>
                                        <button
                                            type="button"
                                            @click="submitClaim(wave.id)"
                                            class="inline-flex items-center gap-1.5 rounded-xl bg-ns-ink px-4 py-2 text-xs font-semibold text-white hover:opacity-90"
                                        >
                                            Release Pack
                                        </button>
                                    </div>
                                </div>

                                <p v-if="claimErrors[wave.id]" class="mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
                                    {{ claimErrors[wave.id] }}
                                </p>

                                <!-- Recent Claims Toggle -->
                                <div class="mt-3 flex items-center justify-between border-t border-ns-mist/70 pt-2.5 text-xs">
                                    <span class="text-ns-slate">{{ wave.claims?.length ?? 0 }} verified household claim(s)</span>
                                    <button
                                        v-if="(wave.claims?.length ?? 0) > 0"
                                        type="button"
                                        @click="expandedWaveId = expandedWaveId === wave.id ? null : wave.id"
                                        class="font-semibold text-indigo-600 hover:underline"
                                    >
                                        {{ expandedWaveId === wave.id ? 'Hide claims' : 'View claims log' }}
                                    </button>
                                </div>

                                <div v-if="expandedWaveId === wave.id" class="mt-2 max-h-48 space-y-1.5 overflow-y-auto">
                                    <div
                                        v-for="claim in wave.claims"
                                        :key="claim.id"
                                        class="flex items-center justify-between rounded-xl bg-white px-3 py-2 text-xs border border-ns-mist/60"
                                    >
                                        <div>
                                            <span class="font-bold text-ns-ink">{{ claim.household?.household_code }}</span>
                                            <span class="ml-2 text-ns-slate">{{ claim.household?.purok }}</span>
                                        </div>
                                        <div class="text-right text-[11px] text-ns-slate">
                                            <span class="font-semibold uppercase text-emerald-700">{{ claim.claim_method.replace('_', ' ') }}</span>
                                            <span class="ml-2">by {{ claim.distributor?.name }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <p v-if="!reliefWaves.length" class="rounded-2xl border border-dashed border-ns-mist p-6 text-center text-xs text-ns-slate">
                                No relief distribution waves created for this disaster event yet.
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <datalist id="household-codes-list">
            <option v-for="hh in households" :key="hh.id" :value="hh.household_code">
                {{ hh.head_name }} ({{ hh.barangay_name }})
            </option>
        </datalist>

        <QrScanner v-if="scanningWaveId" @detect="onQrDetected" @close="scanningWaveId = null" />
    </AuthenticatedLayout>
</template>
