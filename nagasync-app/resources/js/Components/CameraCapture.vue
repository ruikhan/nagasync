<script setup>
/**
 * Live camera capture for a requirement (e.g. the 1x1 photo). There is no file picker:
 * the resident takes the photo in the browser, cropped to a square and sent as a JPEG.
 *
 *   <CameraCapture :file="form.files[r.id]" @captured="(f) => ..." @cleared="() => ..." />
 *
 * `file` is the parent's current photo (so the preview survives a re-render).
 * With `allow-fallback`, a resident whose camera is blocked or missing may pick a photo instead.
 * Browsers only allow the camera on https:// or localhost.
 */
import { Camera, RefreshCw, Upload } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    file: { type: [File, null], default: null },
    allowFallback: { type: Boolean, default: false },
    facing: { type: String, default: 'user' }, // 'user' = front camera, 'environment' = back camera
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['captured', 'cleared']);

const video = ref(null);
const stream = ref(null);
const live = ref(false);
const starting = ref(false);
const error = ref('');
const previewUrl = ref(null);

// Preview whatever file the parent holds
watch(() => props.file, (f) => {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
    previewUrl.value = f ? URL.createObjectURL(f) : null;
}, { immediate: true });

function stop() {
    stream.value?.getTracks().forEach((t) => t.stop());
    stream.value = null;
    live.value = false;
}
onBeforeUnmount(() => {
    stop();
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
});

async function start() {
    error.value = '';
    if (!navigator.mediaDevices?.getUserMedia) {
        error.value = window.isSecureContext ? 'This browser cannot open the camera.' : 'The camera needs a secure (https) connection.';
        return;
    }
    starting.value = true;
    try {
        stream.value = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: props.facing, width: { ideal: 1280 }, height: { ideal: 1280 } },
            audio: false,
        });
        live.value = true;
        await nextTick();
        video.value.srcObject = stream.value;
        await video.value.play();
    } catch (e) {
        stop();
        error.value = e?.name === 'NotAllowedError'
            ? 'Camera permission was denied. Allow it in your browser settings, then try again.'
            : 'No camera was found on this device.';
    } finally {
        starting.value = false;
    }
}

function snap() {
    const v = video.value;
    if (!v?.videoWidth) return;
    const side = Math.min(v.videoWidth, v.videoHeight); // centre square: it is a 1x1 photo
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = Math.min(side, 800);
    canvas.getContext('2d').drawImage(v, (v.videoWidth - side) / 2, (v.videoHeight - side) / 2, side, side, 0, 0, canvas.width, canvas.height);
    canvas.toBlob((blob) => {
        if (!blob) { error.value = 'Could not take the photo. Please try again.'; return; }
        stop();
        emit('captured', new File([blob], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' }));
    }, 'image/jpeg', 0.9);
}

function retake() {
    emit('cleared');
    start();
}

function pick(e) {
    const f = e.target.files[0];
    if (f) emit('captured', f);
    e.target.value = '';
}
</script>

<template>
    <div class="space-y-2.5">
        <!-- Live viewfinder -->
        <div v-if="live" class="space-y-3 rounded-2xl border border-ns-mist bg-ns-canvas p-3">
            <div class="relative mx-auto aspect-square w-full max-w-xs overflow-hidden rounded-2xl bg-black ring-2 ring-ns-violet/30">
                <video ref="video" playsinline muted class="h-full w-full -scale-x-100 object-cover"></video>
                <div class="pointer-events-none absolute inset-4 rounded-xl border border-dashed border-white/50" aria-hidden="true"></div>
            </div>
            <div class="flex justify-center gap-2">
                <button type="button" @click="snap"
                        class="inline-flex items-center gap-2 rounded-xl bg-ns-coral px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:brightness-95 active:scale-95">
                    <Camera class="h-4 w-4" aria-hidden="true" /> Take photo
                </button>
                <button type="button" @click="stop" class="rounded-xl border border-ns-mist bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-ns-mist">Cancel</button>
            </div>
        </div>

        <!-- Captured photo -->
        <div v-else-if="previewUrl" class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-white p-2.5">
            <div class="flex items-center gap-3">
                <img :src="previewUrl" alt="Your photo" class="h-16 w-16 rounded-xl object-cover ring-1 ring-ns-mist" />
                <div>
                    <p class="text-xs font-bold text-ns-ink">1x1 Photo captured</p>
                    <p class="text-[11px] text-slate-500">Square JPEG ready to submit</p>
                </div>
            </div>
            <button type="button" :disabled="busy" @click="retake"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-ns-mist bg-ns-canvas px-3 py-2 text-xs font-bold text-ns-navy transition hover:bg-ns-mist disabled:opacity-50">
                <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" /> {{ busy ? 'Uploading…' : 'Retake' }}
            </button>
        </div>

        <!-- Not started -->
        <button v-else type="button" :disabled="starting || busy" @click="start"
                class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-ns-violet/35 bg-ns-canvas/60 px-4 py-3 text-xs font-bold text-ns-navy transition hover:border-ns-violet hover:bg-ns-mist/60 disabled:opacity-50 sm:text-sm">
            <Camera class="h-4 w-4 text-ns-violet" aria-hidden="true" /> {{ starting ? 'Opening camera…' : busy ? 'Uploading…' : 'Open camera for 1x1 photo' }}
        </button>

        <p v-if="error" role="alert" class="text-xs font-semibold text-red-600">{{ error }}</p>

        <label v-if="allowFallback && error" class="inline-flex cursor-pointer items-center gap-2 text-xs font-bold text-ns-violet underline sm:text-sm">
            <Upload class="h-4 w-4" aria-hidden="true" /> Upload a photo instead
            <input type="file" accept="image/jpeg,image/png" class="sr-only" @change="pick" />
        </label>
    </div>
</template>
