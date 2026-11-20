<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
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
        class="min-h-11 w-full border border-brand-border bg-brand-paper px-3 py-2 text-sm text-brand-ink placeholder:text-brand-muted focus:border-brand-emerald focus:outline-none focus:ring-2 focus:ring-brand-emerald/20 transition-colors duration-200"
        v-model="model"
        ref="input"
    />
</template>
