<!-- 
  WatchlistHeader.vue
  Komponen Header Watchlist 1:1 Avenir-Watchlist-8.html
-->
<template>
    <div class="phead">
        <div>
            <div class="ptitle">Technical Labs <span class="star">☆</span></div>
            <div class="psub">Avenir Research · Screener Harian Bursa Efek Indonesia</div>
        </div>
        <div class="pright">
            <div class="lastupd">
                <span class="updlab">Penutupan</span>
                <select 
                    v-if="daysList && daysList.length" 
                    class="dsel" 
                    :value="selectedDate" 
                    :disabled="loading"
                    aria-label="Tanggal penutupan Watchlist"
                    @change="$emit('change-date', $event.target.value)"
                >
                    <option 
                        v-for="(d, idx) in daysList" 
                        :key="d" 
                        :value="d"
                    >
                        {{ formatOptionDate(d) }}{{ idx === 0 ? ' · terbaru' : '' }}
                    </option>
                </select>
                <b v-else>{{ formatDate(tradeDate) }}</b>
                <span v-if="nextSession && !loading" class="updlab"> · untuk sesi <b>{{ formatNextSession(nextSession) }}</b></span>
            </div>
            <!-- <div class="pbtns">
                <button class="btn green" @click="$emit('share')">⤴ Bagikan</button>
                <button class="btn" @click="$emit('print')">⎙ Cetak / PDF</button>
            </div> -->
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    tradeDate: {
        type: String,
        default: '',
    },
    nextSession: {
        type: String,
        default: '',
    },
    days: {
        type: Array,
        default: () => [],
    },
    selectedDate: {
        type: String,
        default: '',
    },
    loading: Boolean,
});

defineEmits(['share', 'print', 'change-date']);

const daysList = computed(() => {
    if (!props.days || !props.days.length) return [];
    const days = [...props.days].reverse();
    if (props.selectedDate && !days.includes(props.selectedDate)) days.push(props.selectedDate);
    return days;
});

const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

const formatOptionDate = (dateStr) => {
    if (!dateStr) return '';
    try {
        const parts = dateStr.split('-');
        if (parts.length === 3) {
            const dt = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
            const dayName = HARI[dt.getDay()];
            const fmt = dt.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
            return `${dayName} ${fmt}`;
        }
        return dateStr;
    } catch (e) {
        return dateStr;
    }
};

const formatDate = (dateStr) => {
    if (!dateStr) return 'Tidak tersedia';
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
    if (!dateStr) return 'Tidak tersedia';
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
    margin: 0 auto;
    padding: 18px 16px;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    border-bottom: 1px solid var(--line, #263F32);
    gap: 20px;
    flex-wrap: wrap;
    background: var(--bg, #08110D);
}
.ptitle {
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -0.02em;
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--ink, #E6EFE9);
}
.star {
    color: var(--faint, #5A7268);
    font-size: 16px;
}
.psub {
    font-size: 11px;
    color: var(--ink2, #A3BBAE);
    margin-top: 4px;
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
    color: var(--muted, #8DA79A);
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.lastupd b {
    color: var(--ink2, #A3BBAE);
}
.updlab {
    color: var(--muted, #8DA79A);
}
.dsel {
    background: var(--surface-control, var(--bg2, #0D1913));
    border: 1px solid var(--line2, #2B4739);
    color: var(--green, #34D399);
    font-size: 12px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 4px;
    cursor: pointer;
    outline: none;
    transition: border-color 0.15s;
}
.dsel:hover, .dsel:focus {
    border-color: var(--green2, #2BBF7E);
}
.dsel option {
    background: var(--surface-control, #13201B);
    color: var(--ink, #E6EFE9);
}
.pbtns {
    display: flex;
    gap: 9px;
}
.btn {
    font-size: 12px;
    font-weight: 600;
    border-radius: 4px;
    padding: 8px 13px;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    cursor: pointer;
    border: 1px solid var(--line2, #2B4739);
    background: var(--surface-control, var(--bg2, #0D1913));
    color: var(--ink2, #B4C8BC);
    transition: border-color 0.2s;
}
.btn.green {
    background: transparent;
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #35D68F);
}
.btn:hover {
    border-color: var(--line3, #2C4435);
}
@media screen and (max-width: 859px) {
    .phead {
        padding: 10px 12px;
        flex-direction: column;
        gap: 10px;
    }
    .pright {
        text-align: left;
        align-items: flex-start;
    }
}
</style>
