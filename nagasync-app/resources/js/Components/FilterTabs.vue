<script setup>
defineProps({
    modelValue: { type: String, required: true },
    tabs: { type: Array, required: true },
    label: { type: String, default: 'Filter' },
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div role="group" :aria-label="label"
         class="inline-flex flex-wrap items-center gap-1 rounded-2xl border border-ns-mist bg-slate-100/80 p-1 backdrop-blur-md">
        <button v-for="t in tabs" :key="t.key" type="button"
                :aria-pressed="modelValue === t.key"
                @click="emit('update:modelValue', t.key)"
                :class="['inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition-all duration-200 active:scale-[0.97] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 motion-reduce:transition-none',
                         modelValue === t.key
                             ? 'bg-ns-ink text-white shadow-sm ring-1 ring-inset ring-white/20'
                             : 'text-slate-600 hover:bg-white/70 hover:text-ns-ink']">
            <span class="whitespace-nowrap">{{ t.label }}</span>
            <span v-if="t.count !== undefined"
                  :class="['rounded-md px-1.5 py-0.5 text-[11px] font-bold leading-none tabular-nums',
                           modelValue === t.key ? 'bg-white/20 text-white' : 'bg-slate-200/80 text-slate-600']">{{ t.count }}</span>
        </button>
    </div>
</template>
