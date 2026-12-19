<script setup>
import { live } from '@/utils/useLiveData';
import { router, usePage } from '@inertiajs/vue3';
import { WifiOff } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted } from 'vue';

defineProps({ roleLabel: { type: String, default: '' } });

const page = usePage();
const user = computed(() => page.props.auth.user);

let off;
onMounted(() => { off = router.on('success', () => { live.lastOk = Date.now(); }); });
onUnmounted(() => off?.());

const isLive = computed(() => live.watchers > 0);
const stale = computed(() => isLive.value && live.now - live.lastOk > live.interval * 2 + 2000);
const updated = computed(() => new Date(live.lastOk).toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));

const state = computed(() => {
    if (stale.value) return { dot: 'bg-amber-400', text: 'Connection lost. Numbers may be out of date.' };
    if (isLive.value) return { dot: 'bg-emerald-400 animate-pulse motion-reduce:animate-none', text: `Live · updated ${updated.value}` };
    return { dot: 'bg-indigo-300/60', text: `Synced ${updated.value}` };
});
</script>

<template>
    <footer role="status" aria-live="polite"
            class="fixed inset-x-0 bottom-0 z-30 hidden h-8 items-center gap-4 border-t border-white/[0.08] bg-[#0b101d]/[0.88] px-4 text-[11px] text-slate-400 backdrop-blur-2xl md:left-20 md:flex lg:left-60">
        <span class="flex items-center gap-2 tabular-nums" :class="stale ? 'font-semibold text-amber-300' : ''">
            <WifiOff v-if="stale" class="h-3.5 w-3.5" aria-hidden="true" />
            <span v-else :class="['h-2 w-2 rounded-full', state.dot]" aria-hidden="true"></span>
            {{ state.text }}
        </span>
        <span class="ml-auto flex items-center gap-2 truncate">
            <span class="rounded-md border border-white/10 bg-white/[0.06] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-slate-200">{{ roleLabel }}</span>
            <span v-if="user?.email" class="text-slate-500">{{ user.email }}</span>
        </span>
    </footer>
</template>
