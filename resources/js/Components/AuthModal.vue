<script setup>
import { useForm, usePage, router, Link } from '@inertiajs/vue3';
import { authStore } from '@/Stores/authStore';
import { ref, computed } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';

const page = usePage();

const loginForm = useForm({
    email: '',
    password: '',
});

const registerForm = useForm({
    fname: '',
    lname: '',
    email: '',
    password: '',
    password_confirmation: '',
    profile: 'Investor Individu',
});

const loginError = ref('');
const registerError = ref('');
const showPassword = ref(false);
const showRegisterPassword = ref(false);
const showRegisterPasswordConfirm = ref(false);

const submitLogin = () => {
    loginError.value = '';
    
    if (!loginForm.email || !loginForm.email.trim()) {
        loginError.value = 'Silakan masukkan alamat email Anda.';
        return;
    }
    if (!loginForm.password) {
        loginError.value = 'Silakan masukkan password Anda.';
        return;
    }

    loginForm.post('/login', {
        preserveState: true,
        preserveScroll: true,
        onSuccess: (page) => {
            loginForm.reset('password');
            const redirectUrl = authStore.redirectUrl;
            const redirectedToOnboarding = page?.component === 'V2/Auth/VerifyEmail'
                || (page?.component === 'V2/Profile' && Boolean(page?.props?.focusTrial));
            authStore.close();
            if (redirectUrl && !redirectedToOnboarding) {
                router.visit(redirectUrl);
            }
        },
        onError: (errors) => {
            if (errors.email) {
                loginError.value = errors.email;
            } else if (errors.password) {
                loginError.value = errors.password;
            } else if (errors.message) {
                loginError.value = errors.message;
            } else if (errors.error) {
                loginError.value = errors.error;
            } else {
                loginError.value = Object.values(errors)[0] || 'Email atau password yang Anda masukkan tidak sesuai.';
            }
        }
    });
};

const submitRegister = () => {
    registerError.value = '';
    const fullName = `${registerForm.fname || ''} ${registerForm.lname || ''}`.trim();
    
    if (!registerForm.fname || !registerForm.fname.trim()) {
        registerError.value = 'Nama depan wajib diisi.';
        return;
    }
    if (!registerForm.email || !registerForm.email.trim()) {
        registerError.value = 'Alamat email wajib diisi.';
        return;
    }
    if (!registerForm.password) {
        registerError.value = 'Password wajib diisi.';
        return;
    }
    if (registerForm.password.length < 8) {
        registerError.value = 'Password minimal harus 8 karakter demi keamanan akun Anda.';
        return;
    }
    if (registerForm.password !== registerForm.password_confirmation) {
        registerError.value = 'Konfirmasi password tidak cocok dengan password yang dimasukkan.';
        return;
    }

    registerForm
        .transform((data) => ({
            ...data,
            name: fullName,
        }))
        .post('/register', {
            preserveState: true,
            preserveScroll: true,
            onSuccess: (page) => {
                registerForm.reset('password', 'password_confirmation');
                const redirectUrl = authStore.redirectUrl;
                const redirectedToOnboarding = page?.component === 'V2/Auth/VerifyEmail'
                    || (page?.component === 'V2/Profile' && Boolean(page?.props?.focusTrial));
                authStore.close();
                if (redirectUrl && !redirectedToOnboarding) {
                    router.visit(redirectUrl);
                }
            },
            onError: (errors) => {
                if (errors.name) {
                    registerError.value = errors.name;
                } else if (errors.fname || errors.lname) {
                    registerError.value = errors.fname || errors.lname || 'Nama depan wajib diisi.';
                } else if (errors.email) {
                    registerError.value = errors.email;
                } else if (errors.password) {
                    registerError.value = errors.password;
                } else if (errors.password_confirmation) {
                    registerError.value = errors.password_confirmation;
                } else if (errors.error) {
                    registerError.value = errors.error;
                } else if (errors.message) {
                    registerError.value = errors.message;
                } else {
                    registerError.value = Object.values(errors)[0] || 'Terjadi kesalahan saat pendaftaran. Silakan periksa kembali data Anda.';
                }
            }
        });
};
</script>

