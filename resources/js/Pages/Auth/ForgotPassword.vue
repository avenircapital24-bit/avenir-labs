<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <Head title="Atur ulang kata sandi | Avenir Research" />

    <div class="avenir-v2 forgot-page">
        <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>
        <Navbar :user="user" @auth-request="openAuth" />

        <section class="forgot-briefing" aria-label="Avenir Research">
            <div class="forgot-shell forgot-briefing-inner">
                <strong>AVENIR RESEARCH DESK</strong>
                <span>Riset independen, konteks pasar, dan analisis yang dapat ditelusuri.</span>
                <Link href="/tentang">Tentang kami</Link>
            </div>
        </section>

        <main id="auth-main" tabindex="-1" class="forgot-shell forgot-main">
            <section class="forgot-intro" aria-labelledby="forgot-title">
                <p class="forgot-eyebrow">PEMULIHAN AKUN</p>
                <h1>Kembali ke ruang kerja Anda.</h1>
                <p>Kami akan mengirimkan tautan untuk membuat kata sandi baru dan melanjutkan pembacaan Anda.</p>
                <div class="forgot-notes">
                    <div><strong>Masukkan email</strong><span>Gunakan alamat yang terhubung dengan akun Avenir.</span></div>
                    <div><strong>Buka tautan</strong><span>Periksa inbox dan folder spam Anda.</span></div>
                    <div><strong>Buat kata sandi</strong><span>Pilih kata sandi baru untuk mengamankan akun.</span></div>
                </div>
            </section>

            <section class="forgot-panel" aria-labelledby="forgot-title">
                <div class="forgot-panel-heading">
                    <p class="forgot-eyebrow">AKSES PEMBACA</p>
                    <h2 id="forgot-title">Atur ulang kata sandi.</h2>
                    <p>Masukkan email Anda, lalu kami kirimkan tautan pemulihan.</p>
                </div>

                <div v-if="status" class="forgot-status">{{ status }}</div>

                <form @submit.prevent="submit" class="forgot-form">
                    <div class="forgot-field">
                        <InputLabel for="email" value="Email" />
                        <TextInput id="email" type="email" v-model="form.email" required autofocus autocomplete="username" placeholder="nama@email.com" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <PrimaryButton class="forgot-submit" :class="{ 'is-processing': form.processing }" :disabled="form.processing">
                        {{ form.processing ? 'MENGIRIM' : 'KIRIM TAUTAN RESET' }}
                    </PrimaryButton>
                </form>

                <p class="forgot-register">
                    Ingat kata sandi? <Link :href="route('login')">Kembali ke login</Link>
                </p>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; background: #fff; }
:global(body) { margin: 0; background: #fff; }
.forgot-page { --emerald: #008f5a; --ink: #111713; --paper: #fff; min-height: 100dvh; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 16px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
.forgot-page *, .forgot-page *::before, .forgot-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.forgot-page a, .forgot-page button { color: inherit; }
.forgot-page a:focus-visible, .forgot-page button:focus-visible, .forgot-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.forgot-shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.forgot-briefing { background: var(--ink); color: var(--paper); }
.forgot-briefing-inner { min-height: 46px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.forgot-briefing strong, .forgot-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.forgot-briefing a { color: var(--emerald); font-weight: 800; text-decoration: none; }
.forgot-briefing a:hover, .forgot-register a:hover { text-decoration: underline; text-underline-offset: 4px; }
.forgot-main { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(390px, .9fr); gap: clamp(60px, 10vw, 160px); padding-block: clamp(72px, 10vw, 136px); }
.forgot-intro { padding-top: 12px; }
.forgot-eyebrow { margin: 0 0 22px; }
.forgot-intro h1 { max-width: 11ch; margin: 0; font-size: clamp(44px, 6vw, 82px); font-weight: 900; letter-spacing: -.06em; line-height: .94; text-wrap: balance; }
.forgot-intro > p:not(.forgot-eyebrow) { max-width: 42ch; margin: 30px 0 52px; font-size: 18px; line-height: 1.6; }
.forgot-notes { max-width: 580px; border-top: 1px solid var(--ink); }
.forgot-notes div { display: grid; grid-template-columns: minmax(130px, .6fr) 1fr; gap: 20px; padding: 16px 0; border-bottom: 1px solid var(--ink); }
.forgot-notes strong { font-size: 14px; font-weight: 900; }
.forgot-notes span { color: #657068; font-size: 14px; }
.forgot-panel { align-self: start; padding: clamp(28px, 4vw, 48px); border: 1px solid var(--ink); }
.forgot-panel-heading { padding-bottom: 24px; border-bottom: 4px solid var(--ink); }
.forgot-panel-heading .forgot-eyebrow { margin-bottom: 14px; }
.forgot-panel-heading h2 { margin: 0; font-size: clamp(30px, 3vw, 44px); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.forgot-panel-heading > p:last-child { margin: 16px 0 0; color: #657068; font-size: 14px; }
.forgot-status { margin-top: 22px; padding: 12px 14px; border: 1px solid var(--emerald); background: #f0f8f4; color: var(--ink); font-size: 13px; }
.forgot-form { display: grid; gap: 22px; padding-top: 28px; }
.forgot-field { display: grid; gap: 8px; }
.forgot-page :deep(label) { margin: 0; color: #657068; font-size: 11px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.forgot-page :deep(input[type='email']) { min-height: 48px; margin: 0; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); box-shadow: none; font-size: 14px; }
.forgot-page :deep(input::placeholder) { color: #657068; opacity: .8; }
.forgot-page :deep(.text-red-600) { color: #b42318; font-size: 12px; }
.forgot-page :deep(.forgot-submit) { width: 100%; min-height: 50px; margin: 0; border: 1px solid var(--emerald); background: var(--emerald); color: var(--paper); font: inherit; font-size: 12px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.forgot-page :deep(.forgot-submit:hover) { border-color: var(--ink); background: var(--ink); }
.forgot-page :deep(.forgot-submit:active) { transform: translateY(1px); }
.forgot-page :deep(.forgot-submit.is-processing) { opacity: .65; cursor: wait; }
.forgot-register { margin: 24px 0 0; color: #657068; font-size: 13px; text-align: center; }
.forgot-register a { color: var(--emerald); font-weight: 900; text-decoration: none; }
@media (max-width: 900px) { .forgot-shell { width: min(100% - 32px, 1440px); }.forgot-main { grid-template-columns: 1fr; gap: 56px; padding-block: 68px 84px; }.forgot-intro h1 { max-width: 14ch; }.forgot-panel { max-width: 680px; width: 100%; } }
@media (max-width: 560px) { .forgot-shell { width: min(100% - 24px, 1440px); }.forgot-briefing-inner { grid-template-columns: 1fr; gap: 6px; padding-block: 10px; }.forgot-main { padding-block: 56px 68px; }.forgot-intro h1 { font-size: clamp(42px, 13vw, 60px); }.forgot-intro > p:not(.forgot-eyebrow) { font-size: 16px; margin-bottom: 38px; }.forgot-notes div { grid-template-columns: 1fr; gap: 4px; }.forgot-panel { padding: 24px 20px; } }
@media (prefers-reduced-motion: reduce) { .forgot-page *, .forgot-page *::before, .forgot-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
</style>
