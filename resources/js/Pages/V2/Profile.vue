<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Check, ChevronRight, Clock3, Crown, ExternalLink, Lock, MessageCircle, MessageSquare, ShieldCheck, Sparkles, Trash2, Upload, UserRound, Users } from 'lucide-vue-next';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  mustVerifyEmail: { type: Boolean, default: false },
  status: { type: String, default: null },
  hasActivePremium: { type: Boolean, default: false },
  isPaidSubscriber: { type: Boolean, default: false },
  activePackage: { type: String, default: null },
  subscriptionEndsAt: { type: String, default: null },
  canActivateTrial: { type: Boolean, default: false },
  focusTrial: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? {});
const isEmailVerified = computed(() => Boolean(user.value.email_verified_at));
const initials = computed(() => (user.value.name || 'Avenir User')
  .split(/\s+/)
  .filter(Boolean)
  .slice(0, 2)
  .map((part) => part[0]?.toUpperCase())
  .join(''));

const activeSection = ref('section-identity');
const highlightTrialBanner = ref(false);
let observer = null;
let highlightTimeout = null;
let scrollConfirmTimeout = null;

const alignTrialIntoView = (behavior) => {
  const el = document.getElementById('trial-activation');
  if (!el) return;

  const docTop = el.getBoundingClientRect().top + window.scrollY;
  const docBottom = docTop + el.offsetHeight;
  const navClearance = 96;
  const fitsAtTopOfPage = docTop >= navClearance && docBottom <= window.innerHeight - 16;
  const targetTop = fitsAtTopOfPage ? 0 : Math.max(0, docTop - navClearance);

  window.scrollTo({ top: targetTop, behavior });
  el.focus({ preventScroll: true });
};

const focusTrialSection = async () => {
  if (!props.canActivateTrial) return;

  if (window.location.hash !== '#trial-activation') {
    window.history.replaceState(
      window.history.state,
      '',
      `${window.location.pathname}${window.location.search}#trial-activation`,
    );
  }

  highlightTrialBanner.value = true;
  await nextTick();

  const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  alignTrialIntoView('auto');

  if (scrollConfirmTimeout) {
    clearTimeout(scrollConfirmTimeout);
  }
  scrollConfirmTimeout = setTimeout(() => {
    alignTrialIntoView(prefersReducedMotion ? 'auto' : 'smooth');
  }, 120);

  if (highlightTimeout) {
    clearTimeout(highlightTimeout);
  }
  highlightTimeout = setTimeout(() => {
    highlightTrialBanner.value = false;
  }, 4500);
};

onMounted(() => {
  const sections = document.querySelectorAll('section[id^="section-"]');
  if ('IntersectionObserver' in window && sections.length > 0) {
    observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          activeSection.value = entry.target.id;
        }
      });
    }, {
      rootMargin: '-80px 0px -60% 0px',
      threshold: 0,
    });

    sections.forEach((sec) => observer.observe(sec));
  }

  if ((props.focusTrial || window.location.hash === '#trial-activation') && props.canActivateTrial) {
    focusTrialSection();
  }
});

onUnmounted(() => {
  if (observer) {
    observer.disconnect();
  }
  if (highlightTimeout) {
    clearTimeout(highlightTimeout);
  }
  if (scrollConfirmTimeout) {
    clearTimeout(scrollConfirmTimeout);
  }
});

const scrollToSection = (id) => {
  activeSection.value = id;
  const el = document.getElementById(id);
  if (el) {
    const yOffset = -90;
    const y = el.getBoundingClientRect().top + window.pageYOffset + yOffset;
    window.scrollTo({ top: y, behavior: 'smooth' });
  }
};

const photoInput = ref(null);
const photoPreview = ref(null);
const passwordInput = ref(null);
const currentPasswordInput = ref(null);
const deletePasswordInput = ref(null);
const showDeleteConfirmation = ref(false);

const { success: toastSuccess, warning: toastWarning } = useToast();

const activatingTrial = ref(false);
const activateTrial = () => {
  activatingTrial.value = true;
  router.post(route('langganan.trial'), {}, {
    preserveScroll: true,
    onSuccess: () => {
      toastSuccess({
        title: 'Trial 7 Hari Aktif!',
        message: 'Masa percobaan 7 hari berhasil diaktifkan. Selamat menikmati akses penuh Avenir Research.',
      });
    },
    onError: (errors) => {
      toastWarning({
        title: 'Aktivasi Trial',
        message: errors.error || 'Masa percobaan tidak dapat diaktifkan saat ini.',
      });
    },
    onFinish: () => {
      activatingTrial.value = false;
    },
  });
};

