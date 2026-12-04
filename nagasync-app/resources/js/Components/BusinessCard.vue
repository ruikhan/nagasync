<script setup>
import { CATEGORY, pesos } from '@/categories';
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, MapPin } from 'lucide-vue-next';

defineProps({ business: { type: Object, required: true } });
</script>

<template>
    <Link :href="route('explore.show', business.slug)" data-testid="business-card"
          class="group flex h-full flex-col overflow-hidden rounded-2xl border border-ns-mist bg-white shadow-card transition duration-150 hover:-translate-y-0.5 hover:border-ns-violet/40 hover:shadow-lg active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet motion-reduce:transition-none">
        <div class="relative aspect-[16/10] w-full overflow-hidden">
            <img v-if="business.cover_url" :src="business.cover_url" alt="" loading="lazy"
                 class="h-full w-full object-cover transition duration-300 group-hover:scale-105 motion-reduce:transition-none" />
            <div v-else :class="['flex h-full w-full items-center justify-center bg-gradient-to-br text-white', CATEGORY[business.category]?.tone]">
                <component :is="CATEGORY[business.category]?.icon" class="h-12 w-12" aria-hidden="true" />
            </div>
            <div class="absolute inset-x-3 top-3 flex items-center justify-between gap-2">
                <span class="rounded-lg bg-white/95 px-2.5 py-1 text-[11px] font-bold text-ns-ink shadow-sm">
                    {{ CATEGORY[business.category]?.label }}
                </span>
                <span v-if="business.featured" class="rounded-lg bg-ns-orange px-2.5 py-1 text-[11px] font-bold text-ns-ink shadow-sm">
                    Featured
                </span>
            </div>
        </div>
        <div class="flex flex-1 flex-col gap-1.5 p-4">
            <div class="flex items-start justify-between gap-2">
                <h3 class="text-base font-bold leading-snug text-ns-ink group-hover:text-ns-violet">{{ business.name }}</h3>
                <ArrowUpRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-300 transition group-hover:text-ns-violet" aria-hidden="true" />
            </div>
            <p v-if="business.tagline" class="line-clamp-2 text-sm text-slate-600">{{ business.tagline }}</p>
            <p class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-ns-mist pt-2.5 text-xs font-medium text-slate-500">
                <span v-if="business.barangay" class="inline-flex items-center gap-1"><MapPin class="h-3.5 w-3.5 text-ns-violet/70" aria-hidden="true" />{{ business.barangay }}</span>
                <span v-else>{{ CATEGORY[business.category]?.label }}</span>
                <span v-if="business.price_range" class="rounded-md bg-ns-canvas px-2 py-0.5 font-bold text-ns-ink" :aria-label="`Price level ${business.price_range} of 3`">{{ pesos(business.price_range) }}</span>
            </p>
        </div>
    </Link>
</template>
