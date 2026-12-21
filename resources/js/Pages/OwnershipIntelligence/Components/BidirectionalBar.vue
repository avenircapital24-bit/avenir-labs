<script setup>
import { ref, computed } from 'vue';
import { OI_COLORS } from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  items: { type: Array, default: () => [] }, // [{ label, sub, value, teks, warna, info, meta }]
  limit: { type: Number, default: 12 },
  limitOptions: { type: Array, default: () => [] }, // e.g. [10, 25] -> Tampilkan 10 / 25 / Semua
  allowNameSort: { type: Boolean, default: false }, // Besaran / Net / Nama (PRD v8.0 P5-02)
  sortOptions: { type: String, default: 'bidirectional' }, // 'bidirectional' | 'net' | 'unidirectional'
  clickable: { type: Boolean, default: false },
  longList: { type: Boolean, default: false },
});

const emit = defineEmits(['select']);

const sortMode = ref('abs'); // 'abs' | 'desc' | 'asc' | 'name'
const showAll = ref(false);
const activeLimit = ref(props.limit);

const tipState = ref({ visible: false, x: 0, y: 0, item: null });

function onRowEnter(item, e) {
  tipState.value = { visible: true, x: e.clientX + 14, y: e.clientY + 14, item };
}
function onRowMove(e) {
  if (!tipState.value.visible) return;
  const maxX = typeof window !== 'undefined' ? window.innerWidth - 290 : e.clientX + 14;
  const maxY = typeof window !== 'undefined' ? window.innerHeight - 90 : e.clientY + 14;
  tipState.value.x = Math.min(e.clientX + 14, Math.max(12, maxX));
  tipState.value.y = Math.min(e.clientY + 14, Math.max(12, maxY));
}
function onRowLeave() {
  tipState.value.visible = false;
}

const sortedItems = computed(() => {
  const list = [...(props.items || [])];
  if (sortMode.value === 'desc') {
    list.sort((a, b) => b.value - a.value);
  } else if (sortMode.value === 'asc') {
    list.sort((a, b) => a.value - b.value);
  } else if (sortMode.value === 'name') {
    list.sort((a, b) => String(a.label || '').localeCompare(String(b.label || '')));
  } else {
    list.sort((a, b) => Math.abs(b.value) - Math.abs(a.value));
  }
  return list;
});

const visibleItems = computed(() => {
  const lim = props.limitOptions.length ? activeLimit.value : props.limit;
  if (showAll.value || lim <= 0 || sortedItems.value.length <= lim) {
    return sortedItems.value;
  }
  return sortedItems.value.slice(0, lim);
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
      <button type="button" class="brPil" :class="{ on: sortMode === 'abs' || (sortOptions === 'unidirectional' && sortMode === 'desc') }" @click="sortMode = sortOptions === 'unidirectional' ? 'desc' : 'abs'">
        {{ sortOptions === 'unidirectional' ? 'Terbanyak' : 'Besaran' }}
      </button>
      <template v-if="sortOptions === 'unidirectional'">
        <button type="button" class="brPil" :class="{ on: sortMode === 'asc' }" @click="sortMode = 'asc'">Tersedikit</button>
        <button type="button" class="brPil" :class="{ on: sortMode === 'name' }" @click="sortMode = 'name'">Nama</button>
      </template>
      <template v-else-if="allowNameSort || sortOptions === 'net'">
        <button type="button" class="brPil" :class="{ on: sortMode === 'desc' }" @click="sortMode = 'desc'">Net</button>
        <button type="button" class="brPil" :class="{ on: sortMode === 'name' }" @click="sortMode = 'name'">Nama</button>
      </template>
      <template v-else>
        <button type="button" class="brPil" :class="{ on: sortMode === 'desc' }" @click="sortMode = 'desc'">Naik dulu</button>
        <button type="button" class="brPil" :class="{ on: sortMode === 'asc' }" @click="sortMode = 'asc'">Turun dulu</button>
      </template>

      <template v-if="limitOptions.length">
        <span class="brToolLbl" style="margin-left: 6px;">Tampilkan:</span>
        <button
          v-for="opt in limitOptions"
          :key="opt"
          type="button"
          class="brPil"
          :class="{ on: !showAll && activeLimit === opt }"
          @click="showAll = false; activeLimit = opt"
        >
          {{ opt }}
        </button>
        <button
          type="button"
          class="brPil"
          :class="{ on: showAll }"
          @click="showAll = true"
        >
          Semua
        </button>
      </template>
      <button
        v-else-if="sortedItems.length > limit"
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
        @mouseenter="onRowEnter(item, $event)"
        @mousemove="onRowMove($event)"
        @mouseleave="onRowLeave"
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

    <Teleport to="body">
      <div
        v-if="tipState.visible && tipState.item"
        id="brTip"
        :style="{ left: `${tipState.x}px`, top: `${tipState.y}px` }"
      >
        <div style="font-weight: 700; color: var(--ink, var(--brand-ink));">{{ tipState.item.label }}</div>
        <div v-if="tipState.item.sub" style="font-size: 10.5px; color: var(--muted, var(--brand-muted));">{{ tipState.item.sub }}</div>
        <div style="margin-top: 3px; font-weight: 700;" :style="{ color: valColor(tipState.item) }">
          {{ tipState.item.teks }}
        </div>
        <div v-if="tipState.item.info" style="font-size: 10.5px; color: var(--ink2, var(--brand-muted)); margin-top: 2px;">
          {{ tipState.item.info }}
        </div>
      </div>
    </Teleport>
  </div>
</template>

