<script setup>
import { useNavigation } from '@/navigation';
import { router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    placeholder: { type: String, default: 'Jump to…' },
    variant: { type: String, default: 'light' }, // 'hero' (on mobile photo banner) | 'light' (on desktop header)
});

const { items } = useNavigation();
const q = ref('');
const open = ref(false);
const active = ref(0);

const results = computed(() => {
    const term = q.value.trim().toLowerCase();
    return term ? items.value.filter((i) => i.label.toLowerCase().includes(term)).slice(0, 6) : [];
});

const isHero = computed(() => props.variant === 'hero');

function go(item) {
    if (!item) return;
    q.value = '';
    open.value = false;
    router.visit(route(item.route));
}

function onKey(e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); active.value = Math.min(active.value + 1, results.value.length - 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(active.value - 1, 0); }
    else if (e.key === 'Enter') { go(results.value[active.value]); }
    else if (e.key === 'Escape') { q.value = ''; open.value = false; }
}
</script>

<template>
    <div class="relative">
        <label for="global-search" class="sr-only">Jump to a page</label>
        <Search :class="['pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2', isHero ? 'text-white/75' : 'text-slate-400']" aria-hidden="true" />
        <input id="global-search" data-testid="search" v-model="q" type="search" role="combobox" autocomplete="off"
               :aria-expanded="open && results.length > 0" aria-controls="search-results" :placeholder="placeholder"
               @input="open = true; active = 0" @focus="open = true" @blur="open = false" @keydown="onKey"
               :class="['h-11 w-full rounded-2xl border pl-10 pr-4 text-sm transition focus:outline-none focus:ring-2',
                        isHero
                            ? 'border-white/25 bg-white/15 text-white placeholder:text-white/75 hover:border-white/40 focus:border-[#FDAB4B] focus:bg-white/20 focus:ring-[#FDAB4B]/40'
                            : 'border-ns-mist bg-white text-ns-ink shadow-sm placeholder:text-slate-400 hover:border-ns-violet/40 focus:border-ns-violet focus:ring-ns-violet/25']" />
        <ul v-if="open && results.length" id="search-results" role="listbox"
            class="absolute z-50 mt-2 w-full overflow-hidden rounded-2xl border border-ns-mist bg-white p-1.5 text-ns-ink shadow-[0_20px_50px_-15px_rgba(30,27,58,0.3)]">
            <li v-for="(r, i) in results" :key="r.key" role="option" :aria-selected="i === active"
                @mousedown.prevent="go(r)" @mouseenter="active = i"
                :class="['flex cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm transition',
                         i === active ? 'bg-ns-mist font-semibold text-ns-navy' : 'text-slate-700 hover:bg-ns-canvas']">
                <component :is="r.icon" class="h-4 w-4 shrink-0 text-ns-violet" aria-hidden="true" /> {{ r.label }}
            </li>
        </ul>
    </div>
</template>