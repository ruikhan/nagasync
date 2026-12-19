<script setup>
import { BadgeCheck, ExternalLink, FileText, ShieldAlert } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    resident: { type: Object, required: true },
    compact: { type: Boolean, default: false },
});

const isImage = computed(() => props.resident.valid_id_mime_type?.startsWith('image/'));
const isPdf = computed(() => props.resident.valid_id_mime_type === 'application/pdf');

const profileRows = computed(() => [
    { label: 'Date of birth', value: props.resident.birth_date_formatted },
    { label: 'Civil status', value: props.resident.civil_status },
    { label: 'Street / zone address', value: props.resident.address },
    { label: 'Years of residency', value: props.resident.years_of_residency != null ? `${props.resident.years_of_residency} year(s)` : null },
    { label: 'Household members', value: props.resident.household_members != null ? String(props.resident.household_members) : null },
    { label: 'Monthly income', value: props.resident.monthly_income_formatted },
    { label: 'Occupation', value: props.resident.occupation },
].filter((r) => r.value !== null && r.value !== undefined && r.value !== ''));
</script>

<template>
    <div class="space-y-3">
        <!-- Personal Details from Registration / Profile -->
        <div v-if="profileRows.length" class="rounded-2xl border border-ns-mist bg-ns-canvas/80 p-3.5">
            <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                Registered Personal Information
            </p>
            <dl :class="['grid gap-x-4 gap-y-2 text-xs sm:text-sm', compact ? 'grid-cols-1' : 'sm:grid-cols-2']">
                <div v-for="row in profileRows" :key="row.label" class="flex justify-between gap-3 sm:block">
                    <dt class="text-xs text-slate-500">{{ row.label }}</dt>
                    <dd class="text-right font-semibold text-ns-ink sm:text-left">{{ row.value }}</dd>
                </div>
            </dl>
        </div>

        <!-- Registered Valid ID Preview -->
        <div class="rounded-2xl border border-ns-mist bg-white p-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <BadgeCheck v-if="resident.verified" class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                    <ShieldAlert v-else class="h-4 w-4 text-amber-600" aria-hidden="true" />
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-600">
                        {{ resident.valid_id_type || 'Registered Valid ID' }}
                    </p>
                </div>
                <span :class="['rounded-full px-2 py-0.5 text-[11px] font-bold',
                               resident.has_valid_id
                                   ? (resident.verified ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900')
                                   : 'bg-slate-100 text-slate-600']">
                    {{ resident.has_valid_id ? (resident.verified ? 'Verified ID on file' : 'Uploaded · Ready to check') : 'No ID uploaded' }}
                </span>
            </div>

            <div v-if="resident.valid_id_url" class="mt-2.5 space-y-2">
                <img v-if="isImage" :src="resident.valid_id_url" :alt="`${resident.name} valid ID`"
                     :class="['w-full rounded-xl border border-ns-mist bg-ns-canvas object-contain', compact ? 'max-h-48' : 'max-h-72']" />
                <iframe v-else-if="isPdf" :src="resident.valid_id_url" :title="`${resident.name} valid ID`"
                        :class="['w-full rounded-xl border border-ns-mist', compact ? 'h-48' : 'h-72']"></iframe>
                <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="flex min-w-0 items-center gap-1.5 text-slate-500">
                        <FileText class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ resident.valid_id_original_name || 'Valid ID' }}</span>
                    </span>
                    <a :href="resident.valid_id_url" target="_blank" rel="noopener"
                       class="inline-flex shrink-0 items-center gap-1 font-semibold text-ns-violet hover:underline">
                        Open ID <ExternalLink class="h-3 w-3" aria-hidden="true" />
                    </a>
                </div>
            </div>
            <p v-else class="mt-2 text-xs text-slate-500">
                No Valid ID file uploaded yet. Check physical ID at the barangay desk before verifying.
            </p>

            <div v-if="resident.id_photo_url" class="mt-3 flex items-center gap-3 border-t border-ns-mist pt-3">
                <img :src="resident.id_photo_url" :alt="`${resident.name} 1x1 photo`" class="h-12 w-12 rounded-xl object-cover ring-1 ring-ns-mist" />
                <div class="min-w-0 flex-1 text-xs">
                    <p class="font-bold text-ns-ink">Saved 1x1 ID Photo</p>
                    <a :href="resident.id_photo_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-semibold text-ns-violet hover:underline">
                        View photo <ExternalLink class="h-3 w-3" aria-hidden="true" />
                    </a>
                </div>
            </div>
        </div>
    </div>
</template>
