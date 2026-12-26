<script setup>
/**
 * Menu Flow. Mesin Terminal mengirim peristiwa 'terminal-flow-tampil' setiap kali menu ini dibuka atau
 * emitennya diganti; sisanya (ambil data, hitung, gambar) ada di sini dan di komponen folder Flow.
 */
import { computed, markRaw, nextTick, onBeforeUnmount, onMounted, provide, ref, shallowRef } from 'vue';
import KartuSmartMoney from './Flow/KartuSmartMoney.vue';
import KartuBrokerSummary from './Flow/KartuBrokerSummary.vue';
import KartuSebaran from './Flow/KartuSebaran.vue';
import KartuIntensitas from './Flow/KartuIntensitas.vue';
import KartuBrokerFlow from './Flow/KartuBrokerFlow.vue';
import KartuKalender from './Flow/KartuKalender.vue';
import KartuPosisi from './Flow/KartuPosisi.vue';
import KartuLanjutan from './Flow/KartuLanjutan.vue';
import DialogTanggal from './Flow/DialogTanggal.vue';
import { KUNCI_SETELAN, setelanAwal } from './Flow/setelan';
import { bolong, buka, posisiSesi } from '@/terminal/flow/hitung.mjs';
import { rentang, tanggal } from '@/terminal/flow/format.mjs';
import '../../../../css/terminal-flow.css';

const kode = ref(''), data = shallowRef(null), keadaan = ref('muat'), pilihan = ref(null), broker = ref(null);
const simpanan = new Map(), UMUR = 10 * 60 * 1000;
let batal = null;

