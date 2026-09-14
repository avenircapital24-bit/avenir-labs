<script setup>
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { authStore } from '@/Stores/authStore';
import { ref, computed, watch } from 'vue';
import Swal from 'sweetalert2';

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
    default: 'Marta Fikri 3370748356 bank BCA'
  },
  packages: {
    type: Array,
    default: () => []
  }
});

const page = usePage();
const isLoggedIn = computed(() => !!page.props.auth?.user);

const billingCycle = ref(
  props.activeSubscriptionPackageId?.endsWith('_tahun') ? 'tahun' : 'bulan',
); // 'bulan' or 'tahun'

const activePackages = computed(() => {
  if (!props.packages || props.packages.length === 0) return [];
  if (billingCycle.value === 'bulan') {
    return props.packages.filter(p => p.id === 'trial' || p.id.endsWith('_bulan') || p.period?.includes('bulan'));
  } else {
    return props.packages.filter(p => p.id.endsWith('_tahun') || p.period?.includes('tahun'));
  }
});

const isActivePackage = (pkg) => pkg.id === props.activeSubscriptionPackageId;

const activePackageName = computed(() => {
  return props.packages.find((pkg) => isActivePackage(pkg))?.name ?? null;
});

const packageButtonLabel = (pkg) => {
  if (isActivePackage(pkg)) return 'PAKET AKTIF';
  return props.activeSubscriptionPackageId ? 'GANTI / PERPANJANG PAKET' : 'PILIH PAKET INI';
};

// Payment Modal State
const isModalOpen = ref(false);
const isPrivateGroupModalOpen = ref(false);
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
    'pro_bulan': 'Avenir Pro (Bulanan)',
    'pro_tahun': 'Avenir Pro (Tahunan)',
    'plat_bulan': 'Avenir Platinum (Bulanan)',
    'plat_tahun': 'Avenir Platinum (Tahunan)',
    'bundle_bulan': 'Avenir Pro + Platinum (Bulanan)',
    'bundle_tahun': 'Avenir Pro + Platinum (Tahunan)',
    '1bulan': 'Bulanan',
    '3bulan': '3 Bulan',
    '6bulan': '6 Bulan',
    '12bulan': '1 Tahun'
  };
  return map[key] || key;
};

const handleSelectPackage = (pkg) => {
  if (!isLoggedIn.value) {
    authStore.open('login');
    return;
  }

  if (isActivePackage(pkg)) {
    return;
  }

  if (pkg.id === 'trial') {
      form.post('/langganan/trial', {
          onSuccess: () => {
              Swal.fire({
                title: 'Berhasil!',
                text: 'Trial 7 hari Anda telah aktif. Selamat menikmati akses premium!',
                icon: 'success',
                background: '#121614',
                color: '#cbd5e1',
                confirmButtonColor: '#10b981'
              });
          },
          onError: (errors) => {
              Swal.fire({
                title: 'Oops',
                text: errors.error || 'Terjadi kesalahan. Silakan coba lagi.',
                icon: 'error',
                background: '#121614',
                color: '#cbd5e1',
                confirmButtonColor: '#10b981'
              });
          }
      });
      return;
  }

  if (props.status === 'pending') {
    Swal.fire({
      title: 'Menunggu Verifikasi',
      text: 'Anda masih memiliki submission yang sedang diverifikasi. Tunggu sampai admin memprosesnya.',
      icon: 'info',
      background: '#121614',
      color: '#cbd5e1',
      confirmButtonColor: '#10b981'
    });
    return;
  }

  selectedPackage.value = pkg;
  form.paket = pkg.id;
  form.durasi_hari = pkg.durationDays;
  form.nominal = pkg.active_price; // use active price
  form.bukti_transfer = null;
  filePreview.value = null;
  uploadError.value = null;
  activeStep.value = 1;
  isModalOpen.value = true;
};

// Clipboard copying utility
const copyBtnText = ref({
  rek: 'Copy',
  nominal: 'Copy'
});

