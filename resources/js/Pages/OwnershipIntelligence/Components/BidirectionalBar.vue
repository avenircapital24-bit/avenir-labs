<script setup>
import { ref, computed } from 'vue';
import { OI_COLORS } from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  items: { type: Array, default: () => [] }, // [{ label, sub, value, teks, warna, info, meta }]
  limit: { type: Number, default: 12 },
  clickable: { type: Boolean, default: false },
  longList: { type: Boolean, default: false },
});

const emit = defineEmits(['select']);

const sortMode = ref('abs'); // 'abs' | 'desc' | 'asc'
const showAll = ref(false);

const sortedItems = computed(() => {
  const list = [...(props.items || [])];
  if (sortMode.value === 'desc') {
    list.sort((a, b) => b.value - a.value);
  } else if (sortMode.value === 'asc') {
    list.sort((a, b) => a.value - b.value);
  } else {
    list.sort((a, b) => Math.abs(b.value) - Math.abs(a.value));
  }
  return list;
});

const visibleItems = computed(() => {
  if (showAll.value || sortedItems.value.length <= props.limit) {
    return sortedItems.value;
  }
  return sortedItems.value.slice(0, props.limit);
});

const scaleBounds = computed(() => {
  const vals = visibleItems.value.map((d) => Number(d.value) || 0);
  const maxPos = Math.max(0, ...vals);
  const minNeg = Math.min(0, ...vals);
  const hasNeg = minNeg < 0;
  const hasPos = maxPos > 0;
  const span = Math.max(maxPos - minNeg, 1);
  const zeroPct = hasNeg ? (Math.abs(minNeg) / span) * 100 : 0;
  return { maxPos, minNeg, hasNeg, hasPos, span, zeroPct };
});

function barStyle(item) {
  const { span, zeroPct } = scaleBounds.value;
  const val = Number(item.value) || 0;
  const widthPct = Math.max((Math.abs(val) / span) * 100, val !== 0 ? 1.5 : 0);
  const leftPct = val >= 0 ? zeroPct : Math.max(0, zeroPct - widthPct);
  const color = item.warna || (val >= 0 ? OI_COLORS.green : OI_COLORS.red);
  return {
    left: `${leftPct.toFixed(2)}%`,
    width: `${widthPct.toFixed(2)}%`,
    background: color,
  };
}

function valColor(item) {
  if (item.warna) return item.warna;
  return item.value >= 0 ? OI_COLORS.green : OI_COLORS.red;
}
</script>

<template>
  <div v-if="!items || !items.length" class="kosongGrafik">
    Tidak ada data untuk ditampilkan.
  </div>
  <div v-else class="brWrap">
    <div class="brTool">
      <span class="brToolLbl">Urut:</span>
      <button type="button" class="brPil" :class="{ on: sortMode === 'abs' }" @click="sortMode = 'abs'">Besaran</button>
      <button type="button" class="brPil" :class="{ on: sortMode === 'desc' }" @click="sortMode = 'desc'">Naik dulu</button>
      <button type="button" class="brPil" :class="{ on: sortMode === 'asc' }" @click="sortMode = 'asc'">Turun dulu</button>
      <button
        v-if="sortedItems.length > limit"
        type="button"
        class="brPil"
        :class="{ on: showAll }"
        @click="showAll = !showAll"
      >
        {{ showAll ? `Ringkas (${limit})` : `Semua (${sortedItems.length})` }}
      </button>
      <span class="brHit">{{ visibleItems.length }} dari {{ sortedItems.length }}</span>
    </div>

    <div class="brList" :class="{ panjang: longList || showAll }">
      <div
        v-for="(item, idx) in visibleItems"
        :key="idx"
        class="brRow"
        :class="{ bisaKlik: clickable }"
        :title="item.info ? `${item.label}: ${item.teks} (${item.info})` : `${item.label}: ${item.teks}`"
        @click="clickable && emit('select', item)"
      >
        <div class="brLbl">
          <b>{{ item.label }}</b>
          <i v-if="item.sub">{{ item.sub }}</i>
        </div>
        <div class="brTrack">
          <div class="brZero" :style="{ left: `${scaleBounds.zeroPct.toFixed(2)}%` }"></div>
          <div class="brBar" :style="barStyle(item)"></div>
        </div>
        <div class="brVal" :style="{ color: valColor(item) }">{{ item.teks }}</div>
      </div>
    </div>
  </div>
</template>

