import { computed, ref } from 'vue';
import axios from 'axios';

/** Isi ruang kerja My Avenir dan semua permintaannya. Server selalu membalas keadaan lengkap, jadi layar tidak menebak sendiri. */
export function useMyAvenir(awal) {
  const keadaan = ref(awal);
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
      galat.value = !r ? 'Sambungannya terputus. Coba lagi.'
        : r.status === 401 || r.status === 419 ? 'Sesi masukmu habis. Muat ulang halaman ini, lalu masuk lagi.'
          : r.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar, lalu coba lagi.'
            : r.status === 409 || r.status === 422 ? r.data.message : 'Ada yang gagal di server. Coba lagi.';
      return false;
    } finally {
      sibuk.value = '';
    }
  }

  async function kirim(isi) {
    terkirim.value = isi;
    const ok = await minta('pesan', '/pesan', { isi });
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

  return { keadaan, sibuk, galat, terkirim, minta, kirim, berjalan, usulan, alertBaru, status };
}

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
