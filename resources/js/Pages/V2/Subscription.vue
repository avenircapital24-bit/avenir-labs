<script setup>
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useToast } from '@/Composables/useToast';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';

const props = defineProps({
  status: {
    type: String,
    default: 'guest',
  },
  isSubscriber: {
    type: Boolean,
    default: false,
  },
  activeSubscriptionKey: {
    type: String,
    default: null,
  },
  activeSubscriptionPackageId: {
    type: String,
    default: null,
  },
  pendingSubmission: {
    type: Object,
    default: null,
  },
  bankAccountInfo: {
    type: String,
    default: '6282774352 A.N Avenir Fortuna Corporindo Bank BCA',
  },
  whatsappNumber: {
    type: String,
    default: '',
  },
  packages: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const isLoggedIn = computed(() => !!user.value);

const openAuth = (tab = 'login') => {
  router.visit(tab === 'register' ? '/register' : '/login');
};

// Default Tahunan sesuai Mockup v4
const billingCycle = ref('tahun'); // 'bulan' | 'tahun'
const nowMs = ref(Date.now());
let discountClockTimer = null;

const FALLBACK_PACKAGES = {
  pro_bulan: { id: 'pro_bulan', name: 'Avenir Pro (Bulanan)', price: 249000, active_price: 249000, has_active_discount: false, durationDays: 30 },
  pro_tahun: { id: 'pro_tahun', name: 'Avenir Pro (Tahunan)', price: 2249000, active_price: 2249000, has_active_discount: false, durationDays: 365 },
  plat_bulan: { id: 'plat_bulan', name: 'Avenir Platinum (Bulanan)', price: 549000, active_price: 549000, has_active_discount: false, durationDays: 30 },
  plat_tahun: { id: 'plat_tahun', name: 'Avenir Platinum (Tahunan)', price: 4949000, active_price: 4949000, has_active_discount: false, durationDays: 365 },
};

const packageMap = computed(() => {
  const map = {};
  for (const pkg of props.packages || []) {
    map[pkg.id] = pkg;
  }
  return map;
});

function resolvePkg(id) {
  return packageMap.value[id] || FALLBACK_PACKAGES[id];
}

function parseDiscountEndAt(raw) {
  if (!raw) return null;
  const str = String(raw).trim();
  const normalized = /^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}(:\d{2})?$/.test(str)
    ? str.replace(/\s+/, 'T') + '+07:00'
    : str;
  const date = new Date(normalized);
  return Number.isNaN(date.getTime()) ? null : date;
}

function isDiscountActive(pkg) {
  if (!pkg || !pkg.has_active_discount) return false;
  if (Number(pkg.discount_percent || 0) <= 0) return false;
  const regularPrice = Number(pkg.price || 0);
  const discountedPrice = Number(pkg.active_price ?? regularPrice);
  if (discountedPrice >= regularPrice) return false;
  if (pkg.discount_end_at) {
    const endDate = parseDiscountEndAt(pkg.discount_end_at);
    if (!endDate || endDate.getTime() <= nowMs.value) return false;
  }
  return true;
}

function effectivePrice(pkg) {
  if (!pkg) return 0;
  return isDiscountActive(pkg)
    ? Number(pkg.active_price)
    : Number(pkg.price ?? pkg.active_price ?? 0);
}

function formatDiscountEnd(raw) {
  const date = parseDiscountEndAt(raw);
  if (!date) return '';
  return (
    new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta',
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(date) + ' WIB'
  );
}

function formatRp(amount) {
  return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
}

const proMonthlyPkg = computed(() => resolvePkg('pro_bulan'));
const proYearlyPkg = computed(() => resolvePkg('pro_tahun'));
const platMonthlyPkg = computed(() => resolvePkg('plat_bulan'));
const platYearlyPkg = computed(() => resolvePkg('plat_tahun'));

const activeProPkg = computed(() => (billingCycle.value === 'tahun' ? proYearlyPkg.value : proMonthlyPkg.value));
const activePlatPkg = computed(() => (billingCycle.value === 'tahun' ? platYearlyPkg.value : platMonthlyPkg.value));

const proYearRegular = computed(() => effectivePrice(proMonthlyPkg.value) * 12);
const proYearSave = computed(() => Math.max(0, proYearRegular.value - effectivePrice(proYearlyPkg.value)));

const platYearRegular = computed(() => effectivePrice(platMonthlyPkg.value) * 12);
const platYearSave = computed(() => Math.max(0, platYearRegular.value - effectivePrice(platYearlyPkg.value)));

const averageSavingPercent = computed(() => {
  const proPct = proYearRegular.value > 0 ? Math.round((proYearSave.value / proYearRegular.value) * 100) : 25;
  return proPct > 0 ? proPct : 25;
});

const activePackageId = computed(() => props.activeSubscriptionPackageId);

const currentAccessEndsAt = computed(() => {
  if (!props.activeSubscriptionKey || props.activeSubscriptionKey === 'permanent') return null;
  const date = new Date(props.activeSubscriptionKey);
  return Number.isNaN(date.getTime())
    ? null
    : new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(date);
});

const isCurrentPackage = (pkg) => props.status === 'active' && pkg?.id === activePackageId.value;
const isPendingPackage = (pkg) => props.status === 'pending' && pkg?.id === props.pendingSubmission?.paket;
const isPackageDisabled = (pkg) => isCurrentPackage(pkg) || props.status === 'pending';

const packageActionLabel = (pkg, defaultLabel) => {
  if (isCurrentPackage(pkg)) return 'Paket aktif';
  if (props.status === 'pending') return isPendingPackage(pkg) ? 'Menunggu verifikasi' : 'Pembayaran diproses';
  if (!isLoggedIn.value) return 'Daftar & Mulai Trial';
  return defaultLabel;
};

const whatsappDemoUrl = computed(() => {
  const raw = String(props.whatsappNumber || '').replace(/[^\d]/g, '');
  const normalized = raw.startsWith('0') ? `62${raw.slice(1)}` : (raw || '6281296012577');
  const text = 'Halo Admin AvenirLabs, saya ingin menjadwalkan demo paket Institusi.';
  return `https://wa.me/${normalized}?text=${encodeURIComponent(text)}`;
});

const comparisonRows = [
  { label: 'Berita & Artikel gratis', gratis: true, pro: true, platinum: true, highlight: false },
  { label: 'Berita & Artikel Premium', gratis: false, pro: true, platinum: true, highlight: false },
  { label: 'Riset (Katalog Riset)', gratis: false, pro: true, platinum: true, highlight: false },
  { label: 'Desk Brief', gratis: false, pro: true, platinum: true, highlight: false },
  { label: 'Watchlist', gratis: false, pro: true, platinum: true, highlight: false },
  { label: 'Terminal', gratis: false, pro: false, platinum: true, highlight: true },
  { label: 'Ownership', gratis: false, pro: false, platinum: true, highlight: true },
];

const featureCards = [
  {
    title: 'Riset',
    desc: 'Katalog laporan analis per emiten. Baca tesis investasi, valuasi, dan risiko yang dibahas pada tiap laporan.',
    href: '/katalog',
    cta: 'Lihat Katalog Riset',
  },
  {
    title: 'Desk Brief',
    desc: 'Pantau arah IHSG, kondisi pasar, dan rotasi sektor sebelum menyusun daftar pantauan.',
    href: '/desk-brief',
    cta: 'Lihat Desk Brief',
  },
  {
    title: 'Watchlist',
    desc: 'Konsensus Screener dan daftar saham tersaring untuk mempersempit pilihan. Bukan sinyal transaksi otomatis.',
    href: '/desk-brief/watchlist',
    cta: 'Lihat Watchlist',
  },
  {
    title: 'Terminal · Finansial',
    desc: 'Buka emiten, lalu pilih Laba Rugi, Neraca, atau Arus Kas di tab Finansial.',
    href: '/avenir-terminal',
    cta: 'Lihat Terminal',
  },
  {
    title: 'Terminal · Fundamental & Flow',
    desc: 'Fundamental memuat metrik seperti EPS, ROE, ROA, Net Margin, P/E, P/BV, panel Valuasi, dan Arus Laba Rugi. Rincian Broker Summary di Flow mengikuti tanggal dan ketersediaan data.',
    href: '/avenir-terminal',
    cta: 'Lihat Terminal',
  },
  {
    title: 'Ownership',
    desc: 'Telusuri Pemegang Saham lewat Peta Jaringan, lihat Grup Konglomerasi, atau buka Smart Money. Bukan data transaksi kepemilikan secara langsung.',
    href: '/desk-brief/ownership-intelligence',
    cta: 'Lihat Ownership',
  },
];

// Payment & Trial Modal State
const isModalOpen = ref(false);
const activeStep = ref(1); // 1: Bank Info, 2: Upload Proof, 3: Success
const selectedPackage = ref(null);
const fileInput = ref(null);
const filePreview = ref(null);
const uploadError = ref(null);

const form = useForm({
  paket: '',
  durasi_hari: 0,
  nominal: 0,
  bukti_transfer: null,
});

const getPaketLabel = (key) => {
  const map = {
    pro_bulan: 'Avenir Pro (Bulanan)',
    pro_tahun: 'Avenir Pro (Tahunan)',
    plat_bulan: 'Avenir Platinum (Bulanan)',
    plat_tahun: 'Avenir Platinum (Tahunan)',
    bundle_bulan: 'Avenir Pro + Platinum (Bulanan)',
    bundle_tahun: 'Avenir Pro + Platinum (Tahunan)',
  };
  return map[key] || key;
};

const toast = useToast();

const handleSelectPackage = (pkg) => {
  if (!pkg || isPackageDisabled(pkg)) return;
  if (!isLoggedIn.value) {
    openAuth('register');
    return;
  }

  if (pkg.id === 'trial') {
    form.post('/langganan/trial', {
      onSuccess: () => {
        toast.success('Akses premium Anda aktif selama 7 hari.', { title: 'Trial Berhasil Diaktifkan' });
      },
      onError: (errors) => {
        toast.error(errors.error || 'Terjadi kesalahan. Silakan coba lagi.', { title: 'Trial Gagal Diaktifkan' });
      },
    });
    return;
  }

  if (props.status === 'pending') {
    toast.warning('Anda masih memiliki submission yang sedang diverifikasi. Tunggu sampai admin memprosesnya.', {
      title: 'Menunggu Verifikasi',
    });
    return;
  }

  selectedPackage.value = pkg;
  form.paket = pkg.id;
  form.durasi_hari = pkg.durationDays;
  form.nominal = effectivePrice(pkg);
  form.bukti_transfer = null;
  filePreview.value = null;
  uploadError.value = null;
  activeStep.value = 1;
  isModalOpen.value = true;
};

const copyBtnText = ref({ rek: 'Salin rekening', nominal: 'Salin' });

const handleCopy = (text, type) => {
  let contentToCopy = text;
  if (type === 'rek') {
    const match = String(text || '').match(/\d{6,}/);
    if (match) contentToCopy = match[0];
  }
  const write = navigator?.clipboard?.writeText
    ? navigator.clipboard.writeText(contentToCopy)
    : Promise.resolve();
  write.then(() => {
    copyBtnText.value[type] = '✓ Tersalin';
    setTimeout(() => {
      copyBtnText.value[type] = type === 'rek' ? 'Salin rekening' : 'Salin';
    }, 1500);
  });
};

const handleFileChange = (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  uploadError.value = null;
  if (!/^image\/(jpe?g|png|webp)$/.test(file.type)) {
    uploadError.value = 'Format file tidak didukung. Hanya JPG/PNG/WEBP.';
    return;
  }
  if (file.size > 3 * 1024 * 1024) {
    uploadError.value = 'Ukuran file melebihi 3 MB. Compress dulu atau pakai screenshot.';
    return;
  }
  form.bukti_transfer = file;
  const reader = new FileReader();
  reader.onload = (ev) => { filePreview.value = ev.target.result; };
  reader.readAsDataURL(file);
};

const triggerFileInput = () => {
  fileInput.value?.click();
};

const handleSubmit = () => {
  if (!form.bukti_transfer) {
    uploadError.value = 'Silakan upload bukti transfer Anda terlebih dahulu.';
    return;
  }
  form.post('/langganan/kirim', {
    onSuccess: () => { activeStep.value = 3; },
    onError: (errors) => { uploadError.value = errors.error || 'Terjadi kesalahan. Silakan coba lagi.'; },
  });
};

const handleCloseModal = () => {
  isModalOpen.value = false;
  selectedPackage.value = null;
  form.reset();
};

const handleKeydown = (e) => {
  if (e.key === 'Escape' && isModalOpen.value && !form.processing) {
    handleCloseModal();
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeydown);
  discountClockTimer = window.setInterval(() => {
    nowMs.value = Date.now();
  }, 30000);
});
onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown);
  if (discountClockTimer) {
    window.clearInterval(discountClockTimer);
  }
});
</script>

