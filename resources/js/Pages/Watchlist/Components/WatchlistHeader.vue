<!-- 
  WatchlistHeader.vue
  Komponen Header Watchlist 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="phead">
        <div>
            <div class="ptitle">Watchlist <span class="star">☆</span></div>
            <div class="psub">Avenir Research · Screener Harian Bursa Efek Indonesia</div>
        </div>
        <div class="pright">
            <div class="lastupd">
                Penutupan <b>{{ formatDate(tradeDate) }}</b> untuk sesi <b>{{ formatNextSession(nextSession) }}</b>
            </div>
            <div class="pbtns">
                <button class="btn green" @click="$emit('share')">⤴ Bagikan</button>
                <button class="btn" @click="$emit('print')">⎙ Cetak / PDF</button>
            </div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    tradeDate: {
        type: String,
        default: '',
    },
    nextSession: {
        type: String,
        default: '',
    },
});

defineEmits(['share', 'print']);

const formatDate = (dateStr) => {
    if (!dateStr) return '7 Agu 2026';
    try {
        if (typeof dateStr === 'string' && dateStr.includes('-')) {
            const parts = dateStr.split('-');
            if (parts.length === 3) {
                const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
                return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
            }
        }
        const d = new Date(dateStr);
        return isNaN(d.getTime()) ? dateStr : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};

const formatNextSession = (dateStr) => {
    if (!dateStr) return 'Senin 10 Agu 2026';
    try {
        if (typeof dateStr === 'string' && dateStr.includes('-')) {
            const parts = dateStr.split('-');
            if (parts.length === 3) {
                const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
                return d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });
            }
        }
        const d = new Date(dateStr);
        return isNaN(d.getTime()) ? dateStr : d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};
</script>

<style scoped>
.phead {
    padding: 20px 26px 16px;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    border-bottom: 1px solid #242424;
    gap: 20px;
    flex-wrap: wrap;
    background: #0A0A0A;
}
.ptitle {
    font-size: 26px;
    font-weight: 700;
    letter-spacing: -.01em;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #EAEAE7;
}
.star {
    color: #C9A227;
    font-size: 18px;
}
.psub {
    font-size: 12.5px;
    color: #7C7C76;
    margin-top: 6px;
}
.pright {
    text-align: right;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
}
.lastupd {
    font-size: 11.5px;
    color: #7C7C76;
}
.lastupd b {
    color: #B6B6B0;
}
.pbtns {
    display: flex;
    gap: 9px;
}
.btn {
    font-size: 12px;
    font-weight: 600;
    border-radius: 7px;
    padding: 8px 13px;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    cursor: pointer;
    border: 1px solid #2E2E2E;
    background: #161616;
    color: #B6B6B0;
    transition: border-color 0.2s;
}
.btn.green {
    background: transparent;
    border-color: #2E9E55;
    color: #46C46E;
}
.btn:hover {
    border-color: #383838;
}
</style>
