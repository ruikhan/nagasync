<script setup>
/**
 * The document request form. One component serves both places a resident can start a request:
 * the Documents page (embedded = false) and the popup opened from Services (embedded = true).
 * Pre-fills verified registration info & Valid ID so standard barangay requests take one tap.
 */
import CameraCapture from '@/Components/CameraCapture.vue';
import PurposeStep from '@/Components/PurposeStep.vue';
import { bringFor, checkFile, hintFor, isCamera, isIssued } from '@/utils/documentForm';
import { useForm, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck, Building2, Check, CheckCircle2, ChevronDown, ClipboardCheck,
    FileText, Landmark, Link2, Paperclip, Send, Sparkles, Trash2, Upload, X,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    initialType: { type: String, default: null },
    initialResumeFor: { type: String, default: null },
    embedded: { type: Boolean, default: false },
});
const emit = defineEmits(['submitted']);

// ---- What the server sent --------------------------------------------------
const groups = computed(() => props.data.groups ?? { barangay: [], city: [] });
const allRequirements = computed(() => props.data.requirements ?? {});
const profileSatisfied = computed(() => props.data.profileSatisfied ?? {});
const residentProfile = computed(() => props.data.residentProfile ?? { verified: false, prefill: {} });
const linkable = computed(() => props.data.linkable ?? {});
const inProgress = computed(() => props.data.inProgress ?? {});
const purposeless = computed(() => props.data.purposeless ?? []);
const purposeMap = computed(() => props.data.purposes ?? {});
const fieldMap = computed(() => props.data.personalFields ?? {});

const isCityType = (t) => (groups.value.city ?? []).includes(t);

// ---- State -----------------------------------------------------------------
const root = ref(null);
const tab = ref(isCityType(props.initialType) ? 'city' : 'barangay');
const form = useForm({ document_type: '', purpose: '', purpose_key: null, personal_info: {}, files: {}, links: {} });
const resumeFor = ref(props.initialResumeFor);
const uploadKey = ref(0);
const fileErrors = ref({});
const showManualProfileUpload = ref({});

const choosing = ref(!props.initialType);
const showPicker = computed(() => !props.embedded || choosing.value || !form.document_type);

