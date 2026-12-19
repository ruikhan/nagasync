<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import InputError from '@/Components/InputError.vue';
import { beginAuthTransition, cancelAuthTransition, playAuthZoomOut } from '@/utils/useAuthLaunch';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight, Compass, Eye, EyeOff, LogIn, LogOut,
    ShieldCheck, Sparkles, UserCircle2,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    canLogin: { type: Boolean, default: true },
    canRegister: { type: Boolean, default: true },
    news: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

// Flutter-style splash phase: 'splash' (zoom-in logo + info) -> 'ready' (morph logo to top-center & reveal Sign In)
const phase = ref('splash');
const isReady = computed(() => phase.value === 'ready');
let splashTimer = null;

function enterApp() {
    if (phase.value === 'ready') return;
    clearTimeout(splashTimer);
    phase.value = 'ready';
}

function replaySplash() {
    clearTimeout(splashTimer);
    phase.value = 'splash';
    splashTimer = setTimeout(() => { phase.value = 'ready'; }, 1850);
}

onMounted(() => {
    const prefersReduced = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReduced) {
        phase.value = 'ready';
        return;
    }
    splashTimer = setTimeout(() => { phase.value = 'ready'; }, 1850);
});

onBeforeUnmount(() => clearTimeout(splashTimer));

