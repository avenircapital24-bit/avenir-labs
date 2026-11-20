<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { 
  Mail, 
  ArrowLeft, 
  ArrowRight, 
  Sparkles, 
  Eye, 
  Save, 
  Send, 
  Clock 
} from '@lucide/vue';
import Swal from 'sweetalert2';
import StepHeader from './Components/StepHeader.vue';
import Step1CategoryAndAudience from './Components/Step1CategoryAndAudience.vue';
import Step2ContentEditor from './Components/Step2ContentEditor.vue';
import Step3ReviewSchedule from './Components/Step3ReviewSchedule.vue';
import EmailPreviewModal from './Components/EmailPreviewModal.vue';
import LlmPromptModal from './Components/LlmPromptModal.vue';
import { EMAIL_CATEGORIES, useEmailBlast } from './useEmailBlast';

const props = defineProps({
  emailBlast: {
    type: Object,
    required: true,
  },
  defaultSenderEmail: String,
  defaultSenderName: String,
  brevoQuota: {
    type: Object,
    default: () => ({ credits: null, available: null }),
  },
  userList: {
    type: Array,
    default: () => [],
  },
  subscriberList: {
    type: Array,
    default: () => [],
  },
  publishedArticles: {
    type: Array,
    default: () => [],
  },
  publishedNews: {
    type: Array,
    default: () => [],
  },
  publishedResearch: {
    type: Array,
    default: () => [],
  },
  availableRoles: {
    type: Array,
    default: () => [],
  },
});

const form = useForm({
  _method: 'PUT',
  title: props.emailBlast.title || '',
  mode: props.emailBlast.mode || 'custom_content',
  subject: props.emailBlast.subject || '',
  body_content: props.emailBlast.body_content || '',
  brevo_template_id: props.emailBlast.brevo_template_id || null,
  template_params: props.emailBlast.template_params || {},
  attachments: props.emailBlast.attachments || [],
  sender_name: props.emailBlast.sender_name || props.defaultSenderName || 'Avenir Newsletter',
  sender_email: props.emailBlast.sender_email || props.defaultSenderEmail || 'newsletter@avenirresearch.web.id',
  target_type: props.emailBlast.target_type || 'all_users',
  target_criteria: props.emailBlast.target_criteria || {
    statuses: ['active', 'trial'],
    roles: ['user', 'subscriber', 'mitra'],
    selected_emails: [],
    raw_emails: '',
  },
  scheduled_at: props.emailBlast.scheduled_at ? props.emailBlast.scheduled_at.slice(0, 16) : '',
  action: 'save_draft',
});

const isBrevoQuotaEmpty = computed(() => props.brevoQuota?.available === false);

const {
  currentStep,
  selectedCategory,
  selectedTemplateId,
  currentCategoryObject,
  currentCategoryTemplate,
  templatesForSelectedCategory,
  categoryPublishedItems,
  liveSpamScore,
  estimatedAudienceCount,
  renderedPreviewHtml,
  isPreviewModalOpen,
  isPromptModalOpen,
  selectCategory,
  selectTemplate,
  selectPublication,
  reloadCategoryTemplate,
} = useEmailBlast({ props, form, isEdit: true });

