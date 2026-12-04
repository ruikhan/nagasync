<script setup>
/**
 * One request, shown as a crisp document card with a signature folder tab.
 * Closed, it shows what matters at a glance (type, tracking #, progress stages).
 * Open it to manage papers, link approved documents, pay fees, and access QR / PDF.
 */
import CameraCapture from '@/Components/CameraCapture.vue';
import { drawerOf, fmtDate, needsAction } from '@/utils/cabinet';
import { bringFor, checkFile, isCamera, isIssued } from '@/utils/documentForm';
import { officeLabel } from '@/utils/offices';
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle, BadgeCheck, Building2, Check, ChevronDown, CreditCard, Download, FileText,
    Landmark, Link2, Paperclip, QrCode, Send, Upload, XCircle,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    doc: { type: Object, required: true },
    requirements: { type: Object, default: () => ({}) }, // all requirements, keyed by document type
    linkable: { type: Object, default: () => ({}) },
    inProgress: { type: Object, default: () => ({}) },
    purposeless: { type: Array, default: () => [] },
    convenienceFee: { type: Number, default: 0 },
    defaultOpen: { type: Boolean, default: false },
});
const emit = defineEmits(['request-first']); // (fromType, prerequisiteType)

const open = ref(props.defaultOpen);
const panelId = computed(() => `folder-${props.doc.id}`);
const isCity = computed(() => props.doc.level === 'city');
const drawer = computed(() => drawerOf(props.doc.status));
const attention = computed(() => needsAction(props.doc));

const TONES = {
    active: { shell: 'border-amber-200 bg-white', stripe: 'bg-amber-400', tab: 'border-amber-200 bg-amber-50 text-amber-900', rule: 'border-ns-mist', icon: 'bg-amber-100 text-amber-700' },
    ready: { shell: 'border-orange-200 bg-white', stripe: 'bg-ns-orange', tab: 'border-orange-200 bg-orange-50 text-orange-900', rule: 'border-ns-mist', icon: 'bg-orange-100 text-orange-700' },
    issued: { shell: 'border-emerald-200 bg-white', stripe: 'bg-emerald-500', tab: 'border-emerald-200 bg-emerald-50 text-emerald-900', rule: 'border-ns-mist', icon: 'bg-emerald-100 text-emerald-700' },
    closed: { shell: 'border-ns-mist bg-white', stripe: 'bg-slate-300', tab: 'border-ns-mist bg-slate-100 text-slate-700', rule: 'border-ns-mist', icon: 'bg-slate-100 text-slate-600' },
};
const tone = computed(() => TONES[drawer.value]);

// ---- Where it stands ---------------------------------------------------------
const stages = [
    { key: 'pending', label: 'Received' },
    { key: 'processing', label: 'Reviewing' },
    { key: 'approved', label: 'Approved' },
    { key: 'released', label: 'Issued' },
];
const stageIndex = (s) => {
    if (s === 'needs_resubmission') return 1;
    if (s === 'released') return 3;
    return Math.max(0, stages.findIndex((x) => x.key === s));
};
const showTracker = computed(() => ['pending', 'processing', 'needs_resubmission', 'approved', 'released'].includes(props.doc.status));
const current = computed(() => stageIndex(props.doc.status));
const stageChecked = (i) => i < current.value || (props.doc.status === 'released' && i === 3);

const stageDate = (i) => {
    const d = props.doc;
    if (i === 0) return fmtDate(d.created_at);
    if (i === 2 && (d.status === 'approved' || (d.status === 'released' && !isCity.value))) return fmtDate(d.issued_at);
    if (i === 3) return fmtDate(d.released_at);
    return '';
};

