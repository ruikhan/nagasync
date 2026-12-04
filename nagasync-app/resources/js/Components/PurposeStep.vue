<script setup>
/**
 * "What is it for?" + personal details step of a document request.
 *
 * useForm defaults: purpose_key: null, personal_info: {}. When there are no purposes (the type uses
 * the free-text purpose box) the purpose section is hidden.
 */
defineProps({
    purposes: { type: Array, default: () => [] },
    fields: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
});

const purposeKey = defineModel('purposeKey', { default: null });
const info = defineModel('info', { default: () => ({}) });

const peso = (n) => (n > 0 ? '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2 }) : 'Free');
const setField = (key, value) => (info.value = { ...info.value, [key]: value });

const box = 'mt-1.5 block min-h-[2.75rem] w-full rounded-xl border border-slate-200/90 bg-slate-50/75 px-3.5 py-2 text-sm font-medium text-ns-ink placeholder:text-slate-400 transition focus:border-ns-violet focus:bg-white focus:outline-none focus:ring-2 focus:ring-ns-violet/20';
</script>

<template>
    <div class="space-y-5">
        <fieldset v-if="purposes.length">
            <legend class="text-sm font-extrabold tracking-tight text-ns-ink">What is it for?</legend>
            <p class="mt-0.5 text-xs text-slate-500">Select one option to see the applicable fee and requirements.</p>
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

        <div v-if="fields.length" class="space-y-3 border-t border-slate-100 pt-4">
            <div>
                <h3 class="text-sm font-extrabold tracking-tight text-ns-ink">Your details</h3>
                <p class="mt-0.5 text-xs text-slate-500">Printed directly on your certificate. Staff verify these against your uploads.</p>
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div v-for="f in fields" :key="f.key" :class="f.type === 'text' && fields.length % 2 === 1 && f === fields[fields.length - 1] ? 'sm:col-span-2' : ''">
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