const showPassword = ref(false);
const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    beginAuthTransition('Welcome back');
    form.post(route('login'), {
        onSuccess: () => playAuthZoomOut(),
        onError: () => cancelAuthTransition(),
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="NagaSync — One Portal for Naga City" />

    <!-- Full-bleed obsidian on mobile; centered sleek Flutter-style phone frame on desktop -->
    <div class="cz-canvas relative flex min-h-[100dvh] w-full flex-col items-center justify-center sm:p-6">
        <!-- Soft Coral-Plum-Cobalt Ambient Backdrop Glows -->
        <div class="pointer-events-none fixed inset-0 hidden overflow-hidden sm:block" aria-hidden="true">
            <div class="animate-float-slow absolute -left-24 top-16 h-96 w-96 rounded-full bg-[#dd6161]/20 blur-3xl"></div>
            <div class="animate-float-slow absolute -right-24 bottom-10 h-[28rem] w-[28rem] rounded-full bg-[#2957ea]/20 blur-3xl" style="animation-delay: -3s;"></div>
        </div>

        <main class="relative flex min-h-[100dvh] w-full flex-col overflow-hidden bg-[#050508] text-white sm:min-h-[760px] sm:max-w-[420px] sm:rounded-[2.5rem] sm:border sm:border-white/10 sm:shadow-[0_36px_100px_-20px_rgba(0,0,0,0.88)]">
            <!-- Subtle Plum-Cobalt Splash Halo (fades gracefully once Login reveals) -->
            <div :class="['pointer-events-none absolute inset-0 transition-opacity duration-700',
                          isReady ? 'opacity-0' : 'opacity-100']" aria-hidden="true">
                <div class="absolute left-1/2 top-[38%] h-72 w-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[radial-gradient(circle,rgba(130,92,167,0.42)_0%,rgba(41,87,234,0.18)_48%,transparent_76%)] blur-2xl"></div>
                <div class="absolute -bottom-16 -right-12 h-64 w-64 rounded-full bg-[#dd6161]/20 blur-3xl"></div>
            </div>

            <!-- ══ FLUTTER HERO LOGO: Zooms in dead-center, then smoothly shrinks & glides to top-center white cap ══ -->
            <button type="button"
                    @click="isReady ? replaySplash() : enterApp()"
                    :aria-label="isReady ? 'Replay NagaSync intro' : 'Skip intro to Sign In'"
                    :class="[
                        'absolute left-1/2 z-30 flex h-16 w-16 items-center justify-center rounded-[1.25rem] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                        'transition-[top,transform] duration-[780ms] ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none',
                        isReady
                            ? 'top-[62px] -translate-x-1/2 scale-100 cursor-pointer hover:scale-105'
                            : 'top-[36%] -translate-x-1/2 -translate-y-1/2 scale-[1.72] cursor-pointer',
                    ]">
                <span class="ns-splash-zoom block h-16 w-16">
                    <ApplicationLogo framed
                                     :class="['h-16 w-16 !rounded-[1.25rem] transition-shadow duration-700',
                                              isReady
                                                  ? 'shadow-[0_12px_28px_-10px_rgba(41,87,234,0.40)]'
                                                  : 'shadow-[0_24px_56px_-10px_rgba(130,92,167,0.62)]']" />
                </span>
            </button>

            <!-- ══ SPLASH PHASE OVERLAY (App Name, Info, Badges & Progress) ══ -->
            <div @click="enterApp"
                 :class="[
                     'absolute inset-0 z-20 flex flex-col items-center justify-end px-8 pb-16 text-center transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none',
                     isReady ? 'pointer-events-none translate-y-4 opacity-0' : 'translate-y-0 opacity-100',
                 ]">
                <div class="ns-splash-info flex flex-col items-center">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/[0.06] px-3 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-indigo-200 backdrop-blur-md">
                        <Sparkles class="h-3 w-3 text-[#dd6161]" aria-hidden="true" />
                        City of Naga Official Portal
                    </span>

                    <h1 class="mt-4 text-[2.25rem] font-extrabold leading-none tracking-[-0.035em] text-white">
                        Naga<span class="ns-spectrum-text">Sync</span>
                    </h1>

                    <p class="mt-3 max-w-[290px] text-sm leading-relaxed text-slate-300/85">
                        One unified portal for barangay clearances, city permits, educational aid, and live community updates.
                    </p>

                    <div class="mt-5 flex flex-wrap items-center justify-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-300/80">
                        <span class="rounded-full border border-white/10 bg-white/[0.05] px-2.5 py-1">Barangay</span>
                        <span class="rounded-full border border-white/10 bg-white/[0.05] px-2.5 py-1">City Hall</span>
                        <span class="rounded-full border border-white/10 bg-white/[0.05] px-2.5 py-1">Verified ID</span>
                    </div>

                    <!-- Smooth splash progress bar -->
                    <div class="mt-10 h-1 w-32 overflow-hidden rounded-full bg-white/10" aria-hidden="true">
                        <div class="ns-spectrum-line ns-splash-progress h-full w-full rounded-full"></div>
                    </div>

                    <button type="button" @click.stop="enterApp"
                            class="mt-5 inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 transition hover:text-white">
                        Tap to continue <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- ══ READY PHASE: Stark White Curved Header Cap sweeping down smoothly ══ -->
            <div :class="[
                     'relative z-10 transition-transform duration-[720ms] ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none',
                     isReady ? 'translate-y-0' : '-translate-y-full',
                 ]">
                <header class="relative bg-white px-6 pb-3 pt-5 text-[#0a0a0f] sm:px-7 sm:pt-6">
                    <div class="flex h-9 items-center justify-end">
                        <Link v-if="canRegister && !user" :href="route('register')"
                              class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-[#0a0a0f] transition hover:bg-slate-100 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <UserCircle2 class="h-5 w-5 text-slate-500" aria-hidden="true" />
                            <span>Sign Up</span>
                        </Link>
                        <Link v-else-if="user" :href="route('dashboard')"
                              class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-[#0a0a0f] transition hover:bg-slate-200">
                            Dashboard <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <!-- Spacer slot receiving the morphed centered NagaSync logo -->
                    <div class="flex flex-col items-center pb-4 pt-3 text-center sm:pt-4">
                        <div class="h-16 w-16" aria-hidden="true"></div>
                        <p class="mt-2.5 text-base font-extrabold tracking-[-0.025em] text-[#0a0a0f]">NagaSync</p>
                        <p class="mt-0.5 text-[11px] font-medium text-slate-500">
                            {{ user ? 'Welcome back' : 'Sign in to continue' }}
                        </p>
                    </div>
                </header>

                <!-- Organic Asymmetric Wave Divider -->
                <div class="relative -mt-px w-full bg-[#050508]" aria-hidden="true">
                    <svg viewBox="0 0 420 82" preserveAspectRatio="none" class="block h-16 w-full sm:h-20">
                        <path d="M0,0 L420,0 L420,8 C382,22 365,58 310,64 C248,71 215,52 162,72 C110,91 58,48 0,34 Z" fill="#ffffff" />
                    </svg>
                </div>
            </div>

            <!-- ══ READY PHASE: Pitch-Black Obsidian Sign In Body ══ -->
            <div :class="[
                     'relative z-10 flex flex-1 flex-col justify-between px-7 pb-9 pt-2 transition-all duration-[640ms] delay-150 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none sm:px-8 sm:pb-10',
                     isReady ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-8 opacity-0',
                 ]">
                <!-- Already Signed In View -->
                <div v-if="user" class="space-y-4 pt-6 text-center">
                    <p class="text-xs font-medium uppercase tracking-widest text-slate-400">Signed in as</p>
                    <p class="text-xl font-extrabold tracking-tight text-white">{{ user.name }}</p>
                    <p class="text-xs text-slate-400">{{ user.email }}</p>

                    <div class="pt-4 space-y-3">
                        <Link :href="route('dashboard')" @click="beginAuthTransition('Opening NagaSync')"
                              class="ns-auth-cta flex w-full items-center justify-center gap-2 rounded-full py-3.5 text-sm font-semibold">
                            Go to Dashboard <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('logout')" method="post" as="button"
                              class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-[#1a1a1f] py-3 text-xs font-semibold text-slate-300 transition hover:bg-[#24242c] hover:text-white">
                            <LogOut class="h-3.5 w-3.5" aria-hidden="true" /> Sign out
                        </Link>
                    </div>
                </div>

                <!-- Standard Obsidian Pill Sign In Form -->
                <form v-else @submit.prevent="submit" class="space-y-5">
                    <div class="space-y-2 text-center">
                        <label for="welcome-email" class="block text-xs font-medium tracking-wide text-slate-400">
                            Email
                        </label>
                        <input
                            id="welcome-email"
                            v-model="form.email"
                            type="email"
                            required
                            autocomplete="username"
                            placeholder="you@example.com"
                            class="w-full rounded-full border border-white/[0.06] bg-[#1a1a1f] px-5 py-3.5 text-center text-sm font-medium text-white placeholder:text-slate-500 transition focus:border-[#825ca7]/70 focus:bg-[#202027] focus:outline-none focus:ring-2 focus:ring-[#825ca7]/25"
                        />
                        <InputError class="mt-1 text-center text-xs text-rose-400" :message="form.errors.email" />
                    </div>

                    <div class="space-y-2 text-center">
                        <label for="welcome-password" class="block text-xs font-medium tracking-wide text-slate-400">
                            Password
                        </label>
                        <div class="relative">
                            <input
                                id="welcome-password"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••••••"
                                class="w-full rounded-full border border-white/[0.06] bg-[#1a1a1f] px-11 py-3.5 text-center text-sm font-medium text-white placeholder:text-slate-500 transition focus:border-[#825ca7]/70 focus:bg-[#202027] focus:outline-none focus:ring-2 focus:ring-[#825ca7]/25"
                            />
                            <button type="button"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    @click="showPassword = !showPassword"
                                    class="absolute right-3.5 top-1/2 -translate-y-1/2 rounded-full p-1 text-slate-500 transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                                <EyeOff v-if="showPassword" class="h-4 w-4" aria-hidden="true" />
                                <Eye v-else class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                        <InputError class="mt-1 text-center text-xs text-rose-400" :message="form.errors.password" />
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="ns-auth-cta flex w-full items-center justify-center gap-2 rounded-full py-3.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
                        >
                            <LogIn class="h-4 w-4 text-slate-300" aria-hidden="true" />
                            <span>{{ form.processing ? 'Signing in…' : 'Sign In' }}</span>
                        </button>
                    </div>

                    <div class="flex items-center justify-between px-1 pt-1 text-xs text-slate-400">
                        <label class="inline-flex cursor-pointer items-center gap-2 select-none hover:text-slate-200">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                name="remember"
                                class="h-3.5 w-3.5 rounded border-white/20 bg-[#1a1a1f] text-[#825ca7] focus:ring-[#825ca7]/40 focus:ring-offset-0"
                            />
                            <span>Remember me</span>
                        </label>

                        <Link :href="route('password.request')"
                              class="font-medium text-slate-400 transition hover:text-white focus-visible:outline-none focus-visible:underline">
                            Forgot password?
                        </Link>
                    </div>
                </form>

                <!-- Bottom Quick Portal Links -->
                <div class="mt-10 pt-4 text-center">
                    <p class="text-[11px] font-medium text-slate-500">or explore NagaSync</p>
                    <div class="mt-3.5 flex items-center justify-center gap-3.5">
                        <Link :href="route('explore.index')" aria-label="Explore local businesses" title="Explore Market"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <Compass class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('privacy')" aria-label="Privacy notice" title="Privacy Notice"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <ShieldCheck class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link v-if="canRegister && !user" :href="route('register')" aria-label="Create account" title="Sign Up"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <UserCircle2 class="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>
