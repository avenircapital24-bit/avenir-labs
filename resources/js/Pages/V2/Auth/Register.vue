<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Daftar | Avenir Research" />

    <div class="avenir-v2 register-page">
        <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>
        <Navbar :user="user" @auth-request="openAuth" />

        <section class="register-briefing" aria-label="Avenir Research">
            <div class="register-shell register-briefing-inner">
                <strong>AVENIR RESEARCH DESK</strong>
                <span>Mulai membaca pasar dengan sumber, konteks, dan analisis yang lebih terstruktur.</span>
                <Link href="/tentang">Tentang kami</Link>
            </div>
        </section>

        <main id="auth-main" tabindex="-1" class="register-shell register-main">
            <section class="register-intro" aria-labelledby="register-title">
                <p class="register-eyebrow">AKSES PEMBACA</p>
                <h1 id="register-title">Bangun kebiasaan membaca pasar yang lebih baik.</h1>
                <p>Buat akun gratis untuk mengikuti artikel, menyimpan konteks riset, dan melihat ruang kerja Avenir Research.</p>
                <div class="register-notes">
                    <div><strong>Akun gratis</strong><span>Akses ke berita, artikel, dan pembaruan pasar.</span></div>
                    <div><strong>Riset terstruktur</strong><span>Temukan laporan emiten berdasarkan tema dan sektor.</span></div>
                    <div><strong>Siap berkembang</strong><span>Gunakan satu akun saat Anda membutuhkan akses premium.</span></div>
                </div>
            </section>

            <section class="register-panel" aria-labelledby="form-title">
                <div class="register-panel-heading">
                    <p class="register-eyebrow">MULAI DI SINI</p>
                    <h2 id="form-title">Buat akun Avenir.</h2>
                </div>

                <form @submit.prevent="submit" class="register-form">
                    <div class="register-field">
                        <InputLabel for="name" value="Nama lengkap" />
                        <TextInput id="name" type="text" v-model="form.name" required autofocus autocomplete="name" placeholder="Nama Anda" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="register-field">
                        <InputLabel for="email" value="Email" />
                        <TextInput id="email" type="email" v-model="form.email" required autocomplete="username" placeholder="nama@email.com" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="register-field">
                        <InputLabel for="password" value="Kata sandi" />
                        <TextInput id="password" type="password" v-model="form.password" required autocomplete="new-password" placeholder="Buat kata sandi" />
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="register-field">
                        <InputLabel for="password_confirmation" value="Konfirmasi kata sandi" />
                        <TextInput id="password_confirmation" type="password" v-model="form.password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" />
                        <InputError :message="form.errors.password_confirmation" />
                    </div>

                    <PrimaryButton class="register-submit" :class="{ 'is-processing': form.processing }" :disabled="form.processing">
                        {{ form.processing ? 'MEMPROSES' : 'BUAT AKUN' }}
                    </PrimaryButton>

                    <div class="register-divider"><span>atau daftar dengan</span></div>

                    <a href="/auth/google" class="google-button">
                        <svg class="google-mark" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                        <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                        <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                        <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                        </svg>
                        Lanjutkan dengan Google
                    </a>

                    <p class="register-login">Sudah punya akun? <Link :href="route('login')">Masuk di sini</Link></p>
                </form>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: #fff; }