const profileForm = useForm({
  name: user.value.name || '',
  email: user.value.email || '',
  photo: null,
});

const passwordForm = useForm({
  current_password: '',
  password: '',
  password_confirmation: '',
});

const deleteForm = useForm({ password: '' });

const updatePhotoPreview = (event) => {
  const file = event.target.files?.[0];
  if (!file) return;
  profileForm.photo = file;
  const reader = new FileReader();
  reader.onload = ({ target }) => { photoPreview.value = target?.result ?? null; };
  reader.readAsDataURL(file);
};

const updateProfile = () => {
  profileForm.post(route('profile.update'), {
    forceFormData: true,
    preserveScroll: true,
  });
};

const updatePassword = () => {
  passwordForm.put(route('password.update'), {
    preserveScroll: true,
    onSuccess: () => passwordForm.reset(),
    onError: () => {
      if (passwordForm.errors.password) {
        passwordForm.reset('password', 'password_confirmation');
        passwordInput.value?.focus();
      }
      if (passwordForm.errors.current_password) {
        passwordForm.reset('current_password');
        currentPasswordInput.value?.focus();
      }
    },
  });
};

const openDeleteConfirmation = async () => {
  showDeleteConfirmation.value = true;
  await nextTick();
  deletePasswordInput.value?.focus();
};

const closeDeleteConfirmation = () => {
  showDeleteConfirmation.value = false;
  deleteForm.clearErrors();
  deleteForm.reset();
};

const deleteAccount = () => {
  deleteForm.delete(route('profile.destroy'), {
    preserveScroll: true,
    onError: () => deletePasswordInput.value?.focus(),
    onFinish: () => deleteForm.reset(),
  });
};

const auth = computed(() => usePage().props.auth ?? {});
const isPlatinumSubscriber = computed(() => {
  const roles = auth.value.user?.roles || [];
  if (roles.some((r) => ['admin', 'tim_internal'].includes(r.name))) return true;
  return auth.value.tierName === 'Platinum';
});

const trackWaJoined = () => {
  try {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    fetch('/wa-group/track', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': token,
      },
      credentials: 'same-origin',
      body: JSON.stringify({}),
    });
  } catch (e) {}
};

const inputClass = 'mt-2 block min-h-12 w-full border border-brand-border bg-brand-surface px-4 text-[14px] text-brand-ink outline-none transition-colors placeholder:text-brand-muted/70 focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20 disabled:cursor-not-allowed disabled:bg-brand-soft disabled:text-brand-muted';
const labelClass = 'block font-mono text-[10px] font-bold uppercase tracking-[0.12em] text-brand-muted';
const primaryButtonClass = 'inline-flex min-h-11 items-center justify-center gap-2 bg-brand-primary px-5 font-mono text-[11px] font-black uppercase tracking-[0.1em] text-brand-primary-ink transition-colors hover:bg-brand-ink hover:text-brand-paper focus-visible:outline focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-brand-focus disabled:cursor-not-allowed disabled:opacity-50';
</script>

