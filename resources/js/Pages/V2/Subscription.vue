<script setup>
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { useToast } from '@/Composables/useToast';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';

const props = defineProps({
  status: {
    type: String,
    default: 'guest' // 'guest', 'free', 'pending', 'active'
  },
  isSubscriber: {
    type: Boolean,
    default: false
  },
  activeSubscriptionKey: {
    type: String,
    default: null
  },
  activeSubscriptionPackageId: {
    type: String,
    default: null
  },
  pendingSubmission: {
    type: Object,
    default: null
  },
  bankAccountInfo: {
    type: String,
    default: '6282774352 A.N Avenir Fortuna Corporindo Bank BCA'
  },
  packages: {
    type: Array,
    default: () => []
  }
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const isLoggedIn = computed(() => !!user.value);

const openAuth = (tab = 'login') => {
  router.visit(tab === 'register' ? '/register' : '/login');
};

const billingCycle = ref('bulan'); // 'bulan' or 'tahun'

const defaultMonthlyPackages = [
  {
    id: 'trial',
    name: 'Free Tier',
    badge: '7 hari gratis',
    price: 0,
    priceStr: '0',
    active_price: 0,
    activePriceStr: '0',
    has_active_discount: false,
    period: 'akses premium',
    durationDays: 7,
    isTrial: true,
    saveText: 'Coba akses premium selama 7 hari tanpa biaya.',
  },
  {
    id: 'pro_bulan',
    name: 'Avenir Basic',
    badge: 'Basic',
    price: 99000,
    priceStr: '99.000',
    active_price: 99000,
    activePriceStr: '99.000',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ bulan',
    durationDays: 30,
    saveText: 'Akses Research Desk, Artikel, & Market News',
  },
  {
    id: 'plat_bulan',
    name: 'Avenir Pro',
    badge: 'Pro',
    price: 149000,
    priceStr: '149.000',
    active_price: 149000,
    activePriceStr: '149.000',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ bulan',
    durationDays: 30,
    saveText: 'Akses Desk Brief, Ownership, & Terminal',
  },
  {
    id: 'bundle_bulan',
    name: 'Avenir Platinum',
    badge: 'Platinum (Bundle)',
    price: 249000,
    priceStr: '249.000',
    active_price: 249000,
    activePriceStr: '249.000',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ bulan',
    durationDays: 30,
    saveText: 'Akses Penuh Seluruh Fitur + WA Group VIP & Monthly Webinar',
  },
];

const defaultAnnualPackages = [
  {
    id: 'pro_tahun',
    name: 'Avenir Basic',
    badge: 'Basic - Hemat',
    price: 999000,
    priceStr: '999.000',
    active_price: 999000,
    activePriceStr: '999.000',
    monthlyPriceStr: '83.250',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ tahun',
    perMonth: '≈ Rp 83.250 / bulan',
    durationDays: 365,
    saveText: 'Akses penuh 1 tahun',
  },
  {
    id: 'plat_tahun',
    name: 'Avenir Pro',
    badge: 'Pro - Best Value',
    price: 1422000,
    priceStr: '1.422.000',
    active_price: 1422000,
    activePriceStr: '1.422.000',
    monthlyPriceStr: '118.500',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ tahun',
    perMonth: '≈ Rp 118.500 / bulan',
    durationDays: 365,
    saveText: 'Akses penuh 1 tahun',
  },
  {
    id: 'bundle_tahun',
    name: 'Avenir Platinum',
    badge: 'Platinum - Paling Populer',
    price: 2229000,
    priceStr: '2.229.000',
    active_price: 2229000,
    activePriceStr: '2.229.000',
    monthlyPriceStr: '185.750',
    has_active_discount: false,
    discount_percent: 0,
    period: '/ tahun',
    perMonth: '≈ Rp 185.750 / bulan',
    durationDays: 365,
    saveText: 'Akses penuh seluruh fitur 1 tahun + WA Group VIP & Monthly Webinar',
  },
];

const packageMeta = {
  trial: { badge: 'Coba Gratis', saveText: 'Coba akses premium selama 7 hari tanpa biaya.' },
  pro_bulan: { badge: 'Basic', saveText: 'Akses Research Desk, Artikel, & Market News' },
  plat_bulan: { badge: 'Pro', saveText: 'Akses Desk Brief, Ownership, & Terminal' },
  bundle_bulan: { badge: 'Platinum (Bundle)', saveText: 'Akses Penuh Seluruh Fitur + WA Group VIP & Monthly Webinar' },
  pro_tahun: { badge: 'Basic - Hemat', saveText: 'Akses penuh 1 tahun' },
  plat_tahun: { badge: 'Pro - Best Value', saveText: 'Akses penuh 1 tahun' },
  bundle_tahun: { badge: 'Platinum - Paling Populer', saveText: 'Akses penuh seluruh fitur 1 tahun + WA Group VIP & Monthly Webinar' },
};

const monthlyPackageOrder = ['pro_bulan', 'plat_bulan', 'bundle_bulan'];
const annualPackageOrder = ['pro_tahun', 'plat_tahun', 'bundle_tahun'];

const sortPackages = (packages, order) => [...packages].sort((a, b) => {
  const aIndex = order.indexOf(a.id);
  const bIndex = order.indexOf(b.id);
  return (aIndex === -1 ? order.length : aIndex) - (bIndex === -1 ? order.length : bIndex);
});

const monthlyPackages = computed(() => {
  if (!props.packages || props.packages.length === 0) {
    return defaultMonthlyPackages.filter((p) => !p.isTrial);
  }

  const filtered = props.packages.filter(
    (p) => p.id.endsWith('_bulan') || p.period?.toLowerCase().includes('bulan')
  );
  if (filtered.length === 0) return defaultMonthlyPackages.filter((p) => !p.isTrial);

  return sortPackages(filtered.map((p) => ({
    ...p,
    badge: p.badge || packageMeta[p.id]?.badge,
    saveText: p.saveText || packageMeta[p.id]?.saveText,
  })), monthlyPackageOrder);
});

const annualPackages = computed(() => {
  if (!props.packages || props.packages.length === 0) {
    return defaultAnnualPackages;
  }

  const filtered = props.packages.filter(
    (p) => p.id.endsWith('_tahun') || p.period?.toLowerCase().includes('tahun')
  );
  if (filtered.length === 0) return defaultAnnualPackages;

  return sortPackages(filtered.map((p) => {
    const activePrice = p.has_active_discount && p.active_price ? p.active_price : (p.price || 0);
    const monthlyPrice = Math.round(activePrice / 12);
    return {
      ...p,
      badge: p.badge || packageMeta[p.id]?.badge,
      saveText: p.saveText || packageMeta[p.id]?.saveText,
      monthlyPriceStr: p.monthlyPriceStr || new Intl.NumberFormat('id-ID').format(monthlyPrice),
      perMonth: p.perMonth || `≈ Rp ${new Intl.NumberFormat('id-ID').format(monthlyPrice)} / bulan`,
    };
  }), annualPackageOrder);
});

const activePackages = computed(() => (
  billingCycle.value === 'bulan' ? monthlyPackages.value : annualPackages.value
));

const activePackageId = computed(() => props.activeSubscriptionPackageId || '');
const allPackages = computed(() => [...monthlyPackages.value, ...annualPackages.value]);
const currentPackage = computed(() => allPackages.value.find((pkg) => pkg.id === activePackageId.value) || (activePackageId.value === 'trial' ? { id: 'trial', name: 'Trial 7 Hari' } : null));
const activeAccess = computed(() => {
  const id = activePackageId.value;
  if (id === 'trial' || id.startsWith('bundle_')) return ['Research Desk', 'Artikel & Market News', 'Desk Brief', 'Ownership Intelligence', 'Terminal & Watchlist', 'WhatsApp Group Premium Avenir', 'Monthly Webinar'];
  if (id.startsWith('pro_')) return ['Research Desk', 'Artikel premium', 'Market News premium'];
  if (id.startsWith('plat_')) return ['Desk Brief', 'Ownership Intelligence', 'Avenir Terminal', 'Watchlist'];
  return ['Konten premium sesuai masa akses Anda'];
});
const packageFeatures = (pkg) => {
  if (pkg.id.startsWith('bundle_')) return [
    'Research Desk & Artikel',
    'Market News',
    'Desk Brief & Ownership',
    'Avenir Terminal & Watchlist',
    'WhatsApp Group Premium Avenir',
    'Monthly Exclusive Webinar'
  ];
  if (pkg.id.startsWith('plat_')) return [
    'Desk Brief',
    'Ownership Intelligence',
    'Avenir Terminal',
    'Watchlist'
  ];
  return [
    'Research Desk',
    'Artikel Premium',
    'Market News Premium'
  ];
};
const currentAccessEndsAt = computed(() => {
  if (!props.activeSubscriptionKey || props.activeSubscriptionKey === 'permanent') return null;
  const date = new Date(props.activeSubscriptionKey);
  return Number.isNaN(date.getTime()) ? null : new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(date);
});
const isCurrentPackage = (pkg) => props.status === 'active' && pkg.id === activePackageId.value;
const isPendingPackage = (pkg) => props.status === 'pending' && pkg.id === props.pendingSubmission?.paket;
const isPackageDisabled = (pkg) => isCurrentPackage(pkg) || props.status === 'pending';
const packageActionLabel = (pkg) => {
  if (isCurrentPackage(pkg)) return 'PAKET AKTIF';
  if (props.status === 'pending') return isPendingPackage(pkg) ? 'MENUNGGU VERIFIKASI' : 'PEMBAYARAN DIPROSES';
  if (!isLoggedIn.value) return 'MASUK UNTUK PILIH';
  return 'PILIH PAKET';
};

// Payment Modal State
const isModalOpen = ref(false);
const isTrialInfoOpen = ref(!props.isSubscriber && !['pending', 'active'].includes(props.status));
const activeStep = ref(1); // 1: Bank Info, 2: Upload Proof, 3: Success
const selectedPackage = ref(null);
const fileInput = ref(null);
const filePreview = ref(null);
const uploadError = ref(null);

const form = useForm({
  paket: '',
  durasi_hari: 0,
  nominal: 0,
  bukti_transfer: null
});

const getPaketLabel = (key) => {
  const map = {
    'pro_bulan': 'Avenir Basic (Bulanan)',
    'pro_tahun': 'Avenir Basic (Tahunan)',
    'plat_bulan': 'Avenir Pro (Bulanan)',
    'plat_tahun': 'Avenir Pro (Tahunan)',
    'bundle_bulan': 'Avenir Platinum (Bulanan)',
    'bundle_tahun': 'Avenir Platinum (Tahunan)',
    '1bulan': 'Bulanan',
    '3bulan': '3 Bulan',
    '6bulan': '6 Bulan',
    '12bulan': '1 Tahun'
  };
  return map[key] || key;
};

const toast = useToast();

const handleSelectPackage = (pkg) => {
  if (isPackageDisabled(pkg)) return;
  if (!isLoggedIn.value) {
    openAuth('login');
    return;
  }

  if (pkg.id === 'trial') {
    form.post('/langganan/trial', {
      onSuccess: () => {
        toast.success('Akses premium Anda aktif selama 7 hari.', {
          title: 'Trial Berhasil Diaktifkan',
        });
      },
      onError: (errors) => {
        toast.error(errors.error || 'Terjadi kesalahan. Silakan coba lagi.', {
          title: 'Trial Gagal Diaktifkan',
        });
      }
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
  form.nominal = (pkg.has_active_discount && pkg.active_price) ? pkg.active_price : (pkg.price ?? pkg.active_price ?? 0);
  form.bukti_transfer = null;
  filePreview.value = null;
  uploadError.value = null;
  activeStep.value = 1;
  isModalOpen.value = true;
};

const startTrial = () => {
  isTrialInfoOpen.value = false;
  handleSelectPackage(defaultMonthlyPackages[0]);
};

// Clipboard copying utility
const copyBtnText = ref({
  rek: 'Copy',
  nominal: 'Copy'
});

const handleCopy = (text, type) => {
  let contentToCopy = text;
  if (type === 'rek') {
    const match = String(text || '').match(/\d{6,}/);
    if (match) {
      contentToCopy = match[0];
    }
  }

  const doCopy = (val) => {
    if (navigator?.clipboard?.writeText) {
      return navigator.clipboard.writeText(val);
    }
    return new Promise((resolve, reject) => {
      try {
        const el = document.createElement('textarea');
        el.value = val;
        el.style.position = 'fixed';
        el.style.opacity = '0';
        document.body.appendChild(el);
        el.select();
        document.execCommand('copy');
        document.body.removeChild(el);
        resolve();
      } catch (err) {
        reject(err);
      }
    });
  };

  doCopy(contentToCopy).then(() => {
    copyBtnText.value[type] = '✓ Copied';
    setTimeout(() => {
      copyBtnText.value[type] = 'Copy';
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
  reader.onload = (ev) => {
    filePreview.value = ev.target.result;
  };
  reader.readAsDataURL(file);
};

const triggerFileInput = () => {
  fileInput.value.click();
};

const handleSubmit = () => {
  if (!form.bukti_transfer) {
    uploadError.value = 'Silakan upload bukti transfer Anda terlebih dahulu.';
    return;
  }

  form.post('/langganan/kirim', {
    onSuccess: () => {
      activeStep.value = 3;
    },
    onError: (errors) => {
      uploadError.value = errors.error || 'Terjadi kesalahan. Silakan coba lagi.';
    }
  });
};

const handleCloseModal = () => {
  isModalOpen.value = false;
  selectedPackage.value = null;
  form.reset();
};
</script>

<template>
  <Head>
    <title>Paket Langganan | Avenir Research</title>
    <meta name="description" content="Pilih akses Avenir Research untuk riset ekuitas, berita pasar, Desk Brief, dan Avenir Terminal." />
    <meta property="og:title" content="Paket Langganan | Avenir Research" />
    <meta property="og:description" content="Akses riset dan intelijen pasar modal Indonesia dalam satu langganan." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/avenir-editorial-desk.webp" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="avenir-v2 subscription-home">
    <a href="#main-content" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="subscription" @auth-request="openAuth" />

    <main id="main-content" tabindex="-1">
      <section class="briefing-strip" aria-label="Informasi langganan Avenir">
        <div class="shell briefing-inner">
          <strong>AVENIR ACCESS PLANS</strong>
          <span>Pilih akses untuk Research Desk, Desk Brief, Ownership Intelligence, Terminal, dan Watchlist.</span>
          <a href="#pricing-title">Lihat paket →</a>
        </div>
      </section>

      <section class="hero shell" aria-labelledby="subscription-title">
        <div class="hero-copy">
          <p class="eyebrow">PAKET LANGGANAN</p>
          <h1 id="subscription-title">Konteks yang lebih jernih untuk setiap keputusan.</h1>
          <p>Baca riset ekuitas, berita pasar, dan perangkat analisis Avenir dalam satu akses. Bayar satu kali, tanpa perpanjangan otomatis.</p>
        </div>
        <aside class="hero-note" aria-label="Ringkasan proses langganan">
          <span class="note-index">01—03</span>
          <h2>Tiga langkah, tanpa proses yang rumit.</h2>
          <p>Pilih paket, lakukan transfer, lalu unggah bukti pembayaran. Verifikasi selesai paling lambat 1×24 jam.</p>
        </aside>
      </section>

      <section v-if="status === 'guest' || status === 'pending' || status === 'active'" class="status-section shell" aria-live="polite">
        <div v-if="status === 'guest'" class="status-banner">
          <div><span class="banner-label">STATUS AKUN</span><strong>Masuk untuk memilih paket</strong></div>
          <p>Gunakan akun Avenir Anda atau buat akun baru sebelum melanjutkan pembayaran.</p>
          <button class="banner-action" type="button" @click="openAuth('login')">MASUK / DAFTAR</button>
        </div>

        <div v-else-if="status === 'pending' && pendingSubmission" class="status-banner pending-banner">
          <div><span class="banner-label">MENUNGGU VERIFIKASI</span><strong>{{ getPaketLabel(pendingSubmission.paket) }}</strong></div>
          <p>Bukti pembayaran Rp {{ pendingSubmission.nominal.toLocaleString('id-ID') }} sudah terkirim. Tim kami akan memverifikasinya maksimal 1×24 jam.</p>
        </div>

        <div v-else-if="status === 'active'" class="status-banner active-banner">
          <div><span class="banner-label">PAKET AKTIF</span><strong>{{ currentPackage?.name || 'Akses premium Avenir' }}</strong></div>
          <p>Akses Anda mencakup {{ activeAccess.join(', ') }}<template v-if="currentAccessEndsAt"> hingga {{ currentAccessEndsAt }}</template>.</p>
          <a class="banner-action" href="#pricing-title">LIHAT OPSI UPGRADE</a>
        </div>
      </section>

      <section v-if="status !== 'active'" class="access-guide shell" aria-labelledby="access-guide-title">
        <div>
          <p class="eyebrow">AKSES AKUN</p>
          <h2 id="access-guide-title">Pilih akses sesuai kebutuhan Anda.</h2>
        </div>
        <div class="access-guide-grid">
          <article><strong>Akun gratis</strong><p>Baca halaman publik dan preview konten. Research Desk, artikel premium, serta perangkat analisis tetap terkunci.</p></article>
          <article><strong>Avenir Basic</strong><p>Buka Research Desk, artikel premium, dan Market News premium untuk mendalami emiten dan konteks pasar.</p></article>
          <article><strong>Avenir Pro</strong><p>Buka Desk Brief, Ownership Intelligence, Avenir Terminal, dan Watchlist untuk pemantauan pasar real-time.</p></article>
          <article><strong>Avenir Platinum</strong><p>Gabungkan seluruh fitur riset & analisis, plus benefit eksklusif WhatsApp Group Premium Avenir dan Monthly Webinar.</p></article>
        </div>
      </section>

      <section class="pricing-section shell" aria-labelledby="pricing-title">
        <div class="section-heading">
          <div>
            <p class="eyebrow">PILIH AKSES</p>
            <h2 id="pricing-title">Pilih akses yang Anda perlukan.</h2>
          </div>
          <div class="billing-toggle-wrap">
            <span class="billing-saving-badge">HEMAT S/D 50%</span>
            <div class="billing-toggle" aria-label="Pilih periode tagihan">
              <button type="button" :class="{ active: billingCycle === 'bulan' }" :aria-pressed="billingCycle === 'bulan'" @click="billingCycle = 'bulan'">Bulanan</button>
              <button type="button" :class="{ active: billingCycle === 'tahun' }" :aria-pressed="billingCycle === 'tahun'" @click="billingCycle = 'tahun'">Tahunan</button>
            </div>
          </div>
        </div>

        <div class="pricing-cycle-summary" aria-live="polite">
          <strong>{{ billingCycle === 'bulan' ? 'Paket Bulanan' : 'Paket Tahunan' }}</strong>
          <span>{{ billingCycle === 'bulan' ? 'Bayar untuk akses 30 hari.' : 'Bayar sekali untuk akses 1 tahun dengan biaya efektif per bulan yang lebih rendah.' }}</span>
        </div>

        <div v-if="activePackages.length" :key="billingCycle" class="pricing-grid">
          <article
            v-for="pkg in activePackages"
            :key="pkg.id"
            class="pricing-card"
            :class="{
              'featured-tier': pkg.badge?.includes('Populer') || pkg.badge?.includes('Bundle') || pkg.badge?.includes('All-in-One') || pkg.badge?.includes('Best Value'),
              'free-tier': pkg.isTrial,
              'is-current': isCurrentPackage(pkg),
              'is-disabled': isPackageDisabled(pkg),
            }"
          >
            <div class="plan-body">
              <span class="plan-label" :class="{ 'plan-label-placeholder': !pkg.badge }">{{ isCurrentPackage(pkg) ? 'Paket Anda' : (pkg.badge || 'Paket') }}</span>
              <h3>{{ pkg.name }}</h3>
              <div v-if="pkg.has_active_discount" class="original-price"><del>Rp {{ pkg.priceStr }}</del><span>Hemat {{ pkg.discount_percent }}%</span></div>
              <div class="price-row">
                <span>Rp</span><strong>{{ pkg.has_active_discount ? pkg.activePriceStr : pkg.priceStr }}</strong><small>{{ pkg.durationDays > 31 ? '/ tahun' : '/ bulan' }}</small>
              </div>
              <p class="plan-period">{{ pkg.durationDays > 31 ? `Sekali bayar · setara Rp ${pkg.monthlyPriceStr}/bulan` : 'Akses selama 30 hari · tanpa perpanjangan otomatis' }}</p>
              <ul class="plan-features"><li v-for="feature in packageFeatures(pkg)" :key="feature">{{ feature }}</li></ul>
              <button type="button" class="plan-button" :disabled="isPackageDisabled(pkg)" @click="handleSelectPackage(pkg)">{{ packageActionLabel(pkg) }}</button>
            </div>
          </article>
        </div>
        <div v-else class="empty-packages" role="status">
          <strong>Paket belum tersedia.</strong>
          <span>Silakan kembali beberapa saat lagi atau hubungi tim Avenir.</span>
        </div>
      </section>

      <section class="comparison-section" aria-labelledby="comparison-title">
        <div class="shell">
          <div class="comparison-heading">
            <div>
              <p class="eyebrow">CAKUPAN AKSES</p>
              <h2 id="comparison-title">Cakupan setiap paket.</h2>
            </div>
            <p>Basic untuk riset ekuitas. Pro untuk terminal dan pemantauan pasar. Platinum menggabungkan seluruh fitur + benefit VIP.</p>
          </div>
          <div class="table-wrap">
            <table class="comparison-table">
              <thead><tr><th>Fitur &amp; Benefit</th><th>Avenir Basic</th><th>Avenir Pro</th><th>Avenir Platinum</th></tr></thead>
              <tbody>
                <tr><th scope="row">Beranda &amp; Preview Publik</th><td>✓</td><td>✓</td><td>✓</td></tr>
                <tr><th scope="row">Research Desk (Laporan Emiten)</th><td>✓</td><td>—</td><td>✓</td></tr>
                <tr><th scope="row">Artikel Premium</th><td>✓</td><td>—</td><td>✓</td></tr>
                <tr><th scope="row">Market News Premium</th><td>✓</td><td>—</td><td>✓</td></tr>
                <tr><th scope="row">Desk Brief (Market Insights)</th><td>—</td><td>✓</td><td>✓</td></tr>
                <tr><th scope="row">Ownership Intelligence</th><td>—</td><td>✓</td><td>✓</td></tr>
                <tr><th scope="row">Avenir Terminal</th><td>—</td><td>✓</td><td>✓</td></tr>
                <tr><th scope="row">Watchlist Saham</th><td>—</td><td>✓</td><td>✓</td></tr>
                <tr><th scope="row">WhatsApp Group Premium Avenir</th><td>—</td><td>—</td><td>✓</td></tr>
                <tr><th scope="row">Monthly Exclusive Webinar</th><td>—</td><td>—</td><td>✓</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="faq-section shell" aria-labelledby="faq-title">
        <div class="faq-intro">
          <p class="eyebrow">SEBELUM BERLANGGANAN</p>
          <h2 id="faq-title">Sebelum memilih.</h2>
          <p>Ringkasan aktivasi, masa akses, dan pembayaran.</p>
        </div>
        <div class="faq-list">
          <article><h3>Berapa lama proses aktivasi?</h3><p>Setelah bukti transfer diunggah, tim kami melakukan verifikasi maksimal <strong>1×24 jam</strong>, dan umumnya lebih cepat pada hari kerja.</p></article>
          <article><h3>Apa yang saya dapatkan?</h3><p>Akses mengikuti cakupan paket yang dipilih, termasuk katalog riset, artikel, Desk Brief, atau perangkat analisis Avenir.</p></article>
          <article><h3>Apakah ada perpanjangan otomatis?</h3><p>Tidak. Pembayaran dilakukan satu kali melalui transfer. Akun kembali ke akses gratis setelah masa paket berakhir.</p></article>
          <article><h3>Bagaimana jika bukti transfer ditolak?</h3><p>Kami akan mengirim alasan penolakan melalui email. Anda dapat mengunggah kembali bukti yang lebih jelas atau nominal yang sesuai.</p></article>
          <article><h3>Apakah harga paket sudah final?</h3><p>Harga pada saat pembayaran berlaku sampai masa paket Anda berakhir, sekalipun ada penyesuaian harga setelahnya.</p></article>
        </div>
      </section>
    </main>

    <Footer />

    <Transition name="fade">
      <div v-if="isTrialInfoOpen" class="trial-overlay" role="dialog" aria-modal="true" aria-labelledby="trial-title" @click.self="isTrialInfoOpen = false">
        <div class="trial-box">
          <button class="trial-close" type="button" aria-label="Tutup informasi trial" @click="isTrialInfoOpen = false">TUTUP</button>
          <p class="eyebrow">AKSES PERKENALAN</p>
          <h2 id="trial-title">Coba akses premium selama 7 hari.</h2>
          <p>Baca riset dan gunakan perangkat Avenir tanpa biaya selama masa trial. Tidak ada perpanjangan otomatis.</p>
          <div class="trial-points"><span>7 HARI</span><span>GRATIS</span><span>TANPA KOMITMEN</span></div>
          <div class="trial-actions">
            <button type="button" class="primary-action" @click="startTrial">MULAI TRIAL GRATIS</button>
            <button type="button" class="secondary-action" @click="isTrialInfoOpen = false">LIHAT PAKET</button>
          </div>
        </div>
      </div>
    </Transition>

    <Transition name="fade">
      <div v-if="isModalOpen" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="payment-title" @click.self="handleCloseModal">
        <div class="modal-box">
          <button class="modal-close" type="button" aria-label="Tutup dialog pembayaran" @click="handleCloseModal">TUTUP</button>

          <div v-if="activeStep === 1" class="modal-step">
            <div class="step-progress" aria-label="Langkah 1 dari 3"><span class="active">01</span><span>02</span><span>03</span></div>
            <h2 id="payment-title">Transfer ke rekening berikut.</h2>
            <p class="modal-subtitle">Pastikan nominal transfer sesuai agar verifikasi berjalan lebih cepat.</p>
            <div class="selected-package"><span>PAKET DIPILIH</span><strong>{{ selectedPackage?.name }}</strong></div>
            <div class="bank-details">
              <div class="account-detail"><span>REKENING TUJUAN</span><strong>{{ bankAccountInfo }}</strong><button type="button" :class="{ copied: copyBtnText.rek.includes('✓') }" @click="handleCopy(bankAccountInfo, 'rek')">{{ copyBtnText.rek.includes('✓') ? 'TERSALIN' : 'SALIN REKENING' }}</button></div>
              <div class="amount-detail"><span>NOMINAL TRANSFER</span><strong>Rp {{ (form.nominal || 0).toLocaleString('id-ID') }}</strong><button type="button" :class="{ copied: copyBtnText.nominal.includes('✓') }" @click="handleCopy(String(form.nominal || 0), 'nominal')">{{ copyBtnText.nominal }}</button></div>
            </div>
            <p class="info-note"><strong>Catatan:</strong> Simpan struk atau tangkapan layar pembayaran untuk langkah berikutnya.</p>
            <div class="modal-actions"><button type="button" class="primary-action" @click="activeStep = 2">SAYA SUDAH TRANSFER</button><button type="button" class="secondary-action" @click="handleCloseModal">Batal</button></div>
          </div>

          <div v-if="activeStep === 2" class="modal-step">
            <div class="step-progress" aria-label="Langkah 2 dari 3"><span class="complete">01</span><span class="active">02</span><span>03</span></div>
            <h2 id="payment-title">Unggah bukti transfer.</h2>
            <p class="modal-subtitle">Gunakan file JPG, PNG, atau WEBP dengan ukuran maksimal 3 MB.</p>
            <div v-if="uploadError" class="upload-error" role="alert">{{ uploadError }}</div>
            <input ref="fileInput" class="hidden-file-input" type="file" accept="image/jpeg,image/png,image/webp" @change="handleFileChange" />
            <button type="button" class="upload-zone" :class="{ 'has-file': filePreview }" @click="triggerFileInput">
              <span v-if="!filePreview" class="upload-placeholder"><strong>PILIH BUKTI PEMBAYARAN</strong><small>JPG, PNG, WEBP · MAKS. 3 MB</small></span>
              <span v-else class="upload-preview"><img :src={filePreview} alt="Pratinjau bukti transfer" /><small>{{ form.bukti_transfer?.name }}</small></span>
            </button>
            <div class="modal-actions"><button type="button" class="primary-action" :disabled="form.processing || !form.bukti_transfer" @click="handleSubmit">{{ form.processing ? 'MENGIRIM…' : 'KIRIM BUKTI PEMBAYARAN' }}</button><button type="button" class="secondary-action" :disabled="form.processing" @click="activeStep = 1">Kembali</button></div>
          </div>

          <div v-if="activeStep === 3" class="modal-step success-step">
            <div class="step-progress" aria-label="Langkah 3 dari 3"><span class="complete">01</span><span class="complete">02</span><span class="active">03</span></div>
            <div class="success-mark">✓</div>
            <h2 id="payment-title">Bukti pembayaran terkirim.</h2>
            <p class="modal-subtitle">Tim kami akan memverifikasi pembayaran maksimal 1×24 jam. Konfirmasi akses dikirim ke <strong>{{ user?.email }}</strong>.</p>
            <div class="modal-actions"><button type="button" class="primary-action" @click="handleCloseModal">TUTUP</button></div>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: #ffffff !important; }
:global(body) { margin: 0; background: #ffffff !important; }

.subscription-home {
  --emerald: #008f5a;
  --ink: #111713;
  --paper: #ffffff;
  --muted: #667069;
  min-height: 100dvh;
  overflow-x: clip;
  background: var(--paper);
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}
.subscription-home *, .subscription-home *::before, .subscription-home *::after { box-sizing: border-box; border-radius: 0 !important; }
.subscription-home a, .subscription-home button { color: inherit; }
.subscription-home button { font-family: inherit; }
.subscription-home a:focus-visible, .subscription-home button:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }

.briefing-strip {
  background: var(--ink);
  color: var(--paper);
}
.briefing-inner {
  min-height: 46px;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 20px;
  font-size: 12px;
}
/* Strip ini kebalikan warna halaman, jadi aksennya dicampur warna kertas supaya terbaca di dua tema. */
.briefing-inner > strong {
  color: color-mix(in srgb, var(--emerald) 35%, var(--paper));
  letter-spacing: .1em;
}
.briefing-inner a {
  color: color-mix(in srgb, var(--emerald) 35%, var(--paper));
  font-weight: 800;
  text-decoration: none;
}
.briefing-inner a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}

.hero { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(280px, 1fr); border-inline: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.hero-copy { min-height: 430px; display: flex; flex-direction: column; justify-content: space-between; padding: clamp(36px, 4vw, 56px); border-right: 1px solid var(--ink); }
.eyebrow { margin: 0 0 16px; color: var(--emerald); font-size: 12px; font-weight: 900; letter-spacing: .14em; text-transform: uppercase; }
.hero h1 { margin: 0 0 24px; font-size: clamp(42px, 4vw, 56px); font-weight: 900; letter-spacing: 0; line-height: 1.05; text-wrap: balance; }
.hero-copy > p:not(.eyebrow) { max-width: 58ch; margin: 0; font-size: 17px; line-height: 1.6; }
.hero-note { min-height: 430px; display: flex; flex-direction: column; justify-content: space-between; padding: clamp(30px, 3.2vw, 48px); background: #f7faf8; }
.note-index { color: var(--muted); font-size: 12px; font-weight: 900; letter-spacing: .12em; }
.hero-note h2 { margin: 0 0 16px; font-size: 28px; font-weight: 900; letter-spacing: 0; line-height: 1.2; }
.hero-note p { margin: 0; color: var(--muted); font-size: 16px; line-height: 1.65; }

.status-section { padding-top: 32px; }
.status-banner { display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; padding: 18px 24px; border: 1px solid var(--ink); background: var(--paper); }
.status-banner > div { display: flex; flex-direction: column; gap: 4px; }
.status-banner strong { font-size: 18px; font-weight: 900; }
.banner-label { color: var(--emerald); font-size: 12px; font-weight: 900; letter-spacing: .1em; }
.status-banner p { margin: 0; color: var(--muted); font-size: 16px; }
.active-banner { background: #f0f8f4; border-color: var(--emerald); }
.active-banner .banner-label { color: var(--emerald); }
.banner-action { padding: 9px 16px; border: 1px solid var(--ink); background: var(--ink); color: var(--paper) !important; font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none; cursor: pointer; transition: background-color 160ms ease; }
.banner-action:hover { background: var(--emerald); border-color: var(--emerald); }

.access-guide { display: grid; grid-template-columns: minmax(220px, .72fr) minmax(0, 1.28fr); gap: 32px; padding-top: clamp(44px, 6vw, 72px); }
.access-guide h2 { max-width: 11ch; margin: 0; font-size: 32px; font-weight: 900; letter-spacing: 0; line-height: 1.15; }
.access-guide-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border-top: 1px solid var(--ink); border-left: 1px solid var(--ink); }
.access-guide-grid article { min-height: 150px; padding: 20px; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.access-guide-grid strong { display: block; font-size: 18px; font-weight: 900; letter-spacing: 0; }
.access-guide-grid p { margin: 9px 0 0; color: var(--muted); font-size: 16px; line-height: 1.55; }

.pricing-section { padding-block: clamp(56px, 7vw, 92px); }
.section-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 28px; flex-wrap: wrap; margin-bottom: 36px; }
.section-heading .eyebrow { margin-bottom: 10px; }
.section-heading h2, .comparison-heading h2, .faq-intro h2 { margin: 0; font-size: 32px; font-weight: 900; letter-spacing: 0; line-height: 1.2; }
.billing-toggle-wrap { position: relative; flex: none; padding-top: 22px; }
.billing-saving-badge { position: absolute; top: 0; right: 0; padding: 3px 7px; background: var(--emerald); color: var(--paper); font-size: 9px; font-weight: 900; letter-spacing: .07em; line-height: 1; }
.billing-toggle { display: flex; flex: none; border: 1px solid var(--ink); }
.billing-toggle button { min-height: 46px; display: inline-flex; align-items: center; gap: 10px; padding: 0 18px; border: 0; border-right: 1px solid var(--ink); background: var(--paper); font-size: 12px; font-weight: 800; cursor: pointer; transition: background-color 160ms ease, color 160ms ease; }
.billing-toggle button:last-child { border-right: 0; }
.billing-toggle button.active { background: var(--ink); color: var(--paper); }
.pricing-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); align-items: stretch; border-left: 1px solid var(--ink); }
.pricing-cycle-summary { display: flex; align-items: baseline; gap: 10px; margin: 0 0 14px; color: var(--muted); font-size: 16px; }
.pricing-cycle-summary strong { color: var(--ink); font-size: 12px; font-weight: 900; letter-spacing: .06em; text-transform: uppercase; }
.pricing-card { position: relative; min-width: 0; display: flex; flex-direction: column; min-height: 100%; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); background: var(--paper); transition: transform 180ms ease, background-color 180ms ease; }
.pricing-card:hover { transform: translateY(-3px); }
.pricing-card.featured-tier { background: #f0f8f4; }
.pricing-card.is-current { border-top: 4px solid var(--emerald); background: #edf7f0; }
.pricing-card.is-disabled { opacity: .72; }
.pricing-card.is-disabled:hover { transform: none; }
.plan-cover { aspect-ratio: 16 / 8.5; overflow: hidden; border-bottom: 1px solid var(--ink); background: var(--ink); }
.plan-cover img { width: 100%; height: 100%; display: block; object-fit: cover; filter: grayscale(1) contrast(1.08); transition: transform 400ms ease, filter 250ms ease; }
.pricing-card:hover .plan-cover img { transform: scale(1.02); filter: grayscale(.35) contrast(1.08); }
.plan-body { min-height: 390px; height: 100%; display: flex; flex-direction: column; padding: clamp(24px, 3vw, 38px); }
.plan-label { width: fit-content; margin-bottom: 18px; padding: 5px 8px; background: var(--emerald); color: var(--paper); font-size: 9px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.plan-label-placeholder { visibility: hidden; }
.plan-body h3 { min-height: 2.1em; margin: 0 0 30px; font-size: 20px; font-weight: 900; letter-spacing: 0; line-height: 1.25; text-wrap: balance; }
.original-price { min-height: 25px; display: flex; align-items: center; gap: 8px; margin-bottom: 8px; color: var(--muted); font-size: 11px; font-variant-numeric: tabular-nums; }
.original-price span { color: var(--emerald); font-size: 9px; font-weight: 900; letter-spacing: .06em; }
.original-price.price-placeholder span { color: var(--muted); }
.price-row { display: flex; align-items: end; flex-wrap: wrap; gap: 4px 6px; font-family: var(--font-mono, system-ui); font-variant-numeric: tabular-nums; }
.price-row > span { margin-bottom: 5px; color: var(--emerald); font-size: 14px; font-weight: 900; }
.price-row strong { font-size: clamp(34px, 3.5vw, 52px); font-weight: 900; letter-spacing: -.055em; line-height: .9; }
.price-row small { margin-bottom: 4px; color: var(--muted); font-size: 12px; }
.price-row.is-free strong { color: var(--emerald); font-size: clamp(30px, 3vw, 42px); letter-spacing: -.04em; }
.free-tier { border-top: 4px solid var(--emerald); }
.free-tier .plan-label { background: var(--ink); }
.annual-total { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; margin: 14px 0 0; padding-top: 14px; border-top: 1px solid rgba(17, 23, 19, .18); font-family: var(--font-mono, system-ui); font-variant-numeric: tabular-nums; }
.annual-total span { width: 100%; color: var(--muted); font-size: 10px; font-weight: 900; letter-spacing: .07em; text-transform: uppercase; }
.annual-total strong { font-size: 16px; font-weight: 900; letter-spacing: -.02em; }
.annual-total small { color: var(--muted); font-size: 11px; }
.monthly-note { min-height: 22px; margin: 14px 0 30px; color: var(--muted); font-size: 12px; }
.plan-period { min-height: 38px; margin: 14px 0 18px; color: var(--muted); font-size: 16px; line-height: 1.55; }
.plan-features { display: grid; gap: 8px; margin: 0 0 24px; padding: 0; list-style: none; }
.plan-features li { display: flex; gap: 8px; color: var(--ink); font-size: 16px; line-height: 1.5; }
.plan-features li::before { content: '✓'; flex: none; color: var(--emerald); font-weight: 900; }
.plan-button { width: 100%; min-height: 50px; margin-top: auto; border: 1px solid var(--ink); background: var(--ink); color: var(--paper) !important; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; transition: background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.featured-tier .plan-button { background: var(--emerald); border-color: var(--emerald); }
.plan-button:hover { background: var(--emerald); border-color: var(--emerald); }
.plan-button:disabled { border-color: var(--muted); background: transparent; color: var(--muted) !important; cursor: not-allowed; }
.plan-button:active, .banner-action:active, .primary-action:active { transform: translateY(1px); }
.save-note { min-height: 16px; margin-top: 13px; color: var(--muted); font-size: 10px; text-align: center; }
.empty-packages { min-height: 220px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 32px; border: 1px solid var(--ink); }
.empty-packages strong { font-size: 24px; font-weight: 900; }

.comparison-section { border-block: 1px solid var(--ink); background: #f7faf8; padding-block: clamp(56px, 7vw, 84px); }
.comparison-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 32px; flex-wrap: wrap; margin-bottom: 36px; }
.comparison-heading .eyebrow { margin-bottom: 8px; }
.comparison-heading > p { max-width: 48ch; margin: 0; color: var(--muted); font-size: 15px; }
.table-wrap { overflow-x: auto; border: 1px solid var(--ink); background: var(--paper); }
.comparison-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.comparison-table th, .comparison-table td { padding: 16px 20px; border-bottom: 1px solid var(--ink); text-align: left; }
.comparison-table thead th { background: #f0f4f1; font-size: 12px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.comparison-table thead th:first-child { width: 34%; }
.comparison-table tbody th { font-weight: 700; }
.comparison-table td { color: var(--muted); font-weight: 800; text-align: center; }
.comparison-table td:nth-child(4), .comparison-table thead th:nth-child(4) { background: rgba(0, 143, 90, 0.05); color: var(--emerald); }

.faq-section { display: grid; grid-template-columns: minmax(260px, 1fr) minmax(0, 2fr); gap: clamp(32px, 5vw, 64px); padding-block: clamp(56px, 7vw, 92px); }
.faq-intro { position: sticky; top: 32px; align-self: start; }
.faq-intro > p:last-child { margin: 12px 0 0; color: var(--muted); font-size: 15px; line-height: 1.6; }
.faq-list article { padding-bottom: 24px; margin-bottom: 24px; border-bottom: 1px solid rgba(17, 23, 19, 0.15); }
.faq-list article:first-child { padding-top: 0; }
.faq-list h3 { margin: 0 0 10px; font-size: 20px; font-weight: 800; letter-spacing: 0; }
.faq-list p { margin: 0; color: var(--muted); font-size: 16px; line-height: 1.65; }


.modal-overlay { position: fixed; inset: 0; z-index: 100; display: flex; align-items: center; justify-content: center; padding: 24px; background: rgba(17, 23, 19, 0.72); backdrop-filter: blur(4px); }
.modal-box { position: relative; width: min(100%, 540px); max-height: 90dvh; overflow-y: auto; background: var(--paper); border: 2px solid var(--ink); padding: clamp(28px, 4vw, 44px); box-shadow: 12px 12px 0 var(--emerald); }
.modal-close { position: absolute; top: 18px; right: 18px; border: 1px solid var(--ink); background: transparent; padding: 6px 10px; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; }
.step-progress { display: flex; gap: 8px; margin-bottom: 22px; }
.step-progress span { width: 32px; height: 4px; background: #e0e5e2; font-size: 0; }
.step-progress span.active { background: var(--emerald); }
.step-progress span.complete { background: var(--ink); }
.modal-step h2 { margin: 0 0 8px; font-size: 24px; font-weight: 900; letter-spacing: 0; line-height: 1.25; }
.modal-subtitle { margin: 0 0 24px; color: var(--muted); font-size: 16px; line-height: 1.5; }
.selected-package { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border: 1px solid var(--ink); background: #f0f8f4; margin-bottom: 16px; }
.selected-package span, .bank-details span { color: var(--muted); font-size: 12px; font-weight: 900; letter-spacing: .08em; }
.selected-package strong { font-size: 18px; font-weight: 900; }
.bank-details { display: grid; gap: 10px; margin-bottom: 16px; }
.account-detail, .amount-detail { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 6px 12px; padding: 14px 16px; border: 1px solid var(--ink); }
.account-detail { background: #f7faf8; }
.account-detail > span, .account-detail > strong { grid-column: 1; }
.account-detail strong { font-size: 14px; font-weight: 900; letter-spacing: .02em; }
.amount-detail { background: var(--paper); border-color: var(--emerald); }
.amount-detail strong { font-size: 20px; font-weight: 900; color: var(--emerald); }
.bank-details button { grid-column: 2; grid-row: 1 / span 2; padding: 8px 12px; border: 1px solid var(--ink); background: var(--paper); font-size: 12px; font-weight: 900; letter-spacing: .06em; cursor: pointer; white-space: nowrap; transition: background-color 140ms ease; }
.bank-details button:hover, .bank-details button.copied { background: var(--ink); color: var(--paper) !important; }
.info-note { margin: 0 0 24px; padding: 10px 14px; background: #fffbe6; border-left: 3px solid #d4a017; color: #5a4500; font-size: 14px; line-height: 1.5; }
.modal-actions { display: flex; gap: 10px; flex-wrap: wrap; }
.primary-action, .secondary-action { flex: 1; min-height: 46px; display: inline-flex; align-items: center; justify-content: center; padding: 0 16px; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; transition: background-color 160ms ease, opacity 160ms ease; }
.primary-action { border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper) !important; }
.primary-action:hover:not(:disabled) { background: var(--ink); border-color: var(--ink); }
.primary-action:disabled { opacity: .5; cursor: not-allowed; }
.secondary-action { border: 1px solid var(--ink); background: transparent; color: var(--ink); }
.secondary-action:hover:not(:disabled) { background: #f0f4f1; }
.hidden-file-input { display: none; }
.upload-error { margin-bottom: 12px; padding: 10px 14px; border: 1px solid #d9383a; background: #fff0f0; color: #d9383a; font-size: 14px; font-weight: 700; }
.upload-zone { width: 100%; min-height: 160px; display: flex; align-items: center; justify-content: center; padding: 20px; border: 2px dashed var(--ink); background: #f7faf8; cursor: pointer; margin-bottom: 20px; transition: border-color 160ms ease, background-color 160ms ease; }
.upload-zone:hover, .upload-zone.has-file { border-color: var(--emerald); background: #f0f8f4; }
.upload-placeholder, .upload-preview { display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center; }
.upload-placeholder strong { font-size: 14px; font-weight: 900; letter-spacing: .06em; }
.upload-placeholder small, .upload-preview small { color: var(--muted); font-size: 12px; }
.upload-preview img { max-height: 140px; max-width: 100%; object-fit: contain; border: 1px solid var(--ink); margin-bottom: 6px; }
.success-step { text-align: center; }
.success-step .step-progress { justify-content: center; }
.success-mark { width: 56px; height: 56px; margin: 0 auto 16px; border: 2px solid var(--emerald); background: #f0f8f4; color: var(--emerald); display: flex; align-items: center; justify-content: center; font-size: 24px; font-weight: 900; }
.success-step h2, .success-step .modal-subtitle { text-align: center; }

.trial-overlay { position: fixed; inset: 0; z-index: 101; display: flex; align-items: center; justify-content: center; padding: 24px; background: rgba(17, 23, 19, .72); backdrop-filter: blur(4px); }
.trial-box { position: relative; width: min(100%, 500px); padding: clamp(30px, 5vw, 52px); border: 2px solid var(--ink); background: var(--paper); box-shadow: 12px 12px 0 var(--emerald); }
.trial-box .eyebrow { margin-bottom: 14px; }
.trial-box h2 { max-width: 12ch; margin: 0 0 16px; font-size: 32px; font-weight: 900; letter-spacing: 0; line-height: 1.2; }
.trial-box > p:not(.eyebrow) { max-width: 42ch; margin: 0; color: var(--muted); font-size: 16px; line-height: 1.65; }
.trial-close { position: absolute; top: 18px; right: 18px; border: 1px solid var(--ink); background: transparent; padding: 6px 10px; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; }
.trial-points { display: flex; flex-wrap: wrap; gap: 8px; margin: 28px 0; }
.trial-points span { padding: 6px 8px; border: 1px solid var(--ink); font-size: 10px; font-weight: 900; letter-spacing: .07em; }
.trial-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.fade-enter-active, .fade-leave-active { transition: opacity 200ms ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

@media (max-width: 1100px) {
  .hero { grid-template-columns: 1fr; }
  .hero-copy { min-height: auto; border-right: 0; border-bottom: 1px solid var(--ink); }
}

@media (max-width: 820px) {
  .shell { width: min(100% - 32px, 1440px); }
  .hero { border-inline: 0; }
  .hero-copy { padding: 40px 24px; }
  .hero-note { min-height: auto; padding: 32px 24px; }
  .status-banner { flex-direction: column; align-items: flex-start; }
  .banner-action { width: 100%; text-align: center; }
  .access-guide { grid-template-columns: 1fr; gap: 26px; }
  .section-heading { align-items: flex-start; flex-direction: column; }
  .pricing-cycle-summary { align-items: flex-start; flex-direction: column; gap: 3px; }
  .pricing-grid { grid-template-columns: 1fr; border-left: 0; }
  .pricing-card { border-left: 1px solid var(--ink); }
  .comparison-heading, .faq-section { grid-template-columns: 1fr; }
  .faq-section { gap: 54px; }
  .faq-intro { position: static; }
}

@media (max-width: 560px) {
  .access-guide-grid { grid-template-columns: 1fr; }
  .access-guide-grid article { min-height: auto; }
  .shell { width: min(100% - 24px, 1440px); }
  .briefing-inner { grid-template-columns: 1fr; gap: 6px; padding: 10px 0; }
  .hero-copy { min-height: 480px; padding: 44px 20px; }
  .hero h1 { font-size: 40px; }
  .hero-copy > p:not(.eyebrow) { font-size: 16px; }
  .hero-note { min-height: 280px; padding: 32px 20px; }
  .status-section { width: 100%; padding-top: 0; }
  .status-banner { border-inline: 0; }
  .pricing-section { padding-top: 66px; padding-bottom: 74px; }
  .billing-toggle-wrap { width: 100%; }
  .billing-toggle { width: 100%; }
  .billing-toggle button { flex: 1; justify-content: center; padding-inline: 10px; }
  .plan-body { min-height: 360px; }
  .comparison-section { padding-block: 64px 70px; }
  .comparison-heading { gap: 28px; }
  .faq-section { padding-top: 72px; padding-bottom: 78px; }
  .modal-overlay { padding: 12px; }
  .modal-box { max-height: calc(100dvh - 24px); padding: 42px 22px 24px; box-shadow: 8px 8px 0 var(--emerald); }
  .trial-overlay { padding: 12px; }
  .trial-box { padding: 44px 22px 26px; box-shadow: 8px 8px 0 var(--emerald); }
  .account-detail, .amount-detail { grid-template-columns: 1fr; }
  .amount-detail strong { grid-column: auto; }
}

/* Editorial refinement: quieter hierarchy, wider measure, fewer card effects. */
.hero { grid-template-columns: minmax(0, 2.2fr) minmax(260px, .8fr); }
.hero-copy { min-height: 390px; padding: clamp(44px, 6vw, 84px); }
.hero h1 { max-width: 14ch; font-size: 56px; line-height: 1.05; }
.hero-copy > p:not(.eyebrow) { max-width: 55ch; font-size: clamp(16px, 1.25vw, 18px); line-height: 1.65; }
.hero-note { min-height: 390px; background: var(--paper); border-left: 0; }
.hero-note h2 { max-width: 13ch; text-wrap: balance; }
.hero-note p { max-width: 38ch; font-size: 16px; }
.section-heading h2, .comparison-heading h2, .faq-intro h2 { max-width: 18ch; text-wrap: balance; }
.pricing-grid { border-top: 1px solid var(--ink); }
.pricing-card { border-bottom-color: var(--ink); }
.pricing-card:hover { transform: none; background: #f7faf8; }
.pricing-card.featured-tier { background: var(--ink); color: var(--paper); }
.pricing-card.featured-tier h3,
.pricing-card.featured-tier .price-row strong { color: var(--paper); }
.featured-tier .original-price,
.featured-tier .monthly-note,
.featured-tier .save-note,
.featured-tier .plan-period,
.featured-tier .plan-features li,
.featured-tier .price-row small { color: #d5ded8; }
.featured-tier .plan-features li::before,
.featured-tier .price-row > span { color: #6ee7a1; }
.featured-tier .plan-label { background: var(--paper); color: var(--ink); }
.featured-tier .plan-button { border-color: var(--paper); }
.plan-body { min-height: 370px; }
.plan-body h3 { min-height: 2.1em; max-width: 13ch; margin-bottom: 42px; }
.save-note { max-width: 34ch; margin-inline: auto; line-height: 1.45; }
.comparison-heading > p,
.faq-intro > p:last-child,
.faq-list p { font-size: 16px; line-height: 1.65; }
.faq-list h3 { font-size: 19px; }

@media (max-width: 1100px) {
  .hero { grid-template-columns: 1fr; }
  .hero-note { border-top: 1px solid var(--ink); }
}

@media (max-width: 560px) {
  .hero-copy { min-height: auto; padding-block: 64px 72px; }
  .hero h1 { font-size: 40px; }
  .hero-note { min-height: 0; gap: 48px; }
  .plan-body { min-height: 340px; }
  .comparison-table th, .comparison-table td { padding: 15px 14px; }
}

@media (prefers-reduced-motion: reduce) {
  .subscription-home *, .subscription-home *::before, .subscription-home *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}

:global(html[data-theme='dark']),
:global(html[data-theme='dark'] body) {
  background: #111613 !important;
}

:global(html[data-theme='dark']) .subscription-home {
  --ink: #e8eee9;
  --paper: #111613;
  --muted: #a6b2aa;
  --emerald: #25a873;
  color-scheme: dark;
  font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
  text-rendering: optimizeLegibility;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card {
  background: #18211d;
  border-color: rgba(232, 238, 233, .28);
  color: var(--ink);
}

:global(html[data-theme='dark']) .subscription-home .pricing-card:hover {
  background: #1d2a23;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier {
  background: #23352b;
  color: #e8eee9;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.is-current {
  background: #1d3025;
  border-top-color: #53d58f;
  color: #f3f7f4;
}

:global(html[data-theme='dark']) .subscription-home .active-banner,
:global(html[data-theme='dark']) .subscription-home .access-guide-grid article,
:global(html[data-theme='dark']) .subscription-home .hero-note,
:global(html[data-theme='dark']) .subscription-home .comparison-section,
:global(html[data-theme='dark']) .subscription-home .table-wrap {
  background: #18211d;
  color: #e8eee9;
}

:global(html[data-theme='dark']) .subscription-home .access-guide-grid p,
:global(html[data-theme='dark']) .subscription-home .plan-period,
:global(html[data-theme='dark']) .subscription-home .plan-features li,
:global(html[data-theme='dark']) .subscription-home .status-banner p {
  color: #c5d0c8;
}

:global(html[data-theme='dark']) .subscription-home .access-guide-grid,
:global(html[data-theme='dark']) .subscription-home .access-guide-grid article,
:global(html[data-theme='dark']) .subscription-home .comparison-table th,
:global(html[data-theme='dark']) .subscription-home .comparison-table td {
  border-color: rgba(232, 238, 233, .28);
}

:global(html[data-theme='dark']) .subscription-home .comparison-table thead th {
  background: #223028;
  color: #e8eee9;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.is-disabled {
  opacity: 1;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.free-tier {
  background: #18211d;
  border-top-color: var(--emerald);
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.free-tier .plan-label {
  background: var(--emerald);
  color: #0f1712;
}

:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier h3,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .price-row strong {
  color: #e8eee9;
}

:global(html[data-theme='dark']) .subscription-home .plan-label,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .plan-label {
  background: var(--emerald);
  color: #0f1712;
}

:global(html[data-theme='dark']) .subscription-home .original-price,
:global(html[data-theme='dark']) .subscription-home .monthly-note,
:global(html[data-theme='dark']) .subscription-home .annual-total span,
:global(html[data-theme='dark']) .subscription-home .annual-total small,
:global(html[data-theme='dark']) .subscription-home .save-note,
:global(html[data-theme='dark']) .subscription-home .price-row small,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .original-price,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .monthly-note,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .save-note {
  color: #a6b2aa;
}

:global(html[data-theme='dark']) .subscription-home .annual-total {
  border-top-color: rgba(232, 238, 233, .26);
}

:global(html[data-theme='dark']) .subscription-home .plan-button {
  background: #e8eee9;
  border-color: #e8eee9;
  color: #111613 !important;
}

:global(html[data-theme='dark']) .subscription-home .plan-button:hover,
:global(html[data-theme='dark']) .subscription-home .pricing-card.featured-tier .plan-button {
  background: var(--emerald);
  border-color: var(--emerald);
  color: #0f1712 !important;
}

:global(html[data-theme='dark']) .subscription-home .plan-button:disabled {
  border-color: #718078;
  background: #152019;
  color: #b9c5bd !important;
  opacity: 1;
}

:global(html[data-theme='dark']) .subscription-home .billing-toggle button {
  background: #18211d;
  color: var(--ink);
}

:global(html[data-theme='dark']) .subscription-home .billing-toggle button.active {
  background: var(--ink);
  color: var(--paper);
}

:global(html[data-theme='dark']) .subscription-home .billing-toggle button span {
  color: var(--emerald);
}
</style>
