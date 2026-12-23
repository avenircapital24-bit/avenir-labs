<script setup>
import { ref, computed } from 'vue';
import { rawOwnershipData, historyOwnershipData, eodData, setSelected } from '@/Composables/useOwnershipLogic';
import { idxTransactionKey, isValidIdxTransaction } from '@/Composables/ownershipIdxFeed';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtRupiahShort,
  truncateText,
  parseDateSortable,
  normalizeInvestorName,
  getEodClose,
} from '@/Composables/useOwnershipV2Helpers';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import PeriodPickerModal from '@/Components/PeriodPickerModal.vue';

const emit = defineEmits(['navigate-issuer']);

const filterSource = ref('all'); // 'all' | '5%' | '1%'
const filterAction = ref('all'); // 'all' | 'Buy' | 'Sell'
const periodFilter = ref({ preset: 'all', start: '', end: '' });
const searchQuery = ref('');
const displayLimit = ref(60);
const activeCard = ref(null);

function sanitizeIdxRole(rawRole, investor = '') {
  const s = String(rawRole || '').replace(/\s+/g, ' ').trim();
  if (
    !s ||
    s === '-' ||
    s === '—' ||
    /alamat identitas|tidak ditampilkan|not displayed|kewarganegaraan|nationality/i.test(s)
  ) {
    const isCorp = /\b(PT|CV|TBK|LIMITED|LTD|PTE|CORP|INC|INTERNASIONAL|INVESTAMA|PERSERO)\b/i.test(String(investor || ''));
    return isCorp ? 'Pemegang Saham (Korporasi)' : 'Pemegang Saham ≥5%';
  }
  return s;
}

function resolveHolderType(lf, clsOrType = '', domicile = '') {
  const flag = String(clsOrType || '').trim().toUpperCase();
  if (flag === 'L' || flag === 'LOCAL' || flag === 'LOKAL' || flag === 'DOMESTIC') return 'Domestic';
  if (flag === 'F' || flag === 'A' || flag === 'FOREIGN' || flag === 'ASING') return 'Foreign';
  const dom = String(domicile || '').trim().toUpperCase();
  if (dom && (dom.includes('INDONESIA') || dom.includes('LOCAL') || dom.includes('LOKAL') || dom === 'ID')) {
    return 'Domestic';
  }
  const lfUp = String(lf || '').trim().toUpperCase();
  if (lfUp === 'L') return 'Domestic';
  if (lfUp === 'F' || lfUp === 'A') return 'Foreign';
  return '';
}

