<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';

const props = defineProps({
    meta: { type: Object, default: () => ({}) }
});

const lastUpdated = '21 September 2026';
const page = usePage();
const user = computed(() => page.props.auth?.user);
const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};
</script>

<template>
    <Head>
        <title>Penafian (Disclaimer) | Avenir Research</title>
        <meta name="description" content="Penafian resmi dan peringatan risiko Avenir Research. Seluruh riset, analisis emiten, data pasar, dan konten adalah sarana edukasi serta informasi, bukan ajakan membeli atau menjual efek." />
        <meta name="robots" content="index, follow" />
        <link rel="canonical" :href="'https://researchavenir.com/disclaimer'" />
        <meta property="og:title" content="Penafian (Disclaimer) | Avenir Research" />
        <meta property="og:description" content="Penafian resmi dan peringatan risiko Avenir Research: sarana informasi & edukasi pasar modal independen." />
        <meta property="og:type" content="website" />
        <meta name="language" content="id-ID" />
    </Head>

    <div class="avenir-v2 privacy-page">
        <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
        <Navbar :user="user" @auth-request="openAuth" />
        <section class="privacy-briefing" aria-label="Dokumen hukum Avenir Research">
            <div class="privacy-shell privacy-briefing-inner">
                <strong>DOKUMEN HUKUM</strong>
                <span>Penafian resmi dan batasan tanggung jawab Avenir Research.</span>
                <Link href="/syarat-penggunaan">Syarat penggunaan</Link>
            </div>
        </section>

        <main id="public-main" tabindex="-1" class="privacy-shell privacy-container">
            <div class="legal-header">
                <p class="legal-eyebrow">PENASIHATAN & HUKUM</p>
                <h1>Penafian (Disclaimer)</h1>
                <p class="legal-subtitle">
                    Terakhir diperbarui: <strong>{{ lastUpdated }}</strong>
                </p>
                <p class="legal-intro">
                    Avenir Research (PT Avenir Fortuna Corporindo) adalah platform penyedia riset ekuitas independen dan edukasi pasar modal.
                    Seluruh konten, publikasi analisis, kalkulasi valuasi, grafik data, dan informasi yang disediakan di
                    <strong>researchavenir.com</strong> disusun semata-mata untuk tujuan informasi dan literasi finansial,
                    <strong>bukan merupakan rekomendasi, saran investasi personal, atau ajakan membeli/menjual efek</strong>.
                </p>
            </div>

            <div class="legal-layout">
                <aside class="legal-index" aria-label="Daftar isi">
                    <p>DALAM DOKUMEN INI</p>
                    <a href="#sifat-layanan">Sifat layanan & edukasi</a>
                    <a href="#bukan-penasihat">Bukan penasihat personal</a>
                    <a href="#bukan-rekomendasi">Bukan ajakan transaksi</a>
                    <a href="#peringatan-risiko">Peringatan risiko pasar</a>
                    <a href="#akurasi-data">Akurasi data & metodologi</a>
                    <a href="#analisis-mandiri">Kewajiban analisis mandiri</a>
                    <a href="#mitra-analis">Mitra analis & disclosure</a>
                    <a href="#batasan-tanggung-jawab">Batasan tanggung jawab</a>
                    <a href="#hubungi">Hubungi kami</a>
                </aside>

                <div class="legal-content">
                    <section id="sifat-layanan" class="legal-section">
                        <h2>1. Sifat Layanan & Informasi Edukasi</h2>
                        <p>
                            Avenir Research (<strong>researchavenir.com</strong>) dikelola oleh <strong>PT Avenir Fortuna Corporindo</strong> sebagai platform penerbitan riset ekuitas independen, data analitik pasar modal, dan publikasi wawasan fundamental emiten yang tercatat di Bursa Efek Indonesia (BEI / IDX).
                        </p>
                        <p>
                            Seluruh materi publikasi, katalog riset, desk brief, emiten hub, dan modul terminal dihadirkan untuk meningkatkan pemahaman metodologis dan wawasan analisis fundamental. Konten tidak boleh ditafsirkan sebagai ramalan atau kepastian arah pergerakan harga saham di pasar modal.
                        </p>
                    </section>

                    <section id="bukan-penasihat" class="legal-section">
                        <h2>2. Bukan Penasihat Investasi Personal</h2>
                        <p>
                            Avenir Research <strong>bukan penasihat investasi perorangan</strong> (<em>individual financial advisor</em>), perencana keuangan personal, pengelola portofolio berizin manajer investasi, ataupun perusahaan perantara pedagang efek (broker/sekuritas).
                        </p>
                        <p>
                            Konten dan alat analitis kami disajikan secara umum tanpa mempertimbangkan:
                        </p>
                        <ul>
                            <li>Tujuan keuangan dan horison waktu spesifik masing-masing pengguna.</li>
                            <li>Toleransi risiko individual dan kapasitas penyerapan kerugian modal.</li>
                            <li>Kebutuhan likuiditas, perpajakan, maupun susunan portofolio eksisting pribadi Anda.</li>
                        </ul>
                    </section>

                    <section id="bukan-rekomendasi" class="legal-section">
                        <h2>3. Bukan Rekomendasi atau Ajakan Transaksi Efek</h2>
                        <p>
                            Penyebutan kode saham (ticker), nama emiten, estimasi nilai wajar (*fair value*), rasio valuasi historis (P/E, P/B, EV/EBITDA, DCF), maupun konsensus analis pada platform ini merupakan hasil kerangka pemodelan analitis, <strong>bukan instruksi eksekusi transaksi atau rekomendasi beli/jual/hold</strong>.
                        </p>
                        <p>
                            Platform kami tidak menjanjikan pengembalian hasil pasti (*guaranteed return*), keuntungan bebas risiko, atau kepastian pembagian dividen di masa mendatang.
                        </p>
                    </section>

                    <section id="peringatan-risiko" class="legal-section">
                        <h2>4. Peringatan Risiko Pasar Modal</h2>
                        <p>
                            Investasi pada instrumen saham dan pasar modal memiliki risiko fluktuasi harga yang tinggi dan potensi penurunan nilai modal investasi (*capital loss*):
                        </p>
                        <ul>
                            <li><strong>Kinerja Masa Lalu:</strong> Kinerja finansial emiten atau pergerakan harga saham historis bukan merupakan jaminan kinerja di masa yang akan datang (*past performance is no guarantee of future results*).</li>
                            <li><strong>Faktor Makro & Eksternal:</strong> Nilai saham dipengaruhi oleh dinamika makroekonomi, suku bunga acuan, nilai tukar mata uang, siklus industri, perubahan regulasi, dan sentimen pasar yang berada di luar kendali analis.</li>
                        </ul>
                    </section>

                    <section id="akurasi-data" class="legal-section">
                        <h2>5. Akurasi Data & Asumsi Metodologi</h2>
                        <p>
                            Data keuangan emiten dan informasi pasar diolah dari sumber publik yang dinilai tepercaya, termasuk keterbukaan informasi resmi Bursa Efek Indonesia (IDX), laporan keuangan auditan/tahunan emiten, rilis paparan publik, dan publikasi data ekonomi resmi.
                        </p>
                        <p>
                            Meskipun Avenir Research berupaya keras menjaga akurasi dan ketepatan data, kami tidak memberikan garansi mutlak bahwa seluruh data, grafik, formula, atau hasil hitung terbebas dari kekeliruan perhitungan matematis atau keterlambatan pembaruan dari penyedia sumber data pihak ketiga.
                        </p>
                    </section>

                    <section id="analisis-mandiri" class="legal-section">
                        <h2>6. Kewajiban Analisis Mandiri (DYOR / Due Diligence)</h2>
                        <p>
                            Setiap investor berkewajiban melakukan uji tuntas dan analisis mandiri (<em>Do Your Own Research / Due Diligence</em>) sebelum mengambil keputusan transaksi investasi.
                        </p>
                        <p>
                            Pengguna disarankan membaca laporan keuangan lengkap emiten, prospektus penawaran umum, serta berkonsultasi dengan penasihat keuangan atau broker berlisensi resmi Otoritas Jasa Keuangan (OJK) sebelum mengalokasikan dana investasi.
                        </p>
                    </section>

                    <section id="mitra-analis" class="legal-section">
                        <h2>7. Mitra Analis & Disclosure Independensi</h2>
                        <p>
                            Artikel dan riset yang disusun oleh Mitra Analis atau kontributor independen merupakan opini dan interpretasi profesional dari masing-masing penulis.
                        </p>
                        <ul>
                            <li>Seluruh Mitra Analis terikat Kode Etik Analis dan kewajiban pengungkapan posisi kepemilikan saham (*position disclosure*).</li>
                            <li>Opini penulis independen tidak selalu mencerminkan pandangan resmi institusional PT Avenir Fortuna Corporindo.</li>
                        </ul>
                    </section>

                    <section id="batasan-tanggung-jawab" class="legal-section">
                        <h2>8. Batasan Tanggung Jawab Hukum</h2>
                        <p>
                            Sepanjang diizinkan oleh hukum yang berlaku di Republik Indonesia, <strong>PT Avenir Fortuna Corporindo</strong>, direksi, karyawan, analis internal, mitra riset, dan pihak terafiliasi <strong>dibebaskan dari segala tuntutan hukum, ganti rugi, atau klaim</strong> atas:
                        </p>
                        <ul>
                            <li>Kerugian finansial langsung maupun tidak langsung akibat keputusan transaksi atau investasi pengguna.</li>
                            <li>Keterlambatan, ketidakakuratan, atau gangguan aksesibilitas data pasar di platform.</li>
                            <li>Keputusan bisnis atau investasi yang dibuat berdasarkan interpretasi terhadap isi konten website ini.</li>
                        </ul>
                    </section>

                    <section id="hubungi" class="legal-section">
                        <h2>9. Hubungi Kami</h2>
                        <p>Jika Anda memiliki pertanyaan, klarifikasi dokumen hukum, atau masukan terkait penafian ini, silakan hubungi kami:</p>
                        <div class="contact-box">
                            <p><strong>PT Avenir Fortuna Corporindo</strong></p>
                            <p>Email: <a href="mailto:info@researchavenir.com">info@researchavenir.com</a> / <a href="mailto:info@avenir.co.id">info@avenir.co.id</a></p>
                            <p>Website: <a href="https://researchavenir.com">researchavenir.com</a></p>
                            <p>Instagram: <a href="https://www.instagram.com/avenir_research/" target="_blank" rel="noopener noreferrer">@avenir_research</a></p>
                            <p>Domisili: Jakarta, Indonesia</p>
                        </div>
                    </section>
                </div>
            </div>
        </main>
        <Footer />
    </div>
