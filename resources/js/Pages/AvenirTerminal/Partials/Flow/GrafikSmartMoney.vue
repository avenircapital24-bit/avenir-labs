<script setup>
/**
 * Grafik Avenir Smart Money: satu kanvas bertingkat dengan satu sumbu waktu. Atas: candle dengan volume di dasarnya, LPM (sumbu kiri),
 * swing Dow, dan pita fase. Tengah: intensitas big money. Bawah: inventory (kanan) dan average cost (kiri).
 * Geser untuk mundur, cubit atau Ctrl dan roda untuk memperbesar. Angkanya muncul selama ditahan.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { dalamPiksel, lukisBatang, lukisCandle, tandaWaktu, ukuranCandle } from '@/terminal/grafik/candle.mjs';
import { FASE } from '@/terminal/flow/smart-money.mjs';
import { persenTanda, poin, rasio, ringkas, tanggal } from '@/terminal/flow/format.mjs';
import { BIRU, HIJAU, MERAH } from './warna';

const props = defineProps({ hasil: { type: Object, required: true }, lapisan: { type: Object, required: true }, banyak: { type: Number, default: 0 }, kode: { type: String, required: true } });
const LPM = '#2fb5a5', MODAL = '#e8873a', RITEL = '#c792ea', MA20 = 'rgba(242,193,78,.9)', MA60 = 'rgba(183,148,246,.9)';
const kanvas = ref(null), tunjuk = ref(null), turunkan = ref(false), gagal = ref(false);
let bagan = null, pantau = null, tunggu = 0, tinggi = null;

const angka = (v, d = 0) => v.toLocaleString('id-ID', { maximumFractionDigits: d });
const seribu = v => (Math.abs(v) >= 1e6 ? angka(v / 1e6, 1) + 'jt' : Math.abs(v) >= 1000 ? angka(v / 1000, v >= 1e4 || v % 1000 === 0 ? 0 : 1) + 'rb' : angka(v));
const deret = computed(() => (props.banyak ? props.hasil.R.slice(-props.banyak) : props.hasil.R));
/** Sumbunya hari bursa: hari yang ada harganya tetapi broker summary-nya kosong tetap punya tempat, dengan r = null. */
const baris = computed(() => {
  const { P } = props.hasil, R = deret.value, ada = new Map(R.map(r => [r.i, r])), a = [];
  for (let i = R[0].i; i <= R.at(-1).i; i++) { const r = ada.get(i) ?? null; if (r || P.vol[i] > 0) a.push({ i, d: P.d[i], r }); }
  return a;
});
/** LPM dibaca dari awal rentang, jadi sesi pertama selalu nol. */
const lpm = computed(() => baris.value.map(b => (b.r ? (b.r.lpm - deret.value[0].lpm) * 100 : null)));