const allFeedItems = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return [];
  const out = [];
  const latestDate = data.stats?.latestDate || '—';

  const seenIdxKeys = new Set();
  const seen5PctKeys = new Set();
  const corePdfUrls = new Set((data.changes || []).map((r) => r.pdfUrl).filter(Boolean));

  // 1. KSEI 5% daily snapshots (dan entri Laporan IDX historis jika ada di snapshot)
  const snaps = data.insiderData?.snapshots || historyOwnershipData.value?.insiderData?.snapshots || historyOwnershipData.value?.snapshots || [];
  snaps.forEach((s) => {
    Object.keys(s.issuers || {}).forEach((tkr) => {
      (s.issuers[tkr] || []).forEach((r) => {
        const isIdx = r.source === 'Laporan IDX' || Boolean(r.pdfUrl);
        const tgl = isIdx ? r.transactionDate : (s.dateNow || s.date || latestDate);
        // Never fall back to the containing KSEI snapshot date for an IDX PDF.
        if (isIdx && (corePdfUrls.has(r.pdfUrl) || !parseDateSortable(tgl).urut)) return;
        const hasFullPos = !isIdx && r.sharesNow != null && r.sharesPrev != null;
        const effectiveChange = hasFullPos ? (r.sharesNow - r.sharesPrev) : Number(r.change || 0);
        if (!effectiveChange) return;

        let computedNilai = isIdx ? (r.totalValue == null ? null : Number(r.totalValue)) : (r.totalValue || r.estValue || null);
        if (hasFullPos && effectiveChange !== r.change) {
          if (r.estPrice) {
            computedNilai = Math.round(Math.abs(effectiveChange) * r.estPrice);
          } else if (r.estValue && r.change) {
            computedNilai = Math.round((r.estValue / Math.abs(r.change)) * Math.abs(effectiveChange));
          }
        }

        if (isIdx) {
          if (!isValidIdxTransaction(r, effectiveChange)) return;
          const dedupKey = idxTransactionKey(tkr, r, tgl, effectiveChange);
          if (seenIdxKeys.has(dedupKey)) return;
          seenIdxKeys.add(dedupKey);
        } else {
          const k5 = `${tkr}|${String(r.investor || '').toUpperCase()}|${tgl}|${effectiveChange}`;
          if (seen5PctKeys.has(k5)) return;
          seen5PctKeys.add(k5);
        }
        const cleanType = isIdx ? sanitizeIdxRole(r.type, r.investor) : '';
        out.push({
          sumber: isIdx ? 'idx' : '5%',
          tanggal: tgl,
          _u: parseDateSortable(tgl),
          ticker: tkr,
          investor: r.investor || '—',
          broker: r.broker || (isIdx ? 'Keterbukaan Resmi IDX' : ''),
          aksi: effectiveChange > 0 ? 'Buy' : 'Sell',
          saham: effectiveChange,
          kini: r.sharesNow,
          kiniPct: r.pctNow,
          lalu: r.sharesPrev,
          laluPct: r.pctPrev,
          dPct: r.pctNow != null && r.pctPrev != null ? r.pctNow - r.pctPrev : null,
          nilai: computedNilai,
          estPrice: r.estPrice || null,
          harga: r.avgPrice || null,
          tujuan: r.purpose || '',
          tipe: isIdx ? cleanType : resolveHolderType(r.lf, r.type || r.cls, r.domicile),
          domisili: r.domicile || '',
          pdfUrl: r.pdfUrl || null,
        });
      });
    });
  });

  // 2. KSEI 5% changes terbaru & Laporan IDX (PDF) resmi yang diunggah
  (data.changes || []).forEach((c) => {
    const isIdx = c.source === 'Laporan IDX' || Boolean(c.pdfUrl);
    const hasFullPos = !isIdx && c.latestShares != null && c.prevShares != null;
    const rawDelta = hasFullPos ? (c.latestShares - c.prevShares) : (c.deltaShares || 0);
    if (!rawDelta) return;

    const tgl = isIdx ? (c.transactionDate || c.date) : (c.date || latestDate);
    const isSell = hasFullPos ? rawDelta < 0 : (c.direction === 'SELL' || rawDelta < 0);
    const signedDelta = isSell ? -Math.abs(rawDelta) : Math.abs(rawDelta);

    let computedNilai = isIdx ? (c.totalValue == null ? null : Number(c.totalValue)) : (c.totalValue || c.estValue || null);
    if (hasFullPos && Math.abs(rawDelta) !== Math.abs(c.deltaShares || 0)) {
      if (c.estPrice) {
        computedNilai = Math.round(Math.abs(signedDelta) * c.estPrice);
      } else if (c.estValue && c.deltaShares) {
        computedNilai = Math.round((c.estValue / Math.abs(c.deltaShares)) * Math.abs(signedDelta));
      }
    }
    if (!isIdx && computedNilai == null && signedDelta) {
      const eod = getEodClose(c.ticker, tgl, eodData.value);
      if (eod?.price) {
        computedNilai = Math.round(Math.abs(signedDelta) * eod.price);
      }
    }

    if (isIdx) {
      if (!parseDateSortable(tgl).urut || !['BUY', 'SELL'].includes(c.direction) || !isValidIdxTransaction(c, signedDelta)) return;
      const dedupKey = idxTransactionKey(c.ticker, c, tgl, signedDelta);
      if (seenIdxKeys.has(dedupKey)) return;
      seenIdxKeys.add(dedupKey);
    } else {
      const k5 = `${c.ticker || ''}|${String(c.investor || '').toUpperCase()}|${tgl}|${signedDelta}`;
      if (seen5PctKeys.has(k5)) return;
      seen5PctKeys.add(k5);
    }

    const cleanPos = isIdx ? sanitizeIdxRole(c.position, c.investor) : '';
    out.push({
      sumber: isIdx ? 'idx' : '5%',
      tanggal: tgl,
      _u: parseDateSortable(tgl),
      ticker: c.ticker || '—',
      investor: c.investor || '—',
      broker: c.broker || (isIdx ? 'Keterbukaan Resmi IDX' : ''),
      aksi: isSell ? 'Sell' : 'Buy',
      saham: signedDelta,
      kini: c.latestShares,
      kiniPct: c.latestPct,
      lalu: c.prevShares,
      laluPct: c.prevPct,
      dPct: c.deltaPct ?? (c.latestPct != null && c.prevPct != null ? c.latestPct - c.prevPct : null),
      nilai: computedNilai,
      estPrice: c.estPrice || null,
      harga: c.avgPrice || null,
      tujuan: c.purpose || '',
      tipe: isIdx ? cleanPos : resolveHolderType(c.localForeign, c.classification, c.domicile),
      domisili: c.domicile || '',
      arah: c.direction,
      pdfUrl: c.pdfUrl || null,
    });
  });

  out.sort((a, b) => b._u.urut - a._u.urut || Math.abs(b.saham) - Math.abs(a.saham));
  return out;
});

