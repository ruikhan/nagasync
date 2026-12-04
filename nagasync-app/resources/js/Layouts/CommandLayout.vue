<script setup>
/**
 * Command frame for staff roles (admin, city_staff, barangay_staff).
 * Zones: top command bar (5.4rem) | left nav | main workspace | right context panel | status bar (2rem)
 *
 * Pages render inside it unchanged:
 *   <CommandLayout>
 *     <template #header>Mission Control</template>   (optional, sub-row of the top bar)
 *     ...page content...
 *     <template #context> <ContextPanel v-if="selected" ... /> </template>
 *   </CommandLayout>
 *
 * Navigation comes from useNavigation() (navigation.js), so the staff sidebar always
 * matches the role lists you already maintain. The dark theme is scoped with
 * data-theme="command" on the wrapper only.
 */
import StatusBar from '@/Components/StatusBar.vue';
import { groupNav, useNavigation } from '@/navigation';
import { syncManifest, useInstallPrompt } from '@/utils/useInstallPrompt';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, Download, LogOut, MoreHorizontal, Search, X } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, provide, ref } from 'vue';

defineProps({ alertCount: { type: Number, default: 0 } });

const page = usePage();
const user = computed(() => page.props.auth.user);

const ROLE_LABELS = {
    admin: 'Administrator',
    city_staff: 'City Hall Clerk',
    barangay_staff: 'Barangay Staff',
    treasury: 'Treasurer',
    mdrrmo: 'MDRRMO Dispatcher',
};
const roleLabel = computed(() => ROLE_LABELS[user.value?.role] ?? 'Staff');
const initials = computed(() =>
    (user.value?.name ?? 'S')
        .split(' ')
        .filter(Boolean)
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase(),
);

const { items, pinned, isActive } = useNavigation();

// A route missing from Ziggy (e.g. a renamed one) is skipped instead of crashing the whole frame
const routeExists = (name) => {
    try { return route().has(name); } catch { return false; }
};

const navItems = computed(() =>
    items.value
        .filter((i) => routeExists(i.route))
        .map((i) => ({ ...i, href: route(i.route), active: isActive(i) })),
);
const navSections = computed(() => groupNav(navItems.value));

// The few links pinned to the mobile bottom bar; everything else is reachable through search
const pinnedItems = computed(() =>
    pinned.value.map((p) => navItems.value.find((i) => i.key === p.key)).filter(Boolean),
);

// The bell goes to dispatch, but only for roles whose menu has it (a dead button helps nobody)
const alertsHref = computed(() => navItems.value.find((i) => i.route === 'dispatch.index')?.href ?? null);

const homeHref = computed(() => navItems.value.find((i) => i.key === 'dashboard')?.href ?? '/');

/* Panel reservation: ContextPanel flips this to true while it is mounted */
const panelOpen = ref(false);
provide('cc-panel-open', panelOpen);

/* Command palette (Ctrl/Cmd+K or "/"): search pages for now, records later */
const paletteOpen = ref(false);
const query = ref('');
const cursor = ref(0);
const input = ref(null);
const results = computed(() => {
    const q = query.value.trim().toLowerCase();
    return navItems.value.filter((i) => !q || i.label.toLowerCase().includes(q));
});

const palette = ref(null);
let opener = null;
const openPalette = async () => {
    opener = document.activeElement;
    paletteOpen.value = true;
    query.value = '';
    cursor.value = 0;
    await nextTick();
    input.value?.focus();
};
const closePalette = () => {
    paletteOpen.value = false;
    opener?.focus?.(); // back to whatever opened it
    opener = null;
};

// Keep Tab inside the open palette
const FOCUSABLE = 'a[href],button:not([disabled]):not([tabindex="-1"]),input:not([disabled])';
const trap = (e) => {
    if (e.key !== 'Tab' || !palette.value) return;
    const els = [...palette.value.querySelectorAll(FOCUSABLE)];
    if (!els.length) return;
    const first = els[0], last = els[els.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
};
const move = (d) => {
    if (!results.value.length) return;
    cursor.value = (cursor.value + d + results.value.length) % results.value.length;
};
const go = () => {
    const hit = results.value[cursor.value];
    if (hit) { closePalette(); router.visit(hit.href); } // a normal Inertia visit, not a full page reload
};

const onGlobalKey = (e) => {
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openPalette(); }
    else if (e.key === '/' && !typing && !paletteOpen.value) { e.preventDefault(); openPalette(); }
};
const { canInstall, isStandalone, install } = useInstallPrompt();

onMounted(() => {
    syncManifest(true);
    window.addEventListener('keydown', onGlobalKey);
});
onUnmounted(() => window.removeEventListener('keydown', onGlobalKey));
</script>

