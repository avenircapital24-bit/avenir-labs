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
        <title>Kebijakan Privasi | Avenir Research</title>
        <meta name="description" content="Kebijakan privasi Avenir Research menjelaskan bagaimana kami mengumpulkan, menggunakan, dan melindungi data pribadi Anda serta penggunaan cookies dan layanan iklan Google AdSense." />
        <meta name="robots" content="index, follow" />
        <link rel="canonical" :href="'https://researchavenir.com/privacy-policy'" />
        <meta property="og:title" content="Kebijakan Privasi | Avenir Research" />
        <meta property="og:description" content="Kebijakan privasi Avenir Research: pengumpulan data, cookies, dan layanan iklan." />
        <meta property="og:type" content="website" />
        <meta name="language" content="id-ID" />
    </Head>

    <div class="avenir-v2 privacy-page">
        <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
        <Navbar :user="user" @auth-request="openAuth" />
        <section class="privacy-briefing" aria-label="Dokumen hukum Avenir Research">
            <div class="privacy-shell privacy-briefing-inner">
                <strong>DOKUMEN HUKUM</strong>
                <span>Perlindungan data dan privasi pengguna Avenir Research.</span>
                <Link href="/syarat-penggunaan">Syarat penggunaan</Link>
            </div>
        </section>

        <main id="public-main" tabindex="-1" class="privacy-shell privacy-container">
                <div class="legal-header">
                    <p class="legal-eyebrow">KEBIJAKAN PRIVASI</p>
                    <h1>Kebijakan Privasi</h1>
                    <p class="legal-subtitle">
                        Terakhir diperbarui: <strong>{{ lastUpdated }}</strong>
                    </p>
                    <p class="legal-intro">
                        Avenir Research (PT Avenir Fortuna Corporindo) berkomitmen untuk melindungi privasi Anda.
                        Kebijakan ini menjelaskan informasi apa yang kami kumpulkan, bagaimana kami menggunakannya,
                        dan hak-hak Anda terkait data pribadi Anda saat menggunakan layanan di
                        <strong>researchavenir.com</strong>.
                    </p>
                </div>

                <div class="legal-layout">
                    <aside class="legal-index" aria-label="Daftar isi">
                        <p>DALAM DOKUMEN INI</p>
                        <a href="#informasi">Informasi yang dikumpulkan</a>
                        <a href="#cookies">Penggunaan cookies</a>
                        <a href="#iklan">Iklan pihak ketiga</a>
                        <a href="#penggunaan">Penggunaan informasi</a>
                        <a href="#berbagi">Berbagi data</a>
                        <a href="#keamanan">Keamanan data</a>
                        <a href="#hak">Hak pengguna</a>
                        <a href="#penyimpanan">Penyimpanan data</a>
                        <a href="#pihak-ketiga">Layanan pihak ketiga</a>
                        <a href="#perubahan">Perubahan kebijakan</a>
                        <a href="#hubungi">Hubungi kami</a>
                    </aside>
                    <div class="legal-content">

                    <section id="informasi" class="legal-section">
                        <h2>1. Informasi yang Kami Kumpulkan</h2>
                        <p>Kami mengumpulkan beberapa jenis informasi untuk menyediakan dan meningkatkan layanan kami:</p>

                        <h3>a. Informasi yang Anda Berikan Langsung</h3>
                        <ul>
                            <li><strong>Data Akun:</strong> Nama lengkap, alamat email, dan kata sandi saat mendaftar.</li>
                            <li><strong>Data Pembayaran:</strong> Kami tidak menyimpan data kartu kredit/debit. Transaksi diproses oleh penyedia pembayaran pihak ketiga yang terotorisasi.</li>
                            <li><strong>Komentar & Interaksi:</strong> Komentar, suka (like), dan aktivitas interaksi Anda di platform.</li>
                        </ul>

                        <h3>b. Informasi yang Dikumpulkan Secara Otomatis</h3>
                        <ul>
                            <li><strong>Log Data:</strong> Alamat IP, jenis browser, halaman yang dikunjungi, waktu kunjungan, dan data teknis lainnya.</li>
                            <li><strong>Cookies:</strong> File kecil yang disimpan di perangkat Anda untuk mengidentifikasi sesi dan preferensi pengguna.</li>
                            <li><strong>Data Penggunaan:</strong> Halaman yang dilihat, tautan yang diklik, dan waktu yang dihabiskan di platform.</li>
                        </ul>
                    </section>

                    <section id="cookies" class="legal-section">
                        <h2>2. Penggunaan Cookies</h2>
                        <p>Kami menggunakan cookies untuk keperluan berikut:</p>
                        <ul>
                            <li><strong>Cookies Esensial:</strong> Diperlukan untuk fungsi dasar website seperti login dan keamanan sesi.</li>
                            <li><strong>Cookies Analitik:</strong> Membantu kami memahami cara pengunjung menggunakan website (misalnya Google Analytics).</li>
                            <li><strong>Cookies Iklan (Google AdSense):</strong> Google AdSense menggunakan cookies untuk menampilkan iklan yang relevan berdasarkan kunjungan Anda sebelumnya ke website ini dan website lain. Anda dapat memilih keluar dari personalisasi iklan melalui <a href="https://www.google.com/settings/ads" target="_blank" rel="nofollow noopener">Pengaturan Iklan Google</a>.</li>
                        </ul>
                        <p>Anda dapat menonaktifkan cookies melalui pengaturan browser Anda, namun ini dapat mempengaruhi fungsi website.</p>
                    </section>

                    <section id="iklan" class="legal-section">
                        <h2>3. Google AdSense dan Iklan Pihak Ketiga</h2>
                        <p>
                            Website ini menggunakan <strong>Google AdSense</strong> untuk menampilkan iklan. Google AdSense menggunakan cookies DART untuk menampilkan iklan kepada pengunjung berdasarkan minat dan kunjungan sebelumnya.
                        </p>
                        <p>
                            Vendor pihak ketiga, termasuk Google, menggunakan cookies untuk menayangkan iklan berdasarkan kunjungan sebelumnya pengguna ke website ini atau website lainnya. Pengguna dapat memilih keluar dari penggunaan cookies DART dengan mengunjungi <a href="https://policies.google.com/technologies/ads" target="_blank" rel="nofollow noopener">halaman kebijakan iklan Google</a>.
                        </p>
                        <p>
                            Kami mengikuti <a href="https://support.google.com/adspolicy" target="_blank" rel="nofollow noopener">Kebijakan Program Google AdSense</a> dalam menampilkan iklan di platform kami.
                        </p>
                    </section>

                    <section id="penggunaan" class="legal-section">
                        <h2>4. Bagaimana Kami Menggunakan Informasi Anda</h2>
                        <p>Informasi yang kami kumpulkan digunakan untuk:</p>
                        <ul>
                            <li>Menyediakan, mengoperasikan, dan meningkatkan layanan Avenir Research.</li>
                            <li>Mengelola akun dan langganan Anda.</li>
                            <li>Mengirimkan komunikasi terkait layanan (pembaruan, konfirmasi langganan).</li>
                            <li>Menganalisis penggunaan platform untuk meningkatkan pengalaman pengguna.</li>
                            <li>Memenuhi kewajiban hukum dan peraturan yang berlaku di Indonesia.</li>
                        </ul>
                        <p>Kami <strong>tidak menjual</strong> data pribadi Anda kepada pihak ketiga.</p>
                    </section>

                    <section id="berbagi" class="legal-section">
                        <h2>5. Berbagi Data dengan Pihak Ketiga</h2>
                        <p>Kami dapat membagikan informasi Anda kepada pihak ketiga terpercaya hanya dalam kondisi berikut:</p>
                        <ul>
                            <li><strong>Penyedia Layanan:</strong> Pihak yang membantu operasional platform (hosting, pembayaran, email) yang terikat perjanjian kerahasiaan.</li>
                            <li><strong>Kewajiban Hukum:</strong> Jika diwajibkan oleh hukum, peraturan, atau proses hukum yang berlaku.</li>
                            <li><strong>Perlindungan Hak:</strong> Untuk melindungi hak, properti, atau keselamatan Avenir Research dan pengguna kami.</li>
                        </ul>
                    </section>

                    <section id="keamanan" class="legal-section">
                        <h2>6. Keamanan Data</h2>
                        <p>
                            Kami menerapkan langkah-langkah keamanan teknis dan organisasional yang wajar untuk melindungi data pribadi Anda dari akses tidak sah, penggunaan yang salah, atau pengungkapan. Ini mencakup enkripsi HTTPS untuk semua transmisi data, penyimpanan kata sandi yang dienkripsi (hashed), dan akses database yang dibatasi.
                        </p>
                        <p>
                            Namun, tidak ada metode transmisi internet atau penyimpanan elektronik yang 100% aman. Kami tidak dapat menjamin keamanan absolut.
                        </p>
                    </section>

                    <section id="hak" class="legal-section">
                        <h2>7. Hak-Hak Anda</h2>
                        <p>Sebagai pengguna layanan kami, Anda memiliki hak untuk:</p>
                        <ul>
                            <li><strong>Akses:</strong> Meminta salinan data pribadi yang kami simpan tentang Anda.</li>
                            <li><strong>Koreksi:</strong> Meminta perbaikan data yang tidak akurat atau tidak lengkap.</li>
                            <li><strong>Penghapusan:</strong> Meminta penghapusan data pribadi Anda (dengan mempertimbangkan kewajiban hukum yang berlaku).</li>
                            <li><strong>Penarikan Persetujuan:</strong> Menarik persetujuan Anda untuk pemrosesan data kapan saja.</li>
                        </ul>
                        <p>Untuk menggunakan hak-hak ini, hubungi kami melalui email di bawah.</p>
                    </section>

                    <section id="penyimpanan" class="legal-section">
                        <h2>8. Penyimpanan Data</h2>
                        <p>
                            Kami menyimpan data pribadi Anda selama akun Anda aktif atau selama diperlukan untuk menyediakan layanan. Jika Anda menghapus akun, kami akan menghapus atau menganonimkan data Anda dalam waktu 30 hari, kecuali jika penyimpanan lebih lama diwajibkan oleh hukum.
                        </p>
                    </section>

                    <section id="pihak-ketiga" class="legal-section">
                        <h2>9. Layanan Pihak Ketiga</h2>
                        <p>Platform kami dapat berisi tautan ke website pihak ketiga. Kami tidak bertanggung jawab atas praktik privasi website tersebut. Kami mendorong Anda untuk membaca kebijakan privasi setiap website yang Anda kunjungi.</p>
                    </section>

                    <section id="perubahan" class="legal-section">
                        <h2>10. Perubahan Kebijakan Privasi</h2>
                        <p>
                            Kami dapat memperbarui Kebijakan Privasi ini dari waktu ke waktu. Perubahan signifikan akan diinformasikan melalui pemberitahuan di website atau email. Tanggal pembaruan terakhir selalu tercantum di bagian atas halaman ini.
                        </p>
                        <p>Dengan terus menggunakan layanan kami setelah perubahan diterbitkan, Anda menyetujui kebijakan yang telah diperbarui.</p>
                    </section>

                    <section id="hubungi" class="legal-section">
                        <h2>11. Hubungi Kami</h2>
                        <p>Jika Anda memiliki pertanyaan, kekhawatiran, atau permintaan terkait privasi Anda, silakan hubungi kami:</p>
                        <div class="contact-box">
                            <p><strong>PT Avenir Fortuna Corporindo</strong></p>
                            <p>Email: <a href="mailto:info@researchavenir.com">info@researchavenir.com</a></p>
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