:global(body) { margin: 0; background: #fff; }
.register-page { --emerald: #008f5a; --ink: #111713; --paper: #fff; min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 16px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
.register-page *, .register-page *::before, .register-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.register-page a, .register-page button { color: inherit; }
.register-page a:focus-visible, .register-page button:focus-visible, .register-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.register-shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.register-briefing { background: var(--ink); color: var(--paper); }
.register-briefing-inner { min-height: 46px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.register-briefing strong, .register-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.register-briefing a { color: var(--emerald); font-weight: 800; text-decoration: none; }
.register-briefing a:hover, .register-login a:hover { text-decoration: underline; text-underline-offset: 4px; }
.register-main { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(390px, .9fr); gap: clamp(60px, 10vw, 160px); padding-block: clamp(72px, 10vw, 136px); }
.register-intro { padding-top: 12px; }
.register-eyebrow { margin: 0 0 22px; }
.register-intro h1 { max-width: 11ch; margin: 0; font-size: clamp(44px, 6vw, 82px); font-weight: 900; letter-spacing: -.06em; line-height: .94; text-wrap: balance; }
.register-intro > p:not(.register-eyebrow) { max-width: 42ch; margin: 30px 0 52px; font-size: 18px; line-height: 1.6; }
.register-notes { max-width: 580px; border-top: 1px solid var(--ink); }
.register-notes div { display: grid; grid-template-columns: minmax(130px, .6fr) 1fr; gap: 20px; padding: 16px 0; border-bottom: 1px solid var(--ink); }
.register-notes strong { font-size: 14px; font-weight: 900; }
.register-notes span { color: #657068; font-size: 14px; }
.register-panel { align-self: start; padding: clamp(28px, 4vw, 48px); border: 1px solid var(--ink); }
.register-panel-heading { padding-bottom: 24px; border-bottom: 4px solid var(--ink); }
.register-panel-heading .register-eyebrow { margin-bottom: 14px; }
.register-panel-heading h2 { margin: 0; font-size: clamp(30px, 3vw, 44px); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.register-form { display: grid; gap: 20px; padding-top: 28px; }
.register-field { display: grid; gap: 8px; }
.register-page :deep(label) { margin: 0; color: #657068; font-size: 11px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.register-page :deep(input[type='text']), .register-page :deep(input[type='email']), .register-page :deep(input[type='password']) { min-height: 48px; margin: 0; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); box-shadow: none; font-size: 14px; }
.register-page :deep(input::placeholder) { color: #657068; opacity: .8; }
.register-page :deep(.text-red-600) { color: #b42318; font-size: 12px; }
.register-page :deep(.register-submit) { width: 100%; min-height: 50px; margin-top: 2px; border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper); font: inherit; font-size: 12px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.register-page :deep(.register-submit:hover) { border-color: var(--ink); background: var(--ink); }
.register-page :deep(.register-submit:active) { transform: translateY(1px); }
.register-page :deep(.register-submit.is-processing) { opacity: .65; cursor: wait; }
.register-divider { display: flex; align-items: center; gap: 14px; color: #657068; font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.register-divider::before, .register-divider::after { content: ''; flex: 1; height: 1px; background: var(--ink); }
.google-button { min-height: 48px; display: flex; align-items: center; justify-content: center; gap: 10px; border: 1px solid var(--ink); background: var(--paper); font-size: 13px; font-weight: 800; text-decoration: none; transition: background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.google-button:hover { background: var(--ink); color: var(--paper); }
.google-button:active { transform: translateY(1px); }
.google-mark { width: 17px; height: 17px; }
.register-login { margin: 0; color: #657068; font-size: 13px; text-align: center; }
.register-login a { color: var(--emerald); font-weight: 900; text-decoration: none; }
@media (max-width: 900px) { .register-shell { width: min(100% - 32px, 1440px); }.register-main { grid-template-columns: 1fr; gap: 56px; padding-block: 68px 84px; }.register-intro h1 { max-width: 14ch; }.register-panel { max-width: 680px; width: 100%; } }
@media (max-width: 560px) { .register-shell { width: min(100% - 24px, 1440px); }.register-briefing-inner { grid-template-columns: 1fr; gap: 6px; padding-block: 10px; }.register-main { padding-block: 56px 68px; }.register-intro h1 { font-size: clamp(42px, 13vw, 60px); }.register-intro > p:not(.register-eyebrow) { font-size: 16px; margin-bottom: 38px; }.register-notes div { grid-template-columns: 1fr; gap: 4px; }.register-panel { padding: 24px 20px; } }
@media (prefers-reduced-motion: reduce) { .register-page *, .register-page *::before, .register-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
</style>
