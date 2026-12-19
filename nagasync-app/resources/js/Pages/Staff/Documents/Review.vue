<script setup>
/**
 * File review: Pages/Staff/Documents/Review.vue  (route: staff.documents.review)
 * Automatically displays the exact personal information required for this specific
 * document process alongside the resident's verified profile and uploaded Valid ID.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ResidentVerificationCard from '@/Components/ResidentVerificationCard.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { officeLabel } from '@/utils/offices';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Building2, Check, CheckCircle2, ExternalLink, FileText, ShieldCheck, UserCheck, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import FeeAssessmentCard from './FeeAssessmentCard.vue';

const props = defineProps({
    request: Object,
    resident: { type: Object, default: null },
    required_personal_info: { type: Array, default: () => [] },
    items: Array,
    endorsements: { type: Array, default: () => [] },
    endorsements_complete: { type: Boolean, default: true },
    can_manage_request: { type: Boolean, default: true },
    can_approve: Boolean,
    needs_fee: { type: Boolean, default: false },
    missing: { type: Array, default: () => [] },
});

const page = usePage();

// ---- Reading the request ----------------------------------------------------------------------
const STATUS_LABEL = {
    pending: 'Received', processing: 'Being reviewed', needs_resubmission: 'Sent back to resident',
    approved: 'Approved', released: 'Issued', rejected: 'Not approved', revoked: 'Revoked',
};
const STATUS_TONE = {
    pending: 'bg-amber-100 text-amber-900', processing: 'bg-sky-100 text-sky-900', needs_resubmission: 'bg-orange-100 text-orange-900',
    approved: 'bg-emerald-100 text-emerald-900', released: 'bg-emerald-100 text-emerald-900',
    rejected: 'bg-red-100 text-red-800', revoked: 'bg-slate-200 text-slate-800',
};
const statusLabel = (s) => STATUS_LABEL[s] ?? String(s ?? '').replace(/_/g, ' ');

const infoRows = computed(() => {
    if (props.required_personal_info?.length) {
        return props.required_personal_info;
    }
    return Object.entries(props.request.personal_info ?? {}).map(([k, v]) => ({
        key: k,
        label: k.replace(/_/g, ' '),
        display_value: v,
        source: 'request',
        required: true,
        matches_profile: null,
    }));
});
const peso = (n) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(n ?? 0));

const OPEN = ['pending', 'processing', 'needs_resubmission'];
const isOpen = computed(() => OPEN.includes(props.request.status));

// ---- Per-item state ---------------------------------------------------------------------------
const fileUrl = (a) => route('attachments.show', a.id);
const isImage = (a) => a.mime_type?.startsWith('image/');
const isPdf = (a) => a.mime_type === 'application/pdf';
const systemVerified = (a) => !!a?.linked?.valid || !!a?.from_profile;
const linkBroken = (a) => !!a?.linked && !a.linked.valid;

const itemState = (item) => {
    const a = item.attachment;
    if (!a) return { text: 'Not uploaded', tone: 'bg-slate-100 text-slate-700' };
    if (linkBroken(a)) return { text: 'No longer valid', tone: 'bg-red-100 text-red-800' };
    if (systemVerified(a) || a.review_status === 'verified') return { text: 'Verified', tone: 'bg-emerald-100 text-emerald-900' };
    if (a.review_status === 'rejected') return { text: 'Rejected', tone: 'bg-red-100 text-red-800' };
    return { text: 'Waiting for review', tone: 'bg-amber-100 text-amber-900' };
};

const required = computed(() => props.items.filter((i) => i.is_required));
const verifiedCount = computed(() => required.value.filter((i) => itemState(i).text === 'Verified').length);

// ---- Verify ------------------------------------------------------------------------------------
const verifying = ref(null);
function verify(a) {
    router.post(route('staff.attachments.verify', a.id), {}, {
        preserveScroll: true,
        onStart: () => (verifying.value = a.id),
        onFinish: () => (verifying.value = null),
    });
}

// ---- Reject (asks for a reason the resident will read) ---------------------------------------
const rejecting = ref(null);
const reject = useForm({ remarks: '' });
const reasonChips = ['Blurry or unreadable', 'Wrong document', 'Name does not match', 'Expired or too old'];

function startReject(item) {
    reject.reset();
    reject.clearErrors();
    rejecting.value = { item, attachment: item.attachment };
}
function confirmReject() {
    if (!rejecting.value || !reject.remarks.trim()) return;
    reject.post(route('staff.attachments.reject', rejecting.value.attachment.id), {
        preserveScroll: true,
        onSuccess: () => (rejecting.value = null),
    });
}

// ---- Approve ----------------------------------------------------------------------------------
const approving = ref(false);
const askApprove = ref(false);
function approve() {
    router.patch(route('staff.documents.update', props.request.id), { status: 'approved' }, {
        preserveScroll: true,
        onStart: () => (approving.value = true),
        onFinish: () => { approving.value = false; askApprove.value = false; },
    });
}
const approveMessage = computed(() => (props.request.fee_total != null && Number(props.request.fee_total) > 0
    ? `${props.request.document_type} for ${props.request.citizen}. The resident will pay ${peso(props.request.fee_total)} at the counter before it is issued.`
    : `${props.request.document_type} for ${props.request.citizen}. It is free, so it becomes valid right away.`));

// ---- Departmental endorsements (eBPLS parallel sign-off) --------------------------------------
const endorsementBusy = ref(null);
const flaggingEndorsement = ref(null);
const flagForm = useForm({ status: 'flagged', remarks: '' });
const ENDORSEMENT_TONE = {
    pending: 'bg-amber-100 text-amber-900',
    cleared: 'bg-emerald-100 text-emerald-900',
    flagged: 'bg-red-100 text-red-800',
};
const clearEndorsement = (e) => {
    router.patch(route('staff.endorsements.update', e.id), { status: 'cleared' }, {
        preserveScroll: true,
        onStart: () => (endorsementBusy.value = e.id),
        onFinish: () => (endorsementBusy.value = null),
    });
};
const startFlagEndorsement = (e) => {
    flagForm.reset();
    flagForm.clearErrors();
    flaggingEndorsement.value = e;
};
const confirmFlagEndorsement = () => {
    if (!flaggingEndorsement.value || !flagForm.remarks.trim()) return;
    flagForm.patch(route('staff.endorsements.update', flaggingEndorsement.value.id), {
        preserveScroll: true,
        onSuccess: () => (flaggingEndorsement.value = null),
    });
};

// What is blocking approval, in one sentence
const banner = computed(() => {
    if (props.can_approve) return { tone: 'ok', text: `All required items and clearances are verified${props.request.fee_total != null ? ` and the fee is set (${peso(props.request.fee_total)})` : ''}. This request can be approved.` };
    if (props.missing.length) return { tone: 'wait', text: `Still to verify: ${props.missing.join(', ')}.` };
    if (!props.endorsements_complete) return { tone: 'wait', text: 'Waiting for all 4 departmental endorsements (Zoning, City Health, Engineering, BFP) to clear.' };
    if (props.needs_fee) return { tone: 'wait', text: 'Requirements are verified. Enter the declared amount in the fee box below before approving.' };
    if (!props.can_manage_request) return { tone: 'wait', text: 'Departmental view: review and clear your office endorsement below.' };
    return { tone: 'wait', text: `This request is ${statusLabel(props.request.status).toLowerCase()} and cannot be approved right now.` };
});
</script>

<template>
    <Head title="Review requirements" />
    <AuthenticatedLayout>
        <template #header>Review requirements</template>

        <div class="mx-auto max-w-3xl space-y-5">
            <Link :href="route('staff.documents.index')"
                  class="inline-flex items-center gap-1.5 rounded-lg text-sm font-semibold text-ns-violet hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Back to requests
            </Link>

            <!-- Who and what -->
            <header class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                            {{ request.level === 'city' ? 'City Hall request' : 'Barangay request' }}<template v-if="request.office"> · {{ officeLabel(request.office, '') }}</template>
                        </p>
                        <h1 class="mt-0.5 text-xl font-extrabold text-ns-ink">{{ request.document_type }}</h1>
                        <p class="mt-1 text-sm text-slate-600">
                            <span class="font-mono">{{ request.tracking_number }}</span> · {{ request.citizen }}<template v-if="request.barangay"> · {{ request.barangay }}</template>
                        </p>
                        <p v-if="request.purpose" class="text-sm text-slate-600">For: {{ request.purpose }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="resident?.verified" class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-800 ring-1 ring-emerald-200">
                            <BadgeCheck class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" /> Verified Resident
                        </span>
                        <span :class="['shrink-0 rounded-full px-3 py-1 text-xs font-bold', STATUS_TONE[request.status] ?? 'bg-slate-100 text-slate-800']">
                            {{ statusLabel(request.status) }}
                        </span>
                    </div>
                </div>

                <!-- Required Personal Info automatically displayed for this specific process -->
                <div v-if="infoRows.length" class="mt-4 rounded-2xl border border-indigo-200/70 bg-indigo-50/45 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-wider text-ns-navy">
                            <UserCheck class="h-4 w-4 text-ns-violet" aria-hidden="true" />
                            Required Information for {{ request.document_type }}
                        </h2>
                        <span v-if="resident?.verified_at" class="text-[11px] font-semibold text-emerald-700">
                            Profile verified {{ resident.verified_at }}
                        </span>
                    </div>

                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <div v-for="row in infoRows" :key="row.key" class="rounded-xl bg-white px-3.5 py-2.5 ring-1 ring-black/5">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-xs font-medium text-slate-500">
                                    {{ row.label }}<span v-if="row.required" class="text-ns-coral"> *</span>
                                </dt>
                                <span v-if="row.matches_profile === true || row.source === 'profile'"
                                      class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                    Matches profile
                                </span>
                                <span v-else-if="row.matches_profile === false"
                                      class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                    Differs ({{ row.profile_value }})
                                </span>
                                <span v-else-if="row.source === 'missing'"
                                      class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800">
                                    Missing
                                </span>
                            </div>
                            <dd class="mt-0.5 font-bold text-ns-ink">{{ row.display_value || '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <!-- Resident ID & Verification Profile (expandable) -->
                <details v-if="resident" class="mt-3 rounded-2xl border border-ns-mist bg-ns-canvas/60 p-3.5">
                    <summary class="cursor-pointer text-xs font-bold text-ns-navy">
                        Registered Resident Profile &amp; Valid ID ({{ resident.has_valid_id ? (resident.valid_id_type || 'Valid ID on file') : 'No ID uploaded' }})
                    </summary>
                    <div class="mt-3">
                        <ResidentVerificationCard :resident="resident" compact />
                    </div>
                </details>
            </header>

            <!-- Can it be approved? -->
            <div :class="['flex items-start gap-3 rounded-2xl p-4 text-sm', banner.tone === 'ok' ? 'bg-emerald-50 text-emerald-900 ring-1 ring-emerald-200' : 'bg-amber-50 text-amber-900 ring-1 ring-amber-200']">
                <CheckCircle2 v-if="banner.tone === 'ok'" class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                <ShieldCheck v-else class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                <div>
                    <p class="font-semibold">{{ banner.text }}</p>
                    <p v-if="required.length" class="mt-0.5 text-xs opacity-80">{{ verifiedCount }} of {{ required.length }} required items verified</p>
                </div>
            </div>

            <p v-if="page.props.errors?.status" role="alert" class="rounded-2xl bg-red-50 p-4 text-sm font-semibold text-red-700 ring-1 ring-red-200">
                {{ page.props.errors.status }}
            </p>

            <FeeAssessmentCard :doc="request" :can-manage="can_manage_request" />

            <!-- Parallel Departmental Endorsements (eBPLS) -->
            <section v-if="endorsements.length" aria-label="Departmental endorsements" class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="flex items-center gap-2 font-bold text-ns-ink">
                        <Building2 class="h-5 w-5 text-ns-violet" aria-hidden="true" /> Parallel Departmental Endorsements
                    </h2>
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold', endorsements_complete ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900']">
                        {{ endorsements.filter((e) => e.status === 'cleared').length }} of {{ endorsements.length }} cleared
                    </span>
                </div>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    <li v-for="e in endorsements" :key="e.id" class="flex flex-col justify-between gap-3 rounded-2xl border border-ns-mist bg-ns-canvas/60 p-4">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-sm font-bold text-ns-ink">{{ officeLabel(e.department) }}</p>
                                <span :class="['shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold capitalize', ENDORSEMENT_TONE[e.status] ?? 'bg-slate-100 text-slate-700']">
                                    {{ e.status }}
                                </span>
                            </div>
                            <p v-if="e.reviewed_by" class="mt-1 text-xs text-slate-500">
                                {{ e.reviewed_by }}<template v-if="e.reviewed_at"> · {{ e.reviewed_at }}</template>
                            </p>
                            <p v-if="e.remarks" class="mt-2 rounded-xl bg-red-50 p-2.5 text-xs text-red-800">{{ e.remarks }}</p>
                        </div>

                        <div v-if="e.can_act" class="flex flex-wrap gap-2">
                            <button v-if="e.status !== 'cleared'" type="button" :disabled="endorsementBusy === e.id" @click="clearEndorsement(e)"
                                    class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                                <Check class="h-3.5 w-3.5" aria-hidden="true" /> Clear
                            </button>
                            <button v-if="e.status !== 'flagged'" type="button" :disabled="endorsementBusy === e.id" @click="startFlagEndorsement(e)"
                                    class="inline-flex items-center gap-1 rounded-xl bg-white px-3 py-1.5 text-xs font-semibold text-red-600 ring-1 ring-red-300 hover:bg-red-50">
                                <X class="h-3.5 w-3.5" aria-hidden="true" /> Flag
                            </button>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Requirements -->
            <section aria-label="Requirements">
                <h2 class="mb-3 font-bold text-ns-ink">Requirements</h2>
                <ul class="space-y-3">
                    <li v-for="item in items" :key="item.requirement_id" class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-ns-ink">
                                    {{ item.name }}
                                    <span v-if="!item.is_required" class="text-xs font-normal text-slate-500">(optional)</span>
                                </p>
                                <p v-if="item.description" class="text-xs text-slate-500">{{ item.description }}</p>
                            </div>
                            <span :class="['shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold', itemState(item).tone]">{{ itemState(item).text }}</span>
                        </div>

                        <template v-if="item.attachment">
                            <!-- A NagaSync document the resident linked -->
                            <div v-if="item.attachment.linked" class="mt-3 rounded-2xl bg-ns-canvas p-4 text-sm">
                                <p class="flex flex-wrap items-center gap-x-2 font-semibold text-ns-ink">
                                    <FileText class="h-4 w-4 text-slate-500" aria-hidden="true" />
                                    {{ item.attachment.linked.document_type }}
                                    <span class="font-mono text-xs font-normal text-slate-500">{{ item.attachment.linked.tracking_number }}</span>
                                </p>
                                <p v-if="item.attachment.linked.valid" class="mt-1 text-xs font-semibold text-emerald-700">
                                    Verified by the system: issued through NagaSync, approved and still within its validity period.
                                </p>
                                <p v-else class="mt-1 text-xs font-semibold text-red-700">
                                    This linked document is {{ item.attachment.linked.status }} or too old. The resident must link a current one or upload a copy.
                                </p>
                                <a v-if="item.attachment.linked.verify_url" :href="item.attachment.linked.verify_url" target="_blank" rel="noopener"
                                   class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-ns-violet hover:underline">
                                    Open the QR verification page <ExternalLink class="h-3 w-3" aria-hidden="true" />
                                </a>
                            </div>

                            <!-- An uploaded file (or auto-attached from verified profile) -->
                            <div v-else class="mt-3">
                                <p v-if="item.attachment.from_profile" class="mb-2 inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                    <BadgeCheck class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                                    Auto-verified from the resident's registration profile
                                </p>
                                <img v-if="isImage(item.attachment)" :src="fileUrl(item.attachment)" :alt="item.name"
                                     class="max-h-96 w-full rounded-2xl border border-ns-mist bg-ns-canvas object-contain" />
                                <iframe v-else-if="isPdf(item.attachment)" :src="fileUrl(item.attachment)" :title="item.name"
                                        class="h-96 w-full rounded-2xl border border-ns-mist"></iframe>
                                <a :href="fileUrl(item.attachment)" target="_blank" rel="noopener"
                                   class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-ns-violet hover:underline">
                                    Open {{ item.attachment.original_name }} in a new tab <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                                </a>
                            </div>

                            <p v-if="item.attachment.remarks" class="mt-3 rounded-xl bg-red-50 p-3 text-xs text-red-800">
                                <span class="font-bold">Rejected:</span> {{ item.attachment.remarks }}
                            </p>

                            <div v-if="isOpen && can_manage_request && !systemVerified(item.attachment)" class="mt-4 flex flex-wrap items-center gap-2">
                                <button v-if="item.attachment.review_status !== 'verified' && !item.attachment.linked" type="button"
                                        :disabled="verifying === item.attachment.id" @click="verify(item.attachment)"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-50">
                                    <Check class="h-4 w-4" aria-hidden="true" /> Verify
                                </button>
                                <button v-if="item.attachment.review_status !== 'rejected'" type="button" @click="startReject(item)"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-300 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400">
                                    <X class="h-4 w-4" aria-hidden="true" /> Reject
                                </button>
                            </div>
                        </template>
                    </li>
                </ul>
                <p v-if="!items.length" class="rounded-2xl bg-white p-5 text-sm text-slate-500 ring-1 ring-black/5">This document has no requirements to review.</p>
            </section>

            <div v-if="can_approve" class="flex justify-end border-t border-ns-mist pt-5">
                <button type="button" :disabled="approving" @click="askApprove = true"
                        class="rounded-xl bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-50">
                    Approve request
                </button>
            </div>
        </div>

        <!-- Reject: the reason is shown to the resident -->
        <ConfirmDialog :open="!!rejecting" :title="rejecting ? `Reject ${rejecting.item.name}?` : ''"
                       message="The resident will see your reason and can upload a new file."
                       confirm-label="Yes, reject" tone="danger" :busy="reject.processing" :disabled="!reject.remarks.trim()" focus-field
                       @confirm="confirmReject" @cancel="rejecting = null">
            <label class="text-sm font-bold text-ns-ink" for="reject-reason">Reason (shown to the resident)</label>
            <div class="mt-2 flex flex-wrap gap-2">
                <button v-for="c in reasonChips" :key="c" type="button" @click="reject.remarks = c"
                        class="rounded-full bg-ns-violet/15 px-3 py-1 text-xs font-semibold text-ns-navy transition hover:bg-ns-violet/25">{{ c }}</button>
            </div>
            <textarea id="reject-reason" v-model="reject.remarks" rows="3" placeholder="e.g. The photo is blurry, please retake it."
                      class="mt-2 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
            <p v-if="reject.errors.remarks" role="alert" class="mt-1 text-xs text-red-600">{{ reject.errors.remarks }}</p>
        </ConfirmDialog>

        <!-- Approve -->
        <ConfirmDialog :open="askApprove" title="Approve this request?" :message="approveMessage"
                       confirm-label="Yes, approve" :busy="approving" @confirm="approve" @cancel="askApprove = false" />

        <!-- Flag departmental endorsement -->
        <ConfirmDialog :open="!!flaggingEndorsement"
                       :title="flaggingEndorsement ? `Flag ${officeLabel(flaggingEndorsement.department)} endorsement?` : ''"
                       message="This sends the business permit application back to the owner with your remarks."
                       confirm-label="Yes, flag" tone="danger" :busy="flagForm.processing" :disabled="!flagForm.remarks.trim()" focus-field
                       @confirm="confirmFlagEndorsement" @cancel="flaggingEndorsement = null">
            <label class="text-sm font-bold text-ns-ink" for="flag-reason">Reason (shown to applicant and BPLO)</label>
            <textarea id="flag-reason" v-model="flagForm.remarks" rows="3" placeholder="e.g. Missing fire safety inspection certificate or zoning setback issue."
                      class="mt-2 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet"></textarea>
            <p v-if="flagForm.errors.remarks" role="alert" class="mt-1 text-xs text-red-600">{{ flagForm.errors.remarks }}</p>
        </ConfirmDialog>
    </AuthenticatedLayout>
</template>