const visibleTypes = computed(() => groups.value?.[tab.value] ?? []);
const label = (s) => String(s ?? '').replace(/_/g, ' ');
const fmtSize = (bytes) => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`);

function setTab(t) {
    tab.value = t;
    form.document_type = '';
    resumeFor.value = null;
}
function pick(t) {
    form.document_type = t;
    choosing.value = false;
}

// ---- Derived ---------------------------------------------------------------
const reqs = computed(() => (allRequirements.value[form.document_type] ?? [])
    .filter((r) => !r.purpose_keys?.length || (form.purpose_key && r.purpose_keys.includes(form.purpose_key))));
const purposeList = computed(() => purposeMap.value[form.document_type] ?? []);
const fieldList = computed(() => fieldMap.value[form.document_type] ?? []);
const prefilledKeys = computed(() => Object.keys(residentProfile.value?.prefill?.[form.document_type] ?? {}));
const hasPurposeList = computed(() => purposeList.value.length > 0);
const missingInfo = computed(() => fieldList.value.filter((f) => f.required && !String(form.personal_info?.[f.key] ?? '').trim()));

const isFromProfile = (r) => !!profileSatisfied.value?.[r.id] && !form.files[r.id];
const satisfied = (r) => !!(form.files[r.id] || form.links[r.id] || isFromProfile(r));
const missingRequired = computed(() => reqs.value.filter((r) => r.is_required && !satisfied(r)));
const allReqsAutoSatisfied = computed(() => reqs.value.length > 0 && reqs.value.every((r) => !r.is_required || isFromProfile(r) || !!form.links[r.id]));
const isPurposeless = computed(() => purposeless.value.includes(form.document_type));
const cityNotConfigured = computed(() => isCityType(form.document_type) && !reqs.value.length);

const purposeOk = computed(() => (hasPurposeList.value ? !!form.purpose_key : (isPurposeless.value || !!form.purpose.trim())));
const canSubmit = computed(() =>
    !!form.document_type
    && purposeOk.value
    && !missingInfo.value.length
    && !missingRequired.value.length
    && !cityNotConfigured.value,
);

const selected = computed(() => form.document_type);
const step = computed(() => (
    !form.document_type ? 1
        : !purposeOk.value || missingInfo.value.length ? 2
            : missingRequired.value.length ? 3 : 4
));

const reqProgress = computed(() => {
    const requiredReqs = reqs.value.filter((r) => r.is_required);
    const doneCount = requiredReqs.filter((r) => satisfied(r)).length;
    return { done: doneCount, total: requiredReqs.length };
});

const dirty = computed(() => !!(
    form.purpose.trim()
    || form.purpose_key
    || Object.keys(form.files).length
    || Object.keys(form.links).length
));

const prerequisitesFor = (t) => (allRequirements.value[t] ?? []).filter((r) => isIssued(r) && r.is_required);
const reqCountFor = (t) => (allRequirements.value[t] ?? []).filter((r) => !profileSatisfied.value?.[r.id]).length;

const purposeChips = ['Employment', 'School', 'Scholarship', 'Medical assistance', 'Bank / ID application', 'Business'];

function applyPrefillAndLinks(type) {
    form.purpose = '';
    form.purpose_key = null;
    form.personal_info = { ...(residentProfile.value?.prefill?.[type] ?? {}) };
    form.files = {};
    form.links = {};
    fileErrors.value = {};
    showManualProfileUpload.value = {};
    uploadKey.value++;

    // Auto-select the newest approved prerequisite (e.g. Cedula) if already available
    const autoLinks = {};
    for (const r of allRequirements.value[type] ?? []) {
        if (isIssued(r) && linkable.value[r.id]?.length) {
            autoLinks[r.id] = linkable.value[r.id][0].id;
        }
    }
    form.links = autoLinks;
}

// ---- Watchers ---------------------------------------------------------------
watch(() => form.document_type, (type) => {
    applyPrefillAndLinks(type);
});

watch(reqs, (list) => {
    const ids = new Set(list.map((r) => String(r.id)));
    const nextFiles = Object.fromEntries(Object.entries(form.files).filter(([id]) => ids.has(String(id))));
    const nextLinks = Object.fromEntries(Object.entries(form.links).filter(([id]) => ids.has(String(id))));
    // Also auto-link newly visible issued requirements (e.g. switching to Employment purpose)
    for (const r of list) {
        if (isIssued(r) && !nextLinks[r.id] && !nextFiles[r.id] && linkable.value[r.id]?.length) {
            nextLinks[r.id] = linkable.value[r.id][0].id;
        }
    }
    const changed = Object.keys(nextFiles).length !== Object.keys(form.files).length
        || Object.keys(nextLinks).length !== Object.keys(form.links).length;
    if (changed) {
        form.files = nextFiles;
        form.links = nextLinks;
        uploadKey.value++;
    }
});

onMounted(() => {
    if (props.initialType) {
        form.document_type = props.initialType;
        applyPrefillAndLinks(props.initialType);
    }
});

// ---- Files and links ---------------------------------------------------------
function pickFile(req, event) {
    const file = event.target.files[0];
    const next = { ...form.files };
    const err = checkFile(file);

    if (!file || err) {
        delete next[req.id];
        event.target.value = '';
    } else {
        next[req.id] = file;
        if (form.links[req.id]) {
            const links = { ...form.links };
            delete links[req.id];
            form.links = links;
        }
    }
    form.files = next;
    fileErrors.value = { ...fileErrors.value, [req.id]: err };
}

function removeFile(req) {
    const next = { ...form.files };
    delete next[req.id];
    form.files = next;
    fileErrors.value = { ...fileErrors.value, [req.id]: null };
    uploadKey.value++;
}

function setCaptured(req, file) {
    const err = checkFile(file);
    fileErrors.value = { ...fileErrors.value, [req.id]: err };
    if (err) return;
    form.files = { ...form.files, [req.id]: file };
}
function clearCaptured(req) {
    const next = { ...form.files };
    delete next[req.id];
    form.files = next;
}

function toggleLink(req, docId) {
    const links = { ...form.links };
    if (links[req.id] === docId) {
        delete links[req.id];
    } else {
        links[req.id] = docId;
        const files = { ...form.files };
        delete files[req.id];
        form.files = files;
        uploadKey.value++;
    }
    form.links = links;
}

async function requestNow(fromType, prerequisiteType) {
    resumeFor.value = fromType;
    tab.value = isCityType(prerequisiteType) ? 'city' : 'barangay';
    choosing.value = false;
    form.document_type = prerequisiteType;
    await nextTick();
    root.value?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
}

// ---- Submit ------------------------------------------------------------------
const submit = () => form.post(route('documents.store'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
        const flash = usePage().props.flash ?? {};
        const trackingNumber = flash.tracking_number ?? String(flash.success ?? '').match(/NS-[A-Z0-9-]+/)?.[0] ?? null;
        const result = { type: form.document_type, resumeFor: resumeFor.value, trackingNumber };
        form.reset();
        resumeFor.value = null;
        fileErrors.value = {};
        uploadKey.value++;
        emit('submitted', result);
    },
});

defineExpose({ requestNow, dirty });
</script>

<template>
    <form ref="root" :class="embedded ? 'space-y-4' : 'cz-focus-card space-y-5 rounded-[2rem] p-4 sm:p-6'"
          @submit.prevent="submit">
        <!-- Ref 1/3 compact pill step progress indicator -->
        <div class="grid grid-cols-3 gap-1 rounded-full border border-slate-200/80 bg-slate-100 p-1 text-[11px] font-bold">
            <div :class="['flex items-center justify-center gap-1.5 rounded-full px-2.5 py-2 transition sm:justify-start', step > 1 ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' : 'bg-[#0a0a0f] text-white shadow-sm']">
                <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px]', step > 1 ? 'bg-emerald-500 text-white' : 'bg-white/20 text-white']">
                    <Check v-if="step > 1" class="h-3 w-3" aria-hidden="true" /><template v-else>1</template>
                </span>
                <span class="truncate">Document</span>
            </div>
            <div :class="['flex items-center justify-center gap-1.5 rounded-full px-2.5 py-2 transition sm:justify-start', step > 2 ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' : step === 2 ? 'bg-[#0a0a0f] text-white shadow-sm' : 'text-slate-500']">
                <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px]', step > 2 ? 'bg-emerald-500 text-white' : step === 2 ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-600']">
                    <Check v-if="step > 2" class="h-3 w-3" aria-hidden="true" /><template v-else>2</template>
                </span>
                <span class="truncate">Purpose</span>
            </div>
            <div :class="['flex items-center justify-center gap-1.5 rounded-full px-2.5 py-2 transition sm:justify-start', step > 3 ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' : step === 3 ? 'bg-[#0a0a0f] text-white shadow-sm' : 'text-slate-500']">
                <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px]', step > 3 ? 'bg-emerald-500 text-white' : step === 3 ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-600']">
                    <Check v-if="step > 3" class="h-3 w-3" aria-hidden="true" /><template v-else>3</template>
                </span>
                <span class="truncate">Ready</span>
            </div>
        </div>

        <!-- Ref 1 Pill Segmented Level Tabs (Barangay vs Municipal City Hall) -->
        <div v-if="showPicker" class="grid grid-cols-2 gap-1 rounded-full border border-slate-200/80 bg-slate-100 p-1" role="tablist">
            <button type="button" role="tab" :aria-selected="tab === 'barangay'" @click="setTab('barangay')"
                    class="flex items-center justify-center gap-2 rounded-full px-3 py-2 text-xs font-bold transition duration-200 sm:text-sm"
                    :class="tab === 'barangay' ? 'bg-white text-[#0a0a0f] shadow-sm ring-1 ring-black/[0.06]' : 'text-slate-600 hover:text-[#0a0a0f]'">
                <span :class="['flex h-6 w-6 items-center justify-center rounded-full transition', tab === 'barangay' ? 'bg-rose-100 text-[#dd6161]' : 'bg-transparent text-slate-500']">
                    <Landmark class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                </span>
                Barangay
            </button>
            <button type="button" role="tab" :aria-selected="tab === 'city'" @click="setTab('city')"
                    class="flex items-center justify-center gap-2 rounded-full px-3 py-2 text-xs font-bold transition duration-200 sm:text-sm"
                    :class="tab === 'city' ? 'bg-white text-[#0a0a0f] shadow-sm ring-1 ring-black/[0.06]' : 'text-slate-600 hover:text-[#0a0a0f]'">
                <span :class="['flex h-6 w-6 items-center justify-center rounded-full transition', tab === 'city' ? 'bg-indigo-100 text-[#4a59d0]' : 'bg-transparent text-slate-500']">
                    <Building2 class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                </span>
                Municipal City Hall
            </button>
        </div>

        <!-- Banner when the resident came here to get a prerequisite -->
        <div v-if="resumeFor" class="flex items-start gap-3 rounded-2xl border border-sky-200 bg-sky-50 p-3.5 text-sm text-sky-900">
            <Link2 class="mt-0.5 h-5 w-5 shrink-0 text-sky-600" aria-hidden="true" />
            <p class="text-xs leading-relaxed sm:text-sm">
                You are requesting this because your <strong>{{ resumeFor }}</strong> needs it.
                After it is approved, request your <strong>{{ resumeFor }}</strong> again and link it — no re-upload needed.
            </p>
        </div>

        <!-- Step 1: choose the document -->
        <div v-if="showPicker" class="rounded-[1.5rem] border border-slate-200/80 bg-white p-4 shadow-[0_2px_10px_-4px_rgba(15,12,41,0.06)] sm:p-5">
            <h3 class="text-base font-extrabold tracking-tight text-ns-ink sm:text-lg">What document do you need?</h3>
            <p v-if="tab === 'city'" class="mt-0.5 text-xs text-slate-500 sm:text-sm">
                Municipal City Hall documents often need an approved barangay certificate first.
            </p>
            <div class="mt-3.5 grid gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label="Document type">
                <button v-for="t in visibleTypes" :key="t" type="button" role="radio" :aria-checked="selected === t"
                        @click="pick(t)"
                        class="group flex items-start gap-3 rounded-2xl border p-3.5 text-left transition duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet active:scale-[0.98]"
                        :class="selected === t ? 'border-ns-violet bg-indigo-50/45 shadow-[0_6px_18px_-8px_rgba(91,75,219,0.28)] ring-2 ring-ns-violet/15' : 'border-slate-200/85 bg-slate-50/50 hover:border-ns-violet/40 hover:bg-white hover:shadow-sm'">
                    <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition', selected === t ? 'bg-ns-navy text-white shadow-sm' : tab === 'city' ? 'bg-gradient-to-br from-indigo-500/15 to-cyan-500/20 text-indigo-700 ring-1 ring-indigo-500/15' : 'bg-gradient-to-br from-amber-500/15 to-orange-500/20 text-orange-700 ring-1 ring-orange-500/15']">
                        <FileText class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold leading-snug text-ns-ink">{{ t }}</span>
                        <span class="mt-0.5 block text-xs leading-snug text-slate-500">{{ hintFor(t) }}</span>
                        <span class="mt-2 flex flex-wrap gap-1.5">
                            <span v-if="reqCountFor(t) === 0 && (allRequirements[t]?.length ?? 0) > 0"
                                  class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                <Sparkles class="h-2.5 w-2.5" aria-hidden="true" /> One-tap ready
                            </span>
                            <span v-else class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200/80">
                                {{ reqCountFor(t) }} {{ reqCountFor(t) === 1 ? 'upload' : 'uploads' }} needed
                            </span>
                            <span v-for="p in prerequisitesFor(t)" :key="p.id"
                                  class="inline-flex items-center gap-1 rounded-full bg-amber-100/90 px-2 py-0.5 text-[10px] font-semibold text-amber-900">
                                <Link2 class="h-2.5 w-2.5" aria-hidden="true" /> Needs {{ p.satisfied_by_type }}
                            </span>
                        </span>
                    </span>
                </button>
            </div>
            <p v-if="form.errors.document_type" role="alert" class="mt-2 text-xs font-semibold text-red-600">{{ form.errors.document_type }}</p>
        </div>

        <!-- Popup: chosen document Apple inset summary card -->
        <div v-else class="flex items-start justify-between gap-3 rounded-[1.35rem] border border-slate-200/85 bg-white p-4 shadow-[0_2px_12px_-4px_rgba(15,12,41,0.07)]">
            <div class="flex min-w-0 items-start gap-3.5">
                <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl shadow-sm', isCityType(selected) ? 'bg-gradient-to-br from-indigo-500/15 to-cyan-500/20 text-indigo-700 ring-1 ring-indigo-500/20' : 'bg-gradient-to-br from-amber-500/15 to-orange-500/20 text-orange-700 ring-1 ring-orange-500/20']">
                    <component :is="isCityType(selected) ? Building2 : Landmark" class="h-5 w-5" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <span :class="['inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider ring-1', isCityType(selected) ? 'bg-indigo-50 text-indigo-700 ring-indigo-200/80' : 'bg-amber-50 text-amber-700 ring-amber-200/80']">
                        {{ isCityType(selected) ? 'Municipal City Hall' : 'Barangay Desk' }}
                    </span>
                    <p class="mt-1 truncate text-sm font-extrabold tracking-tight text-ns-ink sm:text-base">{{ selected }}</p>
                    <p class="mt-0.5 text-xs leading-snug text-slate-500">{{ hintFor(selected) }}</p>
                </div>
            </div>
            <button type="button" @click="choosing = true"
                    class="shrink-0 rounded-full border border-slate-200/90 bg-slate-100/80 px-3.5 py-1.5 text-xs font-bold text-ns-navy transition hover:bg-slate-200/70 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                Change
            </button>
        </div>
        <p v-if="!showPicker && form.errors.document_type" role="alert" class="rounded-2xl bg-red-50 p-3 text-xs font-semibold text-red-700">{{ form.errors.document_type }}</p>

        <!-- Step 2: purpose list (with fees) and auto-filled profile summary -->
        <div v-if="selected && (hasPurposeList || fieldList.length)" class="rounded-[1.35rem] border border-slate-200/85 bg-white p-4 shadow-[0_2px_12px_-4px_rgba(15,12,41,0.06)] sm:p-5">
            <PurposeStep :purposes="purposeList" :fields="fieldList"
                         :prefilled-keys="prefilledKeys" :verified-profile="!!residentProfile.verified"
                         v-model:purpose-key="form.purpose_key" v-model:info="form.personal_info" :errors="form.errors" />
        </div>

        <!-- Free-text purpose: only for types with no purpose list -->
        <div v-if="selected && !hasPurposeList && !isPurposeless" class="rounded-[1.35rem] border border-slate-200/85 bg-white p-4 shadow-[0_2px_12px_-4px_rgba(15,12,41,0.06)] sm:p-5">
            <h4 class="text-sm font-extrabold tracking-tight text-ns-ink">What is it for?</h4>
            <p class="mt-0.5 text-xs text-slate-500">Tap a common reason below or enter your own.</p>
            <div class="mt-3 flex flex-wrap gap-1.5">
                <button v-for="c in purposeChips" :key="c" type="button" @click="form.purpose = c"
                        class="rounded-full px-3.5 py-1.5 text-xs font-bold transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet"
                        :class="form.purpose === c ? 'bg-ns-navy text-white shadow-sm' : 'border border-slate-200/85 bg-slate-50/80 text-ns-ink hover:bg-slate-100'">
                    {{ c }}
                </button>
            </div>
            <label class="sr-only" for="request-purpose">Purpose</label>
            <div class="relative mt-3">
                <input id="request-purpose" v-model="form.purpose" placeholder="Or type your own reason (e.g. job application at ABC Corp)"
                       class="w-full rounded-xl border border-slate-200/90 bg-slate-50/75 py-2.5 pl-3.5 pr-9 text-sm font-medium text-ns-ink placeholder:text-slate-400 transition focus:border-ns-violet focus:bg-white focus:ring-2 focus:ring-ns-violet/20" />
                <button v-if="form.purpose" type="button" aria-label="Clear purpose" @click="form.purpose = ''"
                        class="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-slate-200/70 hover:text-ns-ink">
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            </div>
            <p v-if="form.errors.purpose" role="alert" class="mt-1.5 text-xs font-semibold text-red-600">{{ form.errors.purpose }}</p>
        </div>

        <!-- Step 3: requirements (auto-satisfied when on verified profile) -->
        <div v-if="selected" class="space-y-3 rounded-[1.35rem] border border-slate-200/85 bg-white p-4 shadow-[0_2px_12px_-4px_rgba(15,12,41,0.06)] sm:p-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-base font-extrabold text-ns-ink">Requirements</h3>
                    <p class="text-xs text-slate-500">
                        {{ allReqsAutoSatisfied
                            ? 'Everything required is already verified from your registration profile.'
                            : 'Clear JPG, PNG, or PDF files up to 5 MB each.' }}
                    </p>
                </div>
                <span v-if="reqProgress.total"
                      :class="['rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums', reqProgress.done === reqProgress.total ? 'bg-emerald-100 text-emerald-800' : 'bg-ns-mist text-ns-navy']">
                    {{ reqProgress.done }} / {{ reqProgress.total }} required ready
                </span>
            </div>

            <p v-if="!reqs.length" class="rounded-2xl border p-4 text-sm"
               :class="cityNotConfigured ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-ns-mist bg-ns-canvas text-slate-600'">
                <template v-if="cityNotConfigured">
                    City Hall has not finished setting up the requirements for this document yet, so it cannot be requested online right now.
                </template>
                <template v-else>No documents are required for this request. You can submit it right away.</template>
            </p>

            <ul v-else :key="uploadKey" class="space-y-3">
                <li v-for="r in reqs" :key="r.id" class="rounded-2xl border p-4 transition"
                    :class="satisfied(r) ? 'border-emerald-200 bg-emerald-50/60' : 'border-ns-mist bg-white'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-extrabold text-ns-ink">
                                {{ r.name }}
                                <span v-if="r.is_required" class="text-ns-coral" title="Required">*</span>
                                <span v-else class="ml-1 text-xs font-normal text-slate-400">(optional)</span>
                            </p>
                            <p v-if="r.description" class="mt-0.5 text-xs leading-relaxed text-slate-500">{{ r.description }}</p>
                        </div>
                        <span v-if="satisfied(r)" class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                            <Check class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ isFromProfile(r) ? 'On file' : form.links[r.id] ? 'Linked' : 'Attached' }}
                        </span>
                    </div>

                    <!-- Auto-satisfied from verified registration profile -->
                    <div v-if="isFromProfile(r)" class="mt-2.5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200/80 bg-white px-3.5 py-2.5 text-xs">
                        <span class="flex items-center gap-2 font-semibold text-emerald-800">
                            <BadgeCheck class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                            <span>
                                Using your verified {{ r.profile_source === 'id_photo' ? 'saved 1x1 photo' : (residentProfile.valid_id_type || 'Valid ID') }}
                                <template v-if="r.profile_source === 'valid_id' && residentProfile.valid_id_name">({{ residentProfile.valid_id_name }})</template>
                            </span>
                        </span>
                        <button v-if="!showManualProfileUpload[r.id]" type="button" @click="showManualProfileUpload[r.id] = true"
                                class="font-bold text-ns-violet hover:underline">
                            Use a different file
                        </button>
                    </div>

                    <!-- Issued-document requirement: reuse an approved NagaSync document -->
                    <div v-if="isIssued(r)" class="mt-3 space-y-2">
                        <template v-if="linkable[r.id]?.length">
                            <button v-for="doc in linkable[r.id]" :key="doc.id" type="button" @click="toggleLink(r, doc.id)"
                                    class="flex w-full items-center justify-between gap-3 rounded-xl border bg-white px-3.5 py-2.5 text-left text-sm transition"
                                    :class="form.links[r.id] === doc.id ? 'border-emerald-500 ring-1 ring-emerald-500' : 'border-ns-mist hover:border-ns-violet/40'">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <BadgeCheck class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                                    <span class="min-w-0">
                                        <span class="block font-bold text-ns-ink">Use approved {{ doc.document_type }}</span>
                                        <span class="block truncate font-mono text-xs text-slate-500">{{ doc.tracking_number }} · issued {{ doc.issued_at }}</span>
                                    </span>
                                </span>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold"
                                      :class="form.links[r.id] === doc.id ? 'bg-emerald-100 text-emerald-800' : 'bg-ns-mist text-ns-navy'">
                                    {{ form.links[r.id] === doc.id ? 'Selected' : 'Use' }}
                                </span>
                            </button>
                        </template>

                        <p v-else-if="inProgress[r.id]" class="rounded-xl border border-sky-200 bg-sky-50 p-3 text-xs leading-relaxed text-sky-900 sm:text-sm">
                            Your {{ r.satisfied_by_type }} request <span class="font-mono font-semibold">{{ inProgress[r.id].tracking_number }}</span>
                            is currently <strong>{{ label(inProgress[r.id].status) }}</strong>. Come back once it is approved.
                        </p>

                        <button v-else type="button" @click="requestNow(selected, r.satisfied_by_type)"
                                class="inline-flex items-center gap-2 rounded-xl bg-ns-coral px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:brightness-95">
                            <Send class="h-3.5 w-3.5" aria-hidden="true" /> Request your {{ r.satisfied_by_type }} first
                        </button>
                    </div>

                    <!-- Camera or Drop/Tap File Picker (hidden when satisfied by profile unless user clicks override) -->
                    <template v-if="!isFromProfile(r) || showManualProfileUpload[r.id]">
                        <CameraCapture v-if="isCamera(r)" class="mt-3" :file="form.files[r.id] ?? null"
                                       :allow-fallback="r.allow_upload_fallback"
                                       @captured="setCaptured(r, $event)" @cleared="clearCaptured(r)" />

                        <div v-else-if="!isIssued(r) || r.allow_upload_fallback" class="mt-3">
                            <div v-if="form.files[r.id]" class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-white px-3.5 py-2.5">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                                        <Paperclip class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-bold text-ns-ink sm:text-sm">{{ form.files[r.id].name }}</p>
                                        <p class="text-[11px] text-slate-500">{{ fmtSize(form.files[r.id].size) }}</p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <label class="cursor-pointer rounded-lg border border-ns-mist bg-ns-canvas px-2.5 py-1 text-xs font-bold text-ns-navy transition hover:bg-ns-mist">
                                        Replace
                                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" :aria-label="`Replace ${r.name}`" @change="pickFile(r, $event)" />
                                    </label>
                                    <button type="button" aria-label="Remove file" @click="removeFile(r)"
                                            class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600">
                                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>

                            <label v-else
                                   class="flex cursor-pointer items-center justify-center gap-2.5 rounded-xl border border-dashed border-ns-violet/35 bg-ns-canvas/60 px-4 py-3 text-xs font-bold text-ns-navy transition hover:border-ns-violet hover:bg-ns-mist/60 sm:text-sm">
                                <Upload class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                                <span>{{ isIssued(r) ? 'Or upload a copy instead (JPG, PNG, PDF)' : 'Tap to upload JPG, PNG, or PDF (max 5 MB)' }}</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" :aria-label="`Attach ${r.name}`" @change="pickFile(r, $event)" />
                            </label>
                        </div>
                    </template>

                    <p v-if="fileErrors[r.id] || form.errors['files.' + r.id]" role="alert" class="mt-2 text-xs font-semibold text-red-600">
                        {{ fileErrors[r.id] || form.errors['files.' + r.id] }}
                    </p>
                </li>
            </ul>

            <!-- Compact expandable reminder for claiming -->
            <details class="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-amber-950">
                <summary class="flex cursor-pointer items-center justify-between gap-2 text-xs font-bold text-amber-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 sm:text-sm">
                    <span class="flex items-center gap-2">
                        <ClipboardCheck class="h-4 w-4 shrink-0 text-amber-700" aria-hidden="true" />
                        What to bring when claiming your {{ selected }}
                    </span>
                    <ChevronDown class="h-4 w-4 shrink-0 text-amber-700" aria-hidden="true" />
                </summary>
                <div class="mt-2.5 border-t border-amber-200/70 pt-2.5 text-xs text-amber-900 sm:text-sm">
                    <ul class="space-y-1">
                        <li v-for="item in bringFor(selected)" :key="item" class="flex items-start gap-2">
                            <Check class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" /> {{ item }}
                        </li>
                    </ul>
                    <p class="mt-2 text-[11px] text-amber-800/90">
                        <template v-if="isCityType(selected)">City Hall assesses any applicable fee after review; you pay it before release.</template>
                        <template v-else>Free documents are issued right upon approval; paid documents settle at the counter.</template>
                        You only need these once approved.
                    </p>
                </div>
            </details>
        </div>

        <!-- Sticky Frosted Submit footer -->
        <div :class="['flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/80 pt-4', embedded ? 'sticky -bottom-4 z-10 -mx-4 -mb-5 bg-white/90 px-5 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3.5 backdrop-blur-xl sm:-bottom-6 sm:-mx-6 sm:-mb-6 sm:px-6' : '']">
            <div class="min-w-0 flex-1 text-xs sm:text-sm">
                <p v-if="!form.document_type" class="text-slate-500">Choose a document type to begin.</p>
                <p v-else-if="cityNotConfigured" class="font-medium text-amber-700">Requirements are not configured yet.</p>
                <p v-else-if="!purposeOk" class="text-slate-600">{{ hasPurposeList ? 'Select what this document is for.' : 'Enter a purpose to continue.' }}</p>
                <p v-else-if="missingInfo.length" class="text-slate-600">Fill in: <strong class="text-ns-ink">{{ missingInfo.map((f) => f.label).join(', ') }}</strong></p>
                <p v-else-if="missingRequired.length" class="text-slate-600">
                    Attach: <strong class="text-ns-ink">{{ missingRequired.map((r) => r.name).join(', ') }}</strong>
                </p>
                <p v-else class="flex items-center gap-1.5 font-semibold text-emerald-700">
                    <CheckCircle2 class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">
                        Ready: {{ form.document_type }}<template v-if="!isPurposeless && (form.purpose || form.purpose_key)"> ({{ hasPurposeList ? purposeList.find((p) => p.key === form.purpose_key)?.label : form.purpose }})</template>
                    </span>
                </p>
            </div>

            <button :disabled="form.processing || !canSubmit"
                    class="cz-btn-dark inline-flex shrink-0 items-center gap-2 rounded-full px-6 py-2.5 text-sm font-bold disabled:cursor-not-allowed disabled:opacity-40 motion-reduce:transition-none">
                <Send class="h-4 w-4" aria-hidden="true" />
                {{ form.processing ? 'Submitting…' : 'Submit request' }}
            </button>
        </div>
    </form>
</template>
