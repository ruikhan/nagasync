<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { groupNav, useNavigation } from '@/navigation';
import { Link } from '@inertiajs/vue3';
import { Phone } from 'lucide-vue-next';
import { computed } from 'vue';

const { items, tabs, isActive } = useNavigation();
const sections = computed(() => groupNav(items.value));

// Roles that can open /emergency get the red call button in the middle of the mobile bar
const hasEmergency = computed(() => items.value.some((i) => i.key === 'emergency'));

const stripLink = (active) => [
    'relative flex h-12 min-w-[3.75rem] flex-col items-center justify-center gap-0.5 rounded-2xl px-2 text-[11px] font-semibold transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FDAB4B]',
    active ? 'bg-white/10 text-[#FDAB4B]' : 'text-white/70 hover:text-white',
];
</script>

<template>
    <!-- Desktop / tablet: floating rail. Icons on md, labels on lg -->
    <nav data-testid="sidenav" aria-label="Primary" class="fixed bottom-3 left-3 top-3 z-40 hidden w-[4.5rem] flex-col rounded-2xl border border-ns-mist bg-white p-2 shadow-card md:flex lg:w-60">
        <Link :href="route('dashboard')" aria-label="NagaSync home" class="mb-1 flex items-center justify-center gap-2.5 rounded-2xl px-1 py-2 text-ns-navy lg:justify-start lg:px-2">
            <ApplicationLogo framed class="h-10 w-10 !rounded-xl [&>span]:!rounded-[0.65rem] [&>span]:!p-0.5" />
            <span class="hidden text-base font-extrabold tracking-tight lg:inline">NagaSync</span>
        </Link>

        <div class="scrollbar-none mt-1 flex flex-1 flex-col overflow-y-auto">
            <template v-for="(s, si) in sections" :key="s.label">
                <p class="hidden px-3.5 pb-1.5 pt-4 text-[10px] font-bold uppercase tracking-widest text-slate-400 lg:block">{{ s.label }}</p>
                <div v-if="si > 0" class="mx-2 my-2 h-px bg-ns-mist lg:hidden"></div>
                <Link v-for="item in s.items" :key="item.key" :href="route(item.route)" :title="item.label"
                      :aria-label="item.label" :aria-current="isActive(item) ? 'page' : undefined"
                      :class="['flex h-10 items-center justify-center gap-3 rounded-xl px-0 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet lg:justify-start lg:px-3',
                               isActive(item)
                                   ? 'bg-ns-mist font-semibold text-ns-navy ring-1 ring-inset ring-ns-violet/20'
                                   : 'text-slate-600 hover:bg-ns-canvas hover:text-ns-ink']">
                    <component :is="item.icon" class="h-5 w-5 shrink-0" aria-hidden="true" />
                    <span class="hidden truncate lg:inline">{{ item.label }}</span>
                </Link>
            </template>
        </div>
    </nav>

    <!-- Mobile: floating pill with Home, Services | (centre button) | Activity, Profile -->
    <nav data-testid="bottom-nav" aria-label="Primary"
         class="fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-40 flex h-16 items-center justify-around rounded-[1.5rem] border border-white/15 bg-[#1B1340]/[0.97] px-2 shadow-[0_20px_44px_-12px_rgba(27,19,64,0.6)] md:hidden">
        <Link v-for="t in tabs.left" :key="t.key" :href="route(t.route)" :class="stripLink(isActive(t))" :aria-current="isActive(t) ? 'page' : undefined">
            <component :is="t.icon" class="h-5 w-5" aria-hidden="true" />
            <span class="truncate">{{ t.label }}</span>
        </Link>

        <!-- Gap for the centre button; carries its label when it is the Emergency button -->
        <span class="flex h-12 w-16 items-end justify-center pb-0.5 text-[10px] font-semibold text-white/65">
            <template v-if="hasEmergency">Emergency</template>
        </span>

        <Link v-for="t in tabs.right" :key="t.key" :href="route(t.route)" :class="stripLink(isActive(t))" :aria-current="isActive(t) ? 'page' : undefined">
            <component :is="t.icon" class="h-5 w-5" aria-hidden="true" />
            <span class="truncate">{{ t.label }}</span>
        </Link>
    </nav>

    <!-- Mobile centre button: red call button to Emergency (other roles keep the quick-action button) -->
    <Link v-if="hasEmergency" :href="route('emergency.index')" aria-label="Emergency" data-testid="emergency-fab"
          class="fixed bottom-[calc(2.5rem+env(safe-area-inset-bottom))] left-1/2 z-50 flex h-16 w-16 -translate-x-1/2 items-center justify-center rounded-full bg-gradient-to-b from-red-400 to-red-600 text-white shadow-[0_12px_30px_-6px_rgba(239,68,68,.7)] ring-4 ring-ns-canvas transition duration-150 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400 md:hidden">
        <Phone class="h-7 w-7" aria-hidden="true" />
    </Link>
</template>