const statusInfo = {
    pending: { tone: 'bg-amber-100 text-amber-900', text: 'We received your request and documents. Staff will review them soon.' },
    processing: { tone: 'bg-sky-100 text-sky-900', text: 'Staff are checking your documents now.' },
    needs_resubmission: { tone: 'bg-orange-100 text-orange-900', text: 'Staff need you to update one or more documents. See the papers below.' },
    approved: { tone: 'bg-emerald-100 text-emerald-900', text: '' },
    released: { tone: 'bg-emerald-100 text-emerald-900', text: 'Issued. This document is now valid and can be verified by its QR code.' },
    rejected: { tone: 'bg-red-100 text-red-900', text: 'This request was not approved. See the remarks below, then submit a new one.' },
    revoked: { tone: 'bg-slate-200 text-slate-800', text: 'This document is no longer valid.' },
};
const statusText = computed(() => {
    if (props.doc.status === 'approved') {
        const where = isCity.value ? 'City Hall' : 'your barangay hall';
        return `Approved! Go to ${where}, show your QR code, pay the fee shown below and claim your document. Your requirements are already checked.`;
    }
    return statusInfo[props.doc.status]?.text ?? '';
});
const STATUS_LABEL = {
    pending: 'Received', processing: 'Being reviewed', needs_resubmission: 'Needs your update',
    approved: 'Approved', released: 'Issued', rejected: 'Not approved', revoked: 'Revoked',
};
const label = (s) => STATUS_LABEL[s] ?? String(s ?? '').replace(/_/g, ' ');

const peso = (n) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(n ?? 0));
const canDownload = computed(() => props.doc.status === 'released' && (props.doc.level === 'barangay' || props.doc.is_business_permit));
const ENDORSEMENT_TONE = { pending: 'bg-amber-100 text-amber-900', cleared: 'bg-emerald-100 text-emerald-900', flagged: 'bg-red-100 text-red-900' };

// ---- The papers inside -------------------------------------------------------
const attachmentStyle = {
    pending: 'bg-amber-100 text-amber-900',
    verified: 'bg-emerald-100 text-emerald-900',
    rejected: 'bg-red-100 text-red-900',
};

const items = computed(() => {
    const byReq = Object.fromEntries((props.doc.attachments ?? []).map((a) => [a.document_requirement_id, a]));
    return (props.requirements?.[props.doc.document_type] ?? []).map((r) => ({ req: r, att: byReq[r.id] ?? null }));
});
const papersDone = computed(() => items.value.filter(({ att }) => att && att.review_status === 'verified' && !(att.linked && !att.linked.valid)).length);

const canUpload = computed(() => ['pending', 'processing', 'needs_resubmission'].includes(props.doc.status));
const needsInput = (att) => canUpload.value && (!att || att.needs_action);
const uploadError = ref({});
const uploading = ref(null);
const paying = ref(false);

function uploadItem(req, event) {
    const file = event.target.files[0];
    if (file) uploadFile(req, file, event.target);
}

function uploadFile(req, file, input = null) {
    const err = checkFile(file);
    if (err) {
        uploadError.value = { ...uploadError.value, [req.id]: err };
        if (input) input.value = '';
        return;
    }

    uploadError.value = { ...uploadError.value, [req.id]: null };
    uploading.value = req.id;
    router.post(route('documents.resubmit', [props.doc.id, req.id]), { file }, {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => (uploadError.value = { ...uploadError.value, [req.id]: errors.file ?? 'Upload failed. Please try again.' }),
        onFinish: () => {
            uploading.value = null;
            if (input) input.value = '';
        },
    });
}

function linkItem(req, docId) {
    uploadError.value = { ...uploadError.value, [req.id]: null };
    uploading.value = req.id;
    router.post(route('documents.link', [props.doc.id, req.id]), { document_id: docId }, {
        preserveScroll: true,
        onError: (errors) => (uploadError.value = { ...uploadError.value, [req.id]: errors.document_id ?? 'Could not link that document.' }),
        onFinish: () => (uploading.value = null),
    });
}

function payOnline() {
    router.post(route('documents.pay', props.doc.id), {}, { onStart: () => (paying.value = true), onFinish: () => (paying.value = false) });
}
</script>

