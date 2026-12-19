<script setup>
/**
 * Admin: who signs each barangay's certificates (Pages/Admin/Barangays/Index.vue).
 * Each barangay keeps the Punong Barangay's printed name and an optional signature image.
 */
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { AlertTriangle, Pencil, Search, Upload, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';

const props = defineProps({ barangays: { type: Array, default: () => [] } });

const q = ref('');
const list = computed(() => {
    const t = q.value.trim().toLowerCase();
    return t ? props.barangays.filter((b) => b.name.toLowerCase().includes(t)) : props.barangays;
});

// Certificates print without a name or signature when these are missing, so say how many need attention
const missingName = computed(() => props.barangays.filter((b) => !b.captain_name).length);
const missingSignature = computed(() => props.barangays.filter((b) => !b.has_signature).length);

const editing = ref(null);
const picked = ref(null); // object URL of the chosen image
const fileError = ref('');
const form = useForm({ captain_name: '', signature: null, remove_signature: false });

const revoke = () => { if (picked.value) URL.revokeObjectURL(picked.value); picked.value = null; };
onBeforeUnmount(revoke);

async function edit(b) {
    revoke();
    fileError.value = '';
    form.clearErrors();
    form.captain_name = b.captain_name ?? '';
    form.signature = null;
    form.remove_signature = false;
    editing.value = b.id;
    await nextTick();
    document.getElementById('cn-' + b.id)?.focus(); // start typing straight away
}
function cancel() {
    const id = editing.value;
    revoke();
    editing.value = null;
    nextTick(() => document.getElementById('edit-' + id)?.focus()); // keyboard users land back on Edit
}

function pick(e) {
    const f = e.target.files[0];
    revoke();
    fileError.value = '';
    form.signature = null;
    if (!f) return;
    if (!['image/png', 'image/jpeg'].includes(f.type)) { fileError.value = 'Use a PNG or JPG image.'; e.target.value = ''; return; }
    if (f.size > 1024 * 1024) { fileError.value = 'The image must be 1 MB or smaller.'; e.target.value = ''; return; }
    form.signature = f;
    form.remove_signature = false;
    picked.value = URL.createObjectURL(f);
}

const save = (b) => form.post(route('admin.barangays.update', b.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { revoke(); editing.value = null; nextTick(() => document.getElementById('edit-' + b.id)?.focus()); },
});

const field = 'mt-1 w-full rounded-xl border-ns-mist text-sm focus:border-ns-violet focus:ring-ns-violet';
</script>

<template>
    <Head title="Barangay signatories" />
    <AuthenticatedLayout>
        <template #header>Barangay signatories</template>

        <div class="mx-auto max-w-4xl space-y-5">
            <section class="mac-window rounded-3xl p-5 text-sm text-ns-ink">
                <h2 class="text-lg font-extrabold">Who signs the certificates</h2>
                <p class="mt-1">Each barangay's Punong Barangay name and signature are printed on its PDF certificates. A document keeps the signatory on file when it is approved, so changing the captain later does not alter documents already approved.</p>
                <ul class="mt-2 list-disc space-y-0.5 pl-5">
                    <li>Use a <strong>PNG with a transparent background</strong>, dark ink, about 600×200 px (at most 2500×1500 and 1 MB).</li>
                    <li>Upload only a signature the Punong Barangay has authorised for this use.</li>
                </ul>
            </section>

            <p v-if="missingName || missingSignature" role="status"
               class="flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                <span>
                    <template v-if="missingName"><strong>{{ missingName }}</strong> {{ missingName === 1 ? 'barangay has' : 'barangays have' }} no captain set. </template>
                    <template v-if="missingSignature"><strong>{{ missingSignature }}</strong> {{ missingSignature === 1 ? 'has' : 'have' }} no signature on file, so certificates print without one.</template>
                </span>
            </p>

            <label class="relative block">
                <span class="sr-only">Search barangays</span>
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                <input v-model="q" type="search" placeholder="Search barangay…"
                       class="w-full rounded-xl border-ns-mist py-2.5 pl-10 text-sm focus:border-ns-violet focus:ring-ns-violet" />
            </label>

            <p v-if="!list.length" class="rounded-2xl bg-white p-4 text-center text-sm text-slate-500 ring-1 ring-black/5">No barangay matches.</p>

            <article v-for="b in list" :key="b.id" class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-black/5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-lg font-bold text-ns-ink">Barangay {{ b.name }}</h3>
                        <p class="mt-0.5 text-sm" :class="b.captain_name ? 'text-slate-600' : 'text-amber-700'">
                            {{ b.captain_name || 'No captain set' }}
                            <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-bold"
                                  :class="b.has_signature ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'">
                                {{ b.has_signature ? 'Signature on file' : 'No signature' }}
                            </span>
                        </p>
                    </div>
                    <button v-if="editing !== b.id" :id="'edit-' + b.id" type="button" @click="edit(b)" :aria-label="`Edit Barangay ${b.name}`"
                            class="inline-flex items-center gap-2 rounded-xl bg-ns-violet/15 px-3.5 py-2 text-sm font-semibold text-ns-navy transition hover:bg-ns-violet/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                        <Pencil class="h-4 w-4" aria-hidden="true" /> Edit
                    </button>
                </div>

                <form v-if="editing === b.id" class="mt-4 space-y-4 border-t border-ns-mist pt-4" @submit.prevent="save(b)" @keydown.esc.stop="cancel">
                    <div>
                        <label :for="'cn-' + b.id" class="block text-sm font-semibold text-ns-ink">Punong Barangay (printed name)</label>
                        <input :id="'cn-' + b.id" v-model="form.captain_name" type="text" maxlength="120" placeholder="Hon. Juan D. Dela Cruz" :class="field" />
                        <p v-if="form.errors.captain_name" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.captain_name }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-ns-ink">Signature image</p>
                        <div class="mt-2 flex flex-wrap items-center gap-4">
                            <div class="flex h-24 w-56 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-[repeating-conic-gradient(#f3f4f6_0%_25%,#fff_0%_50%)] bg-[length:16px_16px]">
                                <img v-if="picked" :src="picked" alt="New signature" class="max-h-full max-w-full object-contain" />
                                <img v-else-if="b.has_signature && !form.remove_signature"
                                     :src="route('admin.barangays.signature', b.id) + '?v=' + b.version" alt="Current signature" class="max-h-full max-w-full object-contain" />
                                <span v-else class="text-xs text-slate-400">No signature</span>
                            </div>
                            <div class="space-y-2">
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-ns-violet/15 px-3.5 py-2 text-sm font-semibold text-ns-navy transition hover:bg-ns-violet/25 focus-within:ring-2 focus-within:ring-ns-violet">
                                    <Upload class="h-4 w-4" aria-hidden="true" /> {{ b.has_signature ? 'Replace image' : 'Choose image' }}
                                    <input type="file" accept="image/png,image/jpeg" class="sr-only" @change="pick" />
                                </label>
                                <label v-if="b.has_signature && !picked" class="flex items-center gap-2 text-sm text-slate-600">
                                    <input v-model="form.remove_signature" type="checkbox" class="rounded border-slate-300 text-ns-violet focus:ring-ns-violet" />
                                    Remove the current signature
                                </label>
                            </div>
                        </div>
                        <p v-if="fileError" role="alert" class="mt-1 text-sm text-red-600">{{ fileError }}</p>
                        <p v-if="form.errors.signature" role="alert" class="mt-1 text-sm text-red-600">{{ form.errors.signature }}</p>
                    </div>

                    <div class="flex gap-2">
                        <button type="submit" :disabled="form.processing || !form.captain_name.trim()"
                                class="rounded-xl bg-ns-violet px-5 py-2 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet focus-visible:ring-offset-2 disabled:opacity-50">
                            {{ form.processing ? 'Saving…' : 'Save' }}
                        </button>
                        <button type="button" @click="cancel"
                                class="inline-flex items-center gap-1 rounded-xl px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
                            <X class="h-4 w-4" aria-hidden="true" /> Cancel
                        </button>
                    </div>
                </form>
            </article>
        </div>
    </AuthenticatedLayout>
</template>