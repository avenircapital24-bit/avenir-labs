<script setup>
import { Head, useForm, usePage, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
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
    saveText: 'Untuk pembaca riset',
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
    saveText: 'Untuk analisis pasar',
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
    saveText: 'Riset dan alat analisis',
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
    saveText: 'Semua fitur riset & terminal 1 tahun',
  },
];

const packageMeta = {
  trial: { badge: 'Coba Gratis', saveText: 'Coba akses premium selama 7 hari tanpa biaya.' },
  pro_bulan: { badge: 'Basic', saveText: 'Untuk pembaca riset' },
  plat_bulan: { badge: 'Pro', saveText: 'Untuk analisis pasar' },
  bundle_bulan: { badge: 'Platinum (Bundle)', saveText: 'Riset dan alat analisis' },
  pro_tahun: { badge: 'Basic - Hemat', saveText: 'Akses penuh 1 tahun' },
  plat_tahun: { badge: 'Pro - Best Value', saveText: 'Akses penuh 1 tahun' },
  bundle_tahun: { badge: 'Platinum - Paling Populer', saveText: 'Semua fitur riset & terminal 1 tahun' },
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
    'Semua fitur kedua paket',
    'Grup WA Premium & Webinar',
    'Research Desk, Artikel & Terminal'
  ];
  if (pkg.id.startsWith('plat_')) return [
    'Desk Brief & Ownership',
    'Avenir Terminal & Watchlist'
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
const isHighlightedPackage = (pkg) => (
  pkg.id.startsWith('plat_') ||
  pkg.badge?.includes('Best Value') ||
  pkg.badge?.includes('Populer')
);
const packageActionLabel = (pkg) => {
  if (isCurrentPackage(pkg)) return 'Paket aktif';
  if (props.status === 'pending') return isPendingPackage(pkg) ? 'Menunggu verifikasi' : 'Pembayaran diproses';
  if (!isLoggedIn.value) return 'Masuk untuk pilih';
  return 'Pilih paket';
};

// Payment & Trial Modal State (trial modal never auto-opens)
const isModalOpen = ref(false);
const isTrialInfoOpen = ref(false);
const canShowTrialTrigger = computed(() => !props.isSubscriber && !['pending', 'active'].includes(props.status));

// Mobile accordion state: first/active package expanded on mobile so all 3 packages + prices stay immediately visible
const expandedMobilePackageId = ref(null);
const activeExpandedPackageId = computed(() => {
  if (expandedMobilePackageId.value && activePackages.value.some((pkg) => pkg.id === expandedMobilePackageId.value)) {
    return expandedMobilePackageId.value;
  }
  const current = activePackages.value.find((pkg) => isCurrentPackage(pkg) || isPendingPackage(pkg));
  return current?.id || activePackages.value[0]?.id || null;
});
const toggleMobilePackage = (pkgId) => {
  expandedMobilePackageId.value = activeExpandedPackageId.value === pkgId ? null : pkgId;
};
const isMobileExpanded = (pkgId) => activeExpandedPackageId.value === pkgId;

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

const handleKeydown = (e) => {
  if (e.key !== 'Escape') return;
  if (isTrialInfoOpen.value) {
    isTrialInfoOpen.value = false;
    return;
  }
  if (isModalOpen.value && !form.processing) {
    handleCloseModal();
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown);
});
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
      <section id="paket" class="pricing-section shell" aria-labelledby="pricing-title">
        <div class="pricing-surface">
          <div class="pricing-header">
            <div class="pricing-heading-copy">
              <p class="eyebrow">PAKET LANGGANAN</p>
              <h1 id="pricing-title">Pilih akses AvenirLabs</h1>
              <p class="pricing-subtitle">
                Bandingkan fitur dan harga sebelum memilih paket.
                <span class="pricing-subnote">Tanpa perpanjangan otomatis.</span>
              </p>
            </div>

            <div class="billing-toggle-wrap">
              <span class="billing-saving-badge">Hemat s/d 50%</span>
              <div class="billing-toggle" role="group" aria-label="Pilih periode tagihan">
                <button type="button" :class="{ active: billingCycle === 'bulan' }" :aria-pressed="billingCycle === 'bulan'" @click="billingCycle = 'bulan'">Bulanan</button>
                <button type="button" :class="{ active: billingCycle === 'tahun' }" :aria-pressed="billingCycle === 'tahun'" @click="billingCycle = 'tahun'">Tahunan</button>
              </div>
            </div>
          </div>

          <div v-if="(status === 'pending' && pendingSubmission) || status === 'active'" class="status-section" aria-live="polite">
            <div v-if="status === 'pending' && pendingSubmission" class="status-banner pending-banner">
              <div>
                <span class="banner-label">MENUNGGU VERIFIKASI</span>
                <strong>{{ getPaketLabel(pendingSubmission.paket) }}</strong>
                <p>Bukti pembayaran Rp {{ pendingSubmission.nominal.toLocaleString('id-ID') }} sudah terkirim. Tim kami memverifikasinya maksimal 1×24 jam.</p>
              </div>
            </div>

            <div v-else-if="status === 'active'" class="status-banner active-banner">
              <div>
                <span class="banner-label">PAKET AKTIF</span>
                <strong>{{ currentPackage?.name || 'Akses premium Avenir' }}</strong>
                <p>Akses Anda mencakup {{ activeAccess.join(', ') }}<template v-if="currentAccessEndsAt"> hingga {{ currentAccessEndsAt }}</template>.</p>
              </div>
            </div>
          </div>

          <div v-if="activePackages.length" :key="billingCycle" class="pricing-grid">
            <article
              v-for="pkg in activePackages"
              :key="pkg.id"
              class="pricing-card"
              :class="{
                'featured-tier': isHighlightedPackage(pkg),
                'is-current': isCurrentPackage(pkg),
                'is-disabled': isPackageDisabled(pkg),
                'is-mobile-expanded': isMobileExpanded(pkg.id),
              }"
            >
              <button
                type="button"
                class="plan-head"
                :aria-expanded="isMobileExpanded(pkg.id)"
                @click="toggleMobilePackage(pkg.id)"
              >
                <span class="plan-head-top">
                  <span class="plan-name-group">
                    <span v-if="isCurrentPackage(pkg) || isPendingPackage(pkg)" class="plan-status-tag">
                      {{ isCurrentPackage(pkg) ? 'Paket Anda' : 'Diproses' }}
                    </span>
                    <strong class="plan-title">{{ pkg.name }}</strong>
                  </span>
                  <span class="mobile-accordion-icon" aria-hidden="true">{{ isMobileExpanded(pkg.id) ? '−' : '+' }}</span>
                </span>

                <span v-if="pkg.has_active_discount" class="original-price">
                  <del>Rp {{ pkg.priceStr }}</del>
                  <span>Hemat {{ pkg.discount_percent }}%</span>
                </span>

                <span class="price-row">
                  <span class="price-currency">Rp</span>
                  <strong class="price-amount">{{ pkg.has_active_discount ? pkg.activePriceStr : pkg.priceStr }}</strong>
                  <small>{{ pkg.durationDays > 31 ? '/ tahun' : '/ bulan' }}</small>
                </span>

                <span class="plan-tagline">
                  {{ pkg.durationDays > 31 ? `Sekali bayar · setara Rp ${pkg.monthlyPriceStr}/bulan` : (pkg.saveText || 'Akses selama 30 hari') }}
                </span>
              </button>

              <div class="plan-collapsible">
                <div class="plan-divider" aria-hidden="true"></div>
                <ul class="plan-features">
                  <li v-for="feature in packageFeatures(pkg)" :key="feature">{{ feature }}</li>
                </ul>
                <button
                  type="button"
                  class="plan-button"
                  :disabled="isPackageDisabled(pkg)"
                  @click="handleSelectPackage(pkg)"
                >
                  {{ packageActionLabel(pkg) }}
                </button>
              </div>
            </article>
          </div>

          <div v-else class="empty-packages" role="status">
            <strong>Paket belum tersedia.</strong>
            <span>Silakan kembali beberapa saat lagi atau hubungi tim Avenir.</span>
          </div>

          <div v-if="canShowTrialTrigger" class="trial-trigger-row">
            <button type="button" class="trial-trigger-btn" @click="isTrialInfoOpen = true">
              <span class="trial-trigger-prefix">Belum yakin? </span><strong>Coba gratis 7 hari</strong>
            </button>
          </div>
        </div>
      </section>

      <section class="comparison-section shell" aria-labelledby="comparison-title">
        <div class="comparison-heading">
          <div>
            <p class="eyebrow">CAKUPAN AKSES</p>
            <h2 id="comparison-title">Cakupan setiap paket.</h2>
          </div>
          <p>Basic untuk riset ekuitas. Pro untuk terminal dan pemantauan pasar. Platinum menggabungkan seluruh fitur + benefit VIP.</p>
        </div>
        <div class="table-wrap">
          <table class="comparison-table">
            <thead>
              <tr>
                <th>Fitur &amp; Benefit</th>
                <th>Avenir Basic</th>
                <th>Avenir Pro</th>
                <th>Avenir Platinum</th>
              </tr>
            </thead>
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

    <!-- Modal Trial 7 Hari (hanya muncul ketika user mengklik "Coba gratis 7 hari") -->
    <Transition name="fade">
      <div v-if="isTrialInfoOpen" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="trial-title" @click.self="isTrialInfoOpen = false">
        <div class="trial-box">
          <div class="modal-top-bar">
            <p class="eyebrow">TRIAL PREMIUM</p>
            <button class="modal-close-btn" type="button" aria-label="Tutup modal trial" @click="isTrialInfoOpen = false">Tutup</button>
          </div>
          <h2 id="trial-title">Coba gratis 7 hari</h2>
          <p class="modal-copy">
            Baca riset dan jelajahi fitur premium.<br />
            Tidak diperpanjang otomatis.
          </p>
          <div class="modal-divider" aria-hidden="true"></div>
          <div class="trial-actions-stack">
            <button type="button" class="primary-action" @click="startTrial">Mulai trial gratis</button>
            <button type="button" class="text-action" @click="isTrialInfoOpen = false">Lihat paket dulu</button>
          </div>
        </div>
      </div>
    </Transition>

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
            <div class="selected-package"><span>PAKET DIPILIH</span><strong>{{ selectedPackage?.name }}</strong></div>
            <div class="bank-details">
              <div class="account-detail">
                <span>REKENING TUJUAN</span>
                <strong>{{ bankAccountInfo }}</strong>
                <button type="button" :class="{ copied: copyBtnText.rek.includes('✓') }" @click="handleCopy(bankAccountInfo, 'rek')">
                  {{ copyBtnText.rek.includes('✓') ? 'Tersalin' : 'Salin rekening' }}
                </button>
              </div>
              <div class="amount-detail">
                <span>NOMINAL TRANSFER</span>
                <strong>Rp {{ (form.nominal || 0).toLocaleString('id-ID') }}</strong>
                <button type="button" :class="{ copied: copyBtnText.nominal.includes('✓') }" @click="handleCopy(String(form.nominal || 0), 'nominal')">
                  {{ copyBtnText.nominal.includes('✓') ? '✓ Tersalin' : 'Salin' }}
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
.subscription-home {
  --sub-bg: #F5F8F6;
  --sub-surface: #FFFFFF;
  --sub-modal-surface: #FFFFFF;
  --sub-featured-bg: #EDF5F0;
  --sub-soft: #F2F6F4;
  --sub-border: #D5E0D9;
  --sub-ink: #101914;
  --sub-muted: #52635A;
  --sub-primary: #1C3327;
  --sub-primary-hover: #14261D;
  --sub-primary-ink: #FFFFFF;
  --sub-accent: #1C3327;
  --sub-overlay: rgba(16, 25, 20, 0.42);
  --sub-shadow: 0 2px 10px rgba(16, 25, 20, 0.04);
  --sub-modal-shadow: 0 24px 54px rgba(16, 25, 20, 0.18);

  min-height: 100dvh;
  overflow-x: clip;
  background: var(--sub-bg);
  color: var(--sub-ink);
  font-family: var(--font-sans, 'Inter', system-ui, -apple-system, sans-serif);
  font-size: 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}

