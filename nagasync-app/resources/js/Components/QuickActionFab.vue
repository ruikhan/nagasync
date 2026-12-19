<script setup>
import { iconFor } from '@/icons';
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

const open = ref(false);

// Visibility is cosmetic; the route middleware is the real access control (see routes/web.php)
const allActions = [
    { label: 'Request a document', route: 'documents.index', icon: 'file', tone: 'bg-ns-orange/20 text-orange-700', roles: ['citizen', 'barangay_staff', 'admin'] },
    { label: 'Pay a fee', route: 'payments.index', icon: 'wallet', tone: 'bg-ns-teal/25 text-teal-700', roles: ['barangay_staff', 'admin'] },
    { label: 'Emergency alert page', route: 'emergency.index', icon: 'siren', tone: 'bg-ns-coral/15 text-ns-coral', roles: ['barangay_staff', 'admin'] },
    { label: 'Check market prices', route: 'market.index', icon: 'store', tone: 'bg-ns-violet/15 text-ns-violet', roles: ['citizen', 'admin'] },
];

const page = usePage();
const isCitizen = computed(() => page.props.auth.user?.role === 'citizen');
const isUnverifiedCitizen = computed(() => isCitizen.value && page.props.auth.resident_verified === false);
const actions = computed(() => {
    const role = page.props.auth.user?.role;
    const verified = page.props.auth.resident_verified !== false;
    // Unverified citizens cannot request documents yet; the market page stays open to them
    return allActions
        .filter((a) => a.roles.includes(role))
        .filter((a) => verified || a.route !== 'documents.index');
});

// Roles with Emergency get the red call button in the mobile bottom bar instead (see SidebarNav)
const hasEmergency = computed(() => actions.value.some((a) => a.route === 'emergency.index'));

const onKey = (e) => e.key === 'Escape' && (open.value = false);
onMounted(() => window.addEventListener('keydown', onKey));
onUnmounted(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <!-- Roles with no quick actions (treasury, MDRRMO) get no button -->
    <div v-if="actions.length">
        <button v-if="open" type="button" class="fixed inset-0 z-[45] bg-ns-ink/40 md:bg-transparent" aria-label="Close quick actions" @click="open = false"></button>

        <div v-if="open" role="menu" aria-label="Quick actions"
             :class="['ns-sheet-enter fixed inset-x-4 bottom-[calc(7.5rem+env(safe-area-inset-bottom))] z-50 rounded-[1.75rem] p-2 backdrop-blur-2xl md:inset-x-auto md:bottom-28 md:right-8 md:w-72',
                      isCitizen ? 'cz-glass-card text-white' : 'border border-white/80 bg-white/90 text-ns-ink shadow-mac-sheet']">
            <p :class="['px-3 pb-1 pt-2 text-[10px] font-bold uppercase tracking-widest', isCitizen ? 'text-slate-400' : 'text-slate-400']">Quick actions</p>
            <Link v-for="a in actions" :key="a.route" :href="route(a.route)" role="menuitem" @click="open = false"
                  :class="['flex min-h-[3.25rem] items-center gap-3 rounded-2xl px-3 py-2 text-sm font-semibold transition active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                           isCitizen ? 'text-white hover:bg-white/10' : 'text-ns-ink hover:bg-indigo-50/80']">
                <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', isCitizen ? 'bg-white/10 text-white' : a.tone]">
                    <component :is="iconFor(a.icon)" class="h-5 w-5" aria-hidden="true" />
                </span>
                {{ a.label }}
            </Link>
        </div>

        <button type="button" data-testid="fab" :aria-expanded="open" aria-label="Quick actions" @click="open = !open"
                :class="[{ 'hidden md:flex': hasEmergency || isUnverifiedCitizen },
                         isCitizen
                             ? 'cz-btn-gradient-outline shadow-[0_14px_34px_-6px_rgba(0,0,0,0.75)]'
                             : 'bg-[linear-gradient(135deg,#dd6161_0%,#825ca7_50%,#2957ea_100%)] shadow-[0_14px_34px_-8px_rgba(41,87,234,0.65)] ring-4 ring-white/85']"
                class="fixed bottom-[calc(2.5rem+env(safe-area-inset-bottom))] left-1/2 z-50 flex h-14 w-14 -translate-x-1/2 items-center justify-center rounded-full text-white transition duration-200 hover:scale-105 hover:brightness-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 motion-reduce:transition-none md:bottom-8 md:left-auto md:right-8 md:translate-x-0">
            <Plus :class="['h-7 w-7 transition-transform duration-200 motion-reduce:transition-none', open ? 'rotate-45' : '']" aria-hidden="true" />
        </button>
    </div>
</template>