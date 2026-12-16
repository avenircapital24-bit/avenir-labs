<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';
import ToastContainer from '@/Components/V2/ToastContainer.vue';
import { useToast } from '@/Composables/useToast';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    status: {
        type: String,
    },
});

const toast = useToast();

const form = useForm({
    email: '',
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};

const submit = () => {
    form.post(route('password.email'), {
        onSuccess: () => {
            toast.success('Tautan reset kata sandi telah dikirim ke email Anda.', {
                title: 'Tautan Terkirim',
            });
        },
        onError: () => {
            toast.error('Email tidak ditemukan atau terjadi kendala.', {
                title: 'Pengiriman Gagal',
            });
        },
    });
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

        <main id="auth-main" tabindex="-1" class="forgot-main">
            <section class="forgot-shell forgot-grid">
                <!-- Sisi Kiri: Intro & Alur Pemulihan -->
                <div class="forgot-intro">
                    <p class="forgot-eyebrow">PEMULIHAN AKUN</p>
                    <h1 id="forgot-title">Kembali ke ruang kerja Anda.</h1>
                    <p class="forgot-subtitle">
                        Kami akan mengirimkan tautan untuk membuat kata sandi baru dan melanjutkan riset Anda.
                    </p>
   
                </div>

                <!-- Sisi Kanan: Form Compact -->
                <div class="forgot-panel" aria-labelledby="form-title">
                    <div class="forgot-panel-heading">
                        <p class="forgot-eyebrow">AKSES PEMBACA</p>
                        <h2 id="form-title">Atur ulang kata sandi.</h2>
                    </div>

                    <div v-if="status" class="forgot-status">{{ status }}</div>

                    <form @submit.prevent="submit" class="forgot-form">
                        <div class="forgot-field">
                            <InputLabel for="email" value="Email" />
                            <TextInput id="email" type="email" v-model="form.email" required autofocus autocomplete="username" placeholder="nama@email.com" />
                            <InputError :message="form.errors.email" />
                        </div>

                        <PrimaryButton class="forgot-submit" :class="{ 'is-processing': form.processing }" :disabled="form.processing">
                            {{ form.processing ? 'MENGIRIM...' : 'KIRIM TAUTAN RESET' }}
                        </PrimaryButton>
                    </form>

                    <p class="forgot-register">
                        Ingat kata sandi? <Link :href="route('login')">Kembali ke login</Link>
                    </p>
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
.forgot-page {
  --emerald: var(--brand-accent);
  --primary: var(--brand-primary);
  --primary-hover: var(--brand-primary-hover);
  --primary-ink: var(--brand-primary-ink);
  --ink: var(--brand-ink);
  --paper: var(--brand-paper);
  --surface: var(--brand-surface);
  --border: var(--brand-border);
  --muted: var(--brand-muted);
  min-height: 100dvh; display: flex; flex-direction: column; background: var(--paper); color: var(--ink); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 15px; line-height: 1.5; -webkit-font-smoothing: antialiased;
}
.forgot-page *, .forgot-page *::before, .forgot-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.forgot-page a, .forgot-page button { color: inherit; }
.forgot-page a:focus-visible, .forgot-page button:focus-visible, .forgot-page input:focus-visible { outline: 3px solid var(--brand-focus); outline-offset: 3px; }

.forgot-shell { width: min(100% - 40px, 1120px); margin-inline: auto; }
.forgot-briefing { background: #1C3327; color: #ECF3EE; border-bottom: 1px solid rgba(255,255,255,0.08); }
.forgot-briefing-inner { min-height: 42px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 16px; font-size: 11.5px; }
.forgot-briefing strong { color: #5CD69C; font-size: 10px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; }
.forgot-eyebrow { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; }
.forgot-briefing a { color: #5CD69C; font-weight: 800; text-decoration: none; }
.forgot-briefing a:hover, .forgot-register a:hover { text-decoration: underline; text-underline-offset: 4px; }

.forgot-main { flex: 1; display: flex; align-items: center; padding: clamp(40px, 5vw, 68px) 0 clamp(54px, 7vw, 84px); }
.forgot-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(320px, 420px); gap: clamp(36px, 5vw, 76px); align-items: start; }

.forgot-intro { padding-top: 6px; }
.forgot-eyebrow { margin: 0 0 16px; }
.forgot-intro h1 { max-width: 13ch; margin: 0 0 16px; font-size: clamp(34px, 4.2vw, 56px); font-weight: 900; letter-spacing: -.05em; line-height: 1.02; text-wrap: balance; }
.forgot-subtitle { max-width: 44ch; margin: 0 0 36px; color: var(--muted); font-size: 15.5px; line-height: 1.6; text-wrap: pretty; }

.forgot-notes { border-top: 1px solid var(--border); max-width: 480px; }
.forgot-note-item { display: grid; grid-template-columns: 28px 1fr; gap: 16px; padding: 14px 0; border-bottom: 1px solid var(--border); }
.note-num { color: var(--emerald); font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; font-size: 11px; font-weight: 900; margin-top: 2px; }
.forgot-note-item strong { display: block; font-size: 13.5px; font-weight: 850; color: var(--ink); margin-bottom: 2px; }
.forgot-note-item p { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--muted); }

.forgot-panel { border: 1px solid var(--border); background: var(--surface); padding: clamp(24px, 3.2vw, 36px) clamp(20px, 2.8vw, 32px); box-shadow: 4px 4px 0px rgba(17, 23, 19, 0.06); }
.forgot-panel-heading { padding-bottom: 18px; border-bottom: 2px solid var(--border); }
.forgot-panel-heading .forgot-eyebrow { margin-bottom: 10px; }
.forgot-panel-heading h2 { margin: 0; font-size: clamp(24px, 2.4vw, 32px); font-weight: 900; letter-spacing: -.04em; line-height: 1.05; }
.forgot-status { margin-top: 16px; padding: 10px 14px; border: 1px solid var(--status-up); background: var(--status-up-soft); color: var(--status-up); font-size: 12.5px; }

.forgot-form { display: grid; gap: 16px; padding-top: 22px; }
.forgot-field { display: grid; gap: 6px; }
.forgot-page :deep(label) { margin: 0; color: var(--muted); font-size: 10.5px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.forgot-page :deep(input[type='email']) { min-height: 44px; margin: 0; padding: 10px 14px; border: 1px solid var(--border); background: var(--surface); color: var(--ink); box-shadow: none; font-size: 13.5px; }
.forgot-page :deep(input::placeholder) { color: var(--muted); opacity: .75; }
.forgot-page :deep(.text-red-600) { color: var(--status-down); font-size: 11.5px; font-weight: 600; }

.forgot-submit { width: 100%; min-height: 46px; margin-top: 4px; border: 1px solid var(--primary); background: var(--primary); color: var(--primary-ink) !important; font: inherit; font-size: 11.5px; font-weight: 900; letter-spacing: .1em; box-shadow: none; cursor: pointer; transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease; }
.forgot-submit:hover { border-color: var(--primary-hover); background: var(--primary-hover); }
.forgot-submit:active { transform: translateY(1px); }
.forgot-submit.is-processing { opacity: .7; cursor: wait; }

.forgot-register { margin: 18px 0 0; color: var(--muted); font-size: 12.5px; text-align: center; }
.forgot-register a { color: var(--brand-link); font-weight: 900; text-decoration: none; }

@media (max-width: 900px) {
    .forgot-grid { grid-template-columns: 1fr; gap: 42px; }
    .forgot-intro h1 { max-width: 14ch; font-size: clamp(32px, 7vw, 44px); }
    .forgot-subtitle { margin-bottom: 24px; }
    .forgot-panel { max-width: 520px; width: 100%; margin-inline: auto; }
}

@media (max-width: 560px) {
    .forgot-shell { width: min(100% - 28px, 1120px); }
    .forgot-briefing-inner { grid-template-columns: 1fr; gap: 4px; padding-block: 8px; text-align: center; }
    .forgot-main { padding-block: 36px 56px; }
    .forgot-intro h1 { font-size: 30px; }
    .forgot-subtitle { font-size: 14px; }
    .forgot-panel { padding: 22px 18px; }
}

@media (prefers-reduced-motion: reduce) {
    .forgot-page *, .forgot-page *::before, .forgot-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
