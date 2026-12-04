<script setup>
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import GlobalSearch from '@/Components/GlobalSearch.vue';
import GovBanner from '@/Components/GovBanner.vue';
import QuickActionFab from '@/Components/QuickActionFab.vue';
import SidebarNav from '@/Components/SidebarNav.vue';
import CommandLayout from '@/Layouts/CommandLayout.vue';
import { syncManifest } from '@/utils/useInstallPrompt';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, LogOut, Settings } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

// grid = true lets a page place its own widgets in the 12-column grid (the Dashboard does).
// Every other page is wrapped in one full-width cell, so existing pages keep working unchanged.
defineProps({ grid: { type: Boolean, default: false } });

const ROLE_LABELS = {
    citizen: 'Citizen',
    barangay_staff: 'Barangay Staff',
    city_staff: 'City Hall Staff',
    treasury: 'Treasury Office',
    mdrrmo: 'MDRRMO Responder',
    admin: 'Administrator',
};

// Roles that get the staff command frame. Everyone else keeps the citizen layout below, untouched.
const COMMAND_ROLES = ['admin', 'city_staff', 'barangay_staff', 'treasury'];

const user = computed(() => usePage().props.auth.user);
const isCommand = computed(() => COMMAND_ROLES.includes(user.value?.role));
const initials = computed(() => user.value.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());
const firstName = computed(() => user.value.name.split(' ')[0]);
const roleLabel = computed(() => ROLE_LABELS[user.value.role] ?? 'Account');

// Bikol greeting that follows the time of day
const greeting = computed(() => {
    const h = new Date().getHours();
    return h < 12 ? 'Marhay na aga' : h < 18 ? 'Marhay na hapon' : 'Marhay na banggi';
});

// Home pages get the greeting hero; every other page gets a compact banner with a back arrow
const isHome = computed(() => route().current('dashboard') || route().current('guide.index'));
const back = () => window.history.back();
const accountMenuOpen = ref(false);

// Render only one header (and so only one search box) at a time
const query = '(max-width: 767px)';
const isMobile = ref(typeof window !== 'undefined' && window.matchMedia(query).matches);
let mql;
const sync = (e) => (isMobile.value = e.matches);
onMounted(() => {
    if (!isCommand.value) syncManifest(false);
    mql = window.matchMedia(query);
    isMobile.value = mql.matches;
    mql.addEventListener('change', sync);
});
onUnmounted(() => mql?.removeEventListener('change', sync));
</script>

