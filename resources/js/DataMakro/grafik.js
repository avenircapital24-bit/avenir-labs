// Grafik Data Makro dengan tampilan grafik Watchlist: nilai dibaca di baris atas selama grafiknya ditahan (di layar besar, selama penunjuk di atasnya), atau dengan panah kiri kanan.
import { esc } from '../WatchlistV3/format.js';
import { hariBulanPendek, hariTgl, num, tanda } from './format.js';

const ada = v => typeof v === 'number' && Number.isFinite(v);
const aktif = new WeakMap();
const lebarTeks = (s, u = 11) => String(s).length * u * 0.56;

/** Memasang pelukis yang menggambar ulang saat lebarnya berubah. */
function pasangLukis(host, kotak, lukis) {
  aktif.get(host)?.();
  let lebar = 0;
  const ulang = () => { const w = Math.floor(kotak.clientWidth || 0); if (!w || Math.abs(w - lebar) <= 2) return; lebar = w; lukis(w); };
  const amati = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => { if (!kotak.isConnected) amati.disconnect(); else ulang(); });
  lebar = Math.floor(kotak.clientWidth || 0) || 640; lukis(lebar); amati?.observe(kotak);
  aktif.set(host, () => amati?.disconnect());
}

export function langkahSumbu(mn, mx, bagian = 4) {
  const kira = (mx - mn) / bagian, p = 10 ** Math.floor(Math.log10(kira)), langkah = ([1, 2, 2.5, 5, 10].find(f => f >= kira / p - 1e-9) || 10) * p;
  const desimal = [0, 1, 2, 3].find(d => Math.abs(langkah * 10 ** d - Math.round(langkah * 10 ** d)) < 1e-6) ?? 3, nilai = [];
  for (let v = Math.ceil(mn / langkah - 1e-9) * langkah; v <= mx + 1e-9; v += langkah) nilai.push(Math.abs(v) < langkah / 1e6 ? 0 : v);
  return { nilai, desimal };
}

/** Tanda waktu yang jumlahnya mengikuti lebar grafik, dihitung mundur dari yang terbaru. */
export function tandaWaktu(d0, d1, lebar) {
  const muat = Math.max(2, Math.floor(lebar / 58)), a = new Date(d0 * 864e5), b = new Date(d1 * 864e5), y0 = a.getUTCFullYear(), y1 = b.getUTCFullYear(), hasil = [];
  if ((d1 - d0) / 365.25 > 2) {
    const n = y1 - y0, st = [1, 2, 3, 5, 10].find(k => Math.ceil(n / k) <= muat) || 10;
    for (let y = y1; y > y0; y -= st) hasil.push([Date.UTC(y, 0, 1) / 864e5, String(y)]);
  } else {
    const m0 = y0 * 12 + a.getUTCMonth() + 1, m1 = y1 * 12 + b.getUTCMonth(), st = [1, 2, 3, 4, 6, 12].find(k => Math.ceil((m1 - m0 + 1) / k) <= muat) || 12;
    for (let m = m1; m >= m0; m -= st) { const d = Date.UTC(Math.floor(m / 12), m % 12, 1) / 864e5; hasil.push([d, hariBulanPendek(d)]); }
  }
  return hasil.filter(([d]) => d >= d0 && d <= d1).reverse();
}

const terdekat = (a, x) => { let lo = 0, hi = a.length - 1; while (hi - lo > 1) { const m = (lo + hi) >> 1; if (a[m][0] < x) lo = m; else hi = m; } return Math.abs(a[lo][0] - x) <= Math.abs(a[hi][0] - x) ? lo : hi; };
const kunciPindah = (e, j, n) => { const k = { ArrowLeft: j - 1, ArrowRight: j + 1, Home: 0, End: n - 1 }[e.key]; if (k === undefined) return null; e.preventDefault(); return Math.max(0, Math.min(n - 1, k)); };

/**
 * Nilai hanya tampil selama ditahan. Jari diberi jeda singkat supaya menggulir halaman tidak memunculkan nilai, dan begitu
 * jari diangkat, halaman mulai bergulir, atau penunjuk keluar, nilainya hilang lagi.
 */
