<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';

const props = defineProps({
    meta: { type: Object, default: () => ({}) }
});

const lastUpdated = '16 Juli 2026';
const page = usePage();
const user = computed(() => page.props.auth?.user);
const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};
</script>

<template>
    <Head>
        <title>Syarat & Ketentuan Penggunaan | Avenir Research</title>
        <meta name="description" content="Syarat dan ketentuan penggunaan layanan Avenir Research. Harap baca dengan seksama sebelum menggunakan platform riset pasar modal kami." />
        <meta name="robots" content="index, follow" />
        <link rel="canonical" :href="'https://researchavenir.com/syarat-penggunaan'" />
        <meta property="og:title" content="Syarat & Ketentuan Penggunaan | Avenir Research" />
        <meta property="og:description" content="Syarat dan ketentuan penggunaan layanan Avenir Research." />
        <meta property="og:type" content="website" />
        <meta name="language" content="id-ID" />
    </Head>

    <div class="avenir-v2 terms-page">
        <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
        <Navbar :user="user" @auth-request="openAuth" />
        <section class="terms-briefing" aria-label="Dokumen hukum Avenir Research">
            <div class="terms-shell terms-briefing-inner">
                <strong>DOKUMEN HUKUM</strong>
                <span>Syarat penggunaan layanan Avenir Research.</span>
                <Link href="/privacy-policy">Kebijakan privasi</Link>
            </div>
        </section>

        <main id="public-main" tabindex="-1" class="terms-shell terms-container">
                <div class="legal-header">
                    <p class="legal-eyebrow">KETENTUAN LAYANAN</p>
                    <h1>Syarat & Ketentuan</h1>
                    <p class="legal-subtitle">
                        Terakhir diperbarui: <strong>{{ lastUpdated }}</strong>
                    </p>
                    <p class="legal-intro">
                        Selamat datang di Avenir Research. Dokumen ini mengatur syarat dan ketentuan penggunaan website 
                        <strong>researchavenir.com</strong> dan layanan terkait kami. Dengan mengakses atau menggunakan platform kami, 
                        Anda setuju untuk terikat oleh syarat-syarat ini.
                    </p>
                </div>

                <div class="legal-layout">
                    <aside class="legal-index" aria-label="Daftar isi">
                        <p>DALAM DOKUMEN INI</p>
                        <a href="#sifat-layanan">Sifat layanan</a>
                        <a href="#peringatan-risiko">Peringatan risiko</a>
                        <a href="#akses-akun">Akses dan akun</a>
                        <a href="#hak-cipta">Hak kekayaan intelektual</a>
                        <a href="#langganan">Langganan dan pengembalian</a>
                        <a href="#iklan">Iklan dan afiliasi</a>
                        <a href="#perilaku">Perilaku pengguna</a>
                        <a href="#yurisdiksi">Yurisdiksi</a>
                    </aside>

                    <div class="legal-content">

                    <section id="sifat-layanan" class="legal-section">
                        <h2>1. Sifat Layanan</h2>
                        <p>
                            Avenir Research menyediakan laporan riset independen, analisis pasar, dan data historis terkait pasar modal Indonesia. 
                            <strong>PENTING:</strong> Kami BUKAN penasihat investasi terdaftar, broker-dealer, atau manajer investasi.
                        </p>
                        <ul>
                            <li>Seluruh informasi yang disajikan di platform ini murni untuk tujuan pendidikan, informasi, dan riset semata.</li>
                            <li>Tidak ada bagian dari konten kami yang boleh ditafsirkan sebagai ajakan, rekomendasi, saran keuangan, penawaran jual, atau penawaran beli atas sekuritas apa pun.</li>
                            <li>Laporan riset kami didasarkan pada analisis independen atas laporan keuangan (audited), data bursa, dan informasi publik lainnya yang kami yakini kebenarannya, namun kami tidak menjamin akurasi mutlak.</li>
                        </ul>
                    </section>

                    <section id="peringatan-risiko" class="legal-section">
                        <h2>2. Peringatan Risiko (Disclaimer)</h2>
                        <p>
                            Berinvestasi di pasar modal (termasuk saham) mengandung risiko tinggi, termasuk potensi hilangnya seluruh modal yang diinvestasikan. 
                            Kinerja masa lalu sebuah saham, sektor, atau pasar tidak menjamin hasil di masa depan.
                        </p>
                        <p>
                            Avenir Research (termasuk analis, penulis, dan afiliasinya) <strong>tidak bertanggung jawab secara hukum maupun finansial</strong> atas kerugian langsung maupun tidak langsung yang dialami oleh pengguna akibat keputusan investasi atau trading yang didasarkan pada konten di website ini. Keputusan investasi adalah tanggung jawab Anda sepenuhnya.
                        </p>
                    </section>

                    <section id="akses-akun" class="legal-section">
                        <h2>3. Akses dan Akun Pengguna</h2>
                        <ul>
                            <li>Anda bertanggung jawab menjaga kerahasiaan kata sandi dan akun Anda.</li>
                            <li>Akses ke konten premium (berbayar) disediakan secara eksklusif untuk satu pengguna/akun perseorangan (Single User License) atau institusi sesuai paket berlangganan.</li>
                            <li>Anda dilarang keras membagikan kredensial login Anda kepada pihak lain atau memfasilitasi akses secara kolektif (patungan) menggunakan satu akun.</li>
                        </ul>
                    </section>

                    <section id="hak-cipta" class="legal-section">
                        <h2>4. Hak Kekayaan Intelektual (Hak Cipta)</h2>
                        <p>
                            Seluruh konten, laporan riset, desain, grafik, logo, dan format penyajian di <strong>researchavenir.com</strong> adalah properti intelektual milik PT Avenir Fortuna Corporindo dan dilindungi oleh Undang-Undang Hak Cipta Republik Indonesia serta ketentuan hukum internasional.
                        </p>
                        <ul>
                            <li>Pengguna diizinkan mengunduh dan mencetak laporan (untuk pelanggan berbayar) <strong>hanya untuk penggunaan pribadi dan internal</strong>.</li>
                            <li>Dilarang keras menyalin, mereproduksi, mendistribusikan ulang (redistribute), mempublikasikan, atau menjual kembali konten kami, baik sebagian maupun seluruhnya, tanpa izin tertulis dari kami.</li>
                        </ul>
                    </section>

                    <section id="langganan" class="legal-section">
                        <h2>5. Langganan dan Kebijakan Pengembalian Dana</h2>
                        <ul>
                            <li>Layanan premium Avenir ditawarkan dengan sistem berlangganan bulanan atau tahunan.</li>
                            <li><strong>Tidak Ada Pengembalian Dana (No Refunds):</strong> Semua pembayaran yang telah diproses bersifat final. Kami tidak menawarkan pengembalian dana prorata untuk pembatalan di tengah periode berlangganan.</li>
                            <li>Anda dapat membatalkan perpanjangan otomatis langganan kapan saja melalui halaman profil. Setelah dibatalkan, Anda tetap dapat mengakses konten premium hingga akhir periode penagihan saat ini.</li>
                        </ul>
                    </section>

                    <section id="iklan" class="legal-section">
                        <h2>6. Iklan Google AdSense dan Afiliasi</h2>
                        <p>
                            Sebagai upaya mempertahankan sebagian konten gratis, website kami dapat menampilkan iklan yang dilayani oleh pihak ketiga (termasuk Google AdSense). Avenir Research tidak memiliki kontrol langsung atas konten iklan pihak ketiga tersebut. Kami tidak mendukung produk atau layanan tertentu yang diiklankan melalui jaringan pihak ketiga.
                        </p>
                    </section>

                    <section id="perilaku" class="legal-section">
                        <h2>7. Perilaku Pengguna</h2>
                        <p>Saat menggunakan website kami (termasuk fitur komentar), Anda setuju untuk tidak:</p>
                        <ul>
                            <li>Memposting konten yang melanggar hukum, memfitnah, melecehkan, atau mengandung unsur SARA.</li>
                            <li>Menyebarkan spam, tautan phishing, atau malware.</li>
                            <li>Berusaha meretas (hacking), mencari kelemahan keamanan (vulnerability scanning), atau melakukan teknik scraping massal (data mining) terhadap server atau konten kami.</li>
                        </ul>
                        <p>Kami berhak penuh untuk menghapus komentar dan/atau memblokir akun pengguna yang melanggar ketentuan ini tanpa kompensasi apa pun.</p>
                    </section>

                    <section id="yurisdiksi" class="legal-section">
                        <h2>8. Yurisdiksi dan Penyelesaian Sengketa</h2>
                        <p>
                            Syarat dan Ketentuan ini tunduk pada dan ditafsirkan berdasarkan hukum Republik Indonesia. Setiap sengketa yang timbul dari atau terkait dengan penggunaan platform ini akan diselesaikan secara musyawarah mufakat. Jika musyawarah gagal, sengketa akan diselesaikan di bawah yurisdiksi pengadilan di wilayah hukum Republik Indonesia.
                        </p>
                    </section>

                    </div>
                </div>

        </main>
        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }
