<script setup>
defineProps({
    alt: { type: String, default: 'NagaSync' },
    framed: { type: Boolean, default: false },
});
</script>

<template>
    <span v-if="framed"
          class="inline-flex shrink-0 items-center justify-center overflow-hidden rounded-[1.45rem] bg-white p-0.5 shadow-[0_14px_34px_-10px_rgba(30,27,58,0.38)] ring-1 ring-black/[0.06]">
        <img src="/images/nagasync-logo.png" :alt="alt" class="h-full w-full object-contain" draggable="false" />
    </span>
    <img v-else
         src="/images/nagasync-logo.png"
         :alt="alt"
         class="rounded-2xl object-contain"
         draggable="false" />
</template>
