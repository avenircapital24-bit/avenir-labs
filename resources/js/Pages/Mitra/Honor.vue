<script setup>
import MitraLayout from '@/Layouts/MitraLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
  saldo: Object,
  dana: Object,
  tulisan: Array,
  batch: Array,
  aturan: Object,
  nanti: Object,
  lama: Array,
});

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const UNSUR = [['akurasi', 'Akurasi data dan sumber', 30], ['analisis', 'Kedalaman analisis', 30], ['originalitas', 'Orisinalitas temuan', 25], ['penyajian', 'Struktur dan penyajian', 15]];
const rp = (n) => 'Rp' + Math.round(n || 0).toLocaleString('id-ID');
const tgl = (d) => { const m = /^(\d{4})-(\d\d)-(\d\d)/.exec(d || ''); return m ? `${+m[3]} ${BULAN[m[2] - 1]} ${m[1]}` : '-'; };
const bulan = (p) => `${BULAN[p.slice(5) - 1]} ${p.slice(0, 4)}`;
const jenis = [['r', 'Riset', 'laporan'], ['a', 'Artikel', 'artikel']];

const saring = ref('semua');
const tampil = ref(20);
const pilihan = computed(() => [['semua', 'Semua'], ['r', 'Riset'], ['a', 'Artikel']].map(([k, l]) => ({ k, l, n: props.tulisan.filter((t) => k === 'semua' || t.jenis === k).length })));
const daftar = computed(() => props.tulisan.filter((t) => saring.value === 'semua' || t.jenis === saring.value));
const mulaiBaru = computed(() => (props.nanti.r || props.nanti.a)?.mulai);

const warna = (t) => ({ ditolak: 'text-rose-400', saldo: 'text-emerald-400', dibayar: 'text-emerald-400' })[t] || 'text-slate-400';
const jumlahDana = (t) => t.dana.reduce((n, d) => n + (d.k === 'hangus' ? 0 : d.honor), 0);
const angka = (t) => { const n = (t.honor ?? t.honorMutu ?? 0) + jumlahDana(t); return n || t.honorMutu != null ? rp(n) : ''; };
const ketAngka = (t) => (jumlahDana(t) ? (t.honorMutu != null ? 'mutu dan pembaca' : 'dana pembaca') : t.honorMutu != null ? 'honor mutu' : '');
const statusDana = (d) => ({ dibayar: `dibayar, pencairan ${d.cair && bulan(d.cair)}`, siap: `masuk pencairan ${d.cair && bulan(d.cair)}`, tahan: 'ditahan, tulisannya sedang nggak tayang', hangus: 'nggak dibayar, tulisannya dihapus atau ditolak', saldo: 'masuk saldo' })[d.k];
const kabar = (t) => {
  if (t.tahap === 'hitung') return 'Sudah tayang. Honornya masuk saldo malam ini.';
  if (t.tahap === 'tayang') return 'Sudah disetujui. Honornya masuk saldo setelah tulisannya tayang.';
  if (t.tahap === 'revisi') return `Revisi putaran ${t.putaran} dari 2. Perbaiki lalu kirim ulang.`;
  if (t.tahap === 'siap') return `Masuk pencairan ${bulan(t.periode)}.`;
  if (t.tahap === 'dibayar') return `Ditransfer ${tgl(t.transfer)}, pencairan ${bulan(t.periode)}.`;
  return '';
};
const adaRincian = (t) => t.skor || t.kekuatan || t.perbaikan || t.alasan || t.link || t.dana.length;

const tersalin = ref('');
const salin = async (t) => {
  try { await navigator.clipboard.writeText(t.link); tersalin.value = t.id; } catch { tersalin.value = 'gagal' + t.id; }
  setTimeout(() => { tersalin.value = ''; }, 2500);
};
</script>

