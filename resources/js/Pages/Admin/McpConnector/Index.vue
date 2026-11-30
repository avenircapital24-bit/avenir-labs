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
                  Jembatan database Avenir & engine kalkulasi P/E Sub-Industri (Coal Production, dll) serta Indeks Sektoral IDX-IC (Capped Free-Float 9%).
                </p>
              </div>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-950/60 border border-emerald-500/30 text-xs font-semibold text-emerald-300">
              <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
              Remote SSE & Desktop FastMCP Ready
            </span>
          </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="flex items-center gap-2 mt-6 pt-4 border-t border-slate-800/80 overflow-x-auto">
          <button
            @click="activeTab = 'claude'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer shrink-0',
              activeTab === 'claude'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            1. Integrasi Claude (Web Connector & Desktop)
          </button>
          <button
            @click="activeTab = 'pe_dist'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer shrink-0',
              activeTab === 'pe_dist'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
            </svg>
            2. Distribusi P/E Sub-Industri (AADI, dll)
          </button>
          <button
            @click="activeTab = 'simulator'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer shrink-0',
              activeTab === 'simulator'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            3. Kalkulator Indeks Sektoral (9% Cap)
          </button>
          <button
            @click="activeTab = 'audit'"
            :class="[
              'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer shrink-0',
              activeTab === 'audit'
                ? 'bg-emerald-500 text-slate-950 shadow-lg shadow-emerald-500/20'
                : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
            ]"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            4. Audit Free-Float & Database
          </button>
        </div>
      </div>

      <!-- TAB 1: INTEGRASI CLAUDE DESKTOP & WEB CONNECTOR -->
      <div v-if="activeTab === 'claude'" class="space-y-6">
        <!-- POOL KNOWLEDGE STATS BANNER -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="bg-slate-900 border border-emerald-500/30 rounded-2xl p-4 flex items-center justify-between">
            <div>
              <div class="text-xs text-slate-400 font-medium">Pool Publikasi Riset</div>
              <div class="text-2xl font-black text-emerald-400 mt-1">{{ poolStats?.total_researches || 0 }} Riset</div>
              <div class="text-[11px] text-slate-500 mt-0.5">Tesis investasi & valuasi</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
              </svg>
            </div>
          </div>

          <div class="bg-slate-900 border border-emerald-500/30 rounded-2xl p-4 flex items-center justify-between">
            <div>
              <div class="text-xs text-slate-400 font-medium">Pool Artikel Edukasi</div>
              <div class="text-2xl font-black text-cyan-400 mt-1">{{ poolStats?.total_articles || 0 }} Artikel</div>
              <div class="text-[11px] text-slate-500 mt-0.5">Analisis emiten & strategi</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-cyan-500/10 border border-cyan-500/20 flex items-center justify-center text-cyan-400">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
              </svg>
            </div>
          </div>

          <div class="bg-slate-900 border border-emerald-500/30 rounded-2xl p-4 flex items-center justify-between">
            <div>
              <div class="text-xs text-slate-400 font-medium">Pool Berita Pasar (News)</div>
              <div class="text-2xl font-black text-amber-400 mt-1">{{ poolStats?.total_news || 0 }} Berita</div>
              <div class="text-[11px] text-slate-500 mt-0.5">Aksi korporasi & market updates</div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
              </svg>
            </div>
          </div>
        </div>

        <!-- OPSI 1: CLAUDE WEB CONNECTOR (REMOTE SSE) -->
        <div class="bg-slate-900 border border-emerald-500/40 rounded-2xl p-6 relative overflow-hidden shadow-lg">
          <div class="flex items-start justify-between gap-4">
            <div>
              <div class="inline-flex items-center gap-2 px-3 py-1 rounded-md bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 text-xs font-bold mb-2">
                OPSI 1: Claude Web Connector & Remote AI Agent (SSE)
              </div>
              <h3 class="text-lg font-bold text-white">URL Konektor MCP Server (Server-Sent Events)</h3>
              <p class="text-xs text-slate-300 mt-1 max-w-2xl leading-relaxed">
                Salin URL endpoint di bawah ini (sudah dilengkapi token akses aman). Tempelkan pada formulir <b>"Tambah konektor kustom"</b> di aplikasi Claude atau pengaturan Remote MCP Cursor.
              </p>
            </div>
            <button
              @click="copySseUrl"
              class="px-4 py-2 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-xs rounded-xl transition-all flex items-center gap-1.5 cursor-pointer shadow-lg shrink-0"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
              </svg>
              {{ copiedSse ? 'Tersalin!' : 'Salin URL Konektor' }}
            </button>
          </div>

          <div class="mt-4 flex items-center gap-2 bg-slate-950 border border-slate-800 rounded-xl p-3">
            <span class="text-xs font-bold text-slate-500 px-2 py-1 rounded bg-slate-900">URL Endpoint</span>
            <input
              type="text"
              readonly
              :value="sseUrl"
              class="bg-transparent text-emerald-400 font-mono text-xs w-full focus:outline-none select-all"
            />
          </div>

          <!-- JSON Config Remote SSE with Bearer Header -->
          <div class="mt-4 pt-4 border-t border-slate-800/80">
            <div class="flex items-center justify-between mb-2">
              <span class="text-xs font-bold text-slate-300">Format Header JSON (Claude Desktop / Cursor Remote MCP):</span>
              <button
                @click="copyRemoteConfig"
                class="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 text-[11px] rounded-lg transition cursor-pointer"
              >
                {{ copiedRemote ? 'Tersalin!' : 'Salin JSON Remote' }}
              </button>
            </div>
            <pre class="bg-slate-950 border border-slate-800/80 rounded-xl p-3 text-[11px] font-mono text-emerald-400 overflow-x-auto select-all leading-relaxed">{{ remoteClaudeConfigJson }}</pre>
          </div>
        </div>

        <!-- OPSI 2: CLAUDE DESKTOP (LOCAL STDIO) & TOOLS LIST -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <div class="lg:col-span-6 bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <div class="flex items-center justify-between mb-4">
              <div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded bg-slate-800 text-slate-300 text-[11px] font-semibold mb-1">
                  OPSI 2: Claude Desktop App (Lokal Python)
                </div>
                <h3 class="text-base font-bold text-white">Konfigurasi `claude_desktop_config.json`</h3>
                <p class="text-xs text-slate-400 mt-0.5">
                  Gunakan jika klien Anda menjalankan Claude Desktop di laptop/komputer lokal.
                </p>
              </div>
              <button
                @click="copyConfig"
                class="px-3.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs rounded-lg transition-all flex items-center gap-1.5 cursor-pointer"
              >
                {{ copied ? 'Tersalin!' : 'Salin JSON' }}
              </button>
            </div>

            <pre class="bg-slate-950 border border-slate-800/80 rounded-xl p-4 text-xs font-mono text-emerald-400 overflow-x-auto select-all leading-relaxed">{{ claudeConfigJson }}</pre>
          </div>

          <!-- Right: Tools Info -->
          <div class="lg:col-span-6 bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-3">
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
              </svg>
              Tools Pool Riset & Artikel yang Aktif
            </h3>

            <div class="space-y-2 text-xs max-h-[380px] overflow-y-auto pr-1">
              <div class="p-2.5 rounded-xl bg-slate-950 border border-emerald-500/30">
                <div class="flex items-center justify-between">
                  <span class="font-mono text-emerald-400 font-bold">search_researches</span>
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-medium">Riset Pool</span>
                </div>
                <div class="text-slate-400 text-[11px] mt-0.5">Pencarian katalog riset emiten saham berdasarkan ticker, judul, sektor, atau rekomendasi (Buy/Hold).</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-emerald-500/30">
                <div class="flex items-center justify-between">
                  <span class="font-mono text-emerald-400 font-bold">get_research_detail</span>
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-medium">Tesis & Konten</span>
                </div>
                <div class="text-slate-400 text-[11px] mt-0.5">Mengambil konten utuh riset emiten, target price, valuasi, dan tesis investasi lengkap untuk AI.</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-cyan-500/30">
                <div class="flex items-center justify-between">
                  <span class="font-mono text-cyan-400 font-bold">search_articles</span>
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-medium">Artikel & Berita</span>
                </div>
                <div class="text-slate-400 text-[11px] mt-0.5">Mencari artikel edukasi pasar modal dan berita pasar (news) berdasarkan topik atau ticker terkait.</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-cyan-500/30">
                <div class="flex items-center justify-between">
                  <span class="font-mono text-cyan-400 font-bold">get_article_detail</span>
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-medium">Teks Lengkap</span>
                </div>
                <div class="text-slate-400 text-[11px] mt-0.5">Mengambil teks utuh artikel edukasi dan berita pasar untuk referensi context pool AI.</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-amber-500/30">
                <div class="flex items-center justify-between">
                  <span class="font-mono text-amber-400 font-bold">get_research_pool_summary</span>
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 font-medium">Overview Pool</span>
                </div>
                <div class="text-slate-400 text-[11px] mt-0.5">Statistik ringkas bank pengetahuan Avenir: total riset per emiten dan publikasi terbaru.</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-slate-300 font-bold">get_sector_pe_distribution</div>
                <div class="text-slate-400 text-[11px] mt-0.5">Sebaran P/E sub-industri, median, & emiten merugi.</div>
              </div>

              <div class="p-2.5 rounded-xl bg-slate-950 border border-slate-800">
                <div class="font-mono text-slate-300 font-bold">calculate_sector_index</div>
                <div class="text-slate-400 text-[11px] mt-0.5">Indeks Sektoral BEI Capped Free-Float 9% & Evaluasi Kuartalan.</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 2: DISTRIBUSI P/E SUB-INDUSTRI -->
      <div v-if="activeTab === 'pe_dist'" class="space-y-6">
        <!-- Control Form -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
          <form @submit.prevent="runPeDistribution" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Pilih Emiten Fokus</label>
              <select
                v-model="peDistForm.ticker"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              >
                <option v-for="stk in stocks" :key="stk.code" :value="stk.code">
                  {{ stk.code }} - {{ stk.name }} ({{ stk.sub_industry || stk.sector }})
                </option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Level Perbandingan</label>
              <select
                v-model="peDistForm.level"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              >
                <option value="sub">Sub-Industri (misal: Coal Production)</option>
                <option value="sektor">Sektor Utama (misal: Energi)</option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">Tanggal Data</label>
              <input
                type="date"
                v-model="peDistForm.date"
                class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
              />
            </div>

            <div>
              <button
                type="submit"
                :disabled="loadingPeDist"
                class="w-full bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-slate-950 font-bold px-4 py-2.5 rounded-xl text-xs transition-all flex items-center justify-center gap-2 cursor-pointer shadow-lg"
              >
                <svg v-if="loadingPeDist" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <span>{{ loadingPeDist ? 'Memproses...' : 'Tampilkan Distribusi' }}</span>
              </button>
            </div>
          </form>
        </div>

        <!-- Result Section -->
        <div v-if="peDistResult" class="space-y-6">
          <!-- Summary Cards -->
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">P/E {{ peDistResult.emiten_fokus }}</span>
              <div class="text-2xl font-black text-amber-300 mt-1">{{ peDistResult.pe_fokus ? peDistResult.pe_fokus + 'x' : 'N/A' }}</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Median Industri</span>
              <div class="text-2xl font-black text-orange-400 mt-1">{{ peDistResult.median_industri }}x</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Peringkat Termurah</span>
              <div class="text-base font-bold text-emerald-400 mt-2">{{ peDistResult.peringkat_termurah }}</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Emiten Berlaba</span>
              <div class="text-2xl font-bold text-emerald-400 mt-1">{{ peDistResult.jumlah_berlaba }} emiten</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Emiten Merugi</span>
              <div class="text-2xl font-bold text-rose-400 mt-1">{{ peDistResult.jumlah_merugi }} emiten</div>
            </div>
          </div>

          <!-- Comparison Bar Preview -->
          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <h3 class="text-sm font-bold text-white mb-3 flex items-center justify-between">
              <span>Distribusi Sektor: {{ peDistResult.emiten_fokus }} di {{ peDistResult.grup }}</span>
              <span class="text-xs text-slate-400 font-normal">Harga Penutupan vs Trailing EPS</span>
            </h3>

            <div class="p-4 bg-slate-950 rounded-xl border border-slate-800/80 space-y-4">
              <!-- Focus Stock Bar -->
              <div>
                <div class="flex items-center justify-between text-xs font-bold mb-1">
                  <span class="text-amber-300">{{ peDistResult.emiten_fokus }}</span>
                  <span class="text-amber-300">{{ peDistResult.pe_fokus || 0 }}x</span>
                </div>
                <div class="w-full h-3 bg-slate-800 rounded-full overflow-hidden">
                  <div
                    class="h-full bg-amber-300 rounded-full transition-all duration-500"
                    :style="{ width: Math.min(100, ((peDistResult.pe_fokus || 0) / Math.max(peDistResult.pe_fokus || 1, peDistResult.median_industri || 1, 1)) * 80) + '%' }"
                  ></div>
                </div>
              </div>

              <!-- Median Industry Bar -->
              <div>
                <div class="flex items-center justify-between text-xs font-bold mb-1">
                  <span class="text-orange-400">Median Industri</span>
                  <span class="text-orange-400">{{ peDistResult.median_industri }}x</span>
                </div>
                <div class="w-full h-3 bg-slate-800 rounded-full overflow-hidden">
                  <div
                    class="h-full bg-orange-400 rounded-full transition-all duration-500"
                    :style="{ width: Math.min(100, ((peDistResult.median_industri || 0) / Math.max(peDistResult.pe_fokus || 1, peDistResult.median_industri || 1, 1)) * 80) + '%' }"
                  ></div>
                </div>
              </div>
            </div>
          </div>

          <!-- Constituents Table -->
          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <h3 class="text-sm font-bold text-white mb-4">Daftar Seluruh Emiten di {{ peDistResult.grup }}</h3>
            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs">
                <thead>
                  <tr class="border-b border-slate-800 text-slate-400">
                    <th class="pb-3 font-semibold">Kode</th>
                    <th class="pb-3 font-semibold">Nama Emiten</th>
                    <th class="pb-3 font-semibold">Harga</th>
                    <th class="pb-3 font-semibold">EPS TTM</th>
                    <th class="pb-3 font-semibold">P/E Ratio</th>
                    <th class="pb-3 font-semibold">Kapitalisasi Pasar</th>
                    <th class="pb-3 font-semibold">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                  <tr
                    v-for="e in peDistResult.emiten_berlaba"
                    :key="e.kode"
                    :class="['hover:bg-slate-800/40', e.kode === peDistResult.emiten_fokus ? 'bg-emerald-950/40 font-bold' : '']"
                  >
                    <td class="py-2.5 font-bold" :class="e.kode === peDistResult.emiten_fokus ? 'text-amber-300' : 'text-white'">
                      {{ e.kode }}
                    </td>
                    <td class="py-2.5 text-slate-300">{{ e.nama }}</td>
                    <td class="py-2.5 text-slate-300">Rp {{ Number(e.harga).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 text-slate-400">{{ Number(e.eps).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 font-mono text-emerald-400">{{ e.pe }}x</td>
                    <td class="py-2.5 text-slate-300">Rp {{ Number(e.market_cap_triliun).toLocaleString('id-ID') }} T</td>
                    <td class="py-2.5"><span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-400 text-[10px]">Berlaba</span></td>
                  </tr>

                  <tr v-for="e in peDistResult.emiten_merugi" :key="e.kode" class="hover:bg-slate-800/40 opacity-70">
                    <td class="py-2.5 font-bold text-slate-400">{{ e.kode }}</td>
                    <td class="py-2.5 text-slate-400">{{ e.nama }}</td>
                    <td class="py-2.5 text-slate-400">Rp {{ Number(e.harga).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 text-rose-400">{{ Number(e.eps).toLocaleString('id-ID') }}</td>
                    <td class="py-2.5 font-mono text-slate-500">-</td>
                    <td class="py-2.5 text-slate-400">Rp {{ Number(e.market_cap_triliun).toLocaleString('id-ID') }} T</td>
                    <td class="py-2.5"><span class="px-2 py-0.5 rounded bg-rose-500/20 text-rose-400 text-[10px]">Merugi</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 3: KALKULATOR INDEKS SEKTORAL -->
      <div v-if="activeTab === 'simulator'" class="space-y-6">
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

            <div>
              <button
                type="submit"
                :disabled="calculating"
                class="w-full bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-slate-950 font-bold px-4 py-2.5 rounded-xl text-xs transition-all flex items-center justify-center gap-2 cursor-pointer shadow-lg shadow-emerald-600/20"
              >
                {{ calculating ? 'Menghitung...' : 'Hitung Indeks' }}
              </button>
            </div>
          </form>
        </div>

        <!-- Result Section -->
        <div v-if="calcResult" class="space-y-6">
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
              <span class="text-xs text-slate-400">Nilai Akhir Indeks</span>
              <div class="text-lg font-bold text-white mt-1">{{ calcResult.nilai_akhir }}</div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
              <span class="text-xs text-slate-400">Total Return</span>
              <div :class="['text-lg font-bold mt-1', calcResult.total_return_pct >= 0 ? 'text-emerald-400' : 'text-rose-400']">
                {{ calcResult.total_return_pct >= 0 ? '+' : '' }}{{ calcResult.total_return_pct }}%
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 4: AUDIT DATA -->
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
  poolStats: Object,
  mcpToken: String,
  sektors: Object,
  stocks: Array,
  sseUrl: String,
  claudeConfigJson: String,
  remoteClaudeConfigJson: String,
  mcpScriptPath: String,
})

const activeTab = ref('claude')
const copied = ref(false)
const copiedRemote = ref(false)
const copiedSse = ref(false)
const calculating = ref(false)
const calcResult = ref(null)

const loadingPeDist = ref(false)
const peDistResult = ref(null)

const peDistForm = reactive({
  ticker: 'AADI',
  level: 'sub',
  date: props.stats.latest_date || '',
})

const calcForm = reactive({
  sector_code: 'A',
  start_date: props.stats.earliest_date || '',
  end_date: props.stats.latest_date || '',
  cap: 0.09,
  base_value: 100.0,
})

const copySseUrl = async () => {
  try {
    await navigator.clipboard.writeText(props.sseUrl)
    copiedSse.value = true
    setTimeout(() => { copiedSse.value = false }, 2500)
    Swal.fire({
      icon: 'success',
      title: 'URL Konektor Tersalin!',
      text: 'Tempelkan URL ini pada input "Tambah konektor kustom" di Claude.',
      timer: 2000,
      showConfirmButton: false,
      background: '#0f172a',
      color: '#fff'
    })
  } catch (err) {
    console.error('Failed to copy', err)
  }
}

const copyRemoteConfig = async () => {
  try {
    await navigator.clipboard.writeText(props.remoteClaudeConfigJson)
    copiedRemote.value = true
    setTimeout(() => { copiedRemote.value = false }, 2500)
    Swal.fire({
      icon: 'success',
      title: 'JSON Remote Tersalin!',
      text: 'Konfigurasi Claude Remote dengan Bearer Header berhasil disalin.',
      timer: 2000,
      showConfirmButton: false,
      background: '#0f172a',
      color: '#fff'
    })
  } catch (err) {
    console.error('Failed to copy', err)
  }
}

const copyConfig = async () => {
  try {
    await navigator.clipboard.writeText(props.claudeConfigJson)
    copied.value = true
    setTimeout(() => { copied.value = false }, 2500)
    Swal.fire({
      icon: 'success',
      title: 'JSON Tersalin!',
      text: 'Konfigurasi Claude Desktop berhasil disalin.',
      timer: 2000,
      showConfirmButton: false,
      background: '#0f172a',
      color: '#fff'
    })
  } catch (err) {
    console.error('Failed to copy', err)
  }
}

const runPeDistribution = async () => {
  loadingPeDist.value = true
  try {
    const res = await axios.post('/admin/mcp-connector/pe-distribution', peDistForm)
    if (res.data.status === 'success') {
      peDistResult.value = res.data
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Gagal Memuat Distribusi',
      text: err.response?.data?.message || 'Terjadi kesalahan.',
      background: '#0f172a',
      color: '#fff'
    })
  } finally {
    loadingPeDist.value = false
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
