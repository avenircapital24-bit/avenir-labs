<script setup>
/** Tombol pilihan berjajar: rentang, mode, satuan. */
defineProps({ pilihan: { type: Array, required: true }, modelValue: { type: [String, Number, Boolean], required: true }, label: { type: String, required: true } });
defineEmits(['update:modelValue']);
</script>

<template>
  <div class="flw-pilih" role="group" :aria-label="label">
    <button v-for="[v, t] in pilihan" :key="String(v)" type="button" :class="{ on: v === modelValue }" :aria-pressed="v === modelValue" @click="$emit('update:modelValue', v)">{{ t }}</button>
  </div>
</template>
