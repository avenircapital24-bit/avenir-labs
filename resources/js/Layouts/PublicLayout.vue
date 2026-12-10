<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import WaGroupFloatingModal from '@/Components/WaGroupFloatingModal.vue';

defineProps({
  active: {
    type: String,
    default: '',
  },
  showMarketStrip: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
</script>

<template>
  <div class="avenir-v2 public-shell min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased selection:bg-brand-emerald selection:text-white">
    <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" :active="active" @auth-request="openAuth" />
    <NewMarketStrip v-if="showMarketStrip" />
    <main id="public-main" tabindex="-1" class="min-h-[60dvh] bg-brand-paper">
      <slot />
    </main>
    <Footer />
    <WaGroupFloatingModal />
  </div>
</template>