function pasangTahan(svg, tampil, lepas) {
  let jari = null, tunda = 0, mula = null;
  const selesai = () => { clearTimeout(tunda); tunda = 0; jari = mula = null; lepas(); }, buka = () => { tunda = 0; if (svg.isConnected && mula) tampil(mula); };
  svg.onpointerdown = e => {
    if (e.pointerType !== 'touch') return tampil(e);
    if (jari !== null) return selesai();
    jari = e.pointerId; mula = { clientX: e.clientX, clientY: e.clientY }; tunda = setTimeout(buka, 120);
  };
  svg.onpointermove = e => {
    if (e.pointerType !== 'touch') return tampil(e);
    if (e.pointerId !== jari) return;
    if (tunda) {
      const dx = Math.abs(e.clientX - mula.clientX), dy = Math.abs(e.clientY - mula.clientY);
      if (dy > 8 && dy > dx) return selesai();
      if (dx < 6) return; clearTimeout(tunda); tunda = 0;
    }
    tampil(e);
  };
  const akhir = e => { if (e.pointerType !== 'touch' || e.pointerId === jari) selesai(); };
  svg.onpointercancel = svg.onlostpointercapture = svg.onpointerleave = akhir; svg.onpointerup = e => { if (e.pointerType === 'touch') akhir(e); };
  svg.oncontextmenu = e => { if (jari !== null) e.preventDefault(); };
  svg.onblur = selesai;
}
/** Baris baca memesan tinggi nilai yang paling panjang, jadi tata letak tidak bergeser waktu nilainya muncul dan hilang. */
function pesanTinggi(baca, contoh) { baca.style.minHeight = ''; let t = 0; for (const isi of contoh) { baca.innerHTML = isi; t = Math.max(t, baca.offsetHeight); } baca.style.minHeight = t ? t + 'px' : ''; }
const kotakWarna = w => `<i style="background:${w}"></i>`;

/**
 * Deret waktu. seri: [{ nama, warna, titik: [[hari, nilai, lo68, hi68, lo95, hi95]], jenis: 'garis'|'tangga'|'batang', putus, isi, bulat, pita, celah, warnaPlus, kiri, balik, teks }]
 * c: { teks, sumbu, sumbuKiri, tanggal, ref: [nilai, nama], pita: [lo, hi], nol, min, max, batas, awal, tinggi, toleransi, label }
 */