</template>

<style scoped>
.legal-page-wrapper {
    background-color: #090b0a;
    color: #cbd5e1;
    min-height: calc(100vh - 52px);
    padding: 60px 0 100px;
    position: relative;
    overflow: hidden;
}

.legal-page-wrapper .radial-glow {
    position: absolute;
    border-radius: 50%;
    filter: blur(140px);
    pointer-events: none;
    z-index: 1;
    opacity: 0.08;
}

.legal-page-wrapper .glow-top-right {
    top: -10%;
    right: -5%;
    width: 500px;
    height: 500px;
    background: radial-gradient(circle, #10B981 0%, transparent 70%);
}

.legal-page-wrapper .glow-bottom-left {
    bottom: 5%;
    left: -10%;
    width: 600px;
    height: 600px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.6) 0%, transparent 70%);
}

.legal-container {
    max-width: 860px;
    margin: 0 auto;
    padding: 0 24px;
    position: relative;
    z-index: 2;
}

.legal-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #64748b;
    margin-bottom: 32px;
}

.legal-breadcrumb a {
    color: #10b981;
    text-decoration: none;
    transition: color 0.2s;
}

.legal-breadcrumb a:hover {
    color: #34d399;
}

.legal-breadcrumb .sep {
    color: #374151;
}

.legal-header {
    margin-bottom: 48px;
    padding-bottom: 32px;
    border-bottom: 1px solid rgba(16, 185, 129, 0.12);
}

