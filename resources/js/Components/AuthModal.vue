<script setup>
import { useForm, usePage, router } from '@inertiajs/vue3';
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
        onSuccess: () => {
            loginForm.reset('password');
            const redirectUrl = authStore.redirectUrl;
            authStore.close();
            if (redirectUrl) {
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
            onSuccess: () => {
                registerForm.reset('password', 'password_confirmation');
                const redirectUrl = authStore.redirectUrl;
                authStore.close();
                if (redirectUrl) {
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
    <div class="auth-box">
      <button class="auth-close" @click="authStore.close()">✕</button>

      <!-- LOGIN TAB -->
      <div v-if="authStore.activeTab === 'login'" class="auth-view active">
        <h3>Selamat Datang</h3>
        <p class="auth-sub">Masuk untuk mengakses riset yang sudah Anda beli</p>
        
        <div v-if="loginError" class="auth-err">{{ loginError }}</div>

        <!-- Google Login Button -->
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
          Masuk dengan Google
        </a>

        <div class="auth-sep">atau masuk dengan email</div>
        
        <form @submit.prevent="submitLogin">
          <div class="auth-fg">
            <label>EMAIL</label>
            <input 
              v-model="loginForm.email" 
              type="email" 
              placeholder="email@anda.com" 
              :class="{ 'has-err': loginForm.errors.email }"
              required
            />
            <div v-if="loginForm.errors.email" class="auth-field-err">{{ loginForm.errors.email }}</div>
          </div>
          <div class="auth-fg">
            <label>PASSWORD</label>
            <div class="password-input-wrapper">
              <input 
                v-model="loginForm.password" 
                :type="showPassword ? 'text' : 'password'" 
                placeholder="••••••••" 
                :class="{ 'has-err': loginForm.errors.password }"
                required
              />
              <button type="button" class="password-toggle" @click="showPassword = !showPassword">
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
            {{ loginForm.processing ? 'Memproses...' : 'Masuk →' }}
          </button>
        </form>

        <div class="auth-sep">Belum punya akun?</div>
        <button 
          class="auth-submit-btn" 
          @click="authStore.activeTab = 'register'"
        >
          Daftar Gratis
        </button>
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
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.85);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100000;
  padding: 16px;
  backdrop-filter: blur(8px);
  font-family: var(--font-sans, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);
}

.auth-box {
  background: #121614;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 24px;
  max-width: 440px;
  width: 100%;
  max-height: 92vh;
  overflow-y: scroll;
  -webkit-overflow-scrolling: touch;
  padding: 40px 32px;
  position: relative;
  box-shadow: 0 30px 60px rgba(0, 0, 0, 0.5);
}

.auth-close {
  position: absolute;
  top: 16px;
  right: 16px;
  background: transparent;
  border: none;
  font-size: 20px;
  cursor: pointer;
  color: #64748b;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.2s;
}

.auth-close:hover {
  background: rgba(255, 255, 255, 0.05);
  color: #fff;
}

.auth-view h3 {
  font-family: var(--font-sans, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);
  font-size: 28px;
  font-weight: 800;
  margin: 0 0 8px;
  color: #ffffff;
  letter-spacing: -0.02em;
}

.auth-sub {
  font-size: 14px;
  color: #94a3b8;
  margin-bottom: 24px;
  line-height: 1.6;
}

.auth-fg {
  margin-bottom: 16px;
}

.auth-fg label {
  display: block;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .08em;
  color: #64748b;
  text-transform: uppercase;
  margin-bottom: 8px;
}

.auth-fg input,
.auth-fg select {
  width: 100%;
  padding: 12px 16px;
  background: #090b0a;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 12px;
  font-size: 14px;
  color: #fff;
  font-family: inherit;
  box-sizing: border-box;
  transition: all 0.2s;
}

.auth-fg input:focus,
.auth-fg select:focus {
  outline: none;
  border-color: #059669;
  background: #111413;
  box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.15);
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
  color: #64748b;
  cursor: pointer;
  padding: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: color 0.2s;
}

.password-toggle:hover {
  color: #10b981;
}

.auth-fg input::placeholder {
  color: #475569;
}

.auth-2col {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.auth-submit {
  width: 100%;
  padding: 14px;
  border: none;
  border-radius: 12px;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  font-family: inherit;
  transition: all .2s;
  margin-top: 8px;
}

.auth-submit.grn {
  background: #059669;
  color: #fff;
  box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
}

.auth-submit.grn:hover {
  background: #10b981;
  transform: translateY(-1px);
  box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
}

.auth-sep {
  text-align: center;
  font-size: 12px;
  color: #475569;
  margin: 24px 0 16px;
  position: relative;
}

.auth-sep::before,
.auth-sep::after {
  content: '';
  display: inline-block;
  width: 25%;
  height: 1px;
  background: rgba(255, 255, 255, 0.05);
  vertical-align: middle;
  margin: 0 12px;
}

.auth-submit-btn {
  background: transparent;
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #f8fafc;
  font-weight: 700;
  padding: 12px;
  border-radius: 12px;
  width: 100%;
  cursor: pointer;
  font-family: inherit;
  font-size: 14px;
  transition: all 0.2s;
}

.auth-submit-btn:hover {
  background: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.2);
  color: #fff;
}

.auth-toggle {
  text-align: center;
  font-size: 14px;
  color: #94a3b8;
  margin-top: 20px;
}

.auth-toggle a {
  color: #10b981;
  font-weight: 700;
  cursor: pointer;
  text-decoration: none;
  margin-left: 4px;
}

.auth-toggle a:hover {
  text-decoration: underline;
}

.auth-err {
  padding: 12px 16px;
  background: rgba(239, 68, 68, 0.1);
  border: 1px solid rgba(239, 68, 68, 0.2);
  color: #f87171;
  border-radius: 12px;
  font-size: 13px;
  line-height: 1.5;
  margin-bottom: 20px;
}

.auth-trial-banner {
  display: flex;
  gap: 12px;
  align-items: center;
  background: rgba(16, 185, 129, 0.05);
  border: 1px solid rgba(16, 185, 129, 0.15);
  border-radius: 12px;
  padding: 12px 16px;
  margin-bottom: 24px;
}

.auth-trial-icon {
  font-size: 24px;
}

.auth-trial-text {
  font-size: 14px;
  line-height: 1.5;
  color: #e2e8f0;
}

.auth-trial-text strong {
  color: #10b981;
  font-weight: 700;
}

/* GOOGLE AUTH BUTTON */
.auth-google-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  padding: 12px 16px;
  background: #090b0a;
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 12px;
  color: #f1f5f9;
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: all 0.2s ease;
  box-sizing: border-box;
  margin-bottom: 16px;
}

.auth-google-btn:hover {
  background: #161b18;
  border-color: rgba(52, 211, 153, 0.4);
  color: #ffffff;
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
}

.google-svg-icon {
  width: 20px;
  height: 20px;
  margin-right: 10px;
}

.auth-field-err {
  color: #f87171;
  font-size: 11px;
  margin-top: 5px;
  line-height: 1.3;
}

.auth-fg input.has-err,
.auth-fg select.has-err {
  border-color: rgba(239, 68, 68, 0.7) !important;
  background: rgba(239, 68, 68, 0.05) !important;
}
</style>