export function deret(host, c) {
  const S = c.seri.filter(s => s.titik.length > 1);
  if (!S.length) { host.innerHTML = '<div class="wl-kosong"><b>Belum ada data untuk periode ini.</b></div>'; return; }
  host.innerHTML = '<div class="wl-baca" aria-live="off"></div><div class="wl-svg"></div>';
  const baca = host.firstChild, kotak = host.lastChild, tanggal = c.tanggal || hariTgl, tol = c.toleransi || 45, teks = c.teks || (v => num(v, 2)), sumbu = c.sumbu || ((v, d) => num(v, d));
  const hariSemua = [...new Set(S.flatMap(s => s.titik.map(p => p[0])))].sort((a, b) => a - b).map(d => [d]);

  pasangLukis(host, kotak, lebar => {
    let pilih = null;
    const T = c.tinggi || (lebar < 560 ? 220 : 280), at = 10, bw = 24, ph = T - at - bw, dua = S.some(s => s.kiri);
    let d0 = hariSemua[0][0], d1 = hariSemua.at(-1)[0];
    const btg = S.find(s => s.jenis === 'batang'); if (btg) { const j = (d1 - d0) / btg.titik.length / 1.6; d0 -= j; d1 += j; }
    const skala = (grup, utama) => {
      const v = grup.flatMap(s => s.titik.flatMap(p => s.pita ? p.slice(1).filter(ada) : [p[1]]));
      if (utama) { if (c.nol || grup.some(s => s.jenis === 'batang')) v.push(0); if (c.pita) v.push(...c.pita); if (c.ref) v.push(c.ref[0]); if (c.min != null) v.push(c.min); if (c.max != null) v.push(c.max); }
      let mn = Math.min(...v), mx = Math.max(...v); const j = (mx - mn) * 0.07 || Math.abs(mx) * 0.02 || 1; mn = c.min != null && utama && mn >= c.min ? mn : mn - j; mx += j;
      const L = langkahSumbu(mn, mx), bal = grup.some(s => s.balik); return { mn, mx, L, y: v2 => bal ? at + ph * (v2 - mn) / (mx - mn) : at + ph * (mx - v2) / (mx - mn) };
    };
    const kanan = skala(S.filter(s => !s.kiri), true), kiri = dua ? skala(S.filter(s => s.kiri), false) : null;
    const tk = v => sumbu(v, kanan.L.desimal), ti = v => (c.sumbuKiri || sumbu)(v, kiri.L.desimal);
    const mr = Math.ceil(Math.max(...kanan.L.nilai.map(v => lebarTeks(tk(v))))) + 10, ml = dua ? Math.ceil(Math.max(...kiri.L.nilai.map(v => lebarTeks(ti(v))))) + 10 : 2, pw = lebar - mr - ml;
    const x = d => ml + 4 + (pw - 8) * (d - d0) / (d1 - d0 || 1), Y = s => (s.kiri ? kiri : kanan).y, wk = S.find(s => !s.kiri), wi = S.find(s => s.kiri);
    let o = '';
    if (c.pita) o += `<rect x="${ml}" width="${pw}" y="${kanan.y(c.pita[1])}" height="${Math.abs(kanan.y(c.pita[0]) - kanan.y(c.pita[1]))}" style="fill:var(--wl-utama);opacity:.1"/>`;
    const grid = dua ? kiri : kanan;
    for (const v of grid.L.nilai) o += `<line x1="${ml}" x2="${ml + pw}" y1="${grid.y(v)}" y2="${grid.y(v)}" class="kisi${v === 0 ? ' nol' : ''}"/>`;
    for (const v of kanan.L.nilai) o += `<text x="${lebar - 1}" y="${kanan.y(v) + 4}" text-anchor="end"${dua ? ` style="fill:${wk.warna}"` : ''}>${tk(v)}</text>`;
    if (dua) for (const v of kiri.L.nilai) o += `<text x="1" y="${kiri.y(v) + 4}" style="fill:${wi.warna}">${ti(v)}</text>`;
    for (const [d, l] of tandaWaktu(d0, d1, pw)) { const p = x(d), s = lebarTeks(l) / 2; o += `<text x="${Math.max(ml + s, Math.min(ml + pw - s, p))}" y="${T - 6}" text-anchor="middle">${l}</text>`; }
    if (c.batas) o += `<line x1="${x(c.batas)}" x2="${x(c.batas)}" y1="${at}" y2="${at + ph}" class="dm-batas"/>`;
    if (c.ref) o += `<line x1="${ml}" x2="${ml + pw}" y1="${kanan.y(c.ref[0])}" y2="${kanan.y(c.ref[0])}" class="dm-ref"/>`;
    for (const s of S.slice().reverse()) {
      const y = Y(s), P = s.titik;
      if (s.pita) for (const [i, j, op] of [[4, 5, .12], [2, 3, .2]]) o += `<path d="M${P.map(p => `${x(p[0]).toFixed(1)},${y(p[j]).toFixed(1)}`).join('L')}L${P.slice().reverse().map(p => `${x(p[0]).toFixed(1)},${y(p[i]).toFixed(1)}`).join('L')}Z" style="fill:${s.warna};opacity:${op}"/>`;
      if (s.jenis === 'batang') {
        const lb = Math.max(2, Math.min(34, (pw - 8) / ((d1 - d0) / Math.max(1, (P.at(-1)[0] - P[0][0]) / (P.length - 1))) * 0.66)), y0 = y(0);
        o += P.map(p => { const yy = y(p[1]); return `<rect x="${(x(p[0]) - lb / 2).toFixed(1)}" width="${lb.toFixed(1)}" y="${Math.min(yy, y0).toFixed(1)}" height="${Math.max(1, Math.abs(yy - y0)).toFixed(1)}" style="fill:${p[1] >= 0 && s.warnaPlus ? s.warnaPlus : s.warna}"/>`; }).join('');
        continue;
      }
      let d = '', sela = '';
      P.forEach((p, i) => { const px = x(p[0]).toFixed(1), py = y(p[1]).toFixed(1); if (!i) d += `M${px},${py}`; else if (s.celah && p[0] - P[i - 1][0] > s.celah) { sela += `M${x(P[i - 1][0]).toFixed(1)},${y(P[i - 1][1]).toFixed(1)}L${px},${py}`; d += `M${px},${py}`; } else d += s.jenis === 'tangga' ? `H${px}V${py}` : `L${px},${py}`; });
      if (s.isi) { const dasar = y(Math.max(kanan.mn, Math.min(kanan.mx, 0))); o += `<path d="${d}L${x(P.at(-1)[0])},${dasar}L${x(P[0][0])},${dasar}Z" style="fill:${s.warna};opacity:.1"/>`; }
      o += `<path d="${d}" fill="none" style="stroke:${s.warna}" stroke-width="${s.putus ? 1.5 : 2}"${s.putus ? ' stroke-dasharray="5 4"' : ''} stroke-linejoin="round"/>`;
      if (sela) o += `<path d="${sela}" fill="none" style="stroke:${s.warna};opacity:.5" stroke-width="1.2" stroke-dasharray="2 4"/>`;
      if (s.bulat) o += P.map(p => `<circle cx="${x(p[0]).toFixed(1)}" cy="${y(p[1]).toFixed(1)}" r="2.6" style="fill:${s.warna}"/>`).join('');
    }
    kotak.innerHTML = `<svg viewBox="0 0 ${lebar} ${T}" width="100%" height="${T}" role="slider" tabindex="0" aria-label="${esc(c.label)}. Panah kiri dan kanan untuk pindah tanggal" aria-valuemin="0" aria-valuemax="${hariSemua.length - 1}">${o}<g class="fokus" visibility="hidden"><line y1="${at}" y2="${at + ph}"/>${S.map(s => `<circle r="3.5" style="fill:${s.warna}"/>`).join('')}</g></svg>`;
    const svg = kotak.firstChild, fokus = svg.querySelector('.fokus'), awal = c.awal ? terdekat(hariSemua, c.awal) : hariSemua.length - 1;
    const adaPita = S.some(s => s.pita);
    const ketRef = c.ref?.[1] ? `<span class="dm-ket-ref">${esc(c.ref[1])}</span>` : '', legenda = S.length > 1 || ketRef ? S.map(s => `<span>${kotakWarna(s.warna)}${esc(s.nama)}</span>`).join('') + ketRef : '';
    const titikDi = d => S.map(s => { const p = s.titik[terdekat(s.titik, d)]; return Math.abs(p[0] - d) <= tol && !(s.lewatPertama && p === s.titik[0]) ? p : null; });
    const bacaan = (d, isi) => `<b>${tanggal(d)}</b>` + S.map((s, k) => isi[k] ? `<span><i style="background:${s.jenis === 'batang' && s.warnaPlus && isi[k][1] >= 0 ? s.warnaPlus : s.warna}"></i>${esc(s.nama)} <b>${(s.teks || teks)(isi[k][1])}</b>${s.pita ? ` (${(s.teks || teks)(isi[k][2])} sampai ${(s.teks || teks)(isi[k][3])})` : ''}</span>` : adaPita ? '' : `<span><i style="background:${s.warna}"></i>${esc(s.nama)} <b>–</b></span>`).join('') + ketRef;
    const tunjuk = i => {
      pilih = i; const j = i ?? awal, d = hariSemua[j][0], isi = titikDi(d);
      baca.innerHTML = bacaan(d, isi); svg.setAttribute('aria-valuenow', j); svg.setAttribute('aria-valuetext', baca.textContent);
      fokus.setAttribute('visibility', i == null ? 'hidden' : 'visible'); if (i == null) { baca.innerHTML = legenda; return; }
      const g = fokus.querySelector('line'); g.setAttribute('x1', x(d)); g.setAttribute('x2', x(d));
      fokus.querySelectorAll('circle').forEach((b, k) => { const p = isi[k]; b.setAttribute('visibility', p ? 'inherit' : 'hidden'); if (p) { b.setAttribute('cx', x(p[0])); b.setAttribute('cy', Y(S[k])(p[1])); } });
    };
    const panjang = s => s.titik.reduce((a, p) => Math.abs(p[1]) > Math.abs(a[1]) ? p : a);
    pesanTinggi(baca, [bacaan(hariSemua.at(-1)[0], S.map(panjang)), ...S.map(s => bacaan(panjang(s)[0], titikDi(panjang(s)[0]))), legenda]);
    const dari = e => { const b = svg.getBoundingClientRect(); tunjuk(terdekat(hariSemua, d0 + ((e.clientX - b.left) / b.width * lebar - ml - 4) / (pw - 8) * (d1 - d0))); };
    pasangTahan(svg, dari, () => tunjuk(null));
    svg.onkeydown = e => { const k = kunciPindah(e, pilih ?? awal, hariSemua.length); if (k != null) tunjuk(k); else if (e.key === 'Escape') tunjuk(null); };
    tunjuk(null);
  });
}

