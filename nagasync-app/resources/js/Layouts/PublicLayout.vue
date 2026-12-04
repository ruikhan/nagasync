<script setup>
import BrandMark from '@/Components/BrandMark.vue';
import GovBanner from '@/Components/GovBanner.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const user = computed(() => usePage().props.auth?.user);
const ring = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2';
// Primary call-to-action: the NagaSync gradient (violet to red to orange)
const cta = 'rounded-full bg-[linear-gradient(110deg,#7C3AAE_0%,#FF2B1F_60%,#FDAB4B_100%)] px-5 py-2 text-white shadow-[0_8px_20px_-8px_rgba(255,43,31,0.6)] transition hover:brightness-110 hover:shadow-[0_10px_24px_-8px_rgba(255,43,31,0.7)] active:scale-95 motion-reduce:transition-none';
</script>

<template>
    <div class="relative isolate min-h-screen">
        <!-- Zero-cost gradient wash at the top of public pages -->
        <div class="ns-cover-blur pointer-events-none absolute inset-x-0 top-0 -z-10 h-80 opacity-60" aria-hidden="true"></div>

        <a href="#main" class="sr-only z-[60] rounded-full bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        <GovBanner />

        <header class="sticky top-0 z-30 bg-white/95">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3 sm:px-6">
                <Link :href="route('home')" :class="['flex items-center gap-2 rounded-xl', ring]">
                    <BrandMark />
                    <span class="bg-[linear-gradient(100deg,#3D2470_0%,#7C3AAE_100%)] bg-clip-text text-lg font-extrabold tracking-tight text-transparent">NagaSync</span>
                </Link>
                <nav class="ml-auto flex items-center gap-1.5 text-sm font-semibold" aria-label="Site">
                    <Link :href="route('explore.index')" :class="['rounded-full px-4 py-2 text-ns-ink/80 transition hover:bg-ns-mist hover:text-ns-ink', ring]">Explore</Link>
                    <Link v-if="user" :href="route('dashboard')" :class="[cta, ring]">Dashboard</Link>
                    <template v-else>
                        <Link :href="route('login')" :class="['rounded-full px-4 py-2 text-ns-ink/80 transition hover:bg-ns-mist hover:text-ns-ink', ring]">Log in</Link>
                        <Link :href="route('register')" :class="[cta, ring]">Register</Link>
                    </template>
                </nav>
            </div>
            <!-- gradient hairline -->
            <div class="h-[2px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)] opacity-80" aria-hidden="true"></div>
        </header>

        <main id="main" class="mx-auto max-w-6xl px-4 pb-16 pt-4 sm:px-6"><slot /></main>

        <footer class="bg-white">
            <div class="h-px bg-[linear-gradient(90deg,transparent,#7C3AAE_20%,#FF2B1F_55%,#FDAB4B_80%,transparent)] opacity-60" aria-hidden="true"></div>
            <div class="py-6 text-center text-xs text-slate-500">
                <p class="font-semibold text-slate-600">City of Naga · Centralized Governance Portal</p>
                <Link :href="route('privacy')" class="mt-1 inline-block underline decoration-slate-300 underline-offset-2 transition hover:text-ns-ink">Privacy notice</Link>
            </div>
        </footer>
    </div>
</template>