function gambar(tetap = false) {
  const Chart = window.Chart;
  if (!kanvas.value || !Chart) return;
  const jendela = tetap && bagan ? [bagan.scales.x.min, bagan.scales.x.max] : null;
  bagan?.destroy(); tunjuk.value = null;
  const { P, K, kini } = props.hasil, R = deret.value, B = baris.value, isi = f => B.map(b => (b.r ? f(b.r) : null)), T = props.lapisan, n = B.length, akar = getComputedStyle(kanvas.value), sempit = kanvas.value.parentElement.clientWidth < 520;
  const terang = (akar.color.match(/[\d.]+/g) ?? [255]).slice(0, 3).reduce((q, v) => q + +v, 0) < 380, redup = akar.getPropertyValue('--text-dim').trim() || '#8fa39a';
  const garis = terang ? 'rgba(16,20,17,.12)' : 'rgba(255,255,255,.07)', tepi = terang ? '#aab4ac' : '#344139', huruf = `10px ${akar.fontFamily}`, NAIK = terang ? '#0f9f6a' : HIJAU, TURUN = terang ? '#e03a52' : MERAH, dasarKartu = akar.getPropertyValue('--panel').trim() || (terang ? '#fff' : '#131f1a');

  const intensitas = isi(r => (r.intensitas == null ? 0 : (r.hari === 'jual' ? -1 : 1) * Math.log2(1 + r.intensitas))), batas = Math.max(1.2, ...intensitas.map(Math.abs)) * 1.14;
  let tingkat = [1, 2, 4, 8, 16, 32, 64, 128, 256].filter(k => Math.log2(1 + k) <= batas * 0.78);
  while (tingkat.length > 2) tingkat = tingkat.filter((_, q) => (tingkat.length - 1 - q) % 2 === 0);
  const angkaLpm = lpm.value.filter(v => v != null), lo = Math.min(...angkaLpm), hi = Math.max(...angkaLpm), ruang = Math.max(1, (hi - lo) * 0.08), y1 = [lo - ruang, hi + ruang];

  // Garis asing dan ritel dipetakan ke tinggi panel LPM: yang dibaca bentuknya, angkanya ada saat grafik ditahan.
  let a = 0, b = 0; const asing = isi(r => (a += r.g.as / r.adv)), ritel = isi(r => (b += r.g.ri / r.adv)), semua = [...asing, ...ritel].filter(v => v != null), kLo = Math.min(...semua), kHi = Math.max(...semua);
  const peta = v => (v == null ? null : kHi - kLo < 1e-9 ? (y1[0] + y1[1]) / 2 : y1[0] + (y1[1] - y1[0]) * (0.06 + 0.88 * (v - kLo) / (kHi - kLo)));
  const modal = isi(r => r.cost), adaModal = modal.filter(v => v != null);

  // Lebar sumbu mengikuti tulisan terpanjangnya, supaya ruangnya dipakai grafik.
  const muat = daftar => { const c = kanvas.value.getContext('2d'); c.font = huruf; return Math.ceil(Math.max(...daftar.map(t => c.measureText(t).width))) + 13; };
  const HARGA = muat([angka(Math.max(...R.map(r => P.h[r.i]))), '−16×', seribu(Math.max(...R.map(r => r.inv)))]) + 2;
  const lain = [...(T.lpm ? y1.map(v => poin(v, 0)) : []), ...(T.inv && adaModal.length ? adaModal.map(seribu) : [])], LAIN = lain.length ? muat(lain) : 6;

  const lebar = c => c.scales.x.getPixelForValue(1) - c.scales.x.getPixelForValue(0);
  const swing = new Map(B.map((b, k) => [b.i, k])), tanda = K.swing.filter(v => v.pasti <= kini.i && swing.has(v.i) && v.label.length === 2);
  const lukis = { id: 'flwSme',
    beforeDatasetsDraw(c) {
      const { ctx, chartArea: L, scales: { x, y } } = c, w = lebar(c), dpr = c.currentDevicePixelRatio, { badan, sumbu } = ukuranCandle(w, dpr);
      ctx.save(); ctx.beginPath(); ctx.rect(L.left, L.top, L.width, L.height); ctx.clip();
      ctx.fillStyle = terang ? 'rgba(16,20,17,.035)' : 'rgba(255,255,255,.03)';
      const blok = (ya, lalu) => { let s = null; B.forEach((b, k) => { const y = ya(b); if (y && s == null) s = k; if (s != null && (!y || k === n - 1)) { const e = y ? k : k - 1, p = x.getPixelForValue(s) - w / 2, q = x.getPixelForValue(e) + w / 2 - p; ctx.fillRect(p, L.top, q, L.height); lalu?.(p, q); s = null; } }); };
      blok(b => b.r?.datar);
      ctx.fillStyle = terang ? 'rgba(16,20,17,.10)' : 'rgba(255,255,255,.10)';
      blok(b => !b.r, (p, q) => { if (q < 46 || !T.int) return; const t = c.scales.yI; ctx.save(); ctx.fillStyle = redup; ctx.font = huruf; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('kosong', p + q / 2, (t.top + t.bottom) / 2); ctx.restore(); });
      ctx.beginPath(); ctx.rect(L.left, y.top, L.width, y.bottom - y.top); ctx.clip();
      const tampak = B.map((b, k) => [b.i, k]).filter(([, k]) => k >= x.min - 1 && k <= x.max + 1), volume = Math.max(1, ...tampak.map(([i]) => P.vol[i] || 0)), ruangVol = (y.bottom - y.top) * 0.15;
      dalamPiksel(ctx, () => tampak.forEach(([i, k]) => {
        const px = x.getPixelForValue(k), o = P.o[i] > 0 ? P.o[i] : null, naik = P.c[i] >= (o ?? P.c[i - 1] ?? P.c[i]);
        if (P.vol[i] > 0) lukisBatang(ctx, dpr, px, y.bottom - 1, y.bottom - 1 - ruangVol * P.vol[i] / volume, badan, naik ? 'rgba(34,201,141,.32)' : 'rgba(255,92,114,.32)');
        if (P.c[i] > 0) lukisCandle(ctx, dpr, { x: px, o: o && y.getPixelForValue(o), h: y.getPixelForValue(P.h[i]), l: y.getPixelForValue(P.l[i]), c: y.getPixelForValue(P.c[i]), badan, sumbu, warna: naik ? NAIK : TURUN });
      }));
      ctx.restore();
    },
    afterDatasetsDraw(c) {
      const { ctx, chartArea: L, scales: { x, y, yI, yV } } = c, w = lebar(c);
      ctx.save(); ctx.font = huruf; ctx.beginPath(); ctx.rect(L.left, L.top - 2, L.width, L.height + 2); ctx.clip();
      if (T.fase) B.forEach(({ r }, k) => { if (!r) return; ctx.fillStyle = FASE[r.fase][0]; ctx.fillRect(x.getPixelForValue(k) - w / 2, L.top - 2, w + 0.6, 6); });
      if (T.dow) { ctx.textAlign = 'center'; ctx.font = `600 ${huruf}`; tanda.forEach(v => {
        const px = x.getPixelForValue(swing.get(v.i)), atas = v.t === 'H'; if (px < L.left || px > L.right) return;
 const dekat = [-2, -1, 0, 1, 2].map(q => v.i + q).filter(q => q >= 0 && q < P.h.length), ujung = atas ? Math.max(...dekat.map(q => P.h[q])) : Math.min(...dekat.map(q => P.l[q]));
        const tx = Math.max(L.left + 9, Math.min(L.right - 9, px)), ty = atas ? Math.max(L.top + 18, y.getPixelForValue(ujung) - 3) : Math.min(y.bottom - 12, y.getPixelForValue(ujung) + 3);
        ctx.textBaseline = atas ? 'bottom' : 'top'; ctx.lineWidth = 3; ctx.lineJoin = 'round'; ctx.strokeStyle = dasarKartu; ctx.strokeText(v.label, tx, ty);
        ctx.fillStyle = v.label[0] === 'H' ? HIJAU : MERAH; ctx.fillText(v.label, tx, ty); }); }
      ctx.font = huruf; ctx.textAlign = 'left'; ctx.textBaseline = 'top'; ctx.lineWidth = 1;
      const datar = (sc, v, warna, putus) => { const p = Math.round(sc.getPixelForValue(v)) + 0.5; ctx.strokeStyle = warna; ctx.setLineDash(putus ? [3, 3] : []); ctx.beginPath(); ctx.moveTo(L.left, p); ctx.lineTo(L.right, p); ctx.stroke(); ctx.setLineDash([]); };
      const judul = (sc, isi) => { let p = L.left + 6; ctx.strokeStyle = tepi; ctx.beginPath(); ctx.moveTo(L.left, Math.round(sc.top) + 0.5); ctx.lineTo(L.right, Math.round(sc.top) + 0.5); ctx.stroke(); isi.forEach(([t, warna]) => { ctx.fillStyle = warna; ctx.fillText(t, p, sc.top + 4); p += ctx.measureText(t).width; }); };
      if (T.int) { datar(yI, 1, garis, true); datar(yI, -1, garis, true); datar(yI, 0, tepi); judul(yI, [['Intensitas big money  ', redup], ['↑ net beli  ', HIJAU], ['↓ net jual', MERAH]]); }
      if (T.inv) judul(yV, [['Inventory big money', redup], [sempit ? '' : ' (lot), average cost di kiri', redup]]);
      const akhir = B[n - 1].i, py = y.getPixelForValue(P.c[akhir]), warna = P.c[akhir] >= (P.c[akhir - 1] ?? 0) ? NAIK : TURUN, dalam = py > y.top && py < y.bottom;
      if (dalam) { ctx.strokeStyle = warna; ctx.setLineDash([1.5, 2.5]); ctx.beginPath(); ctx.moveTo(L.left, Math.round(py) + 0.5); ctx.lineTo(L.right, Math.round(py) + 0.5); ctx.stroke(); ctx.setLineDash([]); }
      const k = tunjuk.value, ty = tinggi != null && k != null && tinggi > y.top && tinggi < y.bottom ? tinggi : null;
      if (k != null) { const p = Math.round(x.getPixelForValue(k)) + 0.5; ctx.strokeStyle = redup; ctx.setLineDash([3, 3]); ctx.beginPath(); ctx.moveTo(p, L.top); ctx.lineTo(p, L.bottom); if (ty != null) { ctx.moveTo(L.left, Math.round(ty) + 0.5); ctx.lineTo(L.right, Math.round(ty) + 0.5); } ctx.stroke(); ctx.setLineDash([]); }
      ctx.restore();
      // tanda harga terakhir, harga di penunjuk, dan tanggalnya menempel di sumbu
      ctx.save(); ctx.font = `600 ${huruf}`; ctx.textBaseline = 'middle';
      const cap = (p, isi, latar, tulisan) => { ctx.fillStyle = latar; ctx.beginPath(); ctx.roundRect(L.right + 1, p - 8, HARGA - 2, 16, [0, 3, 3, 0]); ctx.fill(); ctx.fillStyle = tulisan; ctx.textAlign = 'left'; ctx.fillText(isi, L.right + 7, p + 0.5); };
      if (dalam) cap(py, angka(P.c[akhir]), warna, terang ? '#fff' : '#07110c');
      if (ty != null) cap(ty, angka(Math.round(y.getValueForPixel(ty))), terang ? '#3b4a42' : '#40514a', '#fff');
      if (k != null) { const t = tanggal(B[k].d), l = ctx.measureText(t).width + 14, p = Math.max(L.left, Math.min(L.right - l, x.getPixelForValue(k) - l / 2)); ctx.fillStyle = terang ? '#3b4a42' : '#40514a'; ctx.beginPath(); ctx.roundRect(p, L.bottom + 2, l, 17, [0, 0, 3, 3]); ctx.fill(); ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.fillText(t, p + l / 2, L.bottom + 11); }
      ctx.restore();
    } };

  const skala = ({ chart }) => {
    let l = Infinity, h = -Infinity; const { min, max } = chart.scales.x;
    for (let k = Math.max(0, Math.floor(min)); k <= Math.min(n - 1, Math.ceil(max)); k++) { const { i, r } = B[k], v = [P.l[i], P.h[i], ...(T.avg && r ? [r.cost] : []), ...(T.ma ? [K.ma20[i], K.ma60[i]] : [])].filter(q => q != null); l = Math.min(l, ...v); h = Math.max(h, ...v); }
    const p = (h - l) * (T.dow ? 0.1 : 0.06) || 1; if (h >= l) Object.assign(chart.options.scales.y, { min: l - (h - l || 1) * 0.24, max: h + p });
  };
  const rapi = s => { if (s.ticks.length > 2) s.ticks = s.ticks.slice(1, -1); };
  const dasar = { grid: { color: garis, tickLength: 4 }, border: { color: tepi }, ticks: { color: redup, padding: 3, font: { size: 10, family: akar.fontFamily } } }, harga = s => { s.width = HARGA; }, samping = s => { s.width = LAIN; };
  // melewati hari kosong: garisnya putus-putus tipis, bukan seolah ada datanya; kalau nilainya memang tidak ada (misalnya inventory nol), garisnya putus
  const lompat = (ya, tidak) => q => (q.p0.skip || q.p1.skip ? ya : tidak);
  const garisData = (data, warna, sumbu, tampil, lain = {}) => ({ type: 'line', spanGaps: true, segment: { borderDash: lompat([2, 4]), borderWidth: lompat(0.8), backgroundColor: lompat('transparent'), borderColor: q => ((q.p0.skip && B[q.p0DataIndex].r) || (q.p1.skip && B[q.p1DataIndex].r) ? 'transparent' : undefined) }, data, borderColor: warna, borderWidth: 1.2, pointRadius: 0, pointHoverRadius: 0, tension: 0.15, yAxisID: sumbu, hidden: !tampil, ...lain });
  const awal = jendela ?? [Math.max(0, n - (sempit ? 45 : 90)), n - 1];
  bagan = new Chart(kanvas.value, {
    data: { labels: B.map(b => b.d), datasets: [
      garisData(B.map(b => P.c[b.i]), 'transparent', 'y', true),
      garisData(B.map(b => K.ma20[b.i]), MA20, 'y', T.ma, { order: 5 }), garisData(B.map(b => K.ma60[b.i]), MA60, 'y', T.ma, { order: 5, borderDash: [4, 3] }),
      garisData(modal, MODAL, 'y', T.avg, { order: 2 }),
      garisData(asing.map(peta), BIRU, 'y1', T.kohort, { order: 4 }), garisData(ritel.map(peta), RITEL, 'y1', T.kohort, { order: 4, borderDash: [2, 2] }),
      garisData(lpm.value, LPM, 'y1', T.lpm, { order: 1, borderWidth: 1.6 }),
      { type: 'bar', data: intensitas, yAxisID: 'yI', hidden: !T.int, barPercentage: 1, categoryPercentage: 0.8, grouped: false, order: 6, backgroundColor: isi(r => ({ beli: 'rgba(34,201,141,', jual: 'rgba(255,92,114,' }[r.hari] ?? 'rgba(150,156,168,') + (r.intensitas >= 1.5 ? '.9)' : '.4)')) },
      garisData(isi(r => r.inv), LPM, 'yV', T.inv, { order: 7, stepped: true, fill: 'origin', backgroundColor: 'rgba(47,181,165,.16)' }),
      garisData(modal, MODAL, 'yVR', T.inv, { order: 7, stepped: true, borderDash: [3, 2] }),
    ] },
    options: { responsive: true, maintainAspectRatio: false, animation: false, events: [], layout: { padding: { top: 4 } },
      plugins: { legend: { display: false }, tooltip: { enabled: false }, zoom: { limits: { x: { min: 0, max: n - 1, minRange: 10 } }, pan: { enabled: true, mode: 'x', threshold: 6, onPanStart: () => !tahan, onPan: skala }, zoom: { wheel: { enabled: true, modifierKey: 'ctrl' }, pinch: { enabled: true }, mode: 'x', onZoom: skala } } },
      scales: {
        x: { ...dasar, offset: true, grid: { ...dasar.grid, offset: false }, min: awal[0], max: awal[1], afterBuildTicks: a => { const w = (a.width || kanvas.value.clientWidth) / Math.max(1, a.max - a.min + 1); a.ticks = tandaWaktu(B.map(b => b.d), Math.ceil(a.min), Math.floor(a.max), k => (k - a.min) * w, sempit ? 44 : 62).map((t, q) => ({ value: t.i, teks: q || /\D|\d{3}/.test(t.teks) ? t.teks : tanggal(B[t.i].d, false) })); },
          ticks: { ...dasar.ticks, maxRotation: 0, autoSkip: false, callback: (v, k, semuaTanda) => semuaTanda[k].teks } },
        y: { ...dasar, position: 'right', stack: 'k', stackWeight: 5.2, weight: 1, afterFit: harga, afterBuildTicks: rapi, ticks: { ...dasar.ticks, maxTicksLimit: sempit ? 7 : 9, callback: v => angka(v) } },
        yI: { ...dasar, display: T.int, position: 'right', stack: 'k', stackWeight: 2.2, weight: 2, min: -batas, max: batas * 1.45, afterFit: harga, afterBuildTicks: s => { s.ticks = [0, ...tingkat.flatMap(k => [Math.log2(1 + k), -Math.log2(1 + k)])].sort((p, q) => p - q).map(value => ({ value })); }, ticks: { ...dasar.ticks, autoSkip: false, callback: v => (Math.abs(v) < 1e-9 ? '0' : (v > 0 ? '+' : '−') + Math.round(2 ** Math.abs(v) - 1) + '×') } },
        yV: { ...dasar, display: T.inv, position: 'right', stack: 'k', stackWeight: 2, weight: 3, min: 0, max: Math.max(10, ...R.map(r => r.inv)) * 1.55, afterFit: harga, afterBuildTicks: s => { s.ticks = s.ticks.filter(t => t.value <= s.max * 0.7); }, ticks: { ...dasar.ticks, maxTicksLimit: 4, callback: seribu } },
        y1: { ...dasar, grid: { display: false, tickLength: 4 }, position: 'left', stack: 'r', stackWeight: 5.2, weight: 3, min: y1[0], max: y1[1], afterFit: samping, afterBuildTicks: rapi, ticks: { ...dasar.ticks, display: T.lpm, color: LPM, maxTicksLimit: 6, callback: v => poin(v, 0) } },
        yIR: { ...dasar, grid: { display: false, tickLength: 4 }, display: T.int, position: 'left', stack: 'r', stackWeight: 2.2, weight: 2, ticks: { display: false }, afterFit: samping },
        yVR: { ...dasar, grid: { display: false, tickLength: 4 }, display: T.inv, position: 'left', stack: 'r', stackWeight: 2, weight: 1, min: adaModal.length ? Math.min(...adaModal) * 0.85 : 0, max: adaModal.length ? Math.max(...adaModal) * 1.35 : 1, afterFit: samping, afterBuildTicks: s => { s.ticks = adaModal.length ? [{ value: adaModal.at(-1) }] : []; }, ticks: { ...dasar.ticks, display: adaModal.length > 0, color: MODAL, maxTicksLimit: 4, callback: seribu } },
      } },
    plugins: [lukis],
  });
  skala({ chart: bagan }); bagan.update('none');
  kanvas.value.style.touchAction = 'pan-y'; // jari yang menggulir halaman tidak tertahan grafik
}

