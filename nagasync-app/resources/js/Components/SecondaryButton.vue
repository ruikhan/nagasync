<script setup>
defineProps({
    type: {
        type: String,
        default: 'button',
    },
});
</script>

<template>
    <button :type="type" class="cc-btn cc-btn-ghost !h-auto px-5 py-2.5 disabled:cursor-not-allowed disabled:opacity-50">
        <slot />
    </button>
</template>