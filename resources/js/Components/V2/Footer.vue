<script setup>
import { Link } from '@inertiajs/vue3';

const year = new Date().getFullYear();
</script>

<template>
  <footer class="border-t border-slate-200 bg-white text-slate-600 dark:border-[#17221d] dark:bg-[#090b0a] dark:text-slate-400">
    <div class="mx-auto w-full max-w-[1440px] px-5 py-12 sm:px-8 lg:px-0 lg:py-14">
      <div class="grid grid-cols-1 gap-10 sm:grid-cols-2 lg:grid-cols-[1.5fr_repeat(5,minmax(0,1fr))] lg:gap-10 xl:gap-14">
        <div class="max-w-[280px]">
          <Link
            href="/"
            class="inline-flex rounded-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-4 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#090b0a]"
          >
            <img src="/images/logo-navbar-light.png" class="h-6 w-auto object-contain dark:hidden" alt="AvenirLabs Logo" />
            <img src="/images/logo-navbar-dark.png" class="hidden h-6 w-auto object-contain dark:block" alt="AvenirLabs Logo" />
          </Link>

          <p class="mt-6 text-[13px] leading-5 text-slate-600 dark:text-slate-400">
            Riset ekuitas independen dengan standar institusi untuk investor yang lebih terinformasi.
          </p>

          <div class="mt-7 flex items-center gap-3">
            <a href="https://www.instagram.com/avenir_research/" target="_blank" rel="noopener noreferrer" class="flex h-8 w-8 items-center justify-center rounded-none border border-slate-300 text-slate-500 transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:border-emerald-500 hover:text-emerald-600 dark:border-slate-700 dark:text-slate-400 dark:hover:text-emerald-400" aria-label="Instagram">
              <svg viewBox="0 0 24 24" class="h-[15px] w-[15px]" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.8" /><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.8" /><circle cx="17.5" cy="6.5" r="1" class="fill-current stroke-0" /></svg>
              <span class="sr-only">Instagram</span>
            </a>
            <a href="https://www.tiktok.com/@avenirreseach.id" target="_blank" rel="noopener noreferrer" class="flex h-8 w-8 items-center justify-center rounded-none border border-slate-300 text-slate-500 transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:border-emerald-500 hover:text-emerald-600 dark:border-slate-700 dark:text-slate-400 dark:hover:text-emerald-400" aria-label="TikTok">
              <svg viewBox="0 0 24 24" class="h-[15px] w-[15px]" aria-hidden="true" fill="currentColor"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>
              <span class="sr-only">TikTok</span>
            </a>
            <a href="https://www.threads.com/@avenirresearch.id/" target="_blank" rel="noopener noreferrer" class="flex h-8 w-8 items-center justify-center rounded-none border border-slate-300 text-slate-500 transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:border-emerald-500 hover:text-emerald-600 dark:border-slate-700 dark:text-slate-400 dark:hover:text-emerald-400" aria-label="Threads">
              <svg viewBox="0 0 16 16" class="h-[15px] w-[15px]" aria-hidden="true"><path d="M6.321 6.016c-.27-.18-1.166-.802-1.166-.802.756-1.081 1.753-1.502 3.132-1.502.975 0 1.803.327 2.394.948s.928 1.509 1.005 2.644q.492.207.905.484c1.109.745 1.719 1.86 1.719 3.137 0 2.716-2.226 5.075-6.256 5.075C4.594 16 1 13.987 1 7.994 1 2.034 4.482 0 8.044 0 9.69 0 13.55.243 15 5.036l-1.36.353C12.516 1.974 10.163 1.43 8.006 1.43c-3.565 0-5.582 2.171-5.582 6.79 0 4.143 2.254 6.343 5.63 6.343 2.777 0 4.847-1.443 4.847-3.556 0-1.438-1.208-2.127-1.27-2.127-.236 1.234-.868 3.31-3.644 3.31-1.618 0-3.013-1.118-3.013-2.582 0-2.09 1.984-2.847 3.55-2.847.586 0 1.294.04 1.663.114 0-.637-.54-1.728-1.9-1.728-1.25 0-1.566.405-1.967.868ZM8.716 8.19c-2.04 0-2.304.87-2.304 1.416 0 .878 1.043 1.168 1.6 1.168 1.02 0 2.067-.282 2.232-2.423a6.2 6.2 0 0 0-1.528-.161" fill="currentColor" /></svg>
              <span class="sr-only">Threads</span>
            </a>
            <!-- <a href="#" rel="noopener noreferrer" class="flex h-8 w-8 items-center justify-center rounded-none border border-slate-300 text-slate-500 transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:border-emerald-500 hover:text-emerald-600 dark:border-slate-700 dark:text-slate-400 dark:hover:text-emerald-400" aria-label="Facebook">
              <svg viewBox="0 0 24 24" class="h-[15px] w-[15px]" aria-hidden="true" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
              <span class="sr-only">Facebook</span>
            </a> -->
            <a href="https://www.linkedin.com/company/avenir-fortuna-corporindo/" target="_blank" rel="noopener noreferrer" class="flex h-8 w-8 items-center justify-center rounded-none border border-slate-300 text-slate-500 transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:border-emerald-500 hover:text-emerald-600 dark:border-slate-700 dark:text-slate-400 dark:hover:text-emerald-400" aria-label="LinkedIn">
              <svg viewBox="0 0 24 24" class="h-[15px] w-[15px]" aria-hidden="true"><path d="M6.5 8.5v9M6.5 5.7v.1M10.5 17.5v-5.2c0-2.1 1.2-3.8 3.5-3.8s3.5 1.7 3.5 3.8v5.2M10.5 12.1c0-2.2 1.2-3.6 3.5-3.6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" /></svg>
              <span class="sr-only">LinkedIn</span>
            </a>
          </div>
        </div>

        <div>
          <p class="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-slate-900 dark:text-slate-200">Produk</p>
          <ul class="mt-5 space-y-3 text-[13px] leading-5">
            <li>
                <Link href="/artikel" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Artikel Analisis</Link>
            </li>
            <li>
                <Link href="/katalog" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Katalog Riset</Link>
            </li>
            <li>
                <Link href="/news" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Berita Pasar</Link>
            </li>
          </ul>
        </div>

        <div>
          <p class="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-slate-900 dark:text-slate-200">Market</p>
          <ul class="mt-5 space-y-3 text-[13px] leading-5">
            <li>
                <Link href="/desk-brief/ownership-intelligence" rel="nofollow" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Ownership Intel</Link>
            </li>
            <li>
                <Link href="/avenir-terminal" rel="nofollow" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Avenir Terminal</Link>
            </li>
            <li>
                <Link href="/desk-brief" rel="nofollow" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Desk Brief</Link>
            </li>
            <li>
                <Link href="/desk-brief/watchlist" rel="nofollow" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Watchlist</Link>
            </li>
          </ul>
        </div>

        <div>
          <p class="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-slate-900 dark:text-slate-200">Perusahaan</p>
          <ul class="mt-5 space-y-3 text-[13px] leading-5">
            <li>
                <Link href="/tentang" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Tentang Kami</Link>
            </li>
            <li>
                <Link href="/mitra" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Kontributor</Link>
            </li>
            <li>
                <Link href="/langganan" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Langganan</Link>
            </li>
            <li>
                <Link href="/kontak" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Kontak Kami</Link>
            </li>
          </ul>
        </div>

        <div>
          <p class="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-slate-900 dark:text-slate-200">Legal</p>
          <ul class="mt-5 space-y-3 text-[13px] leading-5">
            <li>
                <Link href="/syarat-penggunaan" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Syarat & Ketentuan</Link>
            </li>
            <li>
                <Link href="/privacy-policy" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Kebijakan Privasi</Link>
            </li>
            <li>
                <Link href="/kode-etik-analis" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Kode Etik Analis</Link>
            </li>
            <li>
                <Link href="/disclaimer" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Disclaimer</Link>
            </li>
          </ul>
        </div>

        <div>
          <p class="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-slate-900 dark:text-slate-200">Kontak</p>
          <address class="mt-5 not-italic space-y-3 text-[13px] leading-5">
            <a href="mailto:admin@researchavenir.com" class="block break-words transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">admin@researchavenir.com</a>
            <a href="mailto:editorial@researchavenir.com" class="block break-words transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">editorial@researchavenir.com</a>
            <Link href="/kontak" class="block transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] text-emerald-600 dark:text-emerald-400 font-semibold hover:underline">Hubungi Meja Redaksi &rarr;</Link>
            <span class="block text-slate-500 dark:text-slate-500">Jakarta, Indonesia</span>
          </address>
        </div>
      </div>

      <div class="mt-12 flex items-center justify-center border-t border-slate-200 pt-8 text-center dark:border-[#17221d]">
        <p class="text-xs text-slate-500 dark:text-slate-500">
          © {{ year }} <a href="https://avenir.co.id" class="transition-colors duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:text-emerald-400">Avenir Research.</a> All rights reserved.
        </p>
      </div>
    </div>
  </footer>
</template>
