<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import InputError from '@/Components/InputError.vue';
import { beginAuthTransition, cancelAuthTransition, playAuthZoomOut } from '@/utils/useAuthLaunch';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Compass, Eye, EyeOff, Home, LogIn, ShieldCheck, UserCircle2 } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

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
    <Head title="Sign In" />

    <!-- Full-bleed obsidian on mobile; centered sleek mobile-app frame over atmospheric glow on desktop -->
    <div class="cz-canvas relative flex min-h-[100dvh] w-full flex-col items-center justify-center sm:p-6">
        <!-- Ambient backdrop glows (desktop framing) -->
        <div class="pointer-events-none fixed inset-0 hidden overflow-hidden sm:block" aria-hidden="true">
            <div class="animate-float-slow absolute -left-24 top-16 h-96 w-96 rounded-full bg-[#dd6161]/20 blur-3xl"></div>
            <div class="animate-float-slow absolute -right-24 bottom-10 h-[28rem] w-[28rem] rounded-full bg-[#2957ea]/20 blur-3xl" style="animation-delay: -3s;"></div>
        </div>

        <main class="ns-enter relative flex min-h-[100dvh] w-full flex-col overflow-hidden bg-[#050508] text-white sm:min-h-[760px] sm:max-w-[420px] sm:rounded-[2.5rem] sm:border sm:border-white/10 sm:shadow-[0_36px_100px_-20px_rgba(0,0,0,0.85)]">
            <!-- Top Stark Pure-White Curved Cap with Centered App Logo -->
            <header class="relative bg-white px-6 pb-3 pt-5 text-[#0a0a0f] sm:px-7 sm:pt-6">
                <div class="flex items-center justify-end">
                    <Link :href="route('register')"
                          class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-[#0a0a0f] transition hover:bg-slate-100 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <UserCircle2 class="h-5 w-5 text-slate-500" aria-hidden="true" />
                        <span>Sign Up</span>
                    </Link>
                </div>

                <!-- Centered Small NagaSync Logo (replaces standalone Sign In headline) -->
                <div class="flex flex-col items-center pb-4 pt-3 text-center sm:pt-4">
                    <Link :href="route('home')" aria-label="NagaSync home"
                          class="rounded-[1.25rem] transition duration-200 hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <ApplicationLogo framed class="h-16 w-16 !rounded-[1.25rem] shadow-[0_12px_28px_-10px_rgba(41,87,234,0.38)]" />
                    </Link>
                    <p class="mt-2.5 text-base font-extrabold tracking-[-0.025em] text-[#0a0a0f]">NagaSync</p>
                    <p class="mt-0.5 text-[11px] font-medium text-slate-500">Sign in to continue</p>
                </div>
            </header>

            <!-- Organic Asymmetric Wave Divider flowing smoothly into Pitch Black -->
            <div class="relative -mt-px w-full bg-[#050508]" aria-hidden="true">
                <svg viewBox="0 0 420 82" preserveAspectRatio="none" class="block h-16 w-full sm:h-20">
                    <path d="M0,0 L420,0 L420,8 C382,22 365,58 310,64 C248,71 215,52 162,72 C110,91 58,48 0,34 Z" fill="#ffffff" />
                </svg>
            </div>

            <!-- Pure OLED Pitch-Black Form Body -->
            <div class="flex flex-1 flex-col justify-between px-7 pb-9 pt-2 sm:px-8 sm:pb-10">
                <div>
                    <div v-if="status" role="status"
                         class="mb-4 rounded-2xl border border-emerald-400/30 bg-emerald-500/15 px-4 py-2.5 text-center text-xs font-semibold text-emerald-200">
                        {{ status }}
                    </div>

                    <form @submit.prevent="submit" class="space-y-5">
                        <!-- Email Pill -->
                        <div class="space-y-2 text-center">
                            <label for="email" class="block text-xs font-medium tracking-wide text-slate-400">
                                Email
                            </label>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="you@example.com"
                                class="w-full rounded-full border border-white/[0.06] bg-[#1a1a1f] px-5 py-3.5 text-center text-sm font-medium text-white placeholder:text-slate-500 transition focus:border-[#825ca7]/70 focus:bg-[#202027] focus:outline-none focus:ring-2 focus:ring-[#825ca7]/25"
                            />
                            <InputError class="mt-1 text-center text-xs text-rose-400" :message="form.errors.email" />
                        </div>

                        <!-- Password Pill -->
                        <div class="space-y-2 text-center">
                            <label for="password" class="block text-xs font-medium tracking-wide text-slate-400">
                                Password
                            </label>
                            <div class="relative">
                                <input
                                    id="password"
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

                        <!-- Signature Full-Width Gradient-Outlined Sign In Pill Button -->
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

                        <!-- Subtle Remember & Reset Controls -->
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

                            <Link
                                v-if="canResetPassword"
                                :href="route('password.request')"
                                class="font-medium text-slate-400 transition hover:text-white focus-visible:outline-none focus-visible:underline"
                            >
                                Forgot password?
                            </Link>
                        </div>
                    </form>
                </div>

                <!-- Minimalist Bottom Quick Links (Real Portal Routes Only) -->
                <div class="mt-10 pt-4 text-center">
                    <p class="text-[11px] font-medium text-slate-500">or explore NagaSync</p>
                    <div class="mt-3.5 flex items-center justify-center gap-3.5">
                        <Link :href="route('home')" aria-label="Home" title="Home"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <Home class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('explore.index')" aria-label="Explore local businesses" title="Explore Market"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <Compass class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <Link :href="route('privacy')" aria-label="Privacy notice" title="Privacy Notice"
                              class="flex h-11 w-11 items-center justify-center rounded-full bg-[#17171c] text-white transition hover:bg-[#24242c] active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/40">
                            <ShieldCheck class="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>
