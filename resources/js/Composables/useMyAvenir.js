import { computed, ref, shallowRef, watch } from 'vue';
import axios from 'axios';

/** Isi ruang kerja My Avenir dan semua permintaannya. Server selalu membalas keadaan lengkap, jadi layar tidak menebak sendiri. */
export function useMyAvenir(awal, dataAwal) {
  const keadaan = ref(awal);
  const data = ref(dataAwal); // emiten yang sedang dibuka
  const memuat = ref(false), galatData = ref('');
  const sibuk = ref(''); // nama pekerjaan yang sedang ditunggu, kosong kalau tidak ada
  const galat = ref('');
  const terkirim = ref(''); // pesan yang sedang menunggu jawaban

  async function minta(nama, ke, isi = {}, cara = 'post') {
    if (sibuk.value) return false;
    sibuk.value = nama;
    galat.value = '';
    try {
      const { data } = await axios.request({ method: cara, url: `/api/my-avenir${ke}`, data: isi, headers: { Accept: 'application/json' }, timeout: 20000 });
      keadaan.value = data;
      return true;
    } catch (e) {
      const r = e.response;
      if (r?.data?.keadaan) keadaan.value = r.data.keadaan;
      galat.value = alasan(r);
      return false;
    } finally {
      sibuk.value = '';
    }
  }

  /** Membuka satu emiten. Yang sedang tampil tidak diganti sebelum datanya datang. */
  async function buka(kode) {
    // Emiten yang sama cuma dibaca ulang kalau ada bagiannya yang gagal
    if (memuat.value || (kode === data.value.kode && !Object.values(data.value).some((x) => x?.gagal))) return true;
    memuat.value = true;
    galatData.value = '';
    try {
      data.value = (await axios.get(`/api/my-avenir/data/${kode}`, { timeout: 30000 })).data;
      return true;
    } catch (e) {
      galatData.value = e.response?.status === 404 ? `Data ${kode} tidak bisa dibuka.` : alasan(e.response);
      return false;
    } finally {
      memuat.value = false;
    }
  }

  const makro = ref(null), galatMakro = ref(''), memuatMakro = ref(false);
  async function ambilMakro() {
    if (memuatMakro.value) return;
    memuatMakro.value = true;
    galatMakro.value = '';
    try {
      makro.value = (await axios.get('/api/my-avenir/makro', { timeout: 30000 })).data;
    } catch (e) {
      galatMakro.value = alasan(e.response);
    } finally {
      memuatMakro.value = false;
    }
  }

  const jawaban = ref(''), tahap = ref(''); // jawaban yang sedang ditulis, dan data yang sedang dibaca
  /** `suara`: pertanyaannya diucapkan. `inti` dipanggil begitu paragraf pertamanya utuh, supaya bisa dibacakan tanpa menunggu rinciannya. */
  async function kirim(isi, { suara = false, inti } = {}) {
    if (sibuk.value) return false;
    terkirim.value = isi;
    const ok = keadaan.value.ai ? await alirkan({ isi, kode: data.value.kode, suara }, inti) : await minta('pesan', '/pesan', { isi, kode: data.value.kode });
    terkirim.value = jawaban.value = tahap.value = '';
    return ok;
  }

  async function alirkan(isi, inti) {
    sibuk.value = 'pesan';
    galat.value = '';
    const henti = new AbortController(), jam = setTimeout(() => henti.abort(), 75000);
    let selesai = null, sisa = '', dibaca = false;
    const terima = (b) => {
      const x = JSON.parse(b);
      if (x.t === 'teks') {
        jawaban.value += x.x;
        tahap.value = '';
        const t = jawaban.value.trimStart(), i = t.indexOf('\n\n');
        // Kalimat pembuka seperti "Aku cek dulu ya" bukan jawaban. Yang dibacakan lebih dulu cuma inti yang ditulis sesudah datanya dibaca.
        if (inti && dibaca && i > 0 && (i > 80 || !/\b(cek|lihat|baca|cari|buka|hitung|tunggu|sebentar)/i.test(t.slice(0, i)))) { inti(t.slice(0, i)); inti = null; }
      } else if (x.t === 'tahap') { tahap.value = x.x; dibaca = true; }
      else if (x.t === 'ulang') jawaban.value = '';
      else if (x.t === 'selesai') selesai = x;
    };
    try {
      const r = await fetch('/api/my-avenir/pesan/alir', { method: 'POST', credentials: 'same-origin', signal: henti.signal, body: JSON.stringify(isi),
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '') } });
      if (!r.ok) { galat.value = alasan({ status: r.status, data: await r.json().catch(() => ({})) }); return false; }
      const baca = r.body.getReader(), huruf = new TextDecoder();
      for (;;) {
        const { done, value } = await baca.read();
        sisa += done ? huruf.decode() : huruf.decode(value, { stream: true });
        const baris = sisa.split('\n');
        sisa = done ? '' : baris.pop();
        baris.filter(Boolean).forEach(terima);
        if (done) break;
      }
      if (!selesai) throw new Error('putus');
      keadaan.value = selesai.keadaan;
      if (selesai.galat) galat.value = selesai.galat;
      return !selesai.galat;
    } catch {
      // Jawabannya mungkin sudah tersimpan di server walau sambungannya putus
      galat.value = 'Sambungannya terputus di tengah jawaban. Muat ulang halaman ini untuk melihat jawabannya, atau tanya lagi.';
      return false;
    } finally {
      clearTimeout(jam);
      sibuk.value = '';
    }
  }

  const berjalan = computed(() => keadaan.value.misi.filter((m) => m.status === 'berjalan'));
  const usulan = computed(() => keadaan.value.misi.filter((m) => m.status === 'usulan'));
  const alertBaru = computed(() => keadaan.value.kejadian.filter((k) => k.alert && !k.dibaca));

  /** Keadaan agent yang sebenarnya, dipakai inti dan tulisan di bawahnya */
  const status = computed(() => {
    if (sibuk.value) return { kunci: 'bekerja', tulisan: 'Sedang mengerjakan' };
    if (keadaan.value.agen.status === 'jeda') return { kunci: 'jeda', tulisan: 'Dijeda' };
    if (usulan.value.length) return { kunci: 'menunggu', tulisan: 'Menunggu persetujuanmu' };
    if (berjalan.value.length) return { kunci: 'berjaga', tulisan: `Menjalankan ${berjalan.value.length} misi` };
    return { kunci: 'siap', tulisan: 'Siap, belum ada misi' };
  });

  return { keadaan, data, memuat, galatData, buka, makro, galatMakro, memuatMakro, ambilMakro, sibuk, galat, terkirim, jawaban, tahap, minta, kirim, berjalan, usulan, alertBaru, status };
}