const anchorIsoDate = computed(() => {
  const firstUrut = allFeedItems.value.find((r) => r._u?.urut > 0)?._u?.urut;
  if (firstUrut) {
    const s = String(firstUrut);
    if (s.length === 8) return `${s.slice(0, 4)}-${s.slice(4, 6)}-${s.slice(6, 8)}`;
  }
  return new Date().toISOString().slice(0, 10);
});

const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toUpperCase();
  const startNum = periodFilter.value.start ? Number(periodFilter.value.start.replace(/-/g, '')) : 0;
  const endNum = periodFilter.value.end ? Number(periodFilter.value.end.replace(/-/g, '')) : 0;

  return allFeedItems.value.filter((r) => {
    if (filterSource.value !== 'all' && r.sumber !== filterSource.value) return false;
    if (filterAction.value !== 'all' && r.aksi !== filterAction.value) return false;
    if (startNum || endNum) {
      const urut = r._u?.urut || 0;
      if (!urut) return false;
      if (startNum && urut < startNum) return false;
      if (endNum && urut > endNum) return false;
    }
    if (q) {
      const hay = `${r.ticker} ${r.investor} ${r.broker}`.toUpperCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });
});

const visibleItems = computed(() => filteredItems.value.slice(0, displayLimit.value));

const summary = computed(() => {
  const list = filteredItems.value;
  const buy = list.filter((r) => r.aksi === 'Buy').length;
  const sell = list.length - buy;
  const totalVal = list.reduce((acc, r) => {
    const value = Number(r.nilai);
    return acc + (Number.isFinite(value) ? value : 0);
  }, 0);
  const lastDate = allFeedItems.value.length ? allFeedItems.value[0]._u.label : '—';
  return { buy, sell, totalVal, lastDate };
});

function setSource(src) {
  filterSource.value = src;
  displayLimit.value = 60;
}

function setAction(act) {
  filterAction.value = act;
  displayLimit.value = 60;
}

function jumpToIssuer(ticker) {
  activeCard.value = null;
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}

