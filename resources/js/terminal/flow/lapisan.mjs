/** Lapisan grafik Smart Money. Pilihan disimpan di kunci yang sama dengan versi sebelumnya, jadi pilihan lama tetap terbaca. */
const KUNCI = 'avenir-sme-lapisan-v4';
/** Dikelompokkan menurut fungsinya, seperti di bilah atas grafik: [kunci, nama, warna, letaknya]. */
export const KELOMPOK_LAPISAN = [
  ['Big money', [['lpm', 'LPM', '#2fb5a5', 'garis, sumbu kiri'], ['int', 'Intensitas', '#22c98d', 'panel bawah'], ['inv', 'Inventory', '#2fb5a5', 'panel bawah'], ['avg', 'Average cost', '#e8873a', 'garis di harga'], ['kohort', 'Asing dan ritel', '#4d9fff', 'bentuknya saja']]],
  ['Tren', [['ma20', 'MA20', '#f2c14e', 'garis di harga'], ['ma60', 'MA60', '#b794f6', 'garis putus di harga']]],
  ['Struktur', [['fase', 'Fase Wyckoff', '#4d9fff', 'pita paling atas'], ['dow', 'Struktur Dow', '#22c98d', 'HH, HL, LH, LL']]],
];
const AWAL = { lpm: true, avg: false, int: true, inv: true, ma20: false, ma60: false, dow: true, fase: true, kohort: false };
export function bacaLapisan() {
  // MA20 dan MA60 dulu satu tombol (`ma`)
  try { const x = JSON.parse(localStorage.getItem(KUNCI)) ?? {}; return Object.fromEntries(Object.keys(AWAL).map(k => { const v = x[k] ?? (k.startsWith('ma') ? x.ma : undefined); return [k, typeof v === 'boolean' ? v : AWAL[k]]; })); } catch { return { ...AWAL }; }
}
export function simpanLapisan(x) { try { localStorage.setItem(KUNCI, JSON.stringify(x)); } catch { /* mode privat: pilihannya berlaku sampai halaman ditutup */ } }
/** Banyak bar saat grafiknya dibuka atau diketuk dua kali. Sesi sebelumnya tinggal digeser. */
export const barAwal = (sempit, banyak) => Math.min(sempit ? 45 : 90, banyak);
