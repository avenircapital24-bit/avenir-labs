/* Dua berkas besar Terminal. Data berbayar tidak disimpan browser, jadi alamatnya selalu baru. Mesinnya beralamat tetap: browser
   bertanya ke server tiap kali dibuka, dan isinya hanya dikirim kalau berubah. */
export const ALAMAT_DATA = '/api/terminal/assets/data.js';
export const ALAMAT_MESIN = '/api/terminal/assets/engine.js';

/* Mulai mengunduh tanpa menjalankan. Yang gagal di sini diminta lagi oleh muatBerkas. */
export function unduhDuluan(dok, versi) {
  dok.querySelectorAll('link[data-terminal-duluan]').forEach(l => l.remove());
  const mesinAda = dok.getElementById('avenir-terminal-engine-script')?.getAttribute('data-loaded') === 'true';
  [`${ALAMAT_DATA}?v=${versi}`, ...(mesinAda ? [] : [ALAMAT_MESIN])].forEach(href => {
    const l = dok.createElement('link');
    l.rel = 'preload'; l.as = 'script'; l.href = href;
    l.setAttribute('data-terminal-duluan', '');
    dok.head.appendChild(l);
  });
}

/* Data dan mesinnya hanya ada di server sendiri, jadi yang gagal dicoba lagi dengan jeda dan alamat baru sebelum halamannya menyerah. */
export async function muatBerkas(ambil, alamat, id, tunda = ms => new Promise(r => setTimeout(r, ms))) {
  let tujuan = alamat;
  for (const jeda of [1500, 4000, 9000, null]) {
    try {
      return await ambil(tujuan, id);
    } catch (e) {
      if (jeda === null) throw e;
      await tunda(jeda);
      tujuan = `${alamat.split('?')[0]}?v=${Date.now()}`;
    }
  }
}
