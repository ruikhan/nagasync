<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    default: '',
    validator: (value) => value === null || value === undefined || typeof value === 'string' || typeof value === 'number',
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input
        class="rounded-xl border-slate-300/80 bg-white/85 shadow-sm transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/25"
        v-model="model"
        ref="input"
    />
</template>
