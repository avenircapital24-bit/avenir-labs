<!-- 
  WatchlistConsensus.vue
  Komponen Konsensus Screener 1:1 Avenir-Watchlist-8.html
-->
<template>
    <div class="ccontainer" v-if="hasConsensus">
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

        <!-- Sub-Tabs Konsensus Trading: Kelompok Utama (+4) vs Kelompok Kedua (+3) -->
        <div class="kons-tabs" v-if="mode === 'trading'">
            <button 
                type="button"
                class="kons-tab-btn" 
                :class="{ active: activeKonsTab === 'utama' }" 
                @click="activeKonsTab = 'utama'"
            >
                Kelompok Utama (≥ +4)
                <span class="kons-tab-cnt">{{ active4Stocks.length }}</span>
            </button>
            <button 
                type="button"
                class="kons-tab-btn" 
                :class="{ active: activeKonsTab === 'kedua' }" 
                @click="activeKonsTab = 'kedua'"
            >
                Kelompok Kedua (+3)
                <span class="kons-tab-cnt">{{ active3Stocks.length }}</span>
            </button>
        </div>

        <!-- Banner Pemberitahuan jika tab kosong -->
        <div class="kons-empty-note" v-if="mode === 'trading' && activeKonsTab === 'utama' && !active4Stocks.length">
            <span>Tidak ada emiten dengan skor ≥ +4 pada tanggal ini (kandidat tereliminasi saringan rentang &lt; 10% atau mendapat sinyal peringatan).</span>
            <button type="button" class="kons-empty-switch" @click="activeKonsTab = 'kedua'">
                Lihat Kelompok Kedua (skor +3) →
            </button>
        </div>
        <div class="kons-empty-note" v-else-if="mode === 'trading' && activeKonsTab === 'kedua' && !active3Stocks.length">
            <span>Tidak ada emiten dengan skor +3 pada tanggal ini.</span>
        </div>

        <!-- Saham aktif konsensus -->
        <div class="kwrap" v-if="displayedStocks.length">
            <div
                v-for="st in displayedStocks"
                :key="st.symbol"
                class="kcard"
                :data-t="st.symbol"
                @click="$emit('select-stock', st.symbol)"
            >
                <div class="kt flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <img 
                            v-if="!failedLogos[st.symbol]"
                            :src="getLogoUrl(st)" 
                            :alt="st.symbol" 
                            class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                            @error="onLogoError(st.symbol)"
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
                    <span :class="(st.chg_1d ?? 0) >= 0 ? 'up' : 'dn'">
                        {{ formatPct(st.chg_1d, 2) }}
                    </span>
                </div>
                <div class="kentry">
                    <template v-if="st.entry_pending">
                        Masuk buka sesi berikutnya
                    </template>
                    <template v-else>
                        Masuk {{ st.entry_date }} · hari ke-{{ (st.entry_days || 0) + 1 }}
                        <template v-if="st.entry_ret != null">
                            · <span :class="st.entry_ret >= 0 ? 'up' : 'dn'">{{ formatPct(st.entry_ret, 2) }}</span> {{ st.entry_basis === 'close' ? 'sejak penutupan hari itu' : 'sejak masuk' }}
                        </template>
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
                        <span class="lvpc up">{{ calcPct(st.levels.tp1, st.close) }}</span>
                    </div>
                    <div class="lvrow" v-if="st.levels.tp2">
                        <span class="lk">Target 2</span>
                        <span class="lv up">{{ formatNum(st.levels.tp2) }}</span>
                        <span class="lvpc up">{{ calcPct(st.levels.tp2, st.close) }}</span>
                    </div>
                    <div class="lvrow" v-if="st.levels.batas">
                        <span class="lk">Batas risiko</span>
                        <span class="lv dn">{{ formatNum(st.levels.batas) }}</span>
                        <span class="lvpc dn">{{ calcPct(st.levels.batas, st.close) }}</span>
                    </div>
                    <div class="lvnote" v-if="st.levels.resisten">
                        Resisten 20 hari di {{ formatNum(st.levels.resisten) }}
                    </div>
                </div>

                <div class="kres" v-if="isHistorical && (st.outcome || st.outcome_next != null)">
                    Sesi berikut <span :class="(st.outcome?.next ?? st.outcome_next ?? 0) >= 0 ? 'up' : 'dn'">{{ formatPct(st.outcome?.next ?? st.outcome_next ?? 0, 1) }}</span> &nbsp; · sampai kini <span :class="(st.outcome?.now ?? st.outcome_now ?? 0) >= 0 ? 'up' : 'dn'">{{ formatPct(st.outcome?.now ?? st.outcome_now ?? 0, 1) }}</span>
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
                                v-if="!failedLogos[st.symbol]"
                                :src="getLogoUrl(st)" 
                                :alt="st.symbol" 
                                class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                                @error="onLogoError(st.symbol)"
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
                        <span :class="(st.chg_1d ?? 0) >= 0 ? 'up' : 'dn'">
                            {{ formatPct(st.chg_1d, 2) }}
                        </span>
                    </div>
                    <div class="kentry">
                        Masuk {{ st.entry_date }} · hari ke-{{ (st.entry_days || 0) + 1 }}
                        <template v-if="st.entry_ret != null">
                            · <span class="dn">{{ formatPct(st.entry_ret, 2) }} {{ st.entry_basis === 'close' ? 'sejak penutupan hari masuk' : 'sejak masuk' }}</span>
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
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';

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
        default: () => ({ active: [], active4: [], active3: [], removed: [] }),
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