.subscription-home *,
.subscription-home *::before,
.subscription-home *::after {
  box-sizing: border-box;
}

.subscription-home button {
  font-family: inherit;
}

.subscription-home a:focus-visible,
.subscription-home button:focus-visible {
  outline: 2px solid var(--sub-accent);
  outline-offset: 2px;
}

.shell {
  width: min(100% - 32px, 1180px);
  margin-inline: auto;
}

.eyebrow {
  margin: 0;
  color: var(--sub-accent);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}

/* Main Pricing Container */
.pricing-section {
  padding-block: 28px 40px;
}

.pricing-surface {
  background: var(--sub-surface);
  border: 1px solid var(--sub-border);
  border-radius: 16px;
  padding: 28px 28px 24px;
  box-shadow: var(--sub-shadow);
}

.pricing-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
  margin-bottom: 24px;
}

.pricing-heading-copy .eyebrow {
  margin-bottom: 8px;
}

.pricing-heading-copy h1 {
  margin: 0;
  font-size: clamp(26px, 3vw, 36px);
  font-weight: 800;
  letter-spacing: -0.025em;
  line-height: 1.15;
  color: var(--sub-ink);
}

.pricing-subtitle {
  margin: 8px 0 0;
  color: var(--sub-muted);
  font-size: 14.5px;
  line-height: 1.55;
}