/** Garis per kategori, misalnya kurva imbal hasil per tenor. nilai kosong (null) tidak digambar. c: { kategori, seri: [{ nama, warna, nilai, putus, per }], teks, sumbu, label }. per: keterangan tanggal tiap nilai */
export function kurva(host, c) {
  host.innerHTML = '<div class="wl-baca" aria-live="off"></div><div class="wl-svg"></div>';
  const baca = host.firstChild, kotak = host.lastChild, K = c.kategori, S = c.seri;
  pasangLukis(host, kotak, lebar => {
    let pilih = null;
    const T = c.tinggi || (lebar < 560 ? 220 : 280), at = 20, bw = 24, ph = T - at - bw, v = S.flatMap(s => s.nilai).filter(ada); let mn = Math.min(...v), mx = Math.max(...v); const j = (mx - mn) * 0.12 || 1; mn -= j; mx += j;
    const L = langkahSumbu(mn, mx), mr = Math.ceil(Math.max(...L.nilai.map(n => lebarTeks(c.sumbu(n, L.desimal))))) + 10, pw = lebar - mr, x = i => 24 + (pw - 48) * i / (K.length - 1), y = n => at + ph * (mx - n) / (mx - mn);
    let o = L.nilai.map(n => `<line x1="0" x2="${pw}" y1="${y(n)}" y2="${y(n)}" class="kisi${n === 0 ? ' nol' : ''}"/><text x="${lebar - 1}" y="${y(n) + 4}" text-anchor="end">${c.sumbu(n, L.desimal)}</text>`).join('') + K.map((k, i) => `<text x="${x(i)}" y="${T - 6}" text-anchor="middle">${k}</text>`).join('');
    for (const s of S.slice().reverse()) o += `<path d="${s.nilai.map((n, i) => ada(n) ? `${ada(s.nilai[i - 1]) ? 'L' : 'M'}${x(i)},${y(n)}` : '').join('')}" fill="none" style="stroke:${s.warna}" stroke-width="${s.putus ? 1.5 : 2}"${s.putus ? ' stroke-dasharray="5 4"' : ''} stroke-linejoin="round"/>` + s.nilai.map((n, i) => ada(n) ? `<circle cx="${x(i)}" cy="${y(n)}" r="3" style="fill:${s.warna}"/>` : '').join('');
    kotak.innerHTML = `<svg viewBox="0 0 ${lebar} ${T}" width="100%" height="${T}" role="slider" tabindex="0" aria-label="${esc(c.label)}. Panah kiri dan kanan untuk pindah tenor" aria-valuemin="0" aria-valuemax="${K.length - 1}">${o}<g class="fokus" visibility="hidden"><line y1="${at}" y2="${at + ph}"/></g></svg>`;
    const svg = kotak.firstChild, fokus = svg.querySelector('.fokus'), awal = c.awal ?? K.length - 1;
    const bacaan = n => `<b>${K[n]}</b>` + S.map(s => `<span>${kotakWarna(s.warna)}${esc(s.nama)} <b>${ada(s.nilai[n]) ? c.teks(s.nilai[n]) : '–'}</b>${s.per?.[n] ? `, ${esc(s.per[n])}` : ''}</span>`).join(''), legenda = S.length > 1 ? S.map(s => `<span>${kotakWarna(s.warna)}${esc(s.nama)}</span>`).join('') : '';
    pesanTinggi(baca, [...K.keys()].map(bacaan));
    const tunjuk = i => { pilih = i; const n = i ?? awal; baca.innerHTML = bacaan(n); svg.setAttribute('aria-valuenow', n); svg.setAttribute('aria-valuetext', baca.textContent); fokus.setAttribute('visibility', i == null ? 'hidden' : 'visible'); if (i == null) { baca.innerHTML = legenda; return; } const g = fokus.firstChild; g.setAttribute('x1', x(n)); g.setAttribute('x2', x(n)); };
    const dari = e => { const b = svg.getBoundingClientRect(); tunjuk(Math.max(0, Math.min(K.length - 1, Math.round(((e.clientX - b.left) / b.width * lebar - 24) / (pw - 48) * (K.length - 1))))); };
    pasangTahan(svg, dari, () => tunjuk(null));
    svg.onkeydown = e => { const k = kunciPindah(e, pilih ?? awal, K.length); if (k != null) tunjuk(k); else if (e.key === 'Escape') tunjuk(null); };
    tunjuk(null);
  });
}

