<!-- 
  WatchlistScreenerCard.vue
  Komponen Kartu Individu Screener 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div :class="['card', screener.is_warning ? 'warn' : '']">
        <div class="chd">
            <div class="cname">
                {{ screener.name }}
                <span :class="['pill', 'p' + screener.tier]">
                    {{ screener.tier === 1 ? 'Tier 1' : screener.tier === 2 ? 'Tier 2' : 'Tier 3' }}
                </span>
                <span v-if="screener.is_warning" class="pill p3">PERLU KEHATI-HATIAN</span>
            </div>
            <div class="cnt">{{ screener.stocks?.length || 0 }} saham</div>
        </div>

        <div class="rec">
            <b>Rekam jejak 5 hari:</b> <span class="up">68% naik</span> <span class="sep">(vs pasar 51%, +17 poin)</span> · 128 sinyal sejak 2 Jun 2026
        </div>

        <div class="cd">{{ screener.description }}</div>

        <div v-if="screener.rules && screener.rules.length" class="rules">
            <span v-for="(rule, idx) in screener.rules" :key="idx" class="rule">{{ rule }}</span>
        </div>
        <div v-else class="rules">
            <span class="rule">val ≥ 3M</span>
            <span class="rule">chg_1d > 0</span>
            <span class="rule">dist_ma20 > 0</span>
        </div>

        <WatchlistScreenerTable 
            :screener="screener"
            :stocks="screener.stocks" 
            :mode="mode"
            @select-stock="$emit('select-stock', $event)" 
        />
    </div>
</template>

<script setup>
import WatchlistScreenerTable from './WatchlistScreenerTable.vue';

defineProps({
    screener: {
        type: Object,
        required: true,
    },
    mode: {
        type: String,
        default: 'trading',
    },
});

defineEmits(['select-stock']);
</script>

<style scoped>
.card {
    background: #151515;
    border: 1px solid #242424;
    border-radius: 10px;
    padding: 15px 16px;
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.card.warn {
    border-color: rgba(217, 155, 62, 0.26);
}
.chd {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 9px;
}
.cname {
    font-size: 13.5px;
    font-weight: 700;
    letter-spacing: -.005em;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    color: #EAEAE7;
}
.cnt {
    font-size: 11px;
    color: #7C7C76;
    white-space: nowrap;
    padding-top: 2px;
}
.cd {
    font-size: 11.5px;
    line-height: 1.6;
    color: #B6B6B0;
    margin-bottom: 11px;
}
.pill {
    font-size: 8.5px;
    letter-spacing: .1em;
    text-transform: uppercase;
    font-weight: 700;
    padding: 3px 7px;
    border-radius: 4px;
}
.p1 { background: rgba(70, 196, 110, 0.12); color: #46C46E; }
.p2 { background: #1C1C1C; color: #7C7C76; }
.p3 { background: rgba(217, 155, 62, 0.12); color: #D99B3E; }

.rec {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
    font-size: 10.5px;
    color: #7C7C76;
    border-top: 1px solid #242424;
    padding-top: 8px;
    margin-top: 2px;
    margin-bottom: 10px;
}
.rec b { font-weight: 700; color: #B6B6B0; }
.rec .up { color: #46C46E; }
.rec .sep { color: #565651; }

.rules {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 11px;
}
.rule {
    font-family: 'Arimo', Arial, monospace;
    font-size: 10px;
    color: #B6B6B0;
    background: #101010;
    border: 1px solid #242424;
    border-radius: 5px;
    padding: 4px 8px;
}
</style>
