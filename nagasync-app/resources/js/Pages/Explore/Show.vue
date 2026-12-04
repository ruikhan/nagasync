<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { CATEGORY, TAG_LABEL, pesos } from '@/categories';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Clock, ExternalLink, Globe, Mail, MapPin, Phone } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({ business: Object });

const web = (url) => (/^https?:\/\//i.test(url ?? '') ? url : null); // never render any other scheme as a link
const tel = computed(() => 'tel:' + (props.business.phone ?? '').replace(/[^\d+]/g, ''));
const map = computed(() => props.business.latitude !== null && props.business.longitude !== null
    ? `https://www.openstreetmap.org/?mlat=${props.business.latitude}&mlon=${props.business.longitude}#map=17/${props.business.latitude}/${props.business.longitude}`
    : null);
const row = 'flex items-start gap-3 py-3 text-sm';
const link = 'font-semibold text-ns-violet underline decoration-ns-violet/40 underline-offset-2 hover:decoration-ns-violet focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet';
</script>

<template>
    <Head :title="business.name" />

    <PublicLayout>
        <Link :href="route('explore.index')"
              class="mt-2 inline-flex h-10 items-center gap-1.5 rounded-full border border-ns-mist bg-white px-4 text-sm font-semibold text-ns-ink shadow-sm transition hover:bg-ns-mist focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ns-violet">
            <ArrowLeft class="h-4 w-4" aria-hidden="true" /> All businesses
        </Link>

        <article class="mt-3 overflow-hidden rounded-3xl border border-ns-mist bg-white shadow-card">
            <div class="relative aspect-[16/7] w-full overflow-hidden">
                <img v-if="business.cover_url" :src="business.cover_url" :alt="business.name" class="h-full w-full object-cover" />
                <div v-else :class="['flex h-full w-full items-center justify-center bg-gradient-to-br text-white', CATEGORY[business.category]?.tone]">
                    <component :is="CATEGORY[business.category]?.icon" class="h-16 w-16" aria-hidden="true" />
                </div>
                <div class="pointer-events-none absolute inset-x-0 bottom-0 h-20 bg-gradient-to-t from-black/45 to-transparent" aria-hidden="true"></div>
            </div>

            <div class="grid gap-6 p-5 sm:p-6 md:grid-cols-3 md:p-8">
                <div class="md:col-span-2">
                    <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-600">
                        <span class="rounded-full bg-ns-mist px-3 py-1 text-ns-navy">{{ CATEGORY[business.category]?.label }}</span>
                        <span v-if="business.price_range" class="rounded-full bg-ns-canvas px-2.5 py-1 font-bold text-ns-ink">{{ pesos(business.price_range) }}</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700">
                            <BadgeCheck class="h-3.5 w-3.5" aria-hidden="true" /> Reviewed listing
                        </span>
                    </div>
                    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-ns-ink sm:text-3xl">{{ business.name }}</h1>
                    <p v-if="business.tagline" class="mt-1.5 text-base font-medium text-slate-600 sm:text-lg">{{ business.tagline }}</p>
                    <p v-if="business.description" class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-700 sm:text-base">{{ business.description }}</p>

                    <ul v-if="business.tags.length" class="mt-5 flex flex-wrap gap-2" aria-label="Features">
                        <li v-for="t in business.tags" :key="t" class="rounded-full bg-ns-teal/20 px-3 py-1 text-xs font-semibold text-ns-ink">{{ TAG_LABEL[t] }}</li>
                    </ul>
                </div>

                <aside class="space-y-4 rounded-2xl border border-ns-mist bg-ns-canvas p-4 md:self-start" aria-label="Details">
                    <h2 class="text-xs font-bold uppercase tracking-widest text-slate-500">Location &amp; Contact</h2>
                    <ul class="divide-y divide-ns-mist">
                        <li :class="row"><MapPin class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" />
                            <span>{{ business.address }}<span v-if="business.barangay">, {{ business.barangay }}</span>
                                <a v-if="map" :href="map" target="_blank" rel="noopener" :class="[link, 'mt-1 inline-flex items-center gap-1']">
                                    Open in maps <ExternalLink class="h-3 w-3" aria-hidden="true" />
                                </a></span></li>
                        <li v-if="business.hours" :class="row"><Clock class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" /><span>{{ business.hours }}</span></li>
                        <li v-if="business.phone" :class="row"><Phone class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" /><a :href="tel" :class="link">{{ business.phone }}</a></li>
                        <li v-if="business.email" :class="row"><Mail class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" /><a :href="'mailto:' + business.email" :class="[link, 'break-all']">{{ business.email }}</a></li>
                        <li v-if="web(business.website)" :class="row"><Globe class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" />
                            <a :href="web(business.website)" target="_blank" rel="noopener nofollow" :class="[link, 'break-all']">Website</a></li>
                        <li v-if="web(business.facebook_url)" :class="row"><Globe class="mt-0.5 h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" />
                            <a :href="web(business.facebook_url)" target="_blank" rel="noopener nofollow" :class="[link, 'break-all']">Facebook page</a></li>
                    </ul>

                    <div v-if="business.phone || map" class="grid grid-cols-2 gap-2 pt-1">
                        <a v-if="business.phone" :href="tel"
                           class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-ns-navy text-xs font-bold text-white transition hover:opacity-95">
                            <Phone class="h-3.5 w-3.5" aria-hidden="true" /> Call
                        </a>
                        <a v-if="map" :href="map" target="_blank" rel="noopener"
                           class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-ns-mist bg-white text-xs font-bold text-ns-ink transition hover:bg-ns-mist">
                            <MapPin class="h-3.5 w-3.5" aria-hidden="true" /> Directions
                        </a>
                    </div>
                </aside>
            </div>
        </article>
    </PublicLayout>
</template>