/** Menaruh label tanpa saling menimpa. Label yang tidak kebagian tempat dilewati. */
export function penataLabel(batas) {
  const isi = [], garis = [], kena = (a, L) => L.some(b => a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y), tabrak = a => a.x < batas.x || a.y < batas.y || a.x + a.w > batas.x + batas.w || a.y + a.h > batas.y + batas.h || kena(a, isi);
  return {
    tetap(teks, x, y, w) { isi.push({ x, y, w, h: 16 }); return `<text x="${x + 2}" y="${y + 12}">${esc(teks)}</text>`; },
    /** Garis penghubung dihindari selama masih ada tempat lain. */
    hindari(x1, y1, x2, y2) { const n = Math.ceil(Math.hypot(x2 - x1, y2 - y1) / 4); for (let i = 0; i <= n; i++) garis.push({ x: x1 + (x2 - x1) * i / n - 1, y: y1 + (y2 - y1) * i / n - 1, w: 2, h: 2 }); },
    halangi: (x, y, r) => { isi.push({ x: x - r, y: y - r, w: 2 * r, h: 2 * r }); },
    taruh(teks, x, y, jarak = 8, u = 11) {
      const w = lebarTeks(teks, u) + 4, h = u + 4;
      for (const longgar of [false, true]) for (const [dx, dy] of [[jarak, -h / 2], [-jarak - w, -h / 2], [-w / 2, -jarak - h], [-w / 2, jarak], [jarak, -jarak - h / 2], [-jarak - w, -jarak - h / 2], [jarak, jarak - h / 2], [-jarak - w, jarak - h / 2]]) { const a = { x: x + dx, y: y + dy, w, h }; if (!tabrak(a) && (longgar || !kena(a, garis))) { isi.push(a); return `<text x="${(a.x + 2).toFixed(1)}" y="${(a.y + h - 4).toFixed(1)}">${esc(teks)}</text>`; } }
      return '';
    },
  };
}

