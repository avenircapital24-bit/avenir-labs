// Pola harga dari Terminal di tab Tesis dan Avenir Picks.
import { num, rp, tgl } from '../format.js';
import { catatan } from './alat.js';

const STATUS = { calon: 'belum tembus', jalan: 'masih berjalan', target: 'sudah kena target', gagal: 'gagal', habis: 'lewat 60 hari', lewat: 'terlewat' };
const warna = p => p.aktif || p.status === 'calon' ? p.arah > 0 ? 'naik' : 'turun' : '';
const arah = p => p.arah > 0 ? 'naik' : 'turun';

/** Nama pola dan statusnya, untuk sel tabel dan kartu. */
export const labelPola = p => p ? `<span class="${warna(p)}">${p.nama}</span><small>${STATUS[p.status]}</small>` : '–';
export const teksPola = p => p ? `${p.nama} (${STATUS[p.status]})` : '';

/** Kalimat untuk tesis dan teks Telegram. */
export function kalimatPola(p) {
  if (!p) return '';
  if (p.status === 'calon') return `Pola ${p.nama} hampir selesai. Tembusnya baru dihitung kalau dua hari berturut-turut ditutup di ${p.arah > 0 ? 'atas' : 'bawah'} Rp${rp(p.lv)}.`;
  const awal = `Pola ${p.nama} ditembus ${tgl(p.t)} di Rp${rp(p.lv)}`;
  return p.aktif ? `${awal} dan masih berjalan, dengan target Rp${rp(p.tg)} dan batas gagal Rp${rp(p.bt)}.` : `${awal} dan ${p.status === 'target' ? 'sudah kena target' : p.status === 'gagal' ? 'gagal' : 'sudah berakhir'} ${tgl(p.s)}.`;
}

/** Baris [nama, nilai] rincian satu pola. */
export const barisPola = p => [['Pola', `<span class="${warna(p)}">${p.nama}</span>`], ['Jenis', `${p.j}, arah ${arah(p)}`], ['Status', STATUS[p.status] + (p.s && !p.aktif ? ` ${tgl(p.s)}` : '')], [p.t ? `Tembus ${tgl(p.t)}` : 'Tembus kalau 2 hari tutup di ' + (p.arah > 0 ? 'atas' : 'bawah'), `Rp${rp(p.lv)}`], ['Target', `<span class="naik">Rp${rp(p.tg)}</span>`], ['Batas gagal', `<span class="turun">Rp${rp(p.bt)}</span>`], ['Riwayat kena target', p.n ? `${num(p.kena, 0)}% dari ${p.n}, hari acak ${num(p.acak, 0)}%` : 'belum ada']];

/** Kartu pola harga. `sampai`: tanggal data pola, supaya yang tertinggal sehari terlihat. */
export function kartuPola(p, isi, tanggal) {
  const telat = isi && tanggal > isi.terakhir ? ` Datanya masih per ${tgl(isi.terakhir)}.` : '';
  return `<section class="wl-kartu"><h3>Pola harga</h3>${!isi ? catatan('Data pola dari Terminal belum bisa dimuat.') : !p ? catatan('Tidak ada pola yang masih berlaku di Terminal pada tanggal ini.' + telat) : `<ul class="wl-daftar">${barisPola(p).map(([k, v]) => `<li><span>${k}</span><b>${v}</b></li>`).join('')}</ul>${catatan((p.z >= 3 ? 'Sama dengan menu Pola di Terminal.' : 'Sama dengan menu Pola di Terminal. Jenis ini belum terbukti lebih baik dari hari acak.') + telat)}`}</section>`;
}

/** Garis pola sebagai [indeks sesi, harga], disetarakan ke harga grafik. Kosong bila harga hari tembusnya tidak cocok. */
export function garisPola(p, s, days) {
  if (!p || !(p.aktif || p.status === 'calon')) return [];
  const idx = d => days.indexOf(d), acuan = idx(p.t || days.findLast(d => d >= p.g[0][2]) || ''), harga = acuan >= 0 ? s.c[acuan] : null;
  if (!(harga > 0)) return [];
  const f = harga / p.c; if (Math.abs(f - 1) > 0.02) return [];
  const potong = ([a, y, b, z]) => { // garis yang mulai sebelum jendela grafik dipotong di sesi pertama
    let i = idx(a); const j = idx(b); if (j < 0) return null;
    if (i < 0) { const h = Date.parse(b) - Date.parse(a); y += (z - y) * (Date.parse(days[0]) - Date.parse(a)) / h; i = 0; }
    return [[i, y * f], [j, z * f]];
  };
  return [...p.g.map(potong), p.l ? p.l.map(([d, y]) => [idx(d), y * f]).filter(x => x[0] >= 0) : null, p.k.map(([d, y]) => [idx(d), y * f]).filter(x => x[0] >= 0)].filter(x => x?.length > 1).map((titik, k, a) => ({ titik, sudut: k === a.length - 1 }));
}
