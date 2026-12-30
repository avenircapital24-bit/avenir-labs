// Potongan tampilan Data Makro di atas komponen Watchlist.
import { esc, tgl } from '../WatchlistV3/format.js';
import { num } from './format.js';

/** Kartu dengan judul, label asal angka (Model, Simulasi), tombol keterangan, dan catatan kecil di kanan. */
export const kartu = (judul, isi, { ket = '', label = '', info = '', aksi = '', kelas = '' } = {}) => `<section class="wl-kartu ${kelas}"><header><div><h3>${judul}</h3>${label ? `<span class="wl-label">${label}</span>` : ''}${info ? `<button type="button" class="wl-info" data-info="${info}" aria-label="Penjelasan ${esc(judul)}">i</button>` : ''}</div>${ket ? `<span>${ket}</span>` : ''}${aksi}</header>${isi}</section>`;
export const wadah = nama => `<div class="wl-grafik" data-g="${nama}"></div>`;
export const daftar = isi => `<ul class="wl-daftar">${isi.map(([k, v, kelas]) => `<li><span>${k}</span><b class="${kelas || ''}">${v}</b></li>`).join('')}</ul>`;
/** Bacaan singkat: pokok, keadaan, dan angkanya. */
export const bacaan = isi => `<ul class="dm-bacaan">${isi.map(([pokok, keadaan, kelas, angka, ket]) => `<li><b>${pokok}</b><span class="${kelas}">${keadaan}</span><p>${angka}${ket ? `<small>${ket}</small>` : ''}</p></li>`).join('')}</ul>`;
export const pilahan = (daftarBagian, aktif) => `<nav class="wl-nav dm-bagian" aria-label="Isi tab ini">${daftarBagian.map(([id, n]) => `<button type="button" data-bagian="${id}" aria-pressed="${id === aktif}">${n}</button>`).join('')}</nav>`;

export const hidup = (live, k) => { const s = live.series?.[k]; return s && s.status !== 'unavailable' && s.value != null ? s : null; };
const satuan = (v, u) => u === '%' ? num(v, 2) + '%' : u === 'IDR' ? num(v, 0) : `${num(v, 2)} ${esc(u || '')}`.trim();
export const nilaiHidup = s => satuan(s.value, s.unit);
export const nilaiLalu = s => s.previous_value == null ? '–' : satuan(s.previous_value, s.unit);
export const asal = s => esc(s.source || '').replace(/\s*\([^)]*\)/g, '');
/** Angka harian yang sudah lewat beberapa hari kerja diberi keterangan, supaya tidak dikira angka terbaru. */
export const LAMA = ', belum diperbarui';
export const waktuHidup = s => (s.frequency === 'daily' || !s.period_label ? tgl(s.as_of_date) : esc(s.period_label.replace(/^Q([1-4]) 20(\d\d)$/, '$1Q$2'))) + (s.lama ? LAMA : '');

/** Angka utama dari database. Yang belum diisi ditulis apa adanya. seri: deret yang dibuka saat angkanya ditekan. */
export function utama(live, L) {
  return `<dl class="wl-strip dm-utama">${L.map(([k, nama, seri, teks]) => { const s = hidup(live, k); return `<div><dt>${nama}</dt><dd>${s ? (teks ? teks(s.value) : nilaiHidup(s)) : '–'}</dd><small>${s ? `${waktuHidup(s)}, ${asal(s)}` : 'Belum tersedia'}</small>${seri ? `<button type="button" class="dm-buka" data-seri="${seri}" aria-label="Buka grafik ${nama}"></button>` : ''}</div>`; }).join('')}</dl>`;
}
/** Tabel proyeksi model. */
export const barisProyeksi = (L, teks, nama) => L.map(p => [nama(p), teks(p[1]), `${teks(p[2])} sampai ${teks(p[3])}`, `${teks(p[4])} sampai ${teks(p[5])}`]);
export const arah = { up: 'naik', dn: 'turun', '': '' };