const alasan = (r) => (!r ? 'Sambungannya terputus. Coba lagi.'
  : r.status === 401 || r.status === 419 ? 'Sesi masukmu habis. Muat ulang halaman ini, lalu masuk lagi.'
    : r.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar, lalu coba lagi.'
      : r.status === 409 || r.status === 422 ? r.data.message : 'Ada yang gagal di server. Coba lagi.');

const JAM = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit' });
const TANGGAL = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', day: 'numeric', month: 'short' });

export function waktu(iso, kini = new Date()) {
  if (!iso) return '';
  const d = new Date(iso);
  const hari = TANGGAL.format(d);
  return hari === TANGGAL.format(kini) ? JAM.format(d) : `${hari}, ${JAM.format(d)}`;
}

export const angka = (x, d = 1) => (x == null ? '-' : x.toLocaleString('id-ID', { maximumFractionDigits: d }));

/** Baris yang ditambah dan dibuang antara dua versi tesis */
export function beda(lama, baru) {
  const o = [];
  for (const [kunci, nama] of [['ringkas', 'Tesis'], ['asumsi', 'Asumsi'], ['risiko', 'Risiko'], ['batal', 'Batal kalau']]) {
    const a = [lama?.[kunci] ?? []].flat(), b = [baru?.[kunci] ?? []].flat();
    b.filter((x) => !a.includes(x)).forEach((x) => o.push({ nama, tanda: '+', isi: x }));
    a.filter((x) => !b.includes(x)).forEach((x) => o.push({ nama, tanda: '-', isi: x }));
  }
  return o;
}

/** Satu bagian data emiten yang baru diambil waktu dibuka, misalnya flow atau riset. Balasan untuk emiten yang sudah ditinggalkan diabaikan. */
export function useBagian(nama, kode) {
  const simpanan = new Map(); // yang sudah dibuka tidak diambil lagi selama bagiannya terbuka
  const kiriman = shallowRef(null), galat = ref('');
  async function ambil(k) {
    galat.value = '';
    kiriman.value = simpanan.get(k) ?? null;
    if (kiriman.value) return;
    try {
      const { data } = await axios.get(`/api/my-avenir/${nama}/${k}`, { timeout: 30000 });
      if (!data.gagal) simpanan.set(k, data);
      if (k === kode()) kiriman.value = data;
    } catch {
      if (k === kode()) galat.value = `Data ${nama} ${k} gagal diambil.`;
    }
  }
  watch(kode, ambil, { immediate: true });
  return { kiriman, galat, ulang: () => ambil(kode()) };
}
