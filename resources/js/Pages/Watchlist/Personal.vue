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
    bare: { type: Boolean, default: false },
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
        background: document.documentElement.dataset.theme === 'light' ? '#FFFFFF' : '#1C3327',
        color: document.documentElement.dataset.theme === 'light' ? '#101914' : '#ECF3EE',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('watchlist.toggle', tickerId));
        }
    });
};
</script>

<template>
    <AppLayout v-if="!bare" title="Watchlist Saya · Saham Favorit">
        <div class="personal-watchlist-page min-h-screen bg-brand-bg text-brand-ink px-6 md:px-10 py-8 transition-all duration-300">
            <div class="max-w-7xl mx-auto space-y-8">
                
                <!-- Page Title Header -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-brand-border">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl md:text-3xl font-black text-brand-ink tracking-tight flex items-center gap-2">
                                Watchlist Saya
                                <span class="text-amber-400 text-2xl">★</span>
                            </h1>
                            <span class="px-2.5 py-1 text-xs font-bold bg-brand-soft text-brand-accent rounded-[4px] border border-brand-border">
                                {{ watchlistCount }} Saham
                            </span>
                        </div>
                        <p class="text-xs md:text-sm text-brand-muted mt-1">
                            Daftar saham favorit & pantauan pribadi Anda yang disimpan dari Avenir Terminal dan Katalog Riset.
                        </p>
                    </div>

                    <!-- Header Quick Actions -->
                    <div class="flex items-center gap-3">
                        <Link 
                            href="/desk-brief/terminal" 
                            class="px-4 py-2.5 bg-brand-primary text-brand-primary-ink font-bold text-xs rounded-[4px] hover:bg-brand-primary-hover transition-colors flex items-center gap-2"
                        >
                            💻 Avenir Terminal
                        </Link>
                        <Link 
                            href="/katalog" 
                            class="px-4 py-2.5 bg-brand-surface text-brand-ink border border-brand-border font-semibold text-xs rounded-[4px] hover:border-brand-accent transition-colors flex items-center gap-2"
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
                        class="bg-brand-surface border border-brand-border hover:border-brand-accent rounded-[4px] p-5 transition-colors shadow-none flex flex-col justify-between space-y-4 group"
                    >
                        <div>
                            <div class="flex items-center justify-between">
                                <div class="px-3 py-1 bg-brand-soft text-brand-accent border border-brand-border rounded-[4px] font-black text-lg tracking-wider">
                                    {{ item.ticker?.symbol || 'EMITEN' }}
                                </div>
                                <button 
                                    @click="removeWatchlist(item.ticker_id)"
                                    class="p-1.5 text-brand-muted hover:text-status-down rounded-[4px] transition-colors text-xs font-semibold flex items-center gap-1"
                                    title="Hapus dari Watchlist"
                                >
                                    <span>✕</span> Hapus
                                </button>
                            </div>
                            <h3 class="text-sm font-bold text-brand-ink mt-3 truncate">{{ item.ticker?.name || '—' }}</h3>
                            <p v-if="item.ticker?.sector" class="text-xs text-brand-muted mt-1 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-brand-accent"></span>
                                {{ item.ticker.sector }}
                            </p>
                        </div>

                        <!-- Card Action Footer -->
                        <div class="pt-3 border-t border-brand-border flex items-center justify-between">
                            <Link 
                                :href="`/desk-brief/terminal`"
                                class="text-xs font-bold text-brand-link hover:text-brand-link-hover flex items-center gap-1 group-hover:translate-x-1 transition-transform"
                            >
                                Analisis Terminal &rarr;
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Empty State Card -->
                <div v-else class="bg-brand-surface border border-brand-border rounded-[4px] p-12 text-center max-w-2xl mx-auto shadow-none space-y-5">
                    <div class="w-16 h-16 rounded-[4px] bg-brand-soft border border-brand-border text-brand-accent font-bold flex items-center justify-center text-3xl mx-auto">
                        ☆
                    </div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-bold text-brand-ink">Belum Ada Saham di Watchlist Pribadi Anda</h3>
                        <p class="text-xs md:text-sm text-brand-muted max-w-md mx-auto leading-relaxed">
                            Anda belum menambahkan saham favorit. Jelajahi emiten di <b>Avenir Terminal</b> atau <b>Katalog Riset</b> untuk menyimpannya ke daftar pantauan ini.
                        </p>
                    </div>
                    <div class="pt-4 flex flex-wrap items-center justify-center gap-3">
                        <Link 
                            href="/desk-brief/terminal" 
                            class="px-5 py-2.5 bg-brand-primary text-brand-primary-ink font-bold text-xs rounded-[4px] hover:bg-brand-primary-hover transition-colors"
                        >
                            💻 Jelajahi Avenir Terminal
                        </Link>
                        <Link 
                            href="/katalog" 
                            class="px-5 py-2.5 bg-brand-surface border border-brand-border text-brand-ink font-semibold text-xs rounded-[4px] hover:border-brand-accent transition-colors"
                        >
                            📑 Lihat Katalog Riset
                        </Link>
                    </div>
                </div>

            </div>
        </div>
    </AppLayout>
    <div v-else class="personal-watchlist-page min-h-screen bg-brand-bg text-brand-ink px-6 md:px-10 py-8 transition-all duration-300">
        <div class="max-w-7xl mx-auto space-y-8">
            
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-brand-border">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl md:text-3xl font-black text-brand-ink tracking-tight flex items-center gap-2">
                            Watchlist Saya
                            <span class="text-amber-400 text-2xl">★</span>
                        </h1>
                        <span class="px-2.5 py-1 text-xs font-bold bg-brand-soft text-brand-accent rounded-[4px] border border-brand-border">
                            {{ watchlistCount }} Saham
                        </span>
                    </div>
                    <p class="text-xs text-brand-muted mt-1.5">Saham favorit yang Anda pantau</p>
                </div>
            </div>

            <div v-if="watchlistCount === 0" class="flex flex-col items-center justify-center py-20 gap-4">
                <span class="text-4xl">⭐</span>
                <p class="text-sm text-brand-muted">Belum ada saham yang ditambahkan ke Watchlist.</p>
                <p class="text-xs text-brand-muted">Jelajahi saham dan klik ikon bintang untuk menambahkannya.</p>
            </div>

            <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div v-for="item in watchlists" :key="item.id" class="bg-brand-surface border border-brand-border rounded-[4px] p-5 hover:border-brand-accent transition-colors group">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <Link :href="route('desk-brief.terminal', { s: item.ticker?.symbol })" class="text-sm font-bold text-brand-ink hover:text-brand-link transition-colors">
                                    {{ item.ticker?.symbol }}
                                </Link>
                                <button @click="removeWatchlist(item.ticker_id)" class="opacity-0 group-hover:opacity-100 transition-opacity p-1 hover:bg-rose-500/10 rounded-[4px]" title="Hapus dari Watchlist">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#f87171" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                </button>
                            </div>
                            <p class="text-xs text-brand-muted mt-0.5">{{ item.ticker?.name || '—' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 text-xs text-brand-muted">
                        <span>Ditambahkan {{ item.created_at ? new Date(item.created_at).toLocaleDateString('id-ID') : '—' }}</span>
                    </div>
                </div>
            </div>

            <div v-if="watchlistCount > 0" class="flex flex-wrap items-center gap-3 pt-4 border-t border-brand-border">
                <Link 
                    href="/desk-brief/terminal" 
                    class="px-5 py-2.5 bg-brand-primary text-brand-primary-ink font-bold text-xs rounded-[4px] hover:bg-brand-primary-hover transition-colors"
                >
                    💻 Jelajahi Avenir Terminal
                </Link>
                <Link 
                    href="/katalog" 
                    class="px-5 py-2.5 bg-brand-surface border border-brand-border text-brand-ink font-semibold text-xs rounded-[4px] hover:border-brand-accent transition-colors"
                >
                    📑 Lihat Katalog Riset
                </Link>
            </div>

        </div>
    </div>
</template>

<style>
html[data-theme='light'] .personal-watchlist-page {
    background: var(--brand-paper) !important;
    color: var(--brand-ink);
}

html[data-theme='light'] .personal-watchlist-page [class~="bg-[#121614]"],
html[data-theme='light'] .personal-watchlist-page [class~="bg-[#090b0a]"],
html[data-theme='light'] .personal-watchlist-page [class~="bg-slate-900"] {
    background: var(--brand-surface) !important;
    border-color: var(--brand-border) !important;
}

html[data-theme='light'] .personal-watchlist-page [class~="text-white"],
html[data-theme='light'] .personal-watchlist-page [class~="text-slate-100"],
html[data-theme='light'] .personal-watchlist-page [class~="text-slate-200"],
html[data-theme='light'] .personal-watchlist-page [class~="text-slate-300"] {
    color: var(--brand-ink) !important;
}

html[data-theme='light'] .personal-watchlist-page [class~="text-slate-400"],
html[data-theme='light'] .personal-watchlist-page [class~="text-slate-500"],
html[data-theme='light'] .personal-watchlist-page [class~="text-slate-600"] {
    color: var(--brand-muted) !important;
}

html[data-theme='light'] .personal-watchlist-page [class~="text-emerald-400"] {
    color: var(--brand-emerald) !important;
}

html[data-theme='light'] .personal-watchlist-page [class*="border-emerald-"],
html[data-theme='light'] .personal-watchlist-page [class*="border-slate-"],
html[data-theme='light'] .personal-watchlist-page [class*="border-white/"] {
    border-color: var(--brand-border) !important;
}

html[data-theme='light'] .personal-watchlist-page a[class*="bg-gradient-to-r"] {
    color: #ffffff !important;
}
</style>
