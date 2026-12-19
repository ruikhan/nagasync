<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { BadgeCheck, Camera, ExternalLink, FileText, Fingerprint, Pencil, RotateCw, ShieldAlert, Sparkles } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    user: { type: Object, required: true },
    resident: { type: Object, default: null },
});

const emit = defineEmits(['edit-profile']);

const flipped = ref(false);

const isCitizen = computed(() => props.user?.role === 'citizen');
const verified = computed(() => (isCitizen.value ? !!props.resident?.verified : true));

const cardNumber = computed(() => {
    const id = String(props.user?.id ?? 0).padStart(8, '0');
    const year = props.user?.created_at ? new Date(props.user.created_at).getFullYear() : new Date().getFullYear();
    return `NS-${year}-${id.slice(0, 4)}-${id.slice(4, 8)}`;
});

const initials = computed(() =>
    String(props.user?.name ?? 'NS')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0].toUpperCase())
        .join(''),
);

const upper = (v, fallback = 'NOT PROVIDED') => (v !== null && v !== undefined && String(v).trim() !== '' ? String(v).toUpperCase() : fallback);
const formattedAddress = computed(() => {
    const rawAddr = String(props.resident?.address ?? '').trim();
    const brgy = String(props.resident?.barangay ?? '').trim();
    const cleanedAddr = rawAddr
        .replace(/,\s*(brgy\.?|barangay)\s+[^,]+(,\s*(city of naga|naga city))?$/i, '')
        .trim();

    if (!cleanedAddr && !rawAddr) return 'NOT PROVIDED';
    const base = cleanedAddr || rawAddr;
    if (!brgy) return base.toUpperCase();
    return `${base}, BRGY. ${brgy}, NAGA CITY`.toUpperCase();
});
const isValidIdImage = computed(() => props.resident?.valid_id_mime_type?.startsWith('image/'));
</script>

