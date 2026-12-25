// Penjelajah deret historis: satu pemilih indikator, satu pemilih rentang, satu grafik.
import { angka, csv, saklar, strip, unduh } from '../WatchlistV3/tampilan/alat.js';
import { esc } from '../WatchlistV3/format.js';
import { deret } from './grafik.js';
import { hariTgl, keIso, num, tanda } from './format.js';

const RENTANG = [['1', '1T', 365], ['3', '3T', 1096], ['5', '5T', 1827], ['10', '10T', 3653], ['maks', 'Maks', Infinity]];

/** @param L daftar { id, nama, grup, seri, teks, desimal, ubah: 'bp'|'persen'|'selisih', satuanUbah, tanggal, sumber, ref, pita, nol, toleransi } */
export function buatSeri(L, awal) {
  let host, pilih = awal, rentang = '5';
  const $ = s => host.querySelector(s), grup = [...new Set(L.map(x => x.grup))];

  function lukis() {
    const x = L.find(l => l.id === pilih), tg = x.tanggal || hariTgl, S = x.seri(), utama = S[0].titik, akhir = utama.at(-1)[0], panjang = akhir - utama[0][0];
    const cukup = RENTANG.map(([id, , n]) => id === 'maks' || n <= panjang * 1.1), r = cukup[RENTANG.findIndex(q => q[0] === rentang)] ? rentang : 'maks', [, namaR, n] = RENTANG.find(q => q[0] === r), dari = n === Infinity ? -Infinity : akhir - n;
    const potong = t => { const p = t.filter(q => q[0] >= dari); return p.length > 1 ? p : t.slice(-2); }, V = potong(utama), v = V.map(p => p[1]), kini = v.at(-1), mula = v[0], beda = kini - mula, teks = x.teks || (q => num(q, x.desimal ?? 2) + '%');
    const ubah = x.ubah === 'persen' ? tanda(100 * (kini / mula - 1), 1) + '%' : x.ubah === 'bp' ? tanda(beda * 100, 0) + ' bp' : tanda(beda, x.desimal ?? 1) + (x.satuanUbah || '');
    $('select').value = pilih;
    $('[data-rentang-isi]').innerHTML = saklar('rentang', RENTANG.map(([id, nm], i) => [id, nm, cukup[i] ? '' : 'Datanya belum sepanjang ini']), r, 'Rentang grafik');
    $('[data-angka]').innerHTML = strip([angka('Terakhir', teks(kini), tg(akhir)), angka('Perubahan', ubah, r === 'maks' ? 'sejak ' + tg(V[0][0]) : namaR, beda > 0 ? 'naik' : beda < 0 ? 'turun' : ''), angka('Tertinggi', teks(Math.max(...v))), angka('Terendah', teks(Math.min(...v)))]);
    deret($('[data-grafik]'), { seri: S.map(s => ({ ...s, titik: potong(s.titik) })), teks, sumbu: x.sumbu, tanggal: tg, ref: x.ref, pita: x.pita, nol: x.nol, toleransi: x.toleransi, tinggi: host.clientWidth > 900 ? 340 : 0, label: x.nama });
    $('[data-sumber]').textContent = 'Sumber: ' + x.sumber;
  }
  function keCsv() {
    const x = L.find(l => l.id === pilih), S = x.seri(), B = new Map();
    S.forEach((s, i) => s.titik.forEach(p => { if (!B.has(p[0])) B.set(p[0], Array(S.length).fill('')); B.get(p[0])[i] = p[1]; }));
    unduh(`avenir-${x.id}-${keIso(S[0].titik.at(-1)[0])}.csv`, csv([['tanggal', ...S.map(s => s.nama)], ...[...B].sort((a, b) => a[0] - b[0]).map(([d, v]) => [keIso(d), ...v])]));
  }
  return {
    buka(el) {
      if (host) return; host = el;
      el.innerHTML = `<section class="wl-kartu dm-seri"><div class="dm-alat"><label class="dm-pilih"><span class="dm-sr">Indikator</span><select>${grup.map(g => `<optgroup label="${esc(g)}">${L.filter(l => l.grup === g).map(l => `<option value="${l.id}">${esc(l.nama)}</option>`).join('')}</optgroup>`).join('')}</select></label><div data-rentang-isi></div><button type="button" class="wl-tombol" data-csv>Unduh CSV</button></div><div data-angka></div><div class="wl-grafik" data-grafik></div><p class="dm-sumber" data-sumber></p></section>`;
      el.addEventListener('change', e => { if (e.target.matches('select')) { pilih = e.target.value; lukis(); } });
      el.addEventListener('click', e => { const b = e.target.closest('button'); if (!b || b.disabled) return; if (b.dataset.rentang) { rentang = b.dataset.rentang; lukis(); } else if ('csv' in b.dataset) keCsv(); });
      lukis();
    },
    pilih(id) { if (!L.some(l => l.id === id)) return; pilih = id; if (host) lukis(); },
  };
}
