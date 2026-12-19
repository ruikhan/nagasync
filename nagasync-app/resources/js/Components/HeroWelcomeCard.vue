<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ title: String, subtitle: String, ctaLabel: String, ctaHref: String });
</script>

<template>
    <section class="ns-hero-spectrum relative overflow-hidden rounded-[1.85rem] p-6 text-white shadow-card sm:p-8">
        <div class="pointer-events-none absolute -right-10 -top-10 h-48 w-48 rounded-full bg-white/15 blur-xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-16 right-24 h-40 w-40 rounded-full bg-white/10 blur-lg" aria-hidden="true"></div>
        <div class="relative max-w-md">
            <h1 class="text-3xl font-extrabold sm:text-4xl">{{ title }}</h1>
            <p class="mt-2 text-base font-medium leading-6 text-white/85">{{ subtitle }}</p>
            <Link v-if="ctaHref" :href="ctaHref"
                  class="mt-5 inline-flex h-11 items-center rounded-full bg-white px-6 text-sm font-bold text-ns-ink shadow-md transition duration-200 hover:-translate-y-0.5 hover:shadow-lg active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 motion-reduce:transition-none">
                {{ ctaLabel }}
            </Link>
        </div>
    </section>
</template>