<template>
  <div 
    v-if="authStore.modalOpen" 
    class="auth-overlay" 
    @click.self="authStore.close()"
  >
    <div class="auth-box" role="dialog" aria-modal="true" :aria-label="authStore.activeTab === 'login' ? 'Masuk ke AvenirLabs' : 'Daftar akun AvenirLabs'">
      <div class="auth-top-bar">
        <button type="button" class="auth-close" aria-label="Tutup modal autentikasi" @click="authStore.close()">
          <span aria-hidden="true">×</span>
          <span>Tutup</span>
        </button>
      </div>

      <!-- LOGIN TAB -->
      <div v-if="authStore.activeTab === 'login'" class="auth-view active">
        <h3>Masuk ke AvenirLabs</h3>
        <p class="auth-sub">Akses riset dan terminal AvenirLabs.</p>
        
        <div v-if="loginError" class="auth-err">{{ loginError }}</div>

        <!-- Google Login Button -->
        <a
          href="/auth/google"
          class="auth-google-btn"
        >
          <svg class="google-svg-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
          </svg>
          Lanjutkan dengan Google
        </a>

        <div class="auth-sep">atau</div>
        
        <form @submit.prevent="submitLogin">
          <div class="auth-fg">
            <label for="auth-modal-email">Email</label>
            <input 
              id="auth-modal-email"
              v-model="loginForm.email" 
              type="email" 
              placeholder="nama@email.com" 
              :class="{ 'has-err': loginForm.errors.email }"
              required
            />
            <div v-if="loginForm.errors.email" class="auth-field-err">{{ loginForm.errors.email }}</div>
          </div>
          <div class="auth-fg">
            <div class="auth-label-row">
              <label for="auth-modal-password">Kata sandi</label>
              <Link href="/forgot-password" class="auth-forgot-link" @click="authStore.close()">
                Lupa kata sandi?
              </Link>
            </div>
            <div class="password-input-wrapper">
              <input 
                id="auth-modal-password"
                v-model="loginForm.password" 
                :type="showPassword ? 'text' : 'password'" 
                placeholder="Masukkan kata sandi" 
                :class="{ 'has-err': loginForm.errors.password }"
                required
              />
              <button type="button" class="password-toggle" aria-label="Tampilkan kata sandi" @click="showPassword = !showPassword">
                <Eye v-if="!showPassword" class="w-4 h-4" />
                <EyeOff v-else class="w-4 h-4" />
              </button>
            </div>
            <div v-if="loginForm.errors.password" class="auth-field-err">{{ loginForm.errors.password }}</div>
          </div>
          
          <button 
            type="submit" 
            class="auth-submit grn"
            :disabled="loginForm.processing"
          >
            {{ loginForm.processing ? 'Memproses...' : 'Masuk' }}
          </button>
        </form>

        <div class="auth-toggle">
          Belum punya akun?
          <a @click="authStore.activeTab = 'register'">Daftar gratis</a>
        </div>
      </div>

      <!-- REGISTER TAB -->
      <div v-else-if="authStore.activeTab === 'register'" class="auth-view active">
        <h3>Buat Akun</h3>
        <p class="auth-sub">Aktifkan 7 hari trial gratis melalui menu Langganan setelah mendaftar — tanpa kartu kredit, tanpa komitmen.</p>
        
        <div class="auth-trial-banner">
          <div class="auth-trial-icon">🎁</div>
          <div class="auth-trial-text">
            <strong>7 Hari Akses Gratis</strong><br />
            <span style="font-size:11px;color:#4b5563;">Mulai aktif segera setelah Anda mendaftar.</span>
          </div>
        </div>

        <div v-if="registerError" class="auth-err">{{ registerError }}</div>

        <!-- Google Register Button -->
        <a
          href="/auth/google"
          class="auth-google-btn"
        >
          <svg class="google-svg-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
          </svg>
          Daftar dengan Google
        </a>

        <div class="auth-sep">atau daftar dengan email</div>

        <form @submit.prevent="submitRegister">
          <div class="auth-2col">
            <div class="auth-fg">
              <label>NAMA DEPAN <span style="color:#f87171;">*</span></label>
              <input 
                v-model="registerForm.fname" 
                type="text" 
                placeholder="Budi" 
                :class="{ 'has-err': registerForm.errors.name || registerForm.errors.fname }"
                required
              />
              <div v-if="registerForm.errors.fname" class="auth-field-err">{{ registerForm.errors.fname }}</div>
            </div>
            <div class="auth-fg">
              <label>NAMA BELAKANG</label>
              <input 
                v-model="registerForm.lname" 
                type="text" 
                placeholder="Santoso" 
              />
            </div>
          </div>
          <div v-if="registerForm.errors.name" class="auth-field-err" style="margin-top: -10px; margin-bottom: 12px;">{{ registerForm.errors.name }}</div>

          <div class="auth-fg">
            <label>EMAIL <span style="color:#f87171;">*</span></label>
            <input 
              v-model="registerForm.email" 
              type="email" 
              placeholder="email@anda.com" 
              :class="{ 'has-err': registerForm.errors.email }"
              required
            />
            <div v-if="registerForm.errors.email" class="auth-field-err">{{ registerForm.errors.email }}</div>
          </div>
          <div class="auth-fg">
            <label>PASSWORD <span style="color:#f87171;">*</span></label>
            <div class="password-input-wrapper">
              <input 
                v-model="registerForm.password" 
                :type="showRegisterPassword ? 'text' : 'password'" 
                placeholder="Min. 8 karakter" 
                :class="{ 'has-err': registerForm.errors.password }"
                required
              />
              <button type="button" class="password-toggle" @click="showRegisterPassword = !showRegisterPassword">
                <Eye v-if="!showRegisterPassword" class="w-4 h-4" />
                <EyeOff v-else class="w-4 h-4" />
              </button>
            </div>
            <div v-if="registerForm.errors.password" class="auth-field-err">{{ registerForm.errors.password }}</div>
          </div>
          <div class="auth-fg">
            <label>KONFIRMASI PASSWORD <span style="color:#f87171;">*</span></label>
            <div class="password-input-wrapper">
              <input 
                v-model="registerForm.password_confirmation" 
                :type="showRegisterPasswordConfirm ? 'text' : 'password'" 
                placeholder="Ulangi password" 
                :class="{ 'has-err': registerForm.errors.password_confirmation }"
                required
              />
              <button type="button" class="password-toggle" @click="showRegisterPasswordConfirm = !showRegisterPasswordConfirm">
                <Eye v-if="!showRegisterPasswordConfirm" class="w-4 h-4" />
                <EyeOff v-else class="w-4 h-4" />
              </button>
            </div>
            <div v-if="registerForm.errors.password_confirmation" class="auth-field-err">{{ registerForm.errors.password_confirmation }}</div>
          </div>
          <div class="auth-fg">
            <label>PROFIL INVESTOR</label>
            <select v-model="registerForm.profile">
              <option value="Investor Individu">Investor Individu</option>
              <option value="Trader Aktif">Trader Aktif</option>
              <option value="Fund Manager">Fund Manager</option>
              <option value="Institusi / Perusahaan">Institusi / Perusahaan</option>
            </select>
          </div>
          
          <button 
            type="submit" 
            class="auth-submit grn"
            :disabled="registerForm.processing"
          >
            {{ registerForm.processing ? 'Mendaftar...' : 'Daftar Sekarang →' }}
          </button>
        </form>

        <div class="auth-toggle">
          Sudah punya akun? <a @click="authStore.activeTab = 'login'">Masuk</a>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.auth-overlay {
  --am-card-bg: #FFFFFF;
  --am-border: #D5E0D9;
  --am-ink: #101914;
  --am-muted: #52635A;
  --am-input-bg: #F8FAF9;
  --am-input-border: #CFDAD3;
  --am-primary: #1C3327;
  --am-primary-hover: #14261D;
  --am-primary-ink: #FFFFFF;
  --am-link: #1C3327;
  --am-google-bg: #FFFFFF;
  --am-google-hover: #F5F8F6;

  position: fixed;
  inset: 0;
  background: rgba(16, 25, 20, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100000;
  padding: 16px;
  backdrop-filter: blur(6px);
  font-family: var(--font-sans, 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);
}

.auth-overlay::before {
  content: '';
  position: fixed;
  inset: 0;
  pointer-events: none;
  background-image:
    radial-gradient(1.5px 1.5px at 14% 20%, rgba(255, 255, 255, 0.35), transparent),
    radial-gradient(1px 1px at 86% 22%, rgba(255, 255, 255, 0.3), transparent),
    radial-gradient(1.5px 1.5px at 16% 80%, rgba(255, 255, 255, 0.3), transparent),
    radial-gradient(1px 1px at 84% 76%, rgba(255, 255, 255, 0.35), transparent);
  -webkit-mask-image: radial-gradient(circle at 50% 50%, transparent 0%, transparent 34%, rgba(0, 0, 0, 0.9) 75%);
  mask-image: radial-gradient(circle at 50% 50%, transparent 0%, transparent 34%, rgba(0, 0, 0, 0.9) 75%);
}

.auth-box {
  background: var(--am-card-bg);
  border: 1px solid var(--am-border);
  border-radius: 16px;
  max-width: 420px;
  width: 100%;
  max-height: 92dvh;
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
  padding: 20px 24px 24px;
  position: relative;
  z-index: 1;
  color: var(--am-ink);
  box-shadow: 0 24px 54px rgba(16, 25, 20, 0.18);
}

.auth-top-bar {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 8px;
}

.auth-close {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 34px;
  padding: 4px 12px;
  background: var(--am-google-bg);
  border: 1px solid var(--am-input-border);
  border-radius: 8px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  color: var(--am-ink);
  transition: background-color 0.15s ease, border-color 0.15s ease;
}

.auth-close:hover {
  background: var(--am-google-hover);
  border-color: var(--am-primary);
}

.auth-view h3 {
  font-family: inherit;
  font-size: 22px;
  font-weight: 800;
  margin: 0 0 6px;
  color: var(--am-ink);
  letter-spacing: -0.02em;
}

.auth-sub {
  font-size: 13px;
  color: var(--am-muted);
  margin: 0 0 18px;
  line-height: 1.5;
}

.auth-fg {
  margin-bottom: 14px;
}

.auth-label-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 6px;
}

