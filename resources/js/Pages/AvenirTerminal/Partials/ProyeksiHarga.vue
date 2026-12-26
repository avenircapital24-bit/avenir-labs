<script setup>
/**
 * Proyeksi harga dari agent AI, dibuat sesudah penutupan tiap sesi. Kartu ini cuma membaca /api/terminal/proyeksi.
 * Selama agent-nya mati, member tidak melihat apa pun, dan tim melihat contoh dengan angka karangan.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Keterangan from './Keterangan.vue';
import { satuan } from '@/terminal/satuan.mjs';

const bingkai = ref(null), kode = ref(''), isi = ref(null), keadaan = ref('diam'), sesi = ref(5), contoh = ref(false), lebar = ref(640);
const CONDONG = { '-2': 'Kuat turun', '-1': 'Condong turun', 0: 'Datar', 1: 'Condong naik', 2: 'Kuat naik' };
const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const tgl = t => `${+t.slice(8, 10)} ${BULAN[+t.slice(5, 7) - 1]} ${t.slice(0, 4)}`;
const angka = (v, d = 0) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const persen = (v, d = 1) => `${v > 0 ? '+' : v < 0 ? '\u2212' : ''}${angka(Math.abs(v), d)}%`;
const FORMAT = { harga: v => angka(v), persen: v => persen(v), lebar: v => `${angka(v, 1)}%`, kali: v => `${angka(v, 1)} kali`, porsi: v => `${angka(v)} dari 100`, uang: v => satuan(v, { desimal: 1 }), angka: v => angka(v) };
const nilai = a => (FORMAT[a.j] ?? FORMAT.angka)(a.v);
const arah = c => (c > 0 ? 'naik' : c < 0 ? 'turun' : '');

const p = computed(() => isi.value?.proyeksi ?? null);
const h = computed(() => p.value?.horizon.find(x => x.sesi === sesi.value) ?? p.value?.horizon[0]);
const beda = v => (v / p.value.harga - 1) * 100;
const skenario = computed(() => [
  { k: 'naik', l: 'Naik', dari: h.value.dasar_atas, ke: h.value.atas },
  { k: '', l: 'Dasar', dari: h.value.dasar_bawah, ke: h.value.dasar_atas },
  { k: 'turun', l: 'Turun', dari: h.value.bawah, ke: h.value.dasar_bawah },
]);
const batal = computed(() => {
  const { bawah, atas } = p.value.batal;
  return bawah && atas ? `Ditutup di luar ${angka(bawah.v)} sampai ${angka(atas.v)}` : bawah ? `Ditutup di bawah ${angka(bawah.v)}` : `Ditutup di atas ${angka(atas.v)}`;
});
const rekam = computed(() => { const r = isi.value.rekam; return r.emiten.some(x => x.n) || !r.semua.some(x => x.n) ? { l: isi.value.kode, d: r.emiten } : { l: 'semua emiten', d: r.semua }; });
const adaRekam = computed(() => rekam.value.d.some(x => x.n));

/* Garis harga dan kerucut skenario. Digambar di piksel sebenarnya, jadi tulisannya tidak ikut melar. */
const TINGGI = 210, TEPI = { a: 10, b: 20, kiri: 2, kanan: 52 };
const gambar = computed(() => {
  if (!p.value) return null;
  const lalu = p.value.deret.slice(lebar.value < 480 ? -25 : -40).map(d => d[1]), titik = [{ sesi: 0, bawah: p.value.harga, dasar_bawah: p.value.harga, tengah: p.value.harga, dasar_atas: p.value.harga, atas: p.value.harga }, ...p.value.horizon];
  const jauh = titik.at(-1).sesi, nyata = [p.value.harga, ...p.value.nyata.slice(0, jauh).map(d => d[1])];
  const garisBatal = Object.values(p.value.batal).map(x => x.v), semua = [...lalu, ...nyata, titik.at(-1).atas, titik.at(-1).bawah, ...garisBatal];
  const lo = Math.min(...semua), hi = Math.max(...semua), sela = (hi - lo) * 0.05 || 1, W = lebar.value - TEPI.kiri - TEPI.kanan;
  const x = i => TEPI.kiri + (i + lalu.length - 1) / (lalu.length - 1 + jauh) * W, y = v => TEPI.a + (hi + sela - v) / (hi - lo + 2 * sela) * (TINGGI - TEPI.a - TEPI.b);
  const jalur = l => l.map(([a, b], i) => `${i ? 'L' : 'M'}${a.toFixed(1)} ${b.toFixed(1)}`).join('');
  const pita = (a, b) => `${jalur([...titik.map(t => [x(t.sesi), y(t[a])]), ...[...titik].reverse().map(t => [x(t.sesi), y(t[b])])])}Z`;
  /* Label harga di kanan digeser supaya tidak bertumpuk */
  const u = titik.at(-1), label = [['naik', u.atas], ['', u.tengah], ['turun', u.bawah]].map(([k, v]) => ({ k, v, y: y(v) }));
  for (let i = 1; i < label.length; i++) label[i].y = Math.max(label[i].y, label[i - 1].y + 13);
  return {
    lalu: jalur(lalu.map((v, i) => [x(i - lalu.length + 1), y(v)])), nyata: nyata.length > 1 ? jalur(nyata.map((v, i) => [x(i), y(v)])) : null, tengah: jalur(titik.map(t => [x(t.sesi), y(t.tengah)])),
    naik: pita('dasar_atas', 'atas'), dasar: pita('dasar_bawah', 'dasar_atas'), turun: pita('bawah', 'dasar_bawah'), x0: x(0), y0: y(p.value.harga), batal: garisBatal.map(v => y(v)), label, pilih: x(h.value.sesi),
    sumbu: p.value.horizon.filter(t => t.sesi > 1).map(t => ({ x: x(t.sesi), l: `${t.sesi} sesi` })),
  };
});