/** Nilai muncul selama ditahan (jari) atau selama penunjuk di atas grafik (tetikus). */
let tahan = false, jeda = 0, mula = null;
const pilih = e => {
  if (!bagan) return; const L = bagan.chartArea, x = e.clientX - kanvas.value.getBoundingClientRect().left;
  const k = Math.max(0, Math.min(baris.value.length - 1, bagan.scales.x.getValueForPixel(Math.max(L.left, Math.min(L.right, x)))));
  const y = e.clientY - kanvas.value.getBoundingClientRect().top;
  if (k !== tunjuk.value || y !== tinggi) { tunjuk.value = k; tinggi = y; turunkan.value = kanvas.value.clientWidth < 520 && y < bagan.scales.y.bottom; bagan.draw(); } // di HP kotaknya turun supaya candle yang ditahan tetap tampak
};
const lepas = () => { clearTimeout(jeda); jeda = 0; tahan = false; mula = null; tinggi = null; if (tunjuk.value != null) { tunjuk.value = null; bagan?.draw(); } };
function turun(e) {
  if (e.pointerType !== 'touch') return;
  if (mula) return lepas(); // jari kedua: mencubit
  mula = e; jeda = setTimeout(() => { jeda = 0; tahan = true; pilih(mula); }, 160);
}
function gerak(e) {
  if (e.pointerType !== 'touch') { if (!e.buttons) pilih(e); else lepas(); return; }
  if (tahan) return pilih(e);
  if (mula && Math.hypot(e.clientX - mula.clientX, e.clientY - mula.clientY) > 6) lepas();
}
const tuts = e => {
  const n = baris.value.length, k = { ArrowLeft: (tunjuk.value ?? n) - 1, ArrowRight: (tunjuk.value ?? n - 2) + 1 }[e.key];
  if (e.key === 'Escape') return lepas();
  if (k === undefined || !bagan) return;
  e.preventDefault(); tinggi = null; tunjuk.value = Math.max(0, Math.min(n - 1, k)); bagan.draw();
};