.auth-label-row label {
  margin-bottom: 0;
}

.auth-forgot-link {
  font-size: 12px;
  font-weight: 600;
  color: var(--am-link);
  text-decoration: none;
}

.auth-forgot-link:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}

.auth-fg label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  color: var(--am-ink);
  margin-bottom: 6px;
}

.auth-fg input,
.auth-fg select {
  width: 100%;
  padding: 10px 13px;
  min-height: 42px;
  background: var(--am-input-bg);
  border: 1px solid var(--am-input-border);
  border-radius: 9px;
  font-size: 13.5px;
  color: var(--am-ink);
  font-family: inherit;
  box-sizing: border-box;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.auth-fg input:focus,
.auth-fg select:focus {
  outline: none;
  border-color: var(--am-primary);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--am-primary) 14%, transparent);
}

.password-input-wrapper {
  position: relative;
  display: flex;
  align-items: center;
}

.password-toggle {
  position: absolute;
  right: 12px;
  background: transparent;
  border: none;
  color: var(--am-muted);
  cursor: pointer;
  padding: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: color 0.15s ease;
}

.password-toggle:hover {
  color: var(--am-link);
}

.auth-fg input::placeholder {
  color: #7A8A81;
}

.auth-2col {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.auth-submit {
  width: 100%;
  min-height: 42px;
  padding: 10px 16px;
  border: none;
  border-radius: 10px;
  font-size: 13.5px;
  font-weight: 700;
  cursor: pointer;
  font-family: inherit;
  transition: background-color 0.15s ease, transform 0.12s ease;
  margin-top: 4px;
}

.auth-submit.grn {
  background: var(--am-primary);
  color: var(--am-primary-ink);
}

.auth-submit.grn:hover:not(:disabled) {
  background: var(--am-primary-hover);
}

.auth-submit:active:not(:disabled) {
  transform: translateY(1px);
}

.auth-sep {
  display: flex;
  align-items: center;
  gap: 12px;
  color: var(--am-muted);
  font-size: 11.5px;
  margin: 15px 0;
}

.auth-sep::before,
.auth-sep::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--am-border);
}

