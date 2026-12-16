<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';

const WA_GROUP_URL = 'https://chat.whatsapp.com/FIlXOsCcXkc6DTMSKU3wmT';
const page = usePage();
const showWaModal = ref(false);
const localDismissedPermanent = ref(false);

const shouldPromptWaGroup = computed(() => {
  if (localDismissedPermanent.value) return false;
  const auth = page.props?.auth;
  const roles = Array.isArray(auth?.user?.roles) ? auth.user.roles : [];
  if (roles.some((r) => String(r?.name || r).toLowerCase() === 'admin')) return false;
  const isPaid = Boolean(auth?.isPaidSubscriber || auth?.hasActivePremium);
  if (!auth?.user || !isPaid || auth.isTrial) return false;
  if (auth.user.wa_group_joined_at) return false;
  return true;
});

const trackWaJoined = async () => {
  localDismissedPermanent.value = true;
  try {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    await fetch('/wa-group/track', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': token,
      },
      credentials: 'same-origin',
      body: JSON.stringify({}),
    });
  } catch (e) {}
};

const joinWaGroup = () => {
  window.open(WA_GROUP_URL, '_blank', 'noopener,noreferrer');
  trackWaJoined();
  showWaModal.value = false;
};

const markAlreadyJoined = () => {
  trackWaJoined();
  showWaModal.value = false;
};

const getSnoozeKey = () => {
  const uid = page.props?.auth?.user?.id;
  return uid ? `avn_wa_modal_snoozed_${uid}` : 'avn_wa_modal_snoozed';
};

const snoozeWaModal = () => {
  try {
    sessionStorage.setItem(getSnoozeKey(), '1');
  } catch (e) {}
  showWaModal.value = false;
};

const checkAndShowWaModal = () => {
  try {
    const snoozed = sessionStorage.getItem(getSnoozeKey()) === '1';
    if (shouldPromptWaGroup.value && !snoozed) {
      showWaModal.value = true;
    }
  } catch (e) {}
};

watch(
  () => page.props?.auth?.user?.id ?? null,
  (newId, oldId) => {
    // Jika user baru login (dari null -> user id), hapus snooze sesi agar modal langsung muncul
    if (newId && newId !== oldId) {
      localDismissedPermanent.value = false;
      try {
        sessionStorage.removeItem(`avn_wa_modal_snoozed_${newId}`);
        sessionStorage.removeItem('avn_wa_modal_snoozed');
      } catch (e) {}
      checkAndShowWaModal();
    } else if (!newId) {
      showWaModal.value = false;
    }
  }
);

watch(
  shouldPromptWaGroup,
  (val) => {
    if (val) checkAndShowWaModal();
  },
  { immediate: true }
);

onMounted(() => {
  checkAndShowWaModal();
});
</script>

<template>
  <Teleport to="body">
    <Transition
      enter-active-class="transition duration-250 ease-out"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition duration-200 ease-in"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="showWaModal"
        role="dialog"
        aria-modal="true"
        aria-label="Gabung Grup WA Premium Avenir"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-[#08110D]/65 backdrop-blur-sm p-4"
      >
        <div class="relative w-full max-w-md rounded-2xl border border-brand-border bg-white p-6 text-brand-ink shadow-[0_24px_60px_rgba(0,0,0,0.22)] dark:border-[#5CD69C]/35 dark:bg-[#1C3327] dark:text-[#ECF3EE] dark:shadow-[0_24px_60px_rgba(0,0,0,0.6),0_0_28px_rgba(76,201,141,0.16)]">
          <button
            type="button"
            @click="snoozeWaModal"
            aria-label="Tutup sementara"
            class="absolute top-4 right-4 rounded-lg p-1 text-brand-muted hover:bg-brand-soft hover:text-brand-ink dark:text-[#97AEA1] dark:hover:bg-white/10 dark:hover:text-white transition-colors cursor-pointer"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>

          <div class="flex items-center gap-3 mb-3 pr-6">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-brand-accent/30 bg-brand-soft text-brand-accent dark:border-[#5CD69C]/35 dark:bg-[#14241C] dark:text-[#5CD69C]">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
              </svg>
            </div>
            <div>
              <h3 class="text-base font-bold text-brand-ink dark:text-white leading-tight">Gabung Grup WA Premium Avenir</h3>
              <p class="text-xs font-medium text-brand-link dark:text-[#5CD69C] mt-0.5">Khusus Member Langganan Aktif</p>
            </div>
          </div>

          <p class="text-sm text-brand-muted dark:text-[#B4C8BC] leading-relaxed mb-5">
            Akun Anda sudah aktif. Yuk gabung ke grup WhatsApp eksklusif untuk mendapatkan update riset, diskusi emiten, dan info terbaru langsung dari tim analis Avenir.
          </p>

          <div class="flex flex-col gap-2.5">
            <button
              type="button"
              @click="joinWaGroup"
              class="w-full rounded-xl bg-[#1C3327] hover:bg-[#14261D] text-white dark:bg-[#4CC98D] dark:hover:bg-[#62D89F] dark:text-[#07140D] font-bold py-2.5 px-4 text-sm transition-colors cursor-pointer"
            >
              Gabung Grup WA Sekarang
            </button>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                @click="markAlreadyJoined"
                class="rounded-xl border border-brand-border hover:border-brand-accent bg-transparent text-brand-ink dark:border-[#263F32] dark:hover:border-[#5CD69C]/50 dark:text-[#ECF3EE] py-2 px-3 text-xs font-semibold transition-colors cursor-pointer"
              >
                Saya Sudah Gabung
              </button>
              <button
                type="button"
                @click="snoozeWaModal"
                class="rounded-xl border border-brand-border/70 hover:border-brand-border bg-transparent text-brand-muted hover:text-brand-ink dark:border-[#263F32]/70 dark:hover:border-[#263F32] dark:text-[#97AEA1] dark:hover:text-[#ECF3EE] py-2 px-3 text-xs font-medium transition-colors cursor-pointer"
              >
                Ingatkan Nanti
              </button>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
