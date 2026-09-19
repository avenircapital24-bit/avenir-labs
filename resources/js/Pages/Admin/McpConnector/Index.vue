<template>
  <AdminLayout title="MCP Server & Sektor Engine">
    <div class="space-y-6">
      <!-- Header Banner -->
      <div class="bg-gradient-to-r from-slate-900 via-emerald-950 to-slate-900 border border-emerald-500/30 rounded-2xl p-6 shadow-xl relative overflow-hidden">
        <div class="absolute -right-10 -bottom-10 w-64 h-64 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
          <div>
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-500/40 flex items-center justify-center text-emerald-400 font-bold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
              </div>
              <div>
                <h1 class="text-2xl font-bold text-white tracking-wide flex items-center gap-2">
                  Avenir MCP Connector & Sektor Engine
                  <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 font-medium">Model Context Protocol</span>
                </h1>
                <p class="text-slate-400 text-sm mt-0.5">
                  Jembatan database Avenir & engine kalkulasi indeks sektoral IDX (Capped Free-Float 9%) untuk Claude Desktop & AI.
                </p>
              </div>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-950/60 border border-emerald-500/30 text-xs font-semibold text-emerald-300">
              <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
              FastMCP Server Active
            </span>
          </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="flex items-center gap-2 mt-6 pt-4 border-t border-slate-800/80">
          <button
            @click="activeTab = 'claude'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer',
              activeTab === 'claude'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            1. Integrasi Claude Desktop
          </button>
          <button
            @click="activeTab = 'simulator'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer',
              activeTab === 'simulator'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            2. Kalkulator Indeks Sektoral
          </button>
          <button
            @click="activeTab = 'audit'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer',
              activeTab === 'audit'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            3. Audit Kelengkapan Data Free-Float
          </button>
        </div>
      </div>

      <!-- TAB 1: INTEGRASI CLAUDE DESKTOP -->
      <div v-if="activeTab === 'claude'" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <!-- Left: Config Box -->
          <div class="lg:col-span-7 bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <div class="flex items-center justify-between mb-4">
              <div>
                <h3 class="text-base font-bold text-white flex items-center gap-2">
                  <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                  Konfigurasi Claude Desktop (`claude_desktop_config.json`)
                </h3>
                <p class="text-xs text-slate-400 mt-1">
                  Tempelkan konfigurasi di bawah ini ke file config Claude Desktop klien Anda.
                </p>
              </div>
              <button
                @click="copyConfig"
                class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-slate-950 font-bold text-xs rounded-lg transition-all flex items-center gap-1.5 cursor-pointer shadow-md"
              >
                <svg v-if="!copied" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>
                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ copied ? 'Tersalin!' : 'Salin Konfigurasi' }}
              </button>
            </div>

            <pre class="bg-slate-950 border border-slate-800/80 rounded-xl p-4 text-xs font-mono text-emerald-400 overflow-x-auto select-all leading-relaxed">{{ claudeConfigJson }}</pre>

            <div class="mt-4 p-4 rounded-xl bg-slate-800/40 border border-slate-700/50 text-xs text-slate-300 space-y-2">
              <p class="font-bold text-white flex items-center gap-1.5">
                <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Lokasi File Konfigurasi Claude Desktop:
              </p>
              <ul class="list-disc list-inside space-y-1 text-slate-400 font-mono text-[11px]">
                <li><b class="text-slate-200">macOS:</b> ~/Library/Application Support/Claude/claude_desktop_config.json</li>
                <li><b class="text-slate-200">Windows:</b> %APPDATA%\Claude\claude_desktop_config.json</li>
                <li><b class="text-slate-200">Linux:</b> ~/.config/Claude/claude_desktop_config.json</li>
              </ul>
            </div>
          </div>

          <!-- Right: Tools Info -->
          <div class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
            <h3 class="text-base font-bold text-white flex items-center gap-2">
              <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
              </svg>
              Daftar MCP Tools yang Disediakan
            </h3>

            <div class="space-y-3 text-xs">
              <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-emerald-400 font-bold">calculate_sector_index</div>
                <div class="text-slate-400 mt-0.5">Menghitung Indeks Sektoral BEI Capped Free-Float 9% dari data harian Excel.</div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-emerald-400 font-bold">get_sector_constituents_weights</div>
                <div class="text-slate-400 mt-0.5">Menampilkan bobot emiten murni vs setelah cap 9% pada tanggal evaluasi.</div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-emerald-400 font-bold">get_stock_eod</div>
                <div class="text-slate-400 mt-0.5">Tarik data harga penutupan, prev, volume, & free-float saham.</div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-emerald-400 font-bold">update_terminal_sector_data</div>
                <div class="text-slate-400 mt-0.5">Mengupdate formula/dataset dan memicu rebuild di Avenir Terminal.</div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-emerald-400 font-bold">query_financials & run_safe_select_query</div>
                <div class="text-slate-400 mt-0.5">Membaca data fundamental emiten & query database aman read-only.</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 2: KALKULATOR INDEKS SEKTORAL -->
      <div v-if="activeTab === 'simulator'" class="space-y-6">
        <!-- Control Form -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
          <form @submit.prevent="runCalculation" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Sektor IDX-IC</label>
              <select
                v-model="calcForm.sector_code"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              >
                <option v-for="(name, code) in sektors" :key="code" :value="code">
                  {{ code === '*' ? name : `[${code}] ${name}` }}
                </option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Tanggal Mulai</label>
              <input
                type="date"
                v-model="calcForm.start_date"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Tanggal Selesai</label>
              <input
                type="date"
                v-model="calcForm.end_date"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              />
            </div>

            <div class="flex items-center gap-2">
              <button
                type="submit"
                :disabled="calculating"
                class="flex-1 bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-slate-950 font-bold px-4 py-2.5 rounded-xl text-xs transition-all flex items-center justify-center gap-2 cursor-pointer shadow-lg shadow-emerald-600/20"
              >
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                {{ calculating ? 'Menghitung...' : 'Hitung Indeks' }}
              </button>
            </div>
          </form>
        </div>

        <!-- Result Section -->
        <div v-if="calcResult" class="space-y-6">
          <!-- Metrik Ringkasan -->
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Sektor Terpilih</span>
              <div class="text-lg font-bold text-white mt-1">{{ calcResult.sektor_nama }}</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Total Hari Bursa</span>
              <div class="text-lg font-bold text-emerald-400 mt-1">{{ calcResult.total_hari }} Sesi</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Nilai Akhir Indeks (Basis 100)</span>
              <div class="text-lg font-bold text-white mt-1">{{ calcResult.nilai_akhir }}</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Total Return Periode</span>
              <div :class="['text-lg font-bold mt-1', calcResult.total_return_pct >= 0 ? 'text-emerald-400' : 'text-rose-400']">
                {{ calcResult.total_return_pct >= 0 ? '+' : '' }}{{ calcResult.total_return_pct }}%
              </div>
            </div>
          </div>

          <!-- Top Constituents Breakdown -->
          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <h3 class="text-sm font-bold text-white mb-4 flex items-center justify-between">
              <span>Top Konstituen & Capping 9% (Posisi Terakhir)</span>
              <span class="text-xs text-slate-400 font-normal">Cap Maksimum: 9.00% per emiten</span>
            </h3>

            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs">
                <thead>
                  <tr class="border-b border-slate-800 text-slate-400">
                    <th class="pb-3 font-semibold">Kode</th>
                    <th class="pb-3 font-semibold">Harga Tutup</th>
                    <th class="pb-3 font-semibold">Free-Float Shares</th>
                    <th class="pb-3 font-semibold">Adjusted Shares (Adj.Si)</th>
                    <th class="pb-3 font-semibold">Bobot Murni</th>
                    <th class="pb-3 font-semibold">Bobot Terkoreksi (9%)</th>
                    <th class="pb-3 font-semibold">Status Cap</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                  <tr v-for="c in calcResult.constituents" :key="c.kode" class="hover:bg-slate-800/40">
                    <td class="py-2.5 font-bold text-white">{{ c.kode }}</td>
                    <td class="py-2.5 text-slate-300">Rp {{ Number(c.harga).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 text-slate-400">{{ Number(c.free_float_shares).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 text-slate-300 font-mono">{{ Number(c.adj_shares).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 text-slate-400">{{ c.bobot_murni_pct }}%</td>
                    <td class="py-2.5 font-bold text-emerald-400">{{ c.bobot_terkoreksi_pct }}%</td>
                    <td class="py-2.5">
                      <span v-if="c.is_capped" class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-400 border border-amber-500/30 text-[10px] font-bold">
                        CAPPED 9%
                      </span>
                      <span v-else class="px-2 py-0.5 rounded bg-slate-800 text-slate-400 text-[10px]">
                        NORMAL
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 3: AUDIT DATA -->
      <div v-if="activeTab === 'audit'" class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs text-slate-400">Total Baris EOD Database</div>
            <div class="text-2xl font-bold text-white mt-1">{{ Number(stats.total_prices).toLocaleString('id-ID') }}</div>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs text-slate-400">Data dengan Weight For Index (Free Float)</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ Number(stats.prices_with_ff).toLocaleString('id-ID') }}</div>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs text-slate-400">Rentang Tanggal Tersedia</div>
            <div class="text-sm font-bold text-slate-200 mt-2">{{ stats.earliest_date || '-' }} s/d {{ stats.latest_date || '-' }}</div>
          </div>
        </div>

        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
          <h3 class="text-sm font-bold text-white mb-2">Panduan Import Free-Float Excel</h3>
          <p class="text-xs text-slate-400 leading-relaxed">
            Setiap kali file Excel <b>Ringkasan Saham (Stock Summary)</b> di-upload melalui menu 
            <a href="/admin/eod-uploads" class="text-emerald-400 hover:underline">/admin/eod-uploads</a>, 
            sistem secara otomatis membaca kolom <code>Weight For Index</code> (kolom 22) dan kode sektor dari kolom <code>Remarks</code> 
            untuk disimpan ke database Avenir.
          </p>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import axios from 'axios'
import Swal from 'sweetalert2'

const props = defineProps({
  stats: Object,
  sektors: Object,
  claudeConfigJson: String,
  mcpScriptPath: String,
})

const activeTab = ref('claude')
const copied = ref(false)
const calculating = ref(false)
const calcResult = ref(null)

const calcForm = reactive({
  sector_code: 'I', // Default: Teknologi atau Energi
  start_date: props.stats.earliest_date || '',
  end_date: props.stats.latest_date || '',
  cap: 0.09,
  base_value: 100.0,
})

const copyConfig = async () => {
  try {
    await navigator.clipboard.writeText(props.claudeConfigJson)
    copied.value = true
    setTimeout(() => { copied.value = false }, 2500)
    Swal.fire({
      icon: 'success',
      title: 'Tersalin!',
      text: 'Konfigurasi Claude Desktop berhasil disalin ke clipboard.',
      timer: 2000,
      showConfirmButton: false,
      background: '#0f172a',
      color: '#fff'
    })
  } catch (err) {
    console.error('Failed to copy', err)
  }
}

const runCalculation = async () => {
  calculating.value = true
  try {
    const res = await axios.post('/admin/mcp-connector/calculate', calcForm)
    if (res.data.status === 'success') {
      calcResult.value = res.data
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Kalkulasi Gagal',
      text: err.response?.data?.message || 'Terjadi kesalahan saat menghitung indeks.',
      background: '#0f172a',
      color: '#fff'
    })
  } finally {
    calculating.value = false
  }
}
</script>
