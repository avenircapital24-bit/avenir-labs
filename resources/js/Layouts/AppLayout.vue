<script setup>
import { ref, onMounted, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';
import AuthModal from '@/Components/AuthModal.vue';

const WA_GROUP_URL = 'https://chat.whatsapp.com/FIlXOsCcXkc6DTMSKU3wmT';
const page = usePage();
const showWaModal = ref(false);
const isSidebarCollapsed = ref(false);

const shouldPromptWaGroup = computed(() => {
    const auth = page.props?.auth;
    if (!auth?.user || !auth.isPaidSubscriber || auth.isTrial) return false;
    if (auth.user.wa_group_joined_at) return false;
    return true;
});

const trackWaJoined = async () => {
    try {
        localStorage.setItem('avn_wa_group_joined', '1');
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        await fetch('/wa-group/track', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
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

const snoozeWaModal = () => {
    try { sessionStorage.setItem('avn_wa_modal_snoozed', '1'); } catch (e) {}
    showWaModal.value = false;
};

const checkAndShowWaModal = () => {
    try {
        const snoozed = sessionStorage.getItem('avn_wa_modal_snoozed') === '1';
        const localJoined = localStorage.getItem('avn_wa_group_joined') === '1';
        if (shouldPromptWaGroup.value && !snoozed && !localJoined) {
            showWaModal.value = true;
        }
    } catch (e) {}
};

watch(shouldPromptWaGroup, (val) => {
    if (val) checkAndShowWaModal();
});

onMounted(() => {
    try {
        const saved = localStorage.getItem('avenir_sidebar_collapsed');
        if (saved !== null) {
            isSidebarCollapsed.value = saved === 'true';
        }
    } catch (e) {}
    checkAndShowWaModal();
});

const toggleCollapse = () => {
    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    try {
        localStorage.setItem('avenir_sidebar_collapsed', isSidebarCollapsed.value ? 'true' : 'false');
    } catch (e) {}
};
</script>

<template>
  <div class="min-h-screen bg-[var(--brand-paper)] text-[var(--brand-ink)] font-sans antialiased relative overflow-x-clip">
    <!-- Navbar Component contains Sidebar (persistent on desktop lg:, drawer overlay on mobile) & Top Sticky Header -->
    <Navbar 
      :is-sidebar-collapsed="isSidebarCollapsed" 
      @toggle-collapse="toggleCollapse"
    />

    <!-- Main Content Wrapper (Pushed right on desktop to accommodate persistent sidebar) -->
    <div 
      :class="[
        isSidebarCollapsed ? 'lg:pl-20' : 'lg:pl-72',
        'flex flex-col min-h-screen transition-all duration-300 ease-in-out'
      ]"
    >
      <!-- Page Content -->
      <main class="flex-1 bg-[var(--brand-paper)] min-w-0 w-full">
        <slot />
      </main>

      <Footer />
    </div>

    <!-- Global Auth Modal -->
    <AuthModal />

    <!-- WA Premium Group Invite Modal -->
    <div
      v-if="showWaModal"
      class="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 backdrop-blur-sm p-4"
    >
      <div class="w-full max-w-md rounded-2xl border border-emerald-500/30 bg-[#0d1410] p-6 text-white shadow-2xl">
        <div class="flex items-center gap-3 mb-3">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-400">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
            </svg>
          </div>
          <div>
            <h3 class="text-base font-bold text-white">Gabung Grup WA Premium Avenir</h3>
            <p class="text-xs text-emerald-400">Khusus Member Aktif</p>
          </div>
        </div>

        <p class="text-sm text-gray-300 leading-relaxed mb-5">
          Akun Anda sudah aktif sebagai member berlangganan. Yuk gabung ke grup WhatsApp eksklusif untuk mendapatkan update riset, diskusi emiten, dan informasi terbaru langsung dari tim analis Avenir.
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
  </div>
</template>
