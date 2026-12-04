<script setup>
/**
 * Filter chips for queues, with optional counts.
 *
 *   <FilterTabs v-model="status" :tabs="[{ key: 'all', label: 'All', count: 40 }, { key: 'pending', label: 'Pending', count: 12 }]" />
 */
defineProps({
    modelValue: { type: String, required: true },
    tabs: { type: Array, required: true }, // [{ key, label, count? }]
    label: { type: String, default: 'Filter' },
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div role="group" :aria-label="label" class="flex flex-wrap items-center gap-1.5">
        <button v-for="t in tabs" :key="t.key" type="button"
                :aria-pressed="modelValue === t.key"
                @click="emit('update:modelValue', t.key)"
                :class="['inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none',
                         modelValue === t.key
                             ? 'bg-ns-ink text-white shadow-sm ring-1 ring-inset ring-white/15'
                             : 'bg-white text-slate-600 ring-1 ring-inset ring-ns-mist hover:bg-ns-mist hover:text-ns-ink']">
            <span class="whitespace-nowrap">{{ t.label }}</span>
            <span v-if="t.count !== undefined"
                  :class="['rounded-md px-1.5 py-0.5 text-[11px] font-bold leading-none tabular-nums',
                           modelValue === t.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600']">{{ t.count }}</span>
        </button>
    </div>
</template>
