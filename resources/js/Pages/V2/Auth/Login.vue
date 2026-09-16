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
import { useToast } from '@/Composables/useToast';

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

const { success, error } = useToast();

const submit = () => {
    form.post(route('login'), {
        onSuccess: () => {
            success({
                title: 'Masuk Berhasil',
                message: 'Selamat datang kembali di Avenir Research.',
            });
        },
        onError: () => {
            error({
                title: 'Gagal Masuk',
                message: 'Periksa kembali email dan kata sandi Anda.',
            });
            form.reset('password');
        },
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

        <main id="auth-main" tabindex="-1" class="login-main">
            <section class="login-shell login-grid">
                <!-- Sisi Kiri: Intro & Nilai Akses -->
                <div class="login-intro">
                    <p class="login-eyebrow">AKSES PEMBACA</p>
                    <h1 id="login-title">Baca pasar dengan konteks yang lebih utuh.</h1>
                    <p class="login-subtitle">
                        Masuk untuk membuka artikel premium, riset ekuitas terstruktur, dan workstation Avenir Research.
                    </p>
                    <div class="login-notes" aria-label="Fitur Avenir">
                        <div class="login-note-item">
                            <span class="note-num">01</span>
                            <div>
                                <strong>Research Desk</strong>
                                <p>Riset ekuitas, konsensus, dan target harga yang tersusun rapi.</p>
                            </div>
                        </div>
                        <div class="login-note-item">
                            <span class="note-num">02</span>
                            <div>
                                <strong>Desk Brief</strong>
                                <p>Ringkasan regime, aliran likuiditas, dan risiko pasar mingguan.</p>
                            </div>
                        </div>
                        <div class="login-note-item">
                            <span class="note-num">03</span>
                            <div>
                                <strong>Workspace & Watchlist</strong>
                                <p>Satu ruang terintegrasi untuk memantau emiten pilihan Anda.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sisi Kanan: Form Compact -->
                <div class="login-panel" aria-labelledby="form-title">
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
                            {{ form.processing ? 'MEMPROSES...' : 'MASUK' }}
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
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: #fff; }
:global(body) { margin: 0; background: #fff; }
.login-page { --emerald: #008f5a; --ink: #111713; --paper: #fff; --muted: #667069; min-height: 100dvh; display: flex; flex-direction: column; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 15px; line-height: 1.5; -webkit-font-smoothing: antialiased; }
.login-page *, .login-page *::before, .login-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.login-page a, .login-page button { color: inherit; }
.login-page a:focus-visible, .login-page button:focus-visible, .login-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }

.login-shell { width: min(100% - 40px, 1120px); margin-inline: auto; }
.login-briefing { background: var(--ink); color: var(--paper); border-bottom: 1px solid rgba(255,255,255,0.08); }
.login-briefing-inner { min-height: 42px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 16px; font-size: 11.5px; }
.login-briefing strong, .login-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; }
.login-briefing a { color: var(--emerald); font-weight: 800; text-decoration: none; }
.login-briefing a:hover, .login-field-heading a:hover, .login-register a:hover { text-decoration: underline; text-underline-offset: 4px; }

.login-main { flex: 1; display: flex; align-items: center; padding: clamp(40px, 5vw, 68px) 0 clamp(54px, 7vw, 84px); }
.login-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(320px, 420px); gap: clamp(36px, 5vw, 76px); align-items: start; }

.login-intro { padding-top: 6px; }
.login-eyebrow { margin: 0 0 16px; }
.login-intro h1 { max-width: 13ch; margin: 0 0 16px; font-size: clamp(34px, 4.2vw, 56px); font-weight: 900; letter-spacing: -.05em; line-height: 1.02; text-wrap: balance; }
.login-subtitle { max-width: 44ch; margin: 0 0 36px; color: var(--muted); font-size: 15.5px; line-height: 1.6; text-wrap: pretty; }

.login-notes { border-top: 1px solid var(--ink); max-width: 480px; }
.login-note-item { display: grid; grid-template-columns: 28px 1fr; gap: 16px; padding: 14px 0; border-bottom: 1px solid rgba(17, 23, 19, 0.16); }
.note-num { color: var(--emerald); font-family: monospace; font-size: 11px; font-weight: 900; margin-top: 2px; }
.login-note-item strong { display: block; font-size: 13.5px; font-weight: 850; color: var(--ink); margin-bottom: 2px; }
.login-note-item p { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--muted); }

.login-panel { border: 1px solid var(--ink); background: var(--paper); padding: clamp(24px, 3.2vw, 36px) clamp(20px, 2.8vw, 32px); box-shadow: 4px 4px 0px rgba(17, 23, 19, 0.06); }
.login-panel-heading { padding-bottom: 18px; border-bottom: 3px solid var(--ink); }
.login-panel-heading .login-eyebrow { margin-bottom: 10px; }
.login-panel-heading h2 { margin: 0; font-size: clamp(24px, 2.4vw, 32px); font-weight: 900; letter-spacing: -.04em; line-height: 1.05; }
.login-status { margin-top: 16px; padding: 10px 14px; border: 1px solid var(--emerald); background: #f0fdf4; color: #166534; font-size: 12.5px; }

.login-form { display: grid; gap: 16px; padding-top: 22px; }
.login-field { display: grid; gap: 6px; }
.login-field-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; }
.login-field-heading a { color: var(--emerald); font-size: 11.5px; font-weight: 800; text-decoration: none; }
.login-page :deep(label) { margin: 0; color: #4b5563; font-size: 10.5px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.login-page :deep(input[type='email']), .login-page :deep(input[type='password']) { min-height: 44px; margin: 0; padding: 10px 14px; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); box-shadow: none; font-size: 13.5px; }
.login-page :deep(input::placeholder) { color: #88948b; opacity: .8; }
.login-page :deep(.text-red-600) { color: #dc2626; font-size: 11.5px; font-weight: 600; }

.remember-field { display: flex; align-items: center; gap: 10px; color: #4b5563; font-size: 12.5px; cursor: pointer; user-select: none; }
.login-page :deep(input[type='checkbox']) { width: 16px; height: 16px; margin: 0; border: 1px solid var(--ink); accent-color: var(--emerald); }

.login-submit { width: 100%; min-height: 46px; margin-top: 4px; border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper) !important; font: inherit; font-size: 11.5px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.login-submit:hover { border-color: var(--ink); background: var(--ink); }
.login-submit:active { transform: translateY(1px); }
.login-submit.is-processing { opacity: .7; cursor: wait; }

.login-divider { display: flex; align-items: center; gap: 12px; color: #718076; font-size: 9.5px; font-weight: 850; letter-spacing: .08em; text-transform: uppercase; margin-block: 2px; }
.login-divider::before, .login-divider::after { content: ''; flex: 1; height: 1px; background: rgba(17, 23, 19, 0.2); }

.google-button { min-height: 44px; display: flex; align-items: center; justify-content: center; gap: 10px; border: 1px solid var(--ink); background: var(--paper); font-size: 12.5px; font-weight: 800; text-decoration: none; transition: background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.google-button:hover { background: var(--ink); color: var(--paper); }
.google-button:active { transform: translateY(1px); }
.google-mark { width: 16px; height: 16px; }

.login-register { margin: 6px 0 0; color: #667069; font-size: 12.5px; text-align: center; }
.login-register a { color: var(--emerald); font-weight: 900; text-decoration: none; }

@media (max-width: 900px) {
    .login-grid { grid-template-columns: 1fr; gap: 42px; }
    .login-intro h1 { max-width: 14ch; font-size: clamp(32px, 7vw, 44px); }
    .login-subtitle { margin-bottom: 24px; }
    .login-panel { max-width: 520px; width: 100%; margin-inline: auto; }
}

@media (max-width: 560px) {
    .login-shell { width: min(100% - 28px, 1120px); }
    .login-briefing-inner { grid-template-columns: 1fr; gap: 4px; padding-block: 8px; text-align: center; }
    .login-main { padding-block: 36px 56px; }
    .login-intro h1 { font-size: 30px; }
    .login-subtitle { font-size: 14px; }
    .login-panel { padding: 22px 18px; }
}

@media (prefers-reduced-motion: reduce) {
    .login-page *, .login-page *::before, .login-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
