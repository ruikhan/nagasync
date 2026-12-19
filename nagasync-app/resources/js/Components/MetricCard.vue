<script setup>
import { iconFor } from '@/icons';
import { Link } from '@inertiajs/vue3';

defineProps({ metric: { type: Object, required: true } });

const tones = {
    orange: 'bg-gradient-to-br from-[#dd6161]/25 to-[#b95f7b]/25 text-rose-200 ring-1 ring-white/15',
    coral: 'bg-gradient-to-br from-[#dd6161]/30 to-[#945d97]/25 text-rose-200 ring-1 ring-white/15',
    teal: 'bg-gradient-to-br from-[#4a59d0]/30 to-[#2957ea]/30 text-blue-200 ring-1 ring-white/15',
    violet: 'bg-gradient-to-br from-[#825ca7]/30 to-[#4a59d0]/25 text-purple-200 ring-1 ring-white/15',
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
