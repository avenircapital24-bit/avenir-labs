<script setup>
import { ref, computed } from 'vue';
import { Globe, Search, Megaphone, Download, RefreshCw, SlidersHorizontal, CheckCircle2, AlertCircle } from '@lucide/vue';

const props = defineProps({
  initialAudience: { type: Object, default: () => ({}) },
  initialSearchConsole: { type: Object, default: () => ({}) },
  initialAdPerformance: { type: Object, default: () => ({}) },
});

const days = ref(28);
const gscScope = ref('all'); // 'all' | 'news'
const loading = ref(false);
const loadError = ref('');

const audience = ref(props.initialAudience || {});
const gsc = ref(props.initialSearchConsole || {});
const ads = ref(props.initialAdPerformance || {});

const editingCampaign = ref(null);
const savingCampaign = ref(false);
const saveFeedback = ref('');

async function fetchGoogleData(forceRefresh = false) {
  loading.value = true;
  loadError.value = '';
  try {
    const params = new URLSearchParams({
      days: String(days.value),
      scope: gscScope.value,
      refresh: forceRefresh ? '1' : '0',
    });
    const res = await fetch(`/admin/dashboard/google-analytics?${params.toString()}`, {
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) throw new Error();
    const json = await res.json();
    audience.value = json.google_audience || {};
    gsc.value = json.google_search_console || {};
    ads.value = json.ad_performance || {};
  } catch {
    days.value = ads.value.days ?? 28;
    gscScope.value = gsc.value.scope ?? 'all';
    loadError.value = 'Gagal memuat laporan. Angka yang tampil berasal dari pemuatan sebelumnya.';
  } finally {
    loading.value = false;
  }
}

function setDays(d) {
  if (loading.value || days.value === d) return;
  days.value = d;
  fetchGoogleData(false);
}

function setGscScope(scope) {
  if (loading.value || gscScope.value === scope) return;
  gscScope.value = scope;
  fetchGoogleData(false);
}

const totalChannelSessions = computed(() => {
  return (audience.value.channels || []).reduce((sum, ch) => sum + Number(ch.sessions || 0), 0);
});

function channelPct(sessions) {
  if (!totalChannelSessions.value) return 0;
  return Math.round((Number(sessions || 0) / totalChannelSessions.value) * 100);
}

function openEditCampaign(c) {
  editingCampaign.value = { ...c };
  saveFeedback.value = '';
}

async function saveCampaign() {
  if (!editingCampaign.value) return;
  savingCampaign.value = true;
  saveFeedback.value = '';
  try {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await fetch('/admin/dashboard/ads-campaign', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
      body: JSON.stringify({
        ...editingCampaign.value,
        days: days.value,
      }),
    });
    if (res.ok) {
      const json = await res.json();
      ads.value = json.ads || ads.value;
      editingCampaign.value = null;
      saveFeedback.value = 'Kampanye slot Berita diperbarui.';
      setTimeout(() => { saveFeedback.value = ''; }, 3000);
    } else {
      saveFeedback.value = 'Gagal menyimpan perubahan.';
    }
  } finally {
    savingCampaign.value = false;
  }
}
</script>

