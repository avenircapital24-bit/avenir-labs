<script setup>
/**
 * Menu Finansial: laba rugi, neraca, dan arus kas akun per akun, mengikuti xlsx IDX tiap emiten.
 * Baris, urutan, dan judulnya datang dari /api/terminal/laporan-keuangan; di sini tidak ada akun atau angka yang ditulis tangan.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PilihMenu from './PilihMenu.vue';
import { satuan, TINGKAT_KMBT } from '@/terminal/satuan.mjs';

const JENIS = [['income', 'Laba Rugi'], ['balance', 'Neraca'], ['cashflow', 'Arus Kas']];
const PERIODE = [['tahunan', 'Tahunan'], ['kuartalan', 'Kuartalan'], ['kumulatif', 'Kumulatif']];

const kode = ref('—');
const jenis = ref('income');
const periode = ref('tahunan');
const mode = ref('currency'); // 'currency' | 'percent'
const tampilan = ref('table'); // 'table' | 'chart'
const mataUang = ref('IDR'); // laporan dolar juga dibuka dalam rupiah, seperti menu lain; aslinya ada di tombol USD
const data = ref(null);
const memuat = ref(false);
const gagal = ref(false);
const cari = ref('');
const lipat = ref({}); // kunci judul -> true kalau ditutup
const rinci = ref(null);
const layarHp = window.matchMedia('(max-width: 767px)'), hp = ref(layarHp.matches), gantiLayar = e => { hp.value = e.matches; };
const utuh = ref(null); // di HP: akun yang namanya sedang ditampilkan lengkap
const simpanan = new Map();
let giliran = 0, bagan = null, pengamat = null, dialihkan = null;

const laporan = computed(() => data.value?.laporan?.[jenis.value] ?? { periode: [], baris: [], grafik: {}, kosong: [], tidak_seimbang: [] });
const kolom = computed(() => laporan.value.periode);
const uangTampil = computed(() => data.value?.mata_uang ?? 'IDR');
const konversi = computed(() => !!data.value?.mata_uang_asli && data.value.mata_uang !== data.value.mata_uang_asli);

async function muat(tk = kode.value) {
  if (!tk || tk === '—') return;
  if (tk !== kode.value) {
    mataUang.value = 'IDR'; cari.value = ''; data.value = null;
    if (dialihkan) { dialihkan = null; if (periode.value === 'kumulatif') { kode.value = tk; periode.value = 'tahunan'; return; } }
  }
  kode.value = tk;
  rinci.value = null;
  gagal.value = false;
  const alamat = `/api/terminal/laporan-keuangan/${encodeURIComponent(tk)}?periode=${periode.value}&mata_uang=${mataUang.value}`;
  const nomor = ++giliran;
  if (simpanan.has(alamat)) { memuat.value = false; return pasang(simpanan.get(alamat)); }
  memuat.value = true;
  try {
    const res = await fetch(alamat, { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error(String(res.status));
    const isi = await res.json();
    if (isi.ada_xlsx) simpanan.set(alamat, isi);
    if (nomor === giliran) pasang(isi);
  } catch (e) {
    if (nomor === giliran) { gagal.value = true; data.value = null; }
  } finally {
    if (nomor === giliran) memuat.value = false;
  }
}
function pasang(isi) {
  data.value = isi;
  // Laporan setahun penuhnya belum masuk: buka di Kumulatif, yang selalu berisi semua laporan yang ada. Sesudah itu pilihan pengguna yang diikuti.
  if (isi.ada_xlsx && periode.value === 'tahunan' && dialihkan !== kode.value && !Object.values(isi.laporan).some(l => l.periode.length)) {
    dialihkan = kode.value;
    periode.value = 'kumulatif';
    return;
  }
  gambar();
}

// ---- buka dan tutup rincian ----
const punyaAnak = computed(() => new Set(laporan.value.baris.map(b => b.induk).filter(Boolean)));
// Semua akun terlihat sejak awal, sama seperti di laporannya. Yang ditutup pengguna tetap tertutup saat pindah periode.
const tertutup = b => lipat.value[`${jenis.value}:${b.k}`] ?? false;
const judul = computed(() => laporan.value.baris.filter(b => punyaAnak.value.has(b.k)));
const semuaTerbuka = computed(() => judul.value.length > 0 && judul.value.every(b => !tertutup(b)));
function lipatSatu(b) { if (punyaAnak.value.has(b.k)) lipat.value[`${jenis.value}:${b.k}`] = !tertutup(b); }
function lipatSemua() {
  const tutup = semuaTerbuka.value;
  for (const b of judul.value) lipat.value[`${jenis.value}:${b.k}`] = tutup;
}

const baris = computed(() => {
  const semua = laporan.value.baris, per = new Map(semua.map(b => [b.k, b])), kata = cari.value.trim().toLowerCase();
  const naik = function* (b) { for (let i = per.get(b.induk); i; i = per.get(i.induk)) yield i; };
  if (kata) {
    const pakai = new Set();
    for (const b of semua) if (`${b.nama} ${b.en ?? ''}`.toLowerCase().includes(kata)) { pakai.add(b.k); for (const i of naik(b)) pakai.add(i.k); }
    return semua.filter(b => pakai.has(b.k));
  }
  return semua.filter(b => { for (const i of naik(b)) if (tertutup(i)) return false; return true; });
});
const terbuka = b => punyaAnak.value.has(b.k) && (!!cari.value.trim() || !tertutup(b));

// ---- nama akun di HP ----
/** Bagian depan yang sama dengan judul di atasnya diganti "…", supaya yang membedakan akunnya tetap terbaca di dua baris. Nama lengkapnya saat diketuk. */
const kata = s => s.split(' '), polos = s => s.toLowerCase().replace(/[^a-z0-9]/g, '');
function namaPendek(b, perKunci) {
  const jumlah = /^jumlah /i.test(b.nama), k = kata(jumlah ? b.nama.slice(7) : b.nama);
  const judul = jumlah && laporan.value.baris.find(j => j.peran === 'HEADING' && polos(j.nama) === polos(b.nama.slice(7)));
  if (judul) { const s = namaPendek(judul, perKunci); return s === judul.nama ? b.nama : `Jumlah ${s}`; }
  let sama = 0;
  for (let i = perKunci.get(b.induk); i; i = perKunci.get(i.induk)) {
    const j = kata(i.nama);
    let n = 0;
    while (n < k.length && n < j.length && polos(k[n]) === polos(j[n])) n++;
    sama = Math.max(sama, n);
  }
  return sama >= 3 && sama < k.length ? `${jumlah ? 'Jumlah ' : ''}… ${k.slice(sama).join(' ')}` : b.nama;
}
const pendek = computed(() => {
  if (!hp.value) return new Map();
  const perKunci = new Map(laporan.value.baris.map(b => [b.k, b]));
  return new Map(laporan.value.baris.map(b => [b.k, namaPendek(b, perKunci)]));
});
const namaTampil = b => (utuh.value === b.k ? b.nama : pendek.value.get(b.k) ?? b.nama);
function ketuk(b) {
  if (hp.value) utuh.value = utuh.value === b.k ? null : b.k;
  lipatSatu(b);
}