.pricing-subnote {
  display: block;
  margin-top: 2px;
  font-size: 13px;
}

/* Billing Toggle */
.billing-toggle-wrap {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
}

.billing-saving-badge {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 999px;
  background: var(--sub-featured-bg);
  color: var(--sub-accent);
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.03em;
}

.billing-toggle {
  display: inline-flex;
  padding: 3px;
  border: 1px solid var(--sub-border);
  border-radius: 10px;
  background: var(--sub-surface);
}

.billing-toggle button {
  min-height: 36px;
  padding: 0 16px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: var(--sub-muted);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 150ms ease, color 150ms ease;
}

.billing-toggle button.active {
  background: var(--sub-primary);
  color: var(--sub-primary-ink);
  font-weight: 700;
}

/* Active / Pending Status Banner */
.status-section {
  margin-bottom: 20px;
}

.status-banner {
  padding: 14px 16px;
  border: 1px solid var(--sub-border);
  border-radius: 12px;
  background: var(--sub-soft);
}

.active-banner {
  background: var(--sub-featured-bg);
  border-color: var(--sub-accent);
}

.banner-label {
  display: block;
  color: var(--sub-accent);
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.08em;
}

.status-banner strong {
  display: block;
  margin-top: 2px;
  font-size: 16px;
  font-weight: 800;
}

