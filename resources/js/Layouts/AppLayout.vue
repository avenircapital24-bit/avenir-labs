<script setup>
import { ref, onMounted } from 'vue';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';
import AuthModal from '@/Components/AuthModal.vue';
import WaGroupFloatingModal from '@/Components/WaGroupFloatingModal.vue';

const isSidebarCollapsed = ref(false);

onMounted(() => {
    try {
        const saved = localStorage.getItem('avenir_sidebar_collapsed');
        if (saved !== null) {
            isSidebarCollapsed.value = saved === 'true';
        }
    } catch (e) {}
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

    <!-- WA Premium Group Floating Prompt -->
    <WaGroupFloatingModal />
  </div>
</template>
