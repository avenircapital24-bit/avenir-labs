// Grafik garis harian: geser atau pakai panah kiri kanan untuk membaca nilai per tanggal.
import { esc, hari, num, pct, tgl } from '../format.js';

const ada = v => typeof v === 'number' && Number.isFinite(v);
const aktif = new WeakMap();
const bersihkan = host => { aktif.get(host)?.(); aktif.delete(host); };

/** @param c { titik: [{date,...}], garis: [{kunci,nama,warna,putus}], persen, akhiran, desimal, isi, tinggi, label, rincian(titik) } */
export function gambar(host, c) {
  bersihkan(host);
  const P = c.titik, S = c.garis.filter(s => P.some(p => ada(p[s.kunci])));
  if (P.length < 2 || !S.length) { host.innerHTML = '<div class="wl-kosong"><b>Belum ada data untuk periode ini.</b></div>'; return; }
  const teks = v => !ada(v) ? '–' : c.persen ? pct(v, 2) : num(v, c.desimal ?? 0) + (c.akhiran || '');
  host.innerHTML = '<div class="wl-baca" aria-live="off"></div><div class="wl-svg"></div>';
  const baca = host.firstChild, kotak = host.lastChild;
  let lebar = 0, pilih = null;

  function lukis() {
    lebar = Math.max(260, Math.floor(kotak.clientWidth || 640));
    const kecil = lebar < 560, T = c.tinggi || (kecil ? 220 : 290), kn = kecil ? 46 : 60, at = 10, bw = 24, pw = lebar - kn, ph = T - at - bw;
    const semua = P.flatMap(p => S.map(s => p[s.kunci])).filter(ada);
    let mn = Math.min(...semua, c.persen ? 0 : Infinity), mx = Math.max(...semua, c.persen ? 0 : -Infinity);
    const jeda = (mx - mn) * 0.08 || Math.abs(mx) * 0.01 || 1; mn -= jeda; mx += jeda;
    const kira = (mx - mn) / 4, p10 = 10 ** Math.floor(Math.log10(kira)), langkah = ([1, 2, 2.5, 5, 10].find(f => f >= kira / p10) || 10) * p10, desimal = [0, 1, 2, 3].find(d => Math.abs(langkah * 10 ** d - Math.round(langkah * 10 ** d)) < 1e-6) ?? 3;
    const x = i => 2 + (pw - 6) * i / (P.length - 1), y = v => at + ph * (mx - v) / (mx - mn);
    const jejak = k => { let d = '', sambung = false; P.forEach((p, i) => { const v = p[k]; if (!ada(v)) { sambung = false; return; } d += (sambung ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(v).toFixed(1); sambung = true; }); return d; };
    let kisi = '';
    for (let v = Math.ceil(mn / langkah) * langkah; v <= mx; v += langkah) kisi += `<line x1="0" x2="${pw}" y1="${y(v)}" y2="${y(v)}" class="kisi${Math.abs(v) < langkah / 100 ? ' nol' : ''}"/><text x="${lebar - 2}" y="${y(v) + 4}" text-anchor="end">${num(v, desimal)}${c.persen ? '%' : ''}</text>`;
    const nt = Math.min(P.length, kecil ? 3 : 5), tanggal = Array.from({ length: nt }, (_, k) => Math.round((P.length - 1) * k / (nt - 1)));
    const utama = S[0], dasar = c.persen ? y(Math.max(mn, Math.min(mx, 0))) : at + ph, penuh = c.isi && P.every(p => ada(p[utama.kunci]));
    kotak.innerHTML = `<svg viewBox="0 0 ${lebar} ${T}" width="100%" height="${T}" role="slider" tabindex="0" aria-label="${esc(c.label)}. Panah kiri dan kanan untuk pindah tanggal" aria-valuemin="0" aria-valuemax="${P.length - 1}">${kisi}` +
      tanggal.map((i, k) => `<text x="${x(i)}" y="${T - 6}" text-anchor="${k === 0 ? 'start' : k === nt - 1 ? 'end' : 'middle'}">${tgl(P[i].date)}</text>`).join('') +
      (penuh ? `<path d="${jejak(utama.kunci)}L${x(P.length - 1)},${dasar}L${x(0)},${dasar}Z" style="fill:${utama.warna};opacity:.1"/>` : '') +
      S.slice().reverse().map(s => `<path d="${jejak(s.kunci)}" fill="none" style="stroke:${s.warna}" stroke-width="${s === utama ? 2 : 1.4}"${s.putus ? ' stroke-dasharray="5 4"' : ''} stroke-linejoin="round"/>`).join('') +
      `<g class="fokus" visibility="hidden"><line y1="${at}" y2="${at + ph}"/>${S.map(s => `<circle r="3.5" style="fill:${s.warna}"/>`).join('')}</g></svg>`;
    const svg = kotak.firstChild, fokus = svg.querySelector('.fokus');
    const tunjuk = i => {
      pilih = i == null ? null : Math.max(0, Math.min(P.length - 1, i));
      const j = pilih ?? P.length - 1, p = P[j];
      baca.innerHTML = `<b>${hari(p.date)}, ${tgl(p.date)}</b>` + S.map(s => `<span><i style="background:${s.warna}"></i>${esc(s.nama)} <b>${teks(p[s.kunci])}</b></span>`).join('') + (c.rincian ? `<span>${c.rincian(p)}</span>` : '');
      svg.setAttribute('aria-valuenow', j); svg.setAttribute('aria-valuetext', `${tgl(p.date)}: ${S.map(s => s.nama + ' ' + teks(p[s.kunci])).join(', ')}`);
      fokus.setAttribute('visibility', pilih == null ? 'hidden' : 'visible');
      if (pilih == null) return;
      const g = fokus.querySelector('line'); g.setAttribute('x1', x(j)); g.setAttribute('x2', x(j));
      fokus.querySelectorAll('circle').forEach((d, k) => { const v = p[S[k].kunci]; d.setAttribute('visibility', ada(v) ? 'inherit' : 'hidden'); if (ada(v)) { d.setAttribute('cx', x(j)); d.setAttribute('cy', y(v)); } });
    };
    const dari = e => { const b = svg.getBoundingClientRect(); tunjuk(Math.round(((e.clientX - b.left) / b.width * lebar - 2) / (pw - 6) * (P.length - 1))); };
    svg.onpointermove = dari; svg.onpointerdown = dari; svg.onpointerleave = e => { if (e.pointerType === 'mouse') tunjuk(null); };
    svg.onkeydown = e => { const k = { ArrowLeft: -1, ArrowRight: 1 }[e.key], j = pilih ?? P.length - 1; if (!k && !['Home', 'End', 'Escape'].includes(e.key)) return; if (e.key !== 'Escape') e.preventDefault(); tunjuk(k ? j + k : e.key === 'Home' ? 0 : null); };
    tunjuk(pilih);
  }
  lukis();
  const amati = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => { if (!kotak.isConnected) amati.disconnect(); else if (kotak.clientWidth && Math.abs(kotak.clientWidth - lebar) > 2) lukis(); });
  amati?.observe(kotak);
  aktif.set(host, () => amati?.disconnect());
}

export function garisKecil(nilai, label) {
  const v = (nilai || []).filter(ada);
  if (v.length < 2) return '–';
  const lo = Math.min(...v), r = Math.max(...v) - lo || 1;
  return `<svg class="wl-kecil" viewBox="0 0 80 24" width="80" height="24" role="img" aria-label="${esc(label)}"><path d="${v.map((n, i) => `${i ? 'L' : 'M'}${(2 + 76 * i / (v.length - 1)).toFixed(1)},${(22 - 20 * (n - lo) / r).toFixed(1)}`).join('')}" fill="none" style="stroke:var(--${v.at(-1) >= v[0] ? 'wl-naik' : 'wl-turun'})" stroke-width="1.5"/></svg>`;
}
