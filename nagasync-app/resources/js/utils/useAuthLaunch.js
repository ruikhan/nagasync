import { ref } from 'vue';

/**
 * Coordinates the full-screen Flutter-style "zoom-out" NagaSync logo launch
 * transition when directing into the app after Sign In or Register.
 *
 * Phases:
 *   - 'idle'     : overlay hidden
 *   - 'entering' : full-bleed obsidian curtain + prominent logo hold while auth request completes
 *   - 'exiting'  : logo smoothly zooms out (shrinks & fades) as curtain dissolves over the new page
 */
export const authLaunchPhase = ref('idle');
export const authLaunchLabel = ref('Welcome back');

const STORAGE_KEY = 'ns_auth_launch';
const MIN_HOLD_MS = 380;
const EXIT_DURATION_MS = 720;
const SAFETY_TIMEOUT_MS = 8000;

let enteredAt = 0;
let holdTimer = null;
let exitTimer = null;
let safetyTimer = null;

function clearTimers() {
    if (holdTimer) { clearTimeout(holdTimer); holdTimer = null; }
    if (exitTimer) { clearTimeout(exitTimer); exitTimer = null; }
    if (safetyTimer) { clearTimeout(safetyTimer); safetyTimer = null; }
}

function prefersReducedMotion() {
    return typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function clearStorage() {
    try { sessionStorage.removeItem(STORAGE_KEY); } catch { /* ignore */ }
}

export function beginAuthTransition(label = 'Welcome back') {
    if (prefersReducedMotion()) return;
    clearTimers();
    authLaunchLabel.value = label;
    authLaunchPhase.value = 'entering';
    enteredAt = performance.now();

    try { sessionStorage.setItem(STORAGE_KEY, label); } catch { /* ignore */ }

    safetyTimer = setTimeout(() => {
        cancelAuthTransition();
    }, SAFETY_TIMEOUT_MS);
}

export function playAuthZoomOut() {
    clearStorage();
    if (prefersReducedMotion() || authLaunchPhase.value === 'idle' || authLaunchPhase.value === 'exiting') return;
    if (safetyTimer) { clearTimeout(safetyTimer); safetyTimer = null; }

    const elapsed = performance.now() - enteredAt;
    const wait = Math.max(0, MIN_HOLD_MS - elapsed);

    holdTimer = setTimeout(() => {
        holdTimer = null;
        authLaunchPhase.value = 'exiting';
        exitTimer = setTimeout(() => {
            exitTimer = null;
            authLaunchPhase.value = 'idle';
        }, EXIT_DURATION_MS);
    }, wait);
}

export function cancelAuthTransition() {
    clearTimers();
    clearStorage();
    authLaunchPhase.value = 'idle';
}

export function consumePendingAuthLaunch() {
    if (prefersReducedMotion()) {
        clearStorage();
        return;
    }
    let saved = null;
    try { saved = sessionStorage.getItem(STORAGE_KEY); } catch { return; }
    if (!saved) return;
    clearStorage();
    authLaunchLabel.value = saved;
    authLaunchPhase.value = 'entering';
    enteredAt = performance.now();
    playAuthZoomOut();
}