const handleCopy = (text, type) => {
  navigator.clipboard.writeText(text).then(() => {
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

const waGroupLink = 'https://chat.whatsapp.com/FIlXOsCcXkc6DTMSKU3wmT';

const waGroupQR = ref(`https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=${encodeURIComponent(waGroupLink)}`);
const isWAGroupModalOpen = ref(false);

const openWAGroupModal = () => {
  isWAGroupModalOpen.value = true;
};

const closeWAGroupModal = () => {
  isWAGroupModalOpen.value = false;
};

const privateGroupInviteKey = computed(() => {
  const userId = page.props.auth?.user?.id;
  return userId && props.activeSubscriptionKey
    ? `avenir:private-group-invite:${userId}:${props.activeSubscriptionKey}`
    : null;
});

const showPrivateGroupInvite = () => {
  if (props.status !== 'active' || !privateGroupInviteKey.value) {
    return;
  }

  if (localStorage.getItem(privateGroupInviteKey.value)) {
    return;
  }

  isPrivateGroupModalOpen.value = true;
};

const closePrivateGroupInvite = () => {
  if (privateGroupInviteKey.value) {
    localStorage.setItem(privateGroupInviteKey.value, 'shown');
  }

  isPrivateGroupModalOpen.value = false;
};

watch(
  () => [props.status, props.activeSubscriptionKey],
  showPrivateGroupInvite,
  { immediate: true },
);
</script>

<template>
    <Head>
        <title>Subscription | Avenir</title>
        <meta name="description" content="Avenir - Platform riset dan direktori pasar modal Indonesia yang komprehensif." />
        <meta property="og:title" content="Subscription | Avenir" />
        <meta property="og:description" content="Avenir - Platform riset dan direktori pasar modal Indonesia yang komprehensif." />
        <meta property="og:type" content="website" />
        <meta name="twitter:card" content="summary_large_image" />
        
        <!-- GEO Tags -->
        <meta name="geo.region" content="ID" />
        <meta name="geo.placename" content="Indonesia" />
        <meta name="geo.position" content="-0.789275;113.921327" />
        <meta name="ICBM" content="-0.789275, 113.921327" />
        <meta name="language" content="id-ID" />
    </Head>

  <Head title="Langganan Premium" />

  <AppLayout>
    <div class="sub-dark-wrapper">
      <!-- Glow Backdrops -->
      <div class="radial-glow glow-top-right"></div>
      <div class="radial-glow glow-bottom-left"></div>

      <div class="sub-page">
        <!-- Header -->
        <div class="sub-header">
          <div class="sub-tag">◆ LANGGANAN</div>
          <h1>Pilih Paket <span class="hl">Langganan</span></h1>
          <p class="sub-lead">
            Akses penuh ke seluruh katalog riset dan artikel Avenir Research. Pembayaran via transfer bank, diaktivasi maksimal 1×24 jam setelah verifikasi.
          </p>
        </div>

        <!-- Status Banner -->
        <div class="status-banner-container">
          <!-- Guest status -->
          <div v-if="status === 'guest'" class="status-banner lg-guest">
            <div class="banner-lbl">⚠ BELUM LOGIN</div>
            <div class="banner-msg">
              Anda perlu <strong>login terlebih dahulu</strong> sebelum berlangganan. Silakan masuk ke akun Anda atau daftar baru.
            </div>
            <Link :href="route('login')" class="banner-cta">
              LOGIN / DAFTAR →
            </Link>
          </div>

          <!-- Pending status -->
          <div v-else-if="status === 'pending' && pendingSubmission" class="status-banner lg-pending">
            <div class="banner-lbl">⏳ MENUNGGU VERIFIKASI</div>
            <div class="banner-msg">
              Submission Anda untuk paket <strong>{{ getPaketLabel(pendingSubmission.paket) }}</strong> 
              (Rp {{ pendingSubmission.nominal.toLocaleString('id-ID') }}) telah terkirim. Admin akan melakukan verifikasi bukti transfer maksimal 1×24 jam.
            </div>
          </div>

          <!-- Active status -->
          <div v-else-if="status === 'active'" class="status-banner lg-active" style="flex-direction:column; align-items:flex-start; gap:12px;">
            <div style="display:flex; justify-content:space-between; width:100%; align-items:center; flex-wrap:wrap; gap:12px;">
              <div>
                <div class="banner-lbl">✓ LANGGANAN AKTIF</div>
                <div class="banner-msg" style="margin-top:4px;">
                  <template v-if="activePackageName">Paket aktif Anda: <strong>{{ activePackageName }}</strong>.</template>
                  Anda memiliki akses ke fitur yang termasuk dalam paket serta Komunitas VIP Discord.
                </div>
              </div>
              <a 
                href="https://discord.gg/J2YHTNVm" 
                target="_blank" 
                rel="noopener noreferrer" 
                style="background: #5865F2; color: #fff; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; font-weight: 700; font-size: 13px; padding: 10px 18px; border-radius: 8px; box-shadow: 0 4px 14px rgba(88,101,242,0.4); transition: all 0.2s;"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                  <path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994.021-.041.001-.09-.041-.106a13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z"/>
                </svg>
                Gabung Server Discord VIP →
              </a>
            </div>
          </div>
        </div>

        <!-- Billing Cycle Toggle -->
        <div class="billing-cycle-toggle-container">
          <div class="billing-toggle-pill">
            <button 
              @click="billingCycle = 'bulan'" 
              class="toggle-btn"
              :class="{ active: billingCycle === 'bulan' }"
            >
              Bulanan
            </button>
            <button 
              @click="billingCycle = 'tahun'" 
              class="toggle-btn"
              :class="{ active: billingCycle === 'tahun' }"
            >
              Tahunan <span class="discount-pill">Hemat s/d 24%</span>
            </button>
          </div>
        </div>

        <!-- Pricing Card Grid -->
        <div class="pricing-grid">
          <div 
            v-for="pkg in activePackages" 
            :key="pkg.id" 
            class="pricing-card"
            :class="{ 
              'active-package-tier': isActivePackage(pkg),
              'popular-tier': pkg.badge?.includes('Populer') || pkg.badge?.includes('All-in-One'), 
              'best-value-tier': pkg.badge?.includes('Best Value'),
              'most-saving-tier': pkg.badge?.includes('Hemat')
            }"
          >
            <!-- Badge -->
            <div v-if="pkg.badge" class="card-badge" :class="pkg.badge.toLowerCase().replace(/\s/g, '-')">
              {{ pkg.badge }}
            </div>

            <!-- Cover Image -->
            <div class="plan-card-cover">
              <img :src="pkg.image" :alt="pkg.name" loading="lazy" />
              <div class="plan-card-cover-overlay" />
            </div>

            <!-- Card Content -->
            <div class="plan-card-body">
              <h3 class="plan-title">{{ pkg.name }}</h3>
              
              <div class="price-box">
                <span class="currency">Rp</span>
                <div class="price-stack">
                  <div v-if="pkg.has_active_discount" class="original-price">
                    <del>Rp {{ pkg.priceStr }}</del> 
                    <span class="discount-badge">Diskon {{ pkg.discount_percent }}%</span>
                  </div>
                  <span class="amount">{{ pkg.has_active_discount ? pkg.activePriceStr : pkg.priceStr }}</span>
                </div>
                <span class="period">{{ pkg.period }}</span>
              </div>
              
              <div v-if="pkg.perMonth && pkg.durationDays > 31" class="per-month-hint">
                {{ pkg.perMonth }}
              </div>

              <!-- Action Button -->
              <button 
                @click="handleSelectPackage(pkg)" 
                :disabled="isActivePackage(pkg)"
                class="plan-btn"
                :class="{ 
                  'btn-solid': pkg.badge?.includes('Populer') || pkg.badge?.includes('All-in-One'),
                  'btn-gold-solid': pkg.badge?.includes('Best Value'),
                  'btn-outline': !pkg.badge || pkg.badge?.includes('Hemat') || pkg.badge === 'Pro' || pkg.badge === 'Platinum'
                }"
              >
                {{ packageButtonLabel(pkg) }}
              </button>

              <div class="card-save-text">
                {{ pkg.saveText }}
              </div>
            </div>
          </div>
        </div>

        <!-- Features Comparison Matrix Table (Matching Image 1) -->
        <div class="features-matrix-section mt-12 mb-16">
          <h2 class="matrix-title">Tabel Perbandingan Fitur</h2>
          <p class="matrix-subtitle">Pilih paket yang paling sesuai dengan kebutuhan analisis &amp; riset investasi Anda.</p>

          <div class="table-glass-container overflow-x-auto">
            <table class="matrix-table w-full text-left border-collapse">
              <thead>
                <tr>
                  <th class="p-4 bg-slate-900/60 text-slate-300 font-semibold border-b border-slate-800">Fitur</th>
                  <th class="p-4 bg-slate-900/80 text-emerald-400 font-bold border-b border-slate-800 text-center">Avenir Pro</th>
                  <th class="p-4 bg-slate-900/80 text-cyan-400 font-bold border-b border-slate-800 text-center">Avenir Platinum</th>
                  <th class="p-4 bg-gradient-to-r from-emerald-950/80 to-teal-950/80 text-amber-300 font-bold border-b border-slate-800 text-center">Avenir Pro + Platinum</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Beranda</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Desk Brief</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Ownership Intelligence</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Avenir Terminal</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Research Desk</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Artikel</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
                <tr>
                  <td class="p-4 text-slate-200 font-medium">Market News</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                  <td class="p-4 text-center text-slate-500 font-bold">—</td>
                  <td class="p-4 text-center text-emerald-400 text-lg font-bold">✓</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- FAQ Section -->
        <div class="faq-section">
          <h2>Pertanyaan Umum</h2>
          
          <div class="faq-accordion">
            <div class="faq-card">
              <h3>Berapa lama proses aktivasi?</h3>
              <p>Setelah Anda mengunggah bukti transfer, tim admin kami akan melakukan verifikasi manual dalam waktu maksimal <strong>1×24 jam</strong> (umumnya lebih cepat pada hari kerja). Anda akan menerima email konfirmasi begitu akun diaktifkan.</p>
            </div>
            <div class="faq-card">
              <h3>Apa yang saya dapatkan dengan berlangganan?</h3>
              <p>Akses penuh tanpa batas ke <strong>seluruh katalog riset</strong> Avenir Research (Deep Dive Saham, Macro &amp; Sectoral Insight, Valuation Model) serta update berkala emiten yang Anda pantau selama masa langganan aktif.</p>
            </div>
            <div class="faq-card">
              <h3>Apakah bisa membatalkan langganan kapan saja?</h3>
              <p>Ya. Sistem kami menggunakan model transfer manual sekali bayar tanpa perpanjangan otomatis (no auto-renew). Setelah masa langganan berakhir, akun Anda kembali menjadi akun free biasa dan Anda dapat memilih berlangganan kembali kapan pun dibutuhkan.</p>
            </div>
            <div class="faq-card">
              <h3>Bagaimana jika bukti transfer saya ditolak?</h3>
              <p>Admin akan mengirimkan email pemberitahuan beserta alasan penolakan (misal gambar kurang jelas atau nominal transfer tidak sesuai). Anda dapat mengunggah ulang bukti transfer baru yang valid melalui menu ini.</p>
            </div>
            <div class="faq-card">
              <h3>Apakah harga paket langganan sudah final?</h3>
              <p>Harga yang tertera adalah harga promo rilis. Bagi pengguna yang sudah memiliki paket aktif, harga berlangganan Anda akan tetap sama sampai masa berlaku paket tersebut habis sekalipun ada penyesuaian harga di kemudian hari.</p>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ════ PAYMENT MODAL ════ -->
    <Transition name="fade">
      <div v-if="isModalOpen" class="modal-overlay" @click.self="handleCloseModal">
        <div class="modal-box">
          <button class="modal-close-btn" @click="handleCloseModal">✕</button>

          <!-- STEP 1: Bank details -->
          <div v-if="activeStep === 1" class="modal-step-content">
            <div class="step-progress">
              <span class="dot active"></span>
              <span class="dot"></span>
              <span class="dot"></span>
            </div>
            <h2>Transfer ke Rekening Berikut</h2>
            <p class="modal-subtitle">Silakan lakukan transfer sesuai dengan detail nominal paket di bawah ini. Pastikan nominal pas agar verifikasi berjalan cepat.</p>

            <div class="selected-package-badge">
              <span class="lbl">Paket Dipilih:</span>
              <span class="val">{{ selectedPackage?.name }}</span>
            </div>

            <div class="bank-details-card">
              <div class="detail-row" style="flex-direction: column; align-items: flex-start; gap: 12px;">
                <span class="lbl">Informasi Rekening Tujuan</span>
                <div class="val font-mono" style="white-space: pre-wrap; line-height: 1.5;">{{ bankAccountInfo }}</div>
                <button @click="handleCopy(bankAccountInfo, 'rek')" class="copy-btn" :class="{ copied: copyBtnText.rek.includes('✓') }" style="align-self: flex-start; margin-top: 4px;">
                  Salin Informasi Rekening
                </button>
              </div>
              <div class="detail-row highlight-row">
                <span class="lbl">Nominal Transfer</span>
                <span class="val price-val">Rp {{ (selectedPackage?.active_price || selectedPackage?.price).toLocaleString('id-ID') }}</span>
                <button @click="handleCopy(String(selectedPackage?.active_price || selectedPackage?.price), 'nominal')" class="copy-btn" :class="{ copied: copyBtnText.nominal.includes('✓') }">
                  {{ copyBtnText.nominal }}
                </button>
              </div>
            </div>

            <div class="info-alert">
              💡 <strong>Tips:</strong> Simpan bukti transfer Anda (struk/screenshot) untuk diunggah pada langkah berikutnya.
            </div>

            <div class="modal-actions">
              <button @click="activeStep = 2" class="modal-primary-btn">SAYA SUDAH TRANSFER →</button>
              <button @click="handleCloseModal" class="modal-secondary-btn">Batal</button>
            </div>
          </div>

          <!-- STEP 2: Upload Proof -->
          <div v-if="activeStep === 2" class="modal-step-content">
            <div class="step-progress">
              <span class="dot completed"></span>
              <span class="dot active"></span>
              <span class="dot"></span>
            </div>
            <h2>Upload Bukti Transfer</h2>
            <p class="modal-subtitle">Unggah screenshot atau foto bukti pembayaran Anda. Kami mendukung file berekstensi JPG, PNG, atau WEBP dengan ukuran maks 3MB.</p>

            <div v-if="uploadError" class="upload-error-box">
              {{ uploadError }}
            </div>

            <input 
              type="file" 
              ref="fileInput" 
              @change="handleFileChange" 
              class="hidden-file-input" 
              accept="image/*"
            />

            <!-- Drag & Drop Box -->
            <div 
              @click="triggerFileInput" 
              class="upload-drop-zone"
              :class="{ 'zone-has-file': filePreview }"
            >
              <div v-if="!filePreview" class="zone-placeholder">
                <span class="upload-icon">📸</span>
                <span class="upload-title">Ketuk untuk Memilih File</span>
                <span class="upload-subtitle">Format: JPG, PNG, WEBP (Maks 3MB)</span>
              </div>
              <div v-else class="zone-preview">
                <img :src="filePreview" alt="Preview Bukti Transfer" />
                <span class="file-name">{{ form.bukti_transfer?.name }}</span>
              </div>
            </div>

            <div class="modal-actions">
              <button 
                @click="handleSubmit" 
                :disabled="form.processing || !form.bukti_transfer" 
                class="modal-primary-btn"
              >
                {{ form.processing ? 'MENGIRIM...' : 'KIRIM BUKTI PEMBAYARAN →' }}
              </button>
              <button @click="activeStep = 1" :disabled="form.processing" class="modal-secondary-btn">Kembali</button>
            </div>
          </div>

          <!-- STEP 3: Success -->
          <div v-if="activeStep === 3" class="modal-step-content text-center">
            <div class="success-glow">
              <div class="success-icon">✓</div>
            </div>
            <h2 class="mt-6">Terima Kasih!</h2>
            <p class="modal-subtitle text-center mt-2 max-w-sm mx-auto">
              Bukti transfer Anda telah berhasil dikirim ke sistem kami. Tim admin akan memverifikasi pembayaran Anda dalam waktu 1x24 jam.
            </p>
            <p class="modal-subtitle text-center mt-1">
              Email konfirmasi akan dikirimkan ke <strong>{{ page.props.auth.user.email }}</strong> begitu akses premium diaktifkan.
            </p>

            <div class="modal-actions justify-center mt-6">
              <button @click="handleCloseModal" class="modal-primary-btn px-10">TUTUP</button>
            </div>

            <div class="wa-group-invite-card" @click="openWAGroupModal">
              <span class="wa-label">💬 Gabung Grup WhatsApp Komunitas</span>
              <span class="wa-sub">Diskusi & update eksklusif</span>
            </div>
          </div>

        </div>
      </div>
    </Transition>

    <!-- ════ PRIVATE GROUP INVITATION ════ -->
    <Transition name="fade">
      <div v-if="isPrivateGroupModalOpen" class="modal-overlay" @click.self="closePrivateGroupInvite">
        <div class="modal-box private-group-modal" role="dialog" aria-modal="true" aria-labelledby="private-group-title">
          <button class="modal-close-btn" aria-label="Tutup" @click="closePrivateGroupInvite">✕</button>

          <div class="private-group-icon">✦</div>
          <p class="private-group-kicker">AKSES MEMBER AKTIF</p>
          <h2 id="private-group-title">Bergabung ke Grup Privat</h2>
          <p class="modal-subtitle private-group-copy">
            Langganan Anda sudah aktif. Masuk ke Discord VIP untuk berdiskusi bersama member Avenir dan menerima pembaruan eksklusif.
          </p>

          <a
            href="https://discord.gg/J2YHTNVm"
            target="_blank"
            rel="noopener noreferrer"
            class="modal-primary-btn private-group-cta"
            @click="closePrivateGroupInvite"
          >
            GABUNG DISCORD VIP →
          </a>
          <button class="modal-secondary-btn private-group-dismiss" @click="closePrivateGroupInvite">Nanti Saja</button>
        </div>
      </div>
    </Transition>

    <!-- ════ WHATSAPP GROUP MODAL ════ -->
    <Transition name="fade">
      <div v-if="isWAGroupModalOpen" class="modal-overlay" @click.self="closeWAGroupModal">
        <div class="modal-box wa-group-modal" role="dialog" aria-modal="true">
          <button class="modal-close-btn" aria-label="Tutup" @click="closeWAGroupModal">✕</button>

          <div class="wa-group-icon">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none">
              <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" fill="#25D366"/>
            </svg>
          </div>
          <p class="wa-group-kicker">KOMUNITAS EKSKLUSIF</p>
          <h2>Gabung Grup WhatsApp</h2>
          <p class="modal-subtitle wa-group-copy">
            Dapatkan diskusi pasar modal, update riset terbaru, dan interaksi langsung dengan member Avenir lainnya.
          </p>

          <div class="wa-qr-container">
            <img :src="waGroupQR" alt="QR Code Grup WhatsApp" class="wa-qr-img" />
          </div>

          <a
            :href="waGroupLink"
            target="_blank"
            rel="noopener noreferrer"
            class="modal-primary-btn wa-group-cta"
            @click="closeWAGroupModal"
          >
            GABUNG GRUP WA →
          </a>
          <button class="modal-secondary-btn wa-group-dismiss" @click="closeWAGroupModal">Nanti Saja</button>
        </div>
      </div>
    </Transition>
  </AppLayout>
</template>

<style scoped>


.sub-dark-wrapper {
  background-color: #090b0a;
  color: #cbd5e1;
  font-family: 'Roboto', sans-serif;
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
  padding-top: 40px;
}

/* Glowing Background Vectors */
.radial-glow {
  position: absolute;
  border-radius: 50%;
  filter: blur(140px);
  pointer-events: none;
  z-index: 1;
}
.glow-top-right {
  top: -10%;
  right: -10%;
  width: 500px;
  height: 500px;
  background: radial-gradient(circle, rgba(16, 185, 129, 0.08) 0%, rgba(9, 11, 10, 0) 70%);
}
.glow-bottom-left {
  bottom: -10%;
  left: -10%;
  width: 600px;
  height: 600px;
  background: radial-gradient(circle, rgba(52, 211, 153, 0.06) 0%, rgba(9, 11, 10, 0) 70%);
}

.sub-page {
  max-width: 1080px;
  margin: 0 auto;
  padding: 40px 24px 100px;
  position: relative;
  z-index: 2;
}

.private-group-modal {
  max-width: 430px;
  text-align: center;
  padding: 42px 34px 32px;
}

.private-group-icon {
  width: 56px;
  height: 56px;
  display: grid;
  place-items: center;
  margin: 0 auto 16px;
  border-radius: 18px;
  background: rgba(88, 101, 242, 0.18);
  border: 1px solid rgba(129, 140, 248, 0.45);
  color: #c7d2fe;
  font-size: 28px;
  box-shadow: 0 12px 32px rgba(88, 101, 242, 0.18);
}

.private-group-kicker {
  margin: 0 0 8px;
  color: #a5b4fc;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.16em;
}

.private-group-copy {
  margin: 12px auto 24px;
  max-width: 340px;
}

.private-group-cta {
  display: flex;
  width: 100%;
  justify-content: center;
  text-decoration: none;
  background: #5865f2;
  box-shadow: 0 10px 22px rgba(88, 101, 242, 0.28);
}

.private-group-cta:hover {
  background: #4752c4;
}

.private-group-dismiss {
  display: block;
  width: 100%;
  margin-top: 10px;
}

.sub-header {
  text-align: center;
  margin-bottom: 48px;
}

.sub-tag {
  display: inline-block;
  background: rgba(16, 185, 129, 0.1);
  color: #10b981;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.12em;
  padding: 6px 14px;
  border-radius: 50px;
  margin-bottom: 20px;
}

.sub-header h1 {
  font-family: 'Roboto', sans-serif;
  font-size: clamp(28px, 5vw, 44px);
  font-weight: 700;
  line-height: 1.15;
  color: #ffffff;
  margin-bottom: 20px;
}

.sub-header h1 .hl {
  color: #10b981;
  background: linear-gradient(120deg, #10b981 0%, #34d399 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}

.sub-lead {
  font-size: 15px;
  line-height: 1.7;
  color: #94a3b8;
  max-width: 650px;
  margin: 0 auto;
}

/* Status Banner styles */
.status-banner-container {
  margin-bottom: 40px;
}

.status-banner {
  background: #121614;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  position: relative;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}

.lg-guest {
  border-color: rgba(239, 68, 68, 0.25);
  background: linear-gradient(to right, rgba(239, 68, 68, 0.03), rgba(18, 22, 20, 0.9));
}

.lg-guest .banner-lbl {
  color: #ef4444;
}

.lg-pending {
  border-color: rgba(245, 158, 11, 0.3);
  background: linear-gradient(to right, rgba(245, 158, 11, 0.03), rgba(18, 22, 20, 0.9));
}

.lg-pending .banner-lbl {
  color: #f59e0b;
}

.lg-active {
  border-color: rgba(16, 185, 129, 0.3);
  background: linear-gradient(to right, rgba(16, 185, 129, 0.04), rgba(18, 22, 20, 0.9));
}

.lg-active .banner-lbl {
  color: #10b981;
}

.banner-lbl {
  font-family: 'Roboto', sans-serif;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.1em;
}

.banner-msg {
  font-size: 13.5px;
  line-height: 1.6;
  color: #94a3b8;
}

.banner-msg strong {
  color: #ffffff;
}

.banner-cta {
  align-self: flex-start;
  background: #ef4444;
  color: #ffffff;
  border: none;
  font-size: 11px;
  font-weight: 700;
  padding: 8px 18px;
  border-radius: 50px;
  cursor: pointer;
  transition: all 0.2s;
}

.banner-cta:hover {
  background: #dc2626;
  box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25);
}

/* Pricing Grid Layout */
.pricing-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 20px;
  margin-bottom: 64px;
}

.pricing-card {
  background: #121614;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 20px;
  overflow: hidden;
  position: relative;
  display: flex;
  flex-direction: column;
  transition: all 0.25s ease;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
}

.pricing-card.active-package-tier {
  border-color: rgba(16, 185, 129, 0.9);
  box-shadow: 0 0 0 1px rgba(16, 185, 129, 0.18), 0 16px 35px rgba(16, 185, 129, 0.12);
}

.pricing-card.active-package-tier::after {
  content: 'PAKET ANDA SAAT INI';
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 3;
  border-radius: 999px;
  background: #10b981;
  color: #052e24;
  padding: 5px 9px;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.06em;
}

/* Plan Card Cover Image */
.plan-card-cover {
  width: 100%;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  position: relative;
  background: #0d1110;
  flex-shrink: 0;
}

.plan-card-cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.5s cubic-bezier(0.16, 1, 0.3, 1);
}

.pricing-card:hover .plan-card-cover img {
  transform: scale(1.06);
}

.plan-card-cover-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(to bottom, transparent 30%, rgba(18, 22, 20, 0.85) 100%);
}