<template>
  <Head title="Nilai dan honor" />

  <MitraLayout>
    <div class="space-y-5 pb-12 text-[13px] leading-5">
      <div class="border-b border-emerald-950/30 pb-4">
        <h2 class="text-xl font-bold tracking-tight text-white">Nilai dan honor</h2>
        <p class="text-slate-400 mt-1">{{ dana.jalan ? 'Honor mutu sekali per tulisan, dana pembaca tiap bulan, dan saldo yang belum dibayar.' : 'Nilai dari editor dan saldo yang belum dibayar.' }}</p>
      </div>

      <div v-if="mulaiBaru" class="bg-[#121614] border border-emerald-500/30 rounded-lg p-4">
        <p class="font-semibold text-white">Aturan honor baru mulai {{ tgl(mulaiBaru) }}</p>
        <p class="text-slate-400 mt-1">Honor jadi dua macam: honor mutu yang dibayar sekali, dan dana pembaca yang dibagi tiap bulan. Artikel ikut dibayar, dan tulisan lamamu ikut dana pembaca. Honor mutunya berlaku buat penugasan yang dimulai sejak tanggal itu.</p>
      </div>

      <!-- Saldo -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <section v-for="[j, nama, satuan] in jenis" :key="j" class="bg-[#121614] border border-emerald-950/30 rounded-lg p-4">
          <h3 class="text-slate-400">Saldo {{ nama.toLowerCase() }}</h3>
          <p class="text-2xl font-bold text-white mt-1 tabular-nums">{{ rp(saldo[j].saldo) }}</p>
          <div class="flex flex-wrap gap-1 mt-3" role="img" :aria-label="`${saldo[j].n} dari ${saldo[j].ambang} ${satuan}`">
            <i v-for="k in saldo[j].ambang" :key="k" class="petak" :class="{ on: k <= saldo[j].n }"></i>
          </div>
          <p class="text-slate-300 mt-2">
            {{ saldo[j].n }} dari {{ saldo[j].ambang }} {{ satuan }}.
            <template v-if="saldo[j].kurang">Kurang {{ saldo[j].kurang }} lagi buat cair di akhir bulan.</template>
            <template v-else>Sudah cukup, cair setelah bulannya selesai.</template>
          </p>
          <dl class="mt-3 divide-y divide-emerald-950/30">
            <div v-if="saldo[j].pembaca" class="baris"><dt>Dari dana pembaca</dt><dd>{{ rp(saldo[j].pembaca) }}</dd></div>
            <div v-if="saldo[j].tahan" class="baris"><dt>Ditahan, tulisannya sedang nggak tayang</dt><dd>{{ rp(saldo[j].tahan) }}</dd></div>
            <div v-if="saldo[j].siap" class="baris"><dt>Siap ditransfer</dt><dd>{{ rp(saldo[j].siap) }}</dd></div>
            <div class="baris"><dt>Disetujui, belum tayang</dt><dd>{{ saldo[j].nunggu }} {{ satuan }}</dd></div>
            <div class="baris"><dt>Sudah dibayar</dt><dd>{{ rp(saldo[j].dibayar) }}</dd></div>
          </dl>
        </section>
      </div>

      <!-- Dana pembaca bulan berjalan -->
      <section v-if="dana.jalan" class="bg-[#121614] border border-emerald-950/30 rounded-lg p-4">
        <h3 class="text-slate-400">Dana pembaca {{ bulan(dana.bulan) }}, perkiraan</h3>
        <template v-if="dana.ada">
          <p class="text-2xl font-bold text-white mt-1 tabular-nums">{{ rp(dana.kira) }}</p>
          <p class="text-slate-300 mt-2">Dari {{ dana.pembaca.toLocaleString('id-ID') }} pembaca tulisanmu sampai hari ini. Angkanya masih berubah mengikuti pembaca tulisan lain, dan baru masuk saldo setelah bulannya selesai.</p>
        </template>
        <p v-else class="text-slate-300 mt-1">Bulan ini belum ada dana pembaca, jadi belum ada perkiraannya. Pembaca tulisanmu tetap dihitung: {{ dana.pembaca.toLocaleString('id-ID') }} sejauh ini.</p>
      </section>

      <!-- Tulisan -->
      <section class="bg-[#121614] border border-emerald-950/30 rounded-lg">
        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
          <h3 class="font-semibold text-white">Tulisan kamu</h3>
          <div class="flex gap-1" role="group" aria-label="Jenis tulisan">
            <button v-for="p in pilihan" :key="p.k" type="button" :aria-pressed="saring === p.k" class="pil" :class="saring === p.k ? 'text-emerald-400 border-emerald-500/40' : 'text-slate-400 border-slate-800'" @click="saring = p.k; tampil = 20">{{ p.l }} {{ p.n }}</button>
          </div>
        </div>

        <ul v-if="daftar.length" class="divide-y divide-emerald-950/30 border-t border-emerald-950/30">
          <li v-for="t in daftar.slice(0, tampil)" :key="t.id" class="p-4">
            <div class="flex items-start justify-between gap-4">
              <div class="min-w-0">
                <p class="font-semibold text-white break-words">{{ t.judul }}</p>
                <p class="mt-0.5 text-slate-400">{{ t.jenis === 'r' ? 'Riset' : 'Artikel' }}, <span :class="warna(t.tahap)">{{ t.label.toLowerCase() }}</span></p>
              </div>
              <p v-if="angka(t)" class="shrink-0 text-right font-semibold text-white tabular-nums">{{ angka(t) }}<span v-if="ketAngka(t)" class="block font-normal text-slate-400">{{ ketAngka(t) }}</span></p>
            </div>

            <p v-if="t.nilai != null || t.kini" class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-slate-300">
              <span v-if="t.nilai != null">Nilai mutu <b class="text-white">{{ t.nilai }}</b></span>
              <span v-if="t.kini">Pembaca bulan ini <b class="text-white">{{ t.kini.pembaca }}</b><template v-if="t.kini.link">, {{ t.kini.link }} dari link kamu</template></span>
              <span v-if="t.kini?.honor != null">Perkiraan <b class="text-white">{{ rp(t.kini.honor) }}</b></span>
            </p>
            <p v-if="kabar(t)" class="mt-2 text-slate-400">{{ kabar(t) }}</p>

            <details v-if="adaRincian(t)" class="mt-2">
              <summary class="text-emerald-400 font-semibold cursor-pointer py-1">Rincian</summary>
              <div class="mt-2 grid gap-4 md:grid-cols-2">
                <dl v-if="t.skor" class="divide-y divide-emerald-950/30">
                  <div v-for="[k, l, b] in UNSUR" :key="k" class="baris"><dt>{{ l }}, {{ b }}%</dt><dd>{{ t.skor[k] }}</dd></div>
                  <div class="baris"><dt>{{ t.khusus ? 'Tarif brief khusus' : 'Honor mutu' }}</dt><dd>{{ rp(t.honorMutu) }}</dd></div>
                  <div class="baris"><dt>Disetujui</dt><dd>{{ tgl(t.disetujui) }}</dd></div>
                  <div v-if="t.versi" class="baris"><dt>Versi yang dinilai</dt><dd class="break-all">{{ t.versi }}</dd></div>
                </dl>
                <div class="space-y-3">
                  <div v-if="t.alasan"><h4 class="text-slate-400">Alasan ditolak</h4><p class="text-slate-300 whitespace-pre-line">{{ t.alasan }}</p></div>
                  <div v-if="t.kekuatan"><h4 class="text-slate-400">Yang sudah kuat</h4><p class="text-slate-300 whitespace-pre-line">{{ t.kekuatan }}</p></div>
                  <div v-if="t.perbaikan"><h4 class="text-slate-400">Yang perlu diperbaiki</h4><p class="text-slate-300 whitespace-pre-line">{{ t.perbaikan }}</p></div>
                  <div v-if="t.dana.length">
                    <h4 class="text-slate-400">Dana pembaca</h4>
                    <dl class="divide-y divide-emerald-950/30">
                      <div v-for="d in t.dana" :key="d.periode" class="baris"><dt>{{ bulan(d.periode) }}, {{ d.pembaca }} pembaca, {{ statusDana(d) }}</dt><dd>{{ rp(d.honor) }}</dd></div>
                    </dl>
                  </div>
                  <div v-if="t.link">
                    <label class="text-slate-400" :for="'link-' + t.id">Link buat dibagikan</label>
                    <div class="mt-1 flex gap-2">
                      <input :id="'link-' + t.id" :value="t.link" readonly class="kotak min-w-0 flex-1 bg-[#090b0a] border border-slate-800 text-slate-300" @focus="$event.target.select()" />
                      <button type="button" class="kotak shrink-0 border border-emerald-500/30 bg-emerald-600/10 font-semibold text-emerald-400" @click="salin(t)">{{ tersalin === t.id ? 'Tersalin' : 'Salin' }}</button>
                    </div>
                    <p v-if="tersalin === 'gagal' + t.id" class="mt-1 text-slate-400" role="status">Browser ini menolak salin otomatis. Tekan linknya, lalu salin sendiri.</p>
                    <p class="mt-1 text-slate-400">Pembaca dari link ini dihitung sama seperti pembaca lain. Klik kamu sendiri nggak dihitung selama kamu masuk dengan akunmu.</p>
                  </div>
                </div>
              </div>
            </details>
          </li>
        </ul>
        <p v-else class="px-4 pb-6 text-slate-400">Belum ada tulisan yang dikirim.</p>
        <div v-if="daftar.length > tampil" class="border-t border-emerald-950/30 p-3 text-center"><button type="button" class="font-semibold text-emerald-400 px-3 py-2" @click="tampil += 20">Tampilkan lagi</button></div>
      </section>

      <!-- Pencairan -->
      <section class="bg-[#121614] border border-emerald-950/30 rounded-lg p-4">
        <h3 class="font-semibold text-white">Pencairan</h3>
        <dl v-if="batch.length" class="mt-2 divide-y divide-emerald-950/30">
          <div v-for="b in batch" :key="b.id" class="baris">
            <dt><span class="block font-semibold text-white">{{ bulan(b.periode) }}, {{ b.jumlah }} {{ b.jenis === 'r' ? 'riset' : 'artikel' }}</span><span v-if="b.dana" class="block">{{ rp(b.dana) }} dari dana pembaca</span>{{ b.status === 'dibayar' ? `Ditransfer ${tgl(b.transfer)}${b.ref ? `, ref ${b.ref}` : ''}` : `Target transfer ${tgl(b.target)}` }}</dt>
            <dd>{{ rp(b.total) }}</dd>
          </div>
        </dl>
        <p v-else class="mt-1 text-slate-400">Belum ada. Pencairan dibuat di akhir bulan setelah tulisannya cukup.</p>
      </section>

      <!-- Cara hitung -->
      <section class="bg-[#121614] border border-emerald-950/30 rounded-lg p-4">
        <h3 class="font-semibold text-white">Cara hitungnya</h3>
        <div class="mt-2 grid gap-5 md:grid-cols-2">
          <div v-for="[j, nama, satuan] in jenis" :key="j">
            <h4 class="text-slate-400">{{ nama }}</h4>
            <p v-if="!aturan[j]" class="mt-1 text-slate-300">Honor artikel belum mulai berlaku.</p>
            <dl v-else class="mt-1 divide-y divide-emerald-950/30">
              <div v-for="(p, i) in aturan[j].tarif" :key="p.min" class="baris"><dt>Nilai mutu {{ i ? `${p.min} sampai ${aturan[j].tarif[i - 1].min - 1}` : `${p.min} ke atas` }}</dt><dd>{{ rp(p.honor) }}</dd></div>
              <div v-if="aturan[j].minimal" class="baris"><dt>Paling rendah per tulisan</dt><dd>{{ rp(aturan[j].minimal) }}</dd></div>
              <div class="baris"><dt>Cair mulai dari</dt><dd>{{ aturan[j].ambang }} {{ satuan }}</dd></div>
            </dl>
          </div>
        </div>
        <p v-if="dana.jalan" class="mt-3 text-slate-400">
          Dana pembaca ditetapkan Avenir tiap bulan, dengan bagian sendiri buat riset dan buat artikel. Tiap tulisan dapat bagian sebesar porsi pembacanya di bulan itu, paling banyak {{ dana.batas }}% dari dana jenisnya. Satu orang dihitung sekali per tulisan tiap bulan. Tulisan lama tetap ikut selama masih dibaca. Brief khusus nggak ikut karena honornya tetap.
        </p>
        <p class="mt-2 text-slate-400">Yang dihitung buat pencairan adalah tulisan yang punya honor di saldo, dari mutu atau dari pembaca, satu tulisan sekali. Yang belum cukup pindah ke bulan berikutnya, nggak hangus. Transfer ditargetkan paling lambat 7 hari kerja setelah akhir bulan.</p>
      </section>

      <section v-if="lama.length" class="bg-[#121614] border border-emerald-950/30 rounded-lg p-4">
        <h3 class="font-semibold text-white">Honor sebelum pedoman ini</h3>
        <dl class="mt-2 divide-y divide-emerald-950/30"><div v-for="(l, i) in lama" :key="i" class="baris"><dt>{{ bulan(l.periode) }}</dt><dd>{{ rp(l.honor) }}</dd></div></dl>
      </section>
    </div>
  </MitraLayout>
</template>

<style scoped>
.baris { display: flex; justify-content: space-between; gap: 16px; padding: 7px 0; }
.baris dt { color: #94a3b8; }
.baris dd { flex-shrink: 0; max-width: 60%; text-align: right; font-weight: 600; color: #f1f5f9; font-variant-numeric: tabular-nums; }
.petak { width: 14px; height: 14px; border: 1px solid #52665a; border-radius: 3px; }
.petak.on { border-color: #34d399; background: #34d399; }
.pil { min-height: 36px; padding: 0 12px; border-width: 1px; border-radius: 6px; font-weight: 600; }
.kotak { min-height: 40px; padding: 0 12px; border-radius: 6px; font-size: 13px; }
:global(html[data-theme='light'] .mitra-workspace .baris dt) { color: var(--mitra-muted); }
:global(html[data-theme='light'] .mitra-workspace .baris dd) { color: var(--mitra-ink); }
:global(html[data-theme='light'] .mitra-workspace .petak) { border-color: var(--mitra-muted); }
:global(html[data-theme='light'] .mitra-workspace .petak.on) { border-color: var(--brand-emerald); background: var(--brand-emerald); }
</style>
