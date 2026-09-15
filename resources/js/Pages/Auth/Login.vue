<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Masuk | Avenir Research" />

    <div class="avenir-v2 login-page">
        <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>
        <Navbar :user="user" @auth-request="openAuth" />

        <section class="login-briefing" aria-label="Avenir Research">
            <div class="login-shell login-briefing-inner">
                <strong>AVENIR RESEARCH DESK</strong>
                <span>Riset independen, konteks pasar, dan analisis yang dapat ditelusuri.</span>
                <Link href="/tentang">Tentang kami</Link>
            </div>
        </section>

        <main id="auth-main" tabindex="-1" class="login-shell login-main">
            <section class="login-intro" aria-labelledby="login-title">
                <p class="login-eyebrow">AKSES PEMBACA</p>
                <h1 id="login-title">Baca pasar dengan konteks yang lebih utuh.</h1>
                <p>Masuk untuk membuka artikel, research desk, dan workspace Avenir Research.</p>
                <div class="login-notes">
                    <div><strong>Research Desk</strong><span>Riset ekuitas dan target harga yang tersusun.</span></div>
                    <div><strong>Desk Brief</strong><span>Ringkasan regime, arus dana, dan risiko pasar.</span></div>
                    <div><strong>Workspace</strong><span>Satu ruang untuk mengikuti emiten pilihan Anda.</span></div>
                </div>
            </section>

            <section class="login-panel" aria-labelledby="form-title">
                <div class="login-panel-heading">
                    <p class="login-eyebrow">SELAMAT DATANG KEMBALI</p>
                    <h2 id="form-title">Masuk ke akun Anda.</h2>
                </div>

                <div v-if="status" class="login-status">{{ status }}</div>

                <form @submit.prevent="submit" class="login-form">
                    <div class="login-field">
                        <InputLabel for="email" value="Email" />
                        <TextInput id="email" type="email" v-model="form.email" required autofocus autocomplete="username" placeholder="nama@email.com" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="login-field">
                        <div class="login-field-heading">
                            <InputLabel for="password" value="Kata sandi" />
                            <Link v-if="canResetPassword" :href="route('password.request')">Lupa kata sandi?</Link>
                        </div>
                        <TextInput id="password" type="password" v-model="form.password" required autocomplete="current-password" placeholder="Masukkan kata sandi" />
                        <InputError :message="form.errors.password" />
                    </div>

                    <label class="remember-field">
                        <Checkbox name="remember" v-model:checked="form.remember" />
                        <span>Ingat saya di perangkat ini</span>
                    </label>

                    <PrimaryButton class="login-submit" :class="{ 'is-processing': form.processing }" :disabled="form.processing">
                        {{ form.processing ? 'MEMPROSES' : 'MASUK' }}
                    </PrimaryButton>

                    <div class="login-divider"><span>atau lanjutkan dengan</span></div>

                    <a href="/auth/google" class="google-button">
                        <svg class="google-mark" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                        <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                        <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                        <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                        </svg>
                        Lanjutkan dengan Google
                    </a>

                    <p class="login-register">Belum punya akun? <Link :href="route('register')">Daftar gratis</Link></p>
                </form>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: #fff; }
