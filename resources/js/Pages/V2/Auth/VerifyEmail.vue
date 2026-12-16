<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
    status: {
        type: String,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <Head title="Verifikasi Email" />

    <div class="avenir-v2 verify-page">
        <a href="#auth-main" class="public-skip-link">Lewati ke konten utama</a>
        <Navbar :user="user" />

        <main id="auth-main" tabindex="-1" class="verify-main">
            <section class="verify-shell" aria-labelledby="verify-title">
                <!-- <div class="verify-kicker">
                    <span>Verifikasi akun</span>
                    <span>01 / 01</span>
                </div> -->

                <div class="verify-grid">
                    <div class="verify-content">
                        <p class="eyebrow">Satu langkah lagi</p>
                        <h1 id="verify-title">Periksa email Anda.</h1>
                        <p class="verify-description">
                            Kami mengirim tautan verifikasi ke
                            <strong v-if="user?.email">{{ user.email }}</strong><span v-else>alamat email yang Anda daftarkan</span>.
                            Buka tautan tersebut untuk mengaktifkan akun Avenir Research.
                        </p>

                        <div v-if="verificationLinkSent" class="verify-success" role="status" aria-live="polite">
                            <span class="success-mark" aria-hidden="true">✓</span>
                            <span>Tautan verifikasi baru sudah dikirim. Silakan periksa inbox Anda.</span>
                        </div>

                        <form @submit.prevent="submit" class="verify-actions">
                            <button type="submit" class="primary-action" :disabled="form.processing">
                                <span>{{ form.processing ? 'Mengirim tautan' : 'Kirim ulang email' }}</span>
                                <span aria-hidden="true">→</span>
                            </button>
                            <Link :href="route('logout')" method="post" as="button" class="logout-link">
                                Keluar dari akun
                            </Link>
                        </form>
                    </div>

                    <aside class="verify-note" aria-label="Petunjuk verifikasi">
                        <div class="mail-illustration" aria-hidden="true">
                            <span class="mail-stamp">AR</span>
                            <span class="mail-line mail-line-long"></span>
                            <span class="mail-line"></span>
                            <span class="mail-fold"></span>
                        </div>
                        <div class="note-copy">
                            <span>Belum menemukannya?</span>
                            <p>Periksa folder spam atau promosi. Tautan hanya dapat digunakan untuk akun ini.</p>
                        </div>
                    </aside>
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }
.verify-page { --emerald: var(--brand-accent, #1C3327); --primary: var(--brand-primary, #1C3327); --primary-ink: var(--brand-primary-ink, #FFFFFF); --ink: var(--brand-ink, #111713); --paper: var(--brand-paper, #F5F8F6); --surface: var(--brand-surface, #FFFFFF); --muted: var(--brand-muted, #5C6B62); min-height: 100dvh; display: flex; flex-direction: column; background: var(--paper); color: var(--ink); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 16px; line-height: 1.5; -webkit-font-smoothing: antialiased; }
.verify-page *, .verify-page *::before, .verify-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.verify-page a, .verify-page button { color: inherit; }
.verify-page a:focus-visible, .verify-page button:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.verify-main { flex: 1; display: flex; align-items: center; padding: clamp(56px, 8vw, 120px) 24px clamp(72px, 10vw, 144px); }
.verify-shell { width: min(100%, 1120px); margin-inline: auto; }
.verify-kicker { display: flex; justify-content: space-between; gap: 20px; padding-bottom: 16px; border-bottom: 1px solid var(--ink); color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; }
.verify-grid { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(260px, .75fr); gap: clamp(64px, 10vw, 144px); align-items: end; padding-top: clamp(64px, 8vw, 104px); }
.verify-content { max-width: 650px; }
.eyebrow { margin: 0 0 18px; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; }
.verify-content h1 { max-width: 10ch; margin: 0 0 28px; font-size: clamp(48px, 6.4vw, 82px); font-weight: 900; letter-spacing: -.05em; line-height: .98; text-wrap: balance; }
.verify-description { max-width: 55ch; margin: 0; color: var(--ink); font-size: clamp(16px, 1.35vw, 18px); line-height: 1.6; text-wrap: pretty; }
.verify-description strong { color: var(--emerald); font-weight: 900; overflow-wrap: anywhere; }
.verify-success { display: flex; align-items: flex-start; gap: 12px; max-width: 55ch; margin-top: 28px; padding: 14px 16px; border: 1px solid var(--emerald); background: var(--surface); color: var(--ink); font-size: 13px; line-height: 1.55; }
.success-mark { flex: none; font-weight: 800; }
.verify-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 24px; margin-top: 36px; }
.primary-action { min-width: 210px; min-height: 52px; display: inline-flex; align-items: center; justify-content: space-between; gap: 28px; padding: 0 20px; border: 1px solid var(--primary); background: var(--primary); color: var(--primary-ink) !important; font: inherit; font-size: 12px; font-weight: 900; letter-spacing: .06em; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.primary-action:hover { background: var(--ink); border-color: var(--ink); color: var(--paper) !important; }
.primary-action:active { transform: translateY(1px); }
.primary-action:disabled { cursor: wait; opacity: .7; }
.logout-link { padding: 5px 0; border: 0; border-bottom: 1px solid var(--ink); background: transparent; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer; }
.logout-link:hover { color: var(--emerald); border-color: var(--emerald); }
.verify-note { padding: 0 0 4px; }
.mail-illustration { position: relative; aspect-ratio: 1.48; width: min(100%, 320px); margin: 0 0 28px auto; overflow: hidden; border: 1px solid var(--ink); background: var(--surface); }
.mail-stamp { position: absolute; top: 20px; right: 20px; display: grid; place-items: center; width: 42px; height: 50px; border: 1px solid var(--emerald); color: var(--emerald); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 13px; }
.mail-line { position: absolute; left: 24px; top: 52px; width: 34%; height: 1px; background: var(--ink); }
.mail-line-long { top: 34px; width: 45%; }
.mail-fold { position: absolute; inset: 42% -15% -54%; border: 1px solid var(--ink); background: var(--surface); transform: rotate(45deg); }
.note-copy { max-width: 320px; margin-left: auto; padding-top: 18px; border-top: 1px solid var(--ink); }
.note-copy span { font-size: 12px; font-weight: 900; }
.note-copy p { margin: 8px 0 0; color: var(--muted); font-size: 13px; line-height: 1.65; }
@media (max-width: 820px) {
    .verify-grid { grid-template-columns: 1fr; gap: 56px; }
    .verify-content { max-width: 680px; }
    .verify-note { display: grid; grid-template-columns: minmax(180px, 280px) 1fr; align-items: end; gap: 28px; }
    .mail-illustration, .note-copy { width: 100%; margin: 0; }
}
@media (max-width: 560px) {
    .verify-main { align-items: flex-start; padding: 42px 16px 80px; }
    .verify-grid { gap: 48px; padding-top: 48px; }
    .verify-content h1 { font-size: clamp(48px, 15vw, 66px); }
    .verify-description { font-size: 16px; }
    .verify-actions { align-items: stretch; flex-direction: column; gap: 18px; }
    .primary-action { width: 100%; }
    .logout-link { align-self: center; }
    .verify-note { grid-template-columns: 1fr; gap: 22px; }
    .mail-illustration { width: min(100%, 320px); }
    .note-copy { max-width: none; }
}
@media (prefers-reduced-motion: reduce) {
    .verify-page *, .verify-page *::before, .verify-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