/** Peta pertumbuhan dan inflasi. c: { titik: [{ nama, x, y }], batas: [x, y], sudut: [kiriAtas, kananAtas, kiriBawah, kananBawah], label } */
export function kuadran(host, c) {
  host.innerHTML = '<div class="wl-baca"></div><div class="wl-svg"></div>';
  const baca = host.firstChild, kotak = host.lastChild, P = c.titik;
  pasangLukis(host, kotak, lebar => {
    let pilih = null;
    const T = lebar < 560 ? 250 : 300, at = 6, bw = 24, mr = 38, pw = lebar - mr, ph = T - at - bw, rentang = (k, b, sela = 0.16) => { const v = [...P.map(p => p[k]), b], a = Math.min(...v), z = Math.max(...v), j = (z - a) * sela; return [a - j, z + j]; };
    const [x0, x1] = rentang('x', c.batas[0]), [y0, y1] = rentang('y', c.batas[1], lebar < 560 ? 0.26 : 0.16), x = v => pw * (v - x0) / (x1 - x0), y = v => at + ph * (y1 - v) / (y1 - y0), bx = x(c.batas[0]), by = y(c.batas[1]);
    const Lx = langkahSumbu(x0, x1, lebar < 560 ? 3 : 5), Ly = langkahSumbu(y0, y1), lab = penataLabel({ x: 0, y: at, w: pw, h: ph });
    let o = `<rect x="${bx}" y="${by}" width="${pw - bx}" height="${at + ph - by}" style="fill:var(--wl-naik);opacity:.08"/>` + Ly.nilai.map(v => `<line x1="0" x2="${pw}" y1="${y(v)}" y2="${y(v)}" class="kisi"/><text x="${lebar - 1}" y="${y(v) + 4}" text-anchor="end">${num(v, Ly.desimal)}%</text>`).join('') + Lx.nilai.filter(v => x(v) > 16 && x(v) < pw - 16).map(v => `<text x="${x(v)}" y="${T - 6}" text-anchor="middle">${num(v, Lx.desimal)}%</text>`).join('');
    o += `<line x1="${bx}" x2="${bx}" y1="${at}" y2="${at + ph}" class="kisi nol"/><line x1="0" x2="${pw}" y1="${by}" y2="${by}" class="kisi nol"/>`;
    // Label kiri yang melewati garis batas dipecah menjadi dua baris.
    const sudut = c.sudut.map((t, i) => { const kn = i % 2, bawah = i > 1, w = lebarTeks(t) + 6, L = !kn && w > bx - 8 && t.includes(', ') ? t.split(/(?<=,) /) : [t]; return L.length === 1 && w > pw / 2 - 6 ? '' : L.map((u, k) => { const lw = lebarTeks(u) + 6; return lab.tetap(u, kn ? pw - lw - 4 : 4, bawah ? at + ph - 19 - 14 * (L.length - 1 - k) : at + 3 + 14 * k, lw); }).join('').replaceAll('<text ', `<text class="dm-sudut${kn ? '' : ' kiri'}" `); }).join('');
    P.forEach((p, i) => { lab.halangi(x(p.x), y(p.y), 5); if (i) lab.hindari(x(P[i - 1].x), y(P[i - 1].y), x(p.x), y(p.y)); });
    lab.hindari(bx, at, bx, at + ph); lab.hindari(0, by, pw, by);
    const teks = [], n = P.length - 1; for (const i of [n, 0, ...P.keys()]) { if (teks[i] === undefined) teks[i] = lab.taruh(P[i].nama, x(P[i].x), y(P[i].y), i === n ? 13 : 8); }
    o += `${sudut}<path d="M${P.map(p => `${x(p.x)},${y(p.y)}`).join('L')}" fill="none" style="stroke:var(--wl-redup);opacity:.6" stroke-width="1.3"/>` + P.map((p, i) => `<circle cx="${x(p.x)}" cy="${y(p.y)}" r="${i === n ? 5.5 : 3.5}" style="fill:var(--${i === n ? 'wl-utama' : 'wl-redup'})"/>`).join('') + teks.join('').replaceAll('<text ', '<text class="dm-titik" ') + '<circle class="dm-lingkar" r="9" fill="none"/>';
    kotak.innerHTML = `<svg viewBox="0 0 ${lebar} ${T}" width="100%" height="${T}" role="slider" tabindex="0" aria-label="${esc(c.label)}. Panah kiri dan kanan untuk pindah kuartal" aria-valuemin="0" aria-valuemax="${n}">${o}</svg>`;
    const svg = kotak.firstChild, ring = svg.querySelector('.dm-lingkar');
    const bacaan = p => `<b>${p.nama}</b><span>PDB <b>${num(p.x, 2)}%</b></span><span>Inflasi <b>${num(p.y, 2)}%</b></span>`;
    pesanTinggi(baca, P.map(bacaan));
    const tunjuk = i => { pilih = i; const j = i ?? n, p = P[j]; baca.innerHTML = bacaan(p); svg.setAttribute('aria-valuenow', j); svg.setAttribute('aria-valuetext', baca.textContent); ring.setAttribute('visibility', i == null ? 'hidden' : 'visible'); if (i == null) { baca.innerHTML = ''; return; } ring.setAttribute('cx', x(p.x)); ring.setAttribute('cy', y(p.y)); };
    const dari = e => { const b = svg.getBoundingClientRect(), px = (e.clientX - b.left) / b.width * lebar, py = e.clientY - b.top; let k = 0, m = 1e9; P.forEach((p, i) => { const r = (x(p.x) - px) ** 2 + (y(p.y) - py) ** 2; if (r < m) { m = r; k = i; } }); tunjuk(k); };
    pasangTahan(svg, dari, () => tunjuk(null));
    svg.onkeydown = e => { const k = kunciPindah(e, pilih ?? n, P.length); if (k != null) tunjuk(k); else if (e.key === 'Escape') tunjuk(null); };
    tunjuk(null);
  });
}

