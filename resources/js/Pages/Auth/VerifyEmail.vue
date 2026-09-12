<script setup>
import { computed, onMounted, watch } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

const props = defineProps({
    status: {
        type: String,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast('success', 'Email Terkirim!', 'Link aktivasi telah dikirim ke ' + (user.value?.email || 'email Anda') + '.');
        },
    });
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);

const showToast = (icon, title, text) => {
    Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
        background: '#121614',
        color: '#f1f5f9',
        customClass: {
            popup: 'border border-emerald-500/30 rounded-2xl shadow-2xl',
        },
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer);
            toast.addEventListener('mouseleave', Swal.resumeTimer);
        }
    }).fire({
        icon: icon,
        title: title || (icon === 'success' ? 'Berhasil' : 'Pemberitahuan'),
        text: text
    });
};

onMounted(() => {
    if (page.props.flash?.success) {
        showToast('success', 'Pendaftaran Berhasil!', page.props.flash.success);
    } else if (verificationLinkSent.value) {
        showToast('success', 'Email Terkirim!', 'Link aktivasi baru telah dikirim ke ' + (user.value?.email || 'email Anda') + '.');
    }
});

watch(() => page.props.flash?.success, (newSuccess) => {
    if (newSuccess) {
        showToast('success', 'Berhasil', newSuccess);
    }
});
</script>

<template>
    <GuestLayout>
        <Head title="Aktivasi Akun Email — Research Avenir" />

        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 mb-4 shadow-lg shadow-emerald-500/5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
            </div>
            <h2 class="text-2xl font-bold text-white tracking-tight">Aktivasi Akun Anda</h2>
            <p class="mt-2 text-sm text-slate-400 leading-relaxed max-w-sm mx-auto">
                Terima kasih telah bergabung di Research Avenir. Silakan selesaikan aktivasi email sebelum melanjutkan.
            </p>
        </div>

        <!-- Notification Banner when Link is Sent -->
        <div
            v-if="verificationLinkSent"
            class="mb-5 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-xs sm:text-sm font-medium text-emerald-300 flex items-start gap-3 animate-fade-in"
        >
            <svg class="w-5 h-5 text-emerald-400 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                <span class="font-bold text-white">Tautan Aktivasi Berhasil Dikirim!</span>
                <p class="mt-0.5 text-emerald-400/90 text-xs">
                    Link aktivasi telah dikirim ke <strong class="text-white">{{ user?.email }}</strong>. Silakan periksa inbox Anda.
                </p>
            </div>
        </div>

        <!-- Initial State Instruction Box -->
        <div 
            v-else 
            class="mb-5 p-4 rounded-xl bg-slate-900/70 border border-emerald-950/40 text-xs sm:text-sm text-slate-300 leading-relaxed text-center"
        >
            Akun Anda terdaftar dengan email: <strong class="text-emerald-400 font-semibold">{{ user?.email }}</strong>.<br />
            Silakan klik tombol <strong class="text-white">Kirim Email Aktivasi</strong> di bawah untuk mengirimkan tautan verifikasi.
        </div>

        <!-- Action Form -->
        <form @submit.prevent="submit" class="mt-6">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                <PrimaryButton
                    class="w-full sm:w-auto justify-center !py-3.5 !px-6 !bg-gradient-to-r !from-emerald-500 !to-teal-600 hover:!from-emerald-600 hover:!to-teal-700 !text-white !font-bold !text-xs !uppercase !tracking-wider !rounded-xl !shadow-lg !shadow-emerald-500/20 transition-all transform hover:-translate-y-0.5 cursor-pointer"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    <span v-if="form.processing" class="inline-flex items-center gap-2">
                        <svg class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Mengirim...
                    </span>
                    <span v-else-if="verificationLinkSent" class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Kirim Ulang Email Aktivasi
                    </span>
                    <span v-else class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        Kirim Email Aktivasi
                    </span>
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="text-xs font-semibold text-slate-400 hover:text-rose-400 transition-colors py-2 px-3 rounded-lg hover:bg-slate-900"
                >
                    Keluar / Logout
                </Link>
            </div>
        </form>

        <!-- Spam / Promotions Guidance Tip Box -->
        <div class="mt-8 p-4 rounded-2xl bg-[#0e1210] border border-emerald-950/50 text-left text-xs text-slate-300 leading-relaxed shadow-xl">
            <div class="flex items-start gap-3">
                <div class="w-7 h-7 rounded-lg bg-amber-500/10 border border-amber-500/20 text-amber-400 flex items-center justify-center shrink-0 mt-0.5 text-xs font-bold">
                    💡
                </div>
                <div class="space-y-1.5 flex-1">
                    <h4 class="font-bold text-slate-100 text-xs tracking-wide flex items-center gap-1.5">
                        Tidak Menemukan Email di Inbox Utama?
                    </h4>
                    <ul class="list-disc pl-4 space-y-1 text-slate-400 text-[11px] leading-relaxed">
                        <li>
                            Silakan periksa folder <strong class="text-amber-300 font-semibold">Spam</strong>, <strong class="text-amber-300 font-semibold">Junk</strong>, atau tab <strong class="text-amber-300 font-semibold">Promosi (Promotions)</strong>.
                        </li>
                        <li>
                            Buka email tersebut dan klik tombol <strong class="text-emerald-400 font-semibold">"Laporkan Bukan Spam" / "Report Not Spam"</strong> agar link aktivasi dapat diklik serta laporan riset dan notifikasi berikutnya selalu masuk ke Inbox utama Anda.
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </GuestLayout>
</template>
