<template>
  <Head title="Order Desk · CMS Avenir" />
  <AdminLayout>
    <div class="od-root">
      <!-- Page Header -->
      <div class="od-topbar flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-2xl font-bold text-white">Order Desk</h1>
          <p class="text-slate-400 text-sm mt-1">
            Kelola portofolio, eksekusi order langsung match, dan rencana transaksi Avenir Picks &amp; Avenir Investing.
          </p>
        </div>
        <a
          :href="pf === 'invest' ? '/desk-brief/watchlist#avenir-investing' : '/desk-brief/watchlist#avenir-picks'"
          target="_blank"
          class="od-btn ghost"
          style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"
        >
          Lihat di Watchlist ↗
        </a>
      </div>

      <!-- F1: Full-width Underline Portfolio Switcher (1:1 Avenir-Order-Desk.html .pfsw) -->
      <div class="od-pfsw" role="tablist" aria-label="Pilih portofolio">
        <button type="button" role="tab" :class="{ on: pf === 'picks' }" @click="switchPf('picks')">
          Avenir Picks
        </button>
        <button type="button" role="tab" :class="{ on: pf === 'invest' }" @click="switchPf('invest')">
          Avenir Investing
        </button>
      </div>

      <!-- Hero Summary -->
      <div class="od-hero">
        <div class="od-hl">
          <div class="od-label">
            {{ pf === 'picks' ? 'Avenir Picks · Portofolio Gabungan' : 'Avenir Investing · QVM Yield-15' }}
            <span v-if="asof"> · EOD {{ shortDate(asof) }}</span>
          </div>
          <div class="od-big">{{ rp(portfolio.nav) }}</div>
          <div class="od-chg" :class="totalReturn >= 0 ? 'up' : 'dn'">
            {{ pct(totalReturnPct) }}
            <span>({{ totalReturn >= 0 ? '+' : '' }}{{ rp(totalReturn) }} vs modal {{ rp(portfolio.modal) }})</span>
          </div>
          <div class="od-mkt" v-if="pf === 'picks' && regime">
            <span>Kondisi pasar: <b :class="regime.level">{{ regimeLabel }}</b> (target {{ num(regime.exposure, 0) }}% saham)</span>
            <span v-if="regime.flowScore != null">Flow v2: <b>{{ num(regime.flowScore, 1) }}</b></span>
          </div>
          <div class="od-mkt" v-else-if="pf === 'invest'">
            <span>Batas bobot per saham: <b>{{ num(config.cap, 0) }}%</b></span>
            <span v-if="investingNextRebal">Rebalance berikutnya: <b>{{ shortDate(investingNextRebal) }}</b></span>
          </div>
        </div>

        <div class="od-kpis">
          <div class="od-kpi">
            <b>{{ rp(portfolio.cash) }}</b>
            <span>Kas portofolio</span>
          </div>
          <div class="od-kpi">
            <b>{{ rp(portfolio.freeCash) }}</b>
            <span>Kas bebas (setelah antre)</span>
          </div>
          <div class="od-kpi">
            <b>{{ num(portfolio.equityPct, 1) }}%</b>
            <span>Porsi saham ({{ portfolio.holdings.length }} emiten)</span>
          </div>
          <div class="od-kpi">
            <b :class="portfolio.realized >= 0 ? 'up' : 'dn'">{{ rp(portfolio.realized) }}</b>
            <span>Realized P/L</span>
          </div>
          <div class="od-kpi">
            <b :class="portfolio.floating >= 0 ? 'up' : 'dn'">{{ rp(portfolio.floating) }}</b>
            <span>Floating P/L</span>
          </div>
          <div class="od-kpi">
            <b>{{ pendingOrders.length }} antre</b>
            <span>Total {{ pfOrders.length }} order</span>
          </div>
        </div>
      </div>

      <!-- Seed Banner (jika belum dimulai) -->
      <div v-if="!portfolio.seeded" class="od-seed">
        <div>
          <h2>{{ pf === 'picks' ? 'Avenir Picks' : 'Avenir Investing' }} belum dimulai di Order Desk</h2>
          <p v-if="modelSeedPreview">
            Posisi model per {{ shortDate(asof) }}: {{ modelSeedPreview.hold.length }} saham,
            kas {{ rp(modelSeedPreview.cash) }}, NAV {{ rp(modelSeedPreview.nav) }}.
            Setelah dimulai, usulan mesin harian bisa diterima, diubah, atau diabaikan.
          </p>
        </div>
        <div class="od-act">
          <button class="od-btn" type="button" :disabled="busy" @click="doSeed('model')">
            Mulai dari portofolio model
          </button>
          <button class="od-btn ghost" type="button" :disabled="busy" @click="doSeed('kosong')">
            Mulai kosong
          </button>
        </div>
      </div>

      <!-- Main 2-Column Grid: Left Candidate List + Right Order Ticket -->
      <div class="od-grid">
        <!-- Left: Consensus / QVM Candidates -->
        <div class="od-card">
          <div class="od-sec">
            <h2>{{ pf === 'picks' ? 'Konsensus screener hari ini' : 'Kandidat QVM Yield-15' }}</h2>
            <span class="od-label">{{ filteredCandidates.length }} saham</span>
          </div>
          <div class="od-filt">
            <input
              v-model="candSearch"
              type="text"
              placeholder="Cari kode / nama saham..."
              class="od-search-inp"
            />
            <template v-if="pf === 'picks'">
              <button type="button" class="od-chip" :class="{ on: candFilter === 'all' }" @click="candFilter = 'all'">Semua</button>
              <button type="button" class="od-chip" :class="{ on: candFilter === 'plan' }" @click="candFilter = 'plan'">Plan</button>
              <button type="button" class="od-chip" :class="{ on: candFilter === 'k3' }" @click="candFilter = 'k3'">Skor +3</button>
              <button type="button" class="od-chip" :class="{ on: candFilter === 'naik' }" @click="candFilter = 'naik'">Naik ≥13%</button>
            </template>
          </div>
          <div class="od-cons">
            <button
              v-for="c in filteredCandidates"
              :key="c.s"
              type="button"
              class="od-ci"
              :class="{ sel: ticket.s === c.s }"
              @click="selectCandidate(c)"
            >
              <div>
                <span class="od-ck">{{ c.s }}</span>
                <span v-if="c.tag" class="od-tag" :class="c.tagCls">{{ c.tag }}</span>
                <div class="od-cnm">{{ c.name }}</div>
              </div>
              <div class="od-cpx">
                <div>Rp{{ num(c.close, 0) }}</div>
                <div :class="c.chg >= 0 ? 'up' : 'dn'" style="font-size:11px">
                  {{ c.chg >= 0 ? '+' : '' }}{{ num(c.chg, 2) }}%
                </div>
              </div>
              <div class="od-cmeta">
                <template v-if="pf === 'picks'">
                  <span>Skor +{{ c.net }}</span>
                  <span>Teknikal {{ c.techScore }}/4</span>
                  <span v-if="c.planWeight">Plan {{ num(c.planWeight, 1) }}%</span>
                  <span v-if="c.sl">SL {{ num(c.sl, 0) }} · TP {{ num(c.tp, 0) }}</span>
                  <span v-if="c.fp5 != null" :class="c.fp5 < 0 ? 'dn' : 'up'">Asing 5h {{ num(c.fp5, 1) }}%</span>
                </template>
                <template v-else>
                  <span>Bobot model {{ num(c.weight, 1) }}%</span>
                  <span v-if="c.sector">{{ c.sector }}</span>
                </template>
              </div>
            </button>
          </div>
        </div>

        <!-- Right: Order Ticket -->
        <div class="od-ticket">
          <div class="od-quote">
            <div>
              <b>{{ ticket.s || 'Pilih saham' }}</b>
              <small v-if="selectedStockInfo" style="display:block">{{ selectedStockInfo.name }}</small>
            </div>
            <div style="text-align:right" v-if="selectedStockInfo">
              <b>Rp{{ num(selectedStockInfo.close, 0) }}</b>
              <small style="display:block">Close {{ shortDate(asof) }}</small>
            </div>
          </div>

          <div class="od-side">
            <button type="button" :class="{ 'on b': ticket.side === 'B' }" @click="setSide('B')">Beli</button>
            <button type="button" :class="{ 'on s': ticket.side === 'S' }" @click="setSide('S')">Jual</button>
          </div>

          <div class="od-row2">
            <div class="od-f">
              <label>Kode saham</label>
              <input
                v-model="ticket.s"
                type="text"
                list="odSymList"
                placeholder="mis. BBRI"
                maxlength="8"
                @input="ticket.s = ticket.s.toUpperCase()"
              />
              <datalist id="odSymList">
                <option v-for="sym in universeSymbols" :key="sym" :value="sym">
                  {{ uni?.e?.[sym]?.n || sym }}
                </option>
              </datalist>
            </div>
            <div class="od-f">
              <label>Tipe order</label>
              <select v-model="ticket.type">
                <option value="limit">Limit</option>
                <option value="open">Open (HAKA pembukaan)</option>
              </select>
            </div>
          </div>

          <div class="od-row2">
            <div class="od-f">
              <label>Harga (Rp) · Fraksi BEI {{ beiTick(ticket.px) }}</label>
              <div class="od-step">
                <button type="button" @click="stepPrice(-1)">−</button>
                <input v-model.number="ticket.px" type="number" min="1" />
                <button type="button" @click="stepPrice(1)">+</button>
              </div>
            </div>
            <div class="od-f">
              <label>Lot (1 lot = 100 lbr)</label>
              <div class="od-step">
                <button type="button" @click="ticket.lot = Math.max(1, (ticket.lot || 1) - 1)">−</button>
                <input v-model.number="ticket.lot" type="number" min="1" />
                <button type="button" @click="ticket.lot = (ticket.lot || 0) + 1">+</button>
              </div>
            </div>
          </div>

          <div class="od-f" v-if="ticket.side === 'B'">
            <label>Cepat (% NAV · maks {{ num(config.cap, 0) }}%)</label>
            <div class="od-pcts">
              <button
                v-for="p in [2, 5, 10, 15, 20].filter(x => x <= config.cap)"
                :key="p"
                type="button"
                class="od-chip"
                @click="applyPctNav(p)"
              >
                {{ p }}%
              </button>
            </div>
          </div>

          <div class="od-row2">
            <div class="od-f">
              <label>Stop Loss (SL)</label>
              <input v-model.number="ticket.sl" type="number" placeholder="Opsional" />
            </div>
            <div class="od-f">
              <label>Take Profit (TP)</label>
              <input v-model.number="ticket.tp" type="number" placeholder="Opsional" />
            </div>
          </div>

          <div class="od-row2">
            <div class="od-f">
              <label>Tanggal eksekusi</label>
              <input v-model="ticket.date" type="date" />
            </div>
            <div class="od-f">
              <label>Sumber</label>
              <input v-model="ticket.src" type="text" readonly />
            </div>
          </div>

          <div class="od-f">
            <label>Catatan (maks 120 karakter)</label>
            <input v-model="ticket.note" type="text" maxlength="120" placeholder="Catatan order..." />
          </div>

          <div class="od-sum">
            <div><span>Nilai order</span><b>{{ rp(ticketSummary.val) }}</b></div>
            <div><span>Fee ({{ ticket.side === 'B' ? config.buyFee : config.sellFee }}%)</span><b>{{ rp(ticketSummary.fee) }}</b></div>
            <div class="big">
              <span>{{ ticket.side === 'B' ? 'Total bayar' : 'Estimasi terima' }}</span>
              <b>{{ rp(ticketSummary.total) }}</b>
            </div>
            <div><span>Bobot di NAV</span><b>{{ num(ticketSummary.weight, 2) }}%</b></div>
            <div v-if="ticket.side === 'B'"><span>Kas bebas setelah order</span><b>{{ rp(portfolio.freeCash - ticketSummary.total) }}</b></div>
            <div v-if="ticket.side === 'B' && ticket.sl > 0">
              <span>Risiko ke SL</span>
              <b>{{ rp(ticketSummary.risk) }} ({{ num(ticketSummary.riskPct, 2) }}% NAV)</b>
            </div>
          </div>

          <div class="od-warn">
            <div v-for="(w, idx) in ticketValidation.warnings" :key="idx">⚠️ {{ w }}</div>
            <div v-for="(e, idx) in ticketValidation.errors" :key="'e' + idx" class="dn">⛔ {{ e }}</div>
          </div>

          <button
            type="button"
            class="od-go"
            :class="{ s: ticket.side === 'S' }"
            :disabled="busy || ticketValidation.errors.length > 0"
            @click="submitOrder"
          >
            {{ ticket.side === 'B' ? 'Eksekusi Order Beli (Langsung Match)' : 'Eksekusi Order Jual (Langsung Match)' }}
          </button>
        </div>
      </div>

      <!-- Bottom Journal Tabs -->
      <div class="od-tabs">
        <button type="button" :class="{ on: tab === 'usul' }" @click="tab = 'usul'">
          Usulan <span class="n">{{ suggestions.filter(u => u.side).length }}</span>
        </button>
        <button type="button" :class="{ on: tab === 'porto' }" @click="tab = 'porto'">
          Portofolio <span class="n">{{ portfolio.holdings.length }}</span>
        </button>
        <button type="button" :class="{ on: tab === 'real' }" @click="tab = 'real'">
          Realized <span class="n">{{ portfolio.realizedList.length }}</span>
        </button>
        <button type="button" :class="{ on: tab === 'hist' }" @click="tab = 'hist'">
          Riwayat order <span class="n">{{ pfOrders.length }}</span>
        </button>
        <button v-if="pendingOrders.length" type="button" :class="{ on: tab === 'antre' }" @click="tab = 'antre'">
          Order antre <span class="n">{{ pendingOrders.length }}</span>
        </button>
        <button type="button" :class="{ on: tab === 'set' }" @click="tab = 'set'">Aturan</button>
      </div>

      <!-- Tab: Usulan (F3) -->
      <div v-if="tab === 'usul'" class="od-pane">
        <div v-if="!portfolio.seeded" class="od-empty">
          Mulai portofolio dulu (tombol di atas), lalu usulan mesin muncul di sini.
        </div>
        <template v-else-if="suggestions.length">
          <div class="od-tools">
            <span>Usulan untuk sesi berikutnya dari sinyal EOD {{ shortDate(asof) }}, lot dihitung dari NAV gabungan ({{ rp(portfolio.nav) }}).</span>
            <button
              v-if="suggestions.some(u => u.side && !u.pend)"
              type="button"
              class="od-mini ok"
              :disabled="busy"
              @click="queueAllSuggestions"
            >
              Eksekusi semua usulan
            </button>
          </div>
          <div class="od-scroll">
            <table>
              <thead>
                <tr>
                  <th>Saham</th><th>Model</th><th>Bobot kini → target</th><th>Order</th>
                  <th>Harga</th><th>Lot</th><th>Nilai</th><th>SL / TP</th><th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="u in suggestions" :key="u.s + u.a">
                  <td>
                    <b>{{ u.s }}</b>
                    <span class="od-nm">{{ u.name }}<template v-if="u.note"> · {{ u.note }}</template></span>
                  </td>
                  <td><span class="od-ma" :class="u.a">{{ u.a }}</span></td>
                  <td>{{ num(u.cur, 1) }}% → {{ num(u.tgt, 1) }}%</td>
                  <td>
                    <span v-if="u.side" class="od-pill" :class="u.side === 'B' ? 'b' : 's'">
                      {{ u.side === 'B' ? 'Beli' : 'Jual' }}
                    </span>
                  </td>
                  <td>{{ u.side ? (u.type === 'open' ? 'Open' : num(u.px, 0)) : '—' }}</td>
                  <td>{{ u.side ? num(u.lot, 0) : '—' }}</td>
                  <td>{{ u.side ? rp(u.lot * 100 * u.px) : '—' }}</td>
                  <td>{{ u.sl ? `${num(u.sl, 0)} / ${num(u.tp, 0)}` : '—' }}</td>
                  <td>
                    <span v-if="!u.side" class="od-done">dilewati</span>
                    <span v-else-if="u.pend" class="od-done">sudah dieksekusi</span>
                    <span v-else class="od-act">
                      <button type="button" class="ok" :disabled="busy" @click="queueSuggestion(u)">Eksekusi</button>
                      <button type="button" @click="editSuggestion(u)">Ubah</button>
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <div v-else class="od-empty">
          Tidak ada usulan perubahan dari model untuk sesi berikutnya.
        </div>
      </div>

      <!-- Tab: Order Antre -->
      <div v-else-if="tab === 'antre'" class="od-pane">
        <div v-if="pendingOrders.length" class="od-scroll">
          <table>
            <thead>
              <tr>
                <th>Saham</th><th>Aksi</th><th>Eksekusi</th><th>Harga</th>
                <th>Lot</th><th>Nilai</th><th>SL / TP</th><th>Sumber</th><th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="o in pendingOrders" :key="o.id">
                <td><b>{{ o.s }}</b><span class="od-nm">{{ o.note || '—' }}</span></td>
                <td><span class="od-pill" :class="o.side === 'B' ? 'b' : 's'">{{ o.side === 'B' ? 'Beli' : 'Jual' }}</span></td>
                <td>{{ shortDate(o.date) }}</td>
                <td>{{ o.type === 'open' ? `Open (~${num(o.px, 0)})` : num(o.px, 0) }}</td>
                <td>{{ num(o.lot, 0) }}</td>
                <td>{{ rp(o.lot * 100 * o.px) }}</td>
                <td>{{ o.sl ? `${num(o.sl, 0)} / ${num(o.tp, 0)}` : '—' }}</td>
                <td>{{ o.src }}</td>
                <td>
                  <span class="od-act">
                    <button type="button" class="ok" :disabled="busy" @click="openFillDialog(o)">Terisi</button>
                    <button type="button" class="no" :disabled="busy" @click="cancelOrder(o)">Batal</button>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="od-empty">Belum ada order antre. Buat dari tiket order di atas.</div>
      </div>

      <!-- Tab: Portofolio Gabungan -->
      <div v-else-if="tab === 'porto'" class="od-pane">
        <div v-if="portfolio.holdings.length" class="od-scroll">
          <table>
            <thead>
              <tr>
                <th>Saham</th><th>Lot</th><th>Avg</th><th>Close</th><th>Nilai</th>
                <th>Bobot</th><th>P/L</th><th>SL / TP</th><th>Sejak</th><th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in portfolio.holdings" :key="h.s">
                <td><b>{{ h.s }}</b></td>
                <td>{{ num(h.lot, 0) }}</td>
                <td>{{ num(h.avg, 1) }}</td>
                <td>{{ num(h.last, 0) }}</td>
                <td>{{ rp(h.value) }}</td>
                <td>{{ num(h.weight, 1) }}%</td>
                <td :class="h.pl >= 0 ? 'up' : 'dn'">{{ rp(h.pl) }} ({{ pct(h.plPct) }})</td>
                <td>{{ h.sl ? `${num(h.sl, 0)} / ${num(h.tp, 0)}` : '—' }}</td>
                <td>{{ shortDate(h.since) }}</td>
                <td style="display:flex;gap:6px;white-space:nowrap">
                  <button type="button" class="od-mini ok" @click="prepareAdd(h)">+ Tambah</button>
                  <button type="button" class="od-mini" @click="prepareSell(h)">Jual</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="od-empty">Portofolio kosong (100% kas).</div>
      </div>

      <!-- Tab: Realized -->
      <div v-else-if="tab === 'real'" class="od-pane">
        <div v-if="portfolio.realizedList.length" class="od-scroll">
          <table>
            <thead>
              <tr><th>Tanggal</th><th>Saham</th><th>Lot</th><th>Avg Beli</th><th>Harga Jual</th><th>Realized P/L</th><th>Sumber</th></tr>
            </thead>
            <tbody>
              <tr v-for="(r, idx) in portfolio.realizedList" :key="idx">
                <td>{{ shortDate(r.date) }}</td>
                <td><b>{{ r.s }}</b></td>
                <td>{{ num(r.lot, 0) }}</td>
                <td>{{ num(r.avg, 1) }}</td>
                <td>{{ num(r.px, 0) }}</td>
                <td :class="r.pnl >= 0 ? 'up' : 'dn'">{{ rp(r.pnl) }} ({{ pct(r.pnlPct) }})</td>
                <td>{{ r.src }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="od-empty">Belum ada transaksi jual terisi.</div>
      </div>

      <!-- Tab: Riwayat Order -->
      <div v-else-if="tab === 'hist'" class="od-pane">
        <div v-if="pfOrders.length" class="od-scroll">
          <table>
            <thead>
              <tr><th>Sinyal</th><th>Saham</th><th>Aksi</th><th>Order</th><th>Isi</th><th>Status</th><th>Sumber</th><th></th></tr>
            </thead>
            <tbody>
              <tr v-for="o in pfOrders" :key="o.id">
                <td>{{ shortDate(o.signal) }}</td>
                <td><b>{{ o.s }}</b></td>
                <td><span class="od-pill" :class="o.side === 'B' ? 'b' : 's'">{{ o.side === 'B' ? 'Beli' : 'Jual' }}</span></td>
                <td>{{ num(o.lot, 0) }} lot @ {{ num(o.px, 0) }}</td>
                <td>{{ o.status === 'isi' ? `${num(o.fillLot, 0)} lot @ ${num(o.fillPx, 0)} (${shortDate(o.fillDate)})` : '—' }}</td>
                <td :class="'st-' + o.status">{{ o.status }}</td>
                <td>{{ o.src }}</td>
                <td>
                  <button v-if="o.status !== 'antre'" type="button" class="od-mini" :disabled="busy" @click="reopenOrder(o)">
                    Kembalikan ke antre
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="od-empty">Belum ada riwayat order.</div>
      </div>

      <!-- Tab: Aturan Config -->
      <div v-else-if="tab === 'set'" class="od-pane od-setc">
        <div class="od-row2">
          <div class="od-f"><label>Modal Awal (Rp)</label><input v-model.number="configForm.modal" type="number" /></div>
          <div class="od-f"><label>Batas Bobot / Saham (%)</label><input v-model.number="configForm.cap" type="number" step="0.5" /></div>
        </div>
        <div class="od-row2">
          <div class="od-f"><label>Fee Beli (%)</label><input v-model.number="configForm.buyFee" type="number" step="0.01" /></div>
          <div class="od-f"><label>Fee Jual (%)</label><input v-model.number="configForm.sellFee" type="number" step="0.01" /></div>
        </div>
        <button type="button" class="od-btn" :disabled="busy" @click="saveConfig">Simpan Aturan</button>
      </div>

      <!-- Fill Order Modal -->
      <div v-if="fillModal" class="od-modal-bg" @click.self="fillModal = null">
        <div class="od-modal">
          <h3>Tandai Order Terisi · {{ fillModal.s }} ({{ fillModal.side === 'B' ? 'Beli' : 'Jual' }})</h3>
          <div class="od-f"><label>Harga Terisi (Rp)</label><input v-model.number="fillForm.fillPx" type="number" min="1" /></div>
          <div class="od-f"><label>Lot Terisi (maks {{ fillModal.lot }})</label><input v-model.number="fillForm.fillLot" type="number" min="1" :max="fillModal.lot" /></div>
          <div class="od-f"><label>Tanggal Terisi</label><input v-model="fillForm.fillDate" type="date" /></div>
          <div class="od-act" style="margin-top:14px">
            <button type="button" class="od-btn ghost" @click="fillModal = null">Batal</button>
            <button type="button" class="od-btn" :disabled="busy" @click="confirmFill">Simpan Terisi</button>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import {
  createAvenirPicksEngine,
  createAvenirTradingEngine,
} from '@/Composables/Watchlist/avenirPicksEngine';

const props = defineProps({
  uni: { type: Object, required: true },
  benchmarks: { type: Object, required: true },
  investingIndex: { type: Object, default: null },
  initialOrders: { type: Array, default: () => [] },
  initialConfigs: { type: Object, required: true },
  initialPlans: { type: Object, required: true },
});

const pf = ref(typeof window !== 'undefined' && window.location.hash === '#invest' ? 'invest' : 'picks');
const tab = ref('usul');
const busy = ref(false);
const orders = ref([...props.initialOrders]);
const configs = ref(JSON.parse(JSON.stringify(props.initialConfigs)));
const plans = ref(JSON.parse(JSON.stringify(props.initialPlans)));
const candSearch = ref('');
const candFilter = ref('all');
const fillModal = ref(null);
const fillForm = ref({ fillPx: 0, fillLot: 1, fillDate: '' });

const days = computed(() => props.uni?.days || []);
const asof = computed(() => days.value.at(-1) || '');
const atIdx = computed(() => Math.max(0, days.value.length - 1));

const E = computed(() => createAvenirPicksEngine(props.uni, props.benchmarks));
const T = computed(() => createAvenirTradingEngine(props.uni, props.benchmarks, E.value));

const picksHistory = computed(() => {
  if (!days.value.length || days.value.length < 26) return null;
  return T.value.run(atIdx.value, {});
});

const regime = computed(() => (days.value.length >= 26 ? E.value.regime(atIdx.value, {}) : null));
const regimeLabel = computed(() => ({ normal: 'Normal', waspada: 'Waspada', buruk: 'Buruk' }[regime.value?.level] || 'Normal'));
const config = computed(() => configs.value[pf.value]);
const configForm = ref({ ...configs.value[pf.value] });
watch(pf, (v) => {
  configForm.value = { ...configs.value[v] };
  ticket.value.s = '';
  ticket.value.note = '';
});

function switchPf(next) {
  pf.value = next;
  if (typeof window !== 'undefined') window.location.hash = next;
}

const pfOrders = computed(() => orders.value.filter((o) => (o.pf || 'picks') === pf.value));
const pendingOrders = computed(() => pfOrders.value.filter((o) => o.status === 'antre'));

function closeAt(sym, dateStr) {
  const e = props.uni?.e?.[sym];
  if (!e || !days.value.length) return null;
  let idx = days.value.indexOf(dateStr);
  if (idx < 0) idx = days.value.length - 1;
  for (let k = idx; k >= 0; k--) {
    if (e.c?.[k] > 0) return Number(e.c[k]);
  }
  return null;
}

// Hitung portofolio gabungan live di client (Formula F2) agar langsung reaktif
const portfolio = computed(() => {
  const cfg = config.value;
  const seed = cfg.seed;
  const modal = Number(cfg.modal || 100000000);
  const buyFee = Number(cfg.buyFee || 0.15) / 100;
  const sellFee = Number(cfg.sellFee || 0.25) / 100;

  let cash = seed ? Number(seed.cash || 0) : modal;
  const hold = new Map();
  if (seed?.hold) {
    for (const h of seed.hold) {
      if ((h.q || 0) > 0) {
        hold.set(h.s, { s: h.s, q: Number(h.q), cost: Number(h.cost), sl: h.sl ?? null, tp: h.tp ?? null, first: h.first || seed.date });
      }
    }
  }

  const filled = pfOrders.value
    .filter((o) => o.status === 'isi')
    .slice()
    .sort((a, b) => (a.fillDate || a.date).localeCompare(b.fillDate || b.date) || (a.created || '').localeCompare(b.created || ''));

  let realized = 0;
  const realizedList = [];

  for (const o of filled) {
    const fLot = Number(o.fillLot || o.lot);
    const fPx = Number(o.fillPx || o.px);
    const fDate = o.fillDate || o.date;
    const qOrd = fLot * 100;
    const val = qOrd * fPx;
    if (o.side === 'B') {
      const totalCost = val * (1 + buyFee);
      cash -= totalCost;
      const cur = hold.get(o.s) || { s: o.s, q: 0, cost: 0, sl: o.sl ?? null, tp: o.tp ?? null, first: fDate };
      cur.q += qOrd;
      cur.cost += totalCost;
      if (o.sl != null) cur.sl = o.sl;
      if (o.tp != null) cur.tp = o.tp;
      hold.set(o.s, cur);
    } else {
      const cur = hold.get(o.s);
      if (!cur || cur.q <= 0) continue;
      const qSold = Math.min(qOrd, cur.q);
      const net = qSold * fPx * (1 - sellFee);
      const avg = cur.cost / cur.q;
      const cSold = avg * qSold;
      const pnl = net - cSold;
      cash += net;
      realized += pnl;
      cur.cost -= cSold;
      cur.q -= qSold;
      realizedList.push({
        date: fDate, s: o.s, lot: Math.floor(qSold / 100), avg, px: fPx,
        pnl, pnlPct: cSold > 0 ? (pnl / cSold) * 100 : 0, src: o.src,
      });
      if (cur.q <= 0) hold.delete(o.s);
    }
  }

  let stockVal = 0;
  let floating = 0;
  const holdings = [];
  for (const h of hold.values()) {
    const avg = h.cost / h.q;
    const last = closeAt(h.s, asof.value) ?? avg;
    const value = h.q * last;
    const pl = value - h.cost;
    stockVal += value;
    floating += pl;
    holdings.push({
      ...h, lot: Math.floor(h.q / 100), avg, last, value, pl,
      plPct: h.cost > 0 ? (pl / h.cost) * 100 : 0, since: h.first,
    });
  }
  const nav = cash + stockVal;
  holdings.forEach((h) => { h.weight = nav > 0 ? (h.value / nav) * 100 : 0; });
  holdings.sort((a, b) => b.value - a.value);

  const pendingBuy = pendingOrders.value
    .filter((o) => o.side === 'B')
    .reduce((s, o) => s + o.lot * 100 * o.px * (1 + buyFee), 0);

  return {
    seeded: seed !== null,
    modal,
    nav,
    cash,
    freeCash: Math.max(0, cash - pendingBuy),
    equityPct: nav > 0 ? (stockVal / nav) * 100 : 0,
    realized,
    floating,
    holdings,
    realizedList: realizedList.reverse(),
  };
});

const totalReturn = computed(() => portfolio.value.nav - portfolio.value.modal);
const totalReturnPct = computed(() => (portfolio.value.modal > 0 ? (totalReturn.value / portfolio.value.modal) * 100 : 0));

const modelSeedPreview = computed(() => {
  if (pf.value === 'picks') {
    const h = picksHistory.value;
    if (!h) return null;
    const hold = (h.active || []).map((p) => ({
      s: p.symbol, q: p.qty, cost: p.qty * p.avgCost, sl: p.stop, tp: p.target, first: p.entryDate,
    }));
    const marketVal = hold.reduce((s, x) => s + x.q * (closeAt(x.s, asof.value) ?? (x.cost / x.q)), 0);
    const nav = h.points.at(-1)?.nav ?? h.config.initial;
    return {
      date: asof.value,
      cash: Math.max(0, nav - marketVal),
      hold,
      navs: h.points.map((p) => [p.date, p.nav]),
      start: h.first,
      nav,
    };
  }
  const idx = props.investingIndex;
  if (!idx) return null;
  const hold = (idx.holdings || []).map((h) => {
    const sym = h.symbol || h.ticker;
    const q = h.shares != null ? Number(h.shares) : Number(h.lots || 0) * 100;
    return {
      s: sym,
      q,
      cost: q * Number(h.avg || 0),
      sl: null,
      tp: null,
      first: h.entryDate || idx.start || asof.value,
    };
  }).filter((x) => x.s && x.q > 0);
  const marketVal = hold.reduce((s, x) => s + x.q * (closeAt(x.s, asof.value) ?? (x.cost / x.q)), 0);
  const nav = Number(Array.isArray(idx.nav) ? idx.nav.at(-1)?.[1] : (idx.nav ?? idx.navs?.at(-1)?.[1] ?? 100000000));
  const cash = idx.cash != null ? Number(idx.cash) : Math.max(0, nav - marketVal);
  return {
    date: idx.asof || asof.value,
    cash,
    hold,
    navs: idx.navs || (Array.isArray(idx.nav) ? idx.nav : []),
    start: idx.start || idx.navs?.[0]?.[0] || '2026-07-01',
    nav,
  };
});

const investingNextRebal = computed(() => {
  return props.investingIndex?.next || props.investingIndex?.rebal?.at(-1)?.next || null;
});

function beiTick(px) {
  const v = Number(px || 0);
  if (v < 200) return 1;
  if (v < 500) return 2;
  if (v < 2000) return 5;
  if (v < 5000) return 10;
  return 25;
}
function roundBei(px) {
  const v = Number(px || 0);
  if (v <= 0) return 0;
  const t = beiTick(v);
  return Math.max(t, Math.round(v / t) * t);
}

const picksCandidates = computed(() => {
  if (!days.value.length || days.value.length < 26) return [];
  const all = E.value.consensus(atIdx.value, 2);
  const g = regime.value;
  const ok = E.value.candidates(atIdx.value, T.value.settings({}));
  const plan = E.value.allocate(ok, 20, {}, g?.exposure ?? 80, g?.sectorRotation?.multipliers || {});
  const planMap = new Map((plan.rows || []).map((r) => [r.symbol, r]));
  return all.map((p) => {
    const pr = planMap.get(p.symbol);
    const naik = p.change >= 13;
    return {
      s: p.symbol, name: p.name, close: p.price, chg: p.change, net: p.net,
      techScore: p.tech?.score ?? 0, planWeight: pr?.weight ?? 0,
      sl: pr?.level?.stop ?? p.defaultLevels?.stop ?? null,
      tp: pr?.level?.target ?? p.defaultLevels?.target ?? null,
      fp5: E.value.foreignPct5(p.symbol, atIdx.value),
      tag: pr ? 'Plan' : naik ? 'Naik ≥13%' : null,
      tagCls: pr ? 'plan' : naik ? 'naik' : '',
    };
  });
});

const investCandidates = computed(() => {
  const h = props.investingIndex?.holdings || [];
  return h.map((x) => {
    const sym = x.symbol || x.ticker;
    return {
      s: sym,
      name: x.name || sym,
      close: closeAt(sym, asof.value) ?? x.last ?? x.close ?? 0,
      chg: 0,
      weight: x.weight ?? 0,
      sector: x.sector || '',
      tag: 'Holding',
      tagCls: 'plan',
    };
  });
});

const filteredCandidates = computed(() => {
  const base = pf.value === 'picks' ? picksCandidates.value : investCandidates.value;
  const q = candSearch.value.trim().toUpperCase();
  return base.filter((c) => {
    if (q && !c.s.includes(q) && !c.name.toUpperCase().includes(q)) return false;
    if (pf.value === 'picks') {
      if (candFilter.value === 'plan' && c.tag !== 'Plan') return false;
      if (candFilter.value === 'k3' && c.net < 3) return false;
      if (candFilter.value === 'naik' && c.chg < 13) return false;
    }
    return true;
  });
});

// Usulan harian (F3)
const suggestions = computed(() => {
  if (!portfolio.value.seeded) return [];
  const nav = portfolio.value.nav;
  const buyFee = Number(config.value.buyFee || 0.15) / 100;
  const heldMap = new Map(portfolio.value.holdings.map((h) => [h.s, h]));
  const pendSet = new Set([
    ...pendingOrders.value.map((o) => o.s),
    ...pfOrders.value.filter((o) => o.status === 'isi' && o.signal === asof.value).map((o) => o.s),
  ]);

  if (pf.value === 'picks') {
    const g = regime.value;
    const ok = E.value.candidates(atIdx.value, T.value.settings({}));
    const plan = E.value.allocate(ok, 20, {}, g?.exposure ?? 80, g?.sectorRotation?.multipliers || {});
    const out = [];
    for (const r of plan.rows || []) {
      const h = heldMap.get(r.symbol);
      const curLot = h ? h.lot : 0;
      const curW = h ? h.weight : 0;
      const px = roundBei(r.price * 0.98) || r.price;
      const tgtLot = Math.floor(((r.weight / 100) * nav) / (px * 100 * (1 + buyFee)));
      const delta = tgtLot - curLot;
      if (delta === 0) continue;
      const a = curLot === 0 ? 'Buy' : delta > 0 ? 'Add' : 'Trim';
      out.push({
        s: r.symbol, name: r.name, a, cur: curW, tgt: r.weight,
        side: delta > 0 ? 'B' : 'S', lot: Math.abs(delta),
        px: delta > 0 ? px : r.price, type: delta > 0 ? 'limit' : 'open',
        sl: r.level?.stop ?? null, tp: r.level?.target ?? null,
        pend: pendSet.has(r.symbol), note: '',
      });
    }
    const planSyms = new Set((plan.rows || []).map((r) => r.symbol));
    for (const h of portfolio.value.holdings) {
      if (!planSyms.has(h.s)) {
        out.push({
          s: h.s, name: h.s, a: 'Sell', cur: h.weight, tgt: 0,
          side: 'S', lot: h.lot, px: h.last, type: 'open',
          sl: h.sl, tp: h.tp, pend: pendSet.has(h.s), note: 'Keluar konsensus',
        });
      }
    }
    return out;
  }

  // Investing F3
  const modelH = props.investingIndex?.holdings || [];
  const modelMap = new Map(modelH.map((m) => [m.symbol || m.ticker, m]));
  const out = [];
  for (const m of modelH) {
    const sym = m.symbol || m.ticker;
    const px = closeAt(sym, asof.value) ?? m.last ?? m.close ?? 0;
    if (px <= 0) continue;
    const h = heldMap.get(sym);
    const curLot = h ? h.lot : 0;
    const tgtLot = Math.floor(((Number(m.weight) / 100) * nav) / (px * 100 * (1 + buyFee)));
    const delta = tgtLot - curLot;
    if (Math.abs(delta) >= Math.max(1, Math.round(0.25 * tgtLot))) {
      out.push({
        s: sym, name: m.name || sym, a: curLot === 0 ? 'Buy' : delta > 0 ? 'Add' : 'Trim',
        cur: h ? h.weight : 0, tgt: Number(m.weight),
        side: delta > 0 ? 'B' : 'S', lot: Math.abs(delta), px, type: 'limit',
        sl: null, tp: null, pend: pendSet.has(sym), note: '',
      });
    }
  }
  for (const h of portfolio.value.holdings) {
    if (!modelMap.has(h.s)) {
      out.push({
        s: h.s, name: h.s, a: 'Sell', cur: h.weight, tgt: 0,
        side: 'S', lot: h.lot, px: h.last, type: 'open',
        sl: null, tp: null, pend: pendSet.has(h.s), note: 'Keluar model QVM',
      });
    }
  }
  return out;
});

function nextSessionDate(dStr) {
  if (!dStr) return new Date().toISOString().slice(0, 10);
  const d = new Date(`${dStr}T00:00:00`);
  d.setDate(d.getDate() + 1);
  if (d.getDay() === 6) d.setDate(d.getDate() + 2);
  if (d.getDay() === 0) d.setDate(d.getDate() + 1);
  return d.toISOString().slice(0, 10);
}

const ticket = ref({
  s: '', side: 'B', type: 'limit', px: 0, lot: 1,
  sl: null, tp: null, date: nextSessionDate(asof.value),
  src: 'manual', note: '',
});

const universeSymbols = computed(() => Object.keys(props.uni?.e || {}).sort());

const selectedStockInfo = computed(() => {
  const sym = ticket.value.s.trim().toUpperCase();
  if (!sym || !props.uni?.e?.[sym]) return null;
  return { name: props.uni.e[sym].n || sym, close: closeAt(sym, asof.value) || 0 };
});

watch(() => ticket.value.s, (val) => {
  const sym = String(val || '').trim().toUpperCase();
  if (sym && props.uni?.e?.[sym]) {
    const cl = closeAt(sym, asof.value);
    if (cl > 0 && (!ticket.value.px || ticket.value.src === 'manual')) {
      ticket.value.px = cl;
    }
  }
});

function selectCandidate(c) {
  ticket.value.s = c.s;
  ticket.value.side = 'B';
  ticket.value.type = 'limit';
  ticket.value.px = pf.value === 'picks' ? roundBei(c.close * 0.98) : c.close;
  ticket.value.lot = 1;
  ticket.value.sl = pf.value === 'picks' ? (c.sl ? roundBei(c.sl) : roundBei(c.close * 0.9)) : null;
  ticket.value.tp = pf.value === 'picks' && c.tp ? roundBei(c.tp) : null;
  ticket.value.date = nextSessionDate(asof.value);
  ticket.value.src = 'manual';
  ticket.value.note = '';
}

function setSide(s) {
  ticket.value.side = s;
  if (s === 'S' && ticket.value.s) {
    const h = portfolio.value.holdings.find((x) => x.s === ticket.value.s);
    const pendS = pendingOrders.value.filter((o) => o.s === ticket.value.s && o.side === 'S').reduce((a, o) => a + o.lot, 0);
    if (h) {
      ticket.value.lot = Math.max(1, h.lot - pendS);
      ticket.value.px = h.last;
    }
  }
}

function stepPrice(dir) {
  const cur = Number(ticket.value.px || 0);
  const t = beiTick(dir < 0 && cur > 0 ? cur - 1 : cur);
  ticket.value.px = Math.max(1, cur + dir * t);
}

function applyPctNav(pctVal) {
  const px = Number(ticket.value.px || 0);
  if (px <= 0) return;
  const fee = 1 + Number(config.value.buyFee || 0.15) / 100;
  ticket.value.lot = Math.max(1, Math.floor((portfolio.value.nav * (pctVal / 100)) / (px * 100 * fee)));
}

const ticketSummary = computed(() => {
  const val = Number(ticket.value.lot || 0) * 100 * Number(ticket.value.px || 0);
  const feeRate = Number(ticket.value.side === 'B' ? config.value.buyFee : config.value.sellFee) / 100;
  const fee = val * feeRate;
  const total = ticket.value.side === 'B' ? val + fee : Math.max(0, val - fee);
  const weight = portfolio.value.nav > 0 ? (val / portfolio.value.nav) * 100 : 0;
  const risk = ticket.value.sl > 0 ? Math.max(0, Number(ticket.value.lot || 0) * 100 * (Number(ticket.value.px || 0) - Number(ticket.value.sl))) : 0;
  const riskPct = portfolio.value.nav > 0 ? (risk / portfolio.value.nav) * 100 : 0;
  return { val, fee, total, weight, risk, riskPct };
});

const ticketValidation = computed(() => {
  const errors = [];
  const warnings = [];
  const sym = ticket.value.s.trim().toUpperCase();
  const px = Number(ticket.value.px || 0);
  const lot = Number(ticket.value.lot || 0);
  if (!sym || !props.uni?.e?.[sym]) errors.push('Kode saham tidak ditemukan di universe.');
  if (lot < 1 || px <= 0) errors.push('Lot dan harga harus valid (> 0).');
  if (ticket.value.side === 'B' && ticketSummary.value.total > portfolio.value.freeCash + 1) {
    errors.push('Total beli melebihi kas bebas.');
  }
  if (ticket.value.side === 'S' && sym) {
    const h = portfolio.value.holdings.find((x) => x.s === sym);
    const pendS = pendingOrders.value.filter((o) => o.s === sym && o.side === 'S').reduce((a, o) => a + o.lot, 0);
    const avail = (h ? h.lot : 0) - pendS;
    if (lot > avail) errors.push(`Lot jual melebihi lot tersedia (${avail} lot).`);
  }
  if (px > 0 && px % beiTick(px) !== 0) warnings.push(`Harga bukan kelipatan fraksi ${beiTick(px)}.`);
  if (selectedStockInfo.value?.close > 0) {
    const cl = selectedStockInfo.value.close;
    if (px > cl * 1.35 || px < cl * 0.85) warnings.push('Harga di luar rentang 0,85x – 1,35x close terakhir.');
  }
  if (ticket.value.side === 'B' && ticket.value.sl > 0 && ticket.value.sl >= px) {
    warnings.push('SL lebih besar atau sama dengan harga beli.');
  }
  return { errors, warnings };
});

async function doSeed(from) {
  busy.value = true;
  try {
    const preview = modelSeedPreview.value;
    const payload = from === 'model' && preview
      ? { from: 'model', date: preview.date, cash: preview.cash, hold: preview.hold, navs: preview.navs, start: preview.start }
      : { from: 'kosong', date: asof.value, cash: config.value.modal, hold: [], navs: [], start: asof.value };
    const { data } = await axios.post(`/api/portfolio/${pf.value}/seed`, payload);
    configs.value[pf.value] = data.config;
    await maybeSavePlanSnapshot();
  } finally {
    busy.value = false;
  }
}

async function maybeSavePlanSnapshot() {
  if (!portfolio.value.seeded || !suggestions.value.length || !asof.value) return;
  const key = `${pf.value}_${asof.value}`;
  if ((plans.value[pf.value] || []).some((p) => p.plan_key === key)) return;
  try {
    const items = suggestions.value.map((u) => ({
      s: u.s, a: u.a, side: u.side, lot: u.lot, px: u.px, type: u.type, note: u.note,
    }));
    const { data } = await axios.post(`/api/plans/${pf.value}`, { date: asof.value, items });
    plans.value[pf.value] = [data, ...(plans.value[pf.value] || [])];
  } catch (e) {
    console.warn('Plan snapshot skip:', e);
  }
}

onMounted(maybeSavePlanSnapshot);

async function submitOrder() {
  busy.value = true;
  try {
    const { data } = await axios.post('/api/orders', {
      pf: pf.value,
      side: ticket.value.side,
      s: ticket.value.s.trim().toUpperCase(),
      type: ticket.value.type,
      px: ticket.value.px,
      lot: ticket.value.lot,
      sl: ticket.value.sl || null,
      tp: ticket.value.tp || null,
      date: ticket.value.date,
      signal: asof.value,
      src: ticket.value.src || 'manual',
      note: ticket.value.note || null,
      match_immediately: true,
    });
    orders.value.unshift(data);
    tab.value = 'porto';
  } finally {
    busy.value = false;
  }
}

async function queueSuggestion(u) {
  busy.value = true;
  try {
    const { data } = await axios.post('/api/orders', {
      pf: pf.value,
      side: u.side,
      s: u.s,
      type: u.type,
      px: u.px,
      lot: u.lot,
      sl: u.sl || null,
      tp: u.tp || null,
      date: nextSessionDate(asof.value),
      signal: asof.value,
      src: `model ${u.a}`,
      note: `Usulan model: ${u.a}`,
      match_immediately: true,
    });
    orders.value.unshift(data);
  } finally {
    busy.value = false;
  }
}

async function queueAllSuggestions() {
  for (const u of suggestions.value) {
    if (u.side && !u.pend) {
      await queueSuggestion(u);
    }
  }
  tab.value = 'porto';
}

function editSuggestion(u) {
  ticket.value = {
    s: u.s, side: u.side, type: u.type, px: u.px, lot: u.lot,
    sl: u.sl, tp: u.tp, date: nextSessionDate(asof.value),
    src: `model ${u.a} (revisi)`, note: `Revisi usulan: ${u.a}`,
  };
}

function prepareAdd(h) {
  ticket.value = {
    s: h.s, side: 'B', type: 'limit', px: h.last, lot: 1,
    sl: h.sl, tp: h.tp, date: nextSessionDate(asof.value),
    src: 'manual', note: 'Tambah posisi',
  };
}

function prepareSell(h) {
  ticket.value = {
    s: h.s, side: 'S', type: 'limit', px: h.last, lot: h.lot,
    sl: h.sl, tp: h.tp, date: nextSessionDate(asof.value),
    src: 'manual', note: 'Jual posisi',
  };
}

function openFillDialog(o) {
  fillModal.value = o;
  fillForm.value = { fillPx: o.px, fillLot: o.lot, fillDate: o.date };
}

async function confirmFill() {
  if (!fillModal.value) return;
  busy.value = true;
  try {
    const { data } = await axios.patch(`/api/orders/${fillModal.value.id}`, {
      action: 'fill', ...fillForm.value,
    });
    const idx = orders.value.findIndex((x) => x.id === data.id);
    if (idx >= 0) orders.value[idx] = data;
    fillModal.value = null;
  } finally {
    busy.value = false;
  }
}

async function cancelOrder(o) {
  busy.value = true;
  try {
    const { data } = await axios.patch(`/api/orders/${o.id}`, { action: 'cancel' });
    const idx = orders.value.findIndex((x) => x.id === data.id);
    if (idx >= 0) orders.value[idx] = data;
  } finally {
    busy.value = false;
  }
}

async function reopenOrder(o) {
  busy.value = true;
  try {
    const { data } = await axios.patch(`/api/orders/${o.id}`, { action: 'reopen' });
    const idx = orders.value.findIndex((x) => x.id === data.id);
    if (idx >= 0) orders.value[idx] = data;
  } finally {
    busy.value = false;
  }
}

async function saveConfig() {
  busy.value = true;
  try {
    const { data } = await axios.put(`/api/config/${pf.value}`, configForm.value);
    configs.value[pf.value] = data;
  } finally {
    busy.value = false;
  }
}

const num = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }));
const pct = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : `${v > 0 ? '+' : ''}${num(v, d)}%`);
const rp = (v) => (v == null ? '—' : `${v < 0 ? '-' : ''}Rp${num(Math.abs(v), 0)}`);
const shortDate = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
</script>