.legal-badge {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
    color: #10b981;
    background: rgba(16, 185, 129, 0.08);
    border: 1px solid rgba(16, 185, 129, 0.2);
    padding: 4px 12px;
    border-radius: 20px;
    margin-bottom: 16px;
}

.legal-header h1 {
    font-size: 36px;
    font-weight: 800;
    color: #f1f5f9;
    margin: 0 0 8px;
    line-height: 1.2;
}

.legal-subtitle {
    font-size: 14px;
    color: #64748b;
    margin: 0 0 20px;
}

.legal-intro {
    font-size: 15px;
    line-height: 1.8;
    color: #94a3b8;
    background: rgba(16, 185, 129, 0.04);
    border-left: 3px solid rgba(16, 185, 129, 0.4);
    padding: 16px 20px;
    border-radius: 0 8px 8px 0;
}

.legal-content {
    display: flex;
    flex-direction: column;
    gap: 40px;
}

.legal-section {
    padding: 28px 32px;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid rgba(255, 255, 255, 0.06);
    border-radius: 12px;
    transition: border-color 0.2s;
}

.legal-section:hover {
    border-color: rgba(16, 185, 129, 0.15);
}

.legal-section h2 {
    font-size: 18px;
    font-weight: 700;
    color: #10b981;
    margin: 0 0 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid rgba(16, 185, 129, 0.1);
}