async function ambil(k, signal) {
  const r = await fetch(`/api/terminal/flow-sme/${encodeURIComponent(k)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
  if (r.redirected) throw Object.assign(new Error('akses'), { kode: 403 }); // tanpa akses, server mengalihkan ke halaman langganan
  if (!r.ok) throw Object.assign(new Error(`HTTP ${r.status}`), { kode: r.status });
  const j = await r.json();
  if (!['success', 'empty'].includes(j.status)) throw new Error('jawaban tidak dikenal');
  const d = markRaw(buka(j));
  if (simpanan.size >= 8) simpanan.delete(simpanan.keys().next().value);
  simpanan.set(k, { t: Date.now(), data: d });
  bagikan(d);
  return d;
}

async function tampil(k) {
  if (!k || (k === kode.value && keadaan.value === 'muat' && batal)) return;
  const ganti = k !== kode.value;
  kode.value = k;
  if (ganti) { pilihan.value = null; broker.value = null; }
  batal?.abort(); batal = null;
  const ada = simpanan.get(k);
  if (ada && Date.now() - ada.t < UMUR) { pasang(ada.data); return; }
  data.value = null; keadaan.value = 'muat';
  const ini = batal = new AbortController();
  try {
    const d = await ambil(k, ini.signal);
    if (batal === ini) pasang(d);
  } catch (e) {
    if (e.name === 'AbortError' || batal !== ini) return;
    // Tidak dicoba ulang sendiri: permintaan berulang justru membebani server yang sedang bermasalah.
    keadaan.value = e.kode === 401 || e.kode === 403 || e.kode === 419 ? 'akses' : 'gagal';
  } finally { if (batal === ini) batal = null; }
}
function pasang(d) { data.value = d; keadaan.value = d.sesi.length ? 'ada' : 'kosong'; }
const ulang = () => { const k = kode.value; kode.value = ''; tampil(k); };

/** Tab Transaksi membaca hari broker terakhir dari FLOWDATA dan indikator grafik membaca arus asingnya. */
function bagikan(d) {
  if (!window.FLOWDATA) return;
  // Arus asing di indikator grafik = net semua broker institusi asing, semua pasar, bukan data asing resmi bursa.
  const s = d.sesi.at(-1), asing = k => d.reg[k]?.asal === 'foreign' && d.reg[k]?.golongan === 'institutional';
  const foreign = d.sesi.map(x => ({ date: x.d, net: Math.round([...x.isi].reduce((n, [k, a]) => (asing(k) ? n + a[0] - a[1] : n), 0)) }));
  if (!s) { window.FLOWDATA[d.kode] = { daily: [], registry: {}, foreign }; return; }
  window.FLOWDATA[d.kode] = { daily: [{ date: s.d, brokers: [...s.isi].map(([code, a]) => ({ code, bval: a[0], sval: a[1], blot: a[2], slot: a[3], bfreq: a[4], sfreq: a[5] })) }],
    registry: Object.fromEntries(Object.entries(d.reg).map(([k, r]) => [k, { name: r.nama, origin: r.asal, cohort: r.golongan }])), foreign };
}

const dengar = e => tampil(e.detail?.kode);
/** Indikator arus asing dan tabel broker di tab Transaksi butuh data ini walau menu Flow belum dibuka. */
const siapkan = async e => {
  const k = e.detail?.kode; if (!k) return;
  let gagal = false;
  try { await ambil(k); } catch { gagal = true; }
  window.dispatchEvent(new CustomEvent('terminal-flow-siap', { detail: { kode: k, gagal } }));
};
onMounted(() => { window.addEventListener('terminal-flow-tampil', dengar); window.addEventListener('terminal-flow-siapkan', siapkan); });
onBeforeUnmount(() => { window.removeEventListener('terminal-flow-tampil', dengar); window.removeEventListener('terminal-flow-siapkan', siapkan); batal?.abort(); });

const akhir = computed(() => (data.value ? posisiSesi(data.value.sesi, pilihan.value) : -1));
const terakhir = computed(() => (data.value?.sesi.length ? data.value.sesi.length - 1 : -1));
const kini = computed(() => data.value?.sesi[akhir.value]?.d ?? null);
function geser(n) { const i = Math.max(0, Math.min(terakhir.value, akhir.value + n)); pilihan.value = i === terakhir.value ? null : data.value.sesi[i].d; }
function pilihTanggal(d) {
  const i = Math.max(0, posisiSesi(data.value.sesi, d));
  pilihan.value = i === terakhir.value ? null : data.value.sesi[i].d;
}
/** Tanggal akhir juga bisa diganti dari tombol kalender di tiap kartu, dan berlaku untuk semuanya. */
provide('flow-ganti-akhir', pilihTanggal);
provide(KUNCI_SETELAN, setelanAwal());
const atur = ref(false);

/** Yang perlu diketahui sebelum membaca angkanya: data tertinggal, suspensi, atau hari yang bolong. */
const peringatan = computed(() => {
  const d = data.value; if (!d?.sesi.length) return '';
  const s = d.sesi.at(-1).d, h = d.harga.d.at(-1), a = d.harga.akhir, r = [];
  const tinggal = h ? bolong(d.harga, d.sesi, s, h).length : 0;
  if (tinggal > 0) r.push(`Data broker baru sampai ${tanggal(s)}, harga sudah ${tanggal(h, false)}.`);
  if (h && a && a > h && (new Date(a) - new Date(h)) / 864e5 > 10) r.push(`${d.kode} tidak ada transaksi sejak ${tanggal(h)}.`);
  const b = bolong(d.harga, d.sesi, d.sesi[Math.max(0, d.sesi.length - 60)].d, s);
  if (b.length) {
    const urut = new Map(d.harga.d.map((x, i) => [x, i])), ruas = [];
    for (const x of b) { const u = ruas.at(-1); if (u && urut.get(x) === urut.get(u[1]) + 1) u[1] = x; else ruas.push([x, x]); }
    r.push(ruas.length <= 2 ? `Data broker ${ruas.map(([p, q]) => rentang(p, q)).join(' dan ')} kosong.` : `Data broker kosong ${b.length} hari bursa sejak ${tanggal(b[0])}.`);
  }
  return r.join(' ');
});

function bukaBroker(k) { broker.value = null; nextTick(() => { broker.value = k; nextTick(() => document.getElementById('flwKalender')?.scrollIntoView({ behavior: 'smooth', block: 'center' })); }); }
</script>

<template>
  <div class="view" id="v-flow">
    <div class="flw">
      <template v-if="data && (keadaan === 'ada' || keadaan === 'kosong')">
        <header v-if="keadaan === 'ada'" class="flw-atas flw-lebar">
          <div class="flw-geser">
            <button type="button" aria-label="Sesi sebelumnya" :disabled="akhir <= 0" @click="geser(-1)">&lsaquo;</button>
            <button type="button" class="flw-kalender" aria-haspopup="dialog" :aria-label="`Pilih tanggal, sekarang ${tanggal(kini)}`" @click="atur = true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v14H4zM4 10.5h16M8 3.5V7M16 3.5V7" /></svg><span>{{ tanggal(kini) }}</span></button>
            <button type="button" aria-label="Sesi berikutnya" :disabled="akhir >= terakhir" @click="geser(1)">&rsaquo;</button>
          </div>
          <DialogTanggal v-if="atur" :key="kode" judul="Pilih tanggal" tunggal :hari="data.sesi.map(s => s.d)" :sampai="kini" @pilih="pilihTanggal($event.sampai)" @tutup="atur = false" />
          <button v-if="pilihan" type="button" class="flw-tombol" @click="pilihan = null">Ke sesi terbaru</button>
          <p v-if="peringatan" class="awas">{{ peringatan }}</p>
        </header>
        <template v-if="keadaan === 'ada'">
          <KartuSmartMoney :key="'s' + kode" :data="data" :akhir="akhir" :terbaru="!pilihan" />
          <KartuIntensitas :key="'i' + kode" :data="data" :akhir="akhir" />
          <KartuBrokerSummary :key="'b' + kode" :data="data" :akhir="akhir" @broker="bukaBroker" />
          <KartuSebaran :key="'d' + kode" :data="data" :akhir="akhir" />
          <KartuKalender :key="'k' + kode" v-model:broker="broker" :data="data" :akhir="akhir" />
          <KartuBrokerFlow :key="'f' + kode" :data="data" :akhir="akhir" />
          <KartuPosisi :key="'p' + kode" :data="data" :akhir="akhir" :terbaru="!pilihan" />
          <KartuLanjutan :key="'l' + kode" :data="data" :akhir="akhir" />
        </template>
        <div v-else class="card flw-pesan flw-lebar"><b>Data broker {{ kode }} belum ada</b><p>Smart Money, Broker Summary, dan posisi broker baru bisa tampil setelah broker summary emiten ini masuk ke basis data.</p></div>
      </template>
      <div v-else class="card flw-pesan flw-lebar" role="status">
        <template v-if="keadaan === 'gagal'"><b>Data {{ kode }} gagal diambil</b><p>Server atau koneksinya sedang bermasalah.</p><button type="button" class="flw-tombol" @click="ulang">Coba lagi</button></template>
        <template v-else-if="keadaan === 'akses'"><b>Akses ke data Flow sedang tidak aktif</b><p>Muat ulang halaman lalu masuk lagi, atau cek masa langgananmu.</p></template>
        <template v-else><span class="flw-putar" aria-hidden="true"></span><p>Mengambil data broker {{ kode }}</p></template>
      </div>
    </div>
  </div>
</template>
