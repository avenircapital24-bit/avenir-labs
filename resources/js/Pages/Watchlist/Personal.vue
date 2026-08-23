<script setup>
import { computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    watchlists: {
        type: Array,
        default: () => [],
    },
});

const watchlistCount = computed(() => props.watchlists?.length || 0);

const removeWatchlist = (tickerId) => {
    Swal.fire({
        title: 'Hapus dari Watchlist?',
        text: 'Saham ini akan dihapus dari daftar pantauan pribadi Anda.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#1e293b',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        background: '#121614',
        color: '#f8fafc',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('watchlist.toggle', tickerId));
        }
    });
};
</script>

<template>
    <AppLayout title="Watchlist Saya · Saham Favorit">
        <div class="min-h-screen bg-[#090b0a] text-slate-100 px-6 md:px-10 py-8 transition-all duration-300">
            <div class="max-w-7xl mx-auto space-y-8">
                
                <!-- Page Title Header -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-emerald-950/20">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl md:text-3xl font-black text-white tracking-tight flex items-center gap-2">
                                Watchlist Saya
                                <span class="text-amber-400 text-2xl">★</span>
                            </h1>
                            <span class="px-2.5 py-1 text-xs font-bold bg-emerald-500/10 text-emerald-400 rounded-full border border-emerald-500/20">
                                {{ watchlistCount }} Saham
                            </span>
                        </div>
                        <p class="text-xs md:text-sm text-slate-400 mt-1">
                            Daftar saham favorit & pantauan pribadi Anda yang disimpan dari Avenir Terminal dan Katalog Riset.
                        </p>
                    </div>

                    <!-- Header Quick Actions -->
                    <div class="flex items-center gap-3">
                        <Link 
                            href="/desk-brief/terminal" 
                            class="px-4 py-2.5 bg-gradient-to-r from-emerald-600 to-emerald-500 text-slate-950 font-bold text-xs rounded-xl shadow-lg shadow-emerald-500/20 hover:from-emerald-500 hover:to-emerald-400 transition-all flex items-center gap-2"
                        >
                            💻 Avenir Terminal
                        </Link>
                        <Link 
                            href="/katalog" 
                            class="px-4 py-2.5 bg-slate-900 text-slate-200 border border-slate-800 font-semibold text-xs rounded-xl hover:border-slate-700 hover:text-white transition-colors flex items-center gap-2"
                        >
                            📑 Katalog Riset
                        </Link>
                    </div>
                </div>

                <!-- Watchlist Items Card Grid -->
                <div v-if="watchlists && watchlists.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                    <div 
                        v-for="item in watchlists" 
                        :key="item.id" 
                        class="bg-[#121614] border border-emerald-950/30 hover:border-emerald-500/40 rounded-2xl p-5 transition-all shadow-xl hover:shadow-2xl hover:shadow-emerald-950/30 flex flex-col justify-between space-y-4 group"
                    >
                        <div>
                            <div class="flex items-center justify-between">
                                <div class="px-3 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-lg font-black text-lg tracking-wider group-hover:scale-105 transition-transform">
                                    {{ item.ticker?.symbol || 'EMITEN' }}
                                </div>
                                <button 
                                    @click="removeWatchlist(item.ticker_id)"
                                    class="p-1.5 text-slate-500 hover:text-rose-400 hover:bg-rose-500/10 rounded-lg transition-colors text-xs font-semibold flex items-center gap-1"
                                    title="Hapus dari Watchlist"
                                >
                                    <span>✕</span> Hapus
                                </button>
                            </div>
                            <h3 class="text-sm font-bold text-slate-200 mt-3 truncate">{{ item.ticker?.name || '—' }}</h3>
                            <p v-if="item.ticker?.sector" class="text-xs text-slate-400 mt-1 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                {{ item.ticker.sector }}
                            </p>
                        </div>

                        <!-- Card Action Footer -->
                        <div class="pt-3 border-t border-white/5 flex items-center justify-between">
                            <Link 
                                :href="`/desk-brief/terminal`"
                                class="text-xs font-bold text-emerald-400 hover:text-emerald-300 flex items-center gap-1 group-hover:translate-x-1 transition-transform"
                            >
                                Analisis Terminal &rarr;
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Empty State Card -->
                <div v-else class="bg-[#121614] border border-emerald-950/30 rounded-3xl p-12 text-center max-w-2xl mx-auto shadow-2xl space-y-5">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 font-bold flex items-center justify-center text-3xl mx-auto">
                        ☆
                    </div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-bold text-slate-100">Belum Ada Saham di Watchlist Pribadi Anda</h3>
                        <p class="text-xs md:text-sm text-slate-400 max-w-md mx-auto leading-relaxed">
                            Anda belum menambahkan saham favorit. Jelajahi emiten di <b>Avenir Terminal</b> atau <b>Katalog Riset</b> untuk menyimpannya ke daftar pantauan ini.
                        </p>
                    </div>
                    <div class="pt-4 flex flex-wrap items-center justify-center gap-3">
                        <Link 
                            href="/desk-brief/terminal" 
                            class="px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-emerald-500 text-slate-950 font-bold text-xs rounded-xl shadow-lg shadow-emerald-500/20 hover:from-emerald-500 hover:to-emerald-400 transition-all"
                        >
                            💻 Jelajahi Avenir Terminal
                        </Link>
                        <Link 
                            href="/katalog" 
                            class="px-5 py-2.5 bg-slate-900 border border-slate-800 text-slate-300 font-semibold text-xs rounded-xl hover:border-slate-700 hover:text-white transition-colors"
                        >
                            📑 Lihat Katalog Riset
                        </Link>
                    </div>
                </div>

            </div>
        </div>
    </AppLayout>
</template>
