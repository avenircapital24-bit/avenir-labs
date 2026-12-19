<script setup>
import { computed } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import Navbar from '@/Components/V2/Navbar.vue'
import Footer from '@/Components/V2/Footer.vue'

const props = defineProps({
  status: {
    type: Number,
    required: true,
  },
})

const page = usePage()
const user = computed(() => page.props.auth?.user)

const title = computed(() => {
  return {
    503: 'Website Sedang Dalam Perawatan',
    500: 'Kesalahan Server Internal',
    404: 'Halaman Tidak Ditemukan',
    403: 'Akses Ditolak',
  }[props.status] || 'Terjadi Kesalahan'
})

const description = computed(() => {
  return {
    503: 'Kami sedang melakukan pemeliharaan rutin untuk meningkatkan pengalaman Anda. Silakan kembali lagi nanti.',
    500: 'Ups, sepertinya ada masalah pada server kami. Tim teknis kami sedang memperbaikinya.',
    404: 'Maaf, halaman yang Anda cari tidak dapat ditemukan. Mungkin URL salah atau halaman telah dipindahkan.',
    403: 'Maaf, Anda tidak memiliki izin untuk mengakses halaman ini.',
  }[props.status] || 'Terjadi kesalahan yang tidak terduga pada sistem.'
})

const openAuth = (tab = 'login') => {
  router.visit(tab === 'register' ? '/register' : '/login')
}

</script>

<template>
  <Head :title="title" />

  <div class="avenir-v2 error-page">
    <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" @auth-request="openAuth" />

    <main id="public-main" tabindex="-1" class="error-main">
      <section class="error-shell" aria-labelledby="error-title">
        <div class="error-grid">
          <div class="error-code" aria-hidden="true">{{ status }}</div>
          <div class="error-copy">
            <h1 id="error-title">{{ title }}</h1>
            <p class="error-description">{{ description }}</p>
          </div>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }
.error-page { --emerald: var(--brand-accent, #1C3327); --ink: var(--brand-ink, #111713); --paper: var(--brand-paper, #F5F8F6); min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
.error-page *, .error-page *::before, .error-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.error-page a, .error-page button { color: inherit; }
.error-page a:focus-visible, .error-page button:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.error-main { padding: clamp(44px, 7vw, 96px) 24px clamp(72px, 10vw, 140px); }
.error-shell { width: min(100%, 1440px); margin-inline: auto; }
.error-grid { display: grid; grid-template-columns: minmax(260px, .8fr) minmax(0, 1.2fr); align-items: center; min-height: 450px; }
.error-code { display: flex; align-items: center; justify-content: center; padding: 32px clamp(24px, 6vw, 92px); color: var(--emerald); font-size: clamp(110px, 17vw, 250px); font-weight: 900; letter-spacing: -.1em; line-height: .8; }
.error-copy { display: flex; flex-direction: column; align-items: flex-start; justify-content: center; padding: clamp(36px, 6vw, 88px); }
.eyebrow { margin: 0 0 14px; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .13em; }
.error-copy h1 { max-width: 14ch; margin: 0 0 18px; font-size: clamp(36px, 5vw, 70px); font-weight: 900; letter-spacing: -.06em; line-height: .98; text-wrap: balance; }
.error-description { max-width: 48ch; margin: 0; color: var(--brand-muted, #465049); font-size: 17px; line-height: 1.65; }
@media (max-width: 820px) {
  .error-main { padding-inline: 16px; }
  .error-grid { grid-template-columns: 1fr; }
  .error-code { min-height: 180px; font-size: clamp(100px, 28vw, 180px); }
}
@media (max-width: 560px) {
  .error-main { padding: 32px 12px 64px; }
  .error-copy { padding: 34px 20px 40px; }
  .error-copy h1 { font-size: clamp(36px, 11vw, 52px); }
  .error-description { font-size: 16px; }
}
@media (prefers-reduced-motion: reduce) {
  .error-page *, .error-page *::before, .error-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