// ---- angka ----
const perSaham = b => b.peran === 'EPS';
/** Pembagi tampilan persen: pendapatan untuk laba rugi dan arus kas, jumlah aset untuk neraca. */
const pembagi = computed(() => {
  if (jenis.value === 'balance') return laporan.value.grafik.aset ?? [];
  const r = data.value?.laporan?.income, per = new Map((r?.periode ?? []).map((p, i) => [p.kunci, r.grafik?.pendapatan?.[i]]));
  return kolom.value.map(p => per.get(p.kunci) ?? null);
});
const dasarPersen = computed(() => (jenis.value === 'balance' ? 'jumlah aset' : data.value?.laporan?.income?.grafik?.dasar ?? 'pendapatan'));
const uang = (v, tetap = Math.abs(v) >= 1e12) => satuan(v, { tetap, tingkat: TINGKAT_KMBT });
const angka = (v, d) => v.toLocaleString('id-ID', { maximumFractionDigits: d });
function isi(b, i) {
  let v = b.nilai[i];
  if (v === null || v === undefined || (b.dihitung && terbuka(b))) return ''; // judul tidak punya angka di laporannya, jadi jumlahnya hanya muncul saat rinciannya ditutup
  if (b.kurang) v = -v;
  let teks;
  if (perSaham(b)) teks = angka(Math.abs(v), uangTampil.value === 'USD' ? 5 : 2);
  else if (mode.value === 'percent') { if (!pembagi.value[i]) return ''; teks = `${angka(Math.abs(v / pembagi.value[i]) * 100, 1)}%`; }
  else teks = uang(Math.abs(v));
  return v < 0 ? `(${teks})` : teks;
}
const merah = (b, i) => b.nilai[i] < 0 && !b.kurang && !/^(beban|pembayaran|pembentukan)/i.test(b.nama);
const kosong = (b, i) => b.nilai[i] === null || b.nilai[i] === undefined;
const tanpaAngka = b => b.peran === 'HEADING' && terbuka(b) && b.nilai.every((_, i) => isi(b, i) === '' && !(b.tahan?.[i] && !b.dihitung));
const kelas = b => ({ 'fs-judul': tanpaAngka(b), 'row-bold': b.peran === 'HEADING' && b.lvl < 2, 'row-highlight': b.peran === 'TOTAL', 'row-parent': punyaAnak.value.has(b.k), 'fs-pecahan': punyaAnak.value.has(b.k) && b.lvl >= 2 && b.dihitung !== 'jumlah', 'sub-row': b.peran === 'DETAIL' && b.lvl > 0 });

