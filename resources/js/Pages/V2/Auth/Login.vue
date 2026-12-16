<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useToast } from '@/Composables/useToast';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    intendedContext: {
        type: Object,
        default: null,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const { success, error } = useToast();

const submit = () => {
    form.post(route('login'), {
        onSuccess: () => {
            success({
                title: 'Masuk Berhasil',
                message: 'Selamat datang kembali di AvenirLabs.',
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
    <Head title="Masuk | AvenirLabs" />

    <div class="av-login-page">
        <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>

        <!-- Latar hijau gelap + bintang tipis & cincin orbit halus di pinggir -->
        <div class="av-login-bg" aria-hidden="true">
            <div class="av-stars-layer av-stars-sm"></div>
            <div class="av-stars-layer av-stars-md"></div>
            <div class="av-orbit-ring av-orbit-tr"></div>
            <div class="av-orbit-ring av-orbit-bl"></div>
        </div>

        <main id="auth-main" tabindex="-1" class="av-login-main">
            <div class="av-login-stack">
                <Link href="/" class="av-brand-link" aria-label="Beranda AvenirLabs">
                    <img
                        src="/images/logo-navbar-dark.png"
                        alt="AvenirLabs"
                        class="av-brand-logo"
                    />
                </Link>

                <section class="av-login-card" aria-labelledby="form-title">
                    <header class="av-card-header">
                        <h1 id="form-title">{{ intendedContext?.title || 'Masuk ke AvenirLabs' }}</h1>
                        <p>{{ intendedContext?.subtitle || 'Akses riset dan terminal AvenirLabs.' }}</p>
                        <Link
                            v-if="intendedContext?.packages_url"
                            :href="intendedContext.packages_url"
                            class="av-packages-link"
                        >
                            Lihat paket yang mencakup fitur ini →
                        </Link>
                    </header>

                    <div v-if="status" class="av-login-status">{{ status }}</div>

                    <a href="/auth/google" class="av-google-btn">
                        <svg class="av-google-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                        </svg>
                        <span>Lanjutkan dengan Google</span>
                    </a>

                    <div class="av-divider" role="separator"><span>atau</span></div>

                    <form @submit.prevent="submit" class="av-login-form">
                        <div class="av-field">
                            <label for="email" class="av-label">Email</label>
                            <input
                                id="email"
                                type="email"
                                v-model="form.email"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="nama@email.com"
                                class="av-input"
                            />
                            <InputError :message="form.errors.email" class="av-field-error" />
                        </div>

                        <div class="av-field">
                            <div class="av-label-row">
                                <label for="password" class="av-label">Kata sandi</label>
                                <Link v-if="canResetPassword" :href="route('password.request')" class="av-forgot-link">
                                    Lupa kata sandi?
                                </Link>
                            </div>
                            <input
                                id="password"
                                type="password"
                                v-model="form.password"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                class="av-input"
                            />
                            <InputError :message="form.errors.password" class="av-field-error" />
                        </div>

                        <label class="av-remember">
                            <Checkbox name="remember" v-model:checked="form.remember" />
                            <span>Ingat saya di perangkat ini</span>
                        </label>

                        <button
                            type="submit"
                            class="av-submit-btn"
                            :class="{ 'is-processing': form.processing }"
                            :disabled="form.processing"
                        >
                            {{ form.processing ? 'Memproses...' : 'Masuk' }}
                        </button>
                    </form>

                    <div class="av-card-links">
                        <p class="av-register-line">
                            Belum punya akun?
                            <Link :href="route('register')" class="av-register-link">Daftar gratis</Link>
                        </p>
                        <p class="av-mitra-line">
                            Ingin bergabung sebagai Mitra?
                            <Link :href="route('mitra')" class="av-mitra-link">Daftar di sini</Link>
                        </p>
                    </div>
                </section>

                <p class="av-login-tagline">Riset independen dan data pasar</p>
            </div>
        </main>
    </div>
</template>

<style scoped>
:global(html),
:global(body) {
    margin: 0;
    background: #070e0b;
}

.av-login-page {
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
    background:
        radial-gradient(ellipse 80% 55% at 50% 0%, rgba(20, 62, 42, 0.42) 0%, transparent 65%),
        linear-gradient(180deg, #09130f 0%, #070e0b 55%, #060b09 100%);
    color: #ecf3ee;
    font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    -webkit-font-smoothing: antialiased;
}

/* Dekorasi bintang tipis & cincin orbit di pinggir (area di belakang kartu tetap polos) */
.av-login-bg {
    position: fixed;
    inset: 0;
    pointer-events: none;
    overflow: hidden;
    z-index: 0;
    -webkit-mask-image: radial-gradient(circle at 50% 50%, transparent 0%, transparent 24%, rgba(0, 0, 0, 0.9) 60%);
    mask-image: radial-gradient(circle at 50% 50%, transparent 0%, transparent 24%, rgba(0, 0, 0, 0.9) 60%);
}

.av-stars-layer {
    position: absolute;
    inset: 0;
    background-repeat: repeat;
}

.av-stars-sm {
    background-image:
        radial-gradient(1px 1px at 12% 18%, rgba(210, 240, 224, 0.45), transparent),
        radial-gradient(1px 1px at 26% 72%, rgba(210, 240, 224, 0.35), transparent),
        radial-gradient(1px 1px at 78% 24%, rgba(210, 240, 224, 0.4), transparent),
        radial-gradient(1px 1px at 88% 66%, rgba(210, 240, 224, 0.35), transparent),
        radial-gradient(1px 1px at 42% 12%, rgba(210, 240, 224, 0.25), transparent),
        radial-gradient(1px 1px at 64% 86%, rgba(210, 240, 224, 0.35), transparent),
        radial-gradient(1px 1px at 8% 48%, rgba(210, 240, 224, 0.35), transparent),
        radial-gradient(1px 1px at 93% 40%, rgba(210, 240, 224, 0.35), transparent);
    background-size: 320px 320px;
}

.av-stars-md {
    background-image:
        radial-gradient(1.5px 1.5px at 18% 34%, rgba(110, 231, 168, 0.45), transparent),
        radial-gradient(1.5px 1.5px at 84% 19%, rgba(110, 231, 168, 0.35), transparent),
        radial-gradient(1.5px 1.5px at 14% 82%, rgba(226, 244, 233, 0.4), transparent),
        radial-gradient(1.5px 1.5px at 86% 78%, rgba(226, 244, 233, 0.35), transparent);
    background-size: 460px 460px;
}

.av-orbit-ring {
    position: absolute;
    border-radius: 9999px;
    border: 1px solid rgba(110, 231, 168, 0.08);
}

.av-orbit-tr {
    width: 340px;
    height: 340px;
    top: -120px;
    right: -120px;
}

.av-orbit-bl {
    width: 380px;
    height: 380px;
    bottom: -150px;
    left: -140px;
}

.av-login-main {
    position: relative;
    z-index: 1;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
}

.av-login-stack {
    width: 100%;
    max-width: 410px;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.av-brand-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
    text-decoration: none;
}

.av-brand-logo {
    height: 26px;
    width: auto;
    object-fit: contain;
}

.av-login-card {
    width: 100%;
    background: #1C3327;
    border: 1px solid rgba(110, 231, 168, 0.28);
    border-radius: 14px;
    padding: 26px 24px 22px;
    box-shadow: 0 22px 54px rgba(0, 0, 0, 0.55);
}

.av-card-header h1 {
    margin: 0;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.2;
    color: #f4faf6;
}

.av-card-header p {
    margin: 6px 0 0;
    font-size: 13px;
    color: #8ea69a;
    line-height: 1.4;
}

.av-packages-link {
    display: inline-block;
    margin-top: 8px;
    font-size: 12px;
    font-weight: 600;
    color: #5ce085;
    text-decoration: none;
}

.av-packages-link:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.av-login-status {
    margin-top: 14px;
    padding: 9px 12px;
    border-radius: 8px;
    border: 1px solid rgba(53, 214, 143, 0.35);
    background: rgba(53, 214, 143, 0.1);
    color: #86efac;
    font-size: 12px;
}

.av-google-btn {
    margin-top: 18px;
    width: 100%;
    min-height: 42px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    background: #14261d;
    border: 1px solid rgba(110, 231, 168, 0.28);
    border-radius: 10px;
    color: #edf6f0;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background-color 150ms ease, border-color 150ms ease;
}

.av-google-btn:hover {
    background: #182e23;
    border-color: rgba(110, 231, 168, 0.45);
}

.av-google-icon {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

.av-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 16px 0;
    color: #6b8477;
    font-size: 11.5px;
}

.av-divider::before,
.av-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: rgba(141, 167, 154, 0.16);
}

.av-login-form {
    display: grid;
    gap: 14px;
}

.av-field {
    display: grid;
    gap: 6px;
}

.av-label-row {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
}

.av-label {
    font-size: 12px;
    font-weight: 600;
    color: #d6e4dc;
}

.av-forgot-link {
    font-size: 11.5px;
    font-weight: 600;
    color: #4ade80;
    text-decoration: none;
}

.av-forgot-link:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.av-input {
    width: 100%;
    min-height: 42px;
    padding: 9px 12px;
    background: #102018;
    border: 1px solid rgba(141, 167, 154, 0.28);
    border-radius: 9px;
    color: #f3f9f5;
    font-size: 13.5px;
    outline: none;
    transition: border-color 150ms ease, box-shadow 150ms ease;
}

.av-input::placeholder {
    color: #5d7569;
}

.av-input:focus {
    border-color: #35d68f;
    box-shadow: 0 0 0 3px rgba(53, 214, 143, 0.14);
}

.av-field-error :deep(p),
.av-field-error {
    color: #fb7185 !important;
    font-size: 11.5px;
    margin: 0;
}

.av-remember {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #8ea69a;
    cursor: pointer;
    user-select: none;
}

.av-remember :deep(input[type='checkbox']) {
    width: 15px;
    height: 15px;
    border-radius: 4px;
    border: 1px solid rgba(141, 167, 154, 0.35);
    background: #080f0c;
    accent-color: #4ade80;
}

.av-submit-btn {
    width: 100%;
    min-height: 42px;
    margin-top: 2px;
    border: 0;
    border-radius: 10px;
    background: #5ce085;
    color: #07140c;
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
    transition: background-color 150ms ease, transform 120ms ease;
}

.av-submit-btn:hover:not(:disabled) {
    background: #72e897;
}

.av-submit-btn:active:not(:disabled) {
    transform: translateY(1px);
}

.av-submit-btn.is-processing {
    opacity: 0.72;
    cursor: wait;
}

.av-card-links {
    margin-top: 16px;
    display: grid;
    gap: 6px;
    text-align: center;
}

.av-register-line,
.av-mitra-line {
    margin: 0;
    font-size: 12px;
    color: #8ea69a;
}

.av-register-link {
    color: #edf6f0;
    font-weight: 700;
    text-decoration: none;
    margin-left: 3px;
}

.av-register-link:hover,
.av-mitra-link:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.av-mitra-link {
    color: #4ade80;
    font-weight: 600;
    text-decoration: none;
    margin-left: 3px;
}

.av-login-tagline {
    margin: 16px 0 0;
    font-size: 11.5px;
    color: #5e7669;
    text-align: center;
}

/* Optimasi khusus layar HP sempit (363 px ke bawah) */
@media (max-width: 420px) {
    .av-login-main {
        padding: 16px 12px;
    }

    .av-brand-link {
        margin-bottom: 14px;
    }

    .av-brand-logo {
        height: 22px;
    }

    .av-login-card {
        padding: 20px 16px 18px;
        border-radius: 12px;
    }

    .av-card-header h1 {
        font-size: 20px;
    }

    .av-card-header p {
        font-size: 12.5px;
    }

    .av-google-btn {
        margin-top: 14px;
        min-height: 40px;
    }

    .av-divider {
        margin: 12px 0;
    }

    .av-login-form {
        gap: 11px;
    }

    .av-input,
    .av-submit-btn {
        min-height: 40px;
    }

    .av-card-links {
        margin-top: 14px;
    }

    .av-login-tagline {
        margin-top: 12px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .av-login-page *,
    .av-login-page *::before,
    .av-login-page *::after {
        transition-duration: 0.01ms !important;
    }
}
</style>
