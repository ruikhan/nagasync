<script setup>
import { iconFor } from '@/icons';
import { Link } from '@inertiajs/vue3';

defineProps({ metric: { type: Object, required: true } });

const tones = {
    orange: 'bg-ns-orange/20 text-orange-700',
    coral: 'bg-ns-coral/15 text-ns-coral',
    teal: 'bg-ns-teal/25 text-teal-700',
    violet: 'bg-ns-violet/15 text-ns-violet',
};
</script>

<template>
    <Link :href="metric.href"
          class="ns-glass-btn group flex flex-col gap-3 rounded-[1.35rem] p-3.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet sm:p-4">
        <span :class="['flex h-10 w-10 items-center justify-center rounded-2xl shadow-sm', tones[metric.tone]]">
            <component :is="iconFor(metric.icon)" class="h-5 w-5" aria-hidden="true" />
        </span>
        <span class="min-w-0">
            <span class="block text-2xl font-extrabold leading-tight tabular-nums text-white">{{ metric.value }}</span>
            <span class="mt-0.5 block text-xs font-medium leading-snug text-indigo-200">{{ metric.label }}</span>
        </span>
    </Link>
</template>