.status-banner p {
  margin: 4px 0 0;
  color: var(--sub-muted);
  font-size: 13.5px;
}

/* Pricing Grid */
.pricing-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  align-items: stretch;
}

.pricing-card {
  display: flex;
  flex-direction: column;
  background: var(--sub-surface);
  border: 1px solid var(--sub-border);
  border-radius: 14px;
  padding: 20px;
  transition: border-color 160ms ease, box-shadow 160ms ease;
}

.pricing-card.featured-tier {
  background: var(--sub-featured-bg);
  border: 1.5px solid var(--sub-accent);
}

.pricing-card.is-current {
  border: 2px solid var(--sub-accent);
}

.plan-head {
  width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  text-align: left;
  color: inherit;
  cursor: default;
  display: flex;
  flex-direction: column;
}

.plan-head-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.plan-name-group {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.plan-status-tag {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--sub-primary);
  color: var(--sub-primary-ink);
  font-size: 10px;
  font-weight: 700;
}

.plan-title {
  font-size: 17px;
  font-weight: 700;
  color: var(--sub-ink);
  line-height: 1.3;
}

.mobile-accordion-icon {
  display: none;
  font-size: 20px;
  font-weight: 400;
  line-height: 1;
  color: var(--sub-muted);
}

.original-price {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 6px;
  color: var(--sub-muted);
  font-size: 12px;
  font-variant-numeric: tabular-nums;
}

.original-price span {
  color: var(--sub-accent);
  font-weight: 700;
  font-size: 11px;
}

.price-row {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 3px;
  margin-top: 8px;
  font-variant-numeric: tabular-nums;
}

.price-currency,
.price-amount {
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -0.025em;
  line-height: 1.1;
  color: var(--sub-ink);
}

.price-row small {
  margin-left: 3px;
  color: var(--sub-muted);
  font-size: 13px;
  font-weight: 500;
}

.plan-tagline {
  margin-top: 6px;
  color: var(--sub-muted);
  font-size: 13px;
  line-height: 1.45;
}

.plan-collapsible {
  flex: 1;
  display: flex;
  flex-direction: column;
}

.plan-divider {
  height: 1px;
  background: var(--sub-border);
  margin: 14px 0;
}

.plan-features {
  margin: 0 0 18px;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 7px;
}

.plan-features li {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-size: 13.5px;
  line-height: 1.45;
  color: var(--sub-ink);
}