<style scoped>
.od-root { background: #080E0A; color: #E0E9E2; padding: 20px; border-radius: 12px; font: 13px/1.5 Arial, sans-serif; }
.od-topbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; padding-bottom: 14px; border-bottom: 1px solid #22392D; }
.od-tabs0 { display: flex; align-items: center; gap: 10px; }
.od-wllink { font-size: 13px; color: #46C46E; padding: 7px 12px; border: 1px solid #22392D; border-radius: 7px; }
.od-badge-admin { font-size: 10px; border: 1px solid #2E9E55; color: #46C46E; border-radius: 4px; padding: 2px 6px; font-weight: 600; }
.od-pfsw { display: flex; border-bottom: 1px solid #1C3025; margin: 18px 0 8px; }
.od-pfsw button { flex: 1; border: 0; background: transparent; padding: 11px 6px 9px; font-size: 13px; color: #7E9285; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -1px; font-weight: 500; transition: color .15s, border-color .15s; }
.od-pfsw button.on { color: #EAF4ED; border-bottom-color: #EAF4ED; font-weight: 600; }
.od-hero { display: grid; grid-template-columns: 1fr 2fr; gap: 24px; margin-top: 20px; align-items: start; }
.od-hl { border-right: 1px solid #1B2D23; padding-right: 24px; }
.od-label { font-size: 12px; color: #8BA092; }
.od-big { font-size: 30px; font-weight: 600; color: #ECF6EF; margin: 10px 0 4px; }
.od-chg { font-size: 12.5px; }
.od-chg span { color: #8BA092; }
.od-mkt { display: flex; justify-content: space-between; gap: 10px; margin-top: 12px; font-size: 11.5px; color: #8BA092; }
.od-kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.od-kpi b { display: block; font-size: 14px; color: #ECF6EF; }
.od-kpi span { font-size: 11px; color: #8BA092; }
.up { color: #35D68F; } .dn { color: #F07B72; }
.od-seed { background: #0C1510; border: 1px solid #22392D; border-radius: 14px; padding: 16px 20px; margin-top: 20px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; }
.od-seed h2 { font-size: 14px; font-weight: 600; margin: 0 0 4px; }
.od-seed p { margin: 0; font-size: 12.5px; color: #8BA092; }
.od-btn { border: 1px solid #215E40; background: #215E40; color: #fff; border-radius: 7px; padding: 9px 14px; font-size: 13px; cursor: pointer; }
.od-btn.ghost { background: transparent; border-color: #22392D; color: #A2BBAB; }
.od-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 24px; }
.od-sec { display: flex; justify-content: space-between; align-items: baseline; padding-bottom: 8px; border-bottom: 1px solid #1B2D23; }
.od-sec h2 { font-size: 13.5px; font-weight: 600; margin: 0; }
.od-filt { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0; }
.od-search-inp { flex: 1; min-width: 140px; height: 34px; background: #101C16; border: 1px solid #22392D; border-radius: 8px; padding: 0 10px; color: #E8F2EB; }
.od-chip { border: 1px solid #22392D; background: transparent; border-radius: 999px; padding: 4px 10px; font-size: 11.5px; color: #8BA092; cursor: pointer; }
.od-chip.on { background: #1C3025; color: #E8F2EB; }
.od-cons { max-height: 540px; overflow: auto; }
.od-ci { width: 100%; display: grid; grid-template-columns: 1fr auto; gap: 3px 12px; text-align: left; background: transparent; border: 0; border-bottom: 1px solid #1B2D23; padding: 10px 4px; cursor: pointer; }
.od-ci:hover, .od-ci.sel { background: #0E1913; }
.od-ck { font-weight: 600; color: #E8F2EB; }
.od-cnm { font-size: 11.5px; color: #93AA9B; }
.od-cpx { text-align: right; font-weight: 600; }
.od-cmeta { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 2px 10px; font-size: 10.5px; color: #708277; }
.od-tag { display: inline-block; border-radius: 999px; padding: 1px 7px; font-size: 10px; font-weight: 600; margin-left: 6px; }
.od-tag.plan { background: #1E4A31; color: #7FE0A6; }
.od-tag.naik { background: #4A3814; color: #F1D49A; }
.od-ticket { background: #0C1510; border: 1px solid #1B2D23; border-radius: 14px; padding: 18px; }
.od-quote { display: flex; justify-content: space-between; border-bottom: 1px solid #1B2D23; padding-bottom: 10px; margin-bottom: 12px; }
.od-quote b { font-size: 18px; } .od-quote small { color: #8BA092; }
.od-side { display: grid; grid-template-columns: 1fr 1fr; background: #101C16; border: 1px solid #22392D; border-radius: 9px; padding: 3px; gap: 3px; margin-bottom: 12px; }
.od-side button { border: 0; border-radius: 7px; padding: 8px; background: transparent; font-weight: 600; cursor: pointer; color: #8BA092; }
.od-side button.on.b { background: #215E40; color: #fff; }
.od-side button.on.s { background: #7A2E26; color: #fff; }
.od-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.od-f { display: grid; gap: 4px; margin-bottom: 10px; }
.od-f label { font-size: 11px; color: #8BA092; }
.od-f input, .od-f select { width: 100%; background: #101C16; border: 1px solid #22392D; border-radius: 8px; padding: 0 10px; height: 36px; color: #E8F2EB; }
.od-step { display: grid; grid-template-columns: 34px 1fr 34px; gap: 4px; }
.od-step button { border: 1px solid #22392D; background: #101C16; border-radius: 8px; color: #A2BBAB; cursor: pointer; }
.od-pcts { display: flex; flex-wrap: wrap; gap: 6px; }
.od-sum { border-top: 1px solid #1B2D23; margin-top: 6px; padding-top: 10px; display: grid; gap: 5px; font-size: 12px; }
.od-sum div { display: flex; justify-content: space-between; }
.od-sum span { color: #8BA092; }
.od-sum .big b { font-size: 16px; }
.od-warn { font-size: 11.5px; color: #E0A84A; margin: 8px 0; min-height: 16px; }
.od-go { width: 100%; border: 1px solid #215E40; background: #215E40; color: #fff; border-radius: 8px; padding: 11px; font-weight: 600; cursor: pointer; }
.od-go.s { background: #7A2E26; border-color: #7A2E26; }
.od-go:disabled { opacity: .45; cursor: not-allowed; }
.od-tabs { display: flex; gap: 6px; border-bottom: 1px solid #22392D; margin-top: 28px; padding-bottom: 10px; overflow-x: auto; }
.od-tabs button { border: 1px solid transparent; background: transparent; padding: 7px 12px; border-radius: 999px; color: #8BA092; cursor: pointer; white-space: nowrap; }
.od-tabs button.on { background: #15251B; border-color: #22392D; color: #35D68F; font-weight: 600; }
.od-pane { padding-top: 10px; }
.od-tools { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px; font-size: 12px; color: #8BA092; }
.od-scroll { overflow-x: auto; }
.od-scroll table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.od-scroll th { font-size: 11px; color: #8BA092; font-weight: 400; text-align: right; padding: 10px 8px; border-bottom: 1px solid #1B2D23; }
.od-scroll td { padding: 10px 8px; border-bottom: 1px solid #132219; text-align: right; white-space: nowrap; }
.od-scroll th:first-child, .od-scroll td:first-child { text-align: left; }
.od-nm { display: block; font-size: 11px; color: #93AA9B; }
.od-pill, .od-ma { display: inline-block; font-size: 10.5px; font-weight: 600; border-radius: 999px; padding: 2px 8px; background: #192A20; color: #A9B0A9; }
.od-pill.b, .od-ma.Buy, .od-ma.Add { background: #1E4A31; color: #7FE0A6; }
.od-pill.s, .od-ma.Sell, .od-ma.Trim { background: #4A231E; color: #F3A69B; }
.od-act { display: inline-flex; gap: 6px; }
.od-act button, .od-mini { border: 1px solid #22392D; background: transparent; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; color: #A2BBAB; cursor: pointer; }
.od-act button.ok, .od-mini.ok { background: #215E40; border-color: #215E40; color: #fff; }
.od-act button.no { color: #F07B72; }
.od-done { font-size: 11.5px; color: #6E7F74; }
.od-empty { padding: 28px 8px; text-align: center; color: #8BA092; }
.od-setc { max-width: 520px; }
.od-modal-bg { position: fixed; inset: 0; background: rgba(0,0,0,.65); display: flex; align-items: center; justify-content: center; z-index: 60; }
.od-modal { background: #0C1510; border: 1px solid #22392D; border-radius: 14px; padding: 20px; width: min(400px, 92vw); }
.od-modal h3 { margin: 0 0 12px; font-size: 15px; }
.st-antre { color: #E0A84A; } .st-isi { color: #35D68F; } .st-batal { color: #6E7F74; }
@media (max-width: 900px) {
  .od-hero, .od-grid { grid-template-columns: 1fr; }
  .od-hl { border-right: 0; padding-right: 0; border-bottom: 1px solid #1B2D23; padding-bottom: 14px; }
}
</style>

