<script setup>
import { ref, reactive } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { RefreshCw, Save, Plus, Trash2, Calendar, Activity, Database } from '@lucide/vue';

const props = defineProps({
  manualRows: { type: Array, default: () => [] },
  dailyRows: { type: Array, default: () => [] },
  calendars: { type: Array, default: () => [] },
});

const activeTab = ref('manual');
const syncingDaily = ref(false);
const savingKey = ref(null);

// Editable state per manual row
const drafts = reactive({});
props.manualRows.forEach((row) => {
  drafts[row.series_key] = {
    value: row.value ?? '',
    previous_value: row.previous_value ?? '',
    period_label: row.period_label || '',
    as_of_date: row.as_of_date || '',
    source: row.source || '',
    notes: row.notes || '',
  };
});

const saveManualRow = (row) => {
  const d = drafts[row.series_key];
  savingKey.value = row.series_key;
  router.post(
    route('admin.macro.series.upsert'),
    {
      series_key: row.series_key,
      label: row.label,
      region: row.region,
      frequency: row.frequency,
      unit: row.unit,
      period_label: d.period_label,
      as_of_date: d.as_of_date,
      value: d.value === '' ? null : d.value,
      previous_value: d.previous_value === '' ? null : d.previous_value,
      source: d.source,
      notes: d.notes,
    },
    {
      preserveScroll: true,
      onFinish: () => {
        savingKey.value = null;
      },
    }
  );
};

const triggerSyncDaily = () => {
  syncingDaily.value = true;
  router.post(
    route('admin.macro.sync-daily'),
    {},
    {
      preserveScroll: true,
      onFinish: () => {
        syncingDaily.value = false;
      },
    }
  );
};

const calForm = useForm({
  region: 'domestik',
  event_date: new Date().toISOString().slice(0, 10),
  time_wib: '14:30',
  event_name: '',
  period_label: '',
  impact: 'high',
  actual: '',
  forecast: '',
  previous: '',
  source: 'Bank Indonesia',
});

const submitCalendar = () => {
  calForm.post(route('admin.macro.calendar.store'), {
    preserveScroll: true,
    onSuccess: () => {
      calForm.reset('event_name', 'period_label', 'actual', 'forecast', 'previous');
    },
  });
};

const deleteCalendar = (id) => {
  if (!confirm('Hapus item Catalyst Calendar ini?')) return;
  router.delete(route('admin.macro.calendar.destroy', id), {
    preserveScroll: true,
  });
};
</script>

