<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import Swal from 'sweetalert2';

const page = usePage();
const user = computed(() => page.props.auth?.user);

const form = ref({
  name: user.value?.name || '',
  email: user.value?.email || '',
  category: 'Riset & Redaksi',
  subject: '',
  message: '',
});

const isSubmitting = ref(false);

const openLogin = () => {
  router.visit('/login');
};

const handleSubmit = () => {
  if (!form.value.name || !form.value.email || !form.value.message) {
    Swal.fire({
      icon: 'warning',
      title: 'Formulir Belum Lengkap',
      text: 'Harap lengkapi nama, email, dan pesan Anda sebelum mengirim.',
      confirmButtonColor: '#10b981',
    });
    return;
  }

  isSubmitting.value = true;
  setTimeout(() => {
    isSubmitting.value = false;
    Swal.fire({
      icon: 'success',
      title: 'Pesan Terkirim',
      text: 'Terima kasih telah menghubungi Avenir Research. Tim kami akan meninjau pesan Anda dan merespons dalam 1 hari kerja bursa.',
      confirmButtonColor: '#10b981',
    });
    form.value.subject = '';
    form.value.message = '';
  }, 600);
};
</script>

<template>
  <Head>
    <title>Kontak Kami | Avenir Research</title>
    <meta name="description" content="Hubungi tim riset dan redaksi Avenir Research untuk pertanyaan riset ekuitas, kerja sama institusional, bantuan langganan, dan korespondensi." />
    <meta property="og:title" content="Kontak Kami | Avenir Research" />
    <meta property="og:description" content="Hubungi tim riset dan redaksi Avenir Research untuk pertanyaan riset ekuitas dan kerja sama." />
    <meta property="og:type" content="website" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
    <component :is="'script'" type="application/ld+json">
      {
        "@context": "https://schema.org",
        "@type": "ContactPage",
        "name": "Kontak Avenir Research",
        "url": "https://researchavenir.com/kontak",
        "isPartOf": {
          "@type": "WebSite",
          "name": "Avenir Research",
          "url": "https://researchavenir.com"
        }
      }
    </component>
  </Head>

  <div class="avenir-v2 contact-page">
    <a href="#contact-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="contact" @auth-request="openLogin" />

    <main id="contact-main" tabindex="-1">
      <!-- Briefing Strip -->
      <section class="briefing-strip" aria-label="Informasi Kontak">
        <div class="shell briefing-inner">
          <strong>AVENIR RESEARCH DESK</strong>
          <span>Korespondensi resmi, pertanyaan data riset ekuitas, dan layanan pelanggan.</span>
          <a href="#inquiry-form">Kirim pesan &darr;</a>
        </div>
      </section>

      <!-- Hero Header -->
      <section class="contact-hero shell">
        <div class="hero-box">
          <p class="eyebrow">HUBUNGI KAMI</p>
          <h1>Komunikasi terbuka, riset terpercaya.</h1>
          <p class="hero-desc">
            Kami menyambut pertanyaan analisis, masukan data emiten, peluang kerja sama kelembagaan, serta korespondensi editorial dengan keterbukaan dan integritas penuh.
          </p>
        </div>
      </section>

      <!-- Contact Info Cards & Form Grid -->
      <section class="shell contact-grid-section">
        <div class="contact-columns">
          
          <!-- Column Left: Official Channels -->
          <div class="channels-column">
            <h2 class="column-title">Saluran Komunikasi Resmi</h2>
            <p class="column-desc">
              Silakan pilih saluran yang paling sesuai dengan kebutuhan informasi atau korespondensi Anda:
            </p>

            <div class="channel-cards">
              <!-- Card 1: Redaksi & Riset -->
              <div class="channel-card">
                <div class="card-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                    <polyline points="22,6 12,13 2,6"/>
                  </svg>
                </div>
                <div class="card-body">
                  <h3>Meja Redaksi &amp; Analisis</h3>
                  <p>Koreksi data, tanggapan riset, dan korespondensi analis.</p>
                  <a href="mailto:editorial@researchavenir.com" class="channel-link">editorial@researchavenir.com</a>
                </div>
              </div>

              <!-- Card 2: Administrasi & Kemitraan -->
              <div class="channel-card">
                <div class="card-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="8.5" cy="7" r="4"/>
                    <polyline points="17 11 19 13 23 9"/>
                  </svg>
                </div>
                <div class="card-body">
                  <h3>Kemitraan &amp; Umum</h3>
                  <p>Kerja sama korporasi, program kontributor, dan media.</p>
                  <a href="mailto:admin@researchavenir.com" class="channel-link">admin@researchavenir.com</a>
                </div>
              </div>

              <!-- Card 3: Layanan Pelanggan & Akun -->
              <div class="channel-card">
                <div class="card-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="2" y="4" width="20" height="16" rx="2"/>
                    <path d="M7 15h0M2 9.5h20"/>
                  </svg>
                </div>
                <div class="card-body">
                  <h3>Dukungan Langganan &amp; Akun</h3>
                  <p>Bantuan aktivasi paket Pro, verifikasi pembayaran, dan akun.</p>
                  <a href="mailto:support@researchavenir.com" class="channel-link">support@researchavenir.com</a>
                </div>
              </div>

              <!-- Card 4: Badan Usaha & Domisili -->
              <div class="channel-card">
                <div class="card-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                  </svg>
                </div>
                <div class="card-body">
                  <h3>Kantor Operasional</h3>
                  <p><strong>PT Avenir Fortuna Corporindo</strong></p>
                  <p class="address-text">Jakarta, Indonesia</p>
                  <p class="hours-text">Jam Operasional: Senin &ndash; Jumat, 08:30 &ndash; 17:30 WIB (Hari Kerja Bursa Efek Indonesia)</p>
                </div>
              </div>
            </div>
          </div>

          <!-- Column Right: Inquiry Form -->
          <div id="inquiry-form" class="form-column">
            <div class="form-box">
              <h2 class="form-title">Kirim Pesan Langsung</h2>
              <p class="form-subtitle">
                Isi formulir di bawah ini untuk terhubung langsung dengan tim kami.
              </p>

              <form @submit.prevent="handleSubmit" class="styled-form">
                <div class="field-group">
                  <label for="contact-name">Nama Lengkap <span class="required">*</span></label>
                  <input
                    id="contact-name"
                    v-model="form.name"
                    type="text"
                    required
                    placeholder="Nama Anda atau institusi"
                    class="form-input"
                  />
                </div>

                <div class="field-group">
                  <label for="contact-email">Alamat Email <span class="required">*</span></label>
                  <input
                    id="contact-email"
                    v-model="form.email"
                    type="email"
                    required
                    placeholder="nama@perusahaan.com"
                    class="form-input"
                  />
                </div>

                <div class="field-group">
                  <label for="contact-category">Topik Pertanyaan</label>
                  <select id="contact-category" v-model="form.category" class="form-select">
                    <option value="Riset & Redaksi">Pertanyaan Riset / Editorial Desk</option>
                    <option value="Kemitraan">Kemitraan Institusi / Media</option>
                    <option value="Langganan & Akun">Dukungan Langganan &amp; Akun</option>
                    <option value="Lainnya">Lainnya</option>
                  </select>
                </div>

                <div class="field-group">
                  <label for="contact-subject">Subjek</label>
                  <input
                    id="contact-subject"
                    v-model="form.subject"
                    type="text"
                    placeholder="Ringkasan topik atau judul riset"
                    class="form-input"
                  />
                </div>

                <div class="field-group">
                  <label for="contact-message">Pesan / Uraian Pertanyaan <span class="required">*</span></label>
                  <textarea
                    id="contact-message"
                    v-model="form.message"
                    rows="5"
                    required
                    placeholder="Tuliskan pertanyaan, masukan data, atau konteks kerja sama Anda secara jelas..."
                    class="form-textarea"
                  ></textarea>
                </div>

                <button type="submit" :disabled="isSubmitting" class="submit-button">
                  <span v-if="isSubmitting">Mengirimkan Pesan...</span>
                  <span v-else>Kirim Pesan &rarr;</span>
                </button>
              </form>
            </div>
          </div>

        </div>
      </section>

      <!-- Quick Links Strip -->
      <section class="shell quick-links-strip">
        <div class="links-box">
          <p>Butuh informasi lebih lanjut mengenai tata kelola dan pedoman kami?</p>
          <div class="strip-links">
            <Link href="/tentang">Tentang Kami</Link>
            <Link href="/privacy-policy">Kebijakan Privasi</Link>
            <Link href="/syarat-penggunaan">Syarat &amp; Ketentuan</Link>
            <Link href="/disclaimer">Penafian Risiko</Link>
            <Link href="/kode-etik-analis">Kode Etik Analis</Link>
          </div>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }

.contact-page {
  --emerald: var(--brand-accent, #1C3327);
  --emerald-hover: var(--brand-primary, #1C3327);
  --primary: var(--brand-primary, #1C3327);
  --primary-ink: var(--brand-primary-ink, #FFFFFF);
  --ink: var(--brand-ink, #111713);
  --paper: var(--brand-paper, #F5F8F6);
  --surface: var(--brand-surface, #FFFFFF);
  --soft: var(--brand-soft, #E8EFEA);
  --border: var(--brand-border, #D0DDD6);
  --muted: var(--brand-muted, #5C6B62);
  min-height: 100dvh;
  background: var(--paper);
  color: var(--ink);
  font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  font-size: 16px;
  line-height: 1.6;
}

.shell {
  width: min(100% - 48px, 1440px);
  margin-inline: auto;
}

.briefing-strip {
  background: #0D1913;
  color: #F5F8F6;
}
.briefing-inner {
  min-height: 46px;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 20px;
  font-size: 12px;
}
.briefing-inner > strong {
  color: #5CD69C;
  letter-spacing: .1em;
}
.briefing-inner a {
  color: #5CD69C;
  font-weight: 800;
  text-decoration: none;
}
.briefing-inner a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}

.contact-hero {
  padding: 60px 0 40px;
  border-bottom: 2px solid var(--ink);
}
.eyebrow {
  margin: 0 0 16px;
  color: var(--emerald);
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .14em;
}
.contact-hero h1 {
  font-size: clamp(34px, 4.5vw, 60px);
  font-weight: 900;
  letter-spacing: -.04em;
  line-height: 1.05;
  margin: 0 0 20px;
}
.hero-desc {
  max-width: 68ch;
  font-size: 17px;
  color: var(--muted);
  line-height: 1.65;
  margin: 0;
}

.contact-grid-section {
  padding: 50px 0 70px;
}
.contact-columns {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
  gap: 60px;
}

.column-title {
  font-size: 24px;
  font-weight: 800;
  letter-spacing: -.02em;
  margin: 0 0 10px;
}
.column-desc {
  font-size: 14px;
  color: var(--muted);
  margin: 0 0 32px;
}

.channel-cards {
  display: grid;
  gap: 20px;
}
.channel-card {
  display: flex;
  gap: 20px;
  padding: 24px;
  border: 1px solid var(--border);
  background: var(--surface);
  transition: border-color .2s ease;
}
.channel-card:hover {
  border-color: var(--emerald);
}
.card-icon {
  flex-shrink: 0;
  width: 44px;
  height: 44px;
  background: var(--soft);
  color: var(--emerald);
  display: flex;
  align-items: center;
  justify-content: center;
}
.card-body h3 {
  font-size: 16px;
  font-weight: 750;
  margin: 0 0 6px;
}
.card-body p {
  font-size: 13px;
  color: var(--muted);
  margin: 0 0 8px;
  line-height: 1.5;
}
.channel-link {
  font-size: 14px;
  font-weight: 700;
  color: var(--emerald);
  text-decoration: none;
}
.channel-link:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}
.address-text {
  font-weight: 600;
  color: var(--ink) !important;
}
.hours-text {
  font-size: 12px !important;
  color: #64748b !important;
  margin-top: 6px !important;
}

.form-box {
  padding: 36px;
  border: 2px solid var(--border);
  background: var(--surface);
}
.form-title {
  font-size: 24px;
  font-weight: 800;
  letter-spacing: -.02em;
  margin: 0 0 8px;
}
.form-subtitle {
  font-size: 13px;
  color: var(--muted);
  margin: 0 0 28px;
}

.styled-form {
  display: grid;
  gap: 20px;
}
.field-group {
  display: grid;
  gap: 6px;
}
.field-group label {
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .08em;
  color: var(--ink);
}
.required {
  color: var(--status-down, #dc2626);
}
.form-input, .form-select, .form-textarea {
  width: 100%;
  padding: 12px 14px;
  font-size: 14px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--ink);
  outline: none;
  transition: border-color .15s ease;
  box-sizing: border-box;
}
.form-input:focus, .form-select:focus, .form-textarea:focus {
  border-color: var(--brand-focus, var(--emerald));
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--brand-focus, #1C3327) 20%, transparent);
}
.submit-button {
  background: var(--primary);
  color: var(--primary-ink);
  border: none;
  padding: 14px 24px;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  letter-spacing: .05em;
  transition: background .2s ease, color .2s ease;
  margin-top: 8px;
}
.submit-button:hover:not(:disabled) {
  background: var(--ink);
  color: var(--paper);
}
.submit-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.quick-links-strip {
  padding-bottom: 60px;
}
.links-box {
  padding: 24px 32px;
  background: var(--soft);
  border-left: 4px solid var(--emerald);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  font-size: 13px;
}
.links-box p {
  margin: 0;
  color: #334155;
  font-weight: 600;
}
.strip-links {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}
.strip-links a {
  color: var(--emerald);
  text-decoration: none;
  font-weight: 700;
}
.strip-links a:hover {
  text-decoration: underline;
}

@media (max-width: 900px) {
  .contact-columns {
    grid-template-columns: 1fr;
    gap: 40px;
  }
  .form-box {
    padding: 24px;
  }
}
</style>