.auth-toggle {
  text-align: center;
  font-size: 12.5px;
  color: var(--am-muted);
  margin-top: 16px;
}

.auth-toggle a {
  color: var(--am-ink);
  font-weight: 700;
  cursor: pointer;
  text-decoration: none;
  margin-left: 4px;
}

.auth-toggle a:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}

.auth-err {
  padding: 10px 12px;
  background: rgba(185, 28, 28, 0.08);
  border: 1px solid rgba(185, 28, 28, 0.25);
  color: #B91C1C;
  border-radius: 9px;
  font-size: 12.5px;
  line-height: 1.45;
  margin-bottom: 14px;
}

.auth-trial-banner {
  display: flex;
  gap: 10px;
  align-items: center;
  background: rgba(28, 51, 39, 0.06);
  border: 1px solid var(--am-border);
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 16px;
}

.auth-trial-icon {
  font-size: 20px;
}

.auth-trial-text {
  font-size: 12.5px;
  line-height: 1.45;
  color: var(--am-ink);
}

.auth-trial-text strong {
  color: var(--am-link);
  font-weight: 700;
}

/* GOOGLE AUTH BUTTON */
.auth-google-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  min-height: 42px;
  padding: 0 14px;
  background: var(--am-google-bg);
  border: 1px solid var(--am-input-border);
  border-radius: 10px;
  color: var(--am-ink);
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease;
  box-sizing: border-box;
}

