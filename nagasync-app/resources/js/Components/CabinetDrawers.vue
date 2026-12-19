<script setup>
/**
 * The cabinet: one drawer per stage of a request. Pressing a drawer files the list below down to it;
 * pressing it again shows everything. Counts always cover all requests, so they never jump around.
 */
import { Archive } from 'lucide-vue-next';

defineProps({
    drawers: { type: Array, required: true },
    modelValue: { type: String, default: null },
    total: { type: Number, default: 0 },
});
const emit = defineEmits(['update:modelValue']);

const STAGE_ACCENT = {
    active: { dot: 'bg-amber-400', ring: 'ring-amber-400/50 bg-amber-50/70', badge: 'text-amber-700' },
    ready: { dot: 'bg-[#4a59d0]', ring: 'ring-indigo-400/50 bg-indigo-50/70', badge: 'text-indigo-700' },
    issued: { dot: 'bg-emerald-500', ring: 'ring-emerald-400/50 bg-emerald-50/70', badge: 'text-emerald-700' },
    closed: { dot: 'bg-slate-400', ring: 'ring-slate-300 bg-slate-50/80', badge: 'text-slate-600' },
};
const accent = (key) => STAGE_ACCENT[key] ?? STAGE_ACCENT.closed;
</script>

<template>
    <section aria-label="Request status summary"
             class="cz-glass-card ns-enter rounded-[1.75rem] p-3.5 sm:p-4">
        <div class="mb-2.5 flex items-center justify-between gap-3 px-1">
            <h2 class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-widest text-slate-200">
                <Archive class="h-3.5 w-3.5 text-[#dd6161]" aria-hidden="true" />
                Request Summary
            </h2>
            <div class="flex items-center gap-2">
                <button v-if="modelValue" type="button" @click="emit('update:modelValue', null)"
                        class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold text-white transition hover:bg-white/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    Show all
                </button>
                <span class="rounded-full border border-white/15 bg-white/10 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-white">
                    {{ total }} {{ total === 1 ? 'request' : 'requests' }}
                </span>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="group" aria-label="Filter by status">
            <button v-for="d in drawers" :key="d.key" type="button" :aria-pressed="modelValue === d.key"
                    @click="emit('update:modelValue', modelValue === d.key ? null : d.key)"
                    :class="['group flex items-center justify-between gap-2 rounded-2xl border p-3 text-left transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white active:scale-[0.98] motion-reduce:transition-none',
                             modelValue === d.key
                                 ? 'border-white bg-white text-[#0a0a0f] shadow-lg'
                                 : 'border-white/10 bg-white/[0.06] text-white hover:border-white/25 hover:bg-white/10']">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <span :class="['h-2 w-2 shrink-0 rounded-full', accent(d.key).dot]" aria-hidden="true"></span>
                        <span :class="['truncate text-[11px] font-bold uppercase tracking-wide', modelValue === d.key ? 'text-[#0a0a0f]' : 'text-white']">{{ d.label }}</span>
                    </div>
                    <p :class="['mt-0.5 truncate text-[11px]', modelValue === d.key ? 'text-slate-600' : 'text-slate-300/80']">{{ d.hint }}</p>
                </div>
                <div class="flex shrink-0 flex-col items-end">
                    <span :class="['text-xl font-extrabold leading-none tabular-nums', modelValue === d.key ? 'text-[#0a0a0f]' : 'text-white']">{{ d.count }}</span>
                    <span v-if="d.attention" class="mt-1 rounded-full bg-ns-coral px-1.5 py-0.5 text-[9px] font-bold leading-none text-white">
                        {{ d.attention }}
                    </span>
                </div>
            </button>
        </div>
    </section>
</template>