.terms-page { --emerald: var(--brand-accent, #1C3327); --ink: var(--brand-ink, #111713); --paper: var(--brand-paper, #F5F8F6); min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 16px; line-height: 1.6; -webkit-font-smoothing: antialiased; }
.terms-page *, .terms-page *::before, .terms-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.terms-page a { color: inherit; }
.terms-page a:focus-visible { outline: 3px solid var(--brand-focus, var(--emerald)); outline-offset: 3px; }
.terms-shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.terms-briefing { background: #0D1913; color: #F5F8F6; }
.terms-briefing-inner { min-height: 46px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.terms-briefing strong, .legal-eyebrow, .legal-index p { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.terms-briefing strong { color: #5CD69C; }
.terms-briefing a { color: #5CD69C; font-weight: 800; text-decoration: none; }
.terms-briefing a:hover, .legal-breadcrumb a:hover, .legal-index a:hover, .legal-nav-link:hover { text-decoration: underline; text-underline-offset: 4px; }
.terms-container { padding-block: clamp(58px, 8vw, 104px) 96px; }
.legal-header { padding-bottom: 38px; border-bottom: 4px solid var(--ink); }
.legal-eyebrow { margin: 0 0 20px; }
.legal-header h1 { max-width: 12ch; margin: 0 0 14px; font-size: clamp(46px, 6vw, 84px); font-weight: 900; letter-spacing: -.06em; line-height: .94; text-wrap: balance; }
.legal-subtitle { margin: 0 0 28px; color: var(--brand-muted, #657068); font-size: 13px; }
.legal-intro { max-width: 72ch; margin: 0; padding-left: 20px; border-left: 3px solid var(--emerald); color: var(--ink); font-size: 17px; line-height: 1.65; }
.legal-layout { display: grid; grid-template-columns: minmax(190px, 240px) minmax(0, 1fr); gap: clamp(44px, 7vw, 112px); padding-top: 60px; }
.legal-index { align-self: start; position: sticky; top: 112px; display: grid; gap: 12px; }
.legal-index p { margin: 0 0 8px; }
.legal-index a { color: #657068; font-size: 12px; font-weight: 700; text-decoration: none; }
.legal-index a:hover { color: var(--emerald); }
.legal-content { min-width: 0; display: grid; gap: 52px; }
.legal-section { scroll-margin-top: 112px; padding-bottom: 42px; border-bottom: 1px solid rgba(17, 23, 19, .28); }
.legal-section:last-child { padding-bottom: 0; border-bottom: 0; }
.legal-section h2 { margin: 0 0 20px; color: var(--ink); font-size: clamp(22px, 2.2vw, 30px); font-weight: 900; letter-spacing: -.035em; line-height: 1.05; }
.legal-section p { max-width: none; margin: 0 0 16px; color: #39423c; font-size: 15px; line-height: 1.8; }
.legal-section p:last-child { margin-bottom: 0; }
.legal-section ul { max-width: none; margin: 14px 0 0; padding-left: 24px; list-style: disc; }
.legal-section li { margin-bottom: 9px; padding-left: 6px; color: #39423c; font-size: 15px; line-height: 1.75; }
.legal-section li:last-child { margin-bottom: 0; }
.legal-section strong { color: var(--ink); font-weight: 800; }
.legal-section a { color: var(--emerald); text-decoration: underline; text-underline-offset: 3px; }
@media (max-width: 820px) { .terms-shell { width: min(100% - 32px, 1440px); }.legal-layout { grid-template-columns: 1fr; gap: 42px; }.legal-index { position: static; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 22px; padding-bottom: 24px; border-bottom: 1px solid var(--ink); }.legal-index p { grid-column: 1 / -1; } }
@media (max-width: 560px) { .terms-shell { width: min(100% - 24px, 1440px); }.terms-briefing-inner { grid-template-columns: 1fr; gap: 6px; padding-block: 10px; }.terms-container { padding-block: 44px 68px; }.legal-header h1 { font-size: clamp(42px, 13vw, 60px); }.legal-intro { padding-left: 14px; font-size: 16px; }.legal-layout { padding-top: 42px; }.legal-index { grid-template-columns: 1fr; }.legal-section { padding-bottom: 34px; }.legal-section p, .legal-section li { font-size: 14px; } }
@media (prefers-reduced-motion: reduce) { .terms-page * { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
</style>
