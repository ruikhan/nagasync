<script setup>
/**
 * Camera QR scanner for the counter. Opens as a dialog, reads the resident's QR code and emits
 * `detect` with the text it holds (the page turns that into a tracking number). Needs a secure page
 * (https, or localhost while developing) and the camera permission; "Choose a photo" is the fallback
 * for a computer without a camera.
 *
 *   <QrScanner v-if="scanning" @detect="onScanned" @close="scanning = false" />
 *
 * Accessible: focus moves into the dialog and is trapped there, Esc closes it, and focus returns to the
 * button that opened it. The camera is always switched off when the dialog closes.
 */
import { decodeImageData, hasNativeDetector } from '@/utils/qr';
import { Camera, ImageUp, X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const emit = defineEmits(['detect', 'close']);

const dialog = ref(null);
const video = ref(null);
const state = ref('starting'); // starting | scanning | error
const message = ref('');
const reading = ref(false); // a photo is being read

const INTERVAL = 150; // ms between looks at the camera
const MAX_WIDTH = 640; // frames are scaled down before decoding: faster, and a QR code survives it

let stream = null;
let timer = null;
let stopped = false;
let detector = null;
let canvas = null;
let opener = null;

function stop() {
    stopped = true;
    clearTimeout(timer);
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
}

function finish(text) {
    if (stopped) return;
    stop();
    navigator.vibrate?.(80);
    emit('detect', text);
}

function frameData(source, w, h) {
    const scale = Math.min(1, MAX_WIDTH / w);
    canvas ??= document.createElement('canvas');
    canvas.width = Math.round(w * scale);
    canvas.height = Math.round(h * scale);
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    return ctx.getImageData(0, 0, canvas.width, canvas.height);
}

async function look() {
    if (stopped) return;
    const v = video.value;
    try {
        if (v && v.readyState >= 2 && v.videoWidth) {
            let text = null;
            if (detector) {
                const found = await detector.detect(v);
                text = found[0]?.rawValue || null;
            } else {
                text = await decodeImageData(frameData(v, v.videoWidth, v.videoHeight));
            }
            if (text) return finish(text);
        }
    } catch {
        // one bad frame is not worth stopping for
    }
    if (!stopped) timer = setTimeout(look, INTERVAL);
}

const ERRORS = {
    NotAllowedError: 'Camera access was blocked. Allow the camera for this site in your browser, then try again.',
    NotFoundError: 'No camera was found on this device. Choose a photo of the QR code instead, or type the tracking number.',
    NotReadableError: 'The camera is being used by another app. Close it and try again.',
};

async function start() {
    stopped = false;
    state.value = 'starting';
    message.value = '';
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        state.value = 'error';
        message.value = 'The camera only works on a secure (https) page. Choose a photo of the QR code instead, or type the tracking number.';
        return;
    }
    try {
        if (hasNativeDetector() && !detector) detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        if (stopped) { stop(); return; } // closed while the permission prompt was open
        await nextTick();
        video.value.srcObject = stream;
        await video.value.play();
        state.value = 'scanning';
        timer = setTimeout(look, INTERVAL);
    } catch (e) {
        stop();
        state.value = 'error';
        message.value = ERRORS[e?.name] ?? 'The camera could not be started. Choose a photo of the QR code instead, or type the tracking number.';
    }
}

// Fallback: a photo of the QR code (or a screenshot of it)
async function onPhoto(e) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    reading.value = true;
    try {
        const bitmap = await createImageBitmap(file);
        const text = await decodeImageData(frameData(bitmap, bitmap.width, bitmap.height), { both: true });
        bitmap.close?.();
        if (text) return finish(text);
        state.value = 'error';
        message.value = 'No QR code was found in that photo. Try a sharper, closer photo.';
    } catch {
        state.value = 'error';
        message.value = 'That file could not be read. Choose a photo (JPG or PNG).';
    } finally {
        reading.value = false;
    }
}

