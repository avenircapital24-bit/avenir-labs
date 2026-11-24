<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, FileText, ImagePlus, LockKeyhole, Upload } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const photoPreview = ref(null);

const form = useForm({
  certification: '',
  certification_pdf: null,
  specializations: '',
  portfolio_link: '',
  portfolio_pdf: null,
  bank_name: '',
  bank_account_number: '',
  bank_account_name: '',
  profile_photo: null,
});

const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const fileName = (file) => file?.name ?? '';

const setFileError = (field, message) => {
  form.setError(field, message);
};

const handleProfilePhotoUpload = (event) => {
  const file = event.target.files?.[0] ?? null;

  if (photoPreview.value) {
    URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = null;
  }

  if (!file) {
    form.profile_photo = null;
    return;
  }

  if (file.size > 2 * 1024 * 1024) {
    setFileError('profile_photo', 'Ukuran foto maksimal 2 MB.');
    event.target.value = '';
    form.profile_photo = null;
    return;
  }

  form.clearErrors('profile_photo');
  form.profile_photo = file;
  photoPreview.value = URL.createObjectURL(file);
};

const handlePortfolioUpload = (event) => {
  const file = event.target.files?.[0] ?? null;

  if (!file) {
    form.portfolio_pdf = null;
    return;
  }

  if (file.type !== 'application/pdf') {
    setFileError('portfolio_pdf', 'Portofolio harus berupa file PDF.');
    event.target.value = '';
    form.portfolio_pdf = null;
    return;
  }

  if (file.size > 10 * 1024 * 1024) {
    setFileError('portfolio_pdf', 'Ukuran PDF maksimal 10 MB.');
    event.target.value = '';
    form.portfolio_pdf = null;
    return;
  }

  form.clearErrors('portfolio_pdf');
  form.portfolio_pdf = file;
};

const handleCertificationUpload = (event) => {
  const file = event.target.files?.[0] ?? null;

  if (!file) {
    form.certification_pdf = null;
    return;
  }

  if (file.type !== 'application/pdf') {
    setFileError('certification_pdf', 'Bukti sertifikasi harus berupa file PDF.');
    event.target.value = '';
    form.certification_pdf = null;
    return;
  }

  if (file.size > 5 * 1024 * 1024) {
    setFileError('certification_pdf', 'Ukuran PDF maksimal 5 MB.');
    event.target.value = '';
    form.certification_pdf = null;
    return;
  }

  form.clearErrors('certification_pdf');
  form.certification_pdf = file;
};

const submit = () => {
  let hasError = false;

  if (!form.certification_pdf) {
    form.setError('certification_pdf', 'Bukti sertifikasi wajib diunggah.');
    hasError = true;
  }
  if (!form.portfolio_link?.trim()) {
    form.setError('portfolio_link', 'Tautan portofolio wajib diisi.');
    hasError = true;
  }
  if (!form.portfolio_pdf) {
    form.setError('portfolio_pdf', 'PDF paper riset wajib diunggah.');
    hasError = true;
  }

  if (hasError) return;

  form.post(route('mitra.register.store'), {
    forceFormData: true,
    preserveScroll: true,
  });
};

onBeforeUnmount(() => {
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
});
</script>

