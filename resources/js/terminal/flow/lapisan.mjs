/** Lapisan grafik Smart Money. Pilihan disimpan di kunci yang sama dengan versi sebelumnya, jadi pilihan lama tetap terbaca. */
const KUNCI = 'avenir-sme-lapisan-v4';
export const LAPISAN = [['lpm', 'LPM', '#2fb5a5'], ['int', 'Intensitas', '#22c98d'], ['inv', 'Inventory', '#2fb5a5'], ['fase', 'Fase Wyckoff', '#4d9fff'], ['dow', 'Struktur Dow', '#22c98d'], ['avg', 'Average cost', '#e8873a'], ['ma', 'MA20 dan MA60', '#f2c14e'], ['kohort', 'Asing dan ritel', '#4d9fff']];
const AWAL = { lpm: true, avg: false, int: true, inv: true, ma: false, dow: true, fase: true, kohort: false };
export function bacaLapisan() {
  try { const x = JSON.parse(localStorage.getItem(KUNCI)); return Object.fromEntries(Object.keys(AWAL).map(k => [k, typeof x?.[k] === 'boolean' ? x[k] : AWAL[k]])); } catch { return { ...AWAL }; }
}
export function simpanLapisan(x) { try { localStorage.setItem(KUNCI, JSON.stringify(x)); } catch { /* mode privat: pilihannya berlaku sampai halaman ditutup */ } }
