<script setup>
import { computed } from 'vue';
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next';
import { useToast } from '@/Composables/useToast';

const { toasts, remove, pause, resume } = useToast();

const getIcon = (type) => {
  switch (type) {
    case 'success':
      return CheckCircle2;
    case 'error':
      return XCircle;
    case 'warning':
      return AlertTriangle;
    case 'info':
    default:
      return Info;
  }
};

const getTheme = (type) => {
  switch (type) {
    case 'success':
      return {
        border: 'border-brand-emerald/40',
        bg: 'bg-brand-emerald/10',
        iconColor: 'text-brand-emerald',
        badge: 'text-brand-emerald border-brand-emerald/30 bg-brand-emerald/10',
        progressBar: 'bg-brand-emerald',
      };
    case 'error':
      return {
        border: 'border-rose-500/40',
        bg: 'bg-rose-500/10',
        iconColor: 'text-rose-400',
        badge: 'text-rose-400 border-rose-500/30 bg-rose-500/10',
        progressBar: 'bg-rose-500',
      };
    case 'warning':
      return {
        border: 'border-amber-500/40',
        bg: 'bg-amber-500/10',
        iconColor: 'text-amber-400',
        badge: 'text-amber-300 border-amber-500/30 bg-amber-500/10',
        progressBar: 'bg-amber-400',
      };
    case 'info':
    default:
      return {
        border: 'border-sky-500/40',
        bg: 'bg-sky-500/10',
        iconColor: 'text-sky-400',
        badge: 'text-sky-300 border-sky-500/30 bg-sky-500/10',
        progressBar: 'bg-sky-400',
      };
  }
};
</script>

<template>
  <div
    aria-live="assertive"
    class="pointer-events-none fixed inset-0 z-[9999] flex flex-col items-end gap-3 px-4 py-6 sm:p-6"
  >
    <TransitionGroup
      name="v2-toast"
      tag="div"
      class="flex w-full flex-col items-end gap-3"
    >
      <div
        v-for="toast in toasts"
        :key="toast.id"
        class="pointer-events-auto relative w-full max-w-[390px] overflow-hidden border bg-[#0e1411]/95 text-white shadow-[0_16px_36px_rgba(0,0,0,0.55)] backdrop-blur-md transition-all"
        :class="getTheme(toast.type).border"
        role="alert"
        @mouseenter="pause(toast.id)"
        @mouseleave="resume(toast.id)"
      >
        <!-- Top accent line -->
        <div
          class="h-0.5 w-full"
          :class="getTheme(toast.type).progressBar"
        ></div>

        <div class="flex items-start gap-3.5 p-4">
          <!-- Icon container -->
          <div
            class="grid size-8 shrink-0 place-items-center border"
            :class="[getTheme(toast.type).border, getTheme(toast.type).bg, getTheme(toast.type).iconColor]"
          >
            <component :is="getIcon(toast.type)" :size="16" :stroke-width="2.2" aria-hidden="true" />
          </div>

          <!-- Text content -->
          <div class="min-w-0 flex-1 pt-0.5">
            <div class="flex items-center gap-2">
              <span
                class="inline-block border px-1.5 py-0.5 font-mono text-[8.5px] font-bold uppercase tracking-[0.14em]"
                :class="getTheme(toast.type).badge"
              >
                {{ toast.type }}
              </span>
              <h4 class="truncate text-[13px] font-black tracking-[-0.01em] text-white">
                {{ toast.title }}
              </h4>
            </div>
            <p v-if="toast.message" class="mt-1.5 text-[12px] leading-5 text-white/75">
              {{ toast.message }}
            </p>
          </div>

          <!-- Close button -->
          <button
            type="button"
            class="shrink-0 p-1 text-white/50 transition-colors hover:text-white"
            aria-label="Tutup notifikasi"
            @click="remove(toast.id)"
          >
            <X :size="14" />
          </button>
        </div>

        <!-- Animated Progress bar (if duration > 0) -->
        <div
          v-if="toast.duration > 0 && !toast.paused"
          class="h-[2px] w-full origin-left opacity-75"
          :class="getTheme(toast.type).progressBar"
          :style="{
            animation: `toast-progress ${toast.duration}ms linear forwards`,
          }"
        ></div>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
@keyframes toast-progress {
  from {
    width: 100%;
  }
  to {
    width: 0%;
  }
}

.v2-toast-enter-active {
  transition: all 0.32s cubic-bezier(0.16, 1, 0.3, 1);
}
.v2-toast-leave-active {
  transition: all 0.24s cubic-bezier(0.7, 0, 0.84, 0);
}
.v2-toast-enter-from {
  opacity: 0;
  transform: translate3d(24px, -12px, 0) scale(0.95);
}
.v2-toast-leave-to {
  opacity: 0;
  transform: translate3d(36px, 0, 0) scale(0.92);
}
.v2-toast-move {
  transition: transform 0.28s ease;
}
</style>
