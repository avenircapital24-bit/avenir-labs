<!-- 
  WatchlistConsensus.vue
  Komponen Konsensus Screener 1:1 Avenir-Watchlist-8.html
-->
<template>
    <div class="ccontainer" v-if="hasConsensus">
        <!-- Kartu Kinerja Konsensus & Simulasi Portofolio (PRD-Avenir-Kinerja.pdf) -->
        <WatchlistConsensusCard 
            v-if="mode === 'trading'" 
            :kinerjaData="kinerjaData" 
        />

        <div class="sechd">
            <h2>{{ mode === 'trading' ? 'Konsensus Screener' : 'Konsensus Fundamental' }}</h2>
            <div class="s">
                {{ mode === 'trading'
                    ? 'skor bersih minimal +3 setelah dikurangi screener peringatan'
                    : 'emiten yang lolos beberapa kriteria sekaligus' }}
            </div>
        </div>


        <div class="konsnote">
            <template v-if="mode === 'trading'">
                Skor bersih adalah jumlah screener yang menandai saham dikurangi jumlah screener peringatan.
                Pada <b>{{ trackDays }} hari bursa</b> yang sudah dinilai, saham berskor <b>+3 atau lebih</b>
                ditutup lebih tinggi dalam tiga hari sebanyak <b>71%</b> dan naik lebih dari 2% sebanyak
                <b>58%</b>, berbanding 51% dan 35% untuk seluruh saham tersaring.
                Saham yang setelah tiga hari bursa masih berada di bawah harga saat masuk dikeluarkan dari daftar.
            </template>
            <template v-else>
                Skor bersih adalah jumlah screener kualitas yang terpenuhi dikurangi jumlah screener peringatan.
                Emiten dengan skor tinggi lolos beberapa mazhab penilaian sekaligus — pertumbuhan, kualitas laba,
                dan harga yang wajar tidak sering berpadu pada satu perusahaan.
            </template>
        </div>

        <!-- Saham aktif konsensus -->
        <div class="kwrap" v-if="activeStocks.length">
            <div
                v-for="st in activeStocks"
                :key="st.symbol"
                class="kcard"
                :data-t="st.symbol"
                @click="$emit('select-stock', st.symbol)"
            >
                <div class="kt flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <img 
                            v-if="st.logo_url && !st.imgError"
                            :src="st.logo_url" 
                            :alt="st.symbol" 
                            class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                            @error="st.imgError = true"
                        />
                        <div v-else class="w-6 h-6 rounded bg-[#26352f] flex items-center justify-center text-[10px] text-[#6dff9d] font-bold shrink-0">
                            {{ st.symbol?.slice(0, 2) }}
                        </div>
                        <span class="tkr">{{ st.symbol }}</span>
                    </div>
                    <span :class="['conf', netScoreClass(st.net_score)]">
                        {{ st.net_score > 0 ? '+' : '' }}{{ st.net_score }}
                    </span>
                </div>
                <div class="kn">{{ st.name }}</div>
                <div class="kp">
                    <span class="v">{{ formatNum(st.close) }}</span>
                    <span :class="st.chg_1d >= 0 ? 'up' : 'dn'">
                        {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d?.toFixed(2) }}%
                    </span>
                </div>
                <div class="kentry">
                    Masuk {{ st.entry_date }} · hari ke-{{ (st.entry_days || 0) + 1 }}
                    <template v-if="st.entry_ret != null">
                        · <span :class="st.entry_ret >= 0 ? 'up' : 'dn'">{{ st.entry_ret >= 0 ? '+' : '' }}{{ st.entry_ret?.toFixed(2) }}%</span> sejak masuk
                    </template>
                    <template v-if="st.warning_count">
                        · <span class="dn">{{ st.warning_count }} peringatan</span>
                    </template>
                </div>

                <!-- Levels Block (v8 Feature: Area Entri, Target 1, Target 2, Batas Risiko) -->
                <div class="lvl" v-if="mode === 'trading' && st.levels">
                    <div class="lvrow">
                        <span class="lk">Area entri</span>
                        <span class="lv">{{ formatNum(st.levels.dari) }} – {{ formatNum(st.levels.sampai) }}</span>
                        <span :class="['lvtag', levelTagClass(st.levels.status)]" :title="levelTagTitle(st.levels.status)">
                            {{ levelTagLabel(st.levels.status) }}
                        </span>
                    </div>
                    <div class="lvrow" v-if="st.levels.tp1">
                        <span class="lk">Target 1</span>
                        <span class="lv up">{{ formatNum(st.levels.tp1) }}</span>
                        <span class="lvpc up">+{{ calcPct(st.levels.tp1, st.close) }}%</span>
                    </div>
                    <div class="lvrow" v-if="st.levels.tp2">
                        <span class="lk">Target 2</span>
                        <span class="lv up">{{ formatNum(st.levels.tp2) }}</span>
                        <span class="lvpc up">+{{ calcPct(st.levels.tp2, st.close) }}%</span>
                    </div>
                    <div class="lvrow" v-if="st.levels.batas">
                        <span class="lk">Batas risiko</span>
                        <span class="lv dn">{{ formatNum(st.levels.batas) }}</span>
                        <span class="lvpc dn">{{ calcPct(st.levels.batas, st.close) }}%</span>
                    </div>
                    <div class="lvnote" v-if="st.levels.resisten">
                        Resisten 20 hari di {{ formatNum(st.levels.resisten) }}
                    </div>
                </div>

                <div class="kres" v-if="isHistorical && (st.outcome || st.outcome_next != null)">
                    Sesi berikut <span :class="(st.outcome?.next ?? st.outcome_next ?? 0) >= 0 ? 'up' : 'dn'">{{ (st.outcome?.next ?? st.outcome_next ?? 0) >= 0 ? '+' : '' }}{{ Number(st.outcome?.next ?? st.outcome_next ?? 0).toFixed(1) }}%</span> &nbsp; · sampai kini <span :class="(st.outcome?.now ?? st.outcome_now ?? 0) >= 0 ? 'up' : 'dn'">{{ (st.outcome?.now ?? st.outcome_now ?? 0) >= 0 ? '+' : '' }}{{ Number(st.outcome?.now ?? st.outcome_now ?? 0).toFixed(1) }}%</span>
                </div>

                <div class="ks" v-if="st.matched_screeners?.length">
                    <span
                        v-for="(name, i) in st.matched_screeners.slice(0, 3)"
                        :key="i"
                        class="ks-chip"
                        :class="getTierClass(name)"
                    >
                        {{ name }}
                    </span>

                    <span
                        v-if="st.matched_screeners.length > 3"
                        class="ks-chip ks-more"
                        :title="'+' + (st.matched_screeners.length - 3) + ' screener lainnya'"
                    >
                        +{{ st.matched_screeners.length - 3 }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Saham yang dikeluarkan dari konsensus -->
        <template v-if="removedStocks.length">
            <div class="kout">
                <span class="klab">Dikeluarkan</span>
                bergerak berlawanan setelah tiga hari bursa
            </div>
            <div class="kwrap">
                <div
                    v-for="st in removedStocks"
                    :key="st.symbol"
                    class="kcard out"
                    @click="$emit('select-stock', st.symbol)"
                >
                    <div class="kt flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <img 
                                v-if="st.logo_url && !st.imgError"
                                :src="st.logo_url" 
                                :alt="st.symbol" 
                                class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                                @error="st.imgError = true"
                            />
                            <div v-else class="w-6 h-6 rounded bg-[#26352f] flex items-center justify-center text-[10px] text-[#6dff9d] font-bold shrink-0">
                                {{ st.symbol?.slice(0, 2) }}
                            </div>
                            <span class="tkr">{{ st.symbol }}</span>
                        </div>
                        <span class="conf">{{ st.net_score > 0 ? '+' : '' }}{{ st.net_score }}</span>
                    </div>
                    <div class="kn">{{ st.name }}</div>
                    <div class="kp">
                        <span class="v">{{ formatNum(st.close) }}</span>
                        <span :class="st.chg_1d >= 0 ? 'up' : 'dn'">
                            {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d?.toFixed(2) }}%
                        </span>
                    </div>
                    <div class="kentry">
                        Masuk {{ st.entry_date }} · hari ke-{{ (st.entry_days || 0) + 1 }}
                        <template v-if="st.entry_ret != null">
                            · <span class="dn">{{ st.entry_ret?.toFixed(2) }}% sejak masuk</span>
                        </template>
                    </div>
                    <div class="ks" v-if="st.matched_screeners?.length">
                        <span
                            v-for="(name, i) in st.matched_screeners.slice(0, 3)"
                            :key="i"
                            class="ks-chip"
                            :class="getTierClass(name)"
                        >
                            {{ name }}
                        </span>

                        <span
                            v-if="st.matched_screeners.length > 3"
                            class="ks-chip ks-more"
                            :title="'+' + (st.matched_screeners.length - 3) + ' screener lainnya'"
                        >
                            +{{ st.matched_screeners.length - 3 }}
                        </span>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import WatchlistConsensusCard from './WatchlistConsensusCard.vue';

