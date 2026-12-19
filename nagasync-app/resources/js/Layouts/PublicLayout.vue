<script setup>
import BrandMark from '@/Components/BrandMark.vue';
import GovBanner from '@/Components/GovBanner.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const user = computed(() => usePage().props.auth?.user);
const ring = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2';
const cta = 'mac-accent-btn rounded-full px-5 py-2 text-sm font-semibold';
</script>

<template>
    <div class="ns-cover-blur relative isolate min-h-screen">
        <a href="#main" class="sr-only z-[60] rounded-full bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        <GovBanner />

        <header class="mac-toolbar sticky top-0 z-30">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3 sm:px-6">
                <Link :href="route('home')" :class="['flex items-center gap-2 rounded-xl transition hover:opacity-90', ring]">
                    <BrandMark />
                    <span class="ns-spectrum-text text-lg font-extrabold tracking-tight">NagaSync</span>
                </Link>
                <nav class="ml-auto flex items-center gap-1.5 text-sm font-semibold" aria-label="Site">
                    <Link :href="route('explore.index')" :class="['rounded-full px-4 py-2 text-slate-600 transition hover:bg-slate-900/5 hover:text-ns-ink', ring]">Explore</Link>
                    <Link v-if="user" :href="route('dashboard')" :class="[cta, ring]">Dashboard</Link>
                    <template v-else>
                        <Link :href="route('login')" :class="['rounded-full px-4 py-2 text-slate-600 transition hover:bg-slate-900/5 hover:text-ns-ink', ring]">Log in</Link>
                        <Link :href="route('register')" :class="[cta, ring]">Register</Link>
                    </template>
                </nav>
            </div>
        </header>

        <main id="main" :key="$page.url" class="ns-page-stage mx-auto max-w-6xl px-4 pb-16 pt-5 sm:px-6"><slot /></main>

        <footer class="border-t border-slate-200/70 bg-white/65 backdrop-blur-xl">
            <div class="py-6 text-center text-xs text-slate-500">
                <p class="font-semibold text-slate-700">City of Naga · Centralized Governance Portal</p>
                <Link :href="route('privacy')" class="mt-1 inline-block underline decoration-slate-300 underline-offset-2 transition hover:text-ns-ink">Privacy notice</Link>
            </div>
        </footer>
    </div>
</template>