<template>
    <!-- STAFF: command frame (top command bar, role-aware nav, context panel, status bar).
         Pages keep using the same slots: default, #header and #context.
         The `grid` prop still works, so staff pages that place widgets in the 12-column grid are unchanged. -->
    <CommandLayout v-if="isCommand">
        <template #header><slot name="header" /></template>

        <div :class="grid ? 'grid grid-cols-12 gap-4 sm:gap-6' : ''">
            <div v-if="!grid" class="col-span-12"><slot /></div>
            <slot v-else />
        </div>

        <template #context><slot name="context" /></template>
    </CommandLayout>

    <!-- CITIZEN and MDRRMO: the existing layout, unchanged (MDRRMO joins the command frame once Dispatch is restyled) -->
    <div v-else class="relative isolate min-h-screen overflow-x-clip">
        <!-- Atmospheric top-to-bottom blurred gradient behind the citizen workspace -->
        <div class="ns-cover-blur pointer-events-none absolute inset-0 -z-10" aria-hidden="true"></div>
        <a href="#main" class="sr-only z-[60] rounded-full bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        <SidebarNav />

        <GovBanner class="md:ml-20" />

        <!-- Mobile: compact gradient banner.
             Home: greeting + search. Inner pages: back arrow + title, then the page's own
             `mobile-extra` slot (e.g. a calendar) or, if the page has none, the search bar. -->
        <div v-if="isMobile" class="relative isolate overflow-hidden rounded-b-[1.75rem] bg-ns-navy px-4 pb-5 pt-3.5 text-white shadow-[0_18px_40px_-18px_rgba(42,31,110,0.65)]">
            <!-- Porta Mariae photo under a navy-to-violet wash (keeps the text readable) -->
            <img src="/images/naga/porta-mariae.webp" alt="" aria-hidden="true" fetchpriority="high"
                 class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
            <div class="absolute inset-0 -z-10 bg-[linear-gradient(135deg,rgba(40,22,90,0.94)_0%,rgba(124,58,174,0.80)_50%,rgba(255,43,31,0.62)_85%,rgba(253,171,75,0.68)_100%)]" aria-hidden="true"></div>
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ns-navy/55 via-transparent to-transparent" aria-hidden="true"></div>
            <div class="absolute inset-x-0 bottom-0 h-[3px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

            <template v-if="isHome">
                <div class="flex items-start justify-between gap-3 pb-3.5 pt-2">
                    <div class="min-w-0">
                        <span class="inline-flex items-center rounded-full border border-white/20 bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-widest text-white/90">
                            NagaSync · {{ roleLabel }}
                        </span>
                        <h1 class="mt-2 truncate text-[1.45rem] font-extrabold leading-tight tracking-tight">{{ greeting }}, {{ firstName }}</h1>
                    </div>
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-white/30 bg-white/15 text-xs font-extrabold text-white shadow-sm backdrop-blur-md transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FDAB4B]">
                        {{ initials }}
                    </button>
                </div>
                <GlobalSearch variant="hero" placeholder="Search documents, services, news…" />
            </template>

            <template v-else>
                <div class="flex items-center gap-2.5 pb-3">
                    <button type="button" aria-label="Go back" @click="back"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/15 transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:transition-none">
                        <ArrowLeft class="h-5 w-5" aria-hidden="true" />
                    </button>
                    <h1 class="min-w-0 flex-1 truncate text-lg font-bold tracking-tight"><slot name="header" /></h1>
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/30 bg-white/15 text-xs font-extrabold text-white shadow-sm backdrop-blur-md transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FDAB4B]">
                        {{ initials }}
                    </button>
                </div>
                <slot name="mobile-extra">
                    <GlobalSearch variant="hero" placeholder="What would you like to do today?" />
                </slot>
            </template>
        </div>

        <!-- Desktop / tablet header -->
        <header v-else class="sticky top-0 z-30 bg-white/95 px-4 py-3 sm:px-6 md:ml-20">
            <div class="absolute inset-x-0 bottom-0 h-[2px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)] opacity-80" aria-hidden="true"></div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="bg-[linear-gradient(100deg,#7C3AAE_0%,#FF2B1F_100%)] bg-clip-text text-[11px] font-bold uppercase tracking-widest text-transparent">NagaSync · {{ roleLabel }}</p>
                    <div class="text-xl font-extrabold leading-tight tracking-tight"><slot name="header" /></div>
                </div>

                <GlobalSearch class="w-72" />

                <Dropdown align="right" width="48">
                    <template #trigger>
                        <button type="button" aria-label="Account menu"
                                class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#3D2470_0%,#7C3AAE_55%,#FF2B1F_100%)] text-sm font-bold text-white shadow-[0_8px_20px_-8px_rgba(124,58,174,0.7)] ring-2 ring-white transition hover:scale-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 motion-reduce:transition-none">
                            {{ initials }}
                        </button>
                    </template>
                    <template #content>
                        <div class="border-b border-gray-100 px-4 py-2 text-xs text-gray-500">
                            <p class="font-semibold text-gray-700">{{ roleLabel }}</p>
                            {{ user.email }}
                        </div>
                        <DropdownLink :href="route('profile.edit')">Settings</DropdownLink>
                        <DropdownLink :href="route('logout')" method="post" as="button">Sign out</DropdownLink>
                    </template>
                </Dropdown>
            </div>
        </header>

        <main id="main" class="ml-0 grid grid-cols-12 gap-4 p-3 pb-28 sm:gap-6 sm:p-6 sm:pb-28 md:ml-20 md:pb-6">
            <div v-if="!grid" class="col-span-12"><slot /></div>
            <slot v-else />
        </main>

        <QuickActionFab />

        <!-- Mobile Account Popover (Settings & Sign out) -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div v-if="accountMenuOpen && isMobile" class="fixed inset-0 z-50" @click.self="accountMenuOpen = false">
                <div class="ns-glass-card absolute right-3 top-14 w-56 origin-top-right overflow-hidden rounded-2xl p-1.5 shadow-2xl" role="menu" aria-label="Account menu">
                    <div class="border-b border-white/10 px-3 py-2.5">
                        <p class="truncate text-xs font-extrabold text-white">{{ user.name }}</p>
                        <p class="truncate text-[11px] text-indigo-200">{{ roleLabel }}</p>
                    </div>
                    <Link :href="route('profile.edit')" @click="accountMenuOpen = false" role="menuitem"
                          class="mt-1 flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-xs font-bold text-white transition hover:bg-white/10">
                        <Settings class="h-4 w-4 text-indigo-200" aria-hidden="true" />
                        Settings
                    </Link>
                    <Link :href="route('logout')" method="post" as="button" @click="accountMenuOpen = false" role="menuitem"
                          class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 text-left text-xs font-bold text-rose-300 transition hover:bg-rose-500/20">
                        <LogOut class="h-4 w-4" aria-hidden="true" />
                        Sign out
                    </Link>
                </div>
            </div>
        </Transition>
    </div>
</template>