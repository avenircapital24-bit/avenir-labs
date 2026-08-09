<!-- 
  Watchlist/Personal.vue
  Personal Watchlist Pengguna (Daftar Saham Favorit Pilihan User)
  --------------------------------------------------------------
  Halaman ini diakses dari link topbar navbar paling kanan ("Watchlist Saya"),
  menampilkan daftar saham yang di-bookmark oleh pengguna terautentikasi.
-->
<template>
    <AppLayout title="Watchlist Saya · Saham Favorit">
        <div class="page-container">
            <div class="wrap">
                <div class="phead">
                    <div>
                        <h1 class="ptitle">Watchlist Saya <span class="star">★</span></h1>
                        <p class="psub">Daftar saham favorit & pantauan pribadi Anda</p>
                    </div>
                </div>

                <div v-if="watchlists && watchlists.length > 0" class="card-grid">
                    <div v-for="item in watchlists" :key="item.id" class="stock-card">
                        <div class="c-header">
                            <div class="c-symbol">{{ item.ticker?.symbol || 'EMITEN' }}</div>
                            <button class="remove-btn" @click="removeWatchlist(item.ticker_id)">✕ Hapus</button>
                        </div>
                        <div class="c-name">{{ item.ticker?.name || '-' }}</div>
                        <div class="c-sector" v-if="item.ticker?.sector">{{ item.ticker.sector }}</div>
                    </div>
                </div>

                <div v-else class="empty-state">
                    <div class="icon">☆</div>
                    <h3>Belum Ada Saham di Watchlist Pribadi Anda</h3>
                    <p>Anda dapat menambahkan saham ke dalam daftar pantauan pribadi dari halaman Avenir Terminal atau Katalog Riset.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';

defineProps({
    watchlists: {
        type: Array,
        default: () => [],
    },
});

const removeWatchlist = (tickerId) => {
    Swal.fire({
        title: 'Hapus dari Watchlist?',
        text: 'Saham ini akan dihapus dari daftar pantauan pribadi Anda.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#E2705C',
        cancelButtonColor: '#2E2E2E',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('watchlist.toggle', tickerId));
        }
    });
};
</script>

<style scoped>
.page-container {
    background: #0A0A0A;
    min-height: 100vh;
    color: #EAEAE7;
}
.wrap {
    padding: 24px 26px 40px;
    max-width: 1200px;
    margin: 0 auto;
}
.phead {
    margin-bottom: 24px;
}
.ptitle {
    font-size: 24px;
    font-weight: 700;
    color: #EAEAE7;
    display: flex;
    align-items: center;
    gap: 10px;
}
.star {
    color: #C9A227;
}
.psub {
    font-size: 13px;
    color: #7C7C76;
    margin-top: 4px;
}
.card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 16px;
}
.stock-card {
    background: #141414;
    border: 1px solid #242424;
    border-radius: 10px;
    padding: 16px;
}
.c-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.c-symbol {
    font-size: 18px;
    font-weight: 800;
    color: #46C46E;
}
.remove-btn {
    background: transparent;
    border: 1px solid #2E2E2E;
    color: #E2705C;
    font-size: 11px;
    border-radius: 4px;
    padding: 3px 8px;
    cursor: pointer;
}
.c-name {
    font-size: 12px;
    color: #B6B6B0;
    margin-top: 6px;
}
.c-sector {
    font-size: 11px;
    color: #7C7C76;
    margin-top: 8px;
}
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: #121212;
    border: 1px dashed #282828;
    border-radius: 12px;
}
.empty-state .icon {
    font-size: 48px;
    color: #383838;
}
.empty-state h3 {
    font-size: 16px;
    font-weight: 700;
    margin-top: 12px;
    color: #EAEAE7;
}
.empty-state p {
    font-size: 12.5px;
    color: #7C7C76;
    max-width: 400px;
    margin: 8px auto 0;
}
</style>
