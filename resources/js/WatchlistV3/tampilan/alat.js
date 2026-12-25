// Potongan tampilan yang dipakai semua tab Watchlist.
import { esc, num, pct } from '../format.js';

/** Kelas warna naik atau turun. Nilai kosong dan nol tetap netral. */
export const nada = v => v > 0 ? 'naik' : v < 0 ? 'turun' : '';
export const bertanda = v => v == null ? '–' : (v > 0 ? '+' : v < 0 ? '−' : '') + Math.abs(v);
export const persen = (v, d = 1) => `<span class="${nada(v)}">${pct(v, d)}</span>`;
export const skor = (v, kode) => {
  const kelas = `wl-skor${v >= 3 ? ' kuat' : v < 0 ? ' lemah' : ''}`;
  return kode ? `<button type="button" class="${kelas}" data-saham="${esc(kode)}" aria-label="Rincian ${esc(kode)}, skor ${bertanda(v)}">${bertanda(v)}</button>` : `<span class="${kelas}">${bertanda(v)}</span>`;
};
export const angka = (label, nilai, ket = '', kelas = '') => `<div><dt>${label}</dt><dd class="${kelas}">${nilai}</dd>${ket ? `<small>${ket}</small>` : ''}</div>`;
export const strip = isi => `<dl class="wl-strip">${isi.join('')}</dl>`;
export const kosong = (judul, ket = '') => `<div class="wl-kosong"><b>${judul}</b>${ket}</div>`;
export const catatan = (isi, jenis = '') => `<p class="wl-catatan ${jenis}">${isi}</p>`;
export const seksi = (judul, ket = '') => `<div class="wl-seksi"><h2>${judul}</h2>${ket ? `<p>${ket}</p>` : ''}</div>`;
export const emiten = (kode, nama, attr = '') => `<${attr ? `button type="button" ${attr}` : 'span'} class="wl-kode">${esc(kode)}</${attr ? 'button' : 'span'}><span class="wl-nama">${esc(nama)}</span>`;

/** Tabel yang bisa digeser menyamping. Kolom pertama menempel di kiri. */
export const tabel = (kepala, baris, label) => `<div class="wl-geser" tabindex="0" role="region" aria-label="${esc(label)}"><table class="wl-tabel"><thead><tr>${kepala.map(k => `<th scope="col">${k}</th>`).join('')}</tr></thead><tbody>${baris.map(b => `<tr>${b.map(s => `<td>${s}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
export const pilihan = (daftar, aktif) => daftar.map(([v, l]) => `<option value="${esc(v)}"${String(v) === String(aktif) ? ' selected' : ''}>${esc(l)}</option>`).join('');
export const saklar = (nama, daftar, aktif, label) => `<div class="wl-saklar" role="group" aria-label="${label}">${daftar.map(([v, l, mati]) => `<button type="button" data-${nama}="${v}" aria-pressed="${String(v) === String(aktif)}"${mati ? ` disabled title="${esc(mati)}"` : ''}>${l}</button>`).join('')}</div>`;

export function unduh(nama, isi, jenis = 'text/csv;charset=utf-8') {
  const url = typeof isi === 'string' && isi.startsWith('data:') ? isi : URL.createObjectURL(new Blob([isi], { type: jenis })), a = document.createElement('a');
  a.href = url; a.download = nama; document.body.append(a); a.click(); a.remove();
  if (url.startsWith('blob:')) setTimeout(() => URL.revokeObjectURL(url), 1500);
}
/** CSV yang aman dibuka di Excel: teks yang diawali tanda rumus diberi petik. */
export function csv(baris) {
  const sel = v => { let s = String(v ?? ''); if (typeof v === 'string' && /^[=+@\t\r-]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
  return '\ufeff' + baris.map(r => r.map(sel).join(',')).join('\r\n');
}
export async function salin(teks) {
  try { await navigator.clipboard.writeText(teks); return true; } catch { /* izin papan klip tidak ada */ }
  const t = document.createElement('textarea'); t.value = teks; document.body.append(t); t.select();
  let ok = false; try { ok = document.execCommand('copy'); } catch { ok = false; }
  t.remove(); return ok;
}
export const batang = (label, porsi, nilai, kelas = '') => `<div class="wl-batang"><span>${label}</span><i><b class="${kelas}" style="width:${Math.max(0, Math.min(100, porsi)).toFixed(1)}%"></b></i><em>${nilai}</em></div>`;
export const persentase = (a, b, d = 0) => b ? num(100 * a / b, d) + '%' : '–';
