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
import { ArrowLeft, Bell, LogOut, Settings } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

// grid = true lets a page place its own widgets in the 12-column grid (the Dashboard does).
defineProps({ grid: { type: Boolean, default: false } });

const ROLE_LABELS = {
    citizen: 'Citizen',
    barangay_staff: 'Barangay Staff',
    city_staff: 'City Hall Staff',
    treasury: 'Treasury Office',
    mdrrmo: 'MDRRMO Responder',
    admin: 'Administrator',
};

const COMMAND_ROLES = ['admin', 'city_staff', 'barangay_staff', 'treasury'];

const page = usePage();
const user = computed(() => page.props.auth.user);
const isCommand = computed(() => COMMAND_ROLES.includes(user.value?.role));
const isCitizen = computed(() => user.value?.role === 'citizen');
const isUnverifiedCitizen = computed(() => isCitizen.value && page.props.auth.resident_verified === false);
const initials = computed(() => user.value.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());
const firstName = computed(() => user.value.name.split(' ')[0]);
const roleLabel = computed(() => ROLE_LABELS[user.value.role] ?? 'Account');

const greeting = computed(() => {
    const h = new Date().getHours();
    return h < 12 ? 'Marhay na aga' : h < 18 ? 'Marhay na hapon' : 'Marhay na banggi';
});

