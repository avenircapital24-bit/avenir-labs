// Membaca hasil pengenal pola Terminal (scripts/terminal_sinyal.mjs, pola.json.gz). Technical Labs tidak mengenali pola sendiri.
// Isinya { terakhir, jenis: { tipe: { nama, arah, n, kena, acak, z } }, emiten: { KODE: [{ p, j, t, c, lv, tg, bt, st, s, k, g, l }] } }, lihat bagikanPola di mesin Terminal.

/** Pola yang sudah berakhir masih disebut selama sekian hari kalender. */
const MASIH_DISEBUT = 30;
const selisih = (a, b) => (Date.parse(b) - Date.parse(a)) / 864e5;

/** Pola yang sudah tembus dan belum berakhir pada penutupan `tgl`. Hanya memakai yang sudah diketahui hari itu. */
export const berjalan = (isi, kode, tgl) => (isi?.emiten?.[kode] || []).filter(x => x.t && x.t <= tgl && !(x.s && x.s <= tgl));

/** Satu pola yang paling patut disebut pada penutupan `tgl`: yang masih berjalan, lalu yang baru berakhir, lalu yang hampir tembus. */
export function polaPada(isi, kode, tgl) {
  const semua = isi?.emiten?.[kode] || [], baru = a => a.sort((x, y) => x.t < y.t ? 1 : -1)[0];
  const x = baru(berjalan(isi, kode, tgl)) || baru(semua.filter(p => p.t && p.s && p.s <= tgl && selisih(p.s, tgl) <= MASIH_DISEBUT)) || (tgl >= isi?.terakhir ? semua.find(p => !p.t) : null);
  if (!x) return null;
  const status = !x.t ? 'calon' : x.s && x.s <= tgl ? x.st : 'jalan';
  return { ...x, ...isi.jenis[x.p], status, aktif: status === 'jalan' };
}
