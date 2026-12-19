<script setup>
import { Landmark } from 'lucide-vue-next';
</script>

<template>
    <!-- Sleek Apple macOS Menu Bar top governance strip -->
    <div class="relative z-40 bg-[#0b101d]/95 text-[11px] text-slate-200 backdrop-blur-xl">
        <div class="mx-auto flex max-w-7xl items-center gap-2 px-4 py-1.5 sm:px-6">
            <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded-md bg-[linear-gradient(135deg,rgba(221,97,97,0.28),rgba(41,87,234,0.28))] text-indigo-200 ring-1 ring-white/20">
                <Landmark class="h-2.5 w-2.5" aria-hidden="true" />
            </span>
            <span class="truncate font-semibold tracking-wide text-slate-100">Justine Philip Villarosa · Lead Developer</span>
            <span class="ml-auto hidden shrink-0 items-center gap-1.5 text-slate-400 sm:inline-flex">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                Centralized Governance Portal
            </span>
        </div>
        <div class="ns-spectrum-line h-[1.5px] opacity-85" aria-hidden="true"></div>
    </div>
</template>
