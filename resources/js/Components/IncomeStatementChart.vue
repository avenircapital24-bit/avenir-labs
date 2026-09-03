<script setup>
import IncomeStatementChart from './Financial/IncomeStatementChart.vue';

defineProps({
  symbol: { type: String, default: 'BBCA' },
  data: { type: Object, default: null },
  currency: { type: String, default: 'IDR' },
  unit: { type: String, default: 'miliar' },
  source: { type: String, default: 'IDX' },
});
</script>

<template>
  <IncomeStatementChart
    :symbol="symbol"
    :data="data"
    :currency="currency"
    :unit="unit"
    :source="source"
  />
</template>
