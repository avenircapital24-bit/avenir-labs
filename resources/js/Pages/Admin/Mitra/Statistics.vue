<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Download, ArrowLeft, FileText, BookOpen, Wallet, CircleCheck, Clock3, Edit3, X } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps({
  mitra: Object,
  period: Object,
  summary: Object,
  works: Array,
  batches: Array,
});

const from = ref(props.period?.from || '');
const to = ref(props.period?.to || '');
const targetPayoutDate = ref('');
const isEvaluationModalOpen = ref(false);
const isPayoutModalOpen = ref(false);
const payoutForm = useForm({
  transfer_reference: '',
  proof: null,
});
const evaluationForm = ref({
  content_type: '',
  content_id: null,
  title: '',
  published_at: '',
  publication_url: '',
  accuracy_score: 0,
  analysis_score: 0,
  originality_score: 0,
  presentation_score: 0,
  qc_status: 'draft',
  quality_gate_pass: true,
  strength: '',
  improvement: '',
});

const formatRupiah = (number) => new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  minimumFractionDigits: 0,
}).format(number || 0);

const formatDate = (value) => value
  ? new Date(value).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
  : '-';

const exportUrl = computed(() => {
    const url = route('admin.mitra.statistics.pdf', props.mitra.id);
    const params = new URLSearchParams();

    if (props.period?.from) {
        params.set('from', props.period.from);
    }

    if (props.period?.to) {
        params.set('to', props.period.to);
    }

    if (targetPayoutDate.value) {
        params.set('target_payout_date', targetPayoutDate.value);
    }

    const query = params.toString();

    return query ? `${url}?${query}` : url;
});

const canPayout = computed(() => (
  !from.value && !to.value && props.summary.eligible_for_payout && Number(props.summary.unpaid_honor) > 0
));

const honorEligibility = computed(() => props.summary?.honor_eligibility ?? null);

const criteriaList = computed(() => {
    const criteria = honorEligibility.value?.criteria;

    if (!criteria) {
        return [];
    }

    return [
        {
            key: 'research_three',
            label: criteria.research_three?.label || '3 riset dalam',
            progress: `${criteria.research_three?.actual ?? 0}/${criteria.research_three?.required ?? 3} riset`,
            passed: Boolean(criteria.research_three?.passed),
        },
        {
            key: 'article_ten',
            label: criteria.article_ten?.label || '10 artikel dalam',
            progress: `${criteria.article_ten?.actual ?? 0}/${criteria.article_ten?.required ?? 10} artikel`,
            passed: Boolean(criteria.article_ten?.passed),
        },
        {
            key: 'research_article_combo',
            label: criteria.research_article_combo?.label || '2 riset + 6 artikel',
            progress: `${criteria.research_article_combo?.actual_research ?? 0}/${criteria.research_article_combo?.required_research ?? 2} riset + ${criteria.research_article_combo?.actual_article ?? 0}/${criteria.research_article_combo?.required_article ?? 6} artikel`,
            passed: Boolean(criteria.research_article_combo?.passed),
        },
    ];
});

function applyFilter() {
  router.get(route('admin.mitra.statistics', props.mitra.id), {
    from: from.value || undefined,
    to: to.value || undefined,
  }, { preserveState: true, preserveScroll: true });
}

function resetFilter() {
  from.value = '';
  to.value = '';
  applyFilter();
}

function openEvaluation(work) {
  evaluationForm.value = {
    content_type: work.content_type,
    content_id: work.content_id,
    title: work.title,
    published_at: work.published_at ? work.published_at.substring(0, 10) : '',
    publication_url: work.publication_url || '',
    accuracy_score: work.accuracy_score ?? 0,
    analysis_score: work.analysis_score ?? 0,
    originality_score: work.originality_score ?? 0,
    presentation_score: work.presentation_score ?? 0,
    qc_status: work.qc_status === 'unreviewed' ? 'draft' : work.qc_status,
    quality_gate_pass: work.quality_gate_pass ?? true,
    strength: work.strength || '',
    improvement: work.improvement || '',
  };
  isEvaluationModalOpen.value = true;
}

function closeEvaluation() {
  isEvaluationModalOpen.value = false;
}

