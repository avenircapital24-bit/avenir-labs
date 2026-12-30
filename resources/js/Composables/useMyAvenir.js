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

  async function kirim(isi) {
    terkirim.value = isi;
    const ok = await minta('pesan', '/pesan', { isi, kode: data.value.kode });
    terkirim.value = '';
    return ok;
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

  return { keadaan, data, memuat, galatData, buka, makro, galatMakro, memuatMakro, ambilMakro, sibuk, galat, terkirim, minta, kirim, berjalan, usulan, alertBaru, status };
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