<template>
    <div class="space-y-3">
        <!-- Personal Card ID Container (Stark White Credential Bento on Citizen Dark Canvas) -->
        <div class="mac-window cz-keep-light ns-enter relative overflow-hidden rounded-[2rem] bg-[#fbfcfe] text-[#0a0a0f] shadow-[0_28px_70px_-20px_rgba(0,0,0,0.68)] ring-1 ring-white/90">
            <!-- Spectrum ID Guilloche Wave Backdrop (#dd6161 -> #825ca7 -> #2957ea) -->
            <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.22]" viewBox="0 0 800 460" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="ph-wave-blue" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="#825ca7" stop-opacity="0.34" />
                        <stop offset="100%" stop-color="#2957ea" stop-opacity="0.24" />
                    </linearGradient>
                    <linearGradient id="ph-wave-red" x1="0" y1="1" x2="1" y2="0">
                        <stop offset="0%" stop-color="#dd6161" stop-opacity="0.32" />
                        <stop offset="55%" stop-color="#945d97" stop-opacity="0.24" />
                        <stop offset="100%" stop-color="#4a59d0" stop-opacity="0.18" />
                    </linearGradient>
                </defs>
                <path d="M0,120 C180,20 340,210 560,110 C680,55 750,90 800,135 L800,0 L0,0 Z" fill="url(#ph-wave-blue)" />
                <path d="M0,460 L0,330 C160,260 320,390 520,285 C650,215 740,260 800,295 L800,460 Z" fill="url(#ph-wave-red)" />
                <path d="M0,250 Q200,190 400,250 T800,240" fill="none" stroke="#2957ea" stroke-opacity="0.16" stroke-width="1.5" />
                <path d="M0,268 Q200,208 400,268 T800,258" fill="none" stroke="#dd6161" stroke-opacity="0.14" stroke-width="1.5" />
            </svg>

            <!-- Diagonal faint watermark -->
            <div class="pointer-events-none absolute inset-0 flex items-center justify-center opacity-[0.045] select-none" aria-hidden="true">
                <span class="-rotate-12 text-3xl font-black tracking-[0.3em] text-ns-navy sm:text-5xl">
                    {{ verified ? 'NAGASYNC VERIFIED' : 'RESIDENT PROFILE' }}
                </span>
            </div>

            <!-- FRONT FACE -->
            <div v-if="!flipped" class="relative p-4 sm:p-6">
                <!-- Card Header (PhilSys style) -->
                <div class="flex items-center justify-between gap-3 border-b border-slate-300/60 pb-3">
                    <div class="flex items-center gap-2.5 sm:gap-3">
                        <ApplicationLogo framed class="h-10 w-10 shrink-0 sm:h-12 sm:w-12" />
                        <div class="min-w-0">
                            <p class="text-[9px] font-bold uppercase tracking-[0.2em] text-slate-600 sm:text-[10px]">
                                Republika ng Pilipinas · City of Naga
                            </p>
                            <p class="truncate text-xs font-black uppercase tracking-wide text-ns-navy sm:text-sm">
                                {{ isCitizen ? 'Resident Identification Card' : 'Official Staff Credential' }}
                            </p>
                            <p class="truncate text-[10px] font-bold uppercase tracking-wider text-ns-violet">
                                Barangay {{ resident?.barangay || 'City Hall' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider shadow-sm ring-1',
                                       resident?.rejection_remarks
                                           ? 'bg-red-100 text-red-800 ring-red-200'
                                           : verified
                                               ? 'bg-emerald-100 text-emerald-800 ring-emerald-200'
                                               : 'bg-amber-100 text-amber-900 ring-amber-200']">
                            <BadgeCheck v-if="verified" class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                            <ShieldAlert v-else class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ resident?.rejection_remarks ? 'Action Needed' : verified ? 'Verified' : 'Pending' }}
                        </span>
                        <span class="hidden items-center gap-1 text-[10px] font-semibold text-slate-500 sm:inline-flex">
                            <Fingerprint class="h-3.5 w-3.5 text-ns-navy/60" aria-hidden="true" /> Digital ID
                        </span>
                    </div>
                </div>

                <!-- Card Body: Photo Left + Details Right -->
                <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:gap-5">
                    <!-- Left: ID Number + 1x1 Portrait -->
                    <div class="flex items-center gap-4 sm:w-36 sm:shrink-0 sm:flex-col sm:items-stretch sm:gap-2">
                        <div class="shrink-0">
                            <p class="mb-1 font-mono text-[10px] font-extrabold tracking-wider text-ns-navy sm:text-center sm:text-[11px]">
                                {{ cardNumber }}
                            </p>
                            <div class="relative h-24 w-24 overflow-hidden rounded-2xl border-2 border-white bg-gradient-to-br from-slate-100 to-indigo-50 shadow-md ring-1 ring-slate-200 sm:h-32 sm:w-32">
                                <img v-if="resident?.id_photo_url" :src="resident.id_photo_url" :alt="`${user.name} 1x1 photo`"
                                     class="h-full w-full object-cover" />
                                <div v-else class="flex h-full w-full flex-col items-center justify-center text-center">
                                    <span class="text-2xl font-black tracking-tight text-ns-navy/80">{{ initials }}</span>
                                    <button type="button" @click="emit('edit-profile')"
                                            class="mt-1 inline-flex items-center gap-1 rounded-full bg-white/90 px-2 py-0.5 text-[9px] font-bold text-ns-violet shadow-sm ring-1 ring-ns-mist hover:bg-white">
                                        <Camera class="h-2.5 w-2.5" aria-hidden="true" /> Add 1x1
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Mobile quick summary next to photo -->
                        <div class="min-w-0 flex-1 sm:hidden">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Buong Pangalan / Full Name</p>
                            <p class="mt-0.5 text-base font-black leading-tight tracking-tight text-ns-ink">{{ upper(user.name) }}</p>
                            <p class="mt-1 text-[11px] font-semibold text-slate-600">{{ user.email }}</p>
                        </div>
                    </div>

                    <!-- Right: Bilingual Official ID Fields -->
                    <div class="min-w-0 flex-1 space-y-2.5">
                        <div class="hidden sm:block">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Buong Pangalan / Full Legal Name</p>
                            <p class="text-lg font-black leading-snug tracking-tight text-ns-ink">{{ upper(user.name) }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Kapanganakan / Birth Date</p>
                                <p class="text-xs font-extrabold text-ns-ink sm:text-sm">{{ upper(resident?.birth_date_formatted) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Katayuang Sibil / Civil Status</p>
                                <p class="text-xs font-extrabold text-ns-ink sm:text-sm">{{ upper(resident?.civil_status) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Paninirahan / Residency</p>
                                <p class="text-xs font-extrabold text-ns-ink sm:text-sm">
                                    {{ resident?.years_of_residency != null ? `${resident.years_of_residency} YEAR(S)` : 'NOT PROVIDED' }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Telepono / Mobile</p>
                                <p class="text-xs font-extrabold text-ns-ink sm:text-sm">{{ resident?.phone || 'NOT PROVIDED' }}</p>
                            </div>
                        </div>

                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Tirahan / Address</p>
                            <p class="text-xs font-extrabold leading-snug text-ns-ink sm:text-sm">
                                {{ formattedAddress }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Card Footer Strip -->
                <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-300/60 pt-3">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span v-if="verified && resident?.has_valid_id"
                              class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 ring-1 ring-emerald-200">
                            <Sparkles class="h-3 w-3 text-emerald-600" aria-hidden="true" /> One-Tap Certificates Ready
                        </span>
                        <span v-else-if="isCitizen" class="text-[11px] font-semibold text-slate-600">
                            {{ resident?.has_valid_id ? 'Valid ID on file · Awaiting barangay approval' : 'Attach your Valid ID to unlock one-tap requests' }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" @click="flipped = true"
                                class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-bold text-[#0a0a0f] shadow-sm transition hover:bg-slate-50 active:scale-95">
                            <RotateCw class="h-3.5 w-3.5" aria-hidden="true" /> Back of ID
                        </button>
                        <button type="button" @click="emit('edit-profile')"
                                class="cz-btn-dark inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold">
                            <Pencil class="h-3.5 w-3.5" aria-hidden="true" /> Edit Info / ID
                        </button>
                    </div>
                </div>
            </div>

            <!-- BACK FACE -->
            <div v-else class="relative p-4 sm:p-6">
                <div class="flex items-center justify-between gap-2 border-b border-slate-300/60 pb-3">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-ns-violet">Resident Credential · Back</p>
                        <p class="font-mono text-xs font-extrabold text-ns-navy">{{ cardNumber }}</p>
                    </div>
                    <button type="button" @click="flipped = false"
                            class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-bold text-[#0a0a0f] shadow-sm hover:bg-slate-50 active:scale-95">
                        <RotateCw class="h-3.5 w-3.5" aria-hidden="true" /> Front of ID
                    </button>
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2.5 rounded-2xl border border-slate-200/80 bg-white/85 p-3.5 text-xs">
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Household &amp; Socio-Economic Info</p>
                        <dl class="space-y-1.5">
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Email</dt>
                                <dd class="truncate font-bold text-ns-ink">{{ user.email }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Household members</dt>
                                <dd class="font-bold text-ns-ink">{{ resident?.household_members ?? 'Not provided' }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Monthly income</dt>
                                <dd class="font-bold text-ns-ink">{{ resident?.monthly_income_formatted ?? 'Not provided' }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Occupation</dt>
                                <dd class="font-bold text-ns-ink">{{ resident?.occupation || 'Not provided' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="space-y-2.5 rounded-2xl border border-slate-200/80 bg-white/85 p-3.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Registered Valid ID</p>
                            <span class="font-bold text-ns-navy">{{ resident?.valid_id_type || 'Not specified' }}</span>
                        </div>

                        <div v-if="resident?.valid_id_url" class="space-y-2">
                            <img v-if="isValidIdImage" :src="resident.valid_id_url" alt="Registered Valid ID"
                                 class="max-h-28 w-full rounded-xl border border-slate-200 bg-slate-50 object-contain" />
                            <div class="flex items-center justify-between gap-2">
                                <span class="flex min-w-0 items-center gap-1.5 text-slate-600">
                                    <FileText class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span class="truncate">{{ resident.valid_id_original_name || 'Valid ID on file' }}</span>
                                </span>
                                <a :href="resident.valid_id_url" target="_blank" rel="noopener"
                                   class="inline-flex shrink-0 items-center gap-1 font-bold text-ns-violet hover:underline">
                                    Open <ExternalLink class="h-3 w-3" aria-hidden="true" />
                                </a>
                            </div>
                        </div>
                        <p v-else class="text-slate-500">No Valid ID uploaded yet.</p>

                        <p v-if="resident?.verified" class="border-t border-slate-100 pt-2 text-[11px] text-emerald-800">
                            Verified {{ resident.verified_at }}<template v-if="resident.verified_by"> by {{ resident.verified_by }}</template>.
                        </p>
                    </div>
                </div>

                <div class="mt-4 flex justify-end border-t border-slate-300/60 pt-3">
                    <button type="button" @click="emit('edit-profile')"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-ns-navy px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:brightness-110">
                        <Pencil class="h-3.5 w-3.5" aria-hidden="true" /> Update Personal Details &amp; ID
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