const activeCardHistorySvg = computed(() => {
  const card = activeCard.value;
  if (!card) return null;
  const data = rawOwnershipData.value;
  const snaps = data?.insiderData?.snapshots || historyOwnershipData.value?.insiderData?.snapshots || historyOwnershipData.value?.snapshots || [];
  const normInv = normalizeInvestorName(card.investor);
  const byDate = new Map();

  // Estimasi total saham beredar emiten untuk fallback perhitungan porsi (%) bila hanya jumlah lembar yang tersedia
  let estTotalShares = null;
  if (card.kini > 0 && card.kiniPct > 0.1 && card.kiniPct <= 100) {
    estTotalShares = (card.kini / card.kiniPct) * 100;
  } else {
    const sampleEdge = (data?.edges || []).find((e) => e.ticker === card.ticker && e.pct > 0.3 && e.shares > 0);
    if (sampleEdge) estTotalShares = (sampleEdge.shares / sampleEdge.pct) * 100;
  }

  snaps.forEach((s) => {
    const tgl = s.dateNow || s.date || '';
    const parsedDate = parseDateSortable(tgl);
    if (!parsedDate.urut) return;

    const rows = (s.issuers || {})[card.ticker] || [];
    // Pisahkan baris KSEI murni dari baris PDF IDX historis yang mungkin disuntikkan ke snapshot[0]
    const kseiMatched = rows.filter(
      (r) => r.source !== 'Laporan IDX' && !r.pdfUrl && normalizeInvestorName(r.investor) === normInv
    );
    const targetRows = kseiMatched.length
      ? kseiMatched
      : rows.filter((r) => normalizeInvestorName(r.investor) === normInv);

    if (targetRows.length) {
      const validPcts = targetRows
        .map((r) => {
          const rawP = Number(r.pctNow ?? r.pct);
          if (Number.isFinite(rawP) && rawP > 0 && rawP <= 100) return rawP;
          const sh = Number(r.sharesNow ?? r.shares);
          if (estTotalShares && Number.isFinite(sh) && sh > 0) {
            const derived = (sh / estTotalShares) * 100;
            if (derived > 0 && derived <= 100) return derived;
          }
          return null;
        })
        .filter((v) => v != null);

      if (!validPcts.length) return;

      // Bila 1 snapshot memiliki beberapa rekening kustodian KSEI milik 1 investor, jumlahkan bila wajar; bila duplikat/IDX ambil posisi terbaru/maks
      let pct = kseiMatched.length > 1 ? validPcts.reduce((a, b) => a + b, 0) : validPcts[validPcts.length - 1];
      if (pct > 100) {
        pct = Math.max(...validPcts);
      }
      if (pct > 0 && pct <= 100) {
        byDate.set(parsedDate.urut, {
          label: parsedDate.label,
          urut: parsedDate.urut,
          val: Number(pct.toFixed(2)),
        });
      }
    }
  });

  // Gabungkan juga riwayat tanggal pelaporan resmi IDX dari data.changes untuk pemegang & emiten yang sama
  (data?.changes || []).forEach((c) => {
    if (c.ticker !== card.ticker) return;
    if (normalizeInvestorName(c.investor) !== normInv) return;
    const isIdx = c.source === 'Laporan IDX' || Boolean(c.pdfUrl);
    if (!isIdx || !c.date) return;
    const u = parseDateSortable(c.date);
    if (!u.urut) return;
    let pVal = Number(c.latestPct);
    if ((!Number.isFinite(pVal) || pVal <= 0) && estTotalShares && Number(c.latestShares) > 0) {
      pVal = (Number(c.latestShares) / estTotalShares) * 100;
    }
    if (Number.isFinite(pVal) && pVal > 0 && pVal <= 100 && !byDate.has(u.urut)) {
      byDate.set(u.urut, {
        label: u.label,
        urut: u.urut,
        val: Number(pVal.toFixed(2)),
      });
    }
  });

  // Pastikan tanggal kartu yang sedang dibuka tercatat akurat
  if (card.kiniPct != null && Number(card.kiniPct) > 0 && Number(card.kiniPct) <= 100 && card._u?.urut) {
    byDate.set(card._u.urut, {
      label: card._u.label,
      urut: card._u.urut,
      val: Number(Number(card.kiniPct).toFixed(2)),
    });
  }

  const pts = Array.from(byDate.values()).sort((a, b) => a.urut - b.urut);
  const tailPts = pts.slice(-14);
  if (!tailPts.length) return null;

  const W = 540, H = 160, left = 56, right = 18, top = 16, bottom = 28;
  const pw = W - left - right;
  const ph = H - top - bottom;
  const ys = tailPts.map((p) => p.val);
  let mn = Math.min(...ys);
  let mx = Math.max(...ys);
  if (mn === mx) {
    mn = Math.max(0, mn - 0.8);
    mx = Math.min(100, mx + 0.8);
  } else {
    const pad = Math.max(0.25, (mx - mn) * 0.22);
    mn = Math.max(0, mn - pad);
    mx = Math.min(100, mx + pad);
  }
  const X = (i) => (tailPts.length === 1 ? left + pw / 2 : left + (i / (tailPts.length - 1)) * pw);
  const Y = (v) => top + ph - ((v - mn) / (mx - mn || 1)) * ph;
  const color = card.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red;

  const grid = [0, 1, 2, 3].map((g) => {
    const val = mn + ((mx - mn) * g) / 3;
    return { y: Y(val), label: `${val.toFixed(1)}%` };
  });
  const coords = tailPts.map((p, i) => ({
    x: X(i),
    y: Y(p.val),
    label: p.label,
    val: p.val,
    showLabel: false,
  }));

  // Pilih label tanggal sumbu-X dengan jarak piksel minimum (>= 74px) agar tidak pernah saling menumpuk
  const minGapPx = 74;
  if (coords.length === 1) {
    coords[0].showLabel = true;
  } else if (coords.length > 1) {
    const lastIdx = coords.length - 1;
    coords[0].showLabel = true;
    coords[lastIdx].showLabel = true;
    let prevX = coords[0].x;
    const lastX = coords[lastIdx].x;
    for (let i = 1; i < lastIdx; i++) {
      if (coords[i].x - prevX >= minGapPx && lastX - coords[i].x >= minGapPx) {
        coords[i].showLabel = true;
        prevX = coords[i].x;
      }
    }
  }

  const linePath = coords.map((c, i) => `${i === 0 ? 'M' : 'L'}${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
  return { W, H, left, right, color, grid, coords, linePath, count: pts.length };
});
</script>

<template>
  <div class="p-4">
    <!-- Bilah Ringkasan -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Aktivitas tercatat</div>
        <div class="v num">{{ fmtNum(filteredItems.length) }}</div>
        <div class="n">dari {{ fmtNum(allFeedItems.length) }} total</div>
      </div>
      <div class="ovKotak">
        <div class="k">Buy</div>
        <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtNum(summary.buy) }}</div>
        <div class="n">posisi bertambah</div>
      </div>
      <div class="ovKotak">
        <div class="k">Sell</div>
        <div class="v num" :style="{ color: OI_COLORS.red }">{{ fmtNum(summary.sell) }}</div>
        <div class="n">posisi berkurang</div>
      </div>
      <div class="ovKotak">
        <div class="k">Taksiran nilai</div>
        <div class="v num">{{ summary.totalVal ? fmtRupiahShort(summary.totalVal) : '—' }}</div>
        <div class="n">berdasarkan harga posisi</div>
      </div>
      <div class="ovKotak">
        <div class="k">Aktivitas terakhir</div>
        <div class="v num">{{ summary.lastDate }}</div>
        <div class="n">posisi terbaru</div>
      </div>
    </div>

    <!-- Filter Bar -->
    <div class="ovBar">
      <button
        v-for="src in [['all', 'Semua'], ['idx', 'Laporan IDX'], ['5%', 'KSEI 5%']]"
        :key="src[0]"
        type="button"
        class="ovPil"
        :class="{ on: filterSource === src[0] }"
        @click="setSource(src[0])"
      >
        {{ src[1] }}
      </button>
      <span class="insSep"></span>
      <button
        v-for="act in [['all', 'All Action'], ['Buy', 'Buy'], ['Sell', 'Sell']]"
        :key="act[0]"
        type="button"
        class="ovPil"
        :class="{ on: filterAction === act[0] }"
        @click="setAction(act[0])"
      >
        {{ act[1] }}
      </button>
      <span class="insSep"></span>
      <PeriodPickerModal
        v-model="periodFilter"
        :anchor-date="anchorIsoDate"
        @apply="displayLimit = 60"
      />
      <input
        v-model="searchQuery"
        class="ovCari"
        placeholder="Cari emiten, pemegang, broker…"
        @input="displayLimit = 60"
      />
      <span class="ovHasil">{{ fmtNum(filteredItems.length) }} baris</span>
    </div>

    <!-- Grid Kartu Insider -->
    <div v-if="!visibleItems.length" class="kosongGrafik">
      Belum ada aktivitas transaksi yang sesuai dengan filter.
    </div>
    <div v-else class="insGrid">
      <div
        v-for="(r, idx) in visibleItems"
        :key="idx"
        class="insCard"
        @click="activeCard = r"
      >
        <div class="insTop">
          <span class="insTgl">{{ r._u.label }}</span>
          <span class="insAksi" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ r.aksi }}
          </span>
          <span class="insArrow">›</span>
        </div>

        <div class="insNama">
          <span class="insTk">{{ r.ticker }}</span>
          <span>{{ truncateText(r.investor, 34) }}</span>
          <span class="insDelta" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ r.aksi === 'Buy' ? '↗' : '↘' }} {{ fmtNum(Math.abs(r.saham)) }}
            <template v-if="r.dPct != null">
              ({{ r.dPct >= 0 ? '+' : '' }}{{ r.dPct.toFixed(2) }}%)
            </template>
          </span>
        </div>

        <div class="insRow2">
          <span class="k">Current</span>
          <span class="v" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            <template v-if="r.kini != null">
              {{ fmtNum(r.kini) }}<template v-if="r.kiniPct != null"> ({{ fmtPct(r.kiniPct) }})</template>
            </template>
            <template v-else-if="r.kiniPct != null">{{ fmtPct(r.kiniPct) }}</template>
            <template v-else>—</template>
          </span>
        </div>
        <div class="insRow2">
          <span class="k">Previous</span>
          <span class="v">
            <template v-if="r.lalu != null">
              {{ fmtNum(r.lalu) }}<template v-if="r.laluPct != null"> ({{ fmtPct(r.laluPct) }})</template>
            </template>
            <template v-else>—</template>
          </span>
        </div>
        <div v-if="r.sumber === 'idx' && r.harga" class="insRow2">
          <span class="k">Price</span>
          <span class="v num">{{ fmtNum(Math.round(r.harga)) }}</span>
        </div>
        <div v-if="r.nilai" class="insRow2">
          <span class="k">{{ r.sumber === 'idx' ? 'Value' : 'Est. Value' }}</span>
          <span class="v num" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ fmtRupiahShort(r.nilai) }}
          </span>
        </div>
        <div class="insRow2">
          <span class="k">Broker / Validasi</span>
          <span class="v">{{ r.broker || '—' }}</span>
        </div>
        <div class="insRow2">
          <span class="k">Type</span>
          <span class="v">{{ r.tipe || '—' }}</span>
        </div>
        <div v-if="r.tujuan" class="insRow2">
          <span class="k">Tujuan</span>
          <span class="v">{{ truncateText(r.tujuan, 32) }}</span>
        </div>
        <div class="insRow2">
          <span class="k">Source</span>
          <span class="v">{{ r.sumber === 'idx' ? 'Laporan IDX' : `KSEI ${r.sumber}` }}</span>
        </div>
        <div v-if="r.pdfUrl" class="insRow2" style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed rgba(255,255,255,0.08);">
          <span class="k">Dokumen</span>
          <a :href="r.pdfUrl" target="_blank" rel="noopener noreferrer" class="pdfBadge" @click.stop>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: middle; margin-right: 3px;">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
              <polyline points="14 2 14 8 20 8"></polyline>
              <line x1="16" y1="13" x2="8" y2="13"></line>
              <line x1="16" y1="17" x2="8" y2="17"></line>
            </svg>
            PDF IDX ↗
          </a>
        </div>
      </div>
    </div>

    <div v-if="filteredItems.length > displayLimit" class="insMore">
      <button type="button" class="ovPil" @click="displayLimit += 60">
        Tampilkan {{ Math.min(60, filteredItems.length - displayLimit) }} lagi · sisa {{ fmtNum(filteredItems.length - displayLimit) }}
      </button>
    </div>

    <div class="ovNote">
      Buy dan Sell di sini mencerminkan pergerakan posisi pemegang saham KSEI (5% harian, 1% bulanan) serta Laporan Keterbukaan Informasi Kepemilikan Resmi IDX (termasuk UBO dan lampiran PDF).
    </div>

    <!-- Modal Rincian -->
    <OwnershipDetailModal
      :open="!!activeCard"
      :title="activeCard ? `${activeCard.ticker} · ${truncateText(activeCard.investor, 40)}` : ''"
      :badge="activeCard?.sumber === 'idx' ? 'Laporan IDX' : activeCard?.aksi || ''"
      :badge-class="activeCard?.aksi === 'Buy' ? 't-INCREASE' : 't-DECREASE'"
      @close="activeCard = null"
    >
      <template v-if="activeCard">
        <div class="ovModalGrid">
          <div class="ovRinci"><div class="k">Tanggal</div><div class="v">{{ activeCard._u.label }}</div></div>
          <div class="ovRinci"><div class="k">Sumber</div><div class="v">{{ activeCard.sumber === 'idx' ? 'Laporan Resmi IDX' : `KSEI ${activeCard.sumber}` }}</div></div>
          <div class="ovRinci"><div class="k">Perubahan Saham</div><div class="v">{{ activeCard.saham > 0 ? '+' : '' }}{{ fmtNum(activeCard.saham) }}</div></div>
          <div class="ovRinci"><div class="k">Perubahan Porsi</div><div class="v">{{ activeCard.dPct != null ? `${activeCard.dPct >= 0 ? '+' : ''}${activeCard.dPct.toFixed(2)}%` : '—' }}</div></div>
          <div class="ovRinci"><div class="k">Posisi Kini</div><div class="v">{{ fmtNum(activeCard.kini) }} ({{ fmtPct(activeCard.kiniPct) }})</div></div>
          <div class="ovRinci"><div class="k">Posisi Sebelumnya</div><div class="v">{{ activeCard.lalu != null ? `${fmtNum(activeCard.lalu)} (${fmtPct(activeCard.laluPct)})` : '—' }}</div></div>
          <div class="ovRinci"><div class="k">Broker / Status</div><div class="v">{{ activeCard.broker || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Tipe</div><div class="v">{{ activeCard.tipe || '—' }}</div></div>
          <div v-if="activeCard.harga" class="ovRinci"><div class="k">Price</div><div class="v num">{{ fmtNum(Math.round(activeCard.harga)) }}</div></div>
          <div v-if="activeCard.estPrice" class="ovRinci"><div class="k">Closing Price (T-2)</div><div class="v num">{{ fmtNum(Math.round(activeCard.estPrice)) }}</div></div>
          <div v-if="activeCard.nilai" class="ovRinci">
            <div class="k">{{ activeCard.sumber === 'idx' ? 'Value' : 'Est. Value (T-2)' }}</div>
            <div class="v num" :style="{ color: activeCard.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">{{ fmtRupiahShort(activeCard.nilai) }}</div>
          </div>
          <div v-if="activeCard.tujuan" class="ovRinci"><div class="k">Tujuan Transaksi</div><div class="v">{{ activeCard.tujuan }}</div></div>
          <div v-if="activeCard.ubo" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Ultimate Beneficial Owner (UBO)</div>
            <div class="v" style="color: var(--amber); font-weight: 600;">{{ activeCard.ubo }}</div>
          </div>
          <div v-if="activeCard.pengendaliLangsung" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Pengendali Langsung</div>
            <div class="v">{{ activeCard.pengendaliLangsung }}</div>
          </div>
          <div v-if="activeCard.domisili" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Alamat / Domisili</div>
            <div class="v">{{ activeCard.domisili }}</div>
          </div>
          <div v-if="activeCard.pdfUrl" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Dokumen Resmi IDX</div>
            <div class="v">
              <a :href="activeCard.pdfUrl" target="_blank" rel="noopener noreferrer" class="pdfBadge" style="font-size: 12px; padding: 4px 10px;">
                Buka Lampiran Dokumen PDF Resmi IDX ↗
              </a>
            </div>
          </div>
        </div>
        <div v-if="activeCardHistorySvg" class="ovChart" style="margin-top: 12px;">
          <div class="ovChartHead">
            Posisi pemegang ini antarwaktu
            <span>berkas {{ activeCard.sumber === 'idx' ? 'IDX' : activeCard.sumber }} · {{ activeCardHistorySvg.count }} posisi</span>
          </div>
          <svg :viewBox="`0 0 ${activeCardHistorySvg.W} ${activeCardHistorySvg.H}`" style="width: 100%; height: auto; display: block;">
            <g v-for="(g, gi) in activeCardHistorySvg.grid" :key="gi">
              <line
                :x1="activeCardHistorySvg.left"
                :x2="activeCardHistorySvg.W - activeCardHistorySvg.right"
                :y1="g.y"
                :y2="g.y"
                stroke="rgba(255,255,255,0.07)"
                stroke-dasharray="2 3"
              />
              <text
                :x="activeCardHistorySvg.left - 6"
                :y="g.y + 3"
                text-anchor="end"
                fill="#7d8f86"
                font-size="9.5"
                class="num"
              >{{ g.label }}</text>
            </g>
            <path :d="activeCardHistorySvg.linePath" fill="none" :stroke="activeCardHistorySvg.color" stroke-width="2.2" />
            <g v-for="(c, ci) in activeCardHistorySvg.coords" :key="ci">
              <circle :cx="c.x" :cy="c.y" r="3.5" :fill="activeCardHistorySvg.color" stroke="var(--card, #070E0B)" stroke-width="1.5">
                <title>{{ c.label }}: {{ fmtPct(c.val) }}</title>
              </circle>
              <text
                v-if="c.showLabel"
                :x="c.x"
                :y="activeCardHistorySvg.H - 8"
                :text-anchor="ci === 0 ? 'start' : ci === activeCardHistorySvg.coords.length - 1 ? 'end' : 'middle'"
                fill="#7d8f86"
                font-size="9"
                class="num"
              >{{ c.label }}</text>
            </g>
          </svg>
        </div>
        <div v-if="activeCard.nilai" class="ovNote" style="margin-top: 8px;">
          Taksiran nilai memakai harga penutupan (T-2 untuk KSEI) dan mengasumsikan seluruh perubahan terjadi di harga itu.
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
          <a v-if="activeCard.pdfUrl" :href="activeCard.pdfUrl" target="_blank" rel="noopener noreferrer" class="btn" style="background: rgba(53, 214, 143, 0.15); color: #35D68F; border: 1px solid rgba(53, 214, 143, 0.4);">
            Unduh / Buka PDF ↗
          </a>
          <button type="button" class="btn green" @click="jumpToIssuer(activeCard.ticker)">
            Lihat Pemegang Saham {{ activeCard.ticker }} →
          </button>
        </div>
      </template>
    </OwnershipDetailModal>
  </div>
</template>

<style scoped>
.pdfBadge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 600;
  color: #35D68F;
  background: rgba(53, 214, 143, 0.12);
  border: 1px solid rgba(53, 214, 143, 0.3);
  padding: 2px 7px;
  border-radius: 3px;
  text-decoration: none;
  transition: all 0.15s ease;
}
.pdfBadge:hover {
  background: rgba(53, 214, 143, 0.22);
  border-color: #35D68F;
  color: #fff;
}
</style>

