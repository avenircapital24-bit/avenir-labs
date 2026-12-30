// Tab Tesis & Forecast: tesis teknikal saham konsensus dan kisaran 10 hari bursa.
import { deret } from '../deret.js';
import { esc, num, pct, rp, tgl, tglPanjang } from '../format.js';
import { angka, catatan, kosong, persen, persentase, pilihan, skor, strip, tabel, salin, unduh } from './alat.js';
import { grafikTesis, kartuPng } from './grafik-tesis.js';
import { FITUR_ANALOG } from '../aturan.js';
import { polaPada } from '../mesin/pola.js';
import { garisPola, kalimatPola, kartuPola, labelPola } from './pola.js';

const bias = f => !f ? '–' : `<span class="${f.bias === 'Bullish' ? 'naik' : f.bias === 'Bearish' ? 'turun' : ''}">${f.bias}</span>`;
const dalam = T => T.fc && T.real >= T.fc.lo && T.real <= T.fc.hi;
const realisasi = T => `<span class="${T.real >= T.c ? 'naik' : 'turun'}">Rp${rp(T.real)}</span>`;

export function teksTelegram(T) {
  const f = T.fc;
  return [`AVENIRLABS | ${T.sym} TECHNICAL VIEW`, `${tglPanjang(T.date)}, harian, konsensus +${T.net}`, '', T.summary, ...(T.pola ? ['', kalimatPola(T.pola)] : []), '', 'OUTLOOK 10 HARI BURSA', T.outlook, '',
    ...(f ? [`Projected close: Rp${rp(f.proj)} (${pct(100 * f.med, 2)})`, `Estimated closing range: Rp${rp(f.lo)}–${rp(f.hi)}`, `Bias: ${f.bias}`, `Conviction: ${f.konviksi}`, ''] : []), T.closing, 'Bukan rekomendasi transaksi.'].join('\n');
}

/** Pola yang masih berjalan ikut mendukung atau melemahkan tesis. Pola naik yang gagal ikut melemahkan. */
const polaTesis = ({ pola: p }, sisi) => p?.aktif && p.arah === sisi ? [`Pola <b>${p.nama}</b> masih berjalan, target Rp${rp(p.tg)}`] : sisi < 0 && p?.status === 'gagal' && p.arah > 0 ? [`Pola <b>${p.nama}</b> gagal ${tgl(p.s)}`] : [];

