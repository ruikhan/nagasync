import { onMounted, onUnmounted, ref } from 'vue';

// Module-level store so any component mounted after `beforeinstallprompt` still sees it.
const deferredPrompt = ref(null);
const canInstall = ref(false);
const isStandalone = ref(false);
let bound = false;

function checkStandalone() {
    if (typeof window === 'undefined') return false;
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function onBeforeInstallPrompt(e) {
    e.preventDefault();
    deferredPrompt.value = e;
    canInstall.value = true;
}

function onAppInstalled() {
    deferredPrompt.value = null;
    canInstall.value = false;
    isStandalone.value = true;
}

function bindOnce() {
    if (bound || typeof window === 'undefined') return;
    bound = true;
    isStandalone.value = checkStandalone();
    window.addEventListener('beforeinstallprompt', onBeforeInstallPrompt);
    window.addEventListener('appinstalled', onAppInstalled);
}

/**
 * Keep the active <link rel="manifest"> and theme-color aligned with the active shell
 * after client-side Inertia logins without requiring a full page reload.
 */
export function syncManifest(isOps) {
    if (typeof document === 'undefined') return;
    const href = isOps ? '/manifest-ops.webmanifest' : '/manifest.webmanifest';
    const color = isOps ? '#0c1122' : '#1B1340';

    const link = document.querySelector('link[rel="manifest"]');
    if (link && link.getAttribute('href') !== href) {
        link.setAttribute('href', href);
    }

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta && meta.getAttribute('content') !== color) {
        meta.setAttribute('content', color);
    }
}

export function useInstallPrompt() {
    let mql = null;
    const onModeChange = () => { isStandalone.value = checkStandalone(); };

    onMounted(() => {
        bindOnce();
        isStandalone.value = checkStandalone();
        mql = window.matchMedia('(display-mode: standalone)');
        mql.addEventListener?.('change', onModeChange);
    });

    onUnmounted(() => {
        mql?.removeEventListener?.('change', onModeChange);
    });

    async function install() {
        if (!deferredPrompt.value) return false;
        deferredPrompt.value.prompt();
        const choice = await deferredPrompt.value.userChoice;
        if (choice?.outcome === 'accepted') {
            deferredPrompt.value = null;
            canInstall.value = false;
            return true;
        }
        return false;
    }

    return { canInstall, isStandalone, install };
}
