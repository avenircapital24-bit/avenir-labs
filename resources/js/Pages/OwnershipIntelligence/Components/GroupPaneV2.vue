<script setup>
import { ref, computed } from 'vue';
import { rawOwnershipData, setSelected } from '@/Composables/useOwnershipLogic';
import { OI_COLORS, fmtNum, fmtPct, truncateText } from '@/Composables/useOwnershipV2Helpers';
import BidirectionalBar from './BidirectionalBar.vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';

const emit = defineEmits(['navigate-issuer']);

const searchQuery = ref('');
const sortBy = ref('emiten'); // 'emiten' | 'bobot' | 'nama'
const activeModalGroup = ref(null);

const allGroupsList = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !data.groups) return [];
  const audits = data.audits || {};
  const entities = data.entities || {};

  return Object.entries(data.groups).map(([name, g]) => {
    const rawIssuers = Array.isArray(g.issuers) ? g.issuers : [];
    const issuers = rawIssuers.map((it) => {
      const tkr = typeof it === 'string' ? it : (it.ticker || it.code || '');
      const aud = audits[`E:${tkr}`] || {};
      const ent = entities[`E:${tkr}`] || {};
      const pct = typeof it === 'object' && it.controllerPct != null ? it.controllerPct : (aud.top1 || 0);
      return {
        ticker: tkr,
        issuer: (typeof it === 'object' && it.issuer) || ent.label || tkr,
        controllerPct: Number(pct) || 0,
        controlLabel: (typeof it === 'object' && it.controlLabel) || aud.controlLabel || '—',
      };
    }).sort((a, b) => b.controllerPct - a.controllerPct);

    const tier = g.tier || (g.ubo ? 'A' : 'C');
    const totalWeight = issuers.reduce((acc, i) => acc + i.controllerPct, 0);

    return {
      id: g.id || name,
      nama: name,
      label: g.label || name,
      ubo: g.ubo || g.controller || 'Belum diverifikasi',
      tier,
      statusUbo: g.statusUbo || (tier === 'A' ? 'UBO eksplisit' : 'Induk korporasi / tokoh terkait'),
      jenisUbo: g.jenisUbo || '—',
      jangkar: g.jangkar || (issuers[0]?.ticker || ''),
      kategori: g.kategori || g.sector || '',
      prioritas: g.prioritas || '—',
      catatanUbo: g.catatanUbo || g.note || '',
      sumberUbo: g.sumberUbo || '',
      issuers,
      jumlah: issuers.length,
      bobot: totalWeight,
      claims: Array.isArray(g.claims) ? g.claims : (Array.isArray(g.holdings) ? g.holdings : []),
      rantai: Array.isArray(g.rantai) ? g.rantai : [],
    };
  });
});

const summaryStats = computed(() => {
  const list = allGroupsList.value;
  const tierCounts = { A: 0, B: 0, C: 0, D: 0, E: 0 };
  const issuerSet = new Set();

  list.forEach((g) => {
    if (tierCounts[g.tier] !== undefined) tierCounts[g.tier]++;
    g.issuers.forEach((i) => issuerSet.add(i.ticker));
  });

  return {
    totalGroups: list.length,
    tierCounts,
    coveredIssuers: issuerSet.size,
  };
});

const filteredGroups = computed(() => {
  const q = searchQuery.value.trim().toUpperCase();
  let list = allGroupsList.value;

  if (q) {
    list = list.filter((g) => {
      if (g.label.toUpperCase().includes(q)) return true;
      if (g.ubo.toUpperCase().includes(q)) return true;
      return g.issuers.some((i) => i.ticker.toUpperCase().includes(q) || i.issuer.toUpperCase().includes(q));
    });
  }

  const sorted = [...list];
  if (sortBy.value === 'bobot') {
    sorted.sort((a, b) => b.bobot - a.bobot || b.jumlah - a.jumlah);
  } else if (sortBy.value === 'nama') {
    sorted.sort((a, b) => a.label.localeCompare(b.label));
  } else {
    sorted.sort((a, b) => b.jumlah - a.jumlah || b.bobot - a.bobot);
  }
  return sorted;
});

const topChartItems = computed(() => {
  return filteredGroups.value
    .filter((g) => g.jumlah > 0)
    .map((g) => ({
      label: g.label,
      sub: `${g.tier} · ${truncateText(g.ubo, 30)}`,
      value: g.jumlah,
      teks: `${g.jumlah} emiten`,
      warna: OI_COLORS.blue,
      meta: g,
    }));
});