export function buatTesisTab(ctx) {
  const { meta } = ctx, lalu = {}, st = { tanggal: null, min: 3, pilih: null, uji: false };
  let host, D, P = null, seri = null;

  function uji() {
    const k = meta.kalibrasi[st.min];
    if (!k?.n) return catatan('Belum ada forecast lampau yang bisa dinilai untuk skor ini.');
    const per = Object.entries(k.perKonviksi).filter(([, [n]]) => n).map(([l, [n, b]]) => `${l} ${persentase(b, n)} dari ${n}`).join(', ');
    return `<section class="wl-kartu"><header><div><h3>Uji forecast lampau</h3></div><span>${tgl(k.dari)} sampai ${tgl(k.sampai)}</span></header>${strip([angka('Forecast diuji', num(k.n, 0)), angka('Berakhir di dalam kisaran', persentase(k.masuk, k.n), 'sasaran sekitar 60%'), angka('Arah bias tepat', persentase(k.arahTepat, k.arahN), `${k.arahN} yang tidak netral, ${persentase(k.turun, k.n)} saham konsensus memang turun`), angka('Rata-rata selisih', num(100 * k.selisih / k.n, 1) + '%', 'terhadap projected close')])}${catatan('Arah tepat per konviksi: ' + per + '.')}</section>`;
  }
  function daftar() {
    st.pilih = null; const L = D.daftar.filter(T => T.net >= st.min), lampau = L.some(T => T.real != null);
    host.innerHTML = `<div class="wl-bar"><label>Tanggal sinyal<select data-tanggal>${pilihan(meta.tanggalTesis.slice().reverse().map(d => [d, tglPanjang(d)]), st.tanggal)}</select></label><label>Skor minimal<select data-min>${pilihan([[3, '+3'], [4, '+4'], [5, '+5']], st.min)}</select></label><div class="wl-aksi"><button type="button" class="wl-tombol" data-a="uji" aria-expanded="${st.uji}">Uji akurasi forecast</button></div></div>
      ${st.uji ? uji() : ''}${lampau ? catatan('Tanggal lampau: realisasi 10 sesi sesudahnya sudah diketahui dan ditampilkan apa adanya.', 'sorot') : ''}
      ${L.length ? `<div class="wl-kisi kecil">${L.map(T => `<button type="button" class="wl-kons" data-buka="${T.sym}"><span class="atas"><b>${T.sym}</b>${bias(T.fc)}</span><span class="wl-nama">${esc(T.name)}</span><span class="harga"><b>${rp(T.c)}</b>${persen(T.chg, 2)}</span>
        <span class="pasang"><span>Struktur</span><b>${esc(T.st.k.toLowerCase())}</b><span>Pola</span><b class="wl-pola">${labelPola(T.pola)}</b><span>Proyeksi 10 sesi</span><b>${T.fc ? `${rp(T.fc.proj)} (${pct(100 * T.fc.med)})` : '–'}</b><span>Kisaran</span><b>${T.fc ? `${rp(T.fc.lo)}–${rp(T.fc.hi)}` : '–'}</b><span>Konviksi, skor</span><b>${T.fc ? T.fc.konviksi : '–'}, +${T.net}</b>${T.real != null ? `<span>Realisasi</span><b>${realisasi(T)}, ${dalam(T) ? 'dalam kisaran' : 'di luar kisaran'}</b>` : ''}</span></button>`).join('')}</div>` : kosong(`Tidak ada saham dengan skor +${st.min} ke atas pada tanggal ini.`)}
      ${catatan('Forecast adalah estimasi statistik dari kejadian serupa di masa lalu, bukan rekomendasi transaksi.')}`;
  }
  function rincian(sym) {
    const T = D.daftar.find(x => x.sym === sym); if (!T) return daftar();
    const f = T.fc, lv = T.lv; st.pilih = T; seri = null;
    const dl = isi => `<ul class="wl-daftar">${isi.map(([k, v]) => `<li><span>${k}</span><b>${v}</b></li>`).join('')}</ul>`;
    host.innerHTML = `<div class="wl-bar"><button type="button" class="wl-tombol" data-a="kembali">← Semua tesis ${tgl(T.date)}</button><div class="wl-aksi"><button type="button" class="wl-tombol" data-a="salin">Salin teks Telegram</button><button type="button" class="wl-tombol utama" data-a="png" disabled>Unduh grafik PNG</button></div></div>
      <div class="wl-seksi"><h2>${T.sym}, ${esc(T.name)}</h2><p>Penutupan ${tglPanjang(T.date)} Rp${rp(T.c)} (${pct(T.chg, 2)}). ${skor(T.net)} sejak ${tgl(T.entryDate)}, umur ${T.age} sesi, ${esc(T.st.k.toLowerCase())}.</p></div>
      <div class="wl-dua lebar"><section class="wl-kartu"><div data-grafik>${kosong('Memuat grafik…')}</div></section><div>
        <section class="wl-kartu"><h3>Forecast 10 hari bursa</h3>${f ? dl([['Projected close', `Rp${rp(f.proj)} ${persen(100 * f.med, 2)}`], ['Kisaran (persentil 20–80)', `Rp${rp(f.lo)}–${rp(f.hi)}`], ['Kisaran lebar (10–90)', `Rp${rp(T.c * (1 + f.p10))}–${rp(T.c * (1 + f.p90))}`], ['Peluang mengalahkan pasar', num(100 * f.pUp, 0) + '%'], ['Peluang sentuh R1, R2', `${f.kenaR1}%, ${f.kenaR2}%`], ['Peluang tutup di bawah S2', f.bawahS2 + '%'], ['Bias, konviksi', `${bias(f)}, ${f.konviksi} (${f.cek}/4 cek positif)`], ['Kejadian serupa', `${f.n}, ${f.sendiri} dari ${T.sym} sendiri`], ...(T.real != null ? [['Realisasi 10 sesi', `${realisasi(T)}, ${dalam(T) ? 'dalam kisaran' : 'di luar kisaran'}`]] : [])]) : catatan('Riwayat indikator belum cukup untuk forecast.')}</section>
        <section class="wl-kartu"><h3>Level kunci</h3>${dl([['R2', `<span class="naik">Rp${rp(lv.r2)}</span>`], ['R1', `<span class="naik">Rp${rp(lv.r1)}</span>`], ['S1', `<span class="turun">Rp${rp(lv.s1)}</span>`], ['S2, batas tesis', `<span class="turun">Rp${rp(lv.s2)}</span>`], ['ATR 14', `Rp${rp(lv.atr)} (${num(100 * lv.atr / T.c, 1)}%)`]])}</section>
        ${kartuPola(T.pola, P, T.date)}</div></div>
      <section class="wl-kartu wl-baca-tesis"><h3>Tesis</h3><p>${esc(T.summary)}</p>${T.pola ? `<p>${esc(kalimatPola(T.pola))}</p>` : ''}<h3>Outlook 10 hari bursa</h3><p>${esc(T.outlook)}</p><p>${esc(T.closing)}</p></section>
      <div class="wl-dua"><section class="wl-kartu"><h3>Pendukung tesis</h3><ul class="wl-butir naik">${[...polaTesis(T, 1), ...T.pros].map(x => `<li>${x}</li>`).join('') || '<li>Belum ada.</li>'}</ul></section><section class="wl-kartu"><h3>Risiko dan yang melemahkan</h3><ul class="wl-butir turun">${[...polaTesis(T, -1), ...T.cons].map(x => `<li>${x}</li>`).join('') || '<li>Tidak ada catatan risiko teknikal menonjol.</li>'}</ul></section></div>
      ${f ? `<section class="wl-kartu"><h3>Kejadian serupa terdekat</h3>${tabel(['Saham', 'Tanggal', 'Return 10 sesi dibanding pasar'], f.analog.map(([s, d, ex]) => [`<b>${s}</b>`, tgl(d), persen(100 * ex, 2)]), 'Kejadian serupa terdekat')}${catatan(`Dicocokkan dari ${FITUR_ANALOG.join(', ')}.`)}</section>` : ''}${catatan('Forecast adalah estimasi statistik dari kejadian serupa di masa lalu, bukan rekomendasi transaksi.')}`;
    const g = host.querySelector('[data-grafik]');
    ctx.saham(sym).then(e => { if (!g.isConnected) return; seri = { s: deret(e), days: e.days, at: e.days.indexOf(T.date) }; if (seri.at < 0) throw new Error('tanggal'); T.garis = garisPola(T.pola, seri.s, seri.days); grafikTesis(g, T, seri.s, seri.days, seri.at); host.querySelector('[data-a=png]').disabled = false; })
      .catch(() => { if (g.isConnected) g.innerHTML = kosong('Grafik belum bisa dimuat.', 'Muat ulang halaman untuk mencoba lagi.'); });
  }
  async function muat() {
    const minta = st.tanggal, [isi, pola] = await Promise.all([lalu[minta] ||= ctx.ambil('tesis/' + minta).catch(e => { delete lalu[minta]; throw e; }), ctx.pola()]);
    if (minta === st.tanggal) { D = isi; P = pola; for (const T of D.daftar) T.pola = polaPada(P, T.sym, T.date); daftar(); }
  }
  async function klik(e) {
    const b = e.target.closest('button'); if (!b) return;
    const T = st.pilih, a = b.dataset.a;
    if (b.dataset.buka) { rincian(b.dataset.buka); ctx.keAtas(); }
    else if (a === 'kembali') { daftar(); ctx.keAtas(); }
    else if (a === 'uji') { st.uji = !st.uji; daftar(); }
    else if (a === 'salin') ctx.kabar(await salin(teksTelegram(T)) ? 'Teks tersalin.' : 'Teks belum bisa disalin di browser ini.');
    else if (a === 'png' && seri) { const cv = document.createElement('canvas'); kartuPng(cv, T, seri.s, seri.days, seri.at); unduh(`${T.sym}-tesis-${T.date}.png`, cv.toDataURL('image/png')); }
  }
  return {
    async buka(el) {
      if (ctx.tesisSegera) { el.innerHTML = kosong('Tesis & Forecast segera hadir.', 'Tab ini dibuka setelah tim selesai meninjaunya.'); return; }
      if (host) return;
      st.tanggal = meta.tanggalTesis.at(-1);
      if (!st.tanggal) { el.innerHTML = kosong('Belum ada tesis yang bisa disusun.', 'Riwayat harga di database belum cukup.'); return; }
      host = el;
      try { await muat(); } catch (e) { host = null; throw e; }
      host.addEventListener('click', klik);
      host.addEventListener('change', e => { if (e.target.matches('[data-tanggal]')) { st.tanggal = e.target.value; ctx.jaga(host, muat); } else if (e.target.matches('[data-min]')) { st.min = +e.target.value; daftar(); } });
    },
  };
}