/* Plan Card Body */
.plan-card-body {
  padding: 28px 24px 32px;
  display: flex;
  flex-direction: column;
  flex: 1;
}


.pricing-card:hover {
  transform: translateY(-4px);
  border-color: rgba(16, 185, 129, 0.3);
  box-shadow: 0 15px 30px rgba(0, 0, 0, 0.4), 0 0 20px rgba(16, 185, 129, 0.03);
}

/* Specific Card overrides */
.popular-tier {
  border-color: rgba(16, 185, 129, 0.3);
  background: linear-gradient(180deg, #121614 0%, rgba(16, 185, 129, 0.03) 100%);
}
.popular-tier:hover {
  border-color: #10b981;
}

.best-value-tier {
  border-color: rgba(139, 105, 20, 0.3);
  background: linear-gradient(180deg, #121614 0%, rgba(139, 105, 20, 0.03) 100%);
}
.best-value-tier:hover {
  border-color: #a8820f;
}

.card-badge {
  position: absolute;
  top: 14px;
  right: 14px;
  font-family: 'Roboto', sans-serif;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 0.05em;
  padding: 3px 10px;
  border-radius: 50px;
  text-transform: uppercase;
}

.card-badge.populer {
  background: rgba(16, 185, 129, 0.1);
  color: #10b981;
  border: 1px solid rgba(16, 185, 129, 0.25);
}

.card-badge.nilai-terbaik {
  background: rgba(139, 105, 20, 0.1);
  color: #e8c96b;
  border: 1px solid rgba(139, 105, 20, 0.25);
}

.card-badge.paling-hemat {
  background: rgba(16, 92, 155, 0.1);
  color: #60a5fa;
  border: 1px solid rgba(16, 92, 155, 0.25);
}

.trial-header {
  font-size: 9px;
  font-weight: 700;
  color: #64748b;
  letter-spacing: 0.08em;
  margin-bottom: 12px;
}

.plan-title {
  font-family: 'Roboto', sans-serif;
  font-size: 20px;
  font-weight: 700;
  color: #ffffff;
  margin-bottom: 20px;
}

.price-box {
  display: flex;
  align-items: flex-end;
  margin-bottom: 4px;
}

.currency {
  font-size: 16px;
  font-weight: 600;
  color: #10b981;
  margin-right: 4px;
  margin-bottom: 4px;
}

.price-stack {
  display: flex;
  flex-direction: column;
}

.original-price {
  font-size: 12px;
  color: #64748b;
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 2px;
}

.original-price del {
  text-decoration-color: #ef4444;
}

.discount-badge {
  background: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  padding: 2px 6px;
  border-radius: 4px;
  font-size: 9px;
  font-weight: bold;
  text-transform: uppercase;
}

.amount {
  font-family: 'Roboto', sans-serif;
  font-size: 32px;
  font-weight: 700;
  color: #ffffff;
  line-height: 1;
}

.period {
  font-size: 13px;
  color: #64748b;
  margin-left: 4px;
  margin-bottom: 4px;
}

.per-month-hint {
  font-size: 11px;
  color: #10b981;
  margin-bottom: 24px;
  font-weight: 500;
}

.plan-btn {
  width: 100%;
  padding: 12px;
  border-radius: 50px;
  font-family: 'Roboto', sans-serif;
  font-size: 11.5px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
  text-align: center;
  border: 1px solid transparent;
  margin-top: auto;
}

.btn-solid {
  background: #10b981;
  color: #090b0a;
}
.btn-solid:hover {
  background: #34d399;
  box-shadow: 0 4px 14px rgba(16, 185, 129, 0.25);
  transform: translateY(-1px);
}

.btn-gold-solid {
  background: #854d0e;
  color: #ffffff;
}
.btn-gold-solid:hover {
  background: #a16207;
  box-shadow: 0 4px 14px rgba(161, 98, 7, 0.25);
  transform: translateY(-1px);
}

.btn-outline {
  background: transparent;
  border-color: rgba(255, 255, 255, 0.1);
  color: #d1d5db;
}
.btn-outline:hover {
  background: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.25);
  color: #ffffff;
}

.card-save-text {
  font-size: 10.5px;
  color: #64748b;
  text-align: center;
  margin-top: 14px;
}

/* FAQ Accordion Styling */
.faq-section {
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  padding-top: 56px;
}

.faq-section h2 {
  font-family: 'Roboto', sans-serif;
  font-size: 24px;
  font-weight: 600;
  color: #ffffff;
  margin-bottom: 36px;
  text-align: center;
}

.faq-accordion {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
  max-width: 760px;
  margin: 0 auto;
}

.faq-card {
  background: #121614;
  border: 1px solid rgba(255, 255, 255, 0.03);
  border-radius: 12px;
  padding: 24px;
}

.faq-card h3 {
  font-family: 'Roboto', sans-serif;
  font-size: 15px;
  font-weight: 600;
  color: #ffffff;
  margin-bottom: 10px;
}

.faq-card p {
  font-size: 13px;
  line-height: 1.6;
  color: #94a3b8;
  margin: 0;
}

/* ════ MODAL STYLING ════ */
.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;
  background: rgba(8, 13, 9, 0.85);
  backdrop-filter: blur(16px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.modal-box {
  background: #0d110f;
  border: 1px solid rgba(16, 185, 129, 0.2);
  border-radius: 24px;
  padding: 36px;
  width: 100%;
  max-width: 480px;
  position: relative;
  box-shadow: 0 30px 60px rgba(0, 0, 0, 0.6);
}

.modal-close-btn {
  position: absolute;
  top: 20px;
  right: 20px;
  background: rgba(255, 255, 255, 0.05);
  border: none;
  color: #94a3b8;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.2s;
  font-size: 12px;
}

.modal-close-btn:hover {
  background: rgba(255, 255, 255, 0.1);
  color: #ffffff;
}

.step-progress {
  display: flex;
  justify-content: center;
  gap: 8px;
  margin-bottom: 24px;
}

.step-progress .dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.1);
}

