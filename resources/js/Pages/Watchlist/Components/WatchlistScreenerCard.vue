<!-- 
  WatchlistScreenerCard.vue
  Komponen Kartu Individu Screener 1:1 Avenir-Watchlist-6.html
-->
<template>
    <div :class="['card', screener.is_warning ? 'warn' : '']">
        <div class="chd">
            <div class="cname">
                {{ screener.name }}
                <span :class="['pill', badgeCls]">{{ badgeLabel }}</span>
                <span class="mech">{{ screener.mech }}</span>
            </div>
            <div class="cnt">{{ screener.stocks?.length || 0 }} saham</div>
        </div>

        <div class="cd">{{ screener.description }}</div>

        <!-- Rekam jejak dinamis dari data track_record -->
        <div class="rec" v-if="screener.track_record && screener.track_record.n >= 30">
            Rekam jejak 5 hari
            <b>{{ screener.track_record.win5 }}%</b>
            <span class="sep">·</span>
            pasar {{ screener.track_record.market5 }}%
            <span class="sep">·</span>
            <span :class="screener.track_record.excess >= 0 ? 'up' : 'dn'">
                {{ screener.track_record.excess >= 0 ? '+' : '' }}{{ screener.track_record.excess }} poin
            </span>
            <span class="sep">·</span>
            {{ screener.track_record.n.toLocaleString('id-ID') }} sinyal sejak {{ trackFrom }}
        </div>
        <div class="rec" v-else-if="screener.track_record">
            Rekam jejak belum cukup — terus dikumpulkan sejak {{ trackFrom }}
        </div>

        <WatchlistScreenerTable
            :screener="screener"
            :stocks="screener.stocks"
            :mode="mode"
            :is-historical="isHistorical"
            @select-stock="$emit('select-stock', $event)"
        />
    </div>
</template>

<script setup>
import { computed } from 'vue';
import WatchlistScreenerTable from './WatchlistScreenerTable.vue';

const props = defineProps({
    screener: {
        type: Object,
        required: true,
    },
    sectionBadge: {
        type: String,
        default: 'tunggu', // 'menarik' | 'tunggu' | 'hindari'
    },
    mode: {
        type: String,
        default: 'trading',
    },
    trackFrom: {
        type: String,
        default: '17 Jun 2026',
    },
    isHistorical: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['select-stock']);

const BADGE_MAP = {
    menarik: ['p1', 'Menarik'],
    tunggu:  ['p2', 'Pantau'],
    hindari: ['p3', 'Hindari'],
};

const [badgeCls, badgeLabel] = computed(() => {
    return BADGE_MAP[props.sectionBadge] ?? BADGE_MAP.tunggu;
}).value;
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
    gap: 7px;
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

.mech {
    font-size: 9.5px;
    color: #565651;
    letter-spacing: .04em;
    font-weight: 400;
}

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
.rec .dn { color: #E2705C; }
.rec .sep { color: #565651; }
</style>