<template>
  <Head>
    <title>Ajukan Profil Kontributor | Avenir Research</title>
    <meta name="description" content="Ajukan profil sebagai kontributor riset Avenir Research." />
  </Head>

  <div class="avenir-v2 partner-register-page">
    <a href="#partner-register-main" class="public-skip-link">Lewati ke formulir</a>
    <Navbar :user="user" active="contributor" @auth-request="openAuth" />

    <div class="context-strip">
      <div class="register-shell context-strip-inner">
        <strong>AVENIR CONTRIBUTOR DESK</strong>
        <span>Aplikasi untuk analis independen, periset sektor, dan penulis investasi.</span>
        <Link href="/mitra">Tentang program</Link>
      </div>
    </div>

    <main id="partner-register-main" tabindex="-1">
      <header class="register-shell register-intro">
        <Link href="/mitra" class="back-link">
          <ArrowLeft :size="15" aria-hidden="true" />
          Kembali ke halaman kontributor
        </Link>

        <div class="intro-grid">
          <div>
            <p class="page-label">PENGAJUAN KONTRIBUTOR</p>
            <h1>Ajukan profil dan karya terbaik Anda.</h1>
          </div>
          <p class="intro-copy">
            Isi data profesional, lampirkan contoh karya, dan lengkapi informasi pembayaran. Tim editorial akan meninjau aplikasi Anda dalam 5-7 hari kerja.
          </p>
        </div>
      </header>

      <section class="register-shell application-layout" aria-label="Formulir pengajuan kontributor">
        <aside class="application-guide" aria-label="Informasi proses seleksi">
          <div class="guide-block">
            <p class="guide-title">Yang perlu disiapkan</p>
            <ul>
              <li><Check :size="15" aria-hidden="true" /> Kredensial dan bidang keahlian</li>
              <li><Check :size="15" aria-hidden="true" /> Tautan portofolio atau PDF riset</li>
              <li><Check :size="15" aria-hidden="true" /> Rekening atas nama pribadi</li>
            </ul>
          </div>
          <div class="privacy-note">
            <LockKeyhole :size="18" aria-hidden="true" />
            <div>
              <strong>Data pembayaran bersifat privat.</strong>
              <p>Informasi rekening hanya digunakan untuk penyaluran bagi hasil kontributor.</p>
            </div>
          </div>
        </aside>

        <div class="application-form-wrap">
          <div v-if="form.errors.error" class="error-banner" role="alert">
            <strong>Pengajuan belum dapat dikirim.</strong>
            <span>{{ form.errors.error }}</span>
          </div>

          <form class="application-form" enctype="multipart/form-data" novalidate @submit.prevent="submit">
            <fieldset class="form-section">
              <legend>
                <span>Profil profesional</span>
                <small>Data ini akan menjadi dasar peninjauan profil Anda.</small>
              </legend>

              <div class="field-block field-span-2">
                <label for="profile_photo">Foto profil <span>Opsional</span></label>
                <div class="photo-upload-row">
                  <div class="photo-preview" aria-hidden="true">
                    <img v-if="photoPreview" :src="photoPreview" alt="" />
                    <ImagePlus v-else :size="24" />
                  </div>
                  <label class="file-control" for="profile_photo">
                    <Upload :size="16" aria-hidden="true" />
                    <span>{{ fileName(form.profile_photo) || 'Pilih foto profil' }}</span>
                    <small>JPG, PNG, atau WebP. Maksimal 2 MB.</small>
                  </label>
                  <input id="profile_photo" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" @change="handleProfilePhotoUpload" />
                </div>
                <p v-if="form.errors.profile_photo" class="field-error">{{ form.errors.profile_photo }}</p>
              </div>

              <div class="field-block">
                <label for="certification">Sertifikasi atau kualifikasi <b>*</b></label>
                <p class="field-help">Contoh: CFA, WPPE, WPEE, atau kualifikasi profesional lain.</p>
                <input id="certification" v-model="form.certification" type="text" required autocomplete="organization-title" placeholder="Masukkan kualifikasi Anda" :aria-invalid="Boolean(form.errors.certification)" :aria-describedby="form.errors.certification ? 'certification-error' : undefined" />
                <p v-if="form.errors.certification" id="certification-error" class="field-error">{{ form.errors.certification }}</p>
              </div>

              <div class="field-block">
                <label for="specializations">Bidang spesialisasi <b>*</b></label>
                <p class="field-help">Pisahkan beberapa bidang dengan koma.</p>
                <input id="specializations" v-model="form.specializations" type="text" required placeholder="Banking, consumer goods, valuation" :aria-invalid="Boolean(form.errors.specializations)" :aria-describedby="form.errors.specializations ? 'specializations-error' : undefined" />
                <p v-if="form.errors.specializations" id="specializations-error" class="field-error">{{ form.errors.specializations }}</p>
              </div>

              <div class="field-block field-span-2">
                <label for="certification_pdf">Bukti sertifikasi (PDF) <b>*</b></label>
                <p class="field-help">Unggah scan atau salinan digital sertifikat/kualifikasi Anda.</p>

                <label class="file-control file-control-compact" for="certification_pdf">
                  <FileText :size="17" aria-hidden="true" />
                  <span>{{ fileName(form.certification_pdf) || 'Pilih file PDF' }}</span>
                  <small>PDF, maksimal 5 MB.</small>
                </label>

                <input
                  id="certification_pdf"
                  class="sr-only"
                  type="file"
                  accept="application/pdf,.pdf"
                  @change="handleCertificationUpload"
                />

                <p v-if="form.errors.certification_pdf" class="field-error">
                  {{ form.errors.certification_pdf }}
                </p>
              </div>
            </fieldset>

            <fieldset class="form-section">
              <legend>
                <span>Contoh karya</span>
                <small>Lampirkan keduanya: tautan portofolio dan PDF paper riset.</small>
              </legend>

              <div class="field-block">
                <label for="portfolio_link">Tautan portofolio <b>*</b></label>
                <p class="field-help">LinkedIn, situs pribadi, atau publikasi lain.</p>
                <input id="portfolio_link" v-model="form.portfolio_link" type="url" inputmode="url" autocomplete="url" required placeholder="https://linkedin.com/in/profil-anda" :aria-invalid="Boolean(form.errors.portfolio_link)" :aria-describedby="form.errors.portfolio_link ? 'portfolio-link-error' : undefined" />
                <p v-if="form.errors.portfolio_link" id="portfolio-link-error" class="field-error">{{ form.errors.portfolio_link }}</p>
              </div>

              <div class="field-block">
                <label for="portfolio_pdf">PDF paper riset <b>*</b></label>
                <p class="field-help">Gunakan jika karya belum tersedia secara online.</p>
                <label class="file-control file-control-compact" for="portfolio_pdf">
                  <FileText :size="17" aria-hidden="true" />
                  <span>{{ fileName(form.portfolio_pdf) || 'Pilih file PDF' }}</span>
                  <small>Maksimal 10 MB.</small>
                </label>
                <input id="portfolio_pdf" class="sr-only" type="file" accept="application/pdf,.pdf" @change="handlePortfolioUpload" />
                <p v-if="form.errors.portfolio_pdf" class="field-error">{{ form.errors.portfolio_pdf }}</p>
              </div>
            </fieldset>

            <fieldset class="form-section">
              <legend>
                <span>Informasi pembayaran</span>
                <small>Digunakan setelah profil disetujui dan karya mulai menghasilkan.</small>
              </legend>

              <div class="field-block">
                <label for="bank_name">Nama bank <b>*</b></label>
                <input id="bank_name" v-model="form.bank_name" type="text" required autocomplete="off" placeholder="BCA, Mandiri, BNI" :aria-invalid="Boolean(form.errors.bank_name)" :aria-describedby="form.errors.bank_name ? 'bank-name-error' : undefined" />
                <p v-if="form.errors.bank_name" id="bank-name-error" class="field-error">{{ form.errors.bank_name }}</p>
              </div>

              <div class="field-block">
                <label for="bank_account_number">Nomor rekening <b>*</b></label>
                <input id="bank_account_number" v-model="form.bank_account_number" type="text" required inputmode="numeric" autocomplete="off" placeholder="Masukkan nomor rekening" :aria-invalid="Boolean(form.errors.bank_account_number)" :aria-describedby="form.errors.bank_account_number ? 'bank-number-error' : undefined" />
                <p v-if="form.errors.bank_account_number" id="bank-number-error" class="field-error">{{ form.errors.bank_account_number }}</p>
              </div>

              <div class="field-block field-span-2">
                <label for="bank_account_name">Nama pemilik rekening <b>*</b></label>
                <p class="field-help">Nama harus sama dengan nama yang terdaftar pada rekening.</p>
                <input id="bank_account_name" v-model="form.bank_account_name" type="text" required autocomplete="name" placeholder="Masukkan nama pemilik rekening" :aria-invalid="Boolean(form.errors.bank_account_name)" :aria-describedby="form.errors.bank_account_name ? 'bank-owner-error' : undefined" />
                <p v-if="form.errors.bank_account_name" id="bank-owner-error" class="field-error">{{ form.errors.bank_account_name }}</p>
              </div>
            </fieldset>

            <div class="submit-row">
              <p>Dengan mengirim aplikasi, Anda menyatakan data yang diberikan benar dan dapat ditinjau oleh tim Avenir.</p>
              <button type="submit" :disabled="form.processing">
                <span>{{ form.processing ? 'Mengirim aplikasi...' : 'Kirim aplikasi' }}</span>
                <ArrowRight v-if="!form.processing" :size="17" aria-hidden="true" />
              </button>
            </div>
          </form>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