.step-progress .dot.active {
  background: #10b981;
  box-shadow: 0 0 8px rgba(16, 185, 129, 0.6);
}

.step-progress .dot.completed {
  background: rgba(16, 185, 129, 0.4);
}

.modal-step-content h2 {
  font-family: 'Roboto', sans-serif;
  font-size: 20px;
  font-weight: 700;
  color: #ffffff;
  text-align: center;
  margin-bottom: 8px;
}

.modal-subtitle {
  font-size: 13px;
  line-height: 1.5;
  color: #64748b;
  text-align: center;
  margin-bottom: 24px;
}

.selected-package-badge {
  display: flex;
  justify-content: center;
  gap: 8px;
  margin-bottom: 20px;
  background: rgba(255, 255, 255, 0.02);
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 8px;
  padding: 8px;
  font-size: 12px;
}

.selected-package-badge .lbl {
  color: #64748b;
}

.selected-package-badge .val {
  color: #10b981;
  font-weight: 600;
}

.bank-details-card {
  background: rgba(255, 255, 255, 0.02);
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 16px;
  margin-bottom: 20px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.detail-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 12.5px;
}

.detail-row .lbl {
  color: #64748b;
}

.detail-row .val {
  color: #ffffff;
  font-weight: 500;
}

.detail-row .copy-btn {
  background: rgba(16, 185, 129, 0.1);
  color: #10b981;
  border: 1px solid rgba(16, 185, 129, 0.2);
  font-size: 11px;
  padding: 3px 10px;
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.2s;
}

