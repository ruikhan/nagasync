<script setup>
/**
 * Fee box on the file review page (Pages/Staff/Documents/FeeAssessmentCard.vue).
 * `doc` is the request as the review page already has it. It needs:
 * id, document_type, level, status, fee_total, fee_breakdown
 */
import { useForm } from '@inertiajs/vue3';
import { Calculator } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    doc: { type: Object, required: true },
    canManage: { type: Boolean, default: true },
});

// Every other type has its fee frozen at submission: staff only enter what the resident declares
const NEEDS_DECLARED = ['Business Permit (New)', 'Business Permit (Renewal)', 'Community Tax Certificate'];
const ACCEPTS_CLEARANCE = ['Business Permit (New)', 'Business Permit (Renewal)'];
const needsDeclared = computed(() => NEEDS_DECLARED.includes(props.doc.document_type));
const acceptsClearance = computed(() => ACCEPTS_CLEARANCE.includes(props.doc.document_type));

const form = useForm({
    declared_amount: props.doc.fee_breakdown?.inputs?.declared_amount ?? props.doc.personal_info?.declared_capital ?? '',
    barangay_clearance_fee: props.doc.fee_breakdown?.inputs?.barangay_clearance_fee || '',
    adjustment: '',
    adjustment_reason: '',
});

const basisLabel = computed(() => ({
    'Business Permit (New)': 'Declared capital (₱)',
    'Business Permit (Renewal)': 'Gross sales last year (₱)',
    'Community Tax Certificate': 'Annual income (₱)',
}[props.doc.document_type] ?? 'Declared amount (₱)'));

const editable = computed(() => ['pending', 'processing', 'needs_resubmission'].includes(props.doc.status));
const peso = (n) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(n ?? 0));

// An adjustment without its reason would be rejected by the server, so do not offer the button yet
const adjustmentIncomplete = computed(() => form.adjustment !== '' && form.adjustment !== null && !String(form.adjustment_reason).trim());
const cannotSubmit = computed(() => form.processing
    || (needsDeclared.value ? form.declared_amount === '' : !form.adjustment)
    || adjustmentIncomplete.value);

const submit = () => form.post(route('staff.documents.assess', props.doc.id), { preserveScroll: true });

const field = 'mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet';
</script>

<template>
    <section v-if="doc.level === 'city' || doc.fee_total != null" aria-label="Fee assessment"
             class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
        <h2 class="flex items-center gap-2 font-bold text-ns-ink">
            <Calculator class="h-5 w-5" aria-hidden="true" /> Fee assessment
        </h2>

        <div v-if="doc.fee_total != null" class="mt-3 rounded-2xl bg-emerald-50 p-4 text-sm text-emerald-900">
            <p class="font-bold">Assessed: {{ peso(doc.fee_total) }}</p>
            <ul v-if="doc.fee_breakdown?.lines?.length" class="mt-2 space-y-1">
                <li v-for="l in doc.fee_breakdown.lines" :key="l.label" class="flex justify-between gap-3">
                    <span>{{ l.label }}</span><span class="tabular-nums">{{ peso(l.amount) }}</span>
                </li>
            </ul>
        </div>
        <p v-else class="mt-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900">
            Not assessed yet. A document cannot be approved until its fee is set.
        </p>

        <p v-if="!needsDeclared && doc.fee_total != null" class="mt-3 text-xs text-slate-500">
            This fee was set from the schedule when the request was submitted.<template v-if="editable"> Use an adjustment below only with a reason.</template>
        </p>

        <form v-if="editable && canManage" class="mt-4 space-y-4" @submit.prevent="submit">
            <div v-if="needsDeclared">
                <label for="fee-declared" class="text-sm font-semibold text-ns-ink">{{ basisLabel }}</label>
                <input id="fee-declared" v-model="form.declared_amount" type="number" min="0" step="0.01" inputmode="decimal" :class="field" />
                <p v-if="form.errors.declared_amount" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.declared_amount }}</p>
            </div>

            <div v-if="acceptsClearance">
                <label for="fee-clearance" class="text-sm font-semibold text-ns-ink">Barangay business clearance fee (₱, collected with the permit)</label>
                <input id="fee-clearance" v-model="form.barangay_clearance_fee" type="number" min="0" step="0.01" inputmode="decimal" :class="field" />
                <p v-if="form.errors.barangay_clearance_fee" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.barangay_clearance_fee }}</p>
            </div>

            <details class="text-sm">
                <summary class="cursor-pointer rounded-lg font-semibold text-ns-violet focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">Add an adjustment (optional)</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="fee-adjust" class="sr-only">Adjustment amount (negative for a discount)</label>
                        <input id="fee-adjust" v-model="form.adjustment" type="number" step="0.01" inputmode="decimal"
                               placeholder="Amount (negative for a discount)" :class="field" />
                    </div>
                    <div>
                        <label for="fee-reason" class="sr-only">Reason for the adjustment</label>
                        <input id="fee-reason" v-model="form.adjustment_reason" placeholder="Reason (required)" :class="field" />
                    </div>
                </div>
                <p v-if="adjustmentIncomplete" class="mt-1 text-xs text-amber-700">Add a reason to apply this adjustment.</p>
                <p v-if="form.errors.adjustment" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.adjustment }}</p>
                <p v-if="form.errors.adjustment_reason" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.adjustment_reason }}</p>
            </details>

            <button :disabled="cannotSubmit"
                    class="rounded-xl bg-ns-violet px-5 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 disabled:opacity-40">
                {{ form.processing ? 'Saving…' : !needsDeclared ? 'Apply adjustment' : doc.fee_total != null ? 'Reassess fee' : 'Assess fee' }}
            </button>
        </form>
    </section>
</template>