const submitForm = (actionType) => {
  form.action = actionType;

  if (actionType === 'send_now' && isBrevoQuotaEmpty.value) {
    Swal.fire({
      icon: 'error',
      title: 'Kuota Email Habis',
      text: 'Kuota pengiriman email Brevo sudah habis. Simpan sebagai draf atau jadwalkan setelah kuota tersedia.',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    return;
  }

  if (actionType === 'send_now' && (!form.subject || !form.body_content)) {
    Swal.fire({
      icon: 'warning',
      title: 'Konten Belum Lengkap',
      text: 'Harap isi subjek dan konten email sebelum melakukan broadcast.',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    return;
  }

  if (actionType === 'send_now') {
    Swal.fire({
      title: 'Konfirmasi Pengiriman Broadcast',
      text: `Email akan segera dikirim ke sekitar ${estimatedAudienceCount.value} penerima. Lanjutkan?`,
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Ya, Kirim Sekarang',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#10b981',
      cancelButtonColor: '#ef4444',
      background: '#121815',
      color: '#ffffff'
    }).then((result) => {
      if (result.isConfirmed) {
        form.post(route('admin.email-blasts.update', props.emailBlast.id), {
          preserveScroll: true,
          onError: (errors) => {
            Swal.fire({
              icon: 'error',
              title: errors.brevo_quota ? 'Kuota Email Habis' : 'Gagal Memproses',
              text: errors.brevo_quota || 'Terjadi kesalahan validasi atau sistem.',
              background: '#121815',
              color: '#ffffff',
              confirmButtonColor: '#10b981'
            });
          }
        });
      }
    });
    return;
  }

  form.post(route('admin.email-blasts.update', props.emailBlast.id), {
    preserveScroll: true,
    onError: () => {
      Swal.fire({
        icon: 'error',
        title: 'Gagal Menyimpan',
        text: 'Periksa kembali data yang dimasukkan.',
        background: '#121815',
        color: '#ffffff',
        confirmButtonColor: '#10b981'
      });
    }
  });
};
</script>

<template>
  <AdminLayout>
    <Head title="Edit Siaran Email - Avenir Research" />

    <div class="space-y-6 pb-20">
      <!-- Top Title Bar -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight flex items-center gap-2.5">
            <Mail class="w-6 h-6 text-emerald-400" />
            <span>Edit Siaran Email: {{ $formatEditorialTitle(emailBlast.title) }}</span>
          </h1>
          <p class="text-xs text-gray-400 mt-1">Perbarui konfigurasi pesan, evaluasi deliverability spam score, dan jadwalkan pengiriman.</p>
        </div>

        <!-- Top Action Buttons -->
        <div class="flex items-center gap-2.5 flex-wrap sm:flex-nowrap shrink-0">
          <Link 
            :href="route('admin.email-blasts.index')" 
            class="px-4 py-2 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition"
          >
            <ArrowLeft class="w-4 h-4 text-gray-400" />
            <span>Kembali ke Daftar Siaran</span>
          </Link>

          <button 
            type="button" 
            @click="isPreviewModalOpen = true"
            class="px-4 py-2 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition cursor-pointer"
          >
            <Eye class="w-4 h-4 text-emerald-400" />
            <span>Simulasi Pratinjau Inbox</span>
          </button>
        </div>
      </div>

      <!-- Step Wizard Navigation Header -->
      <StepHeader 
        :currentStep="currentStep" 
        @goToStep="(s) => currentStep = s" 
      />

      <!-- Step 1: Tujuan & Kategori & Target Audiens -->
      <Step1CategoryAndAudience 
        v-if="currentStep === 1"
        :form="form"
        :emailCategories="EMAIL_CATEGORIES"
        v-model:selectedCategory="selectedCategory"
        :currentCategoryObject="currentCategoryObject"
        :userList="userList"
        :subscriberList="subscriberList"
        :availableRoles="availableRoles"
        :estimatedAudienceCount="estimatedAudienceCount"
        @selectCategory="selectCategory"
        @nextStep="currentStep = 2"
      />

      <!-- Step 2: Konten & Editor -->
      <Step2ContentEditor 
        v-if="currentStep === 2"
        :form="form"
        :selectedCategory="selectedCategory"
        :selectedTemplateId="selectedTemplateId"
        :currentCategoryObject="currentCategoryObject"
        :currentCategoryTemplate="currentCategoryTemplate"
        :categoryPublishedItems="categoryPublishedItems"
        :spamReport="liveSpamScore"
        :renderedPreviewHtml="renderedPreviewHtml"
        @selectPublication="selectPublication"
        @selectTemplate="selectTemplate"
        @reloadCategoryTemplate="reloadCategoryTemplate"
        @openPromptModal="isPromptModalOpen = true"
        @openPreviewModal="isPreviewModalOpen = true"
      />

      <!-- Step 3: Jadwal & Kirim -->
      <Step3ReviewSchedule 
        v-if="currentStep === 3"
        :form="form"
        :currentCategoryObject="currentCategoryObject"
        :estimatedAudienceCount="estimatedAudienceCount"
        :spamReport="liveSpamScore"
        :processing="form.processing"
        :isEditMode="true"
        :brevoQuota="brevoQuota"
        @submitForm="submitForm"
      />

      <!-- Floating Bottom Stepper Footer -->
      <div class="fixed bottom-0 left-0 right-0 z-40 bg-[#0e1411]/95 border-t border-[#1f2e26] backdrop-blur-md px-6 py-3.5 shadow-2xl">
        <div class="max-w-7xl mx-auto flex items-center justify-between">
          <div>
            <button 
              v-if="currentStep > 1" 
              type="button" 
              @click="currentStep--"
              class="px-4 py-2 bg-[#121815] hover:bg-gray-800 text-gray-300 rounded-xl text-xs font-semibold flex items-center gap-1.5 border border-[#1f2e26] transition cursor-pointer"
            >
              <ArrowLeft class="w-4 h-4" />
              <span>Sebelumnya</span>
            </button>
            <Link 
              v-else 
              :href="route('admin.email-blasts.index')"
              class="px-4 py-2 bg-[#121815] hover:bg-gray-800 text-gray-400 hover:text-white rounded-xl text-xs font-semibold inline-flex items-center gap-1.5 border border-[#1f2e26] transition"
            >
              <span>Batal</span>
            </Link>
          </div>

          <div class="flex items-center gap-2.5">
            <button 
              type="button" 
              @click="submitForm('save_draft')"
              :disabled="form.processing"
              class="px-4 py-2 bg-[#090d0b] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-xl text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer disabled:opacity-50"
            >
              <Save class="w-3.5 h-3.5 text-gray-400" />
              <span>Simpan Perubahan</span>
            </button>

            <button 
              v-if="currentStep < 3" 
              type="button" 
              @click="currentStep++"
              class="px-5 py-2 bg-emerald-500 hover:bg-emerald-400 text-[#06120d] rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-lg shadow-emerald-500/10 transition cursor-pointer"
            >
              <span>Lanjut ke {{ currentStep === 1 ? 'Konten & Editor' : 'Jadwal & Review' }}</span>
              <ArrowRight class="w-4 h-4" />
            </button>

            <button 
              v-else 
              type="button" 
              @click="submitForm(form.scheduled_at ? 'schedule' : 'send_now')"
              :disabled="form.processing || (!form.scheduled_at && isBrevoQuotaEmpty)"
              class="px-5 py-2 bg-emerald-500 hover:bg-emerald-400 text-[#06120d] rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-lg shadow-emerald-500/10 transition cursor-pointer disabled:opacity-50"
            >
              <component :is="form.scheduled_at ? Clock : Send" class="w-4 h-4" />
              <span>{{ form.scheduled_at ? 'Jadwalkan Siaran' : 'Kirim Siaran Sekarang' }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Modals -->
      <EmailPreviewModal 
        :isOpen="isPreviewModalOpen"
        :subject="form.subject"
        :senderName="form.sender_name"
        :senderEmail="form.sender_email"
        :renderedHtml="renderedPreviewHtml"
        @close="isPreviewModalOpen = false"
      />

      <LlmPromptModal 
        :isOpen="isPromptModalOpen"
        :currentCategory="currentCategoryObject"
        :currentSubject="form.subject"
        @close="isPromptModalOpen = false"
      />
    </div>
  </AdminLayout>
</template>
