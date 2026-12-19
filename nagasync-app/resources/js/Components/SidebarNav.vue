<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { groupNav, useNavigation } from '@/navigation';
import { Link, usePage } from '@inertiajs/vue3';
import { Phone } from 'lucide-vue-next';
import { computed } from 'vue';

const { items, tabs, isActive } = useNavigation();
const sections = computed(() => groupNav(items.value));
const page = usePage();
const isCitizen = computed(() => page.props.auth.user?.role === 'citizen');
const isUnverifiedCitizen = computed(() => isCitizen.value && page.props.auth.resident_verified === false);

// Roles that can open /emergency get the red call button in the middle of the mobile bar
const hasEmergency = computed(() => items.value.some((i) => i.key === 'emergency'));

const stripLink = (active) => [
    'relative flex h-11 min-w-[3.75rem] flex-col items-center justify-center gap-0.5 rounded-full px-2.5 text-[10px] font-bold transition-all duration-200 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white',
    active
        ? (isCitizen.value
            ? 'bg-[radial-gradient(circle_at_35%_25%,rgba(218,142,184,0.52)_0%,rgba(116,74,116,0.42)_100%)] text-white shadow-[0_8px_22px_-6px_rgba(185,95,123,0.55)] ring-1 ring-white/25'
            : 'bg-white/20 text-white shadow-inner ring-1 ring-white/25')
        : 'text-slate-300/75 hover:bg-white/10 hover:text-white',
];
</script>

<template>
    <!-- Desktop / tablet: Floating Sidebar (Dark Obsidian Glass for Citizens, Light Vibrancy for MDRRMO) -->
    <nav data-testid="sidenav" aria-label="Primary"
         :class="['fixed bottom-3 left-3 top-3 z-40 hidden w-[4.5rem] flex-col rounded-[1.75rem] p-2 md:flex lg:w-60',
                  isCitizen ? 'cz-toolbar text-white' : 'mac-window']">
        <!-- Brand Lockup -->
        <div class="mb-1 flex items-center justify-between px-1.5 py-2 lg:px-2.5">
            <Link :href="route('dashboard')" aria-label="NagaSync home"
                  :class="['flex items-center justify-center gap-2.5 rounded-2xl transition hover:opacity-90 lg:justify-start', isCitizen ? 'text-white' : 'text-ns-navy']">
                <ApplicationLogo framed class="h-9 w-9 !rounded-xl [&>span]:!rounded-[0.65rem] [&>span]:!p-0.5" />
                <span class="hidden text-base font-extrabold tracking-tight lg:inline">NagaSync</span>
            </Link>
            <div class="hidden items-center gap-1.5 lg:flex" aria-hidden="true">
                <span class="h-2 w-2 rounded-full bg-[#dd6161]"></span>
                <span class="h-2 w-2 rounded-full bg-[#945d97]"></span>
                <span class="h-2 w-2 rounded-full bg-[#2957ea]"></span>
            </div>
        </div>

        <div class="scrollbar-none mt-1 flex flex-1 flex-col gap-0.5 overflow-y-auto px-0.5">
            <template v-for="(s, si) in sections" :key="s.label">
                <p :class="['hidden px-3 pb-1.5 pt-4 text-[10px] font-bold uppercase tracking-[0.14em] lg:block', isCitizen ? 'text-slate-400' : 'text-slate-400']">{{ s.label }}</p>
                <div v-if="si > 0" :class="['mx-2 my-2 h-px lg:hidden', isCitizen ? 'bg-white/10' : 'bg-slate-200/70']"></div>
                <Link v-for="item in s.items" :key="item.key" :href="route(item.route)" :title="item.label"
                      :aria-label="item.label" :aria-current="isActive(item) ? 'page' : undefined"
                      :class="['flex h-10 items-center justify-center gap-3 px-0 text-[13px] font-semibold transition-all duration-200 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 lg:justify-start lg:px-3',
                               isCitizen ? 'rounded-full' : 'rounded-xl',
                               isActive(item)
                                   ? (isCitizen ? 'cz-tab-active' : 'mac-accent-btn font-semibold text-white')
                                   : (isCitizen ? 'text-slate-300 hover:bg-white/10 hover:text-white' : 'text-slate-600 hover:bg-slate-900/[0.05] hover:text-ns-ink')]">
                    <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                    <span class="hidden truncate lg:inline">{{ item.label }}</span>
                </Link>
            </template>
        </div>
    </nav>

    <!-- Mobile: Translucent Obsidian-Plum Floating Glass Pill Dock -->
    <nav v-if="!isUnverifiedCitizen" data-testid="bottom-nav" aria-label="Primary"
         :class="['fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-40 flex h-16 items-center justify-around px-2 shadow-[0_24px_56px_-10px_rgba(0,0,0,0.82)] backdrop-blur-2xl backdrop-saturate-150 md:hidden',
                  isCitizen ? 'rounded-full border border-white/15 bg-[#16111c]/[0.92] ring-1 ring-white/10' : 'rounded-[1.75rem] border border-white/20 bg-[#151833]/[0.92] ring-1 ring-white/15']">
        <Link v-for="t in tabs.left" :key="t.key" :href="route(t.route)" :class="stripLink(isActive(t))" :aria-current="isActive(t) ? 'page' : undefined">
            <component :is="t.icon" class="h-5 w-5" aria-hidden="true" />
            <span class="truncate">{{ t.label }}</span>
        </Link>

        <!-- Gap for the centre button; carries its label when it is the Emergency button -->
        <span class="flex h-12 w-16 items-end justify-center pb-0.5 text-[10px] font-semibold text-slate-200/80">
            <template v-if="hasEmergency">Emergency</template>
        </span>

        <Link v-for="t in tabs.right" :key="t.key" :href="route(t.route)" :class="stripLink(isActive(t))" :aria-current="isActive(t) ? 'page' : undefined">
            <component :is="t.icon" class="h-5 w-5" aria-hidden="true" />
            <span class="truncate">{{ t.label }}</span>
        </Link>
    </nav>

    <!-- Mobile centre button -->
    <Link v-if="hasEmergency" :href="route('emergency.index')" aria-label="Emergency" data-testid="emergency-fab"
          class="fixed bottom-[calc(2.5rem+env(safe-area-inset-bottom))] left-1/2 z-50 flex h-16 w-16 -translate-x-1/2 items-center justify-center rounded-full bg-gradient-to-b from-rose-400 to-rose-600 text-white shadow-[0_12px_30px_-6px_rgba(244,63,94,.7)] ring-4 ring-white/80 transition duration-200 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 md:hidden">
        <Phone class="h-7 w-7" aria-hidden="true" />
    </Link>
</template>
