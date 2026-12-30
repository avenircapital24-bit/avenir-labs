// Tab Investing: screener fundamental dari laporan keuangan kuartalan.
import { FUND_SECTIONS } from '../aturan.js';
import { esc, num, rp, tglPanjang } from '../format.js';
import { angka, catatan, emiten, kosong, persen, seksi, skor, strip, tabel } from './alat.js';
import { LENCANA } from './trading.js';

const p = (v, batas) => v == null ? '–' : `<span class="${v >= batas ? 'naik' : ''}">${num(v, 1)}%</span>`, x = (v, d) => v == null ? '–' : num(v, d) + '×', t = v => v == null ? '–' : persen(v);
const UKUR = {
  eps_yoy: ['EPS YoY', f => t(f.eps_yoy)], eps_cagr3: ['EPS 3 tahun', f => t(f.eps_cagr3)], rev_yoy: ['Pendapatan YoY', f => t(f.rev_yoy)],
  roe: ['ROE', f => p(f.roe, 15)], roic: ['ROIC', f => p(f.roic, 12)], npm: ['Marjin bersih', f => p(f.npm, 10)],
  der: ['D/E', f => x(f.der, 2)], per: ['P/E', f => x(f.per, 1)], pbv: ['P/BV', f => x(f.pbv, 2)], ev_ebit: ['EV/EBIT', f => x(f.ev_ebit, 1)], cash_conv: ['Kas/laba', f => x(f.cash_conv, 2)],
  mcap: ['Kapitalisasi', f => f.mcap == null ? '–' : 'Rp' + num(f.mcap / 1e12, 2) + ' T'],
};
const SEMUA = FUND_SECTIONS.flatMap(S => S.items.map(F => ({ F, S })));

export function buatInvesting(ctx) {
  let host, D, aktif = 'all';
  function kartu(F, S) {
    const k = D.kena[F.n], kol = F.cols.filter(c => UKUR[c]);
    return `<article class="wl-kartu"><header><div><h3>${esc(F.n)}</h3><span class="wl-label ${S.badge}">${LENCANA[S.badge]}</span><button type="button" class="wl-info" data-info="${esc(F.n)}" aria-label="Penjelasan ${esc(F.n)}">i</button></div><span>${k.n > k.atas.length ? `${k.atas.length} terbesar dari ${k.n} saham` : `${k.n} saham`}</span></header><p class="wl-rekam">${esc(F.mech)}</p>
      ${k.atas.length ? tabel(['Saham', 'Harga', ...kol.map(c => UKUR[c][0]), 'Laporan', 'Skor'], k.atas.map(s => { const f = D.data[s]; return [emiten(s, f.name), rp(f.price), ...kol.map(c => UKUR[c][1](f)), f.period, skor(D.skor[s] ?? 0)]; }), F.n) : kosong('Tidak ada saham yang memenuhi seluruh kriteria.')}</article>`;
  }
  function daftar() {
    host.querySelector('[data-isi]').innerHTML = FUND_SECTIONS.filter(S => aktif === 'all' || S.id === aktif).map(S => seksi(esc(S.n), esc(S.sub)) + `<div class="wl-kisi">${S.items.map(F => kartu(F, S)).join('')}</div>`).join('');
    host.querySelectorAll('[data-seksi]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.seksi === aktif)));
  }
  function lukis() {
    const lolos = (s, buruk) => SEMUA.filter(({ F, S }) => (S.badge === 'hindari') === buruk && F.f(D.data[s])).map(({ F }) => F.n);
    const ragu = ctx.meta.data?.laporanRagu?.length || 0;
    const kons = Object.keys(D.skor).filter(s => D.skor[s] >= 2).sort((a, b) => D.skor[b] - D.skor[a] || (D.data[b].mcap || 0) - (D.data[a].mcap || 0)).slice(0, 12);
    host.innerHTML = `<div class="wl-bar"><p>Laporan keuangan sampai <b>${D.periode ?? '–'}</b>, harga penutupan <b>${tglPanjang(D.as_of)}</b></p></div>` +
      strip([angka('Emiten dinilai', num(D.dinilai, 0), 'laporan kuartalannya lengkap'), angka('Lolos kriteria', num(D.lolos, 0), 'minimal satu screener kualitas', 'naik'), angka('Perlu diperiksa', num(D.perlu, 0), 'ada tanda tekanan keuangan', 'sedang'), angka('Screener', SEMUA.length, 'kriteria fundamental')]) +
      (ragu ? catatan(`${num(ragu, 0)} emiten tidak dinilai karena satuan laporan terakhirnya belum bisa dipastikan.`) : '') +
      (kons.length ? seksi('Konsensus fundamental', 'Emiten yang lolos beberapa kriteria sekaligus. Skor = screener kualitas yang terpenuhi dikurangi screener peringatan.') + `<div class="wl-kisi kecil">${kons.map(s => { const f = D.data[s], pos = lolos(s, false), neg = lolos(s, true); return `<div class="wl-kons"><span class="atas"><b>${s}</b>${skor(D.skor[s])}</span><span class="wl-nama">${esc(f.name)}</span><span class="harga"><b>${rp(f.price)}</b><span>ROE ${p(f.roe, 15)}</span></span><span class="ket">Laporan ${f.period}${f.npm != null ? `, marjin ${num(f.npm, 1)}%` : ''}${neg.length ? `, <span class="turun">${neg.length} peringatan</span>` : ''}</span><span class="ket">${pos.slice(0, 3).map(esc).join(', ')}${pos.length > 3 ? `, +${pos.length - 3} lagi` : ''}</span></div>`; }).join('')}</div>` : '') +
      `<nav class="wl-nav" aria-label="Kelompok screener"><button type="button" data-seksi="all">Semua screener</button>${FUND_SECTIONS.map(S => `<button type="button" data-seksi="${S.id}">${esc(S.n)}</button>`).join('')}</nav><div data-isi></div>`;
    daftar();
  }
  return {
    async buka(h) {
      if (D) return;
      D = await ctx.ambil('data/investing');
      host = h; lukis();
      host.addEventListener('click', e => {
        const b = e.target.closest('[data-info],[data-seksi]'); if (!b) return;
        if (b.dataset.seksi) { aktif = b.dataset.seksi; daftar(); return; }
        const { F, S } = SEMUA.find(z => z.F.n === b.dataset.info);
        ctx.dialog(`<h2>${esc(F.n)}</h2><p class="wl-sub"><span class="wl-label ${S.badge}">${LENCANA[S.badge]}</span> ${esc(F.mech)}, kelompok ${esc(S.n)}</p><p>${F.d}</p><h3>Kriteria</h3><ul class="wl-keping">${F.rules.map(r => `<li>${esc(r)}</li>`).join('')}</ul>${catatan('Rasio yang datanya tidak lengkap dikosongkan dan tidak dianggap nol, jadi tidak bisa meloloskan saham.')}`);
      });
    },
  };
}