// ---- asal angka, dibuka dengan mengetuk angkanya ----
/** Angka kuartal yang tidak bisa dipisahkan karena akunnya hanya ada di salah satu dari dua laporan yang diselisihkan. */
function lihatSebab(b, i) {
  const p = kolom.value[i], [kini, lalu] = p.dari;
  rinci.value = {
    nama: b.nama, periode: p.label, nilai: 'Tidak ditampilkan',
    asal: {
      lalu: `Akun ini belum ada di laporan ${lalu}, baru muncul di laporan ${kini}. Selisihnya akan terbaca sebagai angka satu kuartal, padahal bisa jadi angka sejak awal tahun.`,
      kini: `Akun ini ada di laporan ${lalu}, tapi tidak ada lagi di laporan ${kini}. Mungkin digabung ke akun lain atau berganti nama.`,
      susut: `Angka akun ini sejak awal tahun turun antara laporan ${lalu} dan ${kini}, padahal akun seperti ini seharusnya hanya bertambah. Biasanya karena isinya diubah, misalnya klaim dimasukkan ke premi, jadi selisihnya bukan angka ${p.label}.`,
      pindah: `Sebagian isi akun ini berpindah ke atau dari akun lain di kelompok yang sama antara laporan ${lalu} dan ${kini}.`,
    }[b.tahan[i]],
    file: [p.file, p.file_lalu].filter(Boolean), sel: 'Angka sejak awal tahun ada di pilihan Kumulatif.', kurs: '',
  };
}
/** Pos "lainnya" yang mungkin menampung akun yang belum, atau tidak lagi, dipisah di salah satu laporan. */
function peringatan(b, i) {
  const p = kolom.value[i], [kini, lalu] = p.dari ?? [], beban = /^beban/i.test(b.nama);
  const per = s => (b.waspada?.[i] ?? []).filter(a => a.sebab === s).map(a => a.akun).join(', ');
  const c = [];
  if (per('lalu')) c.push(`${per('lalu')} baru dipisah di laporan ${kini}. Kalau sampai laporan ${lalu} masih tergabung di sini, ${beban ? 'beban' : 'angka'} ${p.label} ini terbaca terlalu rendah.`);
  if (per('kini')) c.push(`${per('kini')} tidak lagi dipisah di laporan ${kini}. Kalau sekarang tergabung di sini, ${beban ? 'beban' : 'angka'} ${p.label} ini terbaca terlalu tinggi.`);
  if (per('susut')) c.push(`Angka sejak awal tahunnya turun antara laporan ${lalu} dan ${kini}. Bisa karena koreksi, bisa juga karena isinya dipindah ke akun lain.`);
  return c.join(' ');
}
function lihatAsal(b, i) {
  if (kosong(b, i)) return;
  const p = kolom.value[i], nomor = b.sel?.[i], v = b.nilai[i], asli = perSaham(b) ? angka(v, 5) : angka(v, 0);
  const asal = b.peran === 'HEADING'
    ? (b.dihitung === 'jumlah' ? 'Diambil dari baris jumlahnya.' : 'Jumlah rincian di bawahnya.')
    : p.dari ? `${p.dari[0]} dikurangi ${p.dari[1]}.` : '';
  rinci.value = {
    nama: b.nama, periode: p.label, nilai: `${uangTampil.value} ${asli}`, asal,
    file: [p.file, p.file_lalu].filter(Boolean),
    sel: !nomor && p.tambalan && b.peran !== 'HEADING' ? `Selnya kosong di file ini, diisi dari kolom pembanding ${p.tambalan}` : nomor ? `Lembar ${p.lembar}, sel ${p.kolom}${nomor}` : `Lembar ${p.lembar}`,
    kurs: p.kurs ? `Kurs ${angka(p.kurs, 0)}${p.kurs_bawaan ? ' (perkiraan, kurs kuartal itu belum ada)' : ''}` : '',
    awas: peringatan(b, i),
  };
}
const catatan = computed(() => {
  const c = [], k = laporan.value.kosong ?? [], x = laporan.value.tidak_seimbang ?? [];
  if (kolom.value.some(p => p.kolom === 'C')) c.push('* dari kolom pembanding di laporan setahun sesudahnya.');
  const isian = kolom.value.filter(p => p.tambalan).map(p => p.label);
  if (isian.length) c.push(`Sel yang kosong di file ${isian.join(', ')} diisi dari laporan setahun sesudahnya.`);
  const lepas = kolom.value.filter(p => p.tidak_pas && p.kolom === 'B').map(p => p.label);
  if (lepas.length) c.push(`Rincian ${lepas.slice(0, 4).join(', ')} di filenya tidak lengkap atau tidak pas dengan jumlahnya.`);
  const tahan = kolom.value.filter((_, i) => laporan.value.baris.some(b => b.tahan?.[i])).map(p => p.label);
  if (tahan.length) c.push(`n/a (${tahan.join(', ')}): akunnya hanya ada di salah satu laporan yang diselisihkan, atau isinya berubah, jadi angka kuartalnya tidak ditampilkan. Angka sejak awal tahun ada di Kumulatif.`);
  if (laporan.value.baris.some(b => b.waspada)) c.push('! mungkin ikut bergeser karena akun lain dipindah, ketuk angkanya untuk rinciannya.');
  if (k.length) c.push(`${k.slice(0, 3).map(p => p.label).join(', ')} belum bisa dihitung, laporan ${k.slice(0, 3).map(p => p.butuh).join(', ')} belum ada.`);
  for (const t of x) c.push(`Neraca ${kolom.value[t.i]?.label} di filenya selisih ${uang(Math.abs(t.selisih))}.`);
  if (mode.value === 'percent') c.push(`Persen dari ${dasarPersen.value}.`);
  if (konversi.value) c.push(`Dikonversi dari ${data.value.mata_uang_asli}: neraca memakai kurs akhir periode, laba rugi dan arus kas memakai rata-rata kurs kuartal-kuartalnya.`);
  return c;
});

