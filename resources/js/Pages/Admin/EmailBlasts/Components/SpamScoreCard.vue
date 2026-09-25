<script setup>
import { ShieldCheck, AlertCircle, AlertTriangle, CheckCircle2, Info, ExternalLink, Lightbulb, Sparkles } from '@lucide/vue';

const props = defineProps({
  spamReport: {
    type: Object,
    required: true,
  }
});
</script>

<template>
  <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 space-y-4 shadow-xl">
    <!-- Header with Live Score Badge -->
    <div class="flex items-center justify-between">
      <div class="flex items-center gap-2">
        <ShieldCheck class="w-5 h-5 text-emerald-400" />
        <h3 class="text-sm font-bold text-white">Live Spam & Deliverability Score</h3>
      </div>
      <div :class="['px-2.5 py-1 rounded-full text-xs font-bold border flex items-center gap-1.5', spamReport.levelColor]">
        <span class="w-2 h-2 rounded-full" :class="spamReport.badgeColor"></span>
        <span>{{ spamReport.score }} / 100</span>
      </div>
    </div>

    <!-- Score Bar -->
    <div class="space-y-1.5">
      <div class="w-full bg-[#090d0b] h-2 rounded-full overflow-hidden border border-[#1f2e26]">
        <div 
          class="h-full transition-all duration-500 rounded-full"
          :class="{
            'bg-emerald-500': spamReport.score >= 80,
            'bg-amber-500': spamReport.score >= 55 && spamReport.score < 80,
            'bg-rose-500': spamReport.score < 55,
          }"
          :style="{ width: `${spamReport.score}%` }"
        ></div>
      </div>
      <div class="flex items-center justify-between text-[11px] text-gray-400">
        <span>Status: <strong class="text-white">{{ spamReport.levelLabel }}</strong></span>
        <span>Target: &ge; 80 Poin (Aman Inbox)</span>
      </div>
    </div>

    <!-- Smart Word Suggestions (Kata Pengganti) -->
    <div v-if="spamReport.suggestions && spamReport.suggestions.length > 0" class="space-y-2 pt-2 border-t border-[#1f2e26]">
      <div class="flex items-center justify-between">
        <span class="text-xs font-bold text-emerald-400 flex items-center gap-1.5">
          <Lightbulb class="w-3.5 h-3.5" />
          <span>Saran Kata Pengganti Aman:</span>
        </span>
        <span class="text-[10px] text-gray-500 font-mono">{{ spamReport.suggestions.length }} saran</span>
      </div>

      <div class="space-y-1.5">
        <div 
          v-for="(sug, idx) in spamReport.suggestions" 
          :key="idx"
          class="p-2 rounded-xl bg-[#0a120e] border border-emerald-500/20 text-xs space-y-1"
        >
          <div class="flex items-center justify-between flex-wrap gap-1">
            <span class="text-rose-400 font-mono line-through font-semibold text-[11px]">"{{ sug.word }}"</span>
            <span class="text-gray-500 text-[10px]">&rarr; ganti jadi:</span>
            <span class="text-emerald-400 font-semibold font-mono text-[11px]">"{{ sug.replacement }}"</span>
          </div>
          <p class="text-[10px] text-gray-400">{{ sug.reason }} (Ditemukan di: {{ sug.location }})</p>
        </div>
      </div>
    </div>

    <!-- Issues List -->
    <div v-if="spamReport.issues.length > 0" class="space-y-2 pt-2 border-t border-[#1f2e26]">
      <span class="text-xs font-bold text-gray-300 block">Catatan & Peringatan ESP:</span>
      <div 
        v-for="(issue, idx) in spamReport.issues" 
        :key="idx"
        class="p-2.5 rounded-xl border text-xs space-y-1"
        :class="{
          'bg-rose-500/10 border-rose-500/30 text-rose-300': issue.type === 'critical',
          'bg-amber-500/10 border-amber-500/30 text-amber-300': issue.type === 'warning',
          'bg-blue-500/10 border-blue-500/30 text-blue-300': issue.type === 'info',
        }"
      >
        <div class="flex items-center justify-between font-bold">
          <div class="flex items-center gap-1.5">
            <AlertCircle v-if="issue.type === 'critical'" class="w-3.5 h-3.5 text-rose-400 shrink-0" />
            <AlertTriangle v-else-if="issue.type === 'warning'" class="w-3.5 h-3.5 text-amber-400 shrink-0" />
            <Info v-else class="w-3.5 h-3.5 text-blue-400 shrink-0" />
            <span>{{ issue.title }}</span>
          </div>
          <span v-if="issue.deduction" class="text-[10px] font-mono opacity-80">-{{ issue.deduction }} poin</span>
        </div>
        <p class="text-[11px] opacity-90 leading-relaxed">{{ issue.description }}</p>
      </div>
    </div>

    <!-- Passed Signals List -->
    <div v-if="spamReport.positiveNotes.length > 0" class="space-y-1.5 pt-2 border-t border-[#1f2e26]">
      <span class="text-xs font-bold text-gray-300 block">Kepatuhan Berhasil Terverifikasi:</span>
      <div 
        v-for="(note, idx) in spamReport.positiveNotes" 
        :key="idx"
        class="flex items-start gap-2 text-xs text-gray-300"
      >
        <CheckCircle2 class="w-3.5 h-3.5 text-emerald-400 shrink-0 mt-0.5" />
        <span class="text-[11px] leading-relaxed">{{ note }}</span>
      </div>
    </div>

    <!-- Deliverability Standard Note -->
    <div class="p-2.5 rounded-xl bg-[#090d0b] border border-[#1f2e26] text-[11px] text-gray-400 flex items-center justify-between">
      <span>Standar Kebijakan Google & Yahoo 2024</span>
      <a 
        href="https://support.google.com/mail/answer/81126?hl=id" 
        target="_blank" 
        class="text-emerald-400 hover:text-emerald-300 inline-flex items-center gap-1 font-semibold"
      >
        Panduan Google
        <ExternalLink class="w-3 h-3" />
      </a>
    </div>
  </div>
</template>
