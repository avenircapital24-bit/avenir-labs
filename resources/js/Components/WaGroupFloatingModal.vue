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
        class="fixed inset-0 z-[100] flex items-center justify-center bg-[#070e0b]/60 backdrop-blur-sm p-4"
      >
        <div class="relative w-full max-w-md rounded-2xl border border-emerald-400/35 bg-[#1C3327] p-6 text-white shadow-[0_24px_60px_rgba(0,0,0,0.6),0_0_28px_rgba(16,185,129,0.18)]">
          <button
            type="button"
            @click="snoozeWaModal"
            aria-label="Tutup sementara"
            class="absolute top-4 right-4 rounded-lg p-1 text-gray-400 hover:bg-white/10 hover:text-white transition-colors cursor-pointer"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>

          <div class="flex items-center gap-3 mb-3 pr-6">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 border border-emerald-500/35 text-emerald-400">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
              </svg>
            </div>
            <div>
              <h3 class="text-base font-bold text-white leading-tight">Gabung Grup WA Premium Avenir</h3>
              <p class="text-xs font-medium text-emerald-400 mt-0.5">Khusus Member Langganan Aktif</p>
            </div>
          </div>

          <p class="text-sm text-gray-300 leading-relaxed mb-5">
            Akun Anda sudah aktif. Yuk gabung ke grup WhatsApp eksklusif untuk mendapatkan update riset, diskusi emiten, dan info terbaru langsung dari tim analis Avenir.
          </p>

          <div class="flex flex-col gap-2.5">
            <button
              type="button"
              @click="joinWaGroup"
              class="w-full rounded-xl bg-emerald-500 hover:bg-emerald-400 text-black font-bold py-2.5 px-4 text-sm transition-colors cursor-pointer"
            >
              Gabung Grup WA Sekarang
            </button>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                @click="markAlreadyJoined"
                class="rounded-xl border border-gray-700 hover:border-gray-500 bg-transparent text-gray-300 hover:text-white py-2 px-3 text-xs font-semibold transition-colors cursor-pointer"
              >
                Saya Sudah Gabung
              </button>
              <button
                type="button"
                @click="snoozeWaModal"
                class="rounded-xl border border-gray-800 hover:border-gray-600 bg-transparent text-gray-400 hover:text-gray-200 py-2 px-3 text-xs font-medium transition-colors cursor-pointer"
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