.plan-features li::before {
  content: '✓';
  flex: none;
  color: var(--sub-accent);
  font-weight: 800;
}

.plan-button {
  width: 100%;
  min-height: 44px;
  margin-top: auto;
  padding: 0 16px;
  border: 1px solid var(--sub-primary);
  border-radius: 10px;
  background: var(--sub-primary);
  color: var(--sub-primary-ink);
  font-size: 13.5px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 150ms ease, border-color 150ms ease, transform 120ms ease;
}

.plan-button:hover:not(:disabled) {
  background: var(--sub-primary-hover);
  border-color: var(--sub-primary-hover);
}

.plan-button:active:not(:disabled) {
  transform: translateY(1px);
}

.plan-button:disabled {
  border-color: var(--sub-border);
  background: var(--sub-soft);
  color: var(--sub-muted);
  cursor: not-allowed;
}

.empty-packages {
  min-height: 160px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 6px;
  padding: 24px;
  border: 1px solid var(--sub-border);
  border-radius: 12px;
}

/* Trial Trigger Link below pricing grid */
.trial-trigger-row {
  margin-top: 20px;
  padding-top: 6px;
  display: flex;
  align-items: center;
}

.trial-trigger-btn {
  padding: 6px 0;
  border: 0;
  background: transparent;
  color: var(--sub-ink);
  font-size: 14px;
  cursor: pointer;
  text-align: left;
  transition: color 150ms ease;
}

.trial-trigger-btn strong {
  color: var(--sub-accent);
  font-weight: 700;
}

.trial-trigger-btn:hover strong {
  text-decoration: underline;
  text-underline-offset: 3px;
}

/* Comparison Table Section */
.comparison-section {
  padding-block: 12px 44px;
}

.comparison-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
  margin-bottom: 18px;
}

.comparison-heading .eyebrow {
  margin-bottom: 6px;
}

.comparison-heading h2,
.faq-intro h2 {
  margin: 0;
  font-size: clamp(22px, 2.5vw, 28px);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1.2;
}

.comparison-heading > p {
  max-width: 48ch;
  margin: 0;
  color: var(--sub-muted);
  font-size: 14px;
}

.table-wrap {
  overflow-x: auto;
  border: 1px solid var(--sub-border);
  border-radius: 14px;
  background: var(--sub-surface);
}

.comparison-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

.comparison-table th,
.comparison-table td {
  padding: 13px 16px;
  border-bottom: 1px solid var(--sub-border);
  text-align: left;
}

.comparison-table tbody tr:last-child th,
.comparison-table tbody tr:last-child td {
  border-bottom: 0;
}

.comparison-table thead th {
  background: var(--sub-soft);
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.comparison-table thead th:first-child {
  width: 36%;
}

.comparison-table tbody th {
  font-weight: 600;
}

.comparison-table td {
  color: var(--sub-muted);
  font-weight: 700;
  text-align: center;
}

.comparison-table td:nth-child(4),
.comparison-table thead th:nth-child(4) {
  background: var(--sub-featured-bg);
  color: var(--sub-accent);
}

/* FAQ Section */
.faq-section {
  display: grid;
  grid-template-columns: minmax(220px, 0.9fr) minmax(0, 2fr);
  gap: 32px;
  padding-block: 12px 56px;
}

.faq-intro .eyebrow {
  margin-bottom: 8px;
}

.faq-intro > p:last-child {
  margin: 8px 0 0;
  color: var(--sub-muted);
  font-size: 14px;
}

.faq-list {
  background: var(--sub-surface);
  border: 1px solid var(--sub-border);
  border-radius: 14px;
  padding: 8px 24px;
}

.faq-list article {
  padding-block: 18px;
  border-bottom: 1px solid var(--sub-border);
}

.faq-list article:last-child {
  border-bottom: 0;
}

.faq-list h3 {
  margin: 0 0 6px;
  font-size: 16px;
  font-weight: 700;
}

.faq-list p {
  margin: 0;
  color: var(--sub-muted);
  font-size: 14px;
  line-height: 1.6;
}

/* Modals: Trial 7 Hari & Payment */
.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  background: var(--sub-overlay);
  backdrop-filter: blur(4px);
}