.detail-row .copy-btn:hover {
  background: #10b981;
  color: #090b0a;
}

.detail-row .copy-btn.copied {
  background: rgba(16, 185, 129, 0.2);
  border-color: #10b981;
  color: #ffffff;
}

.highlight-row {
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  padding-top: 12px;
  margin-top: 4px;
}

.highlight-row .price-val {
  font-family: 'Roboto', sans-serif;
  font-size: 16px;
  font-weight: 700;
  color: #10b981;
}

.info-alert {
  background: rgba(245, 158, 11, 0.05);
  border: 1px solid rgba(245, 158, 11, 0.15);
  color: rgba(245, 158, 11, 0.85);
  border-radius: 10px;
  padding: 12px;
  font-size: 11.5px;
  line-height: 1.5;
  margin-bottom: 24px;
}

.modal-actions {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.modal-primary-btn {
  background: #10b981;
  color: #090b0a;
  border: none;
  font-family: 'Roboto', sans-serif;
  font-size: 13px;
  font-weight: 700;
  padding: 14px;
  border-radius: 50px;
  cursor: pointer;
  transition: all 0.2s;
  text-align: center;
}

.modal-primary-btn:hover:not(:disabled) {
  background: #34d399;
  box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
}

.modal-primary-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.modal-secondary-btn {
  background: transparent;
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #64748b;
  font-family: 'Roboto', sans-serif;
  font-size: 13px;
  font-weight: 600;
  padding: 12px;
  border-radius: 50px;
  cursor: pointer;
  transition: all 0.2s;
  text-align: center;
}

.modal-secondary-btn:hover {
  background: rgba(255, 255, 255, 0.02);
  color: #ffffff;
  border-color: rgba(255, 255, 255, 0.2);
}

.upload-error-box {
  background: rgba(239, 68, 68, 0.08);
  border: 1px solid rgba(239, 68, 68, 0.2);
  color: #f87171;
  border-radius: 10px;
  padding: 12px;
  font-size: 12.5px;
  line-height: 1.5;
  margin-bottom: 18px;
}

.hidden-file-input {
  display: none;
}

.upload-drop-zone {
  border: 2px dashed rgba(255, 255, 255, 0.1);
  border-radius: 16px;
  padding: 32px 20px;
  text-align: center;
  cursor: pointer;
  transition: all 0.2s;
  background: rgba(255, 255, 255, 0.01);
  margin-bottom: 24px;
}

.upload-drop-zone:hover {
  border-color: #10b981;
  background: rgba(16, 185, 129, 0.02);
}

.zone-has-file {
  border-color: #10b981;
  background: rgba(16, 185, 129, 0.02);
  padding: 16px;
}

.zone-placeholder {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.upload-icon {
  font-size: 28px;
  margin-bottom: 8px;
}

.upload-title {
  font-size: 13px;
  font-weight: 600;
  color: #ffffff;
}

.upload-subtitle {
  font-size: 11px;
  color: #64748b;
  margin-top: 4px;
}

.zone-preview {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}

.zone-preview img {
  max-width: 100%;
  max-height: 180px;
  border-radius: 8px;
  object-fit: contain;
}

.zone-preview .file-name {
  font-size: 11.5px;
  color: #64748b;
  font-family: monospace;
  word-break: break-all;
}

/* Success Step Glow */
.success-glow {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: rgba(16, 185, 129, 0.1);
  border: 2px solid #10b981;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto;
  box-shadow: 0 0 20px rgba(16, 185, 129, 0.3);
}

.success-icon {
  font-size: 32px;
  font-weight: 700;
  color: #10b981;
}

/* Fade animation */
.fade-enter-active, .fade-leave-active {
  transition: opacity 0.25s ease;
}
.fade-enter-from, .fade-leave-to {
  opacity: 0;
}

/* ════ WHATSAPP GROUP MODAL ════ */
.wa-group-modal {
  max-width: 430px;
  text-align: center;
  padding: 42px 34px 32px;
}

.wa-group-icon {
  width: 56px;
  height: 56px;
  display: grid;
  place-items: center;
  margin: 0 auto 16px;
  border-radius: 18px;
  background: rgba(37, 211, 102, 0.12);
  border: 1px solid rgba(37, 211, 102, 0.35);
  box-shadow: 0 12px 32px rgba(37, 211, 102, 0.12);
}

.wa-group-kicker {
  margin: 0 0 8px;
  color: #4ade80;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.16em;
}

.wa-group-copy {
  margin: 12px auto 24px;
  max-width: 340px;
}

.wa-qr-container {
  display: flex;
  justify-content: center;
  margin-bottom: 24px;
}

.wa-qr-img {
  width: 200px;
  height: 200px;
  border-radius: 16px;
  border: 1px solid rgba(255, 255, 255, 0.08);
  background: #ffffff;
  padding: 8px;
}

.wa-group-cta {
  display: flex;
  width: 100%;
  justify-content: center;
  text-decoration: none;
  background: #25D366;
  box-shadow: 0 10px 22px rgba(37, 211, 102, 0.28);
}

.wa-group-cta:hover {
  background: #1ebe5a;
}

.wa-group-dismiss {
  display: block;
  width: 100%;
  margin-top: 10px;
}

/* WA Invite Card in Step 3 */
.wa-group-invite-card {
  margin-top: 20px;
  padding: 14px 18px;
  background: rgba(37, 211, 102, 0.06);
  border: 1px solid rgba(37, 211, 102, 0.2);
  border-radius: 14px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  cursor: pointer;
  transition: all 0.2s;
}

.wa-group-invite-card:hover {
  background: rgba(37, 211, 102, 0.1);
  border-color: rgba(37, 211, 102, 0.4);
}

.wa-group-invite-card .wa-label {
  font-size: 13px;
  font-weight: 700;
  color: #4ade80;
}

.wa-group-invite-card .wa-sub {
  font-size: 11px;
  color: #6b7280;
}

/* BILLING CYCLE TOGGLE */
.billing-cycle-toggle-container {
  display: flex;
  justify-content: center;
  margin-bottom: 32px;
}
.billing-toggle-pill {
  display: inline-flex;
  padding: 4px;
  background: rgba(15, 23, 42, 0.7);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 9999px;
  backdrop-filter: blur(8px);
}
.toggle-btn {
  padding: 8px 24px;
  border-radius: 9999px;
  font-size: 13px;
  font-weight: 700;
  color: #94a3b8;
  border: none;
  background: transparent;
  cursor: pointer;
  transition: all 0.25s ease;
  display: flex;
  align-items: center;
  gap: 8px;
}
.toggle-btn.active {
  background: linear-gradient(135deg, #10b981, #059669);
  color: #ffffff;
  box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
}
.discount-pill {
  padding: 2px 8px;
  border-radius: 9999px;
  background: rgba(234, 179, 8, 0.2);
  color: #facc15;
  font-size: 10px;
  font-weight: 800;
  border: 1px solid rgba(234, 179, 8, 0.3);
}

/* MATRIX TABLE SECTION */
.features-matrix-section {
  text-align: center;
}
.matrix-title {
  font-size: 24px;
  font-weight: 800;
  color: #ffffff;
  margin-bottom: 6px;
}
.matrix-subtitle {
  font-size: 13px;
  color: #94a3b8;
  margin-bottom: 24px;
}
.table-glass-container {
  background: rgba(15, 23, 42, 0.4);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 16px;
  backdrop-filter: blur(12px);
  overflow: hidden;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
}
.matrix-table th {
  text-transform: uppercase;
  font-size: 12px;
  letter-spacing: 0.5px;
}
</style>
