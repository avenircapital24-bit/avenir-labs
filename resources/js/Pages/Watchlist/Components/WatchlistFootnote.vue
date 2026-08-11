<!-- 
  WatchlistFootnote.vue
  Komponen Legal Disclaimer & Footnote 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="foot">
        <div class="fr">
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
});

const currentYear = new Date().getFullYear();
</script>

<style scoped>
.foot {
    padding: 20px 26px 34px;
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
    max-width: 1360px;
    margin: 0 auto;
}
.foot .fl {
    max-width: 820px;
}
</style>