<template>
    <div data-theme="command" class="cc-root relative isolate min-h-screen text-[var(--cc-text)]">
        <a href="#cc-main"
           class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[60] focus:rounded-lg focus:bg-[#11182c] focus:px-3 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:ring-2 focus:ring-indigo-400">
            Skip to content
        </a>

        <!-- TOP COMMAND BAR: row 1 (3.5rem) + contextual page bar (2.75rem) = 6.25rem -->
        <header class="fixed inset-x-0 top-0 z-40 h-[6.25rem] bg-[#0c1122]/[0.97] text-slate-100">
            <!-- Signature NagaSync hairline along the top edge -->
            <div class="absolute inset-x-0 top-0 h-[2px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

            <div class="flex h-14 items-center gap-3 border-b border-white/[0.07] px-4">
                <Link :href="homeHref" class="flex shrink-0 items-center gap-2.5 font-bold tracking-tight md:w-16 lg:w-56">
                    <img src="/images/nagasync-logo.png" alt="NagaSync" class="h-8 w-8 shrink-0 rounded-xl bg-white object-contain p-0.5 shadow-[0_6px_16px_-6px_rgba(255,43,31,0.55)]" draggable="false" />
                    <span class="hidden items-center gap-2 lg:flex">
                        <span class="text-[15px] tracking-tight text-white">NagaSync</span>
                        <span class="rounded-md border border-indigo-400/25 bg-indigo-500/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-indigo-300">Ops</span>
                    </span>
                </Link>

                <!-- Search is the visual centerpiece -->
                <button type="button" @click="openPalette" aria-label="Ask, search, or run a command"
                        class="cc-search mx-auto max-w-xl">
                    <Search class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                    <span class="flex-1 truncate text-slate-400">Search pages, queues, or commands…</span>
                    <kbd class="cc-kbd hidden sm:inline">Ctrl K</kbd>
                </button>

                <div class="flex shrink-0 items-center gap-2">
                    <button v-if="canInstall && !isStandalone" type="button" @click="install"
                            class="hidden items-center gap-1.5 rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-2.5 py-1.5 text-xs font-semibold text-indigo-200 transition hover:bg-indigo-500/25 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 md:inline-flex">
                        <Download class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Install app</span>
                    </button>

                    <span class="hidden items-center gap-1.5 rounded-full border border-white/10 bg-white/[0.04] px-2.5 py-1 text-[11px] font-semibold text-slate-300 xl:inline-flex">
                        <span class="h-1.5 w-1.5 rounded-full bg-indigo-400" aria-hidden="true"></span>
                        {{ roleLabel }}
                    </span>

                    <Link v-if="alertsHref" :href="alertsHref" :aria-label="alertCount ? `${alertCount} alerts, open dispatch` : 'Alerts, open dispatch'"
                          class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-transparent text-slate-300 transition hover:border-white/10 hover:bg-white/[0.06] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                        <Bell class="h-4 w-4" aria-hidden="true" />
                        <span v-if="alertCount" class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold tabular-nums text-white">
                            {{ alertCount > 99 ? '99+' : alertCount }}
                        </span>
                    </Link>

                    <div class="hidden items-center gap-2.5 border-l border-white/[0.08] pl-3 sm:flex">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-500/20 text-xs font-bold text-indigo-200 ring-1 ring-inset ring-indigo-400/25">
                            {{ initials }}
                        </span>
                        <div class="text-left leading-tight">
                            <p class="max-w-[10rem] truncate text-xs font-semibold text-slate-100">{{ user?.name }}</p>
                            <p class="text-[11px] text-slate-400">{{ roleLabel }}</p>
                        </div>
                    </div>

                    <Link :href="route('logout')" method="post" as="button" aria-label="Log out"
                          class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-transparent text-slate-400 transition hover:border-white/10 hover:bg-white/[0.06] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                        <LogOut class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>

            <!-- Contextual workspace title bar -->
            <div class="flex h-11 items-center justify-between gap-4 border-b border-white/[0.07] bg-[#090d1a]/70 px-4 md:pl-24 lg:pl-64">
                <div class="flex min-w-0 flex-1 items-center gap-2 overflow-hidden text-sm font-semibold tracking-tight text-slate-100 [&_*]:!m-0 [&_*]:!text-sm [&_*]:!font-semibold [&_*]:!leading-none [&_*]:!text-slate-100">
                    <slot name="header" />
                </div>
                <div v-if="$slots['header-actions']" class="flex shrink-0 items-center gap-2">
                    <slot name="header-actions" />
                </div>
            </div>
        </header>

        <!-- LEFT NAVIGATION: grouped sections on lg, icon rail on md, bottom tabs below md -->
        <nav data-testid="sidenav" aria-label="Main"
             class="fixed inset-y-0 left-0 top-[6.25rem] bottom-8 z-30 hidden w-20 flex-col gap-3 overflow-y-auto border-r border-white/[0.07] bg-[#0c1122] px-2.5 py-3 md:flex lg:w-60">
            <div v-for="(section, sIdx) in navSections" :key="section.label" class="space-y-1">
                <p v-if="section.label"
                   :class="['hidden px-2.5 pb-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500 lg:block', sIdx > 0 ? 'pt-2' : '']">
                    {{ section.label }}
                </p>
                <div v-if="sIdx > 0" class="mx-2 my-1.5 h-px bg-white/[0.07] lg:hidden" aria-hidden="true"></div>
                <Link v-for="item in section.items" :key="item.key" :href="item.href"
                      :aria-current="item.active ? 'page' : undefined"
                      :title="item.label"
                      :class="['cc-nav md:h-auto md:flex-col md:gap-1 md:px-1 md:py-2 md:text-[10px] lg:h-9 lg:flex-row lg:gap-2.5 lg:px-2.5 lg:py-0 lg:text-[13px]']">
                    <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate md:max-w-full md:text-center lg:text-left">{{ item.label }}</span>
                </Link>
            </div>
        </nav>

        <nav data-testid="bottom-nav" aria-label="Main (mobile)"
             class="fixed inset-x-0 bottom-0 z-30 flex border-t border-white/[0.08] bg-[#0c1122] md:hidden">
            <Link v-for="item in pinnedItems" :key="item.key" :href="item.href"
                  :aria-current="item.active ? 'page' : undefined"
                  :class="['flex flex-1 flex-col items-center gap-0.5 py-2 text-[10px] font-medium',
                           item.active ? 'text-indigo-300' : 'text-slate-400']">
                <component :is="item.icon" class="h-5 w-5" aria-hidden="true" />
                {{ item.label }}
            </Link>
            <button type="button" @click="openPalette"
                    class="flex flex-1 flex-col items-center gap-0.5 py-2 text-[10px] font-medium text-slate-400">
                <MoreHorizontal class="h-5 w-5" aria-hidden="true" />
                More
            </button>
        </nav>

        <!-- MAIN WORKSPACE: makes room for the context panel on xl -->
        <main id="cc-main" tabindex="-1"
              :class="['min-h-screen px-4 pb-24 pt-[7.75rem] transition-[padding] duration-200 focus:outline-none md:pb-14 md:pl-24 lg:pl-64 lg:pr-8 motion-reduce:transition-none',
                       panelOpen ? 'xl:pr-[28rem]' : 'xl:pr-8']">
            <slot />
        </main>

        <!-- RIGHT CONTEXT PANEL (pages mount <ContextPanel> here only while something is selected) -->
        <slot name="context" />

        <StatusBar :role-label="roleLabel" />

        <!-- COMMAND PALETTE -->
        <div v-if="paletteOpen" class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-[14vh]" role="dialog" aria-modal="true" aria-label="Command palette"
             @keydown.esc.stop="closePalette" @keydown="trap">
            <button type="button" tabindex="-1" aria-label="Close search" class="absolute inset-0 bg-black/65" @click="closePalette"></button>
            <div ref="palette" class="relative w-full max-w-xl overflow-hidden rounded-2xl border border-white/15 bg-[#11182c] text-slate-100 shadow-[0_30px_80px_-20px_rgba(0,0,0,0.85)]">
                <div class="h-[2px] bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>
                <div class="flex items-center gap-3 border-b border-white/[0.08] px-4">
                    <Search class="h-4 w-4 text-slate-400" aria-hidden="true" />
                    <input ref="input" v-model="query" type="text" placeholder="Jump to a page or desk…" aria-label="Search"
                           class="h-12 flex-1 border-0 bg-transparent text-sm text-slate-100 placeholder:text-slate-500 focus:outline-none focus:ring-0"
                           @input="cursor = 0"
                           @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                           @keydown.enter.prevent="go" @keydown.esc.stop="closePalette" />
                    <button type="button" aria-label="Close search" @click="closePalette"
                            class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-white/[0.08] hover:text-white">
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
                <ul class="max-h-72 overflow-y-auto p-2" role="listbox">
                    <li v-for="(r, i) in results" :key="r.key" role="option" :aria-selected="i === cursor">
                        <Link :href="r.href" @click="paletteOpen = false"
                              :class="['flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition',
                                       i === cursor ? 'bg-indigo-500/20 font-semibold text-white ring-1 ring-inset ring-indigo-400/30' : 'text-slate-300 hover:bg-white/[0.05]']">
                            <component :is="r.icon" class="h-4 w-4 shrink-0 text-indigo-300" aria-hidden="true" />
                            <span>{{ r.label }}</span>
                        </Link>
                    </li>
                    <li v-if="!results.length" class="px-3 py-6 text-center text-sm text-slate-400">No matching pages.</li>
                </ul>
                <div class="flex items-center justify-between border-t border-white/[0.08] bg-[#0c1122] px-4 py-2 text-[11px] text-slate-500">
                    <span>Use <kbd class="cc-kbd">↑</kbd> <kbd class="cc-kbd">↓</kbd> to navigate</span>
                    <span><kbd class="cc-kbd">↵</kbd> to open · <kbd class="cc-kbd">Esc</kbd> to close</span>
                </div>
            </div>
        </div>
    </div>
</template>