<template>
  <section class="space-y-6 pt-2" aria-label="Proposal Ads, GA4, dan Search Console">
    <!-- Section Header + Global Controls -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-t border-emerald-950/40 pt-6">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-widest text-emerald-400 font-mono">
          Proposal Ads &amp; Akuisisi Organik
        </div>
        <h3 class="text-base sm:text-lg font-bold text-white mt-0.5">
          Audiens GA4, Trafik Organik Google &amp; Performa Iklan
        </h3>
        <p class="text-[11px] sm:text-xs text-slate-400 mt-0.5">
          Ketiga metrik dipisahkan: <strong>Sesi/Pageviews (GA4)</strong>, <strong>Klik/Tayangan Penelusuran (Search Console)</strong>, dan <strong>Impresi/Klik Iklan (Slot Berita)</strong>.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-lg bg-[#090b0a] border border-emerald-950/40 p-0.5">
          <button
            v-for="d in [7, 28]"
            :key="d"
            type="button"
            @click="setDays(d)"
            :class="[
              'px-3 py-1.5 rounded-md text-xs font-semibold transition-all cursor-pointer',
              days === d
                ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30'
                : 'text-slate-400 hover:text-white'
            ]"
          >
            {{ d }} Hari
          </button>
        </div>

        <button
          type="button"
          @click="fetchGoogleData(true)"
          :disabled="loading"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#121614] border border-emerald-950/40 text-xs font-semibold text-slate-300 hover:text-white hover:border-emerald-500/40 transition-all cursor-pointer disabled:opacity-50"
        >
          <RefreshCw :class="['w-3.5 h-3.5 text-emerald-400', loading ? 'animate-spin' : '']" />
          Sync
        </button>
      </div>
    </div>

    <p v-if="loadError" role="alert" class="text-xs text-amber-300">{{ loadError }}</p>

    <!-- PANEL 1 & PANEL 2 GRID -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
      <!-- PANEL 1: AUDIENS WEBSITE (GA4 DATA API) -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-5 sm:p-6 shadow-xl space-y-5">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <Globe class="w-4 h-4 text-emerald-400 shrink-0" />
              <h4 class="text-sm sm:text-base font-bold text-white">1. Audiens Website (GA4)</h4>
            </div>
            <p class="text-[11px] text-slate-400 mt-1">
              Properti: <span class="font-mono text-slate-300">{{ audience.property_id || '538070303' }}</span> ({{ audience.measurement_id || 'G-VVE4HBF826' }})
            </p>
            <p v-if="audience.start_date" class="text-[11px] text-slate-400">{{ audience.start_date }} s/d {{ audience.end_date }} (WIB)</p>
          </div>
          <span
            v-if="audience.connected"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-[10px] font-semibold text-emerald-300 font-mono"
          >
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
            Realtime 30m: {{ audience.realtime_users ?? 'tidak tersedia' }}
          </span>
          <span
            v-else
            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/20 text-[10px] font-semibold text-amber-300"
          >
            <AlertCircle class="w-3 h-3" /> Belum Terhubung
          </span>
        </div>

        <div v-if="!audience.connected" class="rounded-xl bg-amber-950/20 border border-amber-500/20 p-4 text-xs text-amber-200">
          {{ audience.error || 'Data GA4 belum tersedia.' }}
        </div>

        <template v-else>
          <!-- KPI Row -->
          <div class="grid grid-cols-3 gap-3">
            <div class="rounded-xl bg-[#090b0a]/60 border border-emerald-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Sesi</div>
              <div class="text-xl sm:text-2xl font-black text-white font-mono tabular-nums mt-1">
                {{ Number(audience.sessions || 0).toLocaleString('id-ID') }}
              </div>
            </div>
            <div class="rounded-xl bg-[#090b0a]/60 border border-emerald-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Pageviews</div>
              <div class="text-xl sm:text-2xl font-black text-white font-mono tabular-nums mt-1">
                {{ Number(audience.pageviews || 0).toLocaleString('id-ID') }}
              </div>
            </div>
            <div class="rounded-xl bg-[#090b0a]/60 border border-emerald-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Pengguna Aktif</div>
              <div class="text-xl sm:text-2xl font-black text-white font-mono tabular-nums mt-1">
                {{ Number(audience.active_users || 0).toLocaleString('id-ID') }}
              </div>
            </div>
          </div>

          <div
            v-if="Number(audience.sessions || 0) === 0"
            class="rounded-xl bg-emerald-950/20 border border-emerald-800/30 px-3.5 py-2.5 text-[11px] text-emerald-200/90"
          >
            GA4 tidak melaporkan sesi untuk periode ini.
          </div>

          <!-- Breakdown Kanal -->
          <div>
            <div class="text-xs font-semibold text-slate-300 mb-2.5">Sesi per Kanal</div>
            <p v-if="!audience.channels" class="text-xs text-amber-300 mb-2">Rincian kanal tidak tersedia.</p>
            <p v-else-if="totalChannelSessions !== audience.sessions" role="status" class="text-xs text-amber-300 mb-2">
              Rincian kanal berjumlah {{ totalChannelSessions.toLocaleString('id-ID') }} sesi, berbeda dari total GA4 ({{ audience.sessions }}). Persentase memakai total rincian; jangan gunakan untuk proposal sebelum diverifikasi.
            </p>
            <div class="space-y-2">
              <div
                v-for="ch in audience.channels || []"
                :key="ch.key"
                class="flex items-center justify-between gap-3 rounded-lg bg-[#090b0a]/40 px-3 py-2 border border-emerald-950/20"
              >
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between text-xs mb-1">
                    <span class="font-medium text-slate-200">{{ ch.label }}</span>
                    <span class="font-mono text-slate-300 tabular-nums">
                      {{ Number(ch.sessions || 0).toLocaleString('id-ID') }} sesi
                      <span class="text-slate-500 text-[10px]">({{ channelPct(ch.sessions) }}%)</span>
                    </span>
                  </div>
                  <div class="h-1.5 w-full rounded-full bg-slate-800/80 overflow-hidden">
                    <div
                      class="h-full rounded-full bg-emerald-400/80 transition-all"
                      :style="{ width: `${channelPct(ch.sessions)}%` }"
                    ></div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Top Pages GA4 -->
          <div>
            <div class="text-xs font-semibold text-slate-300 mb-2">Halaman Teratas (GA4)</div>
            <div v-if="(audience.top_pages || []).length" class="overflow-x-auto">
              <table class="w-full text-left text-xs">
                <thead>
                  <tr class="border-b border-emerald-950/40 text-[10px] uppercase tracking-wider text-slate-400 font-mono">
                    <th class="py-2 pr-3">Path Halaman</th>
                    <th class="py-2 px-2 text-right">Sesi</th>
                    <th class="py-2 pl-2 text-right">Pageviews</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-emerald-950/20">
                  <tr v-for="(p, idx) in audience.top_pages" :key="idx" class="hover:bg-white/[0.02]">
                    <td class="py-2 pr-3 font-mono text-[11px] text-slate-200 truncate max-w-[260px]" :title="p.path">
                      {{ p.path }}
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums text-slate-300">
                      {{ Number(p.sessions).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-2 pl-2 text-right font-mono tabular-nums text-emerald-300 font-semibold">
                      {{ Number(p.pageviews).toLocaleString('id-ID') }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="text-xs text-slate-400 italic py-2">{{ audience.top_pages ? 'Belum ada baris halaman di periode ini.' : 'Laporan halaman tidak tersedia.' }}</p>
          </div>
        </template>
      </div>

      <!-- PANEL 2: TRAFIK ORGANIK GOOGLE (SEARCH CONSOLE API) -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-5 sm:p-6 shadow-xl space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <Search class="w-4 h-4 text-sky-400 shrink-0" />
              <h4 class="text-sm sm:text-base font-bold text-white">2. Trafik Organik Google (Search Console)</h4>
            </div>
            <p class="text-[11px] text-slate-400 mt-1">
              <span v-if="gsc.start_date">{{ gsc.start_date }} s/d {{ gsc.end_date }} (Waktu Pasifik) · </span>Data terakhir GSC:
              <span class="font-mono text-sky-300 font-semibold">{{ gsc.last_data_date || '—' }}</span>
              <span class="text-slate-500 ml-1">(terpisah dari pageviews &amp; tayangan iklan)</span>
            </p>
          </div>

          <!-- Filter Semua Halaman vs Berita -->
          <div class="inline-flex rounded-lg bg-[#090b0a] border border-emerald-950/40 p-0.5 self-start">
            <button
              type="button"
              @click="setGscScope('all')"
              :class="[
                'px-2.5 py-1 rounded-md text-[11px] font-semibold transition-all cursor-pointer',
                gscScope === 'all'
                  ? 'bg-sky-500/20 text-sky-300 border border-sky-500/30'
                  : 'text-slate-400 hover:text-white'
              ]"
            >
              Semua Halaman
            </button>
            <button
              type="button"
              @click="setGscScope('news')"
              :class="[
                'px-2.5 py-1 rounded-md text-[11px] font-semibold transition-all cursor-pointer',
                gscScope === 'news'
                  ? 'bg-sky-500/20 text-sky-300 border border-sky-500/30'
                  : 'text-slate-400 hover:text-white'
              ]"
            >
              Berita (/news)
            </button>
          </div>
        </div>

        <div v-if="!gsc.connected" class="rounded-xl bg-amber-950/20 border border-amber-500/20 p-4 text-xs text-amber-200">
          {{ gsc.error || 'Data Search Console belum tersedia.' }}
        </div>

        <template v-else>
          <!-- KPI Row -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="rounded-xl bg-[#090b0a]/60 border border-sky-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Klik</div>
              <div class="text-xl font-black text-white font-mono tabular-nums mt-1">
                {{ Number(gsc.clicks || 0).toLocaleString('id-ID') }}
              </div>
            </div>
            <div class="rounded-xl bg-[#090b0a]/60 border border-sky-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Tayangan</div>
              <div class="text-xl font-black text-white font-mono tabular-nums mt-1">
                {{ Number(gsc.impressions || 0).toLocaleString('id-ID') }}
              </div>
            </div>
            <div class="rounded-xl bg-[#090b0a]/60 border border-sky-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">CTR</div>
              <div class="text-xl font-black text-sky-300 font-mono tabular-nums mt-1">
                {{ gsc.ctr ?? 0 }}%
              </div>
            </div>
            <div class="rounded-xl bg-[#090b0a]/60 border border-sky-950/30 p-3.5">
              <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Posisi Rata-rata</div>
              <div class="text-xl font-black text-white font-mono tabular-nums mt-1">
                {{ gsc.position ?? 0 }}
              </div>
            </div>
          </div>

          <!-- Daftar Berita Teratas dari Google Search -->
          <div>
            <div class="flex items-center justify-between mb-2">
              <div class="text-xs font-semibold text-slate-300">
                Daftar Berita Teratas di Google Search ({{ gsc.days }} Hari)
              </div>
              <span class="text-[10px] font-mono text-slate-500">Top /news/</span>
            </div>
            <div v-if="(gsc.top_news || []).length" class="overflow-x-auto">
              <table class="w-full text-left text-xs">
                <thead>
                  <tr class="border-b border-emerald-950/40 text-[10px] uppercase tracking-wider text-slate-400 font-mono">
                    <th class="py-2 pr-3">URL Berita</th>
                    <th class="py-2 px-2 text-right">Klik</th>
                    <th class="py-2 px-2 text-right">Tayangan</th>
                    <th class="py-2 px-2 text-right">CTR</th>
                    <th class="py-2 pl-2 text-right">Posisi</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-emerald-950/20">
                  <tr v-for="(item, idx) in gsc.top_news" :key="idx" class="hover:bg-white/[0.02]">
                    <td class="py-2 pr-3 font-mono text-[11px] text-slate-200 truncate max-w-[230px]" :title="item.url">
                      <a :href="item.url" target="_blank" rel="noopener" class="hover:text-sky-300 transition">
                        {{ item.path }}
                      </a>
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums text-white font-semibold">
                      {{ Number(item.clicks).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums text-slate-300">
                      {{ Number(item.impressions).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums text-sky-300">
                      {{ item.ctr }}%
                    </td>
                    <td class="py-2 pl-2 text-right font-mono tabular-nums text-slate-400">
                      {{ item.position }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="text-xs text-slate-400 italic py-2">{{ gsc.top_news ? 'Belum ada data klik/tayangan berita di periode ini.' : 'Laporan halaman berita tidak tersedia.' }}</p>
          </div>
        </template>
      </div>
    </div>

    <!-- PANEL 3: PERFORMA IKLAN (1 SLOT HALAMAN BERITA + EKSPOR CSV) -->
    <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-5 sm:p-6 shadow-xl space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <div class="flex items-center gap-2">
            <Megaphone class="w-4 h-4 text-amber-400 shrink-0" />
            <h4 class="text-sm sm:text-base font-bold text-white">3. Performa Iklan (Slot Halaman Berita)</h4>
          </div>
          <p class="text-[11px] text-slate-400 mt-1">
            Periode: <span class="font-mono text-slate-300">{{ ads.start_date }} s/d {{ ads.end_date }}</span> ·
            WIB · Detail berita; filter admin/internal historis belum terverifikasi
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <span v-if="saveFeedback" class="inline-flex items-center gap-1 text-xs text-emerald-300">
            <CheckCircle2 class="w-3.5 h-3.5" /> {{ saveFeedback }}
          </span>
          <a
            :href="`/admin/dashboard/ads-export?days=${ads.days}&end_date=${ads.end_date}`"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/25 transition-all"
          >
            <Download class="w-3.5 h-3.5" />
            Ekspor CSV ({{ ads.days }} Hari)
          </a>
        </div>
      </div>

      <!-- KPI Summary Performa Iklan -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="rounded-xl bg-[#090b0a]/60 border border-amber-950/30 p-3.5">
          <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Iklan Tampil</div>
          <div class="text-xl font-black text-white font-mono tabular-nums mt-1">
            {{ Number(ads.totals?.impressions || 0).toLocaleString('id-ID') }}
          </div>
        </div>
        <div class="rounded-xl bg-[#090b0a]/60 border border-amber-950/30 p-3.5">
          <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Tayangan Terlihat (≥50% selama ≥1 detik)</div>
          <div class="text-xl font-black text-white font-mono tabular-nums mt-1">
            {{ Number(ads.totals?.viewable || 0).toLocaleString('id-ID') }}
            <span class="text-xs font-normal text-slate-400">({{ ads.totals?.viewability ?? 0 }}%)</span>
          </div>
        </div>
        <div class="rounded-xl bg-[#090b0a]/60 border border-amber-950/30 p-3.5">
          <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Klik</div>
          <div class="text-xl font-black text-amber-300 font-mono tabular-nums mt-1">
            {{ Number(ads.totals?.clicks || 0).toLocaleString('id-ID') }}
          </div>
        </div>
        <div class="rounded-xl bg-[#090b0a]/60 border border-amber-950/30 p-3.5">
          <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">CTR</div>
          <div class="text-xl font-black text-emerald-300 font-mono tabular-nums mt-1">
            {{ ads.totals?.ctr ?? 0 }}%
          </div>
        </div>
      </div>

      <!-- Tabel Kampanye & Slot -->
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-emerald-950/40 text-[10px] uppercase tracking-wider text-slate-400 font-mono">
              <th class="py-2 pr-3">Kampanye</th>
              <th class="py-2 px-2">Posisi Slot</th>
              <th class="py-2 px-2">Status</th>
              <th class="py-2 px-2 text-right">Tampil</th>
              <th class="py-2 px-2 text-right">Terlihat</th>
              <th class="py-2 px-2 text-right">Klik</th>
              <th class="py-2 px-2 text-right">CTR</th>
              <th class="py-2 pl-2 text-right">Kelola</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-emerald-950/20">
            <tr v-for="c in ads.campaigns || []" :key="c.id" class="hover:bg-white/[0.02]">
              <td class="py-2.5 pr-3 font-medium text-white">{{ c.name }}</td>
              <td class="py-2.5 px-2 text-slate-300 font-mono text-[11px]">{{ c.slot_label }}</td>
              <td class="py-2.5 px-2">
                <span
                  :class="[
                    'inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold',
                    c.is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400'
                  ]"
                >
                  {{ c.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td class="py-2.5 px-2 text-right font-mono tabular-nums text-slate-200">{{ Number(c.impressions).toLocaleString('id-ID') }}</td>
              <td class="py-2.5 px-2 text-right font-mono tabular-nums text-slate-300">
                {{ Number(c.viewable).toLocaleString('id-ID') }}
                <span class="text-[10px] text-slate-500">({{ c.viewability }}%)</span>
              </td>
              <td class="py-2.5 px-2 text-right font-mono tabular-nums text-amber-300 font-semibold">{{ Number(c.clicks).toLocaleString('id-ID') }}</td>
              <td class="py-2.5 px-2 text-right font-mono tabular-nums text-emerald-300 font-semibold">{{ c.ctr }}%</td>
              <td class="py-2.5 pl-2 text-right">
                <button
                  type="button"
                  @click="openEditCampaign(c)"
                  class="inline-flex items-center gap-1 px-2 py-1 rounded bg-white/5 hover:bg-white/10 text-[11px] text-slate-200 cursor-pointer"
                >
                  <SlidersHorizontal class="w-3 h-3" /> Edit
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Inline Edit Kampanye Slot Berita -->
      <div v-if="editingCampaign" class="rounded-xl bg-[#090b0a] border border-emerald-500/30 p-4 space-y-3">
        <div class="flex items-center justify-between">
          <div class="text-xs font-bold text-white">Edit Kampanye Slot Berita</div>
          <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer">
            <input type="checkbox" v-model="editingCampaign.is_active" class="rounded border-slate-600 bg-slate-900 text-emerald-500" />
            Aktifkan di Halaman Berita
          </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
          <label class="space-y-1">
            <span class="text-slate-400">Nama Kampanye</span>
            <input v-model="editingCampaign.name" type="text" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white" />
          </label>
          <label class="space-y-1">
            <span class="text-slate-400">Label Badge</span>
            <input v-model="editingCampaign.badge_text" type="text" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white" />
          </label>
          <label class="space-y-1 sm:col-span-2">
            <span class="text-slate-400">Judul Iklan</span>
            <input v-model="editingCampaign.title" type="text" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white" />
          </label>
          <label class="space-y-1 sm:col-span-2">
            <span class="text-slate-400">Deskripsi Singkat</span>
            <textarea v-model="editingCampaign.description" rows="2" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white"></textarea>
          </label>
          <label class="space-y-1">
            <span class="text-slate-400">Teks Tombol (CTA)</span>
            <input v-model="editingCampaign.cta_label" type="text" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white" />
          </label>
          <label class="space-y-1">
            <span class="text-slate-400">Target URL</span>
            <input v-model="editingCampaign.target_url" type="text" class="w-full rounded-lg bg-[#121614] border border-emerald-950/50 px-3 py-2 text-white font-mono" />
          </label>
        </div>

        <div class="flex items-center justify-end gap-2 pt-1">
          <button
            type="button"
            @click="editingCampaign = null"
            class="px-3 py-1.5 rounded-lg text-xs text-slate-400 hover:text-white cursor-pointer"
          >
            Batal
          </button>
          <button
            type="button"
            @click="saveCampaign"
            :disabled="savingCampaign"
            class="px-4 py-1.5 rounded-lg bg-emerald-500 text-xs font-bold text-slate-950 hover:bg-emerald-400 transition cursor-pointer disabled:opacity-50"
          >
            {{ savingCampaign ? 'Menyimpan...' : 'Simpan Kampanye' }}
          </button>
        </div>
      </div>
    </div>
  </section>
</template>
