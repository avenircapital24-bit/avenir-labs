<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useToast } from '@/Composables/useToast';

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

const hasMinLength = computed(() => form.password.length >= 8);
const isPasswordMatched = computed(() => form.password && form.password_confirmation && form.password === form.password_confirmation);

const { success, error, warning } = useToast();

const submit = () => {
    if (form.password.length < 8) {
        warning({
            title: 'Kata Sandi Kurang Panjang',
            message: 'Kata sandi minimal harus 8 karakter.',
        });
        return;
    }

    if (form.password !== form.password_confirmation) {
        warning({
            title: 'Konfirmasi Sandi Tidak Cocok',
            message: 'Pastikan pengulangan kata sandi sama persis.',
        });
        return;
    }

    form.post(route('register'), {
        onSuccess: () => {
            success({
                title: 'Pendaftaran Berhasil',
                message: 'Selamat datang! Akun Avenir Anda berhasil dibuat.',
            });
        },
        onError: () => {
            error({
                title: 'Gagal Mendaftar',
                message: 'Periksa kembali data pendaftaran Anda.',
            });
            form.reset('password', 'password_confirmation');
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Daftar Akun | Avenir Research" />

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

        <main id="auth-main" tabindex="-1" class="register-main">
            <section class="register-shell register-grid">
                <!-- Sisi Kiri: Intro & Nilai Tambah -->
                <div class="register-intro">
                    <p class="register-eyebrow">AKSES PEMBACA</p>
                    <h1 id="register-title">Bangun kebiasaan membaca pasar yang lebih utuh.</h1>
                    <p class="register-subtitle">
                        Buat akun gratis untuk mengikuti artikel, menyimpan konteks riset, dan mengakses workstation data Avenir.
                    </p>

                    <div class="register-notes" aria-label="Keuntungan akun">
                        <div class="register-note-item">
                            <span class="note-num">01</span>
                            <div>
                                <strong>Akun Pembaca Terverifikasi</strong>
                                <p>Akses ke berita pasar, ringkasan emiten, dan rilis artikel reguler.</p>
                            </div>
                        </div>
                        <div class="register-note-item">
                            <span class="note-num">02</span>
                            <div>
                                <strong>Riset Terstruktur & Objektif</strong>
                                <p>Telusuri tesis investasi, konsensus, dan valuasi fundamental bebas noise.</p>
                            </div>
                        </div>
                        <div class="register-note-item">
                            <span class="note-num">03</span>
                            <div>
                                <strong>Trial 7 Hari Fleksibel</strong>
                                <p>Aktifkan akses premium kapan saja saat Anda siap menguji seluruh fiturnya.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sisi Kanan: Form Compact -->
                <div class="register-panel" aria-labelledby="form-title">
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
                            <TextInput id="password" type="password" v-model="form.password" required autocomplete="new-password" placeholder="Minimal 8 karakter" />
                            <div v-if="form.password" class="password-hints">
                                <span :class="hasMinLength ? 'hint-valid' : 'hint-invalid'">
                                    {{ hasMinLength ? '✓ Minimal 8 karakter' : '• Minimal 8 karakter' }}
                                </span>
                            </div>
                            <InputError :message="form.errors.password" />
                        </div>

                        <div class="register-field">
                            <InputLabel for="password_confirmation" value="Konfirmasi kata sandi" />
                            <TextInput id="password_confirmation" type="password" v-model="form.password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" />
                            <div v-if="form.password_confirmation" class="password-hints">
                                <span :class="isPasswordMatched ? 'hint-valid' : 'hint-invalid'">
                                    {{ isPasswordMatched ? '✓ Kata sandi cocok' : '• Kata sandi belum cocok' }}
                                </span>
                            </div>
                            <InputError :message="form.errors.password_confirmation" />
                        </div>

                        <PrimaryButton class="register-submit" :class="{ 'is-processing': form.processing }" :disabled="form.processing">
                            {{ form.processing ? 'MEMPROSES...' : 'DAFTAR SEKARANG' }}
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
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: #fff; }
:global(body) { margin: 0; background: #fff; }
.register-page { --emerald: #008f5a; --ink: #111713; --paper: #fff; --muted: #667069; min-height: 100dvh; display: flex; flex-direction: column; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 15px; line-height: 1.5; -webkit-font-smoothing: antialiased; }
.register-page *, .register-page *::before, .register-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.register-page a, .register-page button { color: inherit; }
.register-page a:focus-visible, .register-page button:focus-visible, .register-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }

.register-shell { width: min(100% - 40px, 1120px); margin-inline: auto; }
.register-briefing { background: var(--ink); color: var(--paper); border-bottom: 1px solid rgba(255,255,255,0.08); }
.register-briefing-inner { min-height: 42px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 16px; font-size: 11.5px; }
.register-briefing strong, .register-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; }
.register-briefing a { color: var(--emerald); font-weight: 800; text-decoration: none; }
.register-briefing a:hover, .register-login a:hover { text-decoration: underline; text-underline-offset: 4px; }

.register-main { flex: 1; display: flex; align-items: center; padding: clamp(40px, 5vw, 68px) 0 clamp(54px, 7vw, 84px); }
.register-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(320px, 420px); gap: clamp(36px, 5vw, 76px); align-items: start; }

.register-intro { padding-top: 6px; }
.register-eyebrow { margin: 0 0 16px; }
.register-intro h1 { max-width: 13ch; margin: 0 0 16px; font-size: clamp(34px, 4.2vw, 56px); font-weight: 900; letter-spacing: -.05em; line-height: 1.02; text-wrap: balance; }
.register-subtitle { max-width: 44ch; margin: 0 0 36px; color: var(--muted); font-size: 15.5px; line-height: 1.6; text-wrap: pretty; }

.register-notes { border-top: 1px solid var(--ink); max-width: 480px; }
.register-note-item { display: grid; grid-template-columns: 28px 1fr; gap: 16px; padding: 14px 0; border-bottom: 1px solid rgba(17, 23, 19, 0.16); }
.note-num { color: var(--emerald); font-family: monospace; font-size: 11px; font-weight: 900; margin-top: 2px; }
.register-note-item strong { display: block; font-size: 13.5px; font-weight: 850; color: var(--ink); margin-bottom: 2px; }
.register-note-item p { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--muted); }

.register-panel { border: 1px solid var(--ink); background: var(--paper); padding: clamp(24px, 3.2vw, 36px) clamp(20px, 2.8vw, 32px); box-shadow: 4px 4px 0px rgba(17, 23, 19, 0.06); }
.register-panel-heading { padding-bottom: 18px; border-bottom: 3px solid var(--ink); }
.register-panel-heading .register-eyebrow { margin-bottom: 10px; }
.register-panel-heading h2 { margin: 0; font-size: clamp(24px, 2.4vw, 32px); font-weight: 900; letter-spacing: -.04em; line-height: 1.05; }

.register-form { display: grid; gap: 16px; padding-top: 22px; }
.register-field { display: grid; gap: 6px; }
.register-page :deep(label) { margin: 0; color: #4b5563; font-size: 10.5px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.register-page :deep(input[type='text']), .register-page :deep(input[type='email']), .register-page :deep(input[type='password']) { min-height: 44px; margin: 0; padding: 10px 14px; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); box-shadow: none; font-size: 13.5px; }
.register-page :deep(input::placeholder) { color: #88948b; opacity: .8; }
.register-page :deep(.text-red-600) { color: #dc2626; font-size: 11.5px; font-weight: 600; }

.password-hints { display: flex; gap: 12px; margin-top: 2px; font-size: 11px; }
.hint-valid { color: #16a34a; font-weight: 700; }
.hint-invalid { color: #9ca3af; font-weight: 500; }

.register-submit { width: 100%; min-height: 46px; margin-top: 4px; border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper) !important; font: inherit; font-size: 11.5px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.register-submit:hover { border-color: var(--ink); background: var(--ink); }
.register-submit:active { transform: translateY(1px); }
.register-submit.is-processing { opacity: .7; cursor: wait; }

.register-divider { display: flex; align-items: center; gap: 12px; color: #718076; font-size: 9.5px; font-weight: 850; letter-spacing: .08em; text-transform: uppercase; margin-block: 2px; }
.register-divider::before, .register-divider::after { content: ''; flex: 1; height: 1px; background: rgba(17, 23, 19, 0.2); }

.google-button { min-height: 44px; display: flex; align-items: center; justify-content: center; gap: 10px; border: 1px solid var(--ink); background: var(--paper); font-size: 12.5px; font-weight: 800; text-decoration: none; transition: background-color 160ms ease, color 160ms ease, transform 160ms ease; }
.google-button:hover { background: var(--ink); color: var(--paper); }
.google-button:active { transform: translateY(1px); }
.google-mark { width: 16px; height: 16px; }

.register-login { margin: 6px 0 0; color: #667069; font-size: 12.5px; text-align: center; }
.register-login a { color: var(--emerald); font-weight: 900; text-decoration: none; }

@media (max-width: 900px) {
    .register-grid { grid-template-columns: 1fr; gap: 42px; }
    .register-intro h1 { max-width: 14ch; font-size: clamp(32px, 7vw, 44px); }
    .register-subtitle { margin-bottom: 24px; }
    .register-panel { max-width: 520px; width: 100%; margin-inline: auto; }
}

@media (max-width: 560px) {
    .register-shell { width: min(100% - 28px, 1120px); }
    .register-briefing-inner { grid-template-columns: 1fr; gap: 4px; padding-block: 8px; text-align: center; }
    .register-main { padding-block: 36px 56px; }
    .register-intro h1 { font-size: 30px; }
    .register-subtitle { font-size: 14px; }
    .register-panel { padding: 22px 18px; }
}

@media (prefers-reduced-motion: reduce) {
    .register-page *, .register-page *::before, .register-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