/**
 * Peta dunia dengan perubahan indeks, gambarnya sama dengan peta di halaman lama. Label dipasang di tempat yang sudah diatur per indeks,
 * dan di layar sempit hanya persennya. Nama, tanggal, penutupan, dan perubahan muncul selama ditahan.
 * titik: [{ nama, pendek, tgl, nilai, v, lon, lat, dx, dy, jangkar }]
 */
export function peta(host, { MP, titik }) {
  const P = [...titik].sort((a, b) => a.lon - b.lon), n = P.length - 1, arah = v => v > 0 ? 'naik' : v < 0 ? 'turun' : 'datar', persen = v => v == null ? '' : tanda(v, 2) + '%';
  const isi = p => `<b>${esc(p.nama)}</b><small>${esc(p.tgl)}</small><p>Penutupan <b>${num(p.nilai, 2)}</b></p><p>Harian <b class="${arah(p.v)}">${persen(p.v) || '–'}</b></p>`;
  host.innerHTML = '<div class="wl-svg dm-peta"></div>';
  const kotak = host.firstChild;
  pasangLukis(host, kotak, lebar => {
    let pilih = null;
    const sk = lebar / MP.W, T = MP.H * sk, penuh = lebar >= 560, u = (penuh ? 12.5 : 10.5) / sk, X = l => (l - MP.lon0) * MP.s, Y = a => (MP.lat0 - a) * MP.s;
    const gambarTitik = p => { const x = X(p.lon), y = Y(p.lat), t = penuh ? `<tspan>${esc(p.pendek)}${p.v == null ? '' : ' '}</tspan>${persen(p.v)}` : persen(p.v) || esc(p.pendek);
      return `<g class="${arah(p.v)}"><circle class="dm-halo" cx="${x}" cy="${y}" r="${7 / sk}"/><circle cx="${x}" cy="${y}" r="${3.6 / sk}"/><text x="${x + p.dx * u}" y="${y + p.dy * u + u * 0.35}" text-anchor="${p.jangkar || 'middle'}" style="font-size:${u}px;stroke-width:${4 / sk}px">${t}</text></g>`; };
    kotak.innerHTML = `<svg viewBox="0 0 ${MP.W} ${MP.H}" width="100%" height="${T}" role="slider" tabindex="0" aria-label="Peta indeks global. Panah kiri dan kanan untuk pindah indeks" aria-valuemin="0" aria-valuemax="${n}"><path class="dm-daratan" d="${MP.d}" stroke-width="${Math.max(2.4, 1.7 / sk)}"/>${P.map(gambarTitik).join('')}</svg><div class="dm-tip" hidden></div>`;
    const svg = kotak.firstChild, tip = kotak.lastChild, G = svg.querySelectorAll('g');
    const tunjuk = i => {
      G[pilih]?.classList.remove('dipilih'); pilih = i; const p = P[i ?? 0];
      svg.setAttribute('aria-valuenow', i ?? 0); svg.setAttribute('aria-valuetext', `${p.nama}, ${p.tgl}, ${num(p.nilai, 2)}, ${persen(p.v) || 'perubahan harian belum ada'}`);
      tip.hidden = i == null; if (i == null) return;
      G[i].classList.add('dipilih'); tip.innerHTML = isi(p);
      const x = X(p.lon) * sk, y = Y(p.lat) * sk, w = tip.offsetWidth, atas = y - tip.offsetHeight - 14;
      tip.style.left = Math.max(0, Math.min(lebar - w, x - w / 2)) + 'px'; tip.style.top = (atas >= 0 ? atas : y + 16) + 'px';
    };
    // Jari memilih indeks terdekat. Tetikus harus benar-benar di dekat titiknya.
    const dari = e => { const b = svg.getBoundingClientRect(); let k = null, m = e.pointerType === 'mouse' ? 30 ** 2 : Infinity; P.forEach((p, i) => { const r = (X(p.lon) * sk - (e.clientX - b.left)) ** 2 + (Y(p.lat) * sk - (e.clientY - b.top)) ** 2; if (r < m) { m = r; k = i; } }); if (k !== pilih) tunjuk(k); };
    pasangTahan(svg, dari, () => tunjuk(null));
    svg.onkeydown = e => { const k = kunciPindah(e, pilih ?? -1, P.length); if (k != null) tunjuk(k); else if (e.key === 'Escape') tunjuk(null); };
    tunjuk(null);
  });
}
