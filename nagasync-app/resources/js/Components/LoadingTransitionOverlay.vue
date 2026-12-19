<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import {
    authLaunchLabel,
    authLaunchPhase,
    cancelAuthTransition,
    consumePendingAuthLaunch,
    playAuthZoomOut,
} from '@/utils/useAuthLaunch';
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Dual-stage macOS / Safari navigation feedback:
 *   1. Instant top gradient progress rail on navigation start.
 *   2. Centered frosted macOS HUD bezel only if a server trip exceeds 160ms,
 *      keeping cached / prefetched transitions crisp and uninterrupted.
 */
const barVisible = ref(false);
const hudVisible = ref(false);
const HUD_DELAY_MS = 160;
const SAFETY_TIMEOUT_MS = 8000;

let delayTimer = null;
let safetyTimer = null;
const cleanups = [];

const clearTimers = () => {
    if (delayTimer) {
        clearTimeout(delayTimer);
        delayTimer = null;
    }
    if (safetyTimer) {
        clearTimeout(safetyTimer);
        safetyTimer = null;
    }
};

const isNavigationVisit = (visit) => {
    if (!visit) return false;
    if (visit.prefetch) return false;
    if (visit.headers?.['X-NS-Silent'] === '1') return false;
    if (visit.only?.length && visit.preserveState) return false;

    const method = String(visit.method || 'get').toLowerCase();
    const pathname = visit.url?.pathname || '';
    return method === 'get' || pathname.endsWith('/logout');
};

const show = () => {
    clearTimers();
    barVisible.value = true;
    delayTimer = setTimeout(() => {
        hudVisible.value = true;
        delayTimer = null;
    }, HUD_DELAY_MS);

    safetyTimer = setTimeout(() => {
        barVisible.value = false;
        hudVisible.value = false;
    }, SAFETY_TIMEOUT_MS);
};

const hide = () => {
    clearTimers();
    barVisible.value = false;
    hudVisible.value = false;
};

onMounted(() => {
    consumePendingAuthLaunch();
    cleanups.push(
        router.on('start', (event) => {
            if (authLaunchPhase.value !== 'idle') return;
            if (isNavigationVisit(event?.detail?.visit)) {
                show();
            }
        }),
        router.on('success', () => {
            hide();
            if (authLaunchPhase.value === 'entering') {
                playAuthZoomOut();
            }
        }),
        router.on('finish', () => hide()),
        router.on('error', () => {
            hide();
            if (authLaunchPhase.value === 'entering') cancelAuthTransition();
        }),
        router.on('invalid', () => {
            hide();
            if (authLaunchPhase.value === 'entering') cancelAuthTransition();
        }),
        router.on('exception', () => {
            hide();
            if (authLaunchPhase.value === 'entering') cancelAuthTransition();
        }),
    );
});

onUnmounted(() => {
    clearTimers();
    cleanups.forEach((off) => off?.());
});
</script>

<template>
    <Teleport to="body">
        <!-- Top macOS Safari-style hairline shimmer progress bar -->
        <Transition
            enter-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-200"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="barVisible" aria-hidden="true" class="pointer-events-none fixed inset-x-0 top-0 z-[110] h-[2.5px] overflow-hidden bg-indigo-500/15">
                <div class="ns-loader-bar ns-spectrum-line h-full w-2/5 rounded-full"></div>
            </div>
        </Transition>

        <!-- Centered Apple HUD bezel (appears smoothly only on longer responses) -->
        <Transition
            enter-active-class="transition duration-200 ease-[cubic-bezier(0.16,1,0.3,1)] motion-reduce:transition-none"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-out motion-reduce:transition-none"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="hudVisible"
                role="status"
                aria-live="polite"
                aria-label="Loading page"
                class="ns-nav-backdrop fixed inset-0 z-[100] flex items-center justify-center bg-[#080c17]/35 px-6 backdrop-blur-md"
            >
                <div class="ns-loader-pop relative flex flex-col items-center rounded-[1.75rem] border border-white/25 bg-slate-900/80 px-7 py-6 text-white shadow-[0_32px_90px_-18px_rgba(8,12,23,0.75)] ring-1 ring-white/15 backdrop-blur-2xl">
                    <div class="relative flex h-20 w-20 items-center justify-center">
                        <span class="ns-loader-ring absolute -inset-1 rounded-[1.55rem] opacity-90 blur-[2px]" aria-hidden="true"></span>
                        <span class="ns-loader-ring absolute -inset-0.5 rounded-[1.45rem]" aria-hidden="true"></span>
                        <div class="ns-loader-logo relative flex h-full w-full items-center justify-center overflow-hidden rounded-[1.35rem] bg-white p-1.5 shadow-lg">
                            <img src="/images/nagasync-logo.png" alt="NagaSync" class="h-full w-full object-contain" draggable="false" />
                            <span class="ns-logo-sheen pointer-events-none absolute inset-0" aria-hidden="true"></span>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-col items-center gap-1.5">
                        <span class="text-xs font-semibold tracking-wide text-slate-100">Loading NagaSync…</span>
                        <div class="h-1 w-24 overflow-hidden rounded-full bg-white/15">
                            <div class="ns-loader-bar ns-spectrum-line h-full w-1/2 rounded-full"></div>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Post-login / post-register Flutter Zoom-Out Logo Launch Overlay -->
        <div
            v-if="authLaunchPhase !== 'idle'"
            role="status"
            aria-live="polite"
            :aria-label="authLaunchLabel"
            :class="[
                'pointer-events-none fixed inset-0 z-[120] flex flex-col items-center justify-center bg-[#050508] text-white',
                authLaunchPhase === 'exiting' ? 'ns-launch-curtain-exit' : 'opacity-100',
            ]"
        >
            <!-- Soft Plum-Cobalt Halo -->
            <div :class="[
                'pointer-events-none absolute left-1/2 top-1/2 h-80 w-80 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[radial-gradient(circle,rgba(130,92,167,0.42)_0%,rgba(41,87,234,0.18)_48%,transparent_76%)] blur-2xl transition-opacity duration-500',
                authLaunchPhase === 'exiting' ? 'opacity-0' : 'opacity-100',
            ]" aria-hidden="true"></div>

            <!-- Centered Logo: zooms in to prominent size while authenticating, then zooms out into the app -->
            <div :class="[
                'relative z-10',
                authLaunchPhase === 'exiting' ? 'ns-launch-logo-exit' : 'ns-launch-logo-enter',
            ]">
                <ApplicationLogo framed class="h-20 w-20 !rounded-[1.5rem] shadow-[0_26px_64px_-12px_rgba(130,92,167,0.68)]" />
            </div>

            <!-- Wordmark & status caption -->
            <div :class="[
                'relative z-10 mt-10 flex flex-col items-center transition-all duration-300',
                authLaunchPhase === 'exiting' ? 'translate-y-3 opacity-0' : 'translate-y-0 opacity-100',
            ]">
                <p class="text-xl font-extrabold tracking-[-0.03em] text-white">
                    Naga<span class="ns-spectrum-text">Sync</span>
                </p>
                <p class="mt-1 text-xs font-medium tracking-wide text-slate-400">{{ authLaunchLabel }}</p>
                <div class="mt-4 h-1 w-24 overflow-hidden rounded-full bg-white/10" aria-hidden="true">
                    <div class="ns-loader-bar ns-spectrum-line h-full w-1/2 rounded-full"></div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
