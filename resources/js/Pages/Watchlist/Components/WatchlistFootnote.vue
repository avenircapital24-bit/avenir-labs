<!-- 
  WatchlistFootnote.vue
  Komponen Disclaimer & Legal Footnote
  -----------------------------------
  Menampilkan catatan batasan penggunaan data dan pernyataan legal disclaimer
  sesuai dengan PRD Avenir Watchlist Bagian 11.
-->
<template>
    <div class="foot">
        <div class="fr">
            <div class="fl">
                <b>Pernyataan Batasan & Legal Disclaimer:</b> Daftar ini adalah alat penyaringan teknikal & fundamental otomatis (screener), bukan rekomendasi beli atau jual. Kinerja masa lalu tidak menjamin hasil di masa mendatang. Data dihitung berdasarkan harga penutupan harian (EOD) tanpa memperhitungkan biaya komisi transaksi & slippage.
            </div>
            <div class="copy">© {{ currentYear }} Avenir Research</div>
        </div>
    </div>
</template>

<script setup>
const currentYear = new Date().getFullYear();
</script>

<style scoped>
.foot {
    margin-top: 40px;
    padding: 20px 26px;
    border-top: 1px solid #242424;
    background: #0C0C0C;
}
.fr {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    font-size: 11.5px;
    color: #7C7C76;
    max-width: 1560px;
    margin: 0 auto;
}
.fl {
    flex: 1;
    min-width: 280px;
    line-height: 1.5;
}
.fl b {
    color: #B6B6B0;
}
.copy {
    color: #565651;
    white-space: nowrap;
}
</style>