const HARI = { beli: ['net beli', HIJAU], jual: ['net jual', MERAH], seimbang: ['seimbang', null], diam: ['tidak ada transaksi', null] };
const isi = computed(() => {
  const b = baris.value[tunjuk.value]; if (!b) return null;
  const { P } = props.hasil, T = props.lapisan, { i, r } = b, lalu = P.c[i - 1], beda = lalu > 0 ? P.c[i] / lalu - 1 : null, naik = P.c[i] >= (P.o[i] > 0 ? P.o[i] : lalu ?? P.c[i]);
  const ohlc = { naik, isi: [['O', P.o[i]], ['H', P.tanpa.has(P.d[i]) ? 0 : P.h[i]], ['L', P.tanpa.has(P.d[i]) ? 0 : P.l[i]], ['C', P.c[i]]].map(([n, v]) => [n, v > 0 ? angka(v) : '-']), beda: beda == null ? '' : persenTanda(beda, 2), turun: beda < 0 }, volume = ['Volume', `${ringkas(P.vol[i])} lot`, null];
  if (!r) return { d: b.d, ohlc, baris: [volume, ['Data broker', 'kosong', null]] };
  return { d: b.d, ohlc, baris: [
    volume,
    T.lpm && ['LPM', `${poin(lpm.value[tunjuk.value], 0)}% ADV`, LPM],
    T.ma && r.m20 && ['MA20, MA60', `${angka(r.m20)}, ${r.m60 ? angka(r.m60) : '-'}`, MA20],
    ['Hari itu', HARI[r.hari][0] + (r.hari === 'diam' ? '' : ` ${persenTanda(r.bp, 0)} ADV`), HARI[r.hari][1]],
    T.int && ['Intensitas', `${rasio(r.intensitas)} biasa`, null],
    T.inv && ['Inventory', `${ringkas(r.inv)} lot`, LPM],
    (T.inv || T.avg) && r.cost && ['Average cost', angka(r.cost), MODAL],
    T.kohort && ['Asing hari itu', `${persenTanda(r.g.as / r.adv, 0)} ADV`, BIRU], T.kohort && ['Ritel hari itu', `${persenTanda(r.g.ri / r.adv, 0)} ADV`, RITEL],
    T.fase && ['Fase', FASE[r.fase][1], FASE[r.fase][0]],
  ].filter(Boolean) };
});
const kiri = computed(() => { if (!bagan || tunjuk.value == null) return false; const L = bagan.chartArea; return bagan.scales.x.getPixelForValue(tunjuk.value) > (L.left + L.right) / 2; });