const isHome = computed(() => route().current('dashboard') || route().current('guide.index'));
const back = () => window.history.back();
const accountMenuOpen = ref(false);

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
    <!-- STAFF: macOS Pro Studio Command Frame -->
    <CommandLayout v-if="isCommand">
        <template #header><slot name="header" /></template>

        <div :class="grid ? 'grid grid-cols-12 gap-4 sm:gap-6' : ''">
            <div v-if="!grid" class="col-span-12"><slot /></div>
            <slot v-else />
        </div>

        <template #context><slot name="context" /></template>
    </CommandLayout>

    <!-- CITIZEN (Obsidian-Glass × Atmospheric Focus) and MDRRMO (Sonoma Portal) -->
    <div v-else :data-theme="isCitizen ? 'citizen' : undefined"
         :class="['relative isolate min-h-screen overflow-x-clip', isCitizen ? 'text-white' : '']">
        <div :class="['pointer-events-none fixed inset-0 -z-10', isCitizen ? 'cz-canvas' : 'ns-cover-blur']" aria-hidden="true"></div>
        <a href="#main" class="sr-only z-[60] rounded-full bg-white px-4 py-2 text-ns-ink focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        <SidebarNav />

        <GovBanner class="md:ml-[5.25rem]" />

        <!-- Mobile (Citizen): Minimal Avatar + Bell Header on Home, Back + Title on inner pages -->
        <div v-if="isMobile && isCitizen" class="relative isolate px-4 pb-1 pt-3 text-white">
            <template v-if="isHome">
                <div class="flex items-center justify-between gap-3">
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[linear-gradient(135deg,#b95f7b_0%,#825ca7_52%,#2957ea_100%)] text-sm font-extrabold text-white shadow-[0_8px_22px_-6px_rgba(185,95,123,0.65)] ring-2 ring-white/25 transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        {{ initials }}
                    </button>

                    <div class="flex items-center gap-2">
                        <slot name="mobile-bell">
                            <Link :href="route('documents.index')" aria-label="Activity and updates"
                                  class="cz-circle-btn relative flex h-11 w-11 shrink-0 items-center justify-center rounded-full">
                                <Bell class="h-5 w-5" aria-hidden="true" />
                                <span v-if="!isUnverifiedCitizen" class="absolute right-2.5 top-2.5 h-2 w-2 rounded-full bg-[#e879b3] ring-2 ring-[#160d18]" aria-hidden="true"></span>
                            </Link>
                        </slot>

                        <Link :href="route('logout')" method="post" as="button" aria-label="Log out" title="Log out"
                              class="cz-circle-btn flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-rose-200 hover:border-rose-400/40 hover:bg-rose-500/20 hover:text-rose-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-300">
                            <LogOut class="h-5 w-5" aria-hidden="true" />
                        </Link>
                    </div>
                </div>
            </template>

            <template v-else>
                <div class="flex items-center gap-2.5 pb-3">
                    <button type="button" aria-label="Go back" @click="back"
                            class="cz-circle-btn flex h-10 w-10 shrink-0 items-center justify-center rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                    </button>
                    <h1 class="min-w-0 flex-1 truncate text-xl font-extrabold tracking-[-0.025em]"><slot name="header" /></h1>
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="cz-btn-gradient-outline flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-extrabold">
                        {{ initials }}
                    </button>
                </div>
                <slot name="mobile-extra">
                    <GlobalSearch variant="hero" placeholder="What would you like to do today?" />
                </slot>
            </template>
        </div>

        <!-- Mobile (MDRRMO): Frosted Glass Sonoma Hero Header -->
        <div v-else-if="isMobile" class="relative isolate overflow-hidden rounded-b-[1.75rem] bg-ns-navy px-4 pb-4 pt-3 text-white shadow-[0_20px_44px_-18px_rgba(41,87,234,0.45)] ring-1 ring-white/20">
            <img src="/images/naga/porta-mariae.webp" alt="" aria-hidden="true" fetchpriority="high"
                 class="absolute inset-0 -z-20 h-full w-full object-cover object-center" />
            <div class="absolute inset-0 -z-10 bg-[linear-gradient(135deg,rgba(22,22,46,0.92)_0%,rgba(130,92,167,0.80)_52%,rgba(41,87,234,0.72)_100%)] backdrop-blur-[2px]" aria-hidden="true"></div>
            <div class="ns-spectrum-line absolute inset-x-0 bottom-0 h-[2px] opacity-90" aria-hidden="true"></div>

            <template v-if="isHome">
                <div class="flex items-start justify-between gap-3 pb-2.5 pt-1">
                    <div class="min-w-0">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-widest text-white/95 backdrop-blur-md">
                            NagaSync · {{ roleLabel }}
                        </span>
                        <h1 class="mt-1.5 truncate text-[1.35rem] font-extrabold leading-tight tracking-tight">{{ greeting }}, {{ firstName }}</h1>
                    </div>
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-white/30 bg-white/15 text-xs font-extrabold text-white shadow-sm backdrop-blur-xl transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                        {{ initials }}
                    </button>
                </div>
                <GlobalSearch variant="hero" placeholder="Search documents, services, news…" />
            </template>

            <template v-else>
                <div class="flex items-center gap-2.5 pb-3">
                    <button type="button" aria-label="Go back" @click="back"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/15 backdrop-blur-md transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:transition-none">
                        <ArrowLeft class="h-5 w-5" aria-hidden="true" />
                    </button>
                    <h1 class="min-w-0 flex-1 truncate text-lg font-bold tracking-tight"><slot name="header" /></h1>
                    <button type="button" aria-label="Account menu" :aria-expanded="accountMenuOpen"
                            @click="accountMenuOpen = !accountMenuOpen"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/30 bg-white/15 text-xs font-extrabold text-white shadow-sm backdrop-blur-xl transition hover:bg-white/25 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                        {{ initials }}
                    </button>
                </div>
                <slot name="mobile-extra">
                    <GlobalSearch variant="hero" placeholder="What would you like to do today?" />
                </slot>
            </template>
        </div>

        <!-- Desktop / tablet: Floating Frosted Toolbar (Dark Glass for Citizens, Light Vibrancy for MDRRMO) -->
        <header v-else :class="['sticky top-2 z-30 px-4 py-3 sm:px-6 md:ml-[5.5rem] lg:ml-[16rem] md:mt-2 md:mr-3 md:rounded-[1.4rem]',
                               isCitizen ? 'cz-toolbar text-white' : 'mac-toolbar md:border md:border-white/80 md:shadow-card']">
            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p :class="['text-[10px] font-bold uppercase tracking-widest', isCitizen ? 'text-[#d8b4fe]' : 'ns-spectrum-text']">NagaSync · {{ roleLabel }}</p>
                    <div :class="['text-xl font-extrabold leading-tight tracking-tight', isCitizen ? 'text-white' : 'text-ns-ink']"><slot name="header" /></div>
                </div>

                <GlobalSearch :variant="isCitizen ? 'hero' : undefined" class="w-72" />

                <Dropdown align="right" width="48">
                    <template #trigger>
                        <button type="button" aria-label="Account menu"
                                :class="['flex h-10 w-10 items-center justify-center text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2',
                                         isCitizen ? 'cz-btn-gradient-outline rounded-full' : 'mac-accent-btn rounded-2xl ring-2 ring-white/80']">
                            {{ initials }}
                        </button>
                    </template>
                    <template #content>
                        <div class="border-b border-slate-200/70 px-4 py-2.5 text-xs text-slate-500">
                            <p class="font-bold text-ns-ink">{{ roleLabel }}</p>
                            <p class="truncate">{{ user.email }}</p>
                        </div>
                        <DropdownLink :href="route('profile.edit')">Settings</DropdownLink>
                        <DropdownLink :href="route('logout')" method="post" as="button">Sign out</DropdownLink>
                    </template>
                </Dropdown>
            </div>
        </header>

        <main id="main" :key="page.url.split('?')[0]"
              :class="['ns-page-stage ml-0 grid grid-cols-12 gap-4 px-4 sm:gap-6 sm:p-6 md:ml-[5.5rem] lg:ml-[16rem] md:pb-6', isCitizen && isHome ? 'pt-2' : 'pt-3', isUnverifiedCitizen ? 'pb-6 sm:pb-6' : 'pb-28 sm:pb-28']">
            <div v-if="!grid" class="col-span-12"><slot /></div>
            <slot v-else />
        </main>

        <QuickActionFab />

        <!-- Mobile Account Popover -->
        <Transition
            enter-active-class="transition duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
            enter-from-class="opacity-0 scale-95 translate-y-1"
            enter-to-class="opacity-100 scale-100 translate-y-0"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div v-if="accountMenuOpen && isMobile" class="fixed inset-0 z-50" @click.self="accountMenuOpen = false">
                <div :class="['ns-glass-card absolute top-16 w-56 overflow-hidden rounded-2xl p-1.5 shadow-2xl', isCitizen && isHome ? 'left-3 origin-top-left' : 'right-3 origin-top-right']" role="menu" aria-label="Account menu">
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
