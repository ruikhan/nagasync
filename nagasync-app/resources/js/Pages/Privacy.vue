<script setup>
import GovBanner from '@/Components/GovBanner.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({ version: String });
</script>

<template>
    <Head title="Privacy Notice" />
    <div class="relative min-h-screen overflow-hidden bg-ns-canvas">
        <div class="ns-cover-blur" aria-hidden="true"></div>
        <div class="ns-cover-splash" aria-hidden="true"></div>
        <div class="relative z-10">
            <GovBanner />
            <div class="p-4 sm:p-6">
                <article class="mac-window ns-enter mx-auto mt-4 max-w-2xl overflow-hidden rounded-[1.75rem] text-sm leading-relaxed text-slate-700">
                    <div class="ns-spectrum-line h-1 w-full" aria-hidden="true"></div>
                    <div class="space-y-5 p-6 sm:p-8">
                        <h1 class="text-2xl font-extrabold tracking-tight text-ns-ink">Privacy Notice</h1>
                        <p class="rounded-xl border border-amber-200/80 bg-amber-50/90 p-3 text-xs text-amber-900">
                            DRAFT TEMPLATE (version {{ version }}). Items in [brackets] must be completed, and the whole notice
                            reviewed by the LGU's Data Protection Officer, before any real use.
                        </p>

                        <section>
                            <h2 class="font-bold text-ns-ink">Who we are</h2>
                            <p>NagaSync is operated for [LGU name]. Questions go to our Data Protection Officer: [name, email, phone].</p>
                        </section>
                        <section>
                            <h2 class="font-bold text-ns-ink">What we collect, and why</h2>
                            <ul class="list-disc space-y-1 ps-5">
                                <li><strong>Account details</strong> (name, email, mobile number, barangay): to identify you, send SMS about your requests and payments, and let responders contact you.</li>
                                <li><strong>Document requests</strong>: to process barangay documents. A public verification page shows only your first name and initials.</li>
                                <li><strong>Payments</strong>: reference numbers and amounts, to record municipal fees. [Payment provider] processes the payment itself.</li>
                                <li><strong>Emergency alerts</strong>: your precise location when you press the alert button, to direct responders to you.</li>
                                <li><strong>Polls</strong>: that you voted (to prevent double voting), stored separately from what you chose.</li>
                            </ul>
                        </section>
                        <section>
                            <h2 class="font-bold text-ns-ink">Who can see it</h2>
                            <p>Barangay staff see requests in their barangay. Treasury sees payments. Responders see emergency alerts. Administrators see aggregate statistics. [Add any other recipients or processors.]</p>
                        </section>
                        <section>
                            <h2 class="font-bold text-ns-ink">How long we keep it</h2>
                            <p>[Retention periods, to be set by the LGU. Example: emergency locations removed X days after an alert is closed.]</p>
                        </section>
                        <section>
                            <h2 class="font-bold text-ns-ink">Your rights</h2>
                            <p>You may ask to access, correct, or object to the processing of your personal data, request its blocking or removal where the law allows, and complain to the National Privacy Commission. Contact the Data Protection Officer above.</p>
                        </section>

                        <Link :href="route('login')" class="inline-flex items-center rounded-xl bg-ns-violet/10 px-4 py-2 text-xs font-bold text-ns-navy transition hover:bg-ns-violet/20">← Back</Link>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>
