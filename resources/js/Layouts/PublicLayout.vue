<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import Navbar from '@/Components/V2/Navbar.vue';

defineProps({
    active: { type: String, default: '' },
    showMarketStrip: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};
</script>

<template>
    <div class="public-layout">
        <a class="public-skip-link" href="#public-content">Lewati ke konten utama</a>
        <Navbar :user="user" :active="active" @auth-request="openAuth" />
        <NewMarketStrip v-if="showMarketStrip" />
        <div id="public-content" class="public-layout__content" tabindex="-1">
            <slot />
        </div>
        <Footer />
    </div>
</template>
