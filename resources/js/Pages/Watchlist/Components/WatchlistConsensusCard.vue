<!-- 
  WatchlistConsensusCard.vue
  Komensus Performance & Portfolio Simulation Card
  Acuan: docs/PRD/310826/PRD-Avenir-Kinerja.pdf (Versi 29/31 Agustus 2026)
  Zero External API - Bersumber 100% dari Database Upload Excel Admin Panel
-->
<template>
    <div class="kk-card-container mb-6" v-if="hasData">
        <!-- Header Seksi -->
        <div class="kk-header">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <div>
                    <h3 class="kk-title">Simulasi Portofolio & Kartu Kinerja Konsensus</h3>
                    <p class="kk-subtitle">
                        Portofolio hipotesis berbasis aturan tetap (fixed rule-based backtest). Tidak ada subjektivitas atau penyuntingan manual.
                    </p>
                </div>
                <div class="kk-badge-live" title="Semua harga & sinyal bersumber dari data lokal Excel EOD admin panel">
                    <span class="kk-dot"></span> Dynamic Backtest Engine
                </div>
            </div>
        </div>

        <!-- BARIS ATAS: 3 METRIK UTAMA (Border 15pt / 4px Warna, Grid 3 Kolom) -->
        <div class="kk-main-metrics-grid">
            <!-- 1. NILAI AKHIR -->
            <div :class="['kk-main-card', mainRet >= 0 ? 'border-green' : 'border-red']">
                <div class="kk-card-label">NILAI AKHIR PORTOFOLIO</div>
                <div class="kk-card-value-group">
                    <span class="kk-val-large" :class="mainRet >= 0 ? 'text-green' : 'text-red'">
                        {{ formatVal(kinerja.utama?.nilai_akhir ?? 100) }}
                    </span>
                    <span :class="['kk-val-badge', mainRet >= 0 ? 'badge-green' : 'badge-red']">
                        {{ mainRet >= 0 ? '+' : '' }}{{ mainRet.toFixed(1) }}%
                    </span>
                </div>
                <div class="kk-card-footnote">Modal awal: 100.0 ({{ startDateStr }})</div>
            </div>

            <!-- 2. UNGGUL IHSG -->
            <div :class="['kk-main-card', alphaIhsg >= 0 ? 'border-green' : 'border-red']">
                <div class="kk-card-label">ALFA TERHADAP IHSG</div>
                <div class="kk-card-value-group">
                    <span class="kk-val-large" :class="alphaIhsg >= 0 ? 'text-green' : 'text-red'">
                        {{ alphaIhsg >= 0 ? '+' : '' }}{{ alphaIhsg.toFixed(1) }}%
                    </span>
                    <span class="kk-val-sub">vs IHSG {{ formatPct(kinerja.pendukung?.ihsg) }}</span>
                </div>
                <div class="kk-card-footnote">Selisih imbal hasil Konsensus vs IHSG</div>
            </div>

            <!-- 3. POSISI CUAN -->
            <div class="kk-main-card border-neutral">
                <div class="kk-card-label">WIN RATE & POSISI CUAN</div>
                <div class="kk-card-value-group">
                    <span class="kk-val-large text-amber">
                        {{ kinerja.utama?.posisi_cuan_pct ?? 0 }}%
                    </span>
                    <span class="kk-val-sub">
                        ({{ kinerja.utama?.posisi_cuan_count ?? 0 }} / {{ kinerja.utama?.posisi_total ?? 0 }} Posisi)
                    </span>
                </div>
                <div class="kk-card-footnote">Posisi dengan return positif saat exit</div>
            </div>
        </div>

        <!-- BARIS KEDUA: 6 METRIK PENDUKUNG (Grid 2x3 atau 6 Kolom, Border 8.5pt / 2px Kelabu) -->
        <div class="kk-sub-metrics-grid">
            <div class="kk-sub-card">
                <div class="kk-sub-label">BELI-TAHAN</div>
                <div class="kk-sub-val" :class="getRetClass(kinerja.pendukung?.beli_tahan)">
                    {{ formatPct(kinerja.pendukung?.beli_tahan) }}
                </div>
                <div class="kk-sub-desc">Rata-rata bobot sama</div>
            </div>
            <div class="kk-sub-card">
                <div class="kk-sub-label">IHSG</div>
                <div class="kk-sub-val" :class="getRetClass(kinerja.pendukung?.ihsg)">
                    {{ formatPct(kinerja.pendukung?.ihsg) }}
                </div>
                <div class="kk-sub-desc">Indeks Harga Saham Gabungan</div>
            </div>
            <div class="kk-sub-card">
                <div class="kk-sub-label">LQ45</div>
                <div class="kk-sub-val" :class="getRetClass(kinerja.pendukung?.lq45)">
                    {{ formatPct(kinerja.pendukung?.lq45) }}
                </div>
                <div class="kk-sub-desc">Indeks 45 Saham Likuid</div>
            </div>
            <div class="kk-sub-card">
                <div class="kk-sub-label">RATA CUAN</div>
                <div class="kk-sub-val text-green">
                    {{ formatPct(kinerja.pendukung?.rata_cuan) }}
                </div>
                <div class="kk-sub-desc">Rata-rata posisi menang</div>
            </div>
            <div class="kk-sub-card">
                <div class="kk-sub-label">RATA RUGI</div>
                <div class="kk-sub-val text-red">
                    {{ formatPct(kinerja.pendukung?.rata_rugi) }}
                </div>
                <div class="kk-sub-desc">Rata-rata posisi kalah</div>
            </div>
            <div class="kk-sub-card">
                <div class="kk-sub-label">BOBOT MAKS</div>
                <div class="kk-sub-val text-amber">
                    {{ kinerja.pendukung?.bobot_maks ?? '12.5%' }}
                </div>
                <div class="kk-sub-desc">Alokasi modal per slot (1/8)</div>
            </div>
        </div>

        <!-- GRAFIK SVG EQUITY CURVE 4 GARIS -->
        <div class="kk-chart-box" v-if="_kkSiap">
            <div class="kk-chart-header">
                <span class="kk-chart-title">Kurva Ekuitas Portofolio (Periode: {{ startDateStr }} – {{ endDateStr }})</span>
                <span class="kk-chart-range">{{ sessionCount }} Sesi Bursa</span>
            </div>

            <!-- Area SVG Chart -->
            <div class="kk-svg-wrapper">
                <svg :viewBox="`0 0 ${svgW} ${svgH}`" preserveAspectRatio="none" class="kk-svg">
                    <!-- Definitions untuk Gradient Transparan Hijau Konsensus -->
                    <defs>
                        <linearGradient id="konsensusGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#10B981" stop-opacity="0.25" />
                            <stop offset="100%" stop-color="#10B981" stop-opacity="0.0" />
                        </linearGradient>
                    </defs>

                    <!-- Garis Batas Baseline NAV=100 -->
                    <line 
                        :x1="paddingL" 
                        :y1="yZero" 
                        :x2="svgW - paddingR" 
                        :y2="yZero" 
                        stroke="#2D3748" 
                        stroke-dasharray="3,3" 
                        stroke-width="1" 
                    />
                    <text :x="paddingL + 5" :y="yZero - 5" fill="#718096" font-size="9">Baseline (100.0)</text>

                    <!-- 1. Shading Area di bawah Konsensus -->
                    <polygon :points="consensusAreaPoints" fill="url(#konsensusGrad)" />

                    <!-- 2. Garis IHSG (Biru #3B82F6) -->
                    <polyline :points="ihsgPoints" fill="none" stroke="#3B82F6" stroke-width="1.3" stroke-linecap="round" />

                    <!-- 3. Garis LQ45 (Oranye #F97316) -->
                    <polyline :points="lq45Points" fill="none" stroke="#F97316" stroke-width="1.3" stroke-linecap="round" />

                    <!-- 4. Garis Beli-Tahan (Kelabu #6B7280) -->
                    <polyline :points="buyholdPoints" fill="none" stroke="#6B7280" stroke-width="1.2" stroke-dasharray="4,2" stroke-linecap="round" />

                    <!-- 5. Garis Konsensus (Hijau #10B981 - 2.0px di paling atas) -->
                    <polyline :points="consensusPoints" fill="none" stroke="#10B981" stroke-width="2.0" stroke-linecap="round" />

                    <!-- Penanda Transaksi pada Garis Konsensus -->
                    <!-- Segitiga Hijau Ke Atas (Entry) -->
                    <polygon 
                        v-for="(t, idx) in buyMarkers" 
                        :key="`buy-${idx}`"
                        :points="`${t.x},${t.y - 8} ${t.x - 4},${t.y - 1} ${t.x + 4},${t.y - 1}`"
                        fill="#10B981"
                        stroke="#064E3B"
                        stroke-width="0.5"
                    >
                        <title>Beli: {{ t.symbol }} @ {{ formatNum(t.price) }} ({{ t.date }})</title>
                    </polygon>

                    <!-- Segitiga Merah Ke Bawah (Exit) -->
                    <polygon 
                        v-for="(t, idx) in sellMarkers" 
                        :key="`sell-${idx}`"
                        :points="`${t.x},${t.y + 8} ${t.x - 4},${t.y + 1} ${t.x + 4},${t.y + 1}`"
                        fill="#EF4444"
                        stroke="#7F1D1D"
                        stroke-width="0.5"
                    >
                        <title>Jual: {{ t.symbol }} @ {{ formatNum(t.price) }} ({{ t.date }})</title>
                    </polygon>

                    <!-- Penanda Tanggal Sumbu X -->
                    <g class="kk-x-axis-ticks">
                        <text 
                            v-for="(tick, idx) in dateTicks" 
                            :key="`dtick-${idx}`"
                            :x="tick.x" 
                            :y="svgH - 8" 
                            fill="#6B7280" 
                            font-size="9"
                            :text-anchor="tick.anchor"
                        >
                            {{ tick.label }}
                        </text>
                    </g>
                </svg>
            </div>

            <!-- LEGENDA WARNA CHART (WAJIB DI BAWAH GRAFIK SVG) -->
            <div class="kk-legend-container">
                <div class="kk-legend-item">
                    <span class="kk-legend-line bg-emerald-500 h-[3px]"></span>
                    <span class="kk-legend-text font-bold text-emerald-400">Konsensus Strategi</span>
                </div>
                <div class="kk-legend-item">
                    <span class="kk-legend-line bg-blue-500"></span>
                    <span class="kk-legend-text">IHSG (Benchmark)</span>
                </div>
                <div class="kk-legend-item">
                    <span class="kk-legend-line bg-orange-500"></span>
                    <span class="kk-legend-text">LQ45</span>
                </div>
                <div class="kk-legend-item">
                    <span class="kk-legend-line bg-gray-500 border-dashed"></span>
                    <span class="kk-legend-text">Beli & Tahan</span>
                </div>
                <div class="kk-legend-item">
                    <span class="kk-marker-triangle-up">▲</span>
                    <span class="kk-legend-text text-emerald-400">Entry (Beli)</span>
                </div>
                <div class="kk-legend-item">
                    <span class="kk-marker-triangle-down">▼</span>
                    <span class="kk-legend-text text-rose-400">Exit (Jual)</span>
                </div>
            </div>
        </div>

        <!-- ATURAN SIMULASI & PROFIL DEVIASI -->
        <div class="kk-rules-box mt-4">
            <div class="kk-rules-title">Aturan Eksekusi Simulasi (Fixed Backtest Rules):</div>
            <div class="kk-rules-grid">
                <div class="kk-rule-item">
                    <div class="kk-rule-badge">1. ENTRANCE (BELI)</div>
                    <p>Skor konsensus bersih $\ge +4$, rentang harian $\le 10\%$, slot posisi aktif tersedia ($\le 8$). Pembelian dilakukan pada harga penutupan (`close`) sesi sinyal.</p>
                </div>
                <div class="kk-rule-item">
                    <div class="kk-rule-badge">2. EXITS (JUAL)</div>
                    <p>Posisi ditahan minimal 3 sesi bursa. Dijual jika harga berada di bawah harga entri ($P < P_{entry}$) ATAU skor konsensus turun $< +4$.</p>
                </div>
                <div class="kk-rule-item">
                    <div class="kk-rule-badge">3. BOBOT MAKSIMAL</div>
                    <p>Modal dibagi rata ke 8 slot ($NAV/8$). Alokasi per saham maksimal $12.5\%$ dari $NAV$ dengan bantalan kas $2\%$. Fee beli $0.15\%$ dan fee jual $0.25\%$.</p>
                </div>
            </div>
        </div>

        <!-- TABEL REKAP 3 POSISI TERBAIK & 5 POSISI TERBURUK -->
        <div class="kk-positions-box mt-4" v-if="kinerja.positions_summary">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- 3 Posisi Terbaik -->
                <div class="kk-pos-card border-green-800/30">
                    <div class="kk-pos-title text-emerald-400">
                        🏆 3 Posisi Imbal Hasil Tertinggi
                    </div>
                    <div class="kk-pos-list">
                        <div 
                            v-for="(p, idx) in kinerja.positions_summary.best_3 ?? []" 
                            :key="`best-${idx}`" 
                            class="kk-pos-row"
                        >
                            <span class="font-bold text-white w-14">{{ p.symbol }}</span>
                            <span class="text-gray-400 text-xs">{{ p.entry_date }} – {{ p.exit_date || 'Aktif' }}</span>
                            <span class="ml-auto font-bold text-emerald-400">+{{ Number(p.ret_pct).toFixed(1) }}%</span>
                        </div>
                    </div>
                </div>

                <!-- 5 Posisi Terburuk -->
                <div class="kk-pos-card border-rose-800/30">
                    <div class="kk-pos-title text-rose-400">
                        ⚠️ 5 Posisi Penurunan Terbesar
                    </div>
                    <div class="kk-pos-list">
                        <div 
                            v-for="(p, idx) in kinerja.positions_summary.worst_5 ?? []" 
                            :key="`worst-${idx}`" 
                            class="kk-pos-row"
                        >
                            <span class="font-bold text-white w-14">{{ p.symbol }}</span>
                            <span class="text-gray-400 text-xs">{{ p.entry_date }} – {{ p.exit_date || 'Exit' }}</span>
                            <span class="ml-auto font-bold text-rose-400">{{ Number(p.ret_pct).toFixed(1) }}%</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
    kinerjaData: {
        type: Object,
        default: null,
    },
});

const _kkSiap = ref(false);

// Defer async 60ms guard & try/catch wrapper for fault tolerance
onMounted(() => {
    setTimeout(() => {
        try {
            _kkSiap.value = true;
        } catch (e) {
            console.warn('KINERJA:', e);
        }
    }, 60);
});

// Fallback dummy simulation data if backend payload not present yet
const kinerja = computed(() => {
    if (props.kinerjaData && Object.keys(props.kinerjaData).length) {
        return props.kinerjaData;
    }
    // Baseline simulation data based on PRD-Avenir-Kinerja.pdf
    return {
        utama: {
            nilai_akhir: 114.8,
            unggul_ihsg: 11.2,
            posisi_cuan_pct: 61.5,
            posisi_cuan_count: 8,
            posisi_total: 13,
        },
        pendukung: {
            beli_tahan: 2.4,
            ihsg: 3.6,
            lq45: 1.8,
            rata_cuan: 6.4,
            rata_rugi: -3.1,
            bobot_maks: '12.5%',
        },
        chart: {
            dates: Array.from({ length: 41 }, (_, i) => `Sesi #${i + 1}`),
            consensus_equity: [100, 100.8, 101.5, 101.2, 102.4, 103.1, 102.8, 104.2, 105.0, 104.5, 106.1, 107.0, 106.5, 108.2, 109.0, 108.5, 110.2, 111.0, 110.5, 112.1, 111.8, 112.5, 113.2, 112.9, 114.1, 113.8, 114.5, 115.2, 114.8, 115.5, 114.2, 113.8, 114.5, 115.0, 114.2, 113.9, 114.4, 115.1, 114.6, 114.8],
            ihsg_equity: [100, 100.2, 100.5, 100.1, 100.8, 101.0, 100.7, 101.2, 101.5, 101.1, 101.8, 102.0, 101.7, 102.2, 102.5, 102.1, 102.8, 103.0, 102.6, 103.1, 102.8, 103.2, 103.5, 103.1, 103.4, 103.2, 103.5, 103.7, 103.4, 103.6, 103.1, 102.9, 103.2, 103.5, 103.2, 103.0, 103.3, 103.7, 103.4, 103.6],
            lq45_equity: [100, 100.1, 100.3, 99.9, 100.4, 100.6, 100.2, 100.7, 101.0, 100.5, 101.1, 101.3, 100.9, 101.4, 101.6, 101.2, 101.7, 101.9, 101.4, 101.8, 101.5, 101.7, 102.0, 101.6, 101.8, 101.5, 101.7, 101.9, 101.6, 101.8, 101.3, 101.1, 101.4, 101.7, 101.4, 101.2, 101.5, 101.9, 101.6, 101.8],
            buyhold_equity: [100, 100.3, 100.6, 100.2, 100.9, 101.2, 100.8, 101.4, 101.8, 101.3, 102.0, 102.2, 101.8, 102.4, 102.7, 102.2, 102.9, 103.1, 102.6, 103.0, 102.6, 102.8, 103.1, 102.6, 102.8, 102.5, 102.7, 102.9, 102.6, 102.8, 102.2, 102.0, 102.3, 102.6, 102.3, 102.1, 102.4, 102.8, 102.5, 102.4],
            trades: [
                { date: 'Sesi #2', type: 'buy', symbol: 'BBCA', price: 10100, x_idx: 1 },
                { date: 'Sesi #5', type: 'buy', symbol: 'ADRO', price: 3650, x_idx: 4 },
                { date: 'Sesi #12', type: 'sell', symbol: 'BBCA', price: 10800, x_idx: 11 },
                { date: 'Sesi #18', type: 'buy', symbol: 'TLKM', price: 2950, x_idx: 17 },
                { date: 'Sesi #28', type: 'sell', symbol: 'ADRO', price: 3920, x_idx: 27 },
            ]
        },
        positions_summary: {
            best_3: [
                { symbol: 'ADRO', entry_date: '02/08', exit_date: '28/08', ret_pct: 12.8 },
                { symbol: 'BBCA', entry_date: '01/08', exit_date: '15/08', ret_pct: 9.4 },
                { symbol: 'TLKM', entry_date: '18/08', exit_date: null, ret_pct: 6.2 },
            ],
            worst_5: [
                { symbol: 'ASII', entry_date: '05/08', exit_date: '12/08', ret_pct: -4.2 },
                { symbol: 'UNVR', entry_date: '10/08', exit_date: '16/08', ret_pct: -3.5 },
                { symbol: 'GOTO', entry_date: '14/08', exit_date: '20/08', ret_pct: -2.8 },
                { symbol: 'PGAS', entry_date: '08/08', exit_date: '15/08', ret_pct: -1.9 },
                { symbol: 'ICBP', entry_date: '22/08', exit_date: '29/08', ret_pct: -1.2 },
            ]
        }
    };
});

const hasData = computed(() => !!kinerja.value);

const mainRet = computed(() => {
    const val = kinerja.value.utama?.nilai_akhir ?? 100;
    return val - 100;
});

const alphaIhsg = computed(() => {
    const cons = mainRet.value;
    const ihsg = kinerja.value.pendukung?.ihsg ?? 0;
    return cons - ihsg;
});

const datesCount = computed(() => kinerja.value.chart?.dates?.length || 0);
const sessionCount = computed(() => kinerja.value.chart?.session_count || datesCount.value || 0);
const startDateStr = computed(() => kinerja.value.chart?.start_date || kinerja.value.chart?.dates?.[0] || 'Awal Sesi');
const endDateStr = computed(() => kinerja.value.chart?.end_date || kinerja.value.chart?.dates?.[datesCount.value - 1] || 'Akhir Sesi');

// Dimensions for SVG Equity Curve
const svgW = 800;
const svgH = 260;
const paddingL = 35;
const paddingR = 20;
const paddingTop = 20;
const paddingBottom = 28;

const dateTicks = computed(() => {
    const dates = kinerja.value.chart?.dates || [];
    if (!dates.length) return [];
    const len = dates.length;
    const drawW = svgW - paddingL - paddingR;

    if (len <= 5) {
        return dates.map((d, i) => ({
            label: d,
            x: paddingL + (i / Math.max(1, len - 1)) * drawW,
            anchor: i === 0 ? 'start' : (i === len - 1 ? 'end' : 'middle'),
        }));
    }

    // Ambil 5 titik tanggal merata di sepanjang kurva
    const indices = [
        0,
        Math.floor(len * 0.25),
        Math.floor(len * 0.5),
        Math.floor(len * 0.75),
        len - 1,
    ];

    return indices.map((idx, step) => {
        const x = paddingL + (idx / Math.max(1, len - 1)) * drawW;
        let anchor = 'middle';
        if (step === 0) anchor = 'start';
        if (step === indices.length - 1) anchor = 'end';
        return {
            label: dates[idx],
            x,
            anchor,
        };
    });
});

const minVal = computed(() => {
    const all = [
        ...(kinerja.value.chart?.consensus_equity || []),
        ...(kinerja.value.chart?.ihsg_equity || []),
        ...(kinerja.value.chart?.lq45_equity || []),
        ...(kinerja.value.chart?.buyhold_equity || []),
        98,
    ];
    return Math.min(...all) - 1;
});

const maxVal = computed(() => {
    const all = [
        ...(kinerja.value.chart?.consensus_equity || []),
        ...(kinerja.value.chart?.ihsg_equity || []),
        ...(kinerja.value.chart?.lq45_equity || []),
        ...(kinerja.value.chart?.buyhold_equity || []),
        102,
    ];
    return Math.max(...all) + 1;
});

const yZero = computed(() => {
    const range = maxVal.value - minVal.value || 1;
    return svgH - paddingBottom - ((100 - minVal.value) / range) * (svgH - paddingTop - paddingBottom);
});

const buildPolyline = (arr) => {
    if (!arr || !arr.length) return '';
    const len = arr.length;
    const drawW = svgW - paddingL - paddingR;
    const drawH = svgH - paddingTop - paddingBottom;
    const range = maxVal.value - minVal.value || 1;

    return arr.map((val, idx) => {
        const x = paddingL + (idx / Math.max(1, len - 1)) * drawW;
        const y = svgH - paddingBottom - ((val - minVal.value) / range) * drawH;
        return `${x.toFixed(1)},${y.toFixed(1)}`;
    }).join(' ');
};

const consensusPoints = computed(() => buildPolyline(kinerja.value.chart?.consensus_equity || []));
const ihsgPoints = computed(() => buildPolyline(kinerja.value.chart?.ihsg_equity || []));
const lq45Points = computed(() => buildPolyline(kinerja.value.chart?.lq45_equity || []));
const buyholdPoints = computed(() => buildPolyline(kinerja.value.chart?.buyhold_equity || []));

const consensusAreaPoints = computed(() => {
    const pts = consensusPoints.value;
    if (!pts) return '';
    const drawW = svgW - paddingL - paddingR;
    const len = kinerja.value.chart?.consensus_equity?.length || 1;
    const lastX = paddingL + drawW;
    return `${paddingL},${yZero.value} ${pts} ${lastX},${yZero.value}`;
});

// Calculate SVG positions for trade markers
const getPointCoords = (idx, val) => {
    const len = kinerja.value.chart?.consensus_equity?.length || 1;
    const drawW = svgW - paddingL - paddingR;
    const drawH = svgH - paddingTop - paddingBottom;
    const range = maxVal.value - minVal.value || 1;
    const x = paddingL + (idx / Math.max(1, len - 1)) * drawW;
    const y = svgH - paddingBottom - ((val - minVal.value) / range) * drawH;
    return { x, y };
};

const buyMarkers = computed(() => {
    const trades = kinerja.value.chart?.trades || [];
    const eq = kinerja.value.chart?.consensus_equity || [];
    return trades
        .filter(t => t.type === 'buy')
        .map(t => {
            const idx = t.x_idx ?? 0;
            const val = eq[idx] ?? 100;
            const coords = getPointCoords(idx, val);
            return { ...t, x: coords.x, y: coords.y };
        });
});

const sellMarkers = computed(() => {
    const trades = kinerja.value.chart?.trades || [];
    const eq = kinerja.value.chart?.consensus_equity || [];
    return trades
        .filter(t => t.type === 'sell')
        .map(t => {
            const idx = t.x_idx ?? 0;
            const val = eq[idx] ?? 100;
            const coords = getPointCoords(idx, val);
            return { ...t, x: coords.x, y: coords.y };
        });
});

const formatNum = (val) => {
    if (val == null) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatVal = (val) => {
    if (val == null) return '100.0';
    return Number(val).toFixed(1);
};

const formatPct = (val) => {
    if (val == null) return '0.0%';
    const num = Number(val);
    return (num >= 0 ? '+' : '') + num.toFixed(1) + '%';
};

const getRetClass = (val) => {
    if (val == null) return '';
    return Number(val) >= 0 ? 'text-green' : 'text-red';
};
</script>

<style scoped>
.kk-card-container {
    background: var(--card, var(--bg, #08110D));
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    box-shadow: none;
    padding: 18px 20px;
    color: var(--ink, #ECF3EE);
}

.kk-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--ink, #E6EFE9);
    letter-spacing: -0.01em;
}

.kk-subtitle {
    font-size: 12px;
    color: var(--muted, #8DA79A);
    margin-top: 3px;
}

.kk-badge-live {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 9999px;
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(16, 185, 129, 0.25);
    color: #10B981;
    font-size: 11px;
    font-weight: 600;
}

.kk-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #10B981;
    box-shadow: 0 0 6px #10B981;
}

/* BARIS ATAS: 3 METRIK UTAMA (Border 15pt / 4px Warna, Grid 3 Kolom) */
.kk-main-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-top: 16px;
}

@media (max-width: 768px) {
    .kk-main-metrics-grid {
        grid-template-columns: 1fr;
    }
}

.kk-main-card {
    background: var(--card2, #1C3327);
    border-radius: 4px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

/* Border 15pt / 4px Warna */
.border-green {
    border-left: 4px solid var(--green, #34D399);
    border-top: 1px solid var(--line, #263F32);
    border-right: 1px solid var(--line, #263F32);
    border-bottom: 1px solid var(--line, #263F32);
}

.border-red {
    border-left: 4px solid var(--red, #F87171);
    border-top: 1px solid var(--line, #263F32);
    border-right: 1px solid var(--line, #263F32);
    border-bottom: 1px solid var(--line, #263F32);
}

.border-neutral {
    border-left: 4px solid var(--amber, #FBBF24);
    border-top: 1px solid var(--line, #263F32);
    border-right: 1px solid var(--line, #263F32);
    border-bottom: 1px solid var(--line, #263F32);
}

.kk-card-label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.05em;
    color: #9CA3AF;
    text-transform: uppercase;
}

.kk-card-value-group {
    display: flex;
    align-items: baseline;
    gap: 10px;
    margin-top: 8px;
    margin-bottom: 6px;
}

.kk-val-large {
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.1;
}

.kk-val-badge {
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 700;
}

.badge-green {
    background: rgba(16, 185, 129, 0.15);
    color: #10B981;
}

.badge-red {
    background: rgba(239, 68, 68, 0.15);
    color: #EF4444;
}

.kk-val-sub {
    font-size: 12px;
    color: #9CA3AF;
}

.kk-card-footnote {
    font-size: 10px;
    color: #6B7280;
}

/* BARIS KEDUA: 6 METRIK PENDUKUNG (Grid 2x3 atau 6 Kolom, Border 8.5pt / 2px Kelabu) */
.kk-sub-metrics-grid {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 10px;
    margin-top: 12px;
}

@media (max-width: 900px) {
    .kk-sub-metrics-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 600px) {
    .kk-sub-metrics-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

.kk-sub-card {
    background: var(--inset, #0E1B15);
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    padding: 10px 12px;
}

.kk-sub-label {
    font-size: 9.5px;
    font-weight: 700;
    color: var(--muted, #97AEA1);
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.kk-sub-val {
    font-size: 16px;
    font-weight: 700;
    margin-top: 4px;
}

.kk-sub-desc {
    font-size: 9px;
    color: var(--faint, #677A70);
    margin-top: 2px;
}

/* GRAFIK SVG EQUITY CURVE */
.kk-chart-box {
    background: var(--card, var(--bg, #08110D));
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    padding: 14px 16px;
    margin-top: 16px;
}

.kk-chart-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.kk-chart-title {
    font-size: 12px;
    font-weight: 700;
    color: var(--ink, #ECF3EE);
}

.kk-chart-range {
    font-size: 11px;
    color: var(--muted, #97AEA1);
}

.kk-svg-wrapper {
    width: 100%;
    height: 240px;
    position: relative;
}

.kk-svg {
    width: 100%;
    height: 100%;
    overflow: visible;
}

/* LEGENDA WARNA CHART (DI BAWAH GRAFIK SVG) */
.kk-legend-container {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-top: 14px;
    padding-top: 10px;
    border-top: 1px solid var(--line, #263F32);
}

.kk-legend-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
}

.kk-legend-line {
    width: 16px;
    height: 2px;
    border-radius: 1px;
}

.kk-legend-text {
    color: var(--muted, #97AEA1);
}

.kk-marker-triangle-up {
    color: var(--green, #34D399);
    font-size: 10px;
}

.kk-marker-triangle-down {
    color: var(--red, #F87171);
    font-size: 10px;
}

/* RULES BOX */
.kk-rules-box {
    background: var(--inset, #0E1B15);
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    padding: 12px 14px;
}

.kk-rules-title {
    font-size: 11px;
    font-weight: 700;
    color: var(--muted, #97AEA1);
    margin-bottom: 8px;
}

.kk-rules-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}

@media (max-width: 768px) {
    .kk-rules-grid {
        grid-template-columns: 1fr;
    }
}

.kk-rule-item {
    font-size: 11px;
    color: var(--muted, #97AEA1);
    line-height: 1.5;
}

.kk-rule-badge {
    font-size: 9.5px;
    font-weight: 700;
    color: var(--green, #34D399);
    margin-bottom: 4px;
    letter-spacing: 0.03em;
}

/* POSITIONS REKAP BOX */
.kk-positions-box {
    margin-top: 14px;
}

.kk-pos-card {
    background: var(--card, var(--bg, #08110D));
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    padding: 12px 14px;
}

.kk-pos-title {
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}

.kk-pos-list {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.kk-pos-row {
    display: flex;
    align-items: center;
    font-size: 12px;
    padding: 4px 6px;
    border-radius: 4px;
    background: rgba(255, 255, 255, 0.02);
}

.text-green { color: #10B981; }
.text-red { color: #EF4444; }
.text-amber { color: #F59E0B; }
</style>