// Keep Tab inside the dialog
const FOCUSABLE = 'button:not([disabled]),input:not([disabled]),[tabindex]:not([tabindex="-1"])';
function trap(e) {
    if (e.key !== 'Tab' || !dialog.value) return;
    const els = [...dialog.value.querySelectorAll(FOCUSABLE)];
    if (!els.length) return;
    const first = els[0];
    const last = els[els.length - 1];
    if (e.shiftKey && (document.activeElement === first || document.activeElement === dialog.value)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
}

onMounted(async () => {
    opener = document.activeElement;
    document.documentElement.classList.add('overflow-hidden');
    await nextTick();
    dialog.value?.focus();
    start();
});
onBeforeUnmount(() => {
    stop();
    document.documentElement.classList.remove('overflow-hidden');
    opener?.focus?.();
});
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-[55] flex items-center justify-center px-4" @keydown.esc.stop.prevent="emit('close')">
            <button type="button" tabindex="-1" aria-label="Close scanner" class="absolute inset-0 bg-[#0e1026]/65 backdrop-blur-md" @click="emit('close')"></button>

            <div ref="dialog" role="dialog" aria-modal="true" aria-labelledby="qr-title" tabindex="-1" @keydown="trap"
                 class="mac-window ns-sheet-enter relative w-full max-w-md overflow-hidden rounded-[1.75rem] p-5 shadow-mac-sheet focus:outline-none">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="qr-title" class="text-lg font-bold text-ns-ink">Scan QR code</h2>
                    <button type="button" aria-label="Close scanner" @click="emit('close')"
                            class="flex h-9 w-9 items-center justify-center rounded-full text-slate-500 hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <!-- Camera -->
                <div class="relative mt-4 aspect-square overflow-hidden rounded-2xl bg-ns-ink">
                    <video ref="video" muted playsinline class="h-full w-full object-cover" aria-label="Camera view"></video>
                    <div v-if="state === 'scanning'" class="pointer-events-none absolute inset-[18%]" aria-hidden="true">
                        <span class="absolute left-0 top-0 h-8 w-8 rounded-tl-xl border-l-4 border-t-4 border-white"></span>
                        <span class="absolute right-0 top-0 h-8 w-8 rounded-tr-xl border-r-4 border-t-4 border-white"></span>
                        <span class="absolute bottom-0 left-0 h-8 w-8 rounded-bl-xl border-b-4 border-l-4 border-white"></span>
                        <span class="absolute bottom-0 right-0 h-8 w-8 rounded-br-xl border-b-4 border-r-4 border-white"></span>
                    </div>
                    <div v-if="state !== 'scanning'" class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-6 text-center text-sm text-white/80">
                        <Camera class="h-8 w-8" aria-hidden="true" />
                        <span v-if="state === 'starting'">Starting the camera…</span>
                    </div>
                </div>

                <p v-if="state === 'error'" role="alert" class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ message }}</p>
                <p v-else role="status" class="mt-3 text-center text-sm text-slate-600">
                    {{ state === 'scanning' ? "Hold the resident's QR code steady inside the square." : 'Allow the camera if your browser asks.' }}
                </p>

                <div class="mt-4 flex flex-wrap justify-between gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-violet/10 px-4 py-2 text-sm font-semibold text-ns-navy transition hover:bg-ns-violet/20 focus-within:ring-2 focus-within:ring-ns-violet">
                        <ImageUp class="h-4 w-4" aria-hidden="true" /> {{ reading ? 'Reading…' : 'Choose a photo' }}
                        <input type="file" accept="image/*" class="sr-only" :disabled="reading" @change="onPhoto" />
                    </label>
                    <div class="flex gap-2">
                        <button v-if="state === 'error'" type="button" @click="start"
                                class="rounded-xl bg-ns-violet px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2">
                            Try the camera again
                        </button>
                        <button type="button" @click="emit('close')"
                                class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-ns-mist hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>