<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import GovBanner from '@/Components/GovBanner.vue';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="ns-cover-splash relative isolate flex min-h-screen flex-col overflow-hidden">
        <GovBanner />

        <div class="flex flex-1 items-center justify-center px-4 py-10">
            <div class="w-full max-w-md motion-safe:animate-fade-in">
                <div class="flex flex-col items-center text-center">
                    <Link href="/" aria-label="NagaSync home"
                          class="rounded-[1.6rem] transition hover:scale-[1.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 motion-reduce:transition-none">
                        <ApplicationLogo framed class="h-24 w-24" />
                    </Link>
                    <h1 class="mt-4 text-3xl font-extrabold tracking-tight text-[#1e1b3a]">NagaSync</h1>
                    <p class="mt-1 text-sm font-medium text-[#1e1b3a]/75">One portal for city and barangay services.</p>
                </div>

                <div class="mt-6 w-full overflow-hidden rounded-3xl border border-white/80 bg-white/95 shadow-[0_24px_60px_-20px_rgba(30,27,58,0.45)] ring-1 ring-white/50">
                    <div class="h-1.5 bg-[linear-gradient(90deg,#facc15_0%,#ef4444_35%,#3b1d70_70%,#3ccfe0_100%)]" aria-hidden="true"></div>
                    <div class="px-6 py-7 sm:px-8"><slot /></div>
                </div>

                <p class="mt-5 text-center text-xs font-medium text-[#1e1b3a]/75">
                    <Link :href="route('privacy')" class="underline decoration-[#1e1b3a]/30 underline-offset-2 transition hover:text-[#1e1b3a]">Privacy notice</Link>
                </p>
            </div>
        </div>
    </div>
</template>