const activeKonsTab = ref('utama');
const failedLogos = ref({});
const getLogoUrl = (st) => st?.logo_url || (st?.symbol ? `https://assets.stockbit.com/logos/companies/${st.symbol.toUpperCase()}.png` : '');
const onLogoError = (symbol) => {
    if (symbol) failedLogos.value[symbol] = true;
};

const formatNum = (val) => {
    if (val == null) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatPct = (val, decimals = 1) => {
    if (val == null || val === '') return '0.0%';
    const num = typeof val === 'number' ? val : parseFloat(String(val).replace(/[^0-9.-]/g, ''));
    if (isNaN(num)) return '0.0%';
    const sign = num > 0 ? '+' : '';
    return `${sign}${num.toFixed(decimals)}%`;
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
    if (!target || !current) return '0.0%';
    const pct = ((target / current) - 1) * 100;
    const sign = pct > 0 ? '+' : '';
    return `${sign}${pct.toFixed(1)}%`;
};

// Kelompok Utama (>= +4)
const active4Stocks = computed(() => {
    if (props.mode !== 'trading') return [];
    if (props.consensus?.active4 && props.consensus.active4.length > 0) {
        return props.consensus.active4;
    }
    return (props.consensus?.active || []).filter(s => (s.net_score ?? 0) >= 4);
});

// Kelompok Kedua (+3)
const active3Stocks = computed(() => {
    if (props.mode !== 'trading') return [];
    if (props.consensus?.active3 && props.consensus.active3.length > 0) {
        return props.consensus.active3;
    }
    return (props.consensus?.active || []).filter(s => (s.net_score ?? 0) === 3);
});

// Otomatis arahkan tab ke 'kedua' jika kelompok utama kosong tapi kelompok kedua ada isinya
watch(
    [() => props.consensus, () => props.mode],
    () => {
        if (props.mode === 'trading') {
            const has4 = active4Stocks.value.length > 0;
            const has3 = active3Stocks.value.length > 0;
            if (!has4 && has3) {
                activeKonsTab.value = 'kedua';
            } else {
                activeKonsTab.value = 'utama';
            }
        }
    },
    { immediate: true }
);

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

const displayedStocks = computed(() => {
    if (props.mode !== 'trading') {
        return activeStocks.value;
    }
    return activeKonsTab.value === 'utama' ? active4Stocks.value : active3Stocks.value;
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
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--ink, #E6EFE9);
}
.sechd .s {
    font-size: 12px;
    color: var(--muted, #8DA79A);
}
.konsnote {
    font-size: 13px;
    line-height: 1.6;
    color: var(--ink2, #B4C8BC);
    background: var(--inset, #0E1B15);
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    padding: 10px 13px;
    margin-bottom: 12px;
}
.konsnote b { color: var(--ink, #E6EFE9); }

/* Sub-Tabs Konsensus Trading */
.kons-tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 12px;
}
.kons-tab-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--surface-control, var(--bg2, #0D1913));
    border: 1px solid var(--line2, #2B4739);
    color: var(--muted, #97AEA1);
    font-size: 13px;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.15s ease;
}
.kons-tab-btn:hover {
    border-color: var(--line3, #2C4435);
    color: var(--ink, #E6EFE9);
}
.kons-tab-btn.active {
    background: var(--greensoft, rgba(53, 214, 143, 0.12));
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #35D68F);
}
.kons-tab-cnt {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    padding: 1px 6px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.08);
    color: inherit;
}
.kons-tab-btn.active .kons-tab-cnt {
    background: var(--greensoft, rgba(53, 214, 143, 0.2));
    color: var(--green, #35D68F);
}
.kons-empty-note {
    font-size: 13px;
    color: var(--muted, #97AEA1);
    background: rgba(251, 191, 36, 0.08);
    border: 1px solid rgba(251, 191, 36, 0.25);
    border-radius: 4px;
    padding: 10px 14px;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.kons-empty-switch {
    background: transparent;
    border: none;
    color: #D99B3E;
    font-weight: 600;
    font-size: 12px;
    cursor: pointer;
    text-decoration: underline;
    padding: 0;
}
.kons-empty-switch:hover {
    color: #F0B865;
}

.kwrap {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 11px;
    margin-bottom: 6px;
}
.kcard {
    background: var(--card, var(--bg, #08110D));
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    box-shadow: none;
    padding: 12px 13px;
    cursor: pointer;
    transition: border-color 0.15s;
}
.kcard:hover { border-color: var(--line3, #2C4435); }
.kcard.out { opacity: .55; border-style: dashed; cursor: pointer; }

.kt {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.tkr { color: var(--ink, #E6EFE9); font-weight: 700; font-size: 14px; font-family: var(--font-mono); }

.conf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 4px;
    background: var(--surface-control, var(--bg2, #0D1913));
    border: 1px solid var(--line2, #2B4739);
    color: var(--muted, #97AEA1);
    font-size: 11px;
    font-weight: 700;
}
.conf.hi  { background: var(--greensoft, rgba(53, 214, 143, 0.12)); border-color: var(--green2, #2BBF7E); color: var(--green, #35D68F); }
.conf.neg { background: rgba(242, 89, 110, 0.12); border-color: rgba(242, 89, 110, 0.4); color: var(--red, #F2596E); }

.kn {
    font-size: 12px;
    color: var(--faint, #5A7268);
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
.kp .v { font-size: 17px; font-weight: 700; color: var(--ink, #E6EFE9); font-family: var(--font-mono, system-ui); }
.kp span:last-child { font-size: 12px; font-weight: 600; }
.up { color: var(--green, #35D68F); }
.dn { color: var(--red, #F2596E); }

.kentry {
    font-size: 12px;
    color: var(--muted, #8DA79A);
    margin-top: 7px;
    line-height: 1.5;
}

/* Levels Block (v8) */
.lvl {
    margin-top: 9px;
    padding-top: 8px;
    border-top: 1px solid var(--line, #1D2E26);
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
    color: var(--muted, #8DA79A);
    width: 74px;
    flex: none;
}
.lv {
    font-weight: 700;
    color: var(--ink, #E6EFE9);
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
    background: var(--greensoft, rgba(53, 214, 143, 0.12));
    color: var(--green, #35D68F);
}
.lv-mid {
    background: var(--surface-control, #13201B);
    color: var(--muted, #8DA79A);
}
.lv-far {
    background: rgba(233, 180, 76, 0.12);
    color: var(--amber, #E9B44C);
}
.lvnote {
    font-size: 9.5px;
    color: var(--faint, #5A7268);
    margin-top: 3px;
}

.kres {
    font-size: 12px;
    color: var(--muted, #8DA79A);
    margin-top: 8px;
    padding-top: 7px;
    border-top: 1px solid var(--line, #1D2E26);
}

.ks {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 8px;
    line-height: 1.5;
    border-top: 1px solid var(--line, #1D2E26);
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
    background: var(--greensoft, rgba(53, 214, 143, 0.12));
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #35D68F);
}

/* Tier 2 — netral */
.ks-chip.tier-2 {
    background: var(--inset, #0B1310);
    border-color: var(--line2, #24382D);
    color: var(--ink2, #A3BBAE);
}

/* Tier 3 — peringatan */
.ks-chip.tier-3 {
    background: rgba(233, 180, 76, 0.12);
    border-color: rgba(233, 180, 76, 0.32);
    color: var(--amber, #E9B44C);
}

.ks-chip.ks-more {
    background: transparent;
    border-color: var(--line2, #24382D);
    color: var(--muted, #8DA79A);
    font-weight: 600;
    cursor: help;
}

.kout {
    font-size: 11.5px;
    color: var(--muted, #8DA79A);
    margin: 14px 0 9px;
}
.klab {
    font-size: 9px;
    letter-spacing: .12em;
    text-transform: uppercase;
    font-weight: 700;
    color: var(--red, #F2596E);
    background: rgba(242, 89, 110, 0.12);
    padding: 3px 8px;
    border-radius: 4px;
    margin-right: 7px;
}
</style>