const modalBarItems = computed(() => {
  const g = activeModalGroup.value;
  if (!g) return [];
  return g.issuers.slice(0, 18).map((i) => ({
    label: i.ticker,
    sub: truncateText(i.issuer, 28),
    value: i.controllerPct || 0,
    teks: `${(i.controllerPct || 0).toFixed(2)}%`,
    warna: i.controllerPct >= 50 ? OI_COLORS.green : i.controllerPct >= 20 ? OI_COLORS.amber : OI_COLORS.blue,
    meta: i,
  }));
});

function tierLabel(t) {
  return { A: 'UBO', B: 'Terkait', C: 'Induk', D: 'Belum cukup', E: 'Individu' }[t] || '—';
}

function jumpToIssuer(ticker) {
  activeModalGroup.value = null;
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}
</script>

<template>
  <div>
    <!-- Bilah Ringkasan Konglomerasi -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Grup terkonsolidasi</div>
        <div class="v num">{{ fmtNum(summaryStats.totalGroups) }}</div>
        <div class="n">master konglomerasi Avenir</div>
      </div>
      <div class="ovKotak">
        <div class="k">UBO eksplisit (A)</div>
        <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtNum(summaryStats.tierCounts.A) }}</div>
        <div class="n">dilaporkan emiten jangkar</div>
      </div>
      <div class="ovKotak">
        <div class="k">Tokoh / keluarga (B)</div>
        <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtNum(summaryStats.tierCounts.B) }}</div>
        <div class="n">terkait, belum tentu UBO</div>
      </div>
      <div class="ovKotak">
        <div class="k">Induk korporasi (C)</div>
        <div class="v num" :style="{ color: OI_COLORS.blue }">{{ fmtNum(summaryStats.tierCounts.C) }}</div>
        <div class="n">UBO orang belum ditelusuri</div>
      </div>
      <div class="ovKotak">
        <div class="k">Belum cukup bukti (D)</div>
        <div class="v num" :style="{ color: OI_COLORS.muted }">{{ fmtNum(summaryStats.tierCounts.D) }}</div>
        <div class="n">perlu riset lanjutan</div>
      </div>
      <div class="ovKotak">
        <div class="k">Emiten tercakup</div>
        <div class="v num">{{ fmtNum(summaryStats.coveredIssuers) }}</div>
        <div class="n">punya kaitan grup</div>
      </div>
    </div>

    <div class="ovNote" style="padding: 0 0 12px;">
      Tingkat bukti: <b>A</b> UBO dilaporkan resmi · <b>B</b> tokoh atau keluarga terkait ·
      <b>C</b> induk korporasi atau negara · <b>D</b> identitas belum cukup dibuktikan · <b>E</b> investor individu.
    </div>

    <!-- Grafik Bar Top Grup -->
    <div class="ovChart">
      <div class="ovChartHead">
        Grup dengan emiten terbanyak
        <span>14 teratas</span>
      </div>
      <BidirectionalBar
        :items="topChartItems"
        :limit="14"
        :clickable="true"
        sort-options="unidirectional"
        @select="(item) => { if (item.meta) activeModalGroup = item.meta; }"
      />
    </div>

    <!-- Bar Pencarian & Urutan -->
    <div class="ovBar">
      <input
        v-model="searchQuery"
        class="ovCari"
        placeholder="Cari grup, UBO, atau ticker…"
      />
      <button type="button" class="ovPil" :class="{ on: sortBy === 'emiten' }" @click="sortBy = 'emiten'">Terbanyak emiten</button>
      <button type="button" class="ovPil" :class="{ on: sortBy === 'bobot' }" @click="sortBy = 'bobot'">Bobot kendali</button>
      <button type="button" class="ovPil" :class="{ on: sortBy === 'nama' }" @click="sortBy = 'nama'">Abjad</button>
      <span class="ovHasil">{{ fmtNum(filteredGroups.length) }} grup</span>
    </div>

    <!-- Grid Kartu Konglomerasi -->
    <div v-if="!filteredGroups.length" class="kosongGrafik">
      Tidak ada grup konglomerasi yang sesuai dengan pencarian.
    </div>
    <div v-else class="grpGrid">
      <div
        v-for="g in filteredGroups"
        :key="g.id"
        class="grpCard"
        @click="activeModalGroup = g"
      >
        <div class="grpTop">
          <div class="grpNama">{{ g.label }}</div>
          <div class="grpJml">{{ g.jumlah }} emiten</div>
        </div>
        <div class="grpUbo" :class="`tier-${g.tier}`">
          <span class="grpTier">{{ g.tier }}</span>
          {{ tierLabel(g.tier) }} · {{ truncateText(g.ubo, 36) }}
        </div>
        <div v-if="g.kategori" class="grpKat">
          {{ g.kategori }}<template v-if="g.jangkar"> · jangkar {{ g.jangkar }}</template>
        </div>
        <div class="grpChips">
          <span v-for="it in g.issuers.slice(0, 12)" :key="it.ticker" class="grpChip">
            <b>{{ it.ticker }}</b>
            <i
              v-if="it.controllerPct"
              :style="{ color: it.controllerPct >= 50 ? OI_COLORS.green : it.controllerPct >= 20 ? OI_COLORS.amber : OI_COLORS.muted }"
            >
              {{ it.controllerPct.toFixed(1) }}%
            </i>
          </span>
          <span v-if="g.jumlah > 12" class="grpChip more">+{{ g.jumlah - 12 }}</span>
        </div>
      </div>
    </div>

    <!-- Modal Rincian Grup -->
    <OwnershipDetailModal
      :open="!!activeModalGroup"
      :title="activeModalGroup?.label || ''"
      @close="activeModalGroup = null"
    >
      <template v-if="activeModalGroup">
        <div class="ovModalGrid">
          <div class="ovRinci"><div class="k">Identitas terkait</div><div class="v">{{ activeModalGroup.ubo }}</div></div>
          <div class="ovRinci"><div class="k">Tingkat bukti</div><div class="v">{{ activeModalGroup.statusUbo }}</div></div>
          <div class="ovRinci"><div class="k">Jenis</div><div class="v">{{ activeModalGroup.jenisUbo || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Emiten jangkar</div><div class="v">{{ activeModalGroup.jangkar || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Kategori</div><div class="v">{{ activeModalGroup.kategori || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Prioritas verifikasi</div><div class="v">{{ activeModalGroup.prioritas || '—' }}</div></div>
          <div v-if="activeModalGroup.catatanUbo" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Catatan UBO / Rantai</div>
            <div class="v" style="font-weight: 400; font-size: 12px;">{{ activeModalGroup.catatanUbo }}</div>
          </div>
        </div>

        <div class="ovChart">
          <div class="ovChartHead">
            Porsi pemegang terbesar tiap emiten
            <span>klik baris untuk buka emiten</span>
          </div>
          <BidirectionalBar
            :items="modalBarItems"
            :limit="18"
            :clickable="true"
            @select="(item) => { if (item.meta) jumpToIssuer(item.meta.ticker); }"
          />
        </div>

        <div v-if="activeModalGroup.claims && activeModalGroup.claims.length" class="ovChart" style="margin-top: 12px;">
          <div class="ovChartHead">
            Klaim kepemilikan bersumber &amp; chain of control
            <span>{{ activeModalGroup.claims.length }} catatan riset</span>
          </div>
          <div style="display: flex; flex-direction: column; gap: 6px; padding: 6px 0;">
            <div
              v-for="(c, cIdx) in activeModalGroup.claims"
              :key="cIdx"
              style="display: grid; grid-template-columns: 64px minmax(140px, 1.4fr) 74px 92px minmax(110px, 1fr) minmax(160px, 1.5fr); gap: 8px; align-items: center; padding: 8px 10px; border-radius: 6px; background: rgba(255,255,255,0.025); border: 1px solid rgba(255,255,255,0.06); font-size: 11px; cursor: pointer;"
              @click="jumpToIssuer(c.ticker)"
            >
              <b :style="{ color: OI_COLORS.green }">{{ c.ticker }}</b>
              <span style="color: #e2e8f0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                {{ c.legalHolder || '—' }}
              </span>
              <span class="num" style="text-align: right; font-weight: 700; color: #f8fafc;">
                {{ c.pct != null ? fmtPct(c.pct) : '—' }}
              </span>
              <span class="num" style="color: #94a3b8; font-size: 10px;">
                {{ c.date || '—' }}
              </span>
              <span style="color: #cbd5e1;">
                {{ c.relationType || '—' }}
              </span>
              <span style="color: #94a3b8; font-size: 10px; line-height: 1.3;">
                {{ truncateText(c.auditStatus || c.chainNote || c.sourceSheet || '—', 72) }}
              </span>
            </div>
          </div>
        </div>

        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Emiten</th>
                <th>Nama</th>
                <th style="text-align: right;">Pemegang terbesar</th>
                <th>Struktur kendali</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="it in activeModalGroup.issuers"
                :key="it.ticker"
                style="cursor: pointer;"
                @click="jumpToIssuer(it.ticker)"
              >
                <td><b :style="{ color: OI_COLORS.green }">{{ it.ticker }}</b></td>
                <td>{{ truncateText(it.issuer, 44) }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">
                  {{ it.controllerPct ? fmtPct(it.controllerPct) : '—' }}
                </td>
                <td>{{ it.controlLabel || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </OwnershipDetailModal>
  </div>
</template>