.auth-google-btn:hover {
  background: var(--am-google-hover);
  border-color: var(--am-primary);
}

.google-svg-icon {
  width: 17px;
  height: 17px;
  margin-right: 10px;
}

.auth-field-err {
  color: #B91C1C;
  font-size: 11.5px;
  margin-top: 4px;
  line-height: 1.3;
}

.auth-fg input.has-err,
.auth-fg select.has-err {
  border-color: rgba(185, 28, 28, 0.7) !important;
}

@media (max-width: 480px) {
  .auth-box {
    padding: 16px 16px 20px;
    border-radius: 14px;
  }

  .auth-close {
    min-height: 36px;
  }
}
</style>

<style>
html[data-theme='dark'] .auth-overlay {
  --am-card-bg: #1C3327;
  --am-border: rgba(92, 214, 156, 0.28);
  --am-ink: #ECF3EE;
  --am-muted: #97AEA1;
  --am-input-bg: #102018;
  --am-input-border: rgba(151, 174, 161, 0.28);
  --am-primary: #4CC98D;
  --am-primary-hover: #62D89F;
  --am-primary-ink: #07140D;
  --am-link: #5CD69C;
  --am-google-bg: #14241C;
  --am-google-hover: #182D22;
  background: rgba(4, 10, 7, 0.8);
}

html[data-theme='dark'] .auth-overlay .auth-box {
  box-shadow: 0 28px 60px rgba(0, 0, 0, 0.55);
}

html[data-theme='dark'] .auth-overlay .auth-err,
html[data-theme='dark'] .auth-overlay .auth-field-err {
  color: #F87171;
}
</style>
