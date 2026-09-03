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
        class="w-full bg-white border border-[#E3E6E4] rounded-xl px-4 py-2.5 text-sm text-[#171A18] placeholder:text-[#626863]/60 focus:outline-none focus:border-[#058743] focus:ring-2 focus:ring-[#058743]/20 transition-all duration-200"
        v-model="model"
        ref="input"
    />
</template>
