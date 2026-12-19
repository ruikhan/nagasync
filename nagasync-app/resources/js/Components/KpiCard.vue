<script setup>
/**
 * Mission Control KPI card. Every card should lead somewhere: pass `href` and it becomes a link
 * to the filtered list. Only show numbers you really track.
 *
 *   <KpiCard label="Pending requests" :value="12" tone="warning" :href="route('staff.documents.index', { status: 'pending' })" action="Review queue" />
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    hint: String,                                   // e.g. "3 new today"
    tone: { type: String, default: 'normal' },      // normal | warning | critical
    href: String,
    action: { type: String, default: 'View' },
});

const BAR = { normal: 'bg-emerald-400', warning: 'bg-amber-400', critical: 'bg-red-400' };
const DOT = { normal: 'bg-emerald-400', warning: 'bg-amber-400', critical: 'bg-red-400' };
const TONE_TEXT = { normal: 'Normal', warning: 'Needs attention', critical: 'Urgent' };
const bar = computed(() => BAR[props.tone] ?? BAR.normal);
const dot = computed(() => DOT[props.tone] ?? DOT.normal);
const toneText = computed(() => TONE_TEXT[props.tone] ?? TONE_TEXT.normal);
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href"
               :class="['group relative flex flex-col justify-between overflow-hidden rounded-[1.35rem] border border-ns-mist bg-white p-4 shadow-card',
                        href ? 'transition-all duration-200 hover:-translate-y-0.5 hover:border-ns-violet/45 hover:shadow-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none motion-reduce:hover:translate-y-0' : '']">
        <span :class="['absolute inset-x-0 top-0 h-[2.5px] opacity-90', bar]" aria-hidden="true"></span>
        <div>
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ label }}</p>
                <span :class="['h-2 w-2 shrink-0 rounded-full', dot]" aria-hidden="true"></span>
            </div>
            <p class="mt-2 text-3xl font-extrabold tracking-tight tabular-nums text-ns-ink">{{ value }}</p>
            <p class="mt-1 min-h-[1rem] text-xs leading-snug text-slate-500">
                <span class="sr-only">{{ toneText }}. </span>{{ hint }}
            </p>
        </div>
        <p v-if="href" class="mt-3.5 inline-flex items-center gap-1 text-xs font-semibold text-ns-violet">
            {{ action }}
            <ArrowRight class="h-3.5 w-3.5 transition group-hover:translate-x-0.5 motion-reduce:transition-none" aria-hidden="true" />
        </p>
    </component>
</template>
