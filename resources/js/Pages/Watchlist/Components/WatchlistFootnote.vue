<!-- 
  WatchlistFootnote.vue
  Komponen Legal Disclaimer & Footnote 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="foot">
        <div class="fr" :style="{ maxWidth: maxWidth || '1360px' }">
            <div class="fl">
                <b>Sumber data.</b> Ringkasan Saham Bursa Efek Indonesia, penutupan {{ tradeDate || '7 Agu 2026' }}. Perhitungan memakai harga, volume, frekuensi, antrean bid dan offer, arus beli-jual investor asing, serta jumlah saham tercatat.<br>
                <b>Catatan.</b> {{ note || 'Watchlist ini menyaring saham berdasarkan kondisi teknikal pada penutupan terakhir dan disusun untuk mempersempit daftar pantauan, bukan sebagai rekomendasi beli atau jual. Kinerja masa lalu tidak menjamin hasil di masa mendatang. Keputusan investasi sepenuhnya berada pada masing-masing pemodal.' }}
            </div>
            <div>© {{ currentYear }} Avenir Research</div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    tradeDate: {
        type: String,
        default: '',
    },
    note: {
        type: String,
        default: '',
    },
    maxWidth: {
        type: String,
        default: '1360px',
    },
});

const currentYear = new Date().getFullYear();
</script>

<style scoped>
.foot {
    padding: 20px 20px 34px;
    border-top: 1px solid #242424;
    margin-top: 26px;
    color: #565651;
    font-size: 11px;
    line-height: 1.7;
    background: #0A0A0A;
}
.foot b {
    color: #7C7C76;
}
.foot .fr {
    display: flex;
    justify-content: space-between;
    gap: 24px;
    flex-wrap: wrap;
    margin: 0 auto;
    padding: 0 20px;
}
.foot .fl {
    max-width: 820px;
}
</style>
