<script setup>
/**
 * The "request a document" popup: a full-height bottom sheet on phones, a centred dialog on larger
 * screens. It wraps RequestDocumentForm, so it asks for exactly what the Documents page asks for.
 */
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import RequestDocumentForm from '@/Components/RequestDocumentForm.vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, BadgeCheck, X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    data: { type: Object, required: true }, // the same payload RequestDocumentForm takes
    type: { type: String, default: null }, // document type to start on
    resumeFor: { type: String, default: null }, // request that needs this one (prerequisite flow)
    showTrackLink: { type: Boolean, default: true }, // hide it on the page that already is the tracker
});
const emit = defineEmits(['close', 'submitted']);

const dialog = ref(null);
const doneEl = ref(null);
const formRef = ref(null);
const done = ref(null); // { type, resumeFor, trackingNumber } once the request was sent
const discarding = ref(false);
const formKey = ref(0); // a fresh form every time the popup opens
let opener = null;

const lockScroll = (on) => document.documentElement.classList.toggle('overflow-hidden', on);

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        opener = document.activeElement;
        done.value = null;
        discarding.value = false;
        formKey.value++;
        lockScroll(true);
        await nextTick();
        dialog.value?.focus();
    } else {
        lockScroll(false);
        opener?.focus?.();
        opener = null;
    }
}, { immediate: true });

onBeforeUnmount(() => lockScroll(false));

// After sending, move focus to the confirmation so screen readers announce it
watch(done, async (v) => {
    if (!v) return;
    await nextTick();
    doneEl.value?.focus();
});

function requestClose() {
    if (!done.value && formRef.value?.dirty) {
        discarding.value = true;
        return;
    }
    emit('close');
}
function onSubmitted(result) {
    done.value = result;
    emit('submitted', result);
}
function discard() {
    discarding.value = false;
    emit('close');
}

// Keep Tab inside the dialog
const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
function trap(e) {
    if (e.key !== 'Tab' || !dialog.value) return;
    const els = [...dialog.value.querySelectorAll(FOCUSABLE)];
    if (!els.length) {
        e.preventDefault();
        return;
    }
    const first = els[0];
    const last = els[els.length - 1];
    const active = document.activeElement;
    if (e.shiftKey && (active === first || active === dialog.value)) {
        e.preventDefault();
        last.focus();
    } else if (!e.shiftKey && active === last) {
        e.preventDefault();
        first.focus();
    }
}
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-6" @keydown.esc.stop.prevent="requestClose">
            <button type="button" tabindex="-1" aria-label="Close" class="absolute inset-0 bg-[#0c0820]/50 backdrop-blur-xl transition-opacity" @click="requestClose"></button>

            <Transition appear
                        enter-active-class="transition duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                        enter-from-class="translate-y-6 opacity-0 sm:translate-y-2 sm:scale-[0.97]"
                        enter-to-class="translate-y-0 opacity-100 sm:scale-100">
                <div ref="dialog" role="dialog" aria-modal="true" aria-labelledby="request-modal-title" tabindex="-1"
                     class="relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-[2rem] border border-white/80 bg-[#f5f6fa] text-ns-ink shadow-[0_32px_90px_-20px_rgba(12,8,32,0.65)] ring-1 ring-black/[0.06] focus:outline-none sm:max-w-2xl sm:rounded-[2rem]"
                     @keydown="trap">
                    <!-- Top Naga gradient hairline -->
                    <div class="h-1 shrink-0 bg-[linear-gradient(90deg,#7C3AAE_0%,#FF2B1F_55%,#FDAB4B_100%)]" aria-hidden="true"></div>

                    <!-- Mobile sheet grabber -->
                    <div class="flex justify-center bg-white/95 pt-2 sm:hidden" aria-hidden="true">
                        <span class="h-1 w-10 rounded-full bg-slate-300/90"></span>
                    </div>

                    <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200/80 bg-white/95 px-5 py-3.5 backdrop-blur-xl sm:px-6">
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-ns-violet">
                                {{ done ? 'Confirmation' : 'NagaSync Application' }}
                            </p>
                            <h2 id="request-modal-title" class="truncate text-lg font-extrabold tracking-tight text-ns-ink sm:text-xl">
                                {{ done ? 'Request submitted' : 'Request a document' }}
                            </h2>
                        </div>
                        <button type="button" aria-label="Close" @click="requestClose"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100/90 text-slate-500 ring-1 ring-slate-200/80 transition hover:bg-slate-200/80 hover:text-ns-ink active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </header>

                    <!-- `relative` matters: sr-only file inputs stay contained in this scroll region -->
                    <div class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] sm:p-6">
                        <!-- Sent -->
                        <div v-if="done" ref="doneEl" role="status" tabindex="-1" class="rounded-[1.5rem] border border-slate-200/80 bg-white px-5 py-7 text-center shadow-sm focus:outline-none">
                            <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-[1.25rem] bg-emerald-100 text-emerald-600 shadow-sm">
                                <BadgeCheck class="h-9 w-9" aria-hidden="true" />
                            </span>
                            <h3 class="mt-4 text-xl font-extrabold tracking-tight text-ns-ink">Request submitted!</h3>
                            <p class="mx-auto mt-1.5 max-w-sm text-sm text-slate-600">
                                Staff will verify your attachments. Follow live progress anytime inside <strong>Activity</strong>.
                            </p>
                            <div v-if="done.trackingNumber" class="mx-auto mt-4 max-w-xs rounded-2xl border border-slate-200/80 bg-[#f5f6fa] p-3.5">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tracking number</p>
                                <p class="mt-1 select-all font-mono text-base font-extrabold tracking-wide text-ns-navy">{{ done.trackingNumber }}</p>
                            </div>
                            <p v-if="done.resumeFor" class="mx-auto mt-3 max-w-sm rounded-2xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
                                Once it is approved, come back and continue your <strong>{{ done.resumeFor }}</strong>.
                            </p>
                            <div class="mt-6 flex flex-col gap-2.5 sm:flex-row sm:justify-center">
                                <Link v-if="showTrackLink" :href="route('documents.index')"
                                      class="inline-flex items-center justify-center gap-1.5 rounded-2xl bg-[linear-gradient(110deg,#7C3AAE_0%,#FF2B1F_65%,#FDAB4B_100%)] px-6 py-3 text-sm font-bold text-white shadow-[0_10px_24px_-8px_rgba(255,43,31,0.55)] transition hover:brightness-105 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2">
                                    Track in Activity <ArrowRight class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <button type="button" @click="emit('close')"
                                        class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-slate-100/80 px-6 py-3 text-sm font-bold text-ns-ink transition hover:bg-slate-200/70 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                                    Done
                                </button>
                            </div>
                        </div>

                        <RequestDocumentForm v-else :key="formKey" ref="formRef" embedded :data="data" :initial-type="type"
                                             :initial-resume-for="resumeFor" @submitted="onSubmitted" />
                    </div>
                </div>
            </Transition>

            <ConfirmDialog :open="discarding" title="Discard this request?"
                           message="What you filled in and attached will be lost."
                           confirm-label="Discard" cancel-label="Keep editing" tone="danger"
                           @confirm="discard" @cancel="discarding = false" />
        </div>
    </Teleport>
</template>