// Mapping nama screener → tier (1=kuat, 2=netral, 3=peringatan)
// Tier kuat (hijau kalau bukan warning)
const SCREENER_TIER = {
  'Quiet Volume Strong Close':        1,
  'Wide Range Quiet Frequency':       1,
  'Calm Day Near High':               1,
  'Resistance Breakout on Volume':    1,
  'Volatile Resistance Breakout':     1,
  'Bid Pressure + Foreign Inflow':    1,
  'Frequency Dry Up on Weakness':     1,
  'Compounding Earnings Growth':      1,
  'Cash-Backed High Return':          1,
  'Mid Cap Growth at Fair Value':     1,
  'Volume Build-Up with Bid Support': 2,
  'Far Above MA20':                   2,
  'Defensive Value Screen':           2,
  'Durable Return on Equity':         2,
  'Cheap High Return on Capital':     2,
  'Growth at Reasonable Price':       2,
};

// Screener peringatan (sama dengan is_warning di backend)
const SCREENER_WARN = {
  'Overextended Spike':    true,
  'Oversold Below MA20':   true,
  'Earnings Without Cash': true,
  'Heavy Balance Sheet':   true,
  'Shrinking Earnings':    true,
};

// Logika SAMA PERSIS dengan modal:
//  - warning            → kuning (tier-3)
//  - tier 1 non-warning → hijau  (tier-1)
//  - sisanya            → netral (tier-2)
const getTierClass = (name) => {
  if (SCREENER_WARN[name]) return 'tier-3';
  const t = SCREENER_TIER[name] ?? 2;
  return t === 1 ? 'tier-1' : 'tier-2';
};

