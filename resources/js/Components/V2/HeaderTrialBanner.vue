<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Crown, Sparkles, Zap } from 'lucide-vue-next';

const props = defineProps({
  defaultTitle: { type: String, default: null },
  defaultDescription: { type: String, default: null },
});

const page = usePage();
const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const hasActivePremium = computed(() => Boolean(auth.value.hasActivePremium));
const isTrial = computed(() => Boolean(auth.value.isTrial));
const isPaidSubscriber = computed(() => Boolean(auth.value.isPaidSubscriber));

// 4 User Status Configurations
const bannerConfig = computed(() => {
  if (isPaidSubscriber.value) {
    return {
      watermark: 'VIP',
      eyebrow: 'Member Premium Aktif',
      title: 'Akses intelijen pasar Anda aktif.',
      description: 'Seluruh laporan riset fundamental, terminal valuasi, dan pembaruan eksklusif terbuka penuh untuk akun Anda.',
      points: ['Akses Penuh Terbuka', 'Model Valuasi Excel'],
      buttonText: 'Kelola Langganan',
      buttonHref: '/langganan',
      buttonTheme: 'bg-emerald-400 text-[#07110b] hover:bg-white',
    };
  }

  if (isTrial.value) {
    return {
      watermark: '07',
      eyebrow: 'Masa Percobaan Aktif',
      title: 'Tingkatkan ke paket langganan.',
      description: 'Anda sedang menikmati masa trial. Upgrade paket langganan sekarang agar akses riset, data emiten, dan grup WhatsApp VIP tidak terputus.',
      points: ['Akses Grup WA VIP', 'Tanpa Jeda Akses'],
      buttonText: 'Upgrade Paket Langganan',
      buttonHref: '/langganan',
      buttonTheme: 'bg-amber-400 text-[#07110b] hover:bg-white',
    };
  }

  if (user.value) {
    return {
      watermark: '07',
      eyebrow: 'Aktivasi Trial 7 Hari',
      title: 'Coba seluruh fitur premium 7 hari.',
      description: 'Uji seluruh laporan equity research, model valuasi, dan workstation kami secara gratis selama masa percobaan.',
      points: ['Tanpa kartu kredit', 'Tanpa komitmen'],
      buttonText: 'Aktifkan Trial Sekarang',
      buttonHref: '/langganan',
      buttonTheme: 'bg-emerald-400 text-[#07110b] hover:bg-white',
    };
  }

  // Guest (!user)
  return {
    watermark: '07',
    eyebrow: 'Akses Premium / 7 Hari',
    title: props.defaultTitle || 'Uji risetnya. Baru putuskan.',
    description: props.defaultDescription || 'Buka Research Desk, Desk Brief, Terminal, dan seluruh artikel premium tanpa biaya.',
    points: ['Tanpa kartu kredit', 'Tidak diperpanjang otomatis'],
    buttonText: 'Daftar & Mulai Trial',
    buttonHref: '/register',
    buttonTheme: 'bg-emerald-400 text-[#07110b] hover:bg-white',
  };
});
</script>

<template>
  <aside
    class="relative isolate overflow-hidden bg-[#101713] p-6 text-white sm:p-7 lg:flex lg:min-h-[360px] lg:flex-col lg:justify-between"
    aria-label="Status Langganan Avenir Research"
  >
    <img
      src="/images/market-chart.webp"
      alt="Latar belakang grafik pasar modal"
      class="absolute inset-0 -z-20 h-full w-full object-cover opacity-35"
      loading="eager"
    >
    <span class="absolute inset-0 -z-10 bg-[linear-gradient(180deg,rgba(8,18,12,0.38)_0%,rgba(8,18,12,0.94)_72%)]" aria-hidden="true"></span>
    <span
      class="pointer-events-none absolute -right-2 -top-8 select-none font-mono font-bold leading-none tracking-[-0.12em] text-white/[0.07] sm:text-[10rem]"
      :class="bannerConfig.watermark === 'VIP' ? 'text-[7.5rem]' : 'text-[8.5rem]'"
      aria-hidden="true"
    >
      {{ bannerConfig.watermark }}
    </span>

    <div class="relative">
      <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em]" :class="isTrial ? 'text-amber-300' : 'text-emerald-400'">
        {{ bannerConfig.eyebrow }}
      </p>
      <h2 class="mt-4 max-w-[13ch] text-[clamp(1.75rem,2.5vw,2.5rem)] font-black leading-[0.98] tracking-[-0.045em] text-white">
        {{ $formatEditorialTitle(bannerConfig.title) }}
      </h2>
      <p class="mt-4 max-w-[34ch] text-[13px] leading-6 text-white/65">
        {{ bannerConfig.description }}
      </p>
    </div>

    <div class="relative mt-8">
      <div class="mb-5 flex flex-wrap gap-x-4 gap-y-2 border-t border-white/15 pt-4 font-mono text-[9px] font-semibold uppercase tracking-[0.1em] text-white/55">
        <span v-for="point in bannerConfig.points" :key="point" class="inline-flex items-center gap-1">
          <CheckCircle2 :size="11" class="text-emerald-400" />
          {{ point }}
        </span>
      </div>
      <Link
        :href="bannerConfig.buttonHref"
        class="v2-cta-button group inline-flex min-h-11 w-full items-center justify-between px-4 text-[12px] font-black transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] active:translate-y-px"
        :class="bannerConfig.buttonTheme"
      >
        <span>{{ bannerConfig.buttonText }}</span>
        <ArrowRight :size="15" :stroke-width="2" class="transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true" />
      </Link>
    </div>
  </aside>
</template>