.legal-section h3 {
    font-size: 14px;
    font-weight: 700;
    color: #cbd5e1;
    margin: 20px 0 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.legal-section p {
    font-size: 14px;
    line-height: 1.8;
    color: #94a3b8;
    margin: 0 0 12px;
}

.legal-section p:last-child {
    margin-bottom: 0;
}

.legal-section ul {
    padding-left: 20px;
    margin: 8px 0 12px;
}

.legal-section li {
    font-size: 14px;
    line-height: 1.8;
    color: #94a3b8;
    margin-bottom: 6px;
}

.legal-section strong {
    color: #cbd5e1;
    font-weight: 600;
}

.legal-section a {
    color: #10b981;
    text-decoration: underline;
    text-underline-offset: 2px;
    transition: color 0.2s;
}

.legal-section a:hover {
    color: #34d399;
}

.contact-box {
    background: rgba(16, 185, 129, 0.05);
    border: 1px solid rgba(16, 185, 129, 0.15);
    border-radius: 10px;
    padding: 20px 24px;
    margin-top: 16px;
}

.contact-box p {
    margin-bottom: 6px !important;
}

.legal-footer-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 48px;
    padding-top: 24px;
    border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.legal-nav-link {
    color: #10b981;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    transition: color 0.2s;
}

.legal-nav-link:hover {
    color: #34d399;
}

@media (max-width: 640px) {
    .legal-header h1 {
        font-size: 26px;
    }
    .legal-section {
        padding: 20px 18px;
    }
    .legal-footer-nav {
        flex-direction: column;
        gap: 16px;
        text-align: center;
    }
}

:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }
.privacy-page { --emerald: var(--brand-accent, #1C3327); --ink: var(--brand-ink, #111713); --paper: var(--brand-paper, #F5F8F6); min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 16px; line-height: 1.6; -webkit-font-smoothing: antialiased; }
.privacy-page *, .privacy-page *::before, .privacy-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.privacy-page a { color: inherit; }
.privacy-page a:focus-visible { outline: 3px solid var(--brand-focus, var(--emerald)); outline-offset: 3px; }
.privacy-shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.privacy-briefing { background: #0D1913; color: #F5F8F6; }
.privacy-briefing-inner { min-height: 46px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.privacy-briefing strong, .privacy-page .legal-eyebrow, .privacy-page .legal-index p { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.privacy-briefing strong { color: #5CD69C; }
.privacy-briefing a { color: #5CD69C; font-weight: 800; text-decoration: none; }
.privacy-briefing a:hover, .privacy-page .legal-index a:hover { text-decoration: underline; text-underline-offset: 4px; }
.privacy-container { padding-block: clamp(58px, 8vw, 104px) 96px; }
.privacy-page .legal-header { margin-bottom: 0; padding-bottom: 38px; border-bottom: 4px solid var(--ink); }
.privacy-page .legal-eyebrow { margin: 0 0 20px; }
.privacy-page .legal-header h1 { max-width: 12ch; margin: 0 0 14px; color: var(--ink); font-size: clamp(46px, 6vw, 84px); font-weight: 900; letter-spacing: -.06em; line-height: .94; text-wrap: balance; }
.privacy-page .legal-subtitle { margin: 0 0 28px; color: var(--brand-muted, #657068); font-size: 13px; }
.privacy-page .legal-intro { max-width: none; margin: 0; padding: 0 0 0 20px; border-left: 3px solid var(--emerald); background: transparent; color: var(--ink); font-size: 17px; line-height: 1.65; }
.privacy-page .legal-layout { display: grid; grid-template-columns: minmax(190px, 240px) minmax(0, 1fr); gap: clamp(44px, 7vw, 112px); padding-top: 60px; }
.privacy-page .legal-index { align-self: start; position: sticky; top: 112px; display: grid; gap: 12px; }
.privacy-page .legal-index p { margin: 0 0 8px; }
.privacy-page .legal-index a { color: #657068; font-size: 12px; font-weight: 700; text-decoration: none; }
.privacy-page .legal-index a:hover { color: var(--emerald); }
.privacy-page .legal-content { min-width: 0; display: grid; gap: 52px; }
.privacy-page .legal-section { scroll-margin-top: 112px; padding: 0 0 42px; background: transparent; border: 0; border-bottom: 1px solid rgba(17, 23, 19, .28); }
.privacy-page .legal-section:last-child { padding-bottom: 0; border-bottom: 0; }
.privacy-page .legal-section h2 { margin: 0 0 20px; padding: 0; border: 0; color: var(--ink); font-size: clamp(22px, 2.2vw, 30px); font-weight: 900; letter-spacing: -.035em; line-height: 1.05; }
.privacy-page .legal-section h3 { margin: 24px 0 10px; color: var(--ink); font-size: 15px; font-weight: 900; letter-spacing: 0; text-transform: none; }
.privacy-page .legal-section p { max-width: none; margin: 0 0 16px; color: #39423c; font-size: 15px; line-height: 1.8; }
.privacy-page .legal-section p:last-child { margin-bottom: 0; }
.privacy-page .legal-section ul { max-width: none; margin: 14px 0 0; padding-left: 24px; list-style: disc; }
.privacy-page .legal-section li { margin-bottom: 9px; padding-left: 6px; color: #39423c; font-size: 15px; line-height: 1.75; }
.privacy-page .legal-section li:last-child { margin-bottom: 0; }
.privacy-page .legal-section strong { color: var(--ink); font-weight: 800; }
.privacy-page .legal-section a { color: var(--emerald); text-decoration: underline; text-underline-offset: 3px; }
.privacy-page .contact-box { margin-top: 18px; padding: 20px 24px; border: 1px solid var(--ink); background: #f0f8f4; }
.privacy-page .contact-box p { margin-bottom: 6px !important; }
@media (max-width: 820px) { .privacy-shell { width: min(100% - 32px, 1440px); }.privacy-page .legal-layout { grid-template-columns: 1fr; gap: 42px; }.privacy-page .legal-index { position: static; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 22px; padding-bottom: 24px; border-bottom: 1px solid var(--ink); }.privacy-page .legal-index p { grid-column: 1 / -1; } }
@media (max-width: 560px) { .privacy-shell { width: min(100% - 24px, 1440px); }.privacy-briefing-inner { grid-template-columns: 1fr; gap: 6px; padding-block: 10px; }.privacy-container { padding-block: 44px 68px; }.privacy-page .legal-header h1 { font-size: clamp(42px, 13vw, 60px); }.privacy-page .legal-intro { padding-left: 14px; font-size: 16px; }.privacy-page .legal-layout { padding-top: 42px; }.privacy-page .legal-index { grid-template-columns: 1fr; }.privacy-page .legal-section { padding-bottom: 34px; }.privacy-page .legal-section p, .privacy-page .legal-section li { font-size: 14px; } }
@media (prefers-reduced-motion: reduce) { .privacy-page * { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
</style>