onMounted(() => {
  // Chart.js dimuat mesin Terminal, jadi bisa datang sedikit lebih lambat daripada datanya.
  let kali = 0; const coba = () => { if (window.Chart) gambar(); else if (++kali > 40) gagal.value = true; else tunggu = setTimeout(coba, 250); }; coba();
  pantau = new MutationObserver(() => requestAnimationFrame(() => gambar(true))); pantau.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
});
onBeforeUnmount(() => { clearTimeout(tunggu); clearTimeout(jeda); pantau?.disconnect(); bagan?.destroy(); bagan = null; });
watch(baris, () => gambar());
watch(() => ({ ...props.lapisan }), () => gambar(true));
</script>

<template>
  <p v-if="gagal" class="flw-kosong">Grafik belum bisa dimuat. Muat ulang halaman untuk mencoba lagi.</p>
  <div v-else class="rsk-cw sme-satu flw-sme" tabindex="0" role="img" :aria-label="`Harga ${kode}, LPM, intensitas, dan inventory big money`"
    @pointerdown="turun" @pointermove="gerak" @pointerup="lepas" @pointercancel="lepas" @pointerleave="lepas" @contextmenu="mula && $event.preventDefault()" @keydown="tuts" @blur="lepas">
    <canvas ref="kanvas"></canvas>
    <div v-if="isi" class="flw-nilai" :style="[kiri ? { left: '46px' } : { right: '58px' }, turunkan ? { top: 'auto', bottom: '26px' } : null]">
      <b>{{ tanggal(isi.d) }} <small :style="{ color: isi.ohlc.turun ? 'var(--red)' : 'var(--green)' }">{{ isi.ohlc.beda }}</small></b>
      <p class="flw-ohlc" :style="{ color: isi.ohlc.naik ? 'var(--green)' : 'var(--red)' }"><template v-for="[n, v] in isi.ohlc.isi" :key="n"><u>{{ n }}</u>{{ v }} </template></p>
      <div v-for="[n, v, w] in isi.baris" :key="n"><i :style="{ background: w || 'transparent' }"></i><span>{{ n }}</span><em>{{ v }}</em></div>
    </div>
  </div>
</template>
