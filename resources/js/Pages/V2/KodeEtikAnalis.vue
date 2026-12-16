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
        <title>Kode Etik Analis & Pedoman Riset | Avenir Research</title>
        <meta name="description" content="Kode Etik Analis dan Pedoman Riset Avenir Research. Standar integritas, independensi, pengungkapan benturan kepentingan (position disclosure), dan tata kelola analisis pasar modal." />
        <meta name="robots" content="index, follow" />
        <link rel="canonical" :href="'https://researchavenir.com/kode-etik-analis'" />
        <meta property="og:title" content="Kode Etik Analis & Pedoman Riset | Avenir Research" />
        <meta property="og:description" content="Standar integritas, transparansi metodologi, dan pengungkapan benturan kepentingan analis di platform Avenir Research." />
        <meta property="og:type" content="website" />
        <meta name="language" content="id-ID" />
    </Head>

    <div class="avenir-v2 privacy-page">
        <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
        <Navbar :user="user" @auth-request="openAuth" />
        <section class="privacy-briefing" aria-label="Dokumen tata kelola Avenir Research">
            <div class="privacy-shell privacy-briefing-inner">
                <strong>TATA KELOLA RISET</strong>
                <span>Standar integritas profesional & kode etik analis Avenir Research.</span>
                <Link href="/disclaimer">Penafian risiko</Link>
            </div>
        </section>

        <main id="public-main" tabindex="-1" class="privacy-shell privacy-container">
            <div class="legal-header">
                <p class="legal-eyebrow">INTEGRITAS & TATA KELOLA</p>
                <h1>Kode Etik Analis</h1>
                <p class="legal-subtitle">
                    Terakhir diperbarui: <strong>{{ lastUpdated }}</strong>
                </p>
                <p class="legal-intro">
                    Avenir Research (PT Avenir Fortuna Corporindo) berkomitmen menjunjung tinggi standar etika tertinggi dalam penerbitan riset ekuitas dan analisis pasar modal.
                    Dokumen <strong>Kode Etik Analis</strong> ini mengikat seluruh analis internal, Mitra Analis, periset independen, dan kontributor yang mempublikasikan karya analisis di platform
                    <strong>researchavenir.com</strong>.
                </p>
            </div>

            <div class="legal-layout">
                <aside class="legal-index" aria-label="Daftar isi">
                    <p>DALAM DOKUMEN INI</p>
                    <a href="#integritas-profesional">Integritas profesional</a>
                    <a href="#independensi-riset">Independensi riset</a>
                    <a href="#pengungkapan-posisi">Pengungkapan posisi saham</a>
                    <a href="#larangan-manipulasi">Larangan manipulasi</a>
                    <a href="#standar-metodologi">Standar metodologi</a>
                    <a href="#orisinalitas-karya">Orisinalitas & hak cipta</a>
                    <a href="#kepatuhan-skema-mitra">Kepatuhan mitra pool</a>
                    <a href="#kepatuhan-regulasi">Kepatuhan regulasi OJK</a>
                    <a href="#sanksi-pelanggaran">Sanksi & pelaporan</a>
                    <a href="#hubungi">Hubungi kami</a>
                </aside>

                <div class="legal-content">
                    <section id="integritas-profesional" class="legal-section">
                        <h2>1. Integritas & Kejujuran Profesional</h2>
                        <p>Setiap analis dan kontributor wajib menjunjung tinggi nilai kejujuran, ketelitian, dan kehati-hatian (*due diligence*) dalam setiap analisis yang disusun:</p>
                        <ul>
                            <li>Menyajikan analisis yang berakar pada fakta material, data publik terverifikasi, dan pertimbangan logika bisnis yang rasional.</li>
                            <li>Membedakan secara tegas antara <strong>fakta historis</strong> (seperti realisasi laba rugi, neraca *audited*, atau aksi korporasi resmi) dengan <strong>asumsi proyeksi / opini analitis</strong>.</li>
                            <li>Menghindari pernyataan berlebihan, klaim kepastian keuntungan (*guaranteed return*), atau narasi hiperbolis yang dapat menyesatkan pembaca.</li>
                        </ul>
                    </section>

                    <section id="independensi-riset" class="legal-section">
                        <h2>2. Independensi & Objektivitas Analisis</h2>
                        <p>Objektivitas adalah fondasi utama kepercayaan komunitas investor terhadap publikasi Avenir Research. Analis wajib menjaga kemandirian berpikir dan bebas dari segala bentuk intervensi pihak luar:</p>
                        <ul>
                            <li>Dilarang menerima kompensasi, gratifikasi, fasilitas khusus, atau imbalan materiil dari emiten, sindikasi promotor pasar, atau pihak berkepentingan dengan tujuan memengaruhi arah ulasan atau target harga.</li>
                            <li>Dilarang menerbitkan riset pesanan berselubung (*paid promotional pump*) tanpa deklarasi terbuka sebagai konten bersponsor.</li>
                            <li>Analisis harus merefleksikan murni pandangan profesional analis berdasarkan kerangka valuasi fundamental dan evaluasi risiko yang terukur.</li>
                        </ul>
                    </section>

                    <section id="pengungkapan-posisi" class="legal-section">
                        <h2>3. Kewajiban Pengungkapan Posisi Kepemilikan (Position Disclosure)</h2>
                        <p>Guna mencegah benturan kepentingan (*conflict of interest*), seluruh analis internal maupun Mitra Analis wajib mendeklarasikan status kepemilikan efek yang dianalisis:</p>
                        <ul>
                            <li><strong>Pengungkapan Terbuka:</strong> Analis wajib menyatakan apakah memiliki posisi kepemilikan saham (*holding/long/short*), baik langsung maupun tidak langsung melalui rekening afiliasi, pada emiten yang sedang diulas pada saat riset diterbitkan.</li>
                            <li><strong>Transparansi Afiliasi:</strong> Mengungkapkan jika memiliki hubungan kontraktual, afiliasi bisnis, atau peran konsultan pada emiten yang bersangkutan.</li>
                            <li>Deklarasi kepemilikan ditampilkan secara transparan pada catatan kaki (*disclosure footer*) naskah publikasi riset terkait.</li>
                        </ul>
                    </section>

                    <section id="larangan-manipulasi" class="legal-section">
                        <h2>4. Larangan Manipulasi Pasar & Praktik Front-Running</h2>
                        <p>Avenir Research menerapkan kebijakan tanpa toleransi (*zero tolerance*) terhadap praktik perdagangan yang merusak integritas pasar modal:</p>
                        <ul>
                            <li><strong>Larangan Front-Running:</strong> Analis dilarang keras membeli atau menjual saham emiten sesaat sebelum laporan riset diterbitkan dengan tujuan memanfaatkan pergerakan harga yang dipicu oleh rilis riset tersebut.</li>
                            <li><strong>Larangan Pom-Pom & Skema Pump-and-Dump:</strong> Dilarang mengunggah opini untuk merekayasa likuiditas semu atau memfasilitasi pihak tertentu melepas posisi di harga tinggi (*exit liquidity*).</li>
                            <li><strong>Larangan Penyebaran Rumor Tanpa Dasar:</strong> Dilarang menyebarkan spekulasi, rumor merger/akuisisi yang tidak berdasar keterbukaan informasi resmi (*unverified material non-public rumors*).</li>
                        </ul>
                    </section>

                    <section id="standar-metodologi" class="legal-section">
                        <h2>5. Standar Metodologi & Kualitas Data</h2>
                        <p>Setiap laporan ekuitas yang diterbitkan di Katalog Riset wajib memenuhi standar metodologis yang dapat dipertanggungjawabkan:</p>
                        <ul>
                            <li><strong>Sumber Data Resmi:</strong> Mengutamakan data dari laporan keuangan yang diaudit (*audited financial statements*), laporan interim resmi IDX, keterbukaan informasi OJK/BEI, dan rilis perusahaan resmi.</li>
                            <li><strong>Model Finansial yang Masuk Akal:</strong> Penggunaan metode valuasi (Discounted Cash Flow, P/E, P/B, EV/EBITDA, Dividend Discount Model) harus menyertakan asumsi yang logis (*cost of capital*, tingkat pertumbuhan terminal, margin normalisasi).</li>
                            <li><strong>Ulasan Skenario & Risiko:</strong> Setiap target harga wajib dilengkapi dengan analisis skenario (misalnya *Bull, Base, Bear case*) serta identifikasi faktor risiko kunci yang dapat membatalkan tesis investasi.</li>
                        </ul>
                    </section>

                    <section id="orisinalitas-karya" class="legal-section">
                        <h2>6. Orisinalitas Karya & Perlindungan Hak Cipta</h2>
                        <p>Intelektualitas dan orisinalitas merupakan syarat mutlak setiap artikel dan riset di Avenir:</p>
                        <ul>
                            <li>Naskah yang diajukan harus merupakan karya orisinal hasil pemikiran dan penyusunan analis sendiri.</li>
                            <li><strong>Larangan Plagiarisme:</strong> Dilarang menyalin, memparafrase secara tidak sah, atau mengambil model finansial milik analis sekuritas lain tanpa atribusi dan sitasi sumber yang jelas.</li>
                            <li>Grafik, tabel, dan data olahan pihak ketiga wajib menyertakan kredit sumber rujukan.</li>
                        </ul>
                    </section>

                    <section id="kepatuhan-skema-mitra" class="legal-section">
                        <h2>7. Kepatuhan Skema Avenir Mitra Pool</h2>
                        <p>Skema remunerasi bagi Mitra Analis diatur dengan prinsip kepatuhan hukum yang ketat:</p>
                        <ul>
                            <li>Bagi hasil dari **Avenir Mitra Pool** adalah kompensasi royalti hak cipta atas keterbacaan konten edukasi/riset intelektual (*reading time & bookmark engagement*).</li>
                            <li>Bukan merupakan komisi perantara transaksi saham, pembagian keuntungan investasi (*profit sharing* portofolio), atau imbalan jasa penasihat perorangan.</li>
                            <li>Mitra dilarang menjanjikan skema titip dana atau jasa pengelolaan modal kepada sesama anggota pembaca Avenir Research.</li>
                        </ul>
                    </section>

                    <section id="kepatuhan-regulasi" class="legal-section">
                        <h2>8. Kepatuhan terhadap Regulasi Pasar Modal</h2>
                        <p>Seluruh praktisi dan kontributor riset diharapkan memahami dan mematuhi kerangka hukum pasar modal Indonesia, termasuk namun tidak terbatas pada:</p>
                        <ul>
                            <li>Undang-Undang Republik Indonesia Nomor 8 Tahun 1995 tentang Pasar Modal (serta perubahannya dalam UU P2SK).</li>
                            <li>Peraturan Otoritas Jasa Keuangan (POJK) terkait perilaku perantara perdagangan efek, keterbukaan informasi, dan larangan manipulasi pasar.</li>
                            <li>Standar etika asosiasi profesi analis efek (seperti CSA Institute / Asosiasi Analis Efek Indonesia / CFA Institute Code of Ethics).</li>
                        </ul>
                    </section>

                    <section id="sanksi-pelanggaran" class="legal-section">
                        <h2>9. Penegakan Etika & Sanksi Pelanggaran</h2>
                        <p>Avenir Research menjalankan proses tinjauan editorial berkala terhadap seluruh naskah yang diterbitkan. Apabila ditemukan pelanggaran terhadap Kode Etik Analis ini, tim Editorial dan Kepatuhan Avenir berhak mengambil tindakan tegas:</p>
                        <ul>
                            <li>Pencabutan (*take-down*) atau revisi wajib atas artikel/riset yang bermasalah.</li>
                            <li>Penangguhan hingga penutupan permanen akun Mitra Analis.</li>
                            <li>Pembekuan hak bagi hasil Mitra Pool yang bersumber dari konten terindikasi manipulasi.</li>
                            <li>Pemberitahuan kepada publik jika pelanggaran berpotensi merugikan integritas komunitas pembaca.</li>
                        </ul>
                    </section>

                    <section id="hubungi" class="legal-section">
                        <h2>10. Pelaporan Pelanggaran & Hubungi Kami</h2>
                        <p>Untuk melaporkan indikasi pelanggaran kode etik, konflik kepentingan terselubung, atau plagiarisme riset, Anda dapat menghubungi meja kepatuhan kami:</p>
                        <div class="contact-box">
                            <p><strong>PT Avenir Fortuna Corporindo</strong></p>
                            <p>Meja Kepatuhan: <a href="mailto:compliance@researchavenir.com">compliance@researchavenir.com</a></p>
                            <p>Informasi Umum: <a href="mailto:info@researchavenir.com">info@researchavenir.com</a></p>
                            <p>Website: <a href="https://researchavenir.com">researchavenir.com</a></p>
                            <p>Instagram: <a href="https://www.instagram.com/avenir_research/">avenir_research</a></p>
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