function saveEvaluation() {
  router.put(route(
    'admin.mitra.evaluation.update',
    {
      id: props.mitra.id,
      contentType: evaluationForm.value.content_type,
      contentId: evaluationForm.value.content_id,
    }
  ), evaluationForm.value, {
    preserveScroll: true,
    onSuccess: () => {
      closeEvaluation();
      router.reload({ only: ['mitra', 'period', 'summary', 'works', 'batches'] });
    }
  });
}

function openPayout() {
  payoutForm.reset();
  payoutForm.clearErrors();
  isPayoutModalOpen.value = true;
}

function closePayout() {
  if (payoutForm.processing) return;
  isPayoutModalOpen.value = false;
  payoutForm.reset();
  payoutForm.clearErrors();
}

function selectPayoutProof(event) {
  payoutForm.proof = event.target.files?.[0] || null;
}

function submitPayout() {
  payoutForm.post(route('admin.mitra.payouts.store', props.mitra.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isPayoutModalOpen.value = false;
      payoutForm.reset();
      router.reload({ only: ['mitra', 'period', 'summary', 'works', 'batches'] });
    },
  });
}
</script>

<template>
  <Head :title="`Statistik ${mitra.name}`" />

  <AdminLayout>
    <div class="space-y-4 pb-12">
      <div class="flex flex-col gap-4 border-b border-emerald-950/30 pb-5 md:flex-row md:items-end md:justify-between">
        <div>
          <Link :href="route('admin.mitra.index')" class="mb-3 inline-flex items-center gap-2 text-xs font-bold text-slate-400 transition-colors hover:text-emerald-400">
            <ArrowLeft class="h-4 w-4" />
            Kembali ke Mitra Analis
          </Link>
          <h2 class="flex items-center gap-2 text-2xl font-extrabold tracking-tight text-white">
            <FileText class="h-6 w-6 text-emerald-400" />
            Statistik {{ mitra.name }}
          </h2>
          <p class="mt-1 text-sm text-slate-400">
            Evaluasi karya, pendapatan QC, dan status pencairan mitra.
          </p>
        </div>

        <a
          :href="exportUrl"
          class="inline-flex items-center justify-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-sm font-bold text-emerald-400 transition-all hover:border-emerald-400 hover:bg-emerald-500 hover:text-white"
        >
          <Download class="h-4 w-4" />
          Unduh PDF
        </a>
      </div>

      <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-4">
        <div class="flex flex-col gap-3 md:flex-row md:items-end">
          <div class="grid flex-1 grid-cols-1 gap-3 md:grid-cols-3">
            <div>
              <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-500">Dari tanggal</label>
              <input v-model="from" type="date" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-3 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-500">Sampai tanggal</label>
              <input v-model="to" type="date" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-3 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-500">Target pencairan PDF</label>
              <input v-model="targetPayoutDate" type="date" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-3 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
              <p class="mt-1 text-[11px] text-slate-500">
                Hanya dipakai saat Unduh PDF. Jika kosong, PDF menampilkan -.
              </p>
            </div>
          </div>
          <div class="flex gap-2">
            <button @click="applyFilter" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500">Terapkan</button>
            <button @click="resetFilter" class="rounded-xl border border-slate-700 px-4 py-2 text-sm font-bold text-slate-400 hover:text-white">Semua Periode</button>
          </div>
        </div>

        <div v-if="isEvaluationModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
          <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" @click="closeEvaluation"></div>
          <div class="relative max-h-[92vh] w-full max-w-3xl overflow-hidden rounded-2xl border border-emerald-950/50 bg-[#121614] shadow-2xl">
            <div class="flex items-center justify-between border-b border-emerald-950/30 p-5">
              <div>
                <h3 class="text-lg font-bold text-white">Penilaian QC Karya</h3>
                <p class="mt-1 max-w-xl truncate text-xs text-slate-500">{{ evaluationForm.title }}</p>
              </div>
              <button @click="closeEvaluation" class="text-slate-400 hover:text-white"><X class="h-5 w-5" /></button>
            </div>

            <div class="max-h-[calc(92vh-140px)] overflow-y-auto p-5">
              <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Judul</label>
                  <input v-model="evaluationForm.title" type="text" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Tanggal terbit</label>
                  <input v-model="evaluationForm.published_at" type="date" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">URL publikasi</label>
                  <input v-model="evaluationForm.publication_url" type="url" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                </div>
                <div v-for="field in [
                  { key: 'accuracy_score', label: 'Akurasi data & sumber (30%)' },
                  { key: 'analysis_score', label: 'Kedalaman analisis (30%)' },
                  { key: 'originality_score', label: 'Originalitas temuan (25%)' },
                  { key: 'presentation_score', label: 'Struktur & penyajian (15%)' },
                ]" :key="field.key">
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">{{ field.label }}</label>
                  <input v-model.number="evaluationForm[field.key]" type="number" min="0" max="100" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Status QC</label>
                  <select v-model="evaluationForm.qc_status" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="draft">Draft / Belum dinilai</option>
                    <option value="revisions_requested">Revisi diminta</option>
                    <option value="approved">Disetujui</option>
                    <option value="rejected">Ditolak</option>
                  </select>
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Quality gate</label>
                  <select v-model="evaluationForm.quality_gate_pass" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option :value="true">Lolos quality gate</option>
                    <option :value="false">Gagal quality gate</option>
                  </select>
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Kekuatan</label>
                  <textarea v-model="evaluationForm.strength" rows="3" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none"></textarea>
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Perbaikan</label>
                  <textarea v-model="evaluationForm.improvement" rows="3" class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none"></textarea>
                </div>
              </div>
            </div>

            <div class="flex justify-end gap-3 border-t border-emerald-950/30 p-5">
              <button @click="closeEvaluation" class="rounded-xl px-4 py-2 text-sm font-bold text-slate-400 hover:text-white">Batal</button>
              <button @click="saveEvaluation" class="rounded-xl bg-emerald-600 px-5 py-2 text-sm font-bold text-white hover:bg-emerald-500">Simpan Evaluasi</button>
            </div>
          </div>
        </div>
      </div>

      <div v-if="isPayoutModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <button type="button" class="absolute inset-0 bg-black/70 backdrop-blur-sm" aria-label="Tutup dialog" @click="closePayout"></button>
        <form @submit.prevent="submitPayout" class="relative w-full max-w-lg rounded-2xl border border-emerald-950/50 bg-[#121614] p-5 shadow-2xl">
          <div class="mb-4 flex items-start justify-between gap-4">
            <div>
              <h3 class="text-lg font-bold text-white">Catat Pencairan Honor</h3>
              <p class="mt-1 text-sm leading-relaxed text-slate-400">
                Pastikan transfer sudah dilakukan. {{ summary.count_since_last_batch }} karya yang sudah disetujui dan belum dibayar akan dibayar sebesar {{ formatRupiah(summary.unpaid_honor) }}.
              </p>
            </div>
            <button type="button" class="text-slate-400 hover:text-white" aria-label="Tutup" @click="closePayout">
              <X class="h-5 w-5" />
            </button>
          </div>

          <div class="space-y-4">
            <div>
              <label for="payout-reference" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Referensi transfer</label>
              <input
                id="payout-reference"
                v-model="payoutForm.transfer_reference"
                type="text"
                maxlength="255"
                required
                class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-4 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none"
              >
              <p v-if="payoutForm.errors.transfer_reference" class="mt-1 text-xs text-rose-400">{{ payoutForm.errors.transfer_reference }}</p>
            </div>

            <div>
              <label for="payout-proof" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Bukti transfer (PDF/JPG/PNG, maks. 5 MB)</label>
              <input
                id="payout-proof"
                type="file"
                accept=".pdf,.jpg,.jpeg,.png"
                required
                class="w-full rounded-xl border border-emerald-950/50 bg-[#090b0a] px-3 py-2 text-sm text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-600 file:px-3 file:py-1 file:text-xs file:font-bold file:text-white"
                @change="selectPayoutProof"
              >
              <p v-if="payoutForm.errors.proof" class="mt-1 text-xs text-rose-400">{{ payoutForm.errors.proof }}</p>
            </div>
            <p v-if="payoutForm.errors.payout" class="rounded-lg border border-rose-500/20 bg-rose-500/10 p-3 text-sm text-rose-300">{{ payoutForm.errors.payout }}</p>
          </div>

          <div class="mt-5 flex justify-end gap-3">
            <button type="button" :disabled="payoutForm.processing" class="rounded-xl px-4 py-2 text-sm font-bold text-slate-400 hover:text-white disabled:opacity-50" @click="closePayout">Batal</button>
            <button type="submit" :disabled="payoutForm.processing || !canPayout" class="rounded-xl bg-emerald-600 px-5 py-2 text-sm font-bold text-white hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50">
              {{ payoutForm.processing ? 'Menyimpan...' : 'Konfirmasi Sudah Dibayar' }}
            </button>
          </div>
        </form>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Karya Terbit</p>
              <p class="mt-1 text-2xl font-bold text-white">{{ summary.published_works }}</p>
            </div>
            <BookOpen class="h-7 w-7 text-emerald-400" />
          </div>
        </div>
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rata-rata Skor</p>
              <p class="mt-1 text-2xl font-bold text-white">{{ summary.average_score !== null ? `${summary.average_score}/100` : '-' }}</p>
            </div>
            <CircleCheck class="h-7 w-7 text-blue-400" />
          </div>
        </div>
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Pendapatan QC Disetujui</p>
              <p class="mt-1 text-xl font-bold text-emerald-400">{{ formatRupiah(summary.approved_honor) }}</p>
            </div>
            <Wallet class="h-7 w-7 text-emerald-400" />
          </div>
        </div>
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Status Pencairan</p>
              <p class="mt-1 text-sm font-bold" :class="summary.eligible_for_payout ? 'text-emerald-400' : 'text-amber-400'">
                {{ summary.eligible_for_payout ? 'Layak cair' : 'Belum layak' }}
              </p>
            </div>
            <Clock3 class="h-7 w-7 text-amber-400" />
          </div>
        </div>
      </div>

      <div v-if="summary.honor_eligibility" class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
        <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
          <div>
            <h3 class="font-bold text-white">Syarat Pencairan Honor</h3>
            <p class="mt-1 text-xs text-slate-500">
              Periode penilaian: {{ summary.honor_eligibility.period_label }}. Filter tanggal hanya memengaruhi daftar karya.
            </p>
          </div>
          <span
            class="w-fit rounded-full border px-3 py-1 text-xs font-bold"
            :class="summary.eligible_for_payout
              ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400'
              : 'border-amber-500/30 bg-amber-500/10 text-amber-400'"
          >
            {{ summary.eligible_for_payout ? 'Layak cair' : 'Belum memenuhi syarat' }}
          </span>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
          <div
            v-for="criteria in criteriaList"
            :key="criteria.key"
            class="rounded-xl border border-emerald-950/30 bg-[#090b0a] p-4"
          >
            <div class="flex items-center justify-between gap-2">
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ criteria.label }}</p>
              <span
                class="rounded-md border px-2 py-0.5 text-[10px] font-bold"
                :class="criteria.passed
                  ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400'
                  : 'border-slate-700 bg-slate-800/60 text-slate-400'"
              >
                {{ criteria.passed ? 'Terpenuhi' : 'Belum' }}
              </span>
            </div>
            <p class="mt-3 text-lg font-bold text-white">{{ criteria.progress }}</p>
          </div>
        </div>

        <p
          v-if="!summary.eligible_for_payout"
          class="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/[0.06] p-4 text-sm text-amber-300"
        >
          Syarat pencairan belum terpenuhi. Honor yang sudah disetujui akan digabung ke periode berikutnya.
        </p>
      </div>

      <div class="overflow-hidden rounded-2xl border border-emerald-950/30 bg-[#121614]">
        <div class="border-b border-emerald-950/30 px-5 py-4">
          <h3 class="font-bold text-white">Karya dan Penilaian</h3>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full text-left">
            <thead class="border-b border-emerald-950/30 bg-[#090b0a]/40 text-[10px] uppercase tracking-wider text-slate-500">
              <tr>
                <th class="px-5 py-3">No.</th>
                <th class="px-5 py-3">Judul</th>
                <th class="px-5 py-3">Jenis</th>
                <th class="px-5 py-3">Tanggal Terbit</th>
                <th class="px-5 py-3 text-center">Skor</th>
                <th class="px-5 py-3 text-right">Honor</th>
                <th class="px-5 py-3">Status QC</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(work, index) in works" :key="`${work.content_type}-${work.content_id}`" class="border-b border-emerald-950/20 text-sm">
                <td class="px-5 py-4 text-slate-500">{{ index + 1 }}</td>
                <td class="max-w-md px-5 py-4">
                  <a v-if="work.publication_url" :href="work.publication_url" target="_blank" class="font-semibold text-white hover:text-emerald-400">{{ work.title }}</a>
                  <span v-else class="font-semibold text-white">{{ work.title }}</span>
                </td>
                <td class="px-5 py-4 text-slate-400">{{ work.content_type === 'article' ? 'Artikel' : 'Laporan' }}</td>
                <td class="px-5 py-4 text-slate-400">{{ formatDate(work.published_at) }}</td>
                <td class="px-5 py-4 text-center font-bold text-white">{{ work.final_score ?? '-' }}</td>
                <td class="px-5 py-4 text-right font-mono font-bold text-emerald-400">{{ formatRupiah(work.honor) }}</td>
                <td class="px-5 py-4">
                  <span v-if="work.approved" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-xs font-bold text-emerald-400">Disetujui</span>
                  <span v-else-if="work.qc_status === 'rejected'" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-2 py-1 text-xs font-bold text-rose-400">Ditolak</span>
                  <span v-else-if="work.qc_status === 'revisions_requested'" class="rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-1 text-xs font-bold text-amber-400">Revisi</span>
                  <span v-else class="rounded-md border border-slate-700 bg-slate-800/50 px-2 py-1 text-xs font-bold text-slate-400">Belum dinilai</span>
                  <button
                    type="button"
                    @click="openEvaluation(work)"
                    class="ml-2 inline-flex items-center gap-1 rounded-md border border-slate-700 px-2 py-1 text-xs font-bold text-slate-300 transition-colors hover:border-emerald-500/40 hover:text-emerald-400"
                  >
                    <Edit3 class="h-3 w-3" />
                    QC
                  </button>
                </td>
              </tr>
              <tr v-if="works.length === 0">
                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada karya terbit pada periode ini.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="mb-4 flex items-center justify-between gap-3">
            <h3 class="font-bold text-white">Ringkasan Pencairan</h3>
            <button
              v-if="canPayout"
              type="button"
              class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-emerald-500"
              @click="openPayout"
            >
              Catat sudah dibayar
            </button>
          </div>
          <div class="space-y-3 text-sm">
            <div class="flex justify-between border-b border-emerald-950/20 pb-3">
              <span class="text-slate-400">Saldo tertunda</span>
              <span class="font-mono font-bold text-amber-400">{{ formatRupiah(summary.unpaid_honor) }}</span>
            </div>
            <div class="flex justify-between border-b border-emerald-950/20 pb-3">
              <span class="text-slate-400">Sudah dibayar</span>
              <span class="font-mono font-bold text-emerald-400">{{ formatRupiah(summary.paid_honor) }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-400">Status ambang</span>
              <span class="font-bold" :class="summary.eligible_for_payout ? 'text-emerald-400' : 'text-slate-400'">{{ summary.threshold_status }}</span>
            </div>
          </div>
        </div>

        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <h3 class="mb-4 font-bold text-white">Riwayat Batch</h3>
          <div v-if="batches.length" class="space-y-3">
            <div v-for="batch in batches" :key="batch.id" class="flex items-center justify-between rounded-xl border border-emerald-950/30 bg-[#090b0a] p-3">
              <div>
                <p class="text-sm font-bold text-white">{{ batch.period_month }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ batch.status }}</p>
                <p v-if="batch.paid_at" class="mt-1 text-xs text-slate-500">Dibayar {{ formatDate(batch.paid_at) }}<span v-if="batch.paid_by"> · oleh {{ batch.paid_by }}</span></p>
                <p v-if="batch.transfer_reference" class="mt-1 text-xs text-slate-400">Ref: {{ batch.transfer_reference }}</p>
                <a
                  v-if="batch.proof_available"
                  :href="route('admin.mitra.payout-proofs.download', batch.id)"
                  class="mt-1 inline-block text-xs font-bold text-blue-400 hover:underline"
                >
                  Unduh bukti transfer
                </a>
              </div>
              <p class="font-mono font-bold text-emerald-400">{{ formatRupiah(batch.amount) }}</p>
            </div>
          </div>
          <p v-else class="py-6 text-center text-sm text-slate-500">Belum ada riwayat batch pencairan.</p>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5 xl:col-span-2">
          <div class="mb-4 flex items-center justify-between">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Cara Perhitungan</p>
              <h3 class="mt-1 text-lg font-bold text-white">Proses penilaian dan honor mitra</h3>
            </div>
            <span class="rounded-full border border-emerald-500/20 bg-emerald-500/10 px-3 py-1 text-xs font-bold text-emerald-400">QC 0–100</span>
          </div>

          <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
            <div class="rounded-xl border border-emerald-950/30 bg-[#090b0a] p-4">
              <p class="text-xs font-bold text-slate-500">1. Akurasi</p>
              <p class="mt-2 text-xl font-bold text-white">30%</p>
              <p class="mt-1 text-xs leading-relaxed text-slate-400">Skor data dan sumber dikalikan bobot akurasi.</p>
            </div>
            <div class="rounded-xl border border-emerald-950/30 bg-[#090b0a] p-4">
              <p class="text-xs font-bold text-slate-500">2. Analisis</p>
              <p class="mt-2 text-xl font-bold text-white">30%</p>
              <p class="mt-1 text-xs leading-relaxed text-slate-400">Kedalaman analisis dikalikan bobot analisis.</p>
            </div>
            <div class="rounded-xl border border-emerald-950/30 bg-[#090b0a] p-4">
              <p class="text-xs font-bold text-slate-500">3. Originalitas</p>
              <p class="mt-2 text-xl font-bold text-white">25%</p>
              <p class="mt-1 text-xs leading-relaxed text-slate-400">Temuan baru dikalikan bobot originalitas.</p>
            </div>
            <div class="rounded-xl border border-emerald-950/30 bg-[#090b0a] p-4">
              <p class="text-xs font-bold text-slate-500">4. Penyajian</p>
              <p class="mt-2 text-xl font-bold text-white">15%</p>
              <p class="mt-1 text-xs leading-relaxed text-slate-400">Struktur dan tata letak dikalikan bobot penyajian.</p>
            </div>
          </div>

          <div class="mt-4 rounded-xl border border-blue-500/20 bg-blue-500/[0.06] p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-blue-400">Rumus skor akhir</p>
            <p class="mt-2 font-mono text-sm font-bold text-slate-200">Skor Akhir = (Akurasi × 30%) + (Analisis × 30%) + (Originalitas × 25%) + (Penyajian × 15%)</p>
            <p class="mt-2 text-xs leading-relaxed text-slate-400">Hasil dibulatkan ke bilangan bulat terdekat. Nilai hanya menjadi honor bila status QC disetujui dan quality gate lolos.</p>
          </div>
        </div>

        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Honor dan Pencairan</p>
          <h3 class="mt-1 text-lg font-bold text-white">Status proses saat ini</h3>

          <div class="mt-4 space-y-3">
            <div class="flex items-center justify-between rounded-xl border border-emerald-950/30 bg-[#090b0a] px-4 py-3">
              <span class="text-xs text-slate-400">Laporan disetujui</span>
              <span class="text-sm font-bold text-white">{{ summary.approved_count }}</span>
            </div>
            <div class="flex items-center justify-between rounded-xl border border-emerald-950/30 bg-[#090b0a] px-4 py-3">
              <span class="text-xs text-slate-400">Karya disetujui belum dibayar</span>
              <span class="text-sm font-bold text-white">{{ summary.count_since_last_batch }}</span>
            </div>
            <div class="flex items-center justify-between rounded-xl border border-emerald-950/30 bg-[#090b0a] px-4 py-3">
              <span class="text-xs text-slate-400">Honor tertunda</span>
              <span class="text-sm font-bold text-amber-400">{{ formatRupiah(summary.unpaid_honor) }}</span>
            </div>
          </div>

          <div class="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/[0.06] p-4">
            <p class="text-xs font-bold text-amber-400">Syarat pencairan</p>
            <p class="mt-2 text-sm font-semibold leading-relaxed text-slate-300">
              Pencairan terbuka jika salah satu syarat bulan berjalan terpenuhi: 3 riset, 10 artikel, atau 2 riset + 6 artikel.
              Jika belum terpenuhi, honor yang sudah disetujui akan digabung ke periode berikutnya.
            </p>
          </div>

          <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
            <div class="rounded-lg border border-slate-800 px-3 py-2 text-slate-400">90–100: <b class="text-white">Rp150 rb</b></div>
            <div class="rounded-lg border border-slate-800 px-3 py-2 text-slate-400">80–89: <b class="text-white">Rp140 rb</b></div>
            <div class="rounded-lg border border-slate-800 px-3 py-2 text-slate-400">70–79: <b class="text-white">Rp130 rb</b></div>
            <div class="rounded-lg border border-slate-800 px-3 py-2 text-slate-400">60–69: <b class="text-white">Rp115 rb</b></div>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