<template>
  <Head>
    <title>Paket Langganan | AvenirLabs</title>
    <meta name="description" content="Pilih akses AvenirLabs: Gratis, Pro, Platinum, dan Institusi." />
    <meta property="og:title" content="Paket Langganan | AvenirLabs" />
    <meta property="og:description" content="Pro untuk membaca riset dan memantau pasar. Platinum menambahkan Terminal dan Ownership untuk memeriksa emiten sendiri." />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="avenir-v2 subscription-v4">
    <a href="#main-content" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="subscription" @auth-request="openAuth" />

    <main id="main-content" class="v4-shell" tabindex="-1">
      <!-- Status Banner (jika pending atau aktif) -->
      <div v-if="(status === 'pending' && pendingSubmission) || status === 'active'" class="v4-status-wrap" aria-live="polite">
        <div v-if="status === 'pending' && pendingSubmission" class="v4-status-banner v4-status-pending">
          <span class="v4-banner-label">Menunggu verifikasi</span>
          <strong>{{ getPaketLabel(pendingSubmission.paket) }}</strong>
          <p>Bukti pembayaran {{ formatRp(pendingSubmission.nominal) }} sudah terkirim. Tim kami memverifikasinya maksimal 1×24 jam.</p>
        </div>
        <div v-else-if="status === 'active'" class="v4-status-banner v4-status-active">
          <span class="v4-banner-label">Paket aktif</span>
          <strong>{{ getPaketLabel(activeSubscriptionPackageId) }}</strong>
          <p v-if="currentAccessEndsAt">Akses aktif hingga {{ currentAccessEndsAt }}.</p>
        </div>
      </div>

      <!-- Hero -->
      <section class="v4-hero">
        <div>
          <p class="v4-eyebrow">Langganan AvenirLabs</p>
          <h1>Pilih akses sesuai cara Anda riset saham.</h1>
          <p class="v4-lead">
            Pro untuk membaca riset dan memantau pasar. Platinum menambahkan Terminal dan Ownership untuk memeriksa emiten sendiri.
          </p>
        </div>
        <nav class="v4-anchor-nav" aria-label="Pintasan halaman">
          <a href="#institusi">Institusi</a>
          <a href="#bandingkan">Bandingkan paket</a>
        </nav>
      </section>

      <!-- Billing Toggle -->
      <div class="v4-billing">
        <div class="v4-seg" role="group" aria-label="Periode langganan">
          <button
            type="button"
            :aria-pressed="billingCycle === 'bulan'"
            @click="billingCycle = 'bulan'"
          >
            Bulanan
          </button>
          <button
            type="button"
            :aria-pressed="billingCycle === 'tahun'"
            @click="billingCycle = 'tahun'"
          >
            Tahunan <small>Hemat ±{{ averageSavingPercent }}%</small>
          </button>
        </div>
        <p class="v4-billing-copy" aria-live="polite">
          {{ billingCycle === 'tahun' ? 'Bayar sekali untuk 12 bulan' : 'Dibayar per bulan' }}
        </p>
      </div>

      <!-- 3 Kartu Paket Individu -->
      <section class="v4-cards" aria-label="Paket individu">
        <!-- Gratis -->
        <article class="v4-plan v4-plan-free">
          <h2>Gratis</h2>
          <p class="v4-what">Kenali isi AvenirLabs sebelum berlangganan.</p>
          <p class="v4-money">Rp0</p>
          <p class="v4-disclaimer">Tanpa biaya langganan</p>
          <ul>
            <li>Berita berlabel Gratis</li>
            <li>Artikel berlabel Gratis</li>
          </ul>
          <Link v-if="!isLoggedIn" href="/register" class="v4-cta v4-cta-alt">Daftar &amp; Mulai Trial 7 Hari</Link>
          <Link v-else href="/news" class="v4-cta v4-cta-alt">Jelajahi Gratis</Link>
        </article>

        <!-- Pro -->
        <article class="v4-plan">
          <h2>Pro</h2>
          <p class="v4-what">Baca riset, pantau pasar, dan susun daftar saham.</p>
          <div v-if="billingCycle === 'bulan' && isDiscountActive(activeProPkg)" class="v4-promo-row">
            <span class="v4-promo-badge">Diskon {{ activeProPkg.discount_percent }}%</span>
            <span v-if="formatDiscountEnd(activeProPkg.discount_end_at)" class="v4-promo-until">
              Berlaku s.d. {{ formatDiscountEnd(activeProPkg.discount_end_at) }}
            </span>
          </div>
          <p v-if="billingCycle === 'bulan' && isDiscountActive(activeProPkg)" class="v4-original-price">
            <s>{{ formatRp(activeProPkg.price) }}</s>
          </p>
          <p class="v4-money">
            <span>{{ formatRp(effectivePrice(activeProPkg)) }}</span>
            <span class="v4-unit">{{ billingCycle === 'tahun' ? '/ tahun' : '/ bulan' }}</span>
          </p>
          <p v-if="billingCycle === 'tahun'" class="v4-disclaimer">
            <s>{{ formatRp(proYearRegular) }}</s>
            <strong>Hemat {{ formatRp(proYearSave) }}</strong>
            <br />Dibanding bayar bulanan 12 kali
          </p>
          <p v-else class="v4-disclaimer">
            <template v-if="isDiscountActive(activeProPkg)">
              <strong>Hemat {{ formatRp(activeProPkg.price - effectivePrice(activeProPkg)) }}/bulan</strong> · Dibayar per bulan
            </template>
            <template v-else>Dibayar per bulan</template>
          </p>
          <ul>
            <li>Berita Premium dan Artikel Premium</li>
            <li>Riset: katalog laporan dan tesis emiten</li>
            <li>Desk Brief: kondisi pasar dan rotasi sektor</li>
            <li>Watchlist: Konsensus Screener</li>
          </ul>
          <button
            type="button"
            class="v4-cta"
            :disabled="isPackageDisabled(activeProPkg)"
            @click="handleSelectPackage(activeProPkg)"
          >
            {{ packageActionLabel(activeProPkg, 'Pilih Pro') }}
          </button>
        </article>

        <!-- Platinum -->
        <article class="v4-plan v4-plan-premium">
          <h2>Platinum</h2>
          <p class="v4-what">Bedah emiten, cek valuasi, dan telusuri kepemilikan.</p>
          <div v-if="billingCycle === 'bulan' && isDiscountActive(activePlatPkg)" class="v4-promo-row">
            <span class="v4-promo-badge">Diskon {{ activePlatPkg.discount_percent }}%</span>
            <span v-if="formatDiscountEnd(activePlatPkg.discount_end_at)" class="v4-promo-until">
              Berlaku s.d. {{ formatDiscountEnd(activePlatPkg.discount_end_at) }}
            </span>
          </div>
          <p v-if="billingCycle === 'bulan' && isDiscountActive(activePlatPkg)" class="v4-original-price">
            <s>{{ formatRp(activePlatPkg.price) }}</s>
          </p>
          <p class="v4-money">
            <span>{{ formatRp(effectivePrice(activePlatPkg)) }}</span>
            <span class="v4-unit">{{ billingCycle === 'tahun' ? '/ tahun' : '/ bulan' }}</span>
          </p>
          <p v-if="billingCycle === 'tahun'" class="v4-disclaimer">
            <s>{{ formatRp(platYearRegular) }}</s>
            <strong>Hemat {{ formatRp(platYearSave) }}</strong>
            <br />Dibanding bayar bulanan 12 kali
          </p>
          <p v-else class="v4-disclaimer">
            <template v-if="isDiscountActive(activePlatPkg)">
              <strong>Hemat {{ formatRp(activePlatPkg.price - effectivePrice(activePlatPkg)) }}/bulan</strong> · Dibayar per bulan
            </template>
            <template v-else>Dibayar per bulan</template>
          </p>
          <ul>
            <li>Semua akses Pro</li>
            <li>Terminal: Fundamental, Finansial, Technical &amp; Risk, Transaksi, Flow, Riset &amp; Artikel, Profile</li>
            <li>Ownership: Pemegang Saham, Grup Konglomerasi, dan Smart Money</li>
          </ul>
          <button
            type="button"
            class="v4-cta"
            :disabled="isPackageDisabled(activePlatPkg)"
            @click="handleSelectPackage(activePlatPkg)"
          >
            {{ packageActionLabel(activePlatPkg, 'Pilih Platinum') }}
          </button>
        </article>
      </section>

      <!-- Institusi (di bawah kartu paket) -->
      <section class="v4-section v4-teams" id="institusi" style="margin-top: 22px;">
        <p class="v4-eyebrow">Tim investasi dan perusahaan</p>
        <h2>AvenirLabs untuk Institusi</h2>
        <p class="v4-sub">Pilih cakupan berdasarkan jumlah pengguna dan cara tim memakai data.</p>
        <div class="v4-levels">
          <div>
            <h3>Akses Tim</h3>
            <p>Akun pengguna bernama, onboarding, dan akses internal untuk tim riset atau investasi.</p>
          </div>
          <div>
            <h3>Riset sesuai mandat</h3>
            <p>Pantauan emiten, briefing analis, atau riset khusus dengan cakupan yang disepakati.</p>
          </div>
          <div>
            <h3>Lisensi Data</h3>
            <p>Integrasi, cakupan dataset, dan hak tampil ulang dibahas terpisah sesuai kebutuhan serta hak pakai.</p>
          </div>
        </div>
        <a
          :href="whatsappDemoUrl"
          target="_blank"
          rel="noopener noreferrer"
          class="v4-cta v4-cta-inline"
        >
          Jadwalkan demo
        </a>
      </section>

      <!-- Perbandingan Akses per Menu -->
      <section class="v4-section" id="bandingkan">
        <h2>Bandingkan akses per menu</h2>
        <p class="v4-sub">Terminal dan Ownership yang membedakan Platinum dari Pro.</p>
        <div class="v4-matrix">
          <table aria-label="Perbandingan akses paket individu">
            <thead>
              <tr>
                <th scope="col">Fitur</th>
                <th scope="col">Gratis</th>
                <th scope="col">Pro</th>
                <th scope="col">Platinum</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in comparisonRows" :key="row.label" :class="{ 'v4-match': row.highlight }">
                <th scope="row">{{ row.label }}</th>
                <td>
                  <span v-if="row.gratis" class="v4-yes" aria-label="Termasuk">✓</span>
                  <span v-else class="v4-no" aria-label="Tidak termasuk">—</span>
                </td>
                <td>
                  <span v-if="row.pro" class="v4-yes" aria-label="Termasuk">✓</span>
                  <span v-else class="v4-no" aria-label="Tidak termasuk">—</span>
                </td>
                <td>
                  <span v-if="row.platinum" class="v4-yes" aria-label="Termasuk">✓</span>
                  <span v-else class="v4-no" aria-label="Tidak termasuk">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="v4-matrix-note">✓ Termasuk · — Tidak termasuk. Pembagian akses dan harga dapat diperbarui sesuai kebijakan produk.</p>
      </section>

      <!-- Detail Tiap Fitur -->
      <section class="v4-section" id="fitur">
        <h2>Apa isi tiap fitur?</h2>
        <p class="v4-sub">Nama dan isi menu mengacu pada platform AvenirLabs.</p>
        <div class="v4-cards-detail">
          <article v-for="card in featureCards" :key="card.title" class="v4-mod">
            <h3>{{ card.title }}</h3>
            <p>{{ card.desc }}</p>
            <Link :href="card.href">{{ card.cta }}</Link>
          </article>
        </div>
      </section>

      <!-- FAQ -->
      <section class="v4-section">
        <h2>Pertanyaan sebelum memilih</h2>
        <div class="v4-faq">
          <details>
            <summary>Mana yang cocok untuk saya?</summary>
            <p>Pilih Pro jika kebutuhan utama Anda membaca laporan analis dan menyaring saham. Pilih Platinum jika Anda juga ingin membuka tabel Finansial, membandingkan Valuasi, atau menelusuri pemegang saham langsung di platform.</p>
          </details>
          <details>
            <summary>Harga tahunan itu ditagih bagaimana?</summary>
            <p>Harga yang tampil adalah total untuk 12 bulan, bukan harga bulanan yang dikalikan lagi. Pro hemat {{ formatRp(proYearSave) }} dan Platinum hemat {{ formatRp(platYearSave) }} dibanding membayar bulanan 12 kali.</p>
          </details>
          <details>
            <summary>Apa bedanya Riset dan Terminal?</summary>
            <p>Riset berisi laporan dan tesis yang ditulis analis. Terminal menyediakan tabel, metrik, dan grafik di halaman emiten agar Anda bisa memeriksa sendiri.</p>
          </details>
          <details>
            <summary>Apakah semua data tersedia setiap waktu?</summary>
            <p>Cakupan dan tanggal pembaruan berbeda menurut fitur, emiten, serta sumber. Misalnya, rincian Broker Summary hanya muncul untuk tanggal yang memiliki data. Periksa periode yang ditampilkan di tiap panel.</p>
          </details>
          <details>
            <summary>Bolehkah akses individu dipakai untuk tim atau nasabah?</summary>
            <p>Paket individu ditujukan bagi satu pengguna. Kebutuhan akun tim, distribusi ke klien, atau integrasi data dibahas lewat penawaran Institusi.</p>
          </details>
        </div>
      </section>
    </main>

    <Footer />

    <!-- Modal Pembayaran Transfer 3 Langkah -->
    <Transition name="fade">
      <div v-if="isModalOpen" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="payment-title" @click.self="handleCloseModal">
        <div class="modal-box">
          <div class="modal-top-bar">
            <div class="step-progress" aria-label="Progres pembayaran">
              <span :class="{ active: activeStep === 1, complete: activeStep > 1 }">01</span>
              <span :class="{ active: activeStep === 2, complete: activeStep > 2 }">02</span>
              <span :class="{ active: activeStep === 3 }">03</span>
            </div>
            <button class="modal-close-btn" type="button" aria-label="Tutup dialog pembayaran" @click="handleCloseModal">Tutup</button>
          </div>

          <div v-if="activeStep === 1" class="modal-step">
            <h2 id="payment-title">Transfer ke rekening berikut</h2>
            <p class="modal-subtitle">Pastikan nominal transfer sesuai agar verifikasi berjalan lebih cepat.</p>
            <div class="selected-package">
              <span>PAKET DIPILIH</span>
              <strong>{{ selectedPackage?.name }}</strong>
              <div v-if="isDiscountActive(selectedPackage)" class="modal-discount-meta">
                <span class="v4-promo-badge">Diskon {{ selectedPackage.discount_percent }}%</span>
                <span v-if="formatDiscountEnd(selectedPackage.discount_end_at)" class="v4-promo-until">
                  Berlaku s.d. {{ formatDiscountEnd(selectedPackage.discount_end_at) }}
                </span>
              </div>
            </div>
            <div class="bank-details">
              <div class="account-detail">
                <span>REKENING TUJUAN</span>
                <strong>{{ bankAccountInfo }}</strong>
                <button type="button" :class="{ copied: copyBtnText.rek.includes('✓') }" @click="handleCopy(bankAccountInfo, 'rek')">
                  {{ copyBtnText.rek }}
                </button>
              </div>
              <div class="amount-detail">
                <span>NOMINAL TRANSFER</span>
                <p v-if="isDiscountActive(selectedPackage)" class="modal-original-price">
                  <s>{{ formatRp(selectedPackage.price) }}</s>
                </p>
                <strong>{{ formatRp(form.nominal) }}</strong>
                <button type="button" :class="{ copied: copyBtnText.nominal.includes('✓') }" @click="handleCopy(String(form.nominal || 0), 'nominal')">
                  {{ copyBtnText.nominal }}
                </button>
              </div>
            </div>
            <p class="info-note"><strong>Catatan:</strong> Simpan struk atau tangkapan layar pembayaran untuk langkah berikutnya.</p>
            <div class="modal-actions">
              <button type="button" class="primary-action" @click="activeStep = 2">Saya sudah transfer</button>
              <button type="button" class="secondary-action" @click="handleCloseModal">Batal</button>
            </div>
          </div>

          <div v-if="activeStep === 2" class="modal-step">
            <h2 id="payment-title">Unggah bukti transfer</h2>
            <p class="modal-subtitle">Gunakan file JPG, PNG, atau WEBP dengan ukuran maksimal 3 MB.</p>
            <div v-if="uploadError" class="upload-error" role="alert">{{ uploadError }}</div>
            <input ref="fileInput" class="hidden-file-input" type="file" accept="image/jpeg,image/png,image/webp" @change="handleFileChange" />
            <button type="button" class="upload-zone" :class="{ 'has-file': filePreview }" @click="triggerFileInput">
              <span v-if="!filePreview" class="upload-placeholder"><strong>Pilih bukti pembayaran</strong><small>JPG, PNG, WEBP · Maks. 3 MB</small></span>
              <span v-else class="upload-preview"><img :src="filePreview" alt="Pratinjau bukti transfer" /><small>{{ form.bukti_transfer?.name }}</small></span>
            </button>
            <div class="modal-actions">
              <button type="button" class="primary-action" :disabled="form.processing || !form.bukti_transfer" @click="handleSubmit">
                {{ form.processing ? 'Mengirim…' : 'Kirim bukti pembayaran' }}
              </button>
              <button type="button" class="secondary-action" :disabled="form.processing" @click="activeStep = 1">Kembali</button>
            </div>
          </div>

          <div v-if="activeStep === 3" class="modal-step success-step">
            <div class="success-mark">✓</div>
            <h2 id="payment-title">Bukti pembayaran terkirim</h2>
            <p class="modal-subtitle">Tim kami akan memverifikasi pembayaran maksimal 1×24 jam. Konfirmasi akses dikirim ke <strong>{{ user?.email }}</strong>.</p>
            <div class="modal-actions">
              <button type="button" class="primary-action" @click="handleCloseModal">Tutup</button>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.subscription-v4 {
  --v4-bg: var(--brand-bg, #F4F6F0);
  --v4-paper: var(--brand-surface, #FFFFFF);
  --v4-ink: var(--brand-ink, #18251B);
  --v4-soft: var(--brand-muted, #526457);
  --v4-line: var(--brand-border, #CCD8CA);
  --v4-wash: var(--brand-soft, #E6EEE3);
  --v4-accent: var(--brand-accent, #265A3E);
  --v4-accent-ink: var(--brand-primary-ink, #FFFFFF);
  --v4-mint: #DCECD8;
  --v4-forest: #204330;
  --v4-pine: #C8DEC6;
  --v4-focus: var(--brand-focus, #8A9D3D);
  --v4-overlay: rgba(12, 28, 21, 0.66);

  min-height: 100dvh;
  background: var(--v4-bg);
  color: var(--v4-ink);
  font-family: var(--font-sans, 'Inter', system-ui, -apple-system, sans-serif);
  font-size: 16px;
  line-height: 1.55;
  overflow-x: clip;
}

:global(html[data-theme='dark']) .subscription-v4 {
  --v4-bg: var(--brand-bg, #15221A);
  --v4-paper: var(--brand-surface, #1D2E23);
  --v4-ink: var(--brand-ink, #EFF6EC);
  --v4-soft: var(--brand-muted, #BDD0C0);
  --v4-line: var(--brand-border, #465E4C);
  --v4-wash: var(--brand-soft, #253B2D);
  --v4-accent: var(--brand-accent, #B9DBB6);
  --v4-accent-ink: var(--brand-primary-ink, #183824);
  --v4-mint: #DDEDDA;
  --v4-forest: #264733;
  --v4-pine: #CEE4CB;
  --v4-focus: var(--brand-focus, #BFD47D);
  --v4-overlay: rgba(8, 17, 13, 0.78);
}

.v4-shell {
  width: min(1120px, calc(100% - 40px));
  margin-inline: auto;
  padding-bottom: 48px;
}

.v4-status-wrap {
  padding-top: 20px;
}

.v4-status-banner {
  border-radius: 12px;
  padding: 14px 18px;
  border: 1px solid var(--v4-line);
  background: var(--v4-paper);
}

.v4-status-banner strong {
  display: block;
  margin-top: 4px;
  font-size: 15px;
}

.v4-status-banner p {
  margin: 4px 0 0;
  font-size: 13px;
  color: var(--v4-soft);
}

.v4-banner-label {
  font-size: 11px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--v4-accent);
}

.v4-hero {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: end;
  gap: 22px;
  margin: 34px 0 24px;
}

.v4-eyebrow {
  margin: 0;
  color: var(--v4-accent);
  font-size: 12px;
  font-weight: 780;
  letter-spacing: 0.13em;
  text-transform: uppercase;
}

.v4-hero h1 {
  font-family: Georgia, 'Times New Roman', serif;
  font-weight: 400;
  font-size: clamp(34px, 5vw, 58px);
  line-height: 1.07;
  letter-spacing: -0.045em;
  margin: 8px 0 11px;
  max-width: 740px;
  color: var(--v4-ink);
}

.v4-lead {
  margin: 0;
  color: var(--v4-soft);
  max-width: 650px;
  font-size: 16px;
}

.v4-anchor-nav {
  display: flex;
  gap: 16px;
  font-size: 14px;
  font-weight: 600;
}

.v4-anchor-nav a {
  color: var(--v4-accent);
  text-decoration: none;
}

.v4-anchor-nav a:hover {
  text-decoration: underline;
}

.v4-billing {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 0 0 14px;
}

.v4-billing-copy {
  margin: 0;
  font-size: 13px;
  color: var(--v4-soft);
}

.v4-seg {
  display: inline-flex;
  gap: 3px;
  background: var(--v4-wash);
  padding: 4px;
  border-radius: 9px;
}

.v4-seg button {
  border: none;
  border-radius: 6px;
  background: transparent;
  color: var(--v4-soft);
  font-weight: 680;
  font-size: 14px;
  padding: 6px 12px;
  min-height: 36px;
  white-space: nowrap;
  cursor: pointer;
}

.v4-seg button[aria-pressed='true'] {
  background: var(--v4-paper);
  color: var(--v4-ink);
  box-shadow: 0 1px 5px rgba(17, 35, 25, 0.14);
}

.v4-seg small {
  color: var(--v4-accent);
  font-weight: 740;
  margin-left: 4px;
  font-size: 11px;
}

.v4-cards {
  display: grid;
  grid-template-columns: 0.84fr 1fr 1fr;
  gap: 13px;
}

.v4-plan {
  padding: 22px;
  min-width: 0;
  background: var(--v4-paper);
  border: 1px solid var(--v4-line);
  border-radius: 14px;
  display: flex;
  flex-direction: column;
}

.v4-plan-premium {
  background: var(--v4-forest);
  color: #F4F9F1;
  border-color: var(--v4-forest);
}

.v4-plan h2 {
  margin: 0;
  font-weight: 800;
  font-size: 28px;
  line-height: 1.15;
  letter-spacing: -0.04em;
}

.v4-what {
  min-height: 48px;
  line-height: 1.35;
  margin: 6px 0 13px;
  color: var(--v4-soft);
  font-size: 15px;
}

.v4-plan-premium .v4-what,
.v4-plan-premium .v4-disclaimer {
  color: var(--v4-pine);
}

.v4-promo-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  margin-bottom: 6px;
}

.v4-promo-badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--v4-accent);
  color: var(--v4-accent-ink);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.02em;
  line-height: 1.4;
}

.v4-promo-until {
  font-size: 11.5px;
  font-weight: 600;
  color: var(--v4-soft);
}

.v4-original-price {
  margin: 0 0 2px;
  font-size: 14px;
  font-weight: 600;
  color: var(--v4-soft);
  font-variant-numeric: tabular-nums;
}

.v4-original-price s,
.modal-original-price s {
  text-decoration-thickness: 1.5px;
}

.v4-plan-premium .v4-promo-badge {
  background: #E2F4D0;
  color: #153621;
}

.v4-plan-premium .v4-promo-until,
.v4-plan-premium .v4-original-price {
  color: var(--v4-pine);
  opacity: 0.9;
}

.v4-money {
  margin: 0;
  font-size: clamp(28px, 3.2vw, 40px);
  font-weight: 780;
  letter-spacing: -0.05em;
  line-height: 1.15;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.v4-unit {
  font-size: 14px;
  font-weight: 500;
  letter-spacing: 0;
}

.v4-disclaimer {
  color: var(--v4-soft);
  font-size: 13px;
  min-height: 45px;
  margin: 5px 0 10px;
  line-height: 1.4;
}

.v4-disclaimer strong {
  color: var(--v4-accent);
}

.v4-plan-premium .v4-disclaimer strong {
  color: #E2F4D0;
}

.v4-disclaimer s {
  margin-right: 6px;
}

.v4-plan ul {
  list-style: none;
  display: grid;
  gap: 9px;
  border-top: 1px solid var(--v4-line);
  padding: 14px 0 0;
  margin: 0 0 22px;
  font-size: 14px;
}

.v4-plan-premium ul {
  border-color: rgba(115, 146, 121, 0.46);
}

.v4-plan li {
  display: grid;
  grid-template-columns: 1rem 1fr;
  gap: 5px;
}

.v4-plan li::before {
  content: '✓';
  color: var(--v4-accent);
  font-weight: 800;
}

.v4-plan-premium li::before {
  color: #D4EBBF;
}

.v4-cta {
  margin-top: auto;
  min-height: 44px;
  background: var(--v4-accent);
  color: var(--v4-accent-ink);
  border: 1px solid var(--v4-accent);
  border-radius: 8px;
  padding: 8px 14px;
  font-weight: 750;
  font-size: 14px;
  text-align: center;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

.v4-cta:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.v4-plan-premium .v4-cta {
  background: var(--v4-mint);
  border-color: var(--v4-mint);
  color: #183824;
}

.v4-cta-alt {
  background: transparent;
  color: var(--v4-accent);
}

.v4-cta-inline {
  margin-top: 0;
  width: fit-content;
}

.v4-cta:hover:not(:disabled) {
  filter: brightness(0.92);
}

.v4-section {
  margin: 44px 0;
}

.v4-section h2 {
  margin: 0;
  font-size: clamp(24px, 4vw, 34px);
  letter-spacing: -0.04em;
  line-height: 1.15;
  font-weight: 750;
}

.v4-sub {
  color: var(--v4-soft);
  margin: 6px 0 0;
  font-size: 15px;
}

.v4-matrix {
  margin-top: 15px;
  border: 1px solid var(--v4-line);
  border-radius: 12px;
  overflow: hidden;
  background: var(--v4-paper);
}

.v4-matrix table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  table-layout: fixed;
  font-size: 14px;
}

.v4-matrix th,
.v4-matrix td {
  padding: 11px;
  border-bottom: 1px solid var(--v4-line);
  vertical-align: middle;
}

.v4-matrix thead th {
  background: var(--v4-wash);
  font-weight: 750;
}

.v4-matrix thead th:first-child {
  width: 48%;
}

.v4-matrix th:not(:first-child),
.v4-matrix td {
  text-align: center;
}

.v4-matrix tbody th {
  font-weight: 650;
}

.v4-matrix tbody tr:last-child > * {
  border-bottom: 0;
}

.v4-yes {
  color: var(--v4-accent);
  font-size: 16px;
  font-weight: 850;
}

.v4-no {
  color: var(--v4-soft);
}

.v4-match td:last-child {
  background: color-mix(in srgb, var(--v4-wash) 45%, var(--v4-paper));
}

.v4-matrix-note {
  margin: 9px 0 0;
  font-size: 13px;
  color: var(--v4-soft);
}

.v4-cards-detail {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
  margin-top: 15px;
}

.v4-mod {
  border-top: 2px solid var(--v4-accent);
  border-radius: 6px;
  background: var(--v4-paper);
  border-right: 1px solid var(--v4-line);
  border-bottom: 1px solid var(--v4-line);
  border-left: 1px solid var(--v4-line);
  padding: 15px 16px;
}

.v4-mod h3 {
  margin: 0;
  font-size: 17px;
  font-weight: 720;
  letter-spacing: -0.02em;
}

.v4-mod p {
  font-size: 14px;
  color: var(--v4-soft);
  margin: 5px 0 0;
}

.v4-mod a {
  display: inline-block;
  font-size: 13px;
  font-weight: 690;
  margin-top: 8px;
  color: var(--v4-accent);
  text-decoration: none;
}

.v4-mod a:hover {
  text-decoration: underline;
}

.v4-teams {
  border: 1px solid var(--v4-line);
  background: var(--v4-wash);
  border-radius: 13px;
  padding: 24px;
}

.v4-levels {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  margin: 16px 0 18px;
}

.v4-levels div {
  border-left: 1px solid var(--v4-line);
  padding-left: 12px;
}

.v4-levels h3 {
  margin: 0;
  font-size: 17px;
  font-weight: 720;
}

.v4-levels p {
  color: var(--v4-soft);
  font-size: 14px;
  margin: 4px 0 0;
}

.v4-faq {
  margin-top: 13px;
}

.v4-faq details {
  border-top: 1px solid var(--v4-line);
  padding: 10px 0;
}

.v4-faq details:last-child {
  border-bottom: 1px solid var(--v4-line);
}

.v4-faq summary {
  cursor: pointer;
  font-weight: 680;
  min-height: 28px;
}

.v4-faq details p {
  margin: 0;
  padding: 6px 0 8px;
  color: var(--v4-soft);
  font-size: 15px;
}

/* Modal Pembayaran */
.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: grid;
  place-items: center;
  padding: 16px;
  background: var(--v4-overlay);
}

.modal-box {
  width: min(100%, 480px);
  max-height: calc(100dvh - 32px);
  overflow-y: auto;
  border-radius: 14px;
  border: 1px solid var(--v4-line);
  background: var(--v4-paper);
  color: var(--v4-ink);
  padding: 22px;
}

.modal-top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 16px;
}

.step-progress {
  display: flex;
  gap: 6px;
}

.step-progress span {
  font-size: 11px;
  font-weight: 700;
  padding: 3px 8px;
  border-radius: 6px;
  border: 1px solid var(--v4-line);
  color: var(--v4-soft);
}

.step-progress span.active {
  background: var(--v4-accent);
  color: var(--v4-accent-ink);
  border-color: var(--v4-accent);
}

.step-progress span.complete {
  background: var(--v4-wash);
  color: var(--v4-ink);
}

.modal-close-btn {
  border: 1px solid var(--v4-line);
  background: transparent;
  color: var(--v4-ink);
  border-radius: 7px;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.modal-step h2 {
  margin: 0 0 6px;
  font-size: 20px;
  font-weight: 800;
}

.modal-subtitle {
  margin: 0 0 14px;
  font-size: 13.5px;
  color: var(--v4-soft);
}

.selected-package,
.account-detail,
.amount-detail {
  border: 1px solid var(--v4-line);
  background: var(--v4-wash);
  border-radius: 10px;
  padding: 12px;
  margin-bottom: 10px;
}

.selected-package > span,
.account-detail > span,
.amount-detail > span {
  display: block;
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.08em;
  color: var(--v4-soft);
}

.selected-package strong,
.account-detail strong,
.amount-detail strong {
  display: block;
  margin-top: 3px;
  font-size: 15px;
}

.modal-discount-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  margin-top: 8px;
}

.modal-original-price {
  margin: 4px 0 0;
  font-size: 13px;
  color: var(--v4-soft);
  font-variant-numeric: tabular-nums;
}

.account-detail button,
.amount-detail button {
  margin-top: 8px;
  border: 1px solid var(--v4-line);
  background: var(--v4-paper);
  color: var(--v4-ink);
  border-radius: 6px;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.info-note {
  font-size: 12.5px;
  color: var(--v4-soft);
  margin: 8px 0 16px;
}

.hidden-file-input {
  display: none;
}

.upload-zone {
  width: 100%;
  min-height: 120px;
  border: 1.5px dashed var(--v4-line);
  border-radius: 10px;
  background: var(--v4-wash);
  color: var(--v4-ink);
  display: grid;
  place-items: center;
  padding: 16px;
  margin-bottom: 16px;
  cursor: pointer;
}

.upload-placeholder strong {
  display: block;
  font-size: 14px;
}

.upload-placeholder small {
  color: var(--v4-soft);
  font-size: 12px;
}

.upload-preview img {
  max-height: 140px;
  border-radius: 8px;
  margin-inline: auto;
}

.upload-error {
  background: var(--status-down-soft, rgba(185, 28, 28, 0.12));
  color: var(--status-down, #B91C1C);
  border-radius: 8px;
  padding: 8px 12px;
  font-size: 12.5px;
  margin-bottom: 12px;
}

.modal-actions {
  display: flex;
  gap: 10px;
}

.primary-action,
.secondary-action {
  flex: 1;
  min-height: 42px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
}

.primary-action {
  background: var(--v4-accent);
  color: var(--v4-accent-ink);
  border: 1px solid var(--v4-accent);
}

.secondary-action {
  background: transparent;
  color: var(--v4-ink);
  border: 1px solid var(--v4-line);
}

.success-mark {
  width: 44px;
  height: 44px;
  border-radius: 999px;
  background: var(--v4-accent);
  color: var(--v4-accent-ink);
  display: grid;
  place-items: center;
  font-size: 20px;
  font-weight: 800;
  margin-bottom: 12px;
}

@media (max-width: 760px) {
  .v4-shell {
    width: calc(100% - 32px);
  }

  .v4-hero {
    grid-template-columns: 1fr;
    gap: 10px;
    margin: 24px 0 16px;
  }

  .v4-cards {
    grid-template-columns: 1fr 1fr;
  }

  .v4-plan-free {
    grid-column: 1 / -1;
    order: 3;
  }

  .v4-cards-detail {
    grid-template-columns: 1fr 1fr;
  }

  .v4-section {
    margin: 33px 0;
  }
}

@media (max-width: 500px) {
  .v4-hero h1 {
    font-size: 36px;
  }

  .v4-cards,
  .v4-cards-detail,
  .v4-levels {
    grid-template-columns: 1fr;
  }

  .v4-plan-free {
    grid-column: auto;
  }

  .v4-plan,
  .v4-teams {
    padding: 17px;
  }

  .v4-what,
  .v4-disclaimer {
    min-height: auto;
  }

  .v4-billing-copy {
    max-width: 110px;
    text-align: right;
    font-size: 12px;
  }

  .v4-seg button {
    padding: 5px 9px;
  }

  .v4-matrix th,
  .v4-matrix td {
    padding: 8px 4px;
    font-size: 12px;
    overflow-wrap: anywhere;
  }

  .v4-matrix thead th:first-child,
  .v4-matrix tbody th {
    padding-left: 8px;
  }

  .v4-matrix thead th:first-child {
    width: 42%;
  }

  .modal-actions {
    flex-direction: column;
  }
}
</style>