.trial-box,
.modal-box {
  position: relative;
  width: min(100%, 440px);
  max-height: calc(100dvh - 32px);
  overflow-y: auto;
  background: var(--sub-modal-surface);
  color: var(--sub-ink);
  border: 1px solid var(--sub-border);
  border-radius: 16px;
  padding: 24px;
  box-shadow: var(--sub-modal-shadow);
}

.modal-box {
  width: min(100%, 500px);
}

.modal-top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
}

.modal-close-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 34px;
  padding: 4px 12px;
  border: 1px solid var(--sub-border);
  border-radius: 8px;
  background: var(--sub-surface);
  color: var(--sub-ink);
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  flex-shrink: 0;
  transition: background-color 150ms ease, border-color 150ms ease;
}

.modal-close-btn:hover {
  background: var(--sub-soft);
  border-color: var(--sub-accent);
}

.trial-box h2 {
  margin: 0 0 10px;
  font-size: 26px;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1.2;
}

.modal-copy {
  margin: 0;
  color: var(--sub-muted);
  font-size: 14.5px;
  line-height: 1.55;
}

.modal-divider {
  height: 1px;
  background: var(--sub-border);
  margin: 18px 0;
}

.trial-actions-stack {
  display: grid;
  gap: 10px;
}

.primary-action,
.secondary-action {
  width: 100%;
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 16px;
  border-radius: 10px;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 150ms ease, border-color 150ms ease, opacity 150ms ease;
}

.primary-action {
  border: 1px solid var(--sub-primary);
  background: var(--sub-primary);
  color: var(--sub-primary-ink);
}

.primary-action:hover:not(:disabled) {
  background: var(--sub-primary-hover);
  border-color: var(--sub-primary-hover);
}

.primary-action:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.secondary-action {
  border: 1px solid var(--sub-border);
  background: transparent;
  color: var(--sub-ink);
}

.secondary-action:hover:not(:disabled) {
  background: var(--sub-soft);
}

.text-action {
  width: 100%;
  min-height: 36px;
  border: 0;
  background: transparent;
  color: var(--sub-accent);
  font-size: 13.5px;
  font-weight: 700;
  cursor: pointer;
  text-align: center;
}

.text-action:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}

/* Payment Stepper Details */
.step-progress {
  display: flex;
  gap: 6px;
}

.step-progress span {
  width: 28px;
  height: 4px;
  border-radius: 999px;
  background: var(--sub-border);
  font-size: 0;
}

.step-progress span.active {
  background: var(--sub-primary);
}

.step-progress span.complete {
  background: var(--sub-accent);
}

.modal-step h2 {
  margin: 0 0 6px;
  font-size: 22px;
  font-weight: 800;
  line-height: 1.25;
}

.modal-subtitle {
  margin: 0 0 18px;
  color: var(--sub-muted);
  font-size: 14px;
  line-height: 1.5;
}

.selected-package {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 14px;
  border: 1px solid var(--sub-border);
  border-radius: 10px;
  background: var(--sub-featured-bg);
  margin-bottom: 12px;
}

.selected-package span,
.bank-details span {
  color: var(--sub-muted);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.06em;
}

.selected-package strong {
  font-size: 15px;
  font-weight: 800;
}

.bank-details {
  display: grid;
  gap: 10px;
  margin-bottom: 14px;
}

.account-detail,
.amount-detail {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: center;
  gap: 4px 12px;
  padding: 12px 14px;
  border: 1px solid var(--sub-border);
  border-radius: 10px;
  background: var(--sub-soft);
}

.account-detail > span,
.account-detail > strong,
.amount-detail > span,
.amount-detail > strong {
  grid-column: 1;
}

.account-detail strong {
  font-size: 13.5px;
  font-weight: 700;
}

.amount-detail {
  border-color: var(--sub-accent);
  background: var(--sub-surface);
}

.amount-detail strong {
  font-size: 18px;
  font-weight: 800;
  color: var(--sub-accent);
}

.bank-details button {
  grid-column: 2;
  grid-row: 1 / span 2;
  padding: 7px 12px;
  border: 1px solid var(--sub-border);
  border-radius: 8px;
  background: var(--sub-surface);
  color: var(--sub-ink);
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  white-space: nowrap;
}

.bank-details button:hover,
.bank-details button.copied {
  background: var(--sub-primary);
  border-color: var(--sub-primary);
  color: var(--sub-primary-ink);
}

