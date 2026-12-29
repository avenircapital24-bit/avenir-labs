import { ref } from 'vue';
import axios from 'axios';

/** Isi Training Studio. Server yang memutuskan siapa boleh apa, layar cuma mengikuti `boleh` dari server. */
export function useStudio(awal) {
  const keadaan = ref(awal);
  const kasus = ref(null); // kasus yang sedang dibuka
  const kunci = ref(null); // cuma terisi sesudah dibuka dengan sengaja
  const sibuk = ref('');
  const galat = ref('');

  async function minta(nama, ke, isi, cara = 'post') {
    if (sibuk.value) return null;
    sibuk.value = nama;
    galat.value = '';
    try {
      return (await axios.request({ method: cara, url: `/api/my-avenir/studio${ke}`, data: isi, headers: { Accept: 'application/json' }, timeout: 20000 })).data;
    } catch (e) {
      const r = e.response;
      galat.value = !r ? 'Sambungannya terputus. Coba lagi.'
        : r.status === 401 || r.status === 419 ? 'Sesi masukmu habis. Muat ulang halaman ini, lalu masuk lagi.'
          : [403, 409, 422].includes(r.status) ? r.data.message : r.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar, lalu coba lagi.' : 'Ada yang gagal di server. Coba lagi.';
      return null;
    } finally {
      sibuk.value = '';
    }
  }

  /** Mengirim perubahan. Balasannya selalu keadaan terbaru, dan kasusnya kalau ada. */
  async function kirim(nama, ke, isi = {}, cara = 'post') {
    const d = await minta(nama, ke, isi, cara);
    if (!d) return false;
    keadaan.value = d.keadaan;
    if (d.kasus?.id !== kasus.value?.id || d.kasus?.kunci_versi !== kasus.value?.kunci_versi) kunci.value = null;
    if (d.kasus) kasus.value = d.kasus;
    return true;
  }

  const buka = (id) => kirim(`buka-${id}`, `/kasus/${id}`, undefined, 'get');
  const tutup = () => { kasus.value = null; kunci.value = null; galat.value = ''; };
  async function bukaKunci() { kunci.value = await minta('kunci', `/kasus/${kasus.value.id}/kunci`, undefined, 'get'); }

  return { keadaan, kasus, kunci, sibuk, galat, kirim, buka, tutup, bukaKunci };
}

export const STATUS = { draf: 'Draf', diajukan: 'Menunggu reviewer', disetujui: 'Disetujui' };
export const LABEL = { data: 'Data', hitungan: 'Hitungan', sumber: 'Sumber', alasan: 'Alasan', menolak: 'Seharusnya menolak' };