const props = defineProps({
    mode: {
        type: String,
        default: 'trading',
    },
    consensus: {
        type: Object,
        default: () => ({ active: [], removed: [] }),
    },
    kinerjaData: {
        type: Object,
        default: null,
    },
    sections: {
        type: Array,
        default: () => [],
    },
    trackDays: {
        type: Number,
        default: 41,
    },
    isHistorical: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['select-stock']);

const formatNum = (val) => {
    if (val == null) return '0';
    return Number(val).toLocaleString('id-ID');
};

const netScoreClass = (score) => {
    if (score >= 3) return 'hi';
    if (score < 0) return 'neg';
    return '';
};

const levelTagClass = (status) => {
    if (status === 'ideal') return 'lv-ok';
    if (status === 'melar') return 'lv-far';
    return 'lv-mid';
};

const levelTagLabel = (status) => {
    if (status === 'ideal') return 'area ideal';
    if (status === 'melar') return 'sudah melar';
    return 'masih wajar';
};

const levelTagTitle = (status) => {
    if (status === 'ideal') return 'harga masih menempel di rata-rata 5 hari';
    if (status === 'melar') return 'lebih dari 7% di atas MA5 — pada pengujian, masuk di kondisi ini berakhir impas';
    return 'jarak ke rata-rata 5 hari belum ekstrem';
};

const calcPct = (target, current) => {
    if (!target || !current) return '0.0';
    const pct = ((target / current) - 1) * 100;
    return (pct >= 0 ? '+' : '') + pct.toFixed(1);
};

// Trading: pakai consensus prop dari root data
const activeStocks = computed(() => {
    if (props.mode === 'trading') {
        return props.consensus?.active || [];
    }
    // Investing: build dari sections (skor bersih ≥ 2)
    const map = new Map();
    props.sections.forEach(sec => {
        sec.screeners?.forEach(sc => {
            sc.stocks?.forEach(st => {
                if (!map.has(st.symbol)) map.set(st.symbol, { ...st });
            });
        });
    });
    return Array.from(map.values())
        .filter(st => (st.net_score || 0) >= 2)
        .sort((a, b) => (b.net_score || 0) - (a.net_score || 0))
        .slice(0, 12);
});

const removedStocks = computed(() => {
    if (props.mode !== 'trading') return [];
    return props.consensus?.removed || [];
});

const hasConsensus = computed(() =>
    activeStocks.value.length > 0 || removedStocks.value.length > 0
);
</script>

<style scoped>
.sechd {
    display: flex;
    align-items: baseline;
    gap: 12px;
    margin: 26px 0 12px;
    flex-wrap: wrap;
}
.sechd h2 {
    font-size: 24px;
    font-weight: 700;
    letter-spacing: 0;
    color: #EAEAE7;
}
.sechd .s {
    font-size: 12px;
    color: #7C7C76;
}
.konsnote {
    font-size: 14px;
    line-height: 1.6;
    color: #B6B6B0;
    background: #101010;
    border: 1px solid #242424;
    border-radius: 8px;
    padding: 10px 13px;
    margin-bottom: 12px;
}
.konsnote b { color: #EAEAE7; }

.kwrap {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 11px;
    margin-bottom: 6px;
}
.kcard {
    background: #151515;
    border: 1px solid #242424;
    border-radius: 9px;
    padding: 12px 13px;
    cursor: pointer;
    transition: border-color 0.15s;
}
.kcard:hover { border-color: #383838; }
.kcard.out { opacity: .55; border-style: dashed; cursor: pointer; }

.kt {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.tkr { color: #EAEAE7; font-weight: 700; font-size: 14px; font-family: var(--font-mono); }

.conf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 5px;
    background: #1C1C1C;
    border: 1px solid #2E2E2E;
    color: #7C7C76;
    font-size: 11px;
    font-weight: 700;
}
.conf.hi  { background: rgba(70, 196, 110, 0.12); border-color: #2E9E55; color: #46C46E; }
.conf.neg { background: rgba(226, 112, 92, 0.12); border-color: rgba(226,112,92,.4); color: #E2705C; }

.kn {
    font-size: 12px;
    color: #565651;
    margin-top: 3px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kp {
    display: flex;
    align-items: baseline;
    gap: 9px;
    margin-top: 8px;
}
.kp .v { font-size: 17px; font-weight: 700; color: #EAEAE7; font-family: var(--font-mono, 'IBM Plex Mono', monospace); }
.kp span:last-child { font-size: 12px; font-weight: 600; }
.up { color: #46C46E; }
.dn { color: #E2705C; }

.kentry {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 7px;
    line-height: 1.5;
}

/* Levels Block (v8) */
.lvl {
    margin-top: 9px;
    padding-top: 8px;
    border-top: 1px solid #242424;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.lvrow {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 14px;
}
.lk {
    color: #7C7C76;
    width: 74px;
    flex: none;
}
.lv {
    font-weight: 700;
    color: #EAEAE7;
}
.lvpc {
    font-size: 9.5px;
    margin-left: auto;
}
.lvtag {
    font-size: 8.5px;
    letter-spacing: .06em;
    text-transform: uppercase;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    margin-left: auto;
    cursor: help;
}
.lv-ok {
    background: rgba(70, 196, 110, 0.12);
    color: #46C46E;
}
.lv-mid {
    background: #1C1C1C;
    color: #7C7C76;
}
.lv-far {
    background: rgba(217, 155, 62, 0.12);
    color: #D99B3E;
}
.lvnote {
    font-size: 9.5px;
    color: #565651;
    margin-top: 3px;
}

.kres {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 8px;
    padding-top: 7px;
    border-top: 1px solid #242424;
}

.ks {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 8px;
    line-height: 1.5;
    border-top: 1px solid #242424;
    padding-top: 7px;
}

.ks-chip {
    display: inline-flex;
    align-items: center;
    padding: 2px 7px;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.4;
    border-radius: 4px;
    border: 1px solid transparent;
    white-space: nowrap;
}

/* Tier 1 — peluang kuat */
.ks-chip.tier-1 {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}

/* Tier 2 — netral */
.ks-chip.tier-2 {
    background: #101010;
    border-color: #2E2E2E;
    color: #B6B6B0;
}

/* Tier 3 — peringatan */
.ks-chip.tier-3 {
    background: rgba(217, 155, 62, 0.12);
    border-color: rgba(217, 155, 62, 0.32);
    color: #D99B3E;
}

.kout {
    font-size: 11.5px;
    color: #7C7C76;
    margin: 14px 0 9px;
}
.klab {
    font-size: 9px;
    letter-spacing: .12em;
    text-transform: uppercase;
    font-weight: 700;
    color: #E2705C;
    background: rgba(226, 112, 92, 0.12);
    padding: 3px 8px;
    border-radius: 4px;
    margin-right: 7px;
}
</style>
