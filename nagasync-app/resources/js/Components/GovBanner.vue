<script setup>
import { Landmark } from 'lucide-vue-next';
</script>

<template>
    <!-- Official-site strip shown at the top of every page: the "centralized governance" signature -->
    <div class="bg-[#1B1340] text-[11px] text-white/80">
        <div class="mx-auto flex max-w-7xl items-center gap-2 px-4 py-1.5 sm:px-6">
            <Landmark class="h-3.5 w-3.5 shrink-0 text-[#FDAB4B]" aria-hidden="true" />
            <!-- <span class="font-semibold tracking-wide">Republic of the Philippines · City of Naga</span> -->
            <span class="truncate font-semibold tracking-wide">Justine Philip Villarosa · Lead Developer</span>
            <span class="ml-auto hidden shrink-0 text-white/60 sm:inline">Centralized Governance Portal</span>
        </div>
        <div class="h-[2px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>
    </div>
</template>