// ---- grafik ----
function gambar() {
  nextTick(() => {
    bagan?.destroy(); bagan = null;
    const kanvas = document.getElementById('fsChartCanvas');
    if (tampilan.value !== 'chart' || !kanvas || !window.Chart || !kolom.value.length) return;
    const g = laporan.value.grafik, balik = a => [...(a ?? kolom.value.map(() => null))].reverse();
    const batang = (label, isi, warna) => ({ type: 'bar', label, data: balik(isi), backgroundColor: `${warna}D9`, borderColor: warna, borderWidth: 1, yAxisID: 'y' });
    const garis = (label, isi, warna, sumbu) => ({ type: 'line', label, data: balik(isi), borderColor: warna, backgroundColor: warna, borderWidth: 2, pointRadius: 4, tension: 0.2, spanGaps: true, yAxisID: sumbu });
    const margin = (g.laba ?? []).map((v, i) => (v !== null && g.pendapatan?.[i] ? Math.round((v / g.pendapatan[i]) * 1000) / 10 : null));
    const datasets = {
      income: () => [batang('Pendapatan', g.pendapatan, '#A78BFA'), batang('Laba bersih', g.laba, '#4DA6FF'), garis('Margin laba bersih', margin, '#4DD0E1', 'y1')],
      balance: () => [batang('Jumlah aset', g.aset, '#4DA6FF'), batang('Jumlah liabilitas', g.liabilitas, '#2DD4BF'), garis('Jumlah ekuitas', g.ekuitas, '#00C878', 'y')],
      cashflow: () => [batang('Arus kas operasi', g.operasi, '#4DD0E1'), batang('Arus kas investasi', g.investasi, '#F0A94B'), batang('Arus kas pendanaan', g.pendanaan, '#A78BFA')],
    }[jenis.value]();
    const grid = { color: window.getTerminalChartTheme?.().grid ?? 'rgba(122,128,140,0.2)' }, abu = '#9aa0a6';
    bagan = new window.Chart(kanvas.getContext('2d'), {
      type: 'bar',
      data: { labels: kolom.value.map(p => p.label).reverse(), datasets },
      options: {
        responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { labels: { color: abu, font: { size: 11 } } },
          tooltip: { backgroundColor: '#181e29', borderColor: '#2e3646', borderWidth: 1, titleColor: '#e8eaed', bodyColor: '#e8eaed',
            callbacks: { label: c => `${c.dataset.label}: ${c.dataset.yAxisID === 'y1' ? `${angka(c.parsed.y, 1)}%` : uang(c.parsed.y)}` } },
        },
        scales: {
          x: { ticks: { color: abu }, grid },
          y: { position: 'left', ticks: { color: abu, callback: v => uang(v, false) }, grid },
          ...(jenis.value === 'income' ? { y1: { position: 'right', ticks: { color: '#4DD0E1', callback: v => `${v}%` }, grid: { drawOnChartArea: false } } } : {}),
        },
      },
    });
  });
}

const wadahTabel = ref(null);
const geser = arah => wadahTabel.value?.scrollBy({ left: arah * 260, behavior: 'smooth' });
function gantiMataUang(m) { if (uangTampil.value !== m) { mataUang.value = m; muat(); } }

watch(periode, () => muat());
watch([jenis, tampilan], () => { rinci.value = null; gambar(); });

const kodeAktif = () => (document.getElementById('tlTicker')?.innerText || window.active || '').trim();
onMounted(() => {
  // Dipanggil mesin Terminal saat tab dibuka dan saat temanya berganti.
  window.renderFs = () => { const tk = kodeAktif(); if (!tk || tk === '—') return; tk === kode.value && data.value ? gambar() : muat(tk); };
  window.renderFs();
  const el = document.getElementById('tlTicker');
  if (el) {
    pengamat = new MutationObserver(() => { const tk = kodeAktif(); if (tk && tk !== '—' && tk !== kode.value) muat(tk); });
    pengamat.observe(el, { childList: true, characterData: true, subtree: true });
  }
});
onMounted(() => layarHp.addEventListener('change', gantiLayar));
onBeforeUnmount(() => { layarHp.removeEventListener('change', gantiLayar); pengamat?.disconnect(); bagan?.destroy(); });
</script>