<template>
    <article class="relative pt-7" :data-drawer="drawer" :aria-label="`${doc.document_type}, ${label(doc.status)}`">
        <!-- Folder tab -->
        <span :class="['absolute left-0 top-0 z-10 flex h-[29px] items-center gap-1.5 rounded-t-xl border border-b-0 px-3 text-[11px] font-bold uppercase tracking-wide', tone.tab]">
            <component :is="isCity ? Building2 : Landmark" class="h-3.5 w-3.5" aria-hidden="true" />
            {{ isCity ? 'City Hall' : 'Barangay' }}
        </span>

        <div :class="['relative overflow-hidden rounded-2xl rounded-tl-none border shadow-card', tone.shell]">
            <span :class="['absolute inset-x-0 top-0 h-[3px]', tone.stripe]" aria-hidden="true"></span>

            <!-- Front of the folder -->
            <button type="button" :aria-expanded="open" :aria-controls="panelId" @click="open = !open"
                    class="flex w-full items-start gap-3 rounded-2xl rounded-tl-none p-4 pt-5 text-left transition hover:bg-ns-canvas/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ns-violet">
                <span :class="['mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', tone.icon]">
                    <FileText class="h-5 w-5" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-base font-extrabold leading-snug text-ns-ink">{{ doc.document_type }}</span>
                    <span v-if="doc.purpose && !purposeless.includes(doc.document_type)" class="mt-0.5 block text-xs text-slate-600 sm:text-sm">For: {{ doc.purpose }}</span>
                    <span class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                        <span class="select-all rounded-md bg-ns-canvas px-2 py-0.5 font-mono text-[11px] font-semibold text-ns-ink ring-1 ring-ns-mist">{{ doc.tracking_number }}</span>
                        <span v-if="fmtDate(doc.created_at)">Filed {{ fmtDate(doc.created_at) }}</span>
                    </span>
                </span>
                <span class="flex shrink-0 flex-col items-end gap-2">
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold', statusInfo[doc.status]?.tone ?? 'bg-slate-100 text-slate-800']">{{ label(doc.status) }}</span>
                    <ChevronDown :class="['h-5 w-5 text-slate-400 transition motion-reduce:transition-none', open ? 'rotate-180 text-ns-violet' : '']" aria-hidden="true" />
                </span>
            </button>

            <!-- Tracker -->
            <ol v-if="showTracker" class="flex items-start px-4 pb-4 pt-1" aria-label="Progress">
                <li v-for="(s, i) in stages" :key="s.key" class="flex flex-1 items-start last:flex-none"
                    :aria-current="i === current ? 'step' : undefined">
                    <span class="flex w-16 flex-col items-center gap-1 text-center">
                        <span :class="['flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold transition',
                                       stageChecked(i)
                                           ? 'bg-emerald-500 text-white'
                                           : i === current
                                               ? 'bg-ns-navy text-white ring-4 ring-ns-violet/15'
                                               : 'bg-ns-canvas text-slate-400 ring-1 ring-ns-mist']">
                            <Check v-if="stageChecked(i)" class="h-4 w-4" aria-hidden="true" /><template v-else>{{ i + 1 }}</template>
                        </span>
                        <span :class="['text-[11px] leading-tight', i <= current ? 'font-bold text-ns-ink' : 'text-slate-400']">{{ s.label }}</span>
                        <span v-if="stageDate(i)" class="text-[10px] leading-tight text-slate-500">{{ stageDate(i) }}</span>
                    </span>
                    <span v-if="i < stages.length - 1" class="mx-1 mt-3.5 h-0.5 flex-1 rounded-full"
                          :class="i < current ? 'bg-emerald-400' : 'bg-ns-mist'" aria-hidden="true"></span>
                </li>
            </ol>

            <!-- Closed folders have no tracker; say why in a line -->
            <p v-else-if="doc.remarks" class="mx-4 mb-4 line-clamp-2 rounded-xl bg-ns-canvas p-3 text-sm text-slate-700 ring-1 ring-ns-mist">
                <strong>Staff remarks:</strong> {{ doc.remarks }}
            </p>

            <!-- Quick actions on the front -->
            <div v-if="attention || canDownload" class="flex flex-wrap items-center gap-2 px-4 pb-4">
                <button v-if="attention" type="button" @click="open = true"
                        class="inline-flex items-center gap-1.5 rounded-full bg-ns-coral px-3.5 py-1.5 text-xs font-bold text-white shadow-sm transition hover:brightness-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-coral focus-visible:ring-offset-2">
                    <AlertTriangle class="h-3.5 w-3.5" aria-hidden="true" /> Needs your action
                </button>
                <a v-if="canDownload" :href="route('documents.pdf', doc.id)" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                    <Download class="h-3.5 w-3.5" aria-hidden="true" /> {{ doc.is_business_permit ? 'Download PDF permit' : 'Download PDF certificate' }}
                </a>
            </div>

            <!-- Inside the folder -->
            <div v-if="open" :id="panelId" :class="['space-y-3.5 border-t bg-ns-canvas/60 px-4 pb-4 pt-4', tone.rule]">
                <p v-if="statusText" class="flex items-start gap-2 rounded-xl bg-white p-3 text-sm text-ns-ink ring-1 ring-ns-mist">
                    <XCircle v-if="doc.status === 'rejected'" class="mt-0.5 h-4 w-4 shrink-0 text-red-600" aria-hidden="true" />
                    {{ statusText }}
                </p>
                <p v-if="doc.remarks && showTracker" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    <strong>Staff remarks:</strong> {{ doc.remarks }}
                </p>
                <p v-if="doc.updated_at" class="text-xs text-slate-500">Last update {{ fmtDate(doc.updated_at) }}</p>

                <!-- Parallel Departmental Endorsements (eBPLS) -->
                <section v-if="doc.endorsements?.length" aria-label="Departmental endorsements">
                    <h4 class="mb-2 flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wide text-ns-navy">
                        <span class="flex items-center gap-1.5"><Building2 class="h-3.5 w-3.5 text-ns-violet" aria-hidden="true" /> Departmental clearances</span>
                        <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold normal-case tracking-normal text-slate-600 ring-1 ring-ns-mist">
                            {{ doc.endorsements.filter((e) => e.status === 'cleared').length }} of {{ doc.endorsements.length }} cleared
                        </span>
                    </h4>
                    <ul class="grid gap-2 sm:grid-cols-2">
                        <li v-for="e in doc.endorsements" :key="e.department" class="rounded-xl border border-ns-mist bg-white p-3 shadow-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-ns-ink">{{ officeLabel(e.department) }}</span>
                                <span :class="['rounded-full px-2 py-0.5 text-[11px] font-bold capitalize', ENDORSEMENT_TONE[e.status] ?? 'bg-slate-100 text-slate-700']">
                                    {{ e.status }}
                                </span>
                            </div>
                            <p v-if="e.remarks" class="mt-1.5 text-xs text-red-700">{{ e.remarks }}</p>
                        </li>
                    </ul>
                </section>

                <!-- Papers: what was asked for, and where each one stands -->
                <section v-if="items.length" aria-label="Papers in this folder">
                    <h4 class="mb-2 flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wide text-ns-navy">
                        <span class="flex items-center gap-1.5"><Paperclip class="h-3.5 w-3.5 text-ns-violet" aria-hidden="true" /> Papers in this folder</span>
                        <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold normal-case tracking-normal text-slate-600 ring-1 ring-ns-mist">
                            {{ papersDone }} of {{ items.length }} verified
                        </span>
                    </h4>
                    <ul class="space-y-2">
                        <li v-for="{ req, att } in items" :key="req.id" class="rounded-xl border border-ns-mist bg-white p-3.5 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-ns-ink">{{ req.name }}</p>
                                    <p v-if="att?.linked" class="mt-0.5 flex items-center gap-1 truncate text-xs text-slate-600">
                                        <Link2 class="h-3 w-3 shrink-0" aria-hidden="true" /> Linked {{ att.linked.tracking_number }}
                                        <span v-if="att.linked.valid" class="font-semibold text-emerald-700">· system-verified</span>
                                    </p>
                                    <p v-else-if="att" class="mt-0.5 truncate text-xs text-slate-500">{{ att.original_name }}</p>
                                </div>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold capitalize"
                                      :class="att ? (att.linked && !att.linked.valid ? 'bg-red-100 text-red-900' : attachmentStyle[att.review_status]) : 'bg-slate-100 text-slate-600'">
                                    {{ att ? (att.linked && !att.linked.valid ? 'no longer valid' : att.review_status) : 'not provided' }}
                                </span>
                            </div>

                            <p v-if="att?.review_status === 'rejected' && att.reviewer_remarks" class="mt-2 rounded-xl bg-red-50 p-2.5 text-sm text-red-800">
                                <strong>Why:</strong> {{ att.reviewer_remarks }}
                            </p>
                            <p v-if="att?.linked && !att.linked.valid" class="mt-2 rounded-xl bg-red-50 p-2.5 text-sm text-red-800">
                                The linked {{ req.satisfied_by_type }} was revoked or is too old. Link a current one or upload a copy.
                            </p>

                            <!-- Provide or replace this paper -->
                            <div v-if="needsInput(att)" class="mt-2.5 space-y-2">
                                <template v-if="isIssued(req)">
                                    <button v-for="d in linkable[req.id] ?? []" :key="d.id" type="button"
                                            :disabled="uploading === req.id" @click="linkItem(req, d.id)"
                                            class="flex w-full items-center gap-2 rounded-xl border border-ns-mist bg-ns-canvas px-3 py-2 text-left text-sm transition hover:border-ns-violet/40 hover:bg-ns-mist/50">
                                        <BadgeCheck class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                                        <span class="min-w-0 truncate font-medium text-ns-ink">Link my approved {{ d.document_type }}
                                            <span class="font-mono text-xs text-slate-500">{{ d.tracking_number }}</span></span>
                                    </button>
                                    <button v-if="!(linkable[req.id] ?? []).length && !inProgress[req.id]" type="button"
                                            @click="emit('request-first', doc.document_type, req.satisfied_by_type)"
                                            class="inline-flex items-center gap-2 rounded-xl bg-ns-coral px-3.5 py-2 text-xs font-bold text-white shadow-sm hover:brightness-95">
                                        <Send class="h-3.5 w-3.5" aria-hidden="true" /> Request your {{ req.satisfied_by_type }} first
                                    </button>
                                    <p v-else-if="!(linkable[req.id] ?? []).length" class="text-xs font-medium text-sky-900">
                                        Your {{ req.satisfied_by_type }} is still being processed. Come back once it is approved.
                                    </p>
                                </template>

                                <CameraCapture v-if="isCamera(req)" :allow-fallback="req.allow_upload_fallback"
                                               :busy="uploading === req.id" @captured="uploadFile(req, $event)" />

                                <label v-else-if="!isIssued(req) || req.allow_upload_fallback"
                                       class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-mist px-3.5 py-2 text-xs font-bold text-ns-navy transition hover:bg-ns-violet/15">
                                    <Upload class="h-4 w-4" aria-hidden="true" />
                                    {{ uploading === req.id ? 'Uploading…' : att ? 'Upload a new file' : 'Upload file' }}
                                    <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" :aria-label="`${att ? 'Upload a new file for' : 'Upload'} ${req.name}`"
                                           :disabled="uploading === req.id" @change="uploadItem(req, $event)" />
                                </label>
                            </div>
                            <p v-if="uploadError[req.id]" role="alert" class="mt-1.5 text-xs font-semibold text-red-700">{{ uploadError[req.id] }}</p>
                        </li>
                    </ul>
                </section>

                <!-- Fee, assessed when staff approved the request -->
                <div v-if="doc.status === 'approved' && Number(doc.fee_total) > 0" class="rounded-xl border border-ns-mist bg-white p-4 shadow-sm">
                    <p class="font-extrabold text-ns-ink">Amount due at the counter: <span class="tabular-nums">{{ peso(doc.fee_total) }}</span></p>
                    <ul v-if="doc.fee_breakdown?.lines?.length" class="mt-2 space-y-1 text-sm text-slate-700">
                        <li v-for="l in doc.fee_breakdown.lines" :key="l.label" class="flex justify-between gap-3">
                            <span>{{ l.label }}</span><span class="tabular-nums">{{ peso(l.amount) }}</span>
                        </li>
                    </ul>
                    <p class="mt-2 text-xs text-slate-500">Pay at the counter, or online below. The clerk will check these details against your QR code and tracking number.</p>
                    <button type="button" :disabled="paying" @click="payOnline"
                            class="mt-3 inline-flex items-center gap-2 rounded-xl bg-ns-navy px-4 py-2 text-sm font-bold text-white transition hover:opacity-95 disabled:opacity-50">
                        <CreditCard class="h-4 w-4" aria-hidden="true" /> {{ paying ? 'Opening checkout…' : 'Pay online' }}
                    </button>
                    <p v-if="convenienceFee > 0" class="mt-1.5 text-xs text-slate-500">Online payments add a {{ peso(convenienceFee) }} convenience fee. Your document is released as soon as the payment goes through.</p>
                </div>

                <!-- Verification QR -->
                <div v-if="['approved', 'released'].includes(doc.status) && doc.verify_url" class="flex flex-wrap items-center gap-4 rounded-xl border border-ns-mist bg-white p-4 shadow-sm">
                    <img :src="route('documents.qr', doc.id)" alt="Verification QR code" loading="lazy" class="h-28 w-28 rounded-xl bg-white p-1.5 ring-1 ring-ns-mist" />
                    <div class="min-w-0 flex-1 text-sm text-slate-700">
                        <p class="flex items-center gap-1.5 font-bold text-ns-ink"><QrCode class="h-4 w-4 text-ns-violet" aria-hidden="true" /> Your verification QR</p>
                        <p class="mt-1 text-xs leading-relaxed sm:text-sm">{{ doc.status === 'released' ? 'Valid. Let others scan this to confirm your document is genuine.' : 'Show this at the counter. It becomes valid once the document is released.' }}</p>
                        <p v-if="doc.status === 'approved'" class="mt-2 text-xs font-semibold text-ns-ink sm:text-sm">Bring: {{ bringFor(doc.document_type).join(' · ') }}</p>
                        <a :href="doc.verify_url" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-bold text-ns-violet underline sm:text-sm">Open verification page</a>
                    </div>
                </div>

                <!-- Claimed -->
                <div v-if="doc.status === 'released'" class="rounded-xl border border-emerald-200 bg-white p-4 text-sm text-slate-700 shadow-sm">
                    <p class="flex items-center gap-1.5 font-bold text-emerald-800"><BadgeCheck class="h-4 w-4" aria-hidden="true" /> Issued</p>
                    <p class="mt-1 text-xs leading-relaxed sm:text-sm">
                        Released on {{ fmtDate(doc.released_at) }}<span v-if="doc.official_receipt_no"> · OR no. {{ doc.official_receipt_no }}</span>.
                        You can use it as a requirement for other requests.
                    </p>
                    <a v-if="canDownload" :href="route('documents.pdf', doc.id)" target="_blank" rel="noopener"
                       class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-emerald-700 sm:text-sm">
                        <Download class="h-4 w-4" aria-hidden="true" /> {{ doc.is_business_permit ? 'Download PDF permit' : 'Download PDF certificate' }}
                    </a>
                </div>
            </div>
        </div>
    </article>
</template>
