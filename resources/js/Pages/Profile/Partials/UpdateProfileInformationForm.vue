<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const isEmailVerified = computed(() => {
    return !!(user.email_verified_at || user.has_verified_email);
});

const form = useForm({
    name: user.name,
    email: user.email,
    photo: null,
});

const photoPreview = ref(null);

const updatePhotoPreview = (e) => {
    const file = e.target.files[0];
    if (!file) return;

    form.photo = file;
    const reader = new FileReader();
    reader.onload = (e) => {
        photoPreview.value = e.target.result;
    };
    reader.readAsDataURL(file);
};
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-bold text-white">
                Informasi Profil
            </h2>

            <p class="mt-1 text-sm text-slate-400">
                Perbarui informasi identitas profil dan foto akun Anda.
            </p>
        </header>

        <form
            @submit.prevent="form.post(route('profile.update'), { forceFormData: true, preserveScroll: true })"
            class="mt-6 space-y-6"
        >
            <!-- Profile Photo -->
            <div class="col-span-1 md:col-span-2 flex flex-col items-start gap-4">
                <InputLabel for="photo" value="Foto Profil" />
                
                <div class="flex items-center gap-4">
                    <!-- Current Profile Photo -->
                    <div v-show="!photoPreview" class="mt-2 relative h-20 w-20 rounded-full overflow-hidden border-2 border-emerald-500/30">
                        <img :src="user.profile_photo_url" :alt="user.name" class="rounded-full h-full w-full object-cover">
                    </div>

                    <!-- New Profile Photo Preview -->
                    <div v-show="photoPreview" class="mt-2 relative h-20 w-20 rounded-full overflow-hidden border-2 border-emerald-500/30">
                        <span class="block rounded-full w-full h-full bg-cover bg-no-repeat bg-center"
                              :style="'background-image: url(\'' + photoPreview + '\');'">
                        </span>
                    </div>

                    <div>
                        <input
                            ref="photoInput"
                            type="file"
                            class="hidden"
                            accept="image/*"
                            @change="updatePhotoPreview"
                        >
                        
                        <button
                            type="button"
                            class="inline-flex items-center px-4 py-2 bg-emerald-600/10 border border-emerald-500 text-emerald-400 rounded-xl font-bold text-xs tracking-wider shadow-sm hover:bg-emerald-600/20 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 disabled:opacity-25 transition ease-in-out duration-150 cursor-pointer"
                            @click="$refs.photoInput.click()"
                        >
                            Pilih Foto Baru
                        </button>
                        
                        <InputError class="mt-2" :message="form.errors.photo" />
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <InputLabel for="name" value="Nama Lengkap" />

                    <TextInput
                        id="name"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.name"
                        required
                        autofocus
                        autocomplete="name"
                    />

                    <InputError class="mt-2" :message="form.errors.name" />
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <InputLabel for="email" value="Alamat Email" />
                        <span v-if="isEmailVerified" class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-400 bg-emerald-500/10 border border-emerald-500/30 px-2 py-0.5 rounded-full">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            Terverifikasi
                        </span>
                        <span v-else class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-400 bg-amber-500/10 border border-amber-500/30 px-2 py-0.5 rounded-full">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4m0 4h.01"/></svg>
                            Belum Diaktivasi
                        </span>
                    </div>

                    <TextInput
                        id="email"
                        type="email"
                        class="mt-1 block w-full opacity-60 cursor-not-allowed bg-slate-900 border-slate-800"
                        v-model="form.email"
                        required
                        autocomplete="username"
                        disabled
                    />

                    <InputError class="mt-2" :message="form.errors.email" />
                </div>
            </div>

            <!-- Unverified Email Alert Box -->
            <div v-if="!isEmailVerified" class="p-4 rounded-2xl bg-amber-500/10 border border-amber-500/20 text-xs sm:text-sm text-amber-200">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 text-amber-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <div class="space-y-2 flex-1">
                        <div class="font-bold text-amber-300">Email Anda Belum Diaktivasi</div>
                        <p class="text-amber-200/80 text-xs leading-relaxed">
                            Akun Anda belum menyelesaikan verifikasi email. Silakan klik tombol di bawah untuk mendapatkan tautan aktivasi ke inbox Anda.
                        </p>
                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <Link
                                :href="route('verification.send')"
                                method="post"
                                as="button"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs rounded-lg transition-colors shadow-sm cursor-pointer"
                            >
                                {{ status === 'verification-link-sent' ? 'Kirim Ulang Email Aktivasi' : 'Kirim Email Aktivasi' }}
                            </Link>
                        </div>
                        <div
                            v-show="status === 'verification-link-sent'"
                            class="mt-2 text-xs font-medium text-emerald-400 flex items-center gap-1.5"
                        >
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Link aktivasi baru berhasil dikirim ke email Anda! Cek folder Inbox atau Spam (lalu klik "Laporkan Bukan Spam").
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Simpan Perubahan</PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-emerald-400 font-medium"
                    >
                        ✓ Profil berhasil diperbarui.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