let nomor = 0;
const simpan = new Map();
async function muat(k, paksa = false) {
  if (!k || (k === kode.value && !paksa && !contoh.value && ['muat', 'siap'].includes(keadaan.value))) return;
  kode.value = k; contoh.value = false;
  const n = ++nomor, ada = simpan.get(k);
  if (ada && !paksa) { isi.value = ada; keadaan.value = 'siap'; return; }
  isi.value = null; keadaan.value = 'muat';
  try {
    const r = await fetch(`/api/terminal/proyeksi/${encodeURIComponent(k)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!r.ok) throw new Error(r.status);
    const d = await r.json();
    if (n !== nomor) return;
    simpan.set(k, d); isi.value = d; keadaan.value = 'siap';
  } catch { if (n === nomor) keadaan.value = 'gagal'; }
}
async function lihatContoh() { const { CONTOH } = await import('@/terminal/contoh-proyeksi.mjs'); nomor++; isi.value = CONTOH; contoh.value = true; keadaan.value = 'siap'; }
function tutupContoh() { contoh.value = false; isi.value = simpan.get(kode.value) ?? null; }

const terbuka = () => document.getElementById('v-risk')?.classList.contains('on');
const kini = () => String(document.getElementById('emSel')?.value || window.__INITIAL_SYMBOL__ || '').toUpperCase();
const ganti = e => { if (terbuka()) muat(String(e.detail?.code || kini()).toUpperCase()); };
let pantau = null;
watch(bingkai, e => {
  pantau?.disconnect(); if (!e) return;
  const ukur = () => { if (e.clientWidth) lebar.value = e.clientWidth; };
  ukur(); (pantau = new ResizeObserver(ukur)).observe(e);
}, { flush: 'post' });
onMounted(() => { window.addEventListener('emiten-switched', ganti); window.addEventListener('terminal-tab-switched', ganti); });
onBeforeUnmount(() => { window.removeEventListener('emiten-switched', ganti); window.removeEventListener('terminal-tab-switched', ganti); pantau?.disconnect(); });
</script>

<template>
  <section class="prj contents" aria-label="Proyeksi harga AI">
    <div v-if="keadaan === 'siap' && isi && !isi.aktif && isi.tim" class="card tg-12 prj-mati">
      <span><b>Proyeksi harga AI</b> masih mati. Cuma tim yang melihat baris ini.</span>
      <button type="button" class="prj-tombol" @click="lihatContoh">Lihat contoh tampilan</button>
    </div>

    <div v-else-if="keadaan === 'gagal'" class="card tg-12 prj-mati"><span>Proyeksi harga gagal dimuat.</span><button type="button" class="prj-tombol" @click="muat(kode, true)">Coba lagi</button></div>

    <div v-else-if="keadaan === 'siap' && isi?.aktif" class="card tg-12 prj-kartu">
      <p v-if="contoh" class="prj-contoh"><b>CONTOH.</b> Semua angka dan kalimat di kartu ini karangan. <button type="button" class="prj-tombol" @click="tutupContoh">Tutup contoh</button></p>
      <div class="chd">
        <div class="t">Proyeksi Harga AI<Keterangan nama="Proyeksi Harga AI">
          <p>Dibuat sekali sesudah penutupan tiap sesi, lalu tidak diubah lagi.</p>
          <p><b>Kisaran harga</b> dihitung dari gerak harian 60 sesi terakhir. Kalau geraknya tetap seperti itu, sekitar 8 dari 10 kali harga berakhir di dalam kisaran.</p>
          <p><b>Arah dan alasannya</b> ditimbang model AI dari angka teknikal dan tulisan Avenir. Harga dan kalimatnya dari sistem, bukan tulisan AI.</p>
          <p><b>Batal</b>: kalau ditutup melewati level itu, pandangan ini tidak berlaku lagi.</p>
          <p v-if="p?.papan">Papan {{ p.papan }} menurut catatan emiten di situs. Perpindahan ke Papan Pemantauan Khusus belum tercatat otomatis.</p>
          <p v-if="p">Model: {{ p.model }}.</p>
        </Keterangan></div>
        <div v-if="p" class="h">Data sampai {{ tgl(p.tanggal) }}</div>
      </div>

      <p v-if="!p" class="prj-kosong">Belum ada proyeksi untuk {{ kode }}.</p>
      <template v-else>
        <p v-if="p.henti?.tercatat" class="prj-awas">Tidak ada transaksi sejak {{ tgl(p.henti.sejak) }}, {{ p.henti.sesi }} sesi. Kemungkinan sahamnya disuspensi, jadi proyeksi ini jangan dipakai.</p>
        <p v-else-if="p.henti" class="prj-awas">Harga terbaru emiten ini belum masuk. Data terakhirnya {{ tgl(p.henti.sejak) }}.</p>
        <p v-if="p.aksi === 'disetarakan'" class="prj-awas redup">Ada stock split atau aksi korporasi sesudah proyeksi ini. Semua levelnya sudah disetarakan dengan harga sekarang.</p>
        <p v-else-if="p.aksi" class="prj-awas"><b>Perlu dicek.</b> Sesudah proyeksi ini harganya melompat di luar batas biasa, mungkin karena saham bonus, rights issue, atau data yang belum lengkap. Harga sesudahnya belum dibandingkan.</p>
        <p v-if="p.tembus" class="prj-awas">Pandangan ini sudah batal sejak {{ tgl(p.tembus) }}.</p>
        <p v-else-if="p.sesi_lewat" class="prj-awas redup">Sudah lewat {{ p.sesi_lewat }} sesi sejak proyeksi ini dibuat.</p>

        <div class="prj-atas">
          <div ref="bingkai" class="prj-gambar">
            <svg v-if="gambar" :width="lebar" :height="TINGGI" :viewBox="`0 0 ${lebar} ${TINGGI}`" role="img" :aria-label="`Harga ${isi.kode} dan kisaran proyeksinya sampai ${p.horizon.at(-1).sesi} sesi ke depan`">
              <path :d="gambar.naik" class="pita naik" /><path :d="gambar.dasar" class="pita dasar" /><path :d="gambar.turun" class="pita turun" />
              <line v-for="(y, i) in gambar.batal" :key="i" :x1="gambar.x0" :x2="lebar - TEPI.kanan" :y1="y" :y2="y" class="batal" />
              <line :x1="gambar.pilih" :x2="gambar.pilih" :y1="TEPI.a" :y2="TINGGI - TEPI.b" class="pilih" />
              <path :d="gambar.lalu" class="harga" /><path :d="gambar.tengah" class="tengah" /><path v-if="gambar.nyata" :d="gambar.nyata" class="nyata" />
              <circle :cx="gambar.x0" :cy="gambar.y0" r="3" class="titik" />
              <text v-for="l in gambar.label" :key="l.k" :x="lebar - TEPI.kanan + 6" :y="l.y + 4" :class="l.k">{{ angka(l.v) }}</text>
              <text :x="gambar.x0" :y="TINGGI - 5" text-anchor="middle">Kini</text><text v-for="s in gambar.sumbu" :key="s.l" :x="s.x" :y="TINGGI - 5" text-anchor="middle">{{ s.l }}</text>
            </svg>
            <ul class="prj-legenda"><li><i class="harga"></i>Harga</li><li v-if="gambar?.nyata"><i class="nyata"></i>Yang terjadi</li><li><i class="tengah"></i>Titik tengah</li><li><i class="batal"></i>Batal</li></ul>
          </div>

          <div class="prj-rinci">
            <div class="prj-pilih" role="group" aria-label="Jangka proyeksi">
              <button v-for="x in p.horizon" :key="x.sesi" type="button" :class="{ on: x.sesi === h.sesi }" :aria-pressed="x.sesi === h.sesi" @click="sesi = x.sesi">{{ x.sesi }} sesi</button>
            </div>
            <p class="prj-arah"><b :class="arah(h.condong)">{{ CONDONG[h.condong] }}</b><span>keyakinan {{ p.keyakinan }}</span></p>
            <dl class="prj-skenario">
              <div v-for="s in skenario" :key="s.l"><dt :class="s.k">{{ s.l }}</dt><dd>{{ angka(s.dari) }} – {{ angka(s.ke) }}<small>{{ persen(beda(s.dari)) }} sampai {{ persen(beda(s.ke)) }}</small></dd></div>
              <div><dt>Batal</dt><dd>{{ batal }}</dd></div>
            </dl>
          </div>
        </div>

        <div class="prj-alasan">
          <div><h4>Teknikal</h4><ul><li v-for="(a, i) in p.teknikal" :key="i">{{ a.teks }}<span v-if="a.acuan.length" class="prj-acuan"><em v-for="x in a.acuan" :key="x.l">{{ x.l }} <b>{{ nilai(x) }}</b></em></span></li></ul></div>
          <div><h4>Tesis Avenir</h4>
            <ul v-if="p.tesis.length"><li v-for="(a, i) in p.tesis" :key="i">{{ a.teks }}<component :is="contoh ? 'span' : 'a'" class="prj-sumber" v-bind="contoh ? {} : { href: a.url, target: '_blank', rel: 'noopener' }">{{ a.judul }}, {{ tgl(a.tanggal) }}</component></li></ul>
            <p v-else>{{ p.tesis_status === 'belum_ada' ? 'Belum ada tesis Avenir untuk emiten ini. Proyeksinya cuma dari teknikal.' : 'Tulisan Avenir tentang emiten ini belum memberi alasan yang jelas ke satu arah.' }}</p>
          </div>
          <div v-if="p.risiko.length"><h4>Risiko</h4><ul><li v-for="(r, i) in p.risiko" :key="i">{{ r }}</li></ul></div>
        </div>

        <div class="prj-rekam">
          <h4>Rekam jejak {{ rekam.l }}<Keterangan nama="Rekam jejak">
            <p>Proyeksi lama dibandingkan dengan harga yang benar-benar terjadi.</p>
            <p><b>Meleset AI</b>: rata-rata jarak titik tengah dari harga sebenarnya.</p>
            <p><b>Harga tetap</b>: jarak yang sama kalau cuma menebak harganya tidak berubah. AI berguna kalau angkanya lebih kecil.</p>
            <p>Di bawah {{ isi.cukup }} proyeksi, angkanya belum cukup untuk disimpulkan.</p>
          </Keterangan></h4>
          <table v-if="adaRekam">
            <thead><tr><th>Jangka</th><th>Arah benar</th><th>Masuk kisaran</th><th>Meleset AI</th><th>Harga tetap</th></tr></thead>
            <tbody><tr v-for="r in rekam.d" :key="r.sesi" :class="{ redup: !r.cukup }"><td>{{ r.sesi }} sesi</td><template v-if="r.n"><td>{{ r.arah }} dari {{ r.n }}</td><td>{{ r.kisaran }} dari {{ r.n }}</td><td>{{ angka(r.meleset, 1) }}%</td><td>{{ angka(r.patokan, 1) }}%</td></template><td v-else colspan="4">Belum ada yang dinilai</td></tr></tbody>
          </table>
          <p v-else>Belum ada proyeksi yang jatuh tempo.</p>
        </div>
        <p v-if="!p.papan" class="prj-kaki">Papan pencatatannya belum diketahui, jadi batas naik hariannya dipakai yang lebih ketat, 10%.</p>
        <p class="prj-kaki">Proyeksi AI untuk informasi, bukan rekomendasi beli atau jual. Harga bisa bergerak di luar kisaran.</p>
      </template>
    </div>
  </section>
</template>

<style scoped>
.naik{color:var(--green)}.turun{color:var(--red)}
.prj-mati{display:flex;align-items:center;justify-content:space-between;gap:8px 12px;flex-wrap:wrap;font-size:12px;color:var(--text-dim)}
.prj-mati b{color:var(--text)}
.prj-tombol{border:1px solid var(--border);border-radius:4px;background:transparent;color:var(--text);font-size:12px;padding:6px 10px;min-height:32px;cursor:pointer}
.prj-tombol:hover{background:var(--green-soft)}
.prj-contoh{display:flex;align-items:center;flex-wrap:wrap;gap:4px 8px;margin:0 0 10px;padding:6px 10px;border:1px dashed var(--amber);border-radius:4px;background:var(--amber-soft);font-size:12px;color:var(--text)}
.prj-contoh button{margin-left:auto}
.prj-awas{margin:0 0 8px;font-size:12px;color:var(--amber)}.prj-awas.redup{color:var(--text-dim)}
.prj-kosong{font-size:12px;color:var(--text-dim);margin:4px 0}
.prj-atas{display:grid;grid-template-columns:minmax(0,1fr);gap:14px}
.prj-gambar{min-width:0;overflow:hidden}
.prj-gambar svg{display:block}
.prj-gambar text{font-size:11px;fill:var(--text-dim)}.prj-gambar text.naik{fill:var(--green)}.prj-gambar text.turun{fill:var(--red)}
.pita.naik{fill:var(--green);opacity:.16}.pita.turun{fill:var(--red);opacity:.16}.pita.dasar{fill:var(--text-dim);opacity:.2}
path.harga,path.tengah,path.nyata{fill:none;stroke-width:1.6;stroke:var(--text)}path.tengah{stroke:var(--text-dim);stroke-dasharray:4 3}path.nyata{stroke:var(--amber);stroke-width:2}
line.batal{stroke:var(--red);stroke-dasharray:2 3}line.pilih{stroke:var(--border)}.titik{fill:var(--text)}
.prj-legenda{display:flex;flex-wrap:wrap;gap:4px 14px;margin:4px 0 0;padding:0;list-style:none;font-size:11px;color:var(--text-dim)}
.prj-legenda li{display:flex;align-items:center;gap:5px}.prj-legenda i{width:14px;border-top:2px solid var(--text)}
.prj-legenda i.nyata{border-color:var(--amber)}.prj-legenda i.tengah{border-top:2px dashed var(--text-dim)}.prj-legenda i.batal{border-top:2px dotted var(--red)}
.prj-pilih{display:flex;border:1px solid var(--border);border-radius:4px;overflow:hidden}
.prj-pilih button{flex:1;border:0;border-left:1px solid var(--border);background:transparent;color:var(--text-dim);font-size:12px;min-height:34px;cursor:pointer}
.prj-pilih button:first-child{border-left:0}.prj-pilih button.on{background:var(--green-soft);color:var(--green);font-weight:600}
.prj-arah{display:flex;align-items:baseline;gap:8px;margin:10px 0 6px;font-size:12px;color:var(--text-dim)}.prj-arah b{font-size:16px;font-weight:600}.prj-arah b:not(.naik,.turun){color:var(--text)}
.prj-skenario{margin:0;font-size:12px}.prj-skenario div{display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-top:1px solid var(--border-soft)}
.prj-skenario dt{font-weight:600}.prj-skenario dt:not(.naik,.turun){color:var(--text-dim)}.prj-skenario dd{margin:0;text-align:right;color:var(--text);font-variant-numeric:tabular-nums}
.prj-skenario small{display:block;font-size:11px;color:var(--text-dim)}
.prj-alasan{display:grid;grid-template-columns:minmax(0,1fr);gap:12px 20px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border-soft);font-size:12px;line-height:1.5;color:var(--text)}
.prj h4{display:flex;align-items:center;margin:0 0 4px;font-size:12px;font-weight:600;color:var(--text-dim)}
.prj-alasan ul{margin:0;padding:0;list-style:none}.prj-alasan li+li{margin-top:8px}.prj-alasan p{margin:0;color:var(--text-dim)}
.prj-acuan{display:flex;flex-wrap:wrap;gap:0 12px;font-size:11px;color:var(--text-dim)}.prj-acuan em{font-style:normal}.prj-acuan b{color:var(--text);font-weight:600}
.prj-sumber{display:block;font-size:11px;color:var(--text-dim)}a.prj-sumber{text-decoration:underline}
.prj-rekam{margin-top:14px;padding-top:12px;border-top:1px solid var(--border-soft);font-size:12px;color:var(--text-dim)}.prj-rekam p{margin:0}
.prj-rekam table{width:100%;border-collapse:collapse;font-size:12px;font-variant-numeric:tabular-nums}
.prj-rekam :is(th,td){padding:5px 4px;text-align:right;border-bottom:1px solid var(--border-soft);color:var(--text);white-space:normal}.prj-rekam :is(th,td):first-child{text-align:left}
.prj-rekam th{font-weight:500;color:var(--text-dim);font-size:11px;vertical-align:bottom}.prj-rekam tr.redup td{color:var(--text-dim)}.prj-rekam tr:last-child td{border-bottom:0}
.prj-kaki{margin:10px 0 0;font-size:11px;color:var(--text-dim)}
@media (min-width:900px){
  .prj-atas{grid-template-columns:minmax(0,1.9fr) minmax(240px,1fr);gap:24px}
  .prj-alasan{grid-template-columns:repeat(auto-fit,minmax(0,1fr));grid-auto-flow:column;grid-auto-columns:minmax(0,1fr)}
}
</style>