<template>
  <Head title="Data Makro | Admin Panel" />

  <AdminLayout>
    <div class="space-y-6 max-w-7xl mx-auto">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white tracking-tight">Manajemen Data Makro</h1>
          <p class="text-sm text-slate-400 mt-1">
            Input manual data bulanan/kuartalan &amp; Catalyst Calendar (wajib periode &amp; sumber), serta monitoring sinkronisasi seri harian API.
          </p>
        </div>

        <button
          type="button"
          :disabled="syncingDaily"
          @click="triggerSyncDaily"
          class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-xs font-bold text-white transition cursor-pointer"
        >
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': syncingDaily }" />
          {{ syncingDaily ? 'Menarik Data Harian...' : 'Sync Harian (API) Sekarang' }}
        </button>
      </div>

      <!-- Tabs -->
      <div class="flex flex-wrap gap-2 border-b border-emerald-950/60 pb-3">
        <button
          type="button"
          @click="activeTab = 'manual'"
          :class="activeTab === 'manual' ? 'bg-emerald-600 text-white' : 'bg-[#121614] text-slate-300 hover:bg-emerald-950/40'"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
        >
          <Database class="w-4 h-4" />
          Input Bulanan &amp; Kuartalan ({{ manualRows.length }})
        </button>

        <button
          type="button"
          @click="activeTab = 'calendar'"
          :class="activeTab === 'calendar' ? 'bg-emerald-600 text-white' : 'bg-[#121614] text-slate-300 hover:bg-emerald-950/40'"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
        >
          <Calendar class="w-4 h-4" />
          Catalyst Calendar ({{ calendars.length }})
        </button>

        <button
          type="button"
          @click="activeTab = 'daily'"
          :class="activeTab === 'daily' ? 'bg-emerald-600 text-white' : 'bg-[#121614] text-slate-300 hover:bg-emerald-950/40'"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
        >
          <Activity class="w-4 h-4" />
          Monitoring Seri Harian API ({{ dailyRows.length }})
        </button>
      </div>

      <!-- Tab 1: Manual Bulanan & Kuartalan -->
      <div v-if="activeTab === 'manual'" class="bg-[#121614] border border-emerald-950/40 rounded-2xl overflow-hidden">
        <div class="p-4 border-b border-emerald-950/40 text-xs text-slate-400">
          Setiap pengisian wajib mencantumkan <strong class="text-slate-200">Periode</strong> (mis. <code class="text-emerald-400">Des 2026</code> / <code class="text-emerald-400">Q3 2026</code>), <strong class="text-slate-200">Tgl Berlaku</strong>, dan <strong class="text-slate-200">Sumber Resmi</strong>. Kosongkan nilai jika data memang belum tersedia.
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="bg-[#090b0a] text-slate-400 uppercase tracking-wider border-b border-emerald-950/40">
              <tr>
                <th class="px-4 py-3">Indikator</th>
                <th class="px-3 py-3">Wilayah / Freq</th>
                <th class="px-3 py-3">Nilai</th>
                <th class="px-3 py-3">Sebelumnya</th>
                <th class="px-3 py-3">Periode *</th>
                <th class="px-3 py-3">Tgl Berlaku *</th>
                <th class="px-3 py-3">Sumber Resmi *</th>
                <th class="px-3 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/30">
              <tr v-for="row in manualRows" :key="row.series_key" class="hover:bg-emerald-950/15">
                <td class="px-4 py-3">
                  <div class="font-semibold text-slate-100">{{ row.label }}</div>
                  <div class="text-[10px] text-slate-500 font-mono">{{ row.series_key }} ({{ row.unit }})</div>
                </td>
                <td class="px-3 py-3">
                  <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 uppercase text-[10px] font-bold">
                    {{ row.region }}
                  </span>
                  <div class="text-[10px] text-slate-500 mt-1">{{ row.frequency }}</div>
                </td>
                <td class="px-3 py-3">
                  <input
                    v-model="drafts[row.series_key].value"
                    type="number"
                    step="any"
                    placeholder="Kosong = blm tersedia"
                    class="w-28 bg-[#090b0a] border border-emerald-950/50 rounded-lg px-2.5 py-1.5 text-slate-100"
                  />
                </td>
                <td class="px-3 py-3">
                  <input
                    v-model="drafts[row.series_key].previous_value"
                    type="number"
                    step="any"
                    placeholder="-"
                    class="w-24 bg-[#090b0a] border border-emerald-950/50 rounded-lg px-2.5 py-1.5 text-slate-100"
                  />
                </td>
                <td class="px-3 py-3">
                  <input
                    v-model="drafts[row.series_key].period_label"
                    type="text"
                    placeholder="Des 2026"
                    class="w-28 bg-[#090b0a] border border-emerald-950/50 rounded-lg px-2.5 py-1.5 text-slate-100"
                  />
                </td>
                <td class="px-3 py-3">
                  <input
                    v-model="drafts[row.series_key].as_of_date"
                    type="date"
                    class="bg-[#090b0a] border border-emerald-950/50 rounded-lg px-2.5 py-1.5 text-slate-100"
                  />
                </td>
                <td class="px-3 py-3">
                  <input
                    v-model="drafts[row.series_key].source"
                    type="text"
                    placeholder="Bank Indonesia / BPS"
                    class="w-40 bg-[#090b0a] border border-emerald-950/50 rounded-lg px-2.5 py-1.5 text-slate-100"
                  />
                </td>
                <td class="px-3 py-3 text-right">
                  <button
                    type="button"
                    :disabled="savingKey === row.series_key"
                    @click="saveManualRow(row)"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold cursor-pointer"
                  >
                    <Save class="w-3.5 h-3.5" />
                    {{ savingKey === row.series_key ? '...' : 'Simpan' }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 2: Catalyst Calendar & Konsensus -->
      <div v-if="activeTab === 'calendar'" class="space-y-6">
        <form @submit.prevent="submitCalendar" class="bg-[#121614] border border-emerald-950/40 rounded-2xl p-5 space-y-4">
          <h2 class="text-sm font-bold text-white">Tambah Jadwal Catalyst Calendar &amp; Konsensus</h2>
          <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
            <div>
              <label class="block text-slate-400 mb-1">Wilayah</label>
              <select v-model="calForm.region" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100">
                <option value="domestik">Domestik</option>
                <option value="global">Global (AS)</option>
              </select>
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Tanggal Rilis *</label>
              <input v-model="calForm.event_date" type="date" required class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Jam WIB</label>
              <input v-model="calForm.time_wib" type="text" placeholder="14:30" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Dampak</label>
              <select v-model="calForm.impact" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100">
                <option value="high">High</option>
                <option value="med">Medium</option>
                <option value="low">Low</option>
              </select>
            </div>
            <div class="md:col-span-2">
              <label class="block text-slate-400 mb-1">Nama Event / Rilis *</label>
              <input v-model="calForm.event_name" type="text" required placeholder="Contoh: RDG BI Rate" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Periode</label>
              <input v-model="calForm.period_label" type="text" placeholder="Des 2026" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Sumber *</label>
              <input v-model="calForm.source" type="text" required placeholder="Bank Indonesia" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Actual</label>
              <input v-model="calForm.actual" type="text" placeholder="-" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Forecast / Konsensus</label>
              <input v-model="calForm.forecast" type="text" placeholder="6.00%" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div>
              <label class="block text-slate-400 mb-1">Previous</label>
              <input v-model="calForm.previous" type="text" placeholder="6.00%" class="w-full bg-[#090b0a] border border-emerald-950/50 rounded-lg px-3 py-2 text-slate-100" />
            </div>
            <div class="flex items-end">
              <button
                type="submit"
                :disabled="calForm.processing"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer"
              >
                <Plus class="w-4 h-4" />
                Tambah Jadwal
              </button>
            </div>
          </div>
        </form>

        <div class="bg-[#121614] border border-emerald-950/40 rounded-2xl overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="bg-[#090b0a] text-slate-400 uppercase border-b border-emerald-950/40">
              <tr>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-3 py-3">Wilayah</th>
                <th class="px-3 py-3">Event</th>
                <th class="px-3 py-3">Periode</th>
                <th class="px-3 py-3">Actual</th>
                <th class="px-3 py-3">Forecast</th>
                <th class="px-3 py-3">Prev</th>
                <th class="px-3 py-3">Sumber</th>
                <th class="px-3 py-3 text-right">Hapus</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/30">
              <tr v-for="c in calendars" :key="c.id" class="hover:bg-emerald-950/15">
                <td class="px-4 py-3 font-mono text-slate-200">{{ c.event_date }} <span class="text-slate-500">{{ c.time_wib }}</span></td>
                <td class="px-3 py-3 uppercase">{{ c.region }}</td>
                <td class="px-3 py-3 font-semibold text-white">{{ c.event_name }}</td>
                <td class="px-3 py-3 text-slate-300">{{ c.period_label || '-' }}</td>
                <td class="px-3 py-3 font-mono text-emerald-400">{{ c.actual || '-' }}</td>
                <td class="px-3 py-3 font-mono">{{ c.forecast || '-' }}</td>
                <td class="px-3 py-3 font-mono text-slate-400">{{ c.previous || '-' }}</td>
                <td class="px-3 py-3 text-slate-300">{{ c.source }}</td>
                <td class="px-3 py-3 text-right">
                  <button type="button" @click="deleteCalendar(c.id)" class="text-rose-400 hover:text-rose-300 p-1 cursor-pointer">
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
              <tr v-if="calendars.length === 0">
                <td colspan="9" class="px-4 py-8 text-center text-slate-500">Belum ada jadwal Catalyst Calendar.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 3: Monitoring Seri Harian API -->
      <div v-if="activeTab === 'daily'" class="bg-[#121614] border border-emerald-950/40 rounded-2xl overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-[#090b0a] text-slate-400 uppercase border-b border-emerald-950/40">
            <tr>
              <th class="px-4 py-3">Seri Harian</th>
              <th class="px-3 py-3">Wilayah</th>
              <th class="px-3 py-3">Nilai Terakhir</th>
              <th class="px-3 py-3">Tanggal Data</th>
              <th class="px-3 py-3">Sumber</th>
              <th class="px-3 py-3">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-emerald-950/30">
            <tr v-for="d in dailyRows" :key="d.series_key" class="hover:bg-emerald-950/15">
              <td class="px-4 py-3">
                <div class="font-semibold text-white">{{ d.label }}</div>
                <div class="text-[10px] text-slate-500 font-mono">{{ d.series_key }}</div>
              </td>
              <td class="px-3 py-3 uppercase">{{ d.region }}</td>
              <td class="px-3 py-3 font-mono">
                <span v-if="d.status === 'unavailable' || d.value === null" class="text-amber-400">Data belum tersedia</span>
                <span v-else class="text-emerald-400 font-bold">{{ d.value }} {{ d.unit }}</span>
              </td>
              <td class="px-3 py-3 font-mono text-slate-300">{{ d.as_of_date || '-' }}</td>
              <td class="px-3 py-3 text-slate-300">{{ d.source || '-' }}</td>
              <td class="px-3 py-3">
                <span
                  :class="d.status === 'live' ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' : 'bg-amber-500/15 text-amber-300 border-amber-500/30'"
                  class="px-2 py-0.5 rounded border text-[10px] font-bold uppercase"
                >
                  {{ d.status === 'live' ? 'LIVE API' : (d.is_optional ? 'Opsional · Blm Tersedia' : 'Belum Tersedia') }}
                </span>
              </td>
            </tr>
            <tr v-if="dailyRows.length === 0">
              <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                Belum ada data harian. Klik tombol <strong>Sync Harian (API) Sekarang</strong> di kanan atas.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </AdminLayout>
</template>