:global(body) { margin: 0; background: #fff; }
.login-page { --emerald: #008f5a; --ink: #111713; --paper: #fff; min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 16px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
.login-page *, .login-page *::before, .login-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.login-page a, .login-page button { color: inherit; }
.login-page a:focus-visible, .login-page button:focus-visible, .login-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.login-shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.login-briefing { background: var(--ink); color: var(--paper); }
.login-briefing-inner { min-height: 46px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.login-briefing strong, .login-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.login-briefing a { color: var(--emerald); font-weight: 800; text-decoration: none; }
.login-briefing a:hover, .login-field-heading a:hover, .login-register a:hover { text-decoration: underline; text-underline-offset: 4px; }
.login-main { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(390px, .9fr); gap: clamp(60px, 10vw, 160px); padding-block: clamp(72px, 10vw, 136px); }
.login-intro { padding-top: 12px; }
.login-eyebrow { margin: 0 0 22px; }
.login-intro h1 { max-width: 11ch; margin: 0; font-size: clamp(44px, 6vw, 82px); font-weight: 900; letter-spacing: -.06em; line-height: .94; text-wrap: balance; }
.login-intro > p:not(.login-eyebrow) { max-width: 42ch; margin: 30px 0 52px; font-size: 18px; line-height: 1.6; }
.login-notes { max-width: 580px; border-top: 1px solid var(--ink); }
.login-notes div { display: grid; grid-template-columns: minmax(130px, .6fr) 1fr; gap: 20px; padding: 16px 0; border-bottom: 1px solid var(--ink); }
.login-notes strong { font-size: 14px; font-weight: 900; }
.login-notes span { color: #657068; font-size: 14px; }
.login-panel { align-self: start; padding: clamp(28px, 4vw, 48px); border: 1px solid var(--ink); }
.login-panel-heading { padding-bottom: 24px; border-bottom: 4px solid var(--ink); }
.login-panel-heading .login-eyebrow { margin-bottom: 14px; }
.login-panel-heading h2 { margin: 0; font-size: clamp(30px, 3vw, 44px); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.login-status { margin-top: 22px; padding: 12px 14px; border: 1px solid var(--emerald); background: #f0f8f4; color: var(--ink); font-size: 13px; }
.login-form { display: grid; gap: 22px; padding-top: 28px; }
.login-field { display: grid; gap: 8px; }
.login-field-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; }
.login-field-heading a { color: var(--emerald); font-size: 12px; font-weight: 800; text-decoration: none; }
.login-page :deep(label) { margin: 0; color: #657068; font-size: 11px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.login-page :deep(input[type='email']), .login-page :deep(input[type='password']) { min-height: 48px; margin: 0; border: 1px solid var(--ink); border-radius: 0; background: var(--paper); color: var(--ink); box-shadow: none; font-size: 14px; }
.login-page :deep(input::placeholder) { color: #657068; opacity: .8; }
.login-page :deep(.text-red-600) { color: #b42318; font-size: 12px; }
.remember-field { display: flex; align-items: center; gap: 10px; color: #657068; font-size: 13px; cursor: pointer; }
.login-page :deep(input[type='checkbox']) { width: 17px; height: 17px; margin: 0; border: 1px solid var(--ink); accent-color: var(--emerald); }
.login-page :deep(.login-submit) { width: 100%; min-height: 50px; margin: 0; border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper); font: inherit; font-size: 12px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.login-page :deep(.login-submit:hover) { border-color: var(--ink); background: var(--ink); }
.login-page :deep(.login-submit:active) { transform: translateY(1px); }
.login-page :deep(.login-submit.is-processing) { opacity: .65; cursor: wait; }
.login-divider { display: flex; align-items: center; gap: 14px; color: #657068; font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.login-divider::before, .login-divider::after { content: ''; flex: 1; height: 1px; background: var(--ink); }
.google-button { min-height: 48px; display: flex; align-items: center; justify-content: center; gap: 10px; border: 1px solid var(--ink); background: var(--paper); font-size: 13px; font-weight: 800; text-decoration: none; transition: background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.google-button:hover { background: var(--ink); color: var(--paper); }
.google-button:active { transform: translateY(1px); }
.google-mark { width: 17px; height: 17px; }
.login-register { margin: 0; color: #657068; font-size: 13px; text-align: center; }
.login-register a { color: var(--emerald); font-weight: 900; text-decoration: none; }
@media (max-width: 900px) { .login-shell { width: min(100% - 32px, 1440px); }.login-main { grid-template-columns: 1fr; gap: 56px; padding-block: 68px 84px; }.login-intro h1 { max-width: 14ch; }.login-panel { max-width: 680px; width: 100%; } }
@media (max-width: 560px) { .login-shell { width: min(100% - 24px, 1440px); }.login-briefing-inner { grid-template-columns: 1fr; gap: 6px; padding-block: 10px; }.login-main { padding-block: 56px 68px; }.login-intro h1 { font-size: clamp(42px, 13vw, 60px); }.login-intro > p:not(.login-eyebrow) { font-size: 16px; margin-bottom: 38px; }.login-notes div { grid-template-columns: 1fr; gap: 4px; }.login-panel { padding: 24px 20px; } }
@media (prefers-reduced-motion: reduce) { .login-page *, .login-page *::before, .login-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
</style>
