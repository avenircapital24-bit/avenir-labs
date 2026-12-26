<script setup>
const props = defineProps({
  show: { type: Boolean, default: true },
  title: { type: String, default: 'Memuat Intelijen Pasar Avenir...' },
  subtitle: { type: String, default: 'Menyiapkan Engine Analisis Modul...' },
  progress: { type: Number, default: 0 },
  error: { type: String, default: null },
  logoBulat: { type: Boolean, default: false }
});

const emit = defineEmits(['retry']);
</script>

<template>
  <Transition name="fade-loader">
    <div v-if="show" class="app-loader-overlay">
      <div class="loader-card">
        <!-- Logo Brand Pulse -->
        <div class="logo-wrapper">
          <div class="pulse-ring"></div>
          <!-- huruf A diambil dari logo-lengkap.png, dipotong bulat tanpa kotaknya -->
          <span v-if="logoBulat" class="brand-mark" role="img" aria-label="AvenirLabs"><img src="/images/logo-lengkap.png" alt="" /></span>
          <img v-else src="/images/logo-lengkap.png" alt="AvenirLabs" class="brand-logo-full" />
        </div>

        <!-- Title & Subtitle -->
        <h3 class="loader-title">{{ title }}</h3>
        <p class="loader-subtitle">{{ subtitle }}</p>

        <!-- Error State -->
        <div v-if="error" class="loader-error-box">
          <span class="err-icon">⚠️</span>
          <div class="err-msg">{{ error }}</div>
          <button class="retry-btn" @click="emit('retry')">🔄 Coba Lagi</button>
        </div>

        <!-- Progress Bar & Percentage -->
        <div v-else class="progress-section">
          <div class="progress-bar-track">
            <div class="progress-bar-fill" :style="{ width: Math.min(100, Math.max(5, progress)) + '%' }"></div>
          </div>
          <div class="progress-info">
            <span class="status-dots">
              <span class="dot"></span>
              <span class="dot"></span>
              <span class="dot"></span>
            </span>
            <span class="pct-text">{{ Math.round(progress) }}%</span>
          </div>
        </div>

      </div>
    </div>
  </Transition>
</template>

<style scoped>
.app-loader-overlay {
  position: fixed;
  inset: 0;
  z-index: 99999;
  background: rgba(11, 14, 20, 0.96);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.loader-card {
  background: #141824;
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 16px;
  padding: 36px 32px;
  width: 100%;
  max-width: 440px;
  text-align: center;
  box-shadow: 0 20px 50px rgba(0, 0, 0, 0.6), inset 0 1px 0 rgba(255, 255, 255, 0.05);
  display: flex;
  flex-direction: column;
  align-items: center;
}

/* Logo Animation */
.logo-wrapper {
  position: relative;
  width: 156px;
  min-height: 92px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 18px;
}

.pulse-ring {
  position: absolute;
  inset: -8px;
  border-radius: 9999px;
  background: radial-gradient(circle, rgba(70, 196, 110, 0.22) 0%, rgba(70, 196, 110, 0) 70%);
  animation: pulseRing 2s infinite ease-out;
}

@keyframes pulseRing {
  0% { transform: scale(0.9); opacity: 0.85; }
  50% { transform: scale(1.15); opacity: 0.35; }
  100% { transform: scale(1.35); opacity: 0; }
}

.brand-logo-full {
  position: relative;
  z-index: 2;
  width: 144px;
  max-width: 100%;
  height: auto;
  object-fit: contain;
  filter: drop-shadow(0 6px 18px rgba(70, 196, 110, 0.2));
}
.brand-mark {
  position: relative;
  z-index: 2;
  display: block;
  width: 112px;
  height: 112px;
  border-radius: 50%;
  overflow: hidden;
}
.brand-mark img {
  position: absolute;
  width: 400px;
  max-width: none;
  left: -144px;
  top: -28px;
}

.loader-title {
  font-size: 17px;
  font-weight: 700;
  color: #ffffff;
  margin-bottom: 6px;
  letter-spacing: -0.01em;
}

.loader-subtitle {
  font-size: 12.5px;
  color: #9da7b8;
  margin-bottom: 24px;
  line-height: 1.4;
}

/* Progress Bar */
.progress-section {
  width: 100%;
}

.progress-bar-track {
  width: 100%;
  height: 6px;
  background: rgba(255, 255, 255, 0.06);
  border-radius: 10px;
  overflow: hidden;
  position: relative;
}

.progress-bar-fill {
  height: 100%;
  background: linear-gradient(90deg, #2E9E55, #46C46E);
  border-radius: 10px;
  transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 0 12px rgba(70, 196, 110, 0.5);
}

.progress-info {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-top: 10px;
  font-size: 12px;
}

.status-dots {
  display: flex;
  gap: 4px;
}

.status-dots .dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #46C46E;
  animation: dotBlink 1.4s infinite ease-in-out;
}

.status-dots .dot:nth-child(2) { animation-delay: 0.2s; }
.status-dots .dot:nth-child(3) { animation-delay: 0.4s; }

@keyframes dotBlink {
  0%, 80%, 100% { opacity: 0.2; transform: scale(0.8); }
  40% { opacity: 1; transform: scale(1.2); }
}

.pct-text {
  font-family: system-ui;
  font-weight: 700;
  color: #46C46E;
}

/* Error Box */
.loader-error-box {
  background: rgba(226, 112, 92, 0.1);
  border: 1px solid rgba(226, 112, 92, 0.3);
  border-radius: 10px;
  padding: 16px;
  width: 100%;
  margin-top: 10px;
}

.err-icon {
  font-size: 24px;
}

.err-msg {
  color: #E2705C;
  font-size: 13px;
  font-weight: 600;
  margin: 8px 0 12px;
}

.retry-btn {
  background: #E2705C;
  color: #ffffff;
  border: none;
  padding: 8px 16px;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: opacity 0.2s;
}

.retry-btn:hover {
  opacity: 0.9;
}


/* Transition */
.fade-loader-enter-active,
.fade-loader-leave-active {
  transition: opacity 0.4s ease;
}

.fade-loader-enter-from,
.fade-loader-leave-to {
  opacity: 0;
}
</style>
