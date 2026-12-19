<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import GovBanner from '@/Components/GovBanner.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    wide: { type: Boolean, default: false },
});
</script>

<template>
    <div class="ns-cover-splash relative isolate flex min-h-screen flex-col overflow-hidden">
        <!-- Ambient macOS Sonoma depth orbs -->
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden" aria-hidden="true">
            <div class="animate-float-slow absolute -left-24 top-16 h-96 w-96 rounded-full bg-[#dd6161]/25 blur-3xl"></div>
            <div class="animate-float-slow absolute left-1/3 top-1/2 h-80 w-80 rounded-full bg-[#825ca7]/20 blur-3xl" style="animation-delay: -2s;"></div>
            <div class="animate-float-slow absolute -right-24 bottom-10 h-[28rem] w-[28rem] rounded-full bg-[#2957ea]/25 blur-3xl" style="animation-delay: -4.5s;"></div>
        </div>

        <GovBanner />

        <div class="flex flex-1 items-center justify-center px-4 py-10">
            <div :class="['ns-enter w-full', wide ? 'max-w-2xl' : 'max-w-md']">
                <div class="flex flex-col items-center text-center">
                    <Link href="/" aria-label="NagaSync home"
                          class="rounded-[1.6rem] transition duration-300 hover:scale-[1.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 motion-reduce:transition-none">
                        <ApplicationLogo framed class="h-24 w-24 shadow-mac-window" />
                    </Link>
                    <h1 class="mt-4 text-3xl font-extrabold tracking-tight text-ns-ink">NagaSync</h1>
                    <p class="mt-1 text-sm font-medium text-ns-ink/70">One portal for city and barangay services.</p>
                </div>

                <!-- Frosted macOS Vibrancy Window -->
                <div class="mac-window mt-6 w-full overflow-hidden rounded-[2rem]">
                    <div class="ns-spectrum-line h-1.5" aria-hidden="true"></div>
                    <div class="px-6 py-7 sm:px-8"><slot /></div>
                </div>

                <p class="mt-5 text-center text-xs font-medium text-ns-ink/70">
                    <Link :href="route('privacy')" class="underline decoration-ns-ink/25 underline-offset-2 transition hover:text-ns-ink">Privacy notice</Link>
                </p>
            </div>
        </div>
    </div>
</template>