.partner-register-page { min-height: 100dvh; overflow-x: clip; background: var(--brand-paper); color: var(--brand-ink); }
.partner-register-page *, .partner-register-page *::before, .partner-register-page *::after { box-sizing: border-box; border-radius: 0; }
.register-shell { width: min(100% - 2.5rem, 1200px); margin-inline: auto; }

.context-strip { border-bottom: 1px solid color-mix(in srgb, var(--brand-header-text) 12%, transparent); background: var(--brand-header); color: var(--brand-header-text); }
.context-strip-inner { display: grid; min-height: 42px; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 1rem; font-size: 11.5px; }
.context-strip strong { color: #7ee2ac; font-family: var(--font-mono); font-size: 10px; letter-spacing: .1em; }
.context-strip a { color: #7ee2ac; font-weight: 800; text-decoration: none; }
.context-strip a:hover { text-decoration: underline; text-underline-offset: 4px; }

.register-intro { padding-block: clamp(2.5rem, 6vw, 5.25rem) clamp(2rem, 4vw, 3.5rem); }
.back-link { display: inline-flex; min-height: 44px; align-items: center; gap: .5rem; color: var(--brand-muted); font-size: 12px; font-weight: 800; text-decoration: none; transition: color 160ms ease; }
.back-link:hover { color: var(--brand-emerald); }
.intro-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(280px, .65fr); gap: clamp(2rem, 6vw, 6rem); align-items: end; margin-top: clamp(1.75rem, 4vw, 3.5rem); }
.page-label { margin: 0 0 .9rem; color: var(--brand-emerald); font-family: var(--font-mono); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.intro-grid h1 { max-width: 13ch; margin: 0; font-size: clamp(2.5rem, 6vw, 5.75rem); font-weight: 950; letter-spacing: -.065em; line-height: .94; text-wrap: balance; }
.intro-copy { max-width: 46ch; margin: 0; color: var(--brand-muted); font-size: clamp(.9rem, 1.2vw, 1rem); line-height: 1.7; }

.application-layout { display: grid; grid-template-columns: minmax(230px, 300px) minmax(0, 1fr); border-top: 2px solid var(--brand-ink); padding-bottom: clamp(4rem, 8vw, 7rem); }
.application-guide { border-right: 1px solid var(--brand-border); padding: clamp(2rem, 4vw, 3.5rem) clamp(1.5rem, 4vw, 3rem) 0 0; }
.guide-block { position: sticky; top: 6rem; }
.guide-title { margin: 0 0 1.25rem; font-size: 12px; font-weight: 900; }
.guide-block ul { display: grid; gap: 1rem; margin: 0; padding: 0; list-style: none; }
.guide-block li { display: grid; grid-template-columns: 18px 1fr; gap: .65rem; color: var(--brand-muted); font-size: 12px; line-height: 1.5; }
.guide-block li svg { margin-top: 2px; color: var(--brand-emerald); }
.privacy-note { display: grid; grid-template-columns: 20px 1fr; gap: .75rem; margin-top: 2rem; border-top: 1px solid var(--brand-border); padding-top: 1.25rem; color: var(--brand-muted); }
.privacy-note svg { color: var(--brand-emerald); }
.privacy-note strong { display: block; color: var(--brand-ink); font-size: 11px; }
.privacy-note p { margin: .3rem 0 0; font-size: 11px; line-height: 1.55; }

.application-form-wrap { min-width: 0; padding: clamp(2rem, 4vw, 3.5rem) 0 0 clamp(1.5rem, 5vw, 4.5rem); }
.error-banner { display: grid; gap: .2rem; margin-bottom: 1.5rem; border-left: 3px solid #ef6464; background: color-mix(in srgb, #ef6464 11%, var(--brand-surface)); padding: 1rem 1.1rem; color: color-mix(in srgb, #ef6464 84%, var(--brand-ink)); font-size: 12px; }
.application-form { display: grid; gap: 3rem; }
.form-section { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.4rem 1.25rem; margin: 0; border: 0; padding: 0 0 3rem; border-bottom: 1px solid var(--brand-border); }
.form-section legend { display: grid; grid-column: 1 / -1; gap: .35rem; width: 100%; margin: 0 0 .5rem; padding: 0; }
.form-section legend span { font-size: clamp(1.35rem, 2vw, 1.75rem); font-weight: 900; letter-spacing: -.035em; }
.form-section legend small { color: var(--brand-muted); font-size: 12px; font-weight: 500; line-height: 1.55; }
.field-block { display: flex; min-width: 0; flex-direction: column; gap: .45rem; }
.field-span-2 { grid-column: 1 / -1; }
.field-block > label { color: var(--brand-ink); font-size: 11px; font-weight: 900; letter-spacing: .035em; }
.field-block > label span { margin-left: .35rem; color: var(--brand-muted); font-weight: 600; }
.field-block > label b { color: var(--brand-emerald); }
.field-help { min-height: 18px; margin: 0; color: var(--brand-muted); font-size: 11px; line-height: 1.55; }
.field-block input:not([type='file']) { width: 100%; min-height: 48px; border: 1px solid var(--brand-border); background: var(--brand-surface); padding: .75rem .9rem; color: var(--brand-ink); font: inherit; font-size: 13px; outline: none; transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease; }
.field-block input::placeholder { color: color-mix(in srgb, var(--brand-muted) 78%, transparent); opacity: 1; }
.field-block input:hover { border-color: color-mix(in srgb, var(--brand-ink) 45%, var(--brand-border)); }
.field-block input:focus { border-color: var(--brand-emerald); background: var(--brand-paper); box-shadow: 0 0 0 3px color-mix(in srgb, var(--brand-emerald) 16%, transparent); }
.field-block input[aria-invalid='true'] { border-color: #ef6464; }
.field-error { margin: 0; color: color-mix(in srgb, #ef6464 84%, var(--brand-ink)); font-size: 11px; font-weight: 700; line-height: 1.45; }

.photo-upload-row { display: grid; grid-template-columns: 72px minmax(0, 1fr); gap: 1rem; }
.photo-preview { display: grid; width: 72px; height: 72px; place-items: center; overflow: hidden; border: 1px solid var(--brand-border); background: var(--brand-soft); color: var(--brand-muted); }
.photo-preview img { width: 100%; height: 100%; object-fit: cover; }
.file-control { display: grid; min-height: 72px; cursor: pointer; grid-template-columns: 20px minmax(0, 1fr); align-content: center; gap: .2rem .65rem; border: 1px dashed color-mix(in srgb, var(--brand-ink) 38%, var(--brand-border)); background: var(--brand-surface); padding: .75rem 1rem; transition: border-color 160ms ease, background-color 160ms ease; }
.file-control:hover { border-color: var(--brand-emerald); background: var(--brand-soft); }
.file-control svg { grid-row: 1 / 3; align-self: center; color: var(--brand-emerald); }
.file-control span { overflow: hidden; color: var(--brand-ink); font-size: 12px; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
.file-control small { color: var(--brand-muted); font-size: 10px; }
.file-control-compact { min-height: 48px; grid-template-columns: 20px minmax(0, 1fr) auto; align-items: center; align-content: initial; }
.file-control-compact svg { grid-row: auto; }
.file-control-compact small { white-space: nowrap; }

.submit-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2rem; align-items: center; }
.submit-row p { max-width: 56ch; margin: 0; color: var(--brand-muted); font-size: 11px; line-height: 1.6; }
.submit-row button { display: inline-flex; min-height: 48px; align-items: center; justify-content: center; gap: .65rem; border: 1px solid var(--brand-ink); background: var(--brand-ink); padding: .75rem 1.4rem; color: var(--brand-paper); font: inherit; font-size: 11px; font-weight: 900; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap; cursor: pointer; transition: border-color 160ms ease, background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.submit-row button:hover:not(:disabled) { border-color: var(--brand-emerald); background: var(--brand-emerald); color: #fff; }
.submit-row button:active:not(:disabled) { transform: translateY(1px); }
.submit-row button:disabled { cursor: wait; opacity: .62; }

.partner-register-page :where(a, button, input, .file-control):focus-visible { outline: 3px solid var(--brand-emerald); outline-offset: 3px; }

@media (max-width: 900px) {
  .intro-grid { grid-template-columns: 1fr; gap: 1.25rem; }
  .intro-grid h1 { max-width: 14ch; }
  .intro-copy { max-width: 60ch; }
  .application-layout { grid-template-columns: 1fr; }
  .application-guide { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; border-right: 0; border-bottom: 1px solid var(--brand-border); padding: 1.5rem 0; }
  .guide-block { position: static; }
  .privacy-note { margin-top: 0; border-top: 0; border-left: 1px solid var(--brand-border); padding: 0 0 0 1.5rem; }
  .application-form-wrap { padding-left: 0; }
}

@media (max-width: 640px) {
  .register-shell { width: min(100% - 1.75rem, 1200px); }
  .context-strip-inner { grid-template-columns: 1fr auto; padding-block: .55rem; }
  .context-strip-inner span { display: none; }
  .register-intro { padding-block: 1.5rem 2.25rem; }
  .back-link { font-size: 11px; }
  .intro-grid { margin-top: 1.5rem; }
  .intro-grid h1 { max-width: 12ch; font-size: clamp(2.25rem, 12vw, 3.25rem); line-height: .96; }
  .intro-copy { font-size: 13px; line-height: 1.65; }
  .application-guide { grid-template-columns: 1fr; gap: 1.25rem; }
  .privacy-note { border-top: 1px solid var(--brand-border); border-left: 0; padding: 1.25rem 0 0; }
  .application-form-wrap { padding-top: 2.25rem; }
  .application-form { gap: 2.25rem; }
  .form-section { grid-template-columns: 1fr; gap: 1.15rem; padding-bottom: 2.25rem; }
  .field-span-2 { grid-column: auto; }
  .field-help { min-height: 0; }
  .photo-upload-row { grid-template-columns: 60px minmax(0, 1fr); gap: .75rem; }
  .photo-preview { width: 60px; height: 72px; }
  .file-control { padding-inline: .75rem; }
  .file-control-compact { grid-template-columns: 20px minmax(0, 1fr); min-height: 64px; }
  .file-control-compact small { grid-column: 2; }
  .submit-row { grid-template-columns: 1fr; gap: 1rem; }
  .submit-row button { width: 100%; }
}

@media (prefers-reduced-motion: reduce) {
  .partner-register-page *, .partner-register-page *::before, .partner-register-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