<template>
  <Head title="Pengaturan Profil | Avenir Research" />

  <PublicLayout>
    <div class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-paper px-3 text-brand-ink sm:px-6 lg:px-0">
      <section class="grid border-b border-brand-border lg:grid-cols-[minmax(0,1.35fr)_minmax(340px,.65fr)]" aria-labelledby="profile-title">
        <div class="flex min-h-[330px] flex-col justify-between border-b border-brand-border py-12 lg:min-h-[420px] lg:border-b-0 lg:border-r lg:px-12 lg:py-16">
          <div class="flex flex-wrap items-center gap-3">
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-emerald">Akun / Profil</p>
            <span
              class="inline-flex items-center gap-1.5 border px-2.5 py-1 font-mono text-[9px] font-bold uppercase tracking-[0.1em]"
              :class="isEmailVerified
                ? 'border-brand-emerald/40 bg-brand-emerald/10 text-brand-emerald'
                : 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300'"
            >
              <Check v-if="isEmailVerified" :size="12" :stroke-width="2.5" aria-hidden="true" />
              <Clock3 v-else :size="12" :stroke-width="2.5" aria-hidden="true" />
              {{ isEmailVerified ? 'Email terverifikasi' : 'Email belum terverifikasi' }}
            </span>
          </div>

          <div>
            <h1 id="profile-title" class="max-w-[10ch] text-[clamp(3rem,7vw,6rem)] font-black leading-[.9] tracking-[-.065em]">Pengaturan profil.</h1>
            <p class="mt-6 max-w-[52ch] text-[15px] leading-7 text-brand-muted">Kelola identitas, keamanan, dan akses langganan Anda dalam satu halaman.</p>
          </div>
        </div>

        <aside class="flex flex-col justify-between bg-brand-soft px-5 py-10 sm:px-8 lg:px-10 lg:py-14" aria-label="Ringkasan akun">
          <div class="flex items-center gap-4 border-b border-brand-border pb-8">
            <div class="grid size-16 shrink-0 place-items-center overflow-hidden bg-brand-ink font-mono text-lg font-black text-brand-paper">
              <img v-if="user.profile_photo_url" :src="user.profile_photo_url" :alt="`Foto profil ${user.name}`" class="h-full w-full object-cover">
              <span v-else>{{ initials }}</span>
            </div>
            <div class="min-w-0">
              <p class="truncate text-lg font-black tracking-[-.02em]">{{ user.name }}</p>
              <p class="mt-1 truncate font-mono text-[10px] text-brand-muted">{{ user.email }}</p>
            </div>
          </div>

          <dl class="mt-8 border-t border-brand-border font-mono text-[10px] uppercase tracking-[0.08em]">
            <div class="grid grid-cols-[110px_1fr] gap-4 border-b border-brand-border py-4">
              <dt class="text-brand-muted">Akses</dt>
              <dd class="text-right font-bold text-brand-ink">{{ hasActivePremium ? (activePackage || 'Premium') : 'Reguler' }}</dd>
            </div>
            <div class="grid grid-cols-[110px_1fr] gap-4 border-b border-brand-border py-4">
              <dt class="text-brand-muted">Berlaku</dt>
              <dd class="text-right font-bold text-brand-ink">{{ hasActivePremium ? (subscriptionEndsAt || 'Seumur hidup') : '—' }}</dd>
            </div>
            <div class="grid grid-cols-[110px_1fr] gap-4 border-b border-brand-border py-4">
              <dt class="text-brand-muted">Verifikasi</dt>
              <dd class="text-right font-bold" :class="isEmailVerified ? 'text-brand-emerald' : 'text-amber-700 dark:text-amber-300'">{{ isEmailVerified ? 'Aktif' : 'Tertunda' }}</dd>
            </div>
          </dl>

          <!-- Trial Activation Banner -->
          <div
            v-if="canActivateTrial"
            id="trial-activation"
            tabindex="-1"
            class="mt-6 scroll-mt-28 border border-brand-emerald bg-brand-surface p-5 outline-none transition-all duration-300"
            :class="highlightTrialBanner ? 'ring-2 ring-brand-emerald/40 shadow-lg' : ''"
          >
            <div class="flex items-center gap-2 text-brand-emerald">
              <Sparkles :size="15" aria-hidden="true" />
              <span class="font-mono text-[10px] font-black uppercase tracking-wider">Trial 7 Hari Tersedia</span>
            </div>
            <p class="mt-2 text-xs leading-5 text-brand-muted">
              Uji seluruh riset mendalam, valuasi emiten, dan workstation kami secara gratis.
            </p>
            <button
              type="button"
              @click="activateTrial"
              :disabled="activatingTrial"
              class="mt-4 flex min-h-10 w-full items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-4 font-mono text-[10px] font-black uppercase tracking-[0.1em] text-brand-primary-ink transition-colors hover:bg-brand-ink hover:text-brand-paper disabled:opacity-50"
            >
              {{ activatingTrial ? 'Mengaktifkan...' : 'Aktifkan Trial Sekarang →' }}
            </button>
          </div>
        </aside>
      </section>

      <section class="grid lg:grid-cols-[280px_minmax(0,1fr)]" aria-label="Pengaturan akun">
        <!-- Sticky Sidebar Navigation Menu -->
        <aside class="border-b border-brand-border py-8 lg:sticky lg:top-[76px] lg:h-fit lg:border-b-0 lg:border-r lg:px-8 lg:py-12" aria-label="Menu navigasi profil">
          <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">Navigasi Halaman</p>
          <nav class="mt-5 space-y-2" aria-label="Menu pintas profil">
            <button
              type="button"
              @click="scrollToSection('section-identity')"
              class="group flex w-full items-center justify-between border border-brand-border bg-brand-surface p-3.5 text-left transition-all hover:border-brand-emerald hover:bg-brand-soft"
              :class="activeSection === 'section-identity' ? 'border-brand-emerald bg-brand-soft text-brand-emerald' : 'text-brand-ink'"
            >
              <div class="flex items-center gap-2.5">
                <UserRound :size="15" aria-hidden="true" class="shrink-0 group-hover:text-brand-emerald" />
                <div>
                  <strong class="block text-xs font-bold">01. Identitas</strong>
                  <span class="block text-[10px] text-brand-muted">Nama & foto profil</span>
                </div>
              </div>
              <ChevronRight :size="13" class="text-brand-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-emerald" />
            </button>

            <button
              type="button"
              @click="scrollToSection('section-security')"
              class="group flex w-full items-center justify-between border border-brand-border bg-brand-surface p-3.5 text-left transition-all hover:border-brand-emerald hover:bg-brand-soft"
              :class="activeSection === 'section-security' ? 'border-brand-emerald bg-brand-soft text-brand-emerald' : 'text-brand-ink'"
            >
              <div class="flex items-center gap-2.5">
                <ShieldCheck :size="15" aria-hidden="true" class="shrink-0 group-hover:text-brand-emerald" />
                <div>
                  <strong class="block text-xs font-bold">02. Keamanan</strong>
                  <span class="block text-[10px] text-brand-muted">Kata sandi akun</span>
                </div>
              </div>
              <ChevronRight :size="13" class="text-brand-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-emerald" />
            </button>

            <button
              type="button"
              @click="scrollToSection('section-community')"
              class="group flex w-full items-center justify-between border border-brand-border bg-brand-surface p-3.5 text-left transition-all hover:border-brand-emerald hover:bg-brand-soft"
              :class="activeSection === 'section-community' ? 'border-brand-emerald bg-brand-soft text-brand-emerald' : 'text-brand-ink'"
            >
              <div class="flex items-center gap-2.5">
                <Users :size="15" aria-hidden="true" class="shrink-0 group-hover:text-brand-emerald" />
                <div>
                  <strong class="block text-xs font-bold">03. Komunitas VIP</strong>
                  <span class="block text-[10px] text-brand-muted">Discord & WhatsApp</span>
                </div>
              </div>
              <ChevronRight :size="13" class="text-brand-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-emerald" />
            </button>

            <button
              type="button"
              @click="scrollToSection('section-danger')"
              class="group flex w-full items-center justify-between border border-brand-border bg-brand-surface p-3.5 text-left transition-all hover:border-red-500 hover:bg-red-500/5"
              :class="activeSection === 'section-danger' ? 'border-red-500 bg-red-500/5 text-red-500' : 'text-brand-ink'"
            >
              <div class="flex items-center gap-2.5">
                <Trash2 :size="15" aria-hidden="true" class="shrink-0 group-hover:text-red-500" />
                <div>
                  <strong class="block text-xs font-bold text-red-600 dark:text-red-400">04. Zona Bahaya</strong>
                  <span class="block text-[10px] text-brand-muted">Hapus akun permanen</span>
                </div>
              </div>
              <ChevronRight :size="13" class="text-brand-muted transition-transform group-hover:translate-x-0.5 group-hover:text-red-500" />
            </button>
          </nav>

          <div class="mt-6 border-t border-brand-border pt-4">
            <Link v-if="!hasActivePremium" href="/langganan" class="inline-flex font-mono text-[10px] font-black uppercase tracking-[0.1em] text-brand-emerald hover:underline">
              Lihat paket langganan →
            </Link>
          </div>
        </aside>

        <div class="divide-y divide-brand-border lg:px-12">
          <!-- 01. Identitas -->
          <section id="section-identity" class="scroll-mt-24 py-10 lg:py-12" aria-labelledby="identity-title">
            <div class="grid gap-8 xl:grid-cols-[260px_minmax(0,1fr)] xl:gap-14">
              <header>
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">01 / Identitas</p>
                <h2 id="identity-title" class="mt-3 text-2xl font-black tracking-[-.035em]">Informasi profil</h2>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Perbarui nama dan foto yang tampil pada akun Anda.</p>
              </header>

              <form class="space-y-6" @submit.prevent="updateProfile">
                <div class="flex flex-col gap-5 border-b border-brand-border pb-6 sm:flex-row sm:items-center">
                  <div class="grid size-20 shrink-0 place-items-center overflow-hidden border border-brand-border bg-brand-soft font-mono text-xl font-black text-brand-ink">
                    <img v-if="photoPreview || user.profile_photo_url" :src="photoPreview || user.profile_photo_url" :alt="`Foto profil ${user.name}`" class="h-full w-full object-cover">
                    <span v-else>{{ initials }}</span>
                  </div>
                  <div>
                    <input ref="photoInput" type="file" accept="image/*" class="sr-only" @change="updatePhotoPreview">
                    <button type="button" class="inline-flex min-h-10 items-center gap-2 border border-brand-border bg-brand-surface px-4 font-mono text-[10px] font-bold uppercase tracking-[0.08em] text-brand-ink transition-colors hover:border-brand-emerald hover:text-brand-emerald" @click="photoInput?.click()">
                      <Upload :size="14" aria-hidden="true" /> Pilih foto
                    </button>
                    <p class="mt-2 text-xs text-brand-muted">JPG, PNG, atau WebP.</p>
                    <p v-if="profileForm.errors.photo" class="mt-2 text-xs font-semibold text-red-600 dark:text-red-400">{{ profileForm.errors.photo }}</p>
                  </div>
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                  <label>
                    <span :class="labelClass">Nama</span>
                    <input v-model="profileForm.name" type="text" required autocomplete="name" :class="inputClass">
                    <span v-if="profileForm.errors.name" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ profileForm.errors.name }}</span>
                  </label>
                  <label>
                    <span :class="labelClass">Email</span>
                    <input v-model="profileForm.email" type="email" disabled autocomplete="username" :class="inputClass">
                    <span v-if="profileForm.errors.email" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ profileForm.errors.email }}</span>
                  </label>
                </div>

                <div v-if="mustVerifyEmail && !isEmailVerified" class="border-l-4 border-amber-500 bg-amber-500/10 p-4 text-sm text-brand-ink">
                  <p>Email Anda belum terverifikasi.</p>
                  <Link :href="route('verification.send')" method="post" as="button" class="mt-2 font-bold text-amber-700 underline underline-offset-4 dark:text-amber-300">Kirim ulang email verifikasi</Link>
                  <p v-if="status === 'verification-link-sent'" class="mt-3 font-semibold text-brand-emerald">Tautan verifikasi baru sudah dikirim.</p>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                  <button type="submit" :disabled="profileForm.processing" :class="primaryButtonClass">Simpan profil</button>
                  <span v-if="profileForm.recentlySuccessful" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-emerald"><Check :size="14" /> Tersimpan</span>
                </div>
              </form>
            </div>
          </section>

          <!-- 02. Keamanan -->
          <section id="section-security" class="scroll-mt-24 py-10 lg:py-12" aria-labelledby="security-title">
            <div class="grid gap-8 xl:grid-cols-[260px_minmax(0,1fr)] xl:gap-14">
              <header>
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">02 / Keamanan</p>
                <h2 id="security-title" class="mt-3 text-2xl font-black tracking-[-.035em]">Perbarui kata sandi</h2>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Gunakan kata sandi panjang dan unik untuk menjaga akun tetap aman.</p>
              </header>

              <form class="space-y-5" @submit.prevent="updatePassword">
                <label class="block max-w-xl">
                  <span :class="labelClass">Kata sandi saat ini</span>
                  <input ref="currentPasswordInput" v-model="passwordForm.current_password" type="password" autocomplete="current-password" :class="inputClass">
                  <span v-if="passwordForm.errors.current_password" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ passwordForm.errors.current_password }}</span>
                </label>
                <div class="grid gap-5 md:grid-cols-2">
                  <label>
                    <span :class="labelClass">Kata sandi baru</span>
                    <input ref="passwordInput" v-model="passwordForm.password" type="password" autocomplete="new-password" :class="inputClass">
                    <span v-if="passwordForm.errors.password" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ passwordForm.errors.password }}</span>
                  </label>
                  <label>
                    <span :class="labelClass">Konfirmasi kata sandi</span>
                    <input v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" :class="inputClass">
                    <span v-if="passwordForm.errors.password_confirmation" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ passwordForm.errors.password_confirmation }}</span>
                  </label>
                </div>
                <div class="flex flex-wrap items-center gap-4 pt-1">
                  <button type="submit" :disabled="passwordForm.processing" :class="primaryButtonClass">Perbarui kata sandi</button>
                  <span v-if="passwordForm.recentlySuccessful" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-emerald"><Check :size="14" /> Tersimpan</span>
                </div>
              </form>
            </div>
          </section>

          <!-- 03. Komunitas & Perks -->
          <section id="section-community" class="scroll-mt-24 py-10 lg:py-12" aria-labelledby="community-title">
            <div class="grid gap-8 xl:grid-cols-[260px_minmax(0,1fr)] xl:gap-14">
              <header>
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">03 / Komunitas & Perks</p>
                <h2 id="community-title" class="mt-3 text-2xl font-black tracking-[-.035em]">VIP Member Lounge</h2>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Akses ke grup diskusi eksklusif dan channel riset harian bersama tim analis Avenir.</p>
              </header>

              <div class="space-y-4">
                <!-- Discord VIP Card (Tersedia untuk Member Langganan / Trial) -->
                <div class="border border-brand-border bg-brand-surface p-5 transition-colors hover:border-brand-emerald sm:p-6">
                  <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-4">
                      <div class="grid size-11 shrink-0 place-items-center border border-brand-border bg-[#5865F2]/10 text-[#5865F2]">
                        <MessageSquare :size="20" aria-hidden="true" />
                      </div>
                      <div>
                        <div class="flex flex-wrap items-center gap-2">
                          <strong class="text-base font-black text-brand-ink">Discord VIP Server</strong>
                          <span
                            class="inline-flex items-center border px-2 py-0.5 font-mono text-[9px] font-bold uppercase tracking-wider"
                            :class="hasActivePremium
                              ? 'border-brand-emerald/40 bg-brand-emerald/10 text-brand-emerald'
                              : 'border-brand-border bg-brand-soft text-brand-muted'"
                          >
                            {{ hasActivePremium ? 'Akses Terbuka' : 'Member / Trial' }}
                          </span>
                        </div>
                        <p class="mt-1 text-xs leading-5 text-brand-muted">
                          Diskusi pasar modal harian, channel riset saham IHSG, dan ruang tanya jawab langsung dengan tim riset Avenir.
                        </p>
                      </div>
                    </div>
                    <a
                      href="https://discord.gg/J2YHTNVm"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 border border-brand-ink bg-brand-ink px-4 font-mono text-[10px] font-black uppercase tracking-[0.08em] text-brand-paper transition-colors hover:border-brand-primary hover:bg-brand-primary hover:text-brand-primary-ink"
                    >
                      Buka Discord VIP <ExternalLink :size="12" />
                    </a>
                  </div>
                </div>

                <!-- WhatsApp VIP Card -->
                <div
                  class="border p-5 transition-colors sm:p-6"
                  :class="isPlatinumSubscriber
                    ? 'border-brand-emerald/40 bg-brand-emerald/5'
                    : 'border-brand-border/80 bg-brand-soft/60'"
                >
                  <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-4">
                      <div
                        class="grid size-11 shrink-0 place-items-center border"
                        :class="isPlatinumSubscriber
                          ? 'border-brand-border bg-[#25D366]/10 text-[#25D366]'
                          : 'border-brand-border bg-brand-soft text-brand-muted'"
                      >
                        <MessageCircle :size="20" aria-hidden="true" />
                      </div>
                      <div>
                        <div class="flex flex-wrap items-center gap-2">
                          <strong class="text-base font-black text-brand-ink">WhatsApp VIP Group</strong>
                          <span
                            class="inline-flex items-center gap-1 border px-2 py-0.5 font-mono text-[9px] font-bold uppercase tracking-wider"
                            :class="isPlatinumSubscriber
                              ? 'border-brand-emerald/40 bg-brand-emerald/10 text-brand-emerald'
                              : 'border-amber-500/40 bg-amber-500/10 text-amber-600 dark:text-amber-400'"
                          >
                            <Check v-if="isPlatinumSubscriber" :size="10" />
                            <Lock v-else :size="10" />
                            {{ isPlatinumSubscriber ? 'Akses Platinum Aktif' : 'Khusus Member Platinum' }}
                          </span>
                        </div>
                        <p class="mt-1 text-xs leading-5 text-brand-muted">
                          {{ isPlatinumSubscriber
                            ? 'Pemberitahuan kilat rilis artikel, ringkasan sentimen pagi, breaking context, dan diskusi privat langsung di aplikasi WhatsApp Anda.'
                            : 'Eksklusif bagi member dengan paket Platinum aktif. Member paket Basic dan Pro dapat melakukan upgrade untuk membuka akses grup ini.'
                          }}
                        </p>
                      </div>
                    </div>

                    <!-- Button: Link WA jika Platinum, atau tombol Upgrade jika bukan Platinum -->
                    <a
                      v-if="isPlatinumSubscriber"
                      href="https://chat.whatsapp.com/FIlXOsCcXkc6DTMSKU3wmT"
                      target="_blank"
                      rel="noopener noreferrer"
                      @click="trackWaJoined"
                      class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-4 font-mono text-[10px] font-black uppercase tracking-[0.08em] text-brand-primary-ink transition-colors hover:bg-brand-ink hover:text-brand-paper"
                    >
                      Gabung WhatsApp <ExternalLink :size="12" />
                    </a>
                    <Link
                      v-else
                      href="/langganan"
                      class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 border border-amber-500/40 bg-amber-500/10 px-4 font-mono text-[10px] font-bold uppercase tracking-[0.08em] text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                    >
                      <Lock :size="12" /> Upgrade ke Platinum →
                    </Link>
                  </div>
                </div>

                <!-- Guidance note -->
                <div v-if="!isPlatinumSubscriber" class="border-l-2 border-brand-emerald bg-brand-soft p-4 text-xs leading-5 text-brand-muted">
                  <p>
                    <strong class="text-brand-ink">Ketentuan Komunitas:</strong> Akses grup WhatsApp VIP memerlukan paket langganan <strong>Platinum</strong> aktif. Pengguna paket Basic dan Pro dapat meng-upgrade paket melalui halaman Langganan.
                  </p>
                </div>
              </div>
            </div>
          </section>

          <!-- 04. Zona Bahaya -->
          <section id="section-danger" class="scroll-mt-24 py-10 lg:py-12" aria-labelledby="delete-title">
            <div class="grid gap-8 xl:grid-cols-[260px_minmax(0,1fr)] xl:gap-14">
              <header>
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-red-600 dark:text-red-400">04 / Zona sensitif</p>
                <h2 id="delete-title" class="mt-3 text-2xl font-black tracking-[-.035em]">Hapus akun</h2>
              </header>
              <div class="border border-red-500/30 bg-red-500/5 p-5 sm:p-6">
                <p class="max-w-[62ch] text-sm leading-6 text-brand-muted">Penghapusan akun bersifat permanen dan menghapus seluruh data yang terkait dengan akun Anda.</p>
                <button v-if="!showDeleteConfirmation" type="button" class="mt-5 inline-flex min-h-10 items-center gap-2 border border-red-500 px-4 font-mono text-[10px] font-black uppercase tracking-[0.08em] text-red-600 transition-colors hover:bg-red-600 hover:text-white dark:text-red-400" @click="openDeleteConfirmation">
                  <Trash2 :size="14" aria-hidden="true" /> Hapus akun
                </button>
                <form v-else class="mt-5 border-t border-red-500/30 pt-5" @submit.prevent="deleteAccount">
                  <label class="block max-w-md">
                    <span :class="labelClass">Konfirmasi dengan kata sandi</span>
                    <input ref="deletePasswordInput" v-model="deleteForm.password" type="password" required autocomplete="current-password" :class="inputClass">
                    <span v-if="deleteForm.errors.password" class="mt-2 block text-xs font-semibold text-red-600 dark:text-red-400">{{ deleteForm.errors.password }}</span>
                  </label>
                  <div class="mt-4 flex flex-wrap gap-3">
                    <button type="button" class="min-h-10 border border-brand-border bg-brand-surface px-4 font-mono text-[10px] font-bold uppercase tracking-[0.08em] text-brand-ink hover:border-brand-ink" @click="closeDeleteConfirmation">Batal</button>
                    <button type="submit" :disabled="deleteForm.processing" class="min-h-10 bg-red-600 px-4 font-mono text-[10px] font-black uppercase tracking-[0.08em] text-white hover:bg-red-700 disabled:opacity-50">Hapus permanen</button>
                  </div>
                </form>
              </div>
            </div>
          </section>
        </div>
      </section>
    </div>
  </PublicLayout>
</template>
