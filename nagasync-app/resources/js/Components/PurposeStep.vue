<script setup>
/**
 * "What is it for?" + personal details step of a document request.
 * When fields are already available from the citizen's verified registration profile,
 * they appear as a compact verified summary instead of forcing manual re-entry.
 */
import { BadgeCheck, Pencil } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    purposes: { type: Array, default: () => [] },
    fields: { type: Array, default: () => [] },
    prefilledKeys: { type: Array, default: () => [] },
    verifiedProfile: { type: Boolean, default: false },
    errors: { type: Object, default: () => ({}) },
});

const purposeKey = defineModel('purposeKey', { default: null });
const info = defineModel('info', { default: () => ({}) });

const editingSaved = ref(false);
watch(() => props.fields, () => { editingSaved.value = false; });

const prefilledSet = computed(() => new Set(props.prefilledKeys ?? []));
const savedFields = computed(() => props.fields.filter((f) => prefilledSet.value.has(f.key) && String(info.value?.[f.key] ?? '').trim() !== ''));
const manualFields = computed(() => (editingSaved.value
    ? props.fields
    : props.fields.filter((f) => !prefilledSet.value.has(f.key) || String(info.value?.[f.key] ?? '').trim() === '')));

const peso = (n) => (n > 0 ? '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2 }) : 'Free');
const setField = (key, value) => (info.value = { ...info.value, [key]: value });

function formatDisplay(f, val) {
    if (val === null || val === undefined || val === '') return '—';
    if (f.type === 'date') {
        const d = new Date(`${val}T00:00:00`);
        return Number.isNaN(d.getTime()) ? val : d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
    }
    if (f.key === 'monthly_income' || f.key === 'declared_capital') {
        return '₱' + Number(val).toLocaleString('en-PH', { minimumFractionDigits: 2 });
    }
    if (f.key === 'years_of_residency') {
        return `${val} ${Number(val) === 1 ? 'year' : 'years'}`;
    }
    return String(val);
}

const box = 'mt-1.5 block min-h-[2.75rem] w-full rounded-xl border border-slate-200/90 bg-slate-50/75 px-3.5 py-2 text-sm font-medium text-ns-ink placeholder:text-slate-400 transition focus:border-ns-violet focus:bg-white focus:outline-none focus:ring-2 focus:ring-ns-violet/20';
</script>

<template>
    <div class="space-y-5">
        <fieldset v-if="purposes.length">
            <legend class="text-sm font-extrabold tracking-tight text-ns-ink">What is it for?</legend>
            <p class="mt-0.5 text-xs text-slate-500">Tap one purpose option to see the applicable fee and submit.</p>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                <label v-for="p in purposes" :key="p.key"
                       :class="['flex cursor-pointer items-center justify-between gap-3 rounded-2xl border p-3.5 text-sm transition duration-150 active:scale-[0.99]',
                                purposeKey === p.key
                                    ? 'border-ns-violet bg-indigo-50/40 shadow-[0_4px_14px_-6px_rgba(91,75,219,0.28)] ring-2 ring-ns-violet/20'
                                    : 'border-slate-200/85 bg-slate-50/60 hover:border-ns-violet/40 hover:bg-white']">
                    <span class="flex min-w-0 items-center gap-2.5">
                        <input v-model="purposeKey" type="radio" :value="p.key" class="h-4 w-4 text-ns-violet focus:ring-ns-violet" />
                        <span class="truncate font-bold text-ns-ink">{{ p.label }}</span>
                    </span>
                    <span :class="['shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums', p.fee > 0 ? 'bg-indigo-100/80 text-ns-navy' : 'bg-emerald-100 text-emerald-800']">
                        {{ peso(p.fee) }}
                    </span>
                </label>
            </div>
            <p v-if="errors.purpose_key" class="mt-1.5 text-xs font-semibold text-ns-coral">{{ errors.purpose_key }}</p>
        </fieldset>

        <!-- Auto-filled Verified Profile Summary -->
        <div v-if="savedFields.length && !editingSaved" class="rounded-2xl border border-emerald-200/90 bg-emerald-50/60 p-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-900">
                    <BadgeCheck class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                    {{ verifiedProfile ? 'Auto-filled from your verified profile' : 'Pre-filled from your profile' }}
                </span>
                <button type="button" @click="editingSaved = true"
                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-bold text-emerald-800 transition hover:bg-emerald-100">
                    <Pencil class="h-3 w-3" aria-hidden="true" /> Edit details
                </button>
            </div>
            <dl class="mt-2.5 grid gap-x-4 gap-y-1.5 text-xs sm:grid-cols-2">
                <div v-for="f in savedFields" :key="f.key" class="flex justify-between gap-2 sm:block">
                    <dt class="text-emerald-800/80">{{ f.label }}</dt>
                    <dd class="font-bold text-ns-ink">{{ formatDisplay(f, info[f.key]) }}</dd>
                </div>
            </dl>
        </div>

        <!-- Any missing details (or all fields if user clicked "Edit details") -->
        <div v-if="manualFields.length" class="space-y-3 border-t border-slate-100 pt-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-extrabold tracking-tight text-ns-ink">
                        {{ savedFields.length && !editingSaved ? 'Additional details needed' : 'Your details' }}
                    </h3>
                    <p class="mt-0.5 text-xs text-slate-500">Printed directly on your certificate. Staff verify these against your profile.</p>
                </div>
                <button v-if="editingSaved && savedFields.length" type="button" @click="editingSaved = false"
                        class="text-xs font-bold text-ns-violet hover:underline">
                    Done editing
                </button>
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div v-for="f in manualFields" :key="f.key" :class="f.type === 'text' && manualFields.length % 2 === 1 && f === manualFields[manualFields.length - 1] ? 'sm:col-span-2' : ''">
                    <label :for="'pi-' + f.key" class="block text-xs font-bold text-ns-ink sm:text-sm">
                        {{ f.label }}
                        <span v-if="f.required" class="text-ns-coral">*</span>
                        <span v-else class="ml-1 text-xs font-normal text-slate-400">(optional)</span>
                    </label>

                    <select v-if="f.type === 'select'" :id="'pi-' + f.key" :value="info[f.key] ?? ''" :class="box"
                            @change="setField(f.key, $event.target.value)">
                        <option value="" disabled>Select…</option>
                        <option v-for="o in f.options" :key="o" :value="o">{{ o }}</option>
                    </select>
                    <input v-else :id="'pi-' + f.key" :type="f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'"
                           :min="f.type === 'number' ? 0 : undefined" :value="info[f.key] ?? ''" :class="box"
                           @input="setField(f.key, $event.target.value)" />
                    <p v-if="errors['personal_info.' + f.key]" class="mt-1 text-xs font-semibold text-ns-coral">{{ errors['personal_info.' + f.key] }}</p>
                </div>
            </div>
        </div>
    </div>
</template>