.info-note {
  margin: 0 0 18px;
  padding: 10px 12px;
  border-radius: 8px;
  background: rgba(180, 83, 9, 0.1);
  border-left: 3px solid var(--status-warn, #B45309);
  color: var(--sub-ink);
  font-size: 13px;
  line-height: 1.5;
}

.modal-actions {
  display: flex;
  gap: 10px;
}

.hidden-file-input {
  display: none;
}

.upload-error {
  margin-bottom: 12px;
  padding: 10px 12px;
  border: 1px solid var(--status-down, #B91C1C);
  border-radius: 8px;
  background: var(--status-down-soft, rgba(185, 28, 28, 0.1));
  color: var(--status-down, #B91C1C);
  font-size: 13px;
  font-weight: 600;
}

.upload-zone {
  width: 100%;
  min-height: 148px;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 18px;
  border: 2px dashed var(--sub-border);
  border-radius: 12px;
  background: var(--sub-soft);
  cursor: pointer;
  margin-bottom: 16px;
}

.upload-zone:hover,
.upload-zone.has-file {
  border-color: var(--sub-accent);
  background: var(--sub-featured-bg);
}

.upload-placeholder,
.upload-preview {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  text-align: center;
}

.upload-placeholder strong {
  font-size: 13.5px;
  font-weight: 700;
}

.upload-placeholder small,
.upload-preview small {
  color: var(--sub-muted);
  font-size: 12px;
}

.upload-preview img {
  max-height: 130px;
  max-width: 100%;
  object-fit: contain;
  border-radius: 8px;
  border: 1px solid var(--sub-border);
}

.success-step {
  text-align: center;
}

.success-mark {
  width: 52px;
  height: 52px;
  margin: 0 auto 14px;
  border-radius: 999px;
  border: 2px solid var(--status-up, #15803D);
  background: var(--status-up-soft, rgba(21, 128, 61, 0.12));
  color: var(--status-up, #15803D);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22px;
  font-weight: 800;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 180ms ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

/* Mobile Layout (Accordion Packages so all 3 names + prices are immediately visible) */
@media (max-width: 900px) {
  .pricing-grid {
    grid-template-columns: 1fr;
  }

  .plan-head {
    cursor: pointer;
  }

  .mobile-accordion-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .pricing-card:not(.is-mobile-expanded) .plan-collapsible {
    display: none;
  }

  .pricing-card:not(.is-mobile-expanded) .plan-tagline {
    display: none;
  }

  .faq-section {
    grid-template-columns: 1fr;
    gap: 20px;
  }
}

@media (max-width: 600px) {
  .shell {
    width: min(100% - 20px, 1180px);
  }

  .pricing-section {
    padding-block: 16px 28px;
  }

  .pricing-surface {
    padding: 20px 16px;
    border-radius: 14px;
  }

  .pricing-header {
    gap: 14px;
    margin-bottom: 18px;
  }

  .billing-toggle-wrap {
    align-items: flex-start;
  }

  .pricing-card {
    padding: 16px;
  }

  .trial-trigger-row {
    margin-top: 16px;
  }

  .trial-trigger-prefix {
    display: none;
  }

  .account-detail,
  .amount-detail {
    grid-template-columns: 1fr;
  }

  .bank-details button {
    grid-column: 1;
    grid-row: auto;
    width: fit-content;
    margin-top: 6px;
  }

  .modal-actions {
    flex-direction: column;
  }
}

@media (prefers-reduced-motion: reduce) {
  .subscription-home *,
  .subscription-home *::before,
  .subscription-home *::after {
    scroll-behavior: auto !important;
    transition-duration: 0.01ms !important;
  }
}

/* Dark Mode Override (Darker background, elevated cards/modals, high-contrast buttons) */
:global(html[data-theme='dark']) .subscription-home {
  --sub-bg: #08110D;
  --sub-surface: #14241C;
  --sub-modal-surface: #1C3327;
  --sub-featured-bg: #1C3327;
  --sub-soft: #0D1913;
  --sub-border: #263F32;
  --sub-ink: #ECF3EE;
  --sub-muted: #97AEA1;
  --sub-primary: #4CC98D;
  --sub-primary-hover: #62D89F;
  --sub-primary-ink: #07140D;
  --sub-accent: #5CD69C;
  --sub-overlay: rgba(4, 10, 7, 0.78);
  --sub-shadow: none;
  --sub-modal-shadow: 0 24px 54px rgba(0, 0, 0, 0.55);
  color-scheme: dark;
}
</style>
