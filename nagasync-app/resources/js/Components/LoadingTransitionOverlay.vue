<script setup>
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Full-screen Apple-style blurred loading transition using the NagaSync logo.
 * Shows on page-to-page Inertia navigations while ignoring background live-data
 * polling and prefetch requests.
 */
const visible = ref(false);
const MIN_DISPLAY_MS = 260;
const SAFETY_TIMEOUT_MS = 8000;

let shownAt = 0;
let hideTimer = null;
let safetyTimer = null;
const cleanups = [];

const clearTimers = () => {
    if (hideTimer) {
        clearTimeout(hideTimer);
        hideTimer = null;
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
    shownAt = performance.now();
    visible.value = true;
    safetyTimer = setTimeout(() => {
        visible.value = false;
    }, SAFETY_TIMEOUT_MS);
};

const hide = () => {
    if (!visible.value) return;
    if (safetyTimer) {
        clearTimeout(safetyTimer);
        safetyTimer = null;
    }
    const elapsed = performance.now() - shownAt;
    const wait = Math.max(0, MIN_DISPLAY_MS - elapsed);
    if (wait === 0) {
        visible.value = false;
    } else {
        hideTimer = setTimeout(() => {
            visible.value = false;
            hideTimer = null;
        }, wait);
    }
};

onMounted(() => {
    cleanups.push(
        router.on('start', (event) => {
            if (isNavigationVisit(event?.detail?.visit)) {
                show();
            }
        }),
        router.on('finish', () => hide()),
        router.on('error', () => hide()),
        router.on('invalid', () => hide()),
        router.on('exception', () => hide()),
    );
});

onUnmounted(() => {
    clearTimers();
    cleanups.forEach((off) => off?.());
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="visible"
                role="status"
                aria-live="polite"
                aria-label="Loading page"
                class="ns-nav-backdrop fixed inset-0 z-[100] flex items-center justify-center bg-[#0f0b24]/45 px-6 backdrop-blur-2xl backdrop-saturate-150"
            >
                <!-- Ambient blurred brand glow -->
                <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                    <div class="ns-loader-orb absolute left-1/2 top-1/2 h-64 w-64 -translate-x-1/2 -translate-y-1/2 rounded-full opacity-55 blur-3xl"></div>
                </div>

                <!-- Centered Apple-style frosted pop-up stage -->
                <div class="ns-loader-pop relative flex flex-col items-center rounded-[2rem] border border-white/30 bg-white/15 px-8 py-7 shadow-[0_32px_90px_-18px_rgba(12,8,34,0.7)] ring-1 ring-white/20 backdrop-blur-2xl">
                    <!-- Rotating NagaSync spectrum halo + breathing logo -->
                    <div class="relative flex h-24 w-24 items-center justify-center sm:h-28 sm:w-28">
                        <span class="ns-loader-ring absolute -inset-1.5 rounded-[1.85rem] opacity-90 blur-[2px]" aria-hidden="true"></span>
                        <span class="ns-loader-ring absolute -inset-0.5 rounded-[1.7rem]" aria-hidden="true"></span>
                        <div class="ns-loader-logo relative flex h-full w-full items-center justify-center overflow-hidden rounded-[1.55rem] bg-white p-1.5 shadow-[0_14px_34px_-10px_rgba(15,12,41,0.55)]">
                            <img
                                src="/images/nagasync-logo.png"
                                alt="NagaSync"
                                class="h-full w-full object-contain"
                                draggable="false"
                            />
                            <span class="ns-logo-sheen pointer-events-none absolute inset-0" aria-hidden="true"></span>
                        </div>
                    </div>

                    <!-- Subtle Apple-style shimmer indicator -->
                    <div class="mt-5 flex flex-col items-center gap-2">
                        <span class="text-xs font-bold tracking-wide text-white/95 drop-shadow-sm">
                            Loading NagaSync…
                        </span>
                        <div class="h-1 w-28 overflow-hidden rounded-full bg-white/20">
                            <div class="ns-loader-bar h-full w-1/2 rounded-full bg-[linear-gradient(90deg,#facc15,#ff2b1f,#7c3aae,#3ccfe0)]"></div>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