<template>
  <div class="contents">
    <div class="view" id="v-fs" style="display:none">
      <div class="card fs-control-card">
        <div class="fs-controls">
          <div class="fs-pills">
            <button v-for="[v, t] in JENIS" :key="v" class="fs-pill" :class="{ active: jenis === v }" :aria-pressed="jenis === v" @click="jenis = v">{{ t }}</button>
          </div>

          <div class="fs-options">
            <button class="fs-btn-outline" :title="semuaTerbuka ? 'Tutup semua rincian' : 'Buka semua rincian'" @click="lipatSemua">
              <span class="fs-btn-icon">{{ semuaTerbuka ? '⊟' : '⊞' }}</span>
              <span>{{ semuaTerbuka ? 'Tutup Semua' : 'Buka Semua' }}</span>
            </button>

            <PilihMenu v-model="periode" class="fs-select" :pilihan="PERIODE" nama="Periode laporan" />

            <div class="fs-toggle-grp" title="Pilih Mata Uang (USD / IDR)">
              <button v-for="m in ['USD', 'IDR']" :key="m" class="fs-btn" :class="{ active: uangTampil === m }" :aria-pressed="uangTampil === m" @click="gantiMataUang(m)">{{ m }}</button>
            </div>

            <div class="fs-toggle-grp">
              <button class="fs-btn" :class="{ active: mode === 'currency' }" :aria-pressed="mode === 'currency'" :title="`Nominal ${uangTampil}`" @click="mode = 'currency'">{{ uangTampil === 'USD' ? '$' : 'Rp' }}</button>
              <button class="fs-btn" :class="{ active: mode === 'percent' }" :aria-pressed="mode === 'percent'" :title="`Persen dari ${dasarPersen}`" @click="mode = 'percent'">%</button>
            </div>

            <div class="fs-toggle-grp">
              <button class="fs-btn" :class="{ active: tampilan === 'table' }" :aria-pressed="tampilan === 'table'" title="Tampilan tabel" @click="tampilan = 'table'">Tabel</button>
              <button class="fs-btn" :class="{ active: tampilan === 'chart' }" :aria-pressed="tampilan === 'chart'" title="Tampilan grafik" @click="tampilan = 'chart'">Grafik</button>
            </div>
          </div>
        </div>
      </div>

      <div class="card fs-content-card" :class="{ 'fs-padat': tampilan === 'table' }">
        <div class="chd" style="margin-bottom:14px">
          <div class="chd-left">
            <div class="t">Laporan Keuangan {{ kode }}</div>
            <div class="h">{{ { income: 'Laba rugi', balance: 'Neraca', cashflow: 'Arus kas' }[jenis] }} &middot; {{ periode }} &middot; {{ mode === 'currency' ? uangTampil : 'Persentase' }}<template v-if="data?.terakhir"> &middot; laporan terakhir {{ data.terakhir }}</template></div>
            <div v-if="mode === 'currency' && kolom.length" class="h fs-huruf">K ribu, M juta, B miliar, T triliun<template v-if="konversi"> &middot; dikonversi dari {{ data.mata_uang_asli }}</template></div>
          </div>
          <div v-if="tampilan === 'table' && kolom.length" class="fs-kanan">
            <input v-model="cari" type="search" class="fs-cari" placeholder="Cari akun" aria-label="Cari akun" autocomplete="off">
            <div class="chd-scroll-arrows">
              <button class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri" @click="geser(-1)">‹</button>
              <button class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan" @click="geser(1)">›</button>
            </div>
          </div>
        </div>

        <div v-if="memuat && !kolom.length" class="fs-loading">
          <div class="fs-spinner"></div>
          <span>Memuat Laporan Keuangan {{ kode }}...</span>
        </div>

        <div v-else-if="gagal" class="nodata">
          Laporan keuangan {{ kode }} gagal dimuat
          <span><button class="fs-btn-outline" @click="muat()">Coba lagi</button></span>
        </div>

        <div v-else-if="!kolom.length" class="nodata">
          <template v-if="data?.sedang_dimasukkan">Laporan keuangan {{ kode }} sedang dimasukkan<span>Filenya sudah ada di arsip. Coba buka lagi nanti.</span><span v-if="data.catatan_admin">Hanya terlihat admin. {{ data.catatan_admin }}</span></template>
          <template v-else-if="data?.ada_xlsx">Belum ada angka {{ periode }} untuk {{ kode }}<span>Pilih periode lain. {{ catatan.join(' ') }}</span></template>
          <template v-else>Laporan keuangan {{ kode }} belum ada<span>File xlsx resminya dari IDX belum masuk, jadi tidak ada angka yang ditampilkan.</span></template>
        </div>

        <div v-else :class="{ 'fs-ganti': memuat }">
          <div v-if="tampilan === 'table'" ref="wadahTabel" class="fs-table-wrapper">
            <table class="fs-table">
              <thead>
                <tr>
                  <th class="col-item">Akun ({{ mode === 'percent' ? '%' : uangTampil }})</th>
                  <th v-for="p in kolom" :key="p.kunci" class="col-val" :title="p.file">{{ p.label }}{{ p.kolom === 'C' ? '*' : '' }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="b in baris" :key="b.k" :class="kelas(b)" @click="ketuk(b)">
                  <td>
                    <span class="fs-nama" :class="{ 'fs-utuh': utuh === b.k }" :style="{ paddingLeft: `${b.lvl * (hp ? 5 : 12)}px` }">
                      <button v-if="punyaAnak.has(b.k)" type="button" class="fs-buka" :aria-expanded="terbuka(b)" :title="b.en"><span class="chevron">{{ terbuka(b) ? '▼' : '▶' }}</span><span class="fs-teks">{{ namaTampil(b) }}</span></button>
                      <span v-else class="fs-teks" :title="b.en">{{ namaTampil(b) }}</span>
                    </span>
                  </td>
                  <td v-for="(p, i) in kolom" :key="p.kunci" :class="{ neg: merah(b, i), 'fs-kosong': kosong(b, i) }">
                    <button v-if="b.tahan?.[i]" v-show="!b.dihitung || !terbuka(b)" type="button" class="fs-angka fs-tahan" :aria-label="`${b.nama} ${p.label} tidak ditampilkan, lihat alasannya`" @click.stop="lihatSebab(b, i)">n/a</button>
                    <button v-else-if="isi(b, i)" type="button" class="fs-angka" @click.stop="lihatAsal(b, i)"><span v-if="b.waspada?.[i]" class="fs-awas" title="Mungkin ikut bergeser">!</span>{{ isi(b, i) }}</button>
                    <template v-else-if="b.peran !== 'HEADING'">-</template>
                  </td>
                </tr>
                <tr v-if="!baris.length"><td :colspan="kolom.length + 1" class="fs-tak-ketemu">Tidak ada akun "{{ cari }}" di laporan ini</td></tr>
              </tbody>
            </table>
          </div>
          <div v-else class="h300"><canvas id="fsChartCanvas"></canvas></div>
          <p v-if="catatan.length" class="fs-catatan">{{ catatan.join(' ') }}</p>
        </div>
      </div>

      <Teleport to="body">
        <div v-if="rinci" class="fs-latar" @click="rinci = null">
          <div class="fs-asal" role="dialog" aria-label="Asal angka" @click.stop>
            <button type="button" class="fs-tutup" aria-label="Tutup" @click="rinci = null">×</button>
            <div class="fs-asal-nama">{{ rinci.nama }} &middot; {{ rinci.periode }}</div>
            <div class="fs-asal-nilai">{{ rinci.nilai }}</div>
            <div v-if="rinci.awas" class="fs-asal-awas">{{ rinci.awas }}</div>
            <div v-if="rinci.asal">{{ rinci.asal }}</div>
            <div v-if="rinci.kurs">{{ rinci.kurs }}</div>
            <div class="fs-asal-file">{{ rinci.sel }}<br><template v-for="f in rinci.file" :key="f">{{ f }}<br></template></div>
          </div>
        </div>
      </Teleport>
    </div>
  </div>
</template>

<style scoped>
.fs-control-card {
  padding: 12px 16px;
  margin-bottom: 14px;
}
.fs-controls {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}
.fs-pills {
  display: inline-flex;
  background: #09100e;
  border-radius: 8px;
}
.fs-pill {
  background: transparent;
  border: 1px solid #23322d;
  color: var(--text-dim, #8fa09a);
  padding: 5px 14px;
  font-size: 11.5px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-pill:hover {
  color: #e7efe9;
  background: rgba(53, 208, 111, 0.12);
}
.fs-pill.active {
  background: #1d2a21 !important;
  color: #7ddc97 !important;
  border-color: #2c4a35!important;
  font-weight: 700 !important;
  box-shadow: 0 1px 2px rgba(0,0,0,0.2) !important;
  border-radius: 2px !important;
}
.fs-options {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.fs-btn-outline {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #09100e;
  border: 1px solid #23322d;
  color: #8fa09a;
  border-radius: 9999px;
  padding: 4px 12px;
  font-size: 11.5px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-btn-outline:hover {
  color: #35d06f;
  border-color: #35d06f;
  background: rgba(53, 208, 111, 0.08);
}
.fs-btn-icon {
  font-size: 13px;
}
.fs-select {
  background: #09100e;
  border: 1px solid #23322d;
  color: #e8eaed;
  border-radius: 9999px;
  padding: 4px 12px;
  font-size: 11.5px;
  font-weight: 500;
  cursor: pointer;
}
.fs-toggle-grp {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  background: #09100e;
  border: 1px solid #23322d;
}
.fs-btn {
  background: transparent;
  border: none;
  color: #8fa09a;
  padding: 4px 11px;
  font-size: 11.5px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-btn:hover {
  color: #fff;
  background: rgba(53, 208, 111, 0.12);
}
.fs-btn.active {
  background: #1d2a21 !important;
  color: #7ddc97 !important;
  border-color: #2c4a35!important;
  font-weight: 700;
}
.fs-content-card {
  padding: 16px;
}
.fs-loading {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #9aa0a6;
  padding: 30px 0;
  justify-content: center;
}
.fs-spinner {
  width: 18px;
  height: 18px;
  border: 2px solid rgba(0, 200, 120, 0.2);
  border-top-color: #00c878;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}

/* Stockbit Table Styling */
.fs-table-wrapper {
  overflow-x: auto;
  width: 100%;
}
.fs-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12.5px;
  color: #e8eaed;
  font-family: var(--mono, system-ui);
}
.fs-table th, .fs-table td {
  padding: 9px 12px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
  white-space: nowrap;
}
.fs-table th {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #9aa0a6;
  background: rgba(0, 0, 0, 0.2);
}
.fs-table .col-item {
  text-align: left;
  min-width: 280px;
  position: sticky;
  left: 0;
  background: #0c1311;
  z-index: 1;
}
@media (max-width: 767px) {
  .fs-table .col-item, .fs-table th {
    position: static !important;
    left: auto !important;
    top: auto !important;
    min-width: 160px !important;
    background: transparent !important;
  }
}
.fs-table .col-val {
  text-align: right;
  min-width: 110px;
}
.fs-table tbody tr:hover {
  background: rgba(255, 255, 255, 0.03);
}
.fs-table td {
  text-align: right;
}
.fs-table td:first-child {
  text-align: left;
}
.row-bold {
  font-weight: 600;
}
.row-highlight {
  font-weight: 700;
  background: rgba(0, 200, 120, 0.04);
}
.row-primary {
  font-weight: 700;
  color: #00c878;
  border-bottom: 2px solid rgba(0, 200, 120, 0.3) !important;
}
.row-parent {
  font-weight: 600;
  cursor: pointer;
  user-select: none;
  transition: background 0.15s ease;
}
.row-parent:hover td:first-child {
  color: #35d06f;
}
.chevron {
  display: inline-block;
  width: 14px;
  font-size: 9px;
  color: #8fa09a;
  margin-right: 4px;
  transition: transform 0.2s ease;
}
.indent-1 {
  padding-left: 24px !important;
  color: #bdc1c6;
}
.indent-2 {
  padding-left: 38px !important;
  color: #9aa0a6;
}
.sub-row td {
  font-size: 11.5px;
  background: rgba(0, 0, 0, 0.2);
  border-bottom: 1px solid rgba(255, 255, 255, 0.03);
}
.neg {
  color: #ff5252;
}
.h300 {
  height: 320px;
}

.fs-kanan {
  display: flex;
  align-items: center;
  gap: 8px;
}
.fs-kanan .chd-scroll-arrows {
  display: inline-flex;
}
.fs-pecahan,
.fs-pecahan td {
  font-weight: 400 !important;
}
.fs-cari {
  width: 170px;
  height: 30px;
  padding: 0 10px;
  border: 1px solid var(--border);
  border-radius: 4px;
  background: var(--panel-alt);
  color: var(--text);
  font-size: 12px;
}
.fs-nama,
.fs-buka {
  display: block;
  text-align: left;
  white-space: normal;
}
.fs-nama {
  max-width: 460px;
}
.fs-buka,
.fs-angka {
  border: 0;
  padding: 0;
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.fs-angka:hover {
  text-decoration: underline dotted;
  text-underline-offset: 3px;
}
.fs-table td.neg .fs-angka {
  color: var(--red, #ff5252);
}
.fs-kosong,
.fs-tahan {
  color: var(--text-dim);
}
.fs-awas {
  display: inline-block;
  width: 14px;
  height: 14px;
  margin-right: 5px;
  border: 1px solid var(--amber, #d99a2b);
  border-radius: 50%;
  color: var(--amber, #d99a2b);
  font-size: 10px;
  font-weight: 700;
  line-height: 12px;
  text-align: center;
}
.fs-asal-awas {
  margin: 0 0 6px;
  padding-left: 8px;
  border-left: 2px solid var(--amber, #d99a2b);
}
.fs-tahan {
  text-decoration: underline dotted;
  text-underline-offset: 3px;
}
.fs-ganti {
  opacity: 0.5;
}
.fs-tak-ketemu {
  padding: 24px 12px !important;
  text-align: center !important;
  color: var(--text-dim);
}
.fs-catatan {
  margin: 10px 0 0;
  font-size: 11.5px;
  line-height: 1.5;
  color: var(--text-dim);
}
/* Kolom nama akun tetap di tempatnya saat tabel digeser; latarnya harus pekat supaya angka di bawahnya tidak tembus. */
#v-fs .fs-table tbody td:first-child {
  --warna: transparent;
  background: linear-gradient(var(--warna), var(--warna)), var(--tr-muka, var(--panel)) !important;
}
@media (min-width: 768px) {
  .fs-table-wrapper {
    max-height: min(78vh, 900px);
    overflow: auto;
  }
  .fs-table thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: var(--panel) !important;
  }
  .fs-table thead th.col-item {
    z-index: 3;
  }
  #v-fs .fs-table tbody td:first-child {
    position: sticky;
    left: 0;
    z-index: 1;
    box-shadow: inset -1px 0 var(--border);
  }
  #v-fs .fs-table tbody .row-highlight td:first-child {
    --warna: rgba(0, 200, 120, 0.04);
  }
  html[data-theme="dark"] #v-fs .fs-table tbody .sub-row td:first-child {
    --warna: rgba(0, 0, 0, 0.2);
  }
  #v-fs .fs-table tbody tr:hover td:first-child {
    --warna: rgba(125, 140, 135, 0.08);
  }
  #v-fs .fs-table tbody td:first-child:last-child {
    position: static;
    box-shadow: none;
  }
}
/* Di desktop lebar tabel mengikuti banyaknya periode, supaya nama akun dan angkanya berdekatan. */
@media (min-width: 768px) {
  #v-fs .fs-control-card,
  #v-fs .fs-padat {
    grid-column: 1 / -1 !important;
    justify-self: start;
    width: fit-content !important;
    min-width: min(772px, 100%) !important;
    max-width: 100%;
  }
  .fs-padat .fs-table {
    width: max-content;
    min-width: 100%;
  }
  .fs-padat .col-item {
    width: 400px;
  }
  .fs-padat .fs-nama {
    max-width: 376px;
  }
  .fs-padat .fs-catatan {
    width: 0;
    min-width: 100%;
  }
}
/* Di HP kolom nama sempit dan paling banyak dua baris, supaya layar terpakai untuk angkanya. Nama lengkapnya muncul saat diketuk. */
@media (max-width: 767px) {
  #v-fs .fs-table tr > :first-child {
    width: clamp(118px, 33vw, 150px) !important;
    min-width: clamp(118px, 33vw, 150px) !important;
    max-width: clamp(118px, 33vw, 150px) !important;
    padding-left: 0 !important;
  }
  #v-fs .fs-table :is(td, th) {
    padding: 4px !important;
    font-size: 11.5px !important;
    line-height: 1.25;
  }
  #v-fs .fs-table .col-val {
    min-width: 58px !important;
  }
  .fs-nama:not(.fs-utuh) .fs-teks {
    display: -webkit-box;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
  }
  .row-highlight .fs-nama:not(.fs-utuh) .fs-teks {
    -webkit-line-clamp: 3;
  }
  /* Judul yang barisnya memang tanpa angka memakai lebar layar, jadi cukup satu baris. */
  .fs-judul .fs-nama:not(.fs-utuh) .fs-teks {
    display: block;
    width: max-content;
    max-width: calc(100vw - 64px);
    white-space: nowrap;
    text-overflow: ellipsis;
  }
  .fs-judul .fs-utuh .fs-teks {
    width: calc(100vw - 64px);
  }
  .fs-buka {
    display: flex;
    align-items: baseline;
  }
  .fs-buka .chevron {
    flex: none;
    width: 11px;
    margin-right: 2px;
  }
}
@media (min-width: 768px) and (max-width: 1100px) {
  .fs-nama {
    max-width: 300px;
  }
}
@media (max-width: 767px) {
  .fs-kanan {
    width: 100%;
    justify-content: space-between;
  }
  .fs-cari {
    flex: 1;
    height: 36px;
    font-size: 16px;
  }
}
.fs-latar {
  position: fixed;
  inset: 0;
  z-index: 100000;
  display: grid;
  place-items: center;
  padding: 16px;
  background: rgba(0, 0, 0, 0.35);
}
.fs-asal {
  position: relative;
  width: min(420px, 100%);
  padding: 14px 40px 14px 16px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--panel);
  color: var(--text);
  font-family: var(--font-sans);
  font-size: 12.5px;
  line-height: 1.55;
  box-shadow: 0 10px 28px rgba(0, 0, 0, 0.28);
}
.fs-asal-nama {
  color: var(--text-dim);
}
.fs-asal-nilai {
  margin: 2px 0 6px;
  font-size: 17px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
.fs-asal-file {
  margin-top: 6px;
  color: var(--text-dim);
  overflow-wrap: anywhere;
}
.fs-tutup {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 36px;
  height: 36px;
  border: 0;
  background: none;
  color: var(--text-dim);
  font-size: 20px;
  cursor: pointer;
}
</style>
