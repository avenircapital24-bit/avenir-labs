<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Bot, Search, Cpu, Zap, Clock, Activity } from '@lucide/vue';

const props = defineProps({
  logs: { type: Object, required: true },
  stats: { type: Object, required: true },
  dailyLimit: { type: Number, default: 20 },
  filters: { type: Object, default: () => ({ search: '', provider: 'all', status: 'all' }) },
});

const search = ref(props.filters.search || '');
const provider = ref(props.filters.provider || 'all');
const status = ref(props.filters.status || 'all');
const selectedLog = ref(null);

function applyFilter() {
  router.get(route('admin.ai-usage.index'), {
    search: search.value || undefined,
    provider: provider.value !== 'all' ? provider.value : undefined,
    status: status.value !== 'all' ? status.value : undefined,
  }, { preserveState: true, replace: true });
}

const fmtNum = (n) => Number(n || 0).toLocaleString('id-ID');
const fmtDate = (d) => (d ? new Date(d).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
</script>

<template>
  <Head title="AI Usage &amp; Logs · Admin Panel" />
  <AdminLayout>
    <div class="p-6 max-w-7xl mx-auto space-y-6">
      <!-- Page Header -->
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white flex items-center gap-2">
            <Bot class="w-6 h-6 text-emerald-400" />
            AI Screener Usage &amp; Logs
          </h1>
          <p class="text-slate-400 text-sm mt-1">
            Histori percakapan Analis AI, provider &amp; model yang dipakai, serta pemakaian token (batas saat ini: {{ dailyLimit }} pertanyaan/user/hari).
          </p>
        </div>
      </div>

      <!-- Summary KPI Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4">
          <div class="flex items-center justify-between text-xs text-slate-400">
            <span>Total Permintaan</span>
            <Activity class="w-4 h-4 text-emerald-400" />
          </div>
          <div class="text-2xl font-bold text-white mt-2">{{ fmtNum(stats.total_requests) }}</div>
          <div class="text-xs text-emerald-400 mt-1">Hari ini: {{ fmtNum(stats.today_requests) }}</div>
        </div>

        <div class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4">
          <div class="flex items-center justify-between text-xs text-slate-400">
            <span>Total Token Terpakai</span>
            <Zap class="w-4 h-4 text-amber-400" />
          </div>
          <div class="text-2xl font-bold text-white mt-2">{{ fmtNum(stats.total_tokens) }}</div>
          <div class="text-xs text-amber-400 mt-1">Hari ini: {{ fmtNum(stats.today_tokens) }} token</div>
        </div>

        <div class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4">
          <div class="flex items-center justify-between text-xs text-slate-400">
            <span>Rata-rata Latensi</span>
            <Clock class="w-4 h-4 text-sky-400" />
          </div>
          <div class="text-2xl font-bold text-white mt-2">{{ fmtNum(stats.avg_latency_ms) }} ms</div>
          <div class="text-xs text-slate-400 mt-1">Status sukses</div>
        </div>

        <div class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4">
          <div class="flex items-center justify-between text-xs text-slate-400">
            <span>Model Aktif</span>
            <Cpu class="w-4 h-4 text-purple-400" />
          </div>
          <div class="text-2xl font-bold text-white mt-2">{{ (stats.by_provider || []).length }}</div>
          <div class="text-xs text-slate-400 mt-1">Multi-provider tracking</div>
        </div>
      </div>

      <!-- Breakdown per Provider & Model -->
      <div v-if="(stats.by_provider || []).length" class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-white mb-3">Ringkasan Token per Provider &amp; Model</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="text-slate-400 border-b border-emerald-950/30">
              <tr>
                <th class="py-2 pr-4">Provider</th>
                <th class="py-2 pr-4">Model</th>
                <th class="py-2 pr-4 text-right">Requests</th>
                <th class="py-2 pr-4 text-right">Prompt Token</th>
                <th class="py-2 pr-4 text-right">Completion Token</th>
                <th class="py-2 text-right">Total Token</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/20 text-slate-200">
              <tr v-for="(row, idx) in stats.by_provider" :key="idx">
                <td class="py-2 pr-4 font-semibold uppercase text-emerald-400">{{ row.provider }}</td>
                <td class="py-2 pr-4 font-mono">{{ row.model }}</td>
                <td class="py-2 pr-4 text-right">{{ fmtNum(row.requests) }}</td>
                <td class="py-2 pr-4 text-right">{{ fmtNum(row.prompt_tokens) }}</td>
                <td class="py-2 pr-4 text-right">{{ fmtNum(row.completion_tokens) }}</td>
                <td class="py-2 text-right font-semibold text-white">{{ fmtNum(row.total_tokens) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Filter Bar -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-xl p-4 flex flex-wrap gap-3 items-center">
        <div class="relative flex-1 min-w-[220px]">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            v-model="search"
            type="text"
            placeholder="Cari user, pertanyaan, model, atau query..."
            class="w-full bg-[#0A0E0C] border border-emerald-950/40 rounded-lg pl-9 pr-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500"
            @keyup.enter="applyFilter"
          />
        </div>
        <select v-model="provider" class="bg-[#0A0E0C] border border-emerald-950/40 rounded-lg px-3 py-2 text-sm text-white" @change="applyFilter">
          <option value="all">Semua Provider</option>
          <option value="datadunia">Datadunia</option>
          <option value="gemini">Gemini</option>
          <option value="openai">OpenAI</option>
          <option value="openrouter">OpenRouter</option>
        </select>
        <select v-model="status" class="bg-[#0A0E0C] border border-emerald-950/40 rounded-lg px-3 py-2 text-sm text-white" @change="applyFilter">
          <option value="all">Semua Status</option>
          <option value="ok">OK</option>
          <option value="rate_limited">Rate Limited</option>
          <option value="error">Error</option>
        </select>
        <button type="button" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold rounded-lg" @click="applyFilter">
          Filter
        </button>
      </div>

      <!-- History Table -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="bg-[#0D120F] text-slate-400 border-b border-emerald-950/30">
              <tr>
                <th class="p-3">Waktu</th>
                <th class="p-3">User</th>
                <th class="p-3">Provider / Model</th>
                <th class="p-3">Pertanyaan</th>
                <th class="p-3 text-right">Token (P/C/Tot)</th>
                <th class="p-3 text-right">Latensi</th>
                <th class="p-3 text-center">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/20 text-slate-200">
              <tr
                v-for="row in logs.data"
                :key="row.id"
                class="hover:bg-emerald-950/15 cursor-pointer"
                @click="selectedLog = row"
              >
                <td class="p-3 whitespace-nowrap text-slate-400">{{ fmtDate(row.created_at) }}</td>
                <td class="p-3">
                  <div class="font-semibold text-white">{{ row.user?.name || 'Guest' }}</div>
                  <div class="text-[11px] text-slate-400">{{ row.user?.email || '—' }}</div>
                </td>
                <td class="p-3">
                  <span class="uppercase font-semibold text-emerald-400">{{ row.provider }}</span>
                  <div class="font-mono text-[11px] text-slate-400">{{ row.model }}</div>
                </td>
                <td class="p-3 max-w-md">
                  <div class="line-clamp-2 text-white">{{ row.question }}</div>
                  <div v-if="row.screener_query" class="text-[11px] text-emerald-400/90 mt-1 truncate">
                    Filter: {{ row.screener_query }}
                  </div>
                </td>
                <td class="p-3 text-right whitespace-nowrap font-mono">
                  <div><b>{{ fmtNum(row.total_tokens) }}</b></div>
                  <div class="text-[11px] text-slate-400">{{ fmtNum(row.prompt_tokens) }} / {{ fmtNum(row.completion_tokens) }}</div>
                </td>
                <td class="p-3 text-right whitespace-nowrap">{{ fmtNum(row.latency_ms) }} ms</td>
                <td class="p-3 text-center">
                  <span
                    class="px-2 py-0.5 rounded text-[11px] font-semibold"
                    :class="row.status === 'ok' ? 'bg-emerald-500/20 text-emerald-400' : row.status === 'rate_limited' ? 'bg-amber-500/20 text-amber-400' : 'bg-rose-500/20 text-rose-400'"
                  >
                    {{ row.status }}
                  </span>
                </td>
              </tr>
              <tr v-if="!logs.data.length">
                <td colspan="7" class="p-8 text-center text-slate-400">Belum ada histori penggunaan AI Screener.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="logs.links && logs.links.length > 3" class="p-3 border-t border-emerald-950/30 flex flex-wrap gap-1 justify-end">
          <button
            v-for="(lnk, i) in logs.links"
            :key="i"
            type="button"
            :disabled="!lnk.url"
            class="px-2.5 py-1 rounded text-xs"
            :class="lnk.active ? 'bg-emerald-600 text-white font-semibold' : 'bg-[#0A0E0C] text-slate-300 hover:bg-emerald-950/40 disabled:opacity-40'"
            v-html="lnk.label"
            @click="lnk.url && router.visit(lnk.url, { preserveState: true })"
          />
        </div>
      </div>

      <!-- Detail Modal -->
      <div v-if="selectedLog" class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4" @click.self="selectedLog = null">
        <div class="bg-[#121614] border border-emerald-900/40 rounded-2xl max-w-2xl w-full p-6 space-y-4 max-h-[85vh] overflow-y-auto">
          <div class="flex justify-between items-start">
            <div>
              <h3 class="text-lg font-bold text-white">Detail Histori AI</h3>
              <p class="text-xs text-slate-400">{{ selectedLog.user?.name || 'Guest' }} · {{ selectedLog.provider }} / {{ selectedLog.model }} · {{ fmtDate(selectedLog.created_at) }}</p>
            </div>
            <button type="button" class="text-slate-400 hover:text-white text-xl leading-none" @click="selectedLog = null">×</button>
          </div>
          <div>
            <div class="text-xs text-slate-400 mb-1">Pertanyaan</div>
            <div class="bg-[#0A0E0C] p-3 rounded-lg text-sm text-white">{{ selectedLog.question }}</div>
          </div>
          <div v-if="selectedLog.screener_query">
            <div class="text-xs text-slate-400 mb-1">Screener Query Dihasilkan</div>
            <div class="bg-[#0A0E0C] p-3 rounded-lg text-sm text-emerald-400 font-mono">{{ selectedLog.screener_query }}</div>
          </div>
          <div>
            <div class="text-xs text-slate-400 mb-1">Jawaban</div>
            <div class="bg-[#0A0E0C] p-3 rounded-lg text-sm text-slate-200 whitespace-pre-wrap">{{ selectedLog.answer || '—' }}</div>
          </div>
          <div class="text-xs text-slate-400 flex flex-wrap gap-4">
            <span>Prompt: <b class="text-white">{{ fmtNum(selectedLog.prompt_tokens) }}</b></span>
            <span>Completion: <b class="text-white">{{ fmtNum(selectedLog.completion_tokens) }}</b></span>
            <span>Total: <b class="text-emerald-400">{{ fmtNum(selectedLog.total_tokens) }}</b></span>
            <span>Latensi: <b class="text-white">{{ fmtNum(selectedLog.latency_ms) }} ms</b></span>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
