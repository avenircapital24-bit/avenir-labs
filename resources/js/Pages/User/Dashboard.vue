<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
  user: Object
});
</script>

<template>
  <Head title="Dashboard User" />

  <AppLayout>
    <div class="py-24 bg-[#090b0a] min-h-screen">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-[#121614] border border-emerald-950/30 overflow-hidden shadow-xl sm:rounded-2xl p-8">
          <div class="flex items-center gap-4 mb-6">
            <div class="w-16 h-16 rounded-full bg-emerald-500/20 text-emerald-500 flex items-center justify-center text-3xl font-bold border border-emerald-500/30">
              {{ user.name.charAt(0) }}
            </div>
            <div>
              <h2 class="text-3xl font-bold text-white">Selamat Datang di Avenir!</h2>
              <p class="text-slate-400 mt-1">Halo {{ user.name }}, Anda login sebagai <span class="text-emerald-400 font-bold uppercase tracking-wider text-xs px-2 py-0.5 bg-emerald-500/10 rounded-full border border-emerald-500/20">{{ (user.role || 'User').replace('_', ' ') }}</span></p>
            </div>
          </div>
          
          <div v-if="user.is_subscriber" class="mt-6 p-6 rounded-xl bg-gradient-to-r from-[#5865F2]/20 to-[#4752C4]/10 border border-[#5865F2]/40 flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-[#5865F2] text-white flex items-center justify-center text-2xl font-bold shadow-lg shadow-[#5865F2]/30">
                💬
              </div>
              <div>
                <h3 class="text-lg font-bold text-white flex items-center gap-2">
                  Komunitas VIP Member Discord
                  <span class="px-2 py-0.5 text-[10px] uppercase font-extrabold bg-[#5865F2] text-white rounded-full">Khusus Subscriber</span>
                </h3>
                <p class="text-xs text-slate-300 mt-1">Gabung ke server Discord eksklusif Avenir untuk diskusi pasar modal, sinyal harian, &amp; tanya jawab langsung bersama Tim Analis.</p>
              </div>
            </div>
            <a 
              href="https://discord.gg/J2YHTNVm" 
              target="_blank" 
              rel="noopener noreferrer" 
              class="px-5 py-2.5 bg-[#5865F2] hover:bg-[#4752C4] text-white font-bold text-sm rounded-lg shadow-md shadow-[#5865F2]/40 transition-all flex items-center gap-2 whitespace-nowrap"
            >
              Gabung Server Discord VIP →
            </a>
          </div>

          <div class="mt-8 border-t border-emerald-950/30 pt-8">
            <h3 class="text-lg font-bold text-white mb-4">Informasi Akun Anda</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-2xl">
              <div class="bg-[#090b0a] border border-emerald-950/30 p-4 rounded-xl flex items-center justify-between">
                <div class="text-xs text-slate-500 font-bold uppercase tracking-widest">Nama Lengkap</div>
                <div class="text-white font-medium">{{ user.name }}</div>
              </div>
              <div class="bg-[#090b0a] border border-emerald-950/30 p-4 rounded-xl flex items-center justify-between">
                <div class="text-xs text-slate-500 font-bold uppercase tracking-widest">Email</div>
                <div class="text-white font-medium">{{ user.email }}</div>
              </div>
              <div class="bg-[#090b0a] border border-emerald-950/30 p-4 rounded-xl flex items-center justify-between">
                <div class="text-xs text-slate-500 font-bold uppercase tracking-widest">Role Akses</div>
                <div class="text-white font-medium capitalize">{{ (user.role || 'User').replace('_', ' ') }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
