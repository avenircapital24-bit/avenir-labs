/**
 * Alat lukis grafik Technical: cara menggambar tiap bentuk dan cara mengenali ketukan di atasnya.
 * Titiknya disimpan sebagai { i: indeks bar, p: harga }, jadi gambar ikut bergeser dan menskala bersama grafik.
 * Gambar di panel indikator membawa kunci panelnya di `panel`, dan `p`-nya nilai indikator itu.
 */
import { KUAS, kenaBentuk, LANJUT, lukisBentuk, pegangan } from './alat-lanjut.mjs';
import { teksVolume } from './pengaturan.mjs';

export { KUAS };
export const ALAT = {
  trend: 'Garis tren', ray: 'Sinar', arrow: 'Panah', hline: 'Garis horizontal', hray: 'Sinar horizontal', vline: 'Garis vertikal',
  channel: 'Kanal paralel', pitch: 'Pitchfork', fib: 'Fibonacci retracement', fibext: 'Fibonacci extension',
  rect: 'Persegi panjang', ellipse: 'Elips', tri: 'Segitiga', brush: 'Kuas', text: 'Teks', measure: 'Ukur', range: 'Rentang harga',
  ...Object.fromEntries(Object.entries(LANJUT).map(([k, v]) => [k, v.nama])),
};
/** Banyak titik yang dipasang pemakai; yang tidak disebut butuh dua. */
export const TITIK = { hline: 1, hray: 1, vline: 1, text: 1, brush: 1, channel: 3, pitch: 3, tri: 3, fibext: 3, ...Object.fromEntries(Object.entries(LANJUT).filter(([, v]) => v.titik || v.kuas).map(([k, v]) => [k, v.titik ?? 1])) };
/** Dikelompokkan seperti di bilah alat. */
export const KELOMPOK = [['Garis', ['trend', 'ray', 'arrow', 'hline', 'hray', 'vline', 'channel', 'pitch']], ['Fibonacci', ['fib', 'fibext']], ['Posisi dan volume', ['long', 'short', 'avwap', 'frvp']],
  ['Kuas dan panah', ['brush', 'highlighter', 'marker', 'markup', 'markdown', 'markleft', 'markright']], ['Bentuk', ['rect', 'rotrect', 'circle', 'ellipse', 'tri', 'path', 'polyline']], ['Teks', ['text']], ['Ukur', ['measure', 'range', 'daterange']]];

const FIB = [0, 0.236, 0.382, 0.5, 0.618, 0.786, 1], FIBX = [0, 0.618, 1, 1.272, 1.618, 2, 2.618];
const WARNA_FIB = ['#9aa5b1', '#ff5c72', '#ff9f43', '#22c98d', '#2fb5a5', '#4d9fff', '#9aa5b1'];
const koma = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const levelFib = g => { const [a, b, c] = g.pts, x = g.type === 'fibext'; return (x ? FIBX : FIB).map(f => [f, (x ? (c ?? a).p : a.p) + (b.p - a.p) * f]); };

export function lukisGambar(alat, g, { pilih = false } = {}) {
  const { ctx, xAt, yAt, kanan, panel, T, data, huruf, teksHarga, satuanVolume } = alat, w = g.color || '#e0a940', t = g.type, tebal = (g.w || 2) * 0.8;
  const P = g.pts.map(q => ({ x: xAt(q.i), y: yAt(q.p) })), [A, B, C] = P, dasar = panel.top + panel.h;
  ctx.save(); ctx.strokeStyle = w; ctx.fillStyle = w; ctx.lineWidth = tebal; ctx.lineJoin = 'round'; ctx.lineCap = 'round';
  const garis = (a, b) => { ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke(); };
  const isi = (jalan, alfa = 0.12) => { ctx.beginPath(); jalan(); ctx.closePath(); ctx.globalAlpha = alfa; ctx.fill(); ctx.globalAlpha = 1; };
  const sudut = d => () => d.forEach((q, k) => (k ? ctx.lineTo(q.x, q.y) : ctx.moveTo(q.x, q.y)));
  /** Diperpanjang sampai keluar layar, berapa pun dekatnya kedua titik. */
  const jauh = (a, b) => { const r = Math.hypot(b.x - a.x, b.y - a.y) || 1, k = 8000 / r; return { x: a.x + (b.x - a.x) * k, y: a.y + (b.y - a.y) * k }; };
  if (LANJUT[t]) lukisBentuk(alat, g);
  else if (t === 'hline') garis({ x: 0, y: A.y }, { x: kanan, y: A.y });
  else if (t === 'hray') garis(A, { x: Math.max(kanan, A.x), y: A.y });
  else if (t === 'vline') garis({ x: A.x, y: panel.top }, { x: A.x, y: dasar });
  else if (t === 'brush') { ctx.beginPath(); sudut(P)(); ctx.stroke(); }
  else if (t === 'text') { ctx.font = `600 ${11 + (g.w || 2)}px Inter, system-ui, sans-serif`; ctx.textAlign = 'left'; ctx.textBaseline = 'middle'; ctx.fillText(g.text || '', A.x + 6, A.y); if (pilih) { ctx.globalAlpha = 0.5; ctx.lineWidth = 1; ctx.strokeRect(A.x + 1, A.y - 12, ctx.measureText(g.text || '').width + 10, 24); ctx.globalAlpha = 1; } }
  else if (!B) { /* baru satu titik */ }
  else if (t === 'trend') garis(A, B);
  else if (t === 'ray') garis(A, jauh(A, B));
  else if (t === 'arrow') { garis(A, B); const s = Math.atan2(B.y - A.y, B.x - A.x), r = 7 + tebal * 2; isi(() => { ctx.moveTo(B.x, B.y); ctx.lineTo(B.x - r * Math.cos(s - 0.42), B.y - r * Math.sin(s - 0.42)); ctx.lineTo(B.x - r * Math.cos(s + 0.42), B.y - r * Math.sin(s + 0.42)); }, 1); }
  else if (t === 'rect') { isi(sudut([A, { x: B.x, y: A.y }, B, { x: A.x, y: B.y }])); ctx.strokeRect(Math.min(A.x, B.x), Math.min(A.y, B.y), Math.abs(B.x - A.x), Math.abs(B.y - A.y)); }
  else if (t === 'ellipse') { const bentuk = () => ctx.ellipse((A.x + B.x) / 2, (A.y + B.y) / 2, Math.abs(B.x - A.x) / 2, Math.abs(B.y - A.y) / 2, 0, 0, 7); isi(bentuk); ctx.beginPath(); bentuk(); ctx.stroke(); }
  else if (t === 'measure' || t === 'range') {
    const naik = g.pts[1].p >= g.pts[0].p, x = naik ? T.up : T.dn, x1 = Math.min(A.x, B.x), x2 = Math.max(A.x, B.x), tx = (A.x + B.x) / 2, ty = (A.y + B.y) / 2;
    ctx.fillStyle = ctx.strokeStyle = x; isi(sudut([A, { x: B.x, y: A.y }, B, { x: A.x, y: B.y }]), 0.16); ctx.lineWidth = 1.2;
    const panah = (a, b) => { garis(a, b); const s = Math.atan2(b.y - a.y, b.x - a.x); [0.5, -0.5].forEach(d => garis(b, { x: b.x - 6 * Math.cos(s - d), y: b.y - 6 * Math.sin(s - d) })); };
    if (Math.abs(B.y - A.y) > 8) panah({ x: tx, y: A.y }, { x: tx, y: B.y }); if (t === 'measure' && x2 - x1 > 8) panah({ x: A.x, y: ty }, { x: B.x, y: ty });
    const p0 = g.pts[0].p, d = g.pts[1].p - p0, i0 = Math.round(Math.min(g.pts[0].i, g.pts[1].i)), i1 = Math.round(Math.max(g.pts[0].i, g.pts[1].i)), bar = i1 - i0; let vol = 0; for (let i = Math.max(0, i0 + 1); i <= Math.min(data.vol.length - 1, i1); i++) vol += (!panel.ind && data.vol[i]) || 0;
    // di panel indikator yang ditulis nilai awal dan akhirnya, karena selisih atau persennya tidak selalu berarti di satuan itu
    const tanda = d >= 0 ? '+' : '−', baris = [panel.ind ? `${teksHarga(p0)} → ${teksHarga(p0 + d)}` : `${tanda}${teksHarga(Math.abs(d))}${p0 > 0 ? ` (${tanda}${koma(Math.abs(d / p0) * 100, 2)}%)` : ''}`]; if (bar) baris.push(`${bar} bar${vol ? `, vol ${teksVolume(vol)} ${satuanVolume}` : ''}`);
    ctx.font = huruf(600); const lebar = Math.max(...baris.map(b => ctx.measureText(b).width)) + 16, tinggi = baris.length * 15 + 8, by = naik ? Math.min(A.y, B.y) - tinggi - 6 : Math.max(A.y, B.y) + 6, yy = Math.max(panel.top + 2, Math.min(dasar - tinggi - 2, by)), xx = Math.max(2, Math.min(kanan - lebar - 2, tx - lebar / 2));
    ctx.beginPath(); ctx.roundRect(xx, yy, lebar, tinggi, 4); ctx.fill(); ctx.fillStyle = document.documentElement.dataset.theme === 'light' ? '#fff' : '#07110c'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; baris.forEach((b, k) => ctx.fillText(b, xx + lebar / 2, yy + 12 + k * 15));
  } else if (t === 'fib' || t === 'fibext') {
    if (t === 'fibext' && !C) garis(A, B); else {
      const x1 = t === 'fibext' ? Math.min(B.x, C.x) : Math.min(A.x, B.x), x2 = Math.max(t === 'fibext' ? Math.max(B.x, C.x) + 60 : Math.max(A.x, B.x), x1 + 30), L = levelFib(g).map(([f, v]) => [f, v, yAt(v)]);
      L.forEach(([, , y], k) => { if (!k) return; ctx.globalAlpha = 0.08; ctx.fillStyle = WARNA_FIB[k]; ctx.fillRect(x1, Math.min(y, L[k - 1][2]), x2 - x1, Math.abs(y - L[k - 1][2])); }); ctx.globalAlpha = 1;
      ctx.font = huruf(500); ctx.textBaseline = 'middle'; const kiri = x1 > 96; ctx.textAlign = kiri ? 'right' : 'left';
      let yl = null; L.forEach(([f, v, y], k) => { ctx.strokeStyle = ctx.fillStyle = WARNA_FIB[k]; ctx.lineWidth = Math.max(1, tebal * 0.7); garis({ x: x1, y }, { x: x2, y }); if (yl != null && Math.abs(yl - y) < 11) return; yl = y; ctx.fillText(`${koma(f, 3).replace(/,?0+$/, '')} (${teksHarga(v)})`, kiri ? x1 - 5 : x1 + 5, kiri ? y : y - 7); });
      ctx.strokeStyle = w; ctx.lineWidth = 1; ctx.setLineDash([3, 3]); garis(A, B); if (C) garis(B, C); ctx.setLineDash([]);
    }
  } else if (!C) garis(A, B);
  else if (t === 'tri') { isi(sudut(P)); ctx.beginPath(); sudut(P)(); ctx.closePath(); ctx.stroke(); }
  else if (t === 'channel') { const d = C.y - (A.y + B.y) / 2, a = { x: A.x, y: A.y + d }, b = { x: B.x, y: B.y + d }; isi(sudut([A, B, b, a]), 0.1); garis(A, B); garis(a, b); ctx.setLineDash([4, 4]); ctx.globalAlpha = 0.6; garis({ x: A.x, y: A.y + d / 2 }, { x: B.x, y: B.y + d / 2 }); }
  else if (t === 'pitch') { const m = { x: (B.x + C.x) / 2, y: (B.y + C.y) / 2 }, d = { x: m.x - A.x, y: m.y - A.y }; garis(A, jauh(A, m)); [B, C].forEach(q => garis(q, jauh(q, { x: q.x + d.x, y: q.y + d.y }))); garis(B, C); }
  ctx.restore();
  if (!pilih || t === 'text') return;
  ctx.save(); ctx.lineWidth = 1.6; ctx.strokeStyle = w; ctx.fillStyle = T.bg; (KUAS.has(t) ? [P[0], P.at(-1)] : LANJUT[t] ? pegangan(alat, g) : P).forEach(q => { ctx.beginPath(); ctx.arc(q.x, q.y, g.lock ? 3 : 5, 0, 7); ctx.fill(); ctx.stroke(); }); ctx.restore();
}

const jarakGaris = (x, y, a, b) => { const dx = b.x - a.x, dy = b.y - a.y, L = dx * dx + dy * dy, t = L ? Math.max(0, Math.min(1, ((x - a.x) * dx + (y - a.y) * dy) / L)) : 0; return Math.hypot(x - a.x - t * dx, y - a.y - t * dy); };

/** Gambar teratas di bawah penunjuk: { k, pegang } dengan pegang = titik yang dipegang atau -1. */
export function kenaGambar(alat, daftar, x, y, tol, terpilih = null) {
  const { xAt, yAt, kanan, panel } = alat;
  if (y < panel.top || y > panel.top + panel.h) return null;
  const urut = daftar.map((_, k) => k).reverse(); if (terpilih != null && daftar[terpilih]) urut.unshift(terpilih);
  for (const k of urut) {
    const g = daftar[k], t = g.type; if (g.hide || (g.panel ?? null) !== (panel.kunci ?? null)) continue;
    const P = g.pts.map(q => ({ x: xAt(q.i), y: yAt(q.p) })), [A, B, C] = P, dekat = (a, b) => jarakGaris(x, y, a, b) <= tol;
    if (!KUAS.has(t) && t !== 'text') { const d = LANJUT[t] ? pegangan(alat, g) : P; for (let q = 0; q < d.length; q++) if (Math.hypot(x - d[q].x, y - d[q].y) <= tol + 3) return { k, pegang: q }; }
    if (LANJUT[t]) { if (kenaBentuk(alat, g, x, y, tol, k === terpilih)) return { k, pegang: -1 }; continue; }
    const jauh = (a, b) => { const r = Math.hypot(b.x - a.x, b.y - a.y) || 1; return { x: a.x + (b.x - a.x) * 8000 / r, y: a.y + (b.y - a.y) * 8000 / r }; };
    let kena = false;
    if (t === 'hline') kena = Math.abs(y - A.y) <= tol;
    else if (t === 'hray') kena = Math.abs(y - A.y) <= tol && x >= A.x - tol && x <= kanan;
    else if (t === 'vline') kena = Math.abs(x - A.x) <= tol;
    else if (t === 'text') kena = Math.abs(y - A.y) <= 13 && x >= A.x - 4 && x <= A.x + 16 + (g.text || '').length * (6.2 + (g.w || 2) * 0.6);
    else if (t === 'brush') kena = P.some((q, j) => j && dekat(P[j - 1], q));
    else if (!B) kena = false;
    else if (['rect', 'range', 'measure', 'ellipse'].includes(t)) {
      const x1 = Math.min(A.x, B.x), x2 = Math.max(A.x, B.x), y1 = Math.min(A.y, B.y), y2 = Math.max(A.y, B.y);
      // bagian dalam kotak hanya ikut terpegang kalau sudah dipilih, supaya kotak besar tidak menghalangi geseran
      kena = x >= x1 - tol && x <= x2 + tol && y >= y1 - tol && y <= y2 + tol && (k === terpilih || t === 'measure' || t === 'range' || x < x1 + tol || x > x2 - tol || y < y1 + tol || y > y2 - tol);
    } else if (t === 'ray') kena = dekat(A, jauh(A, B));
    else if (t === 'fib' || t === 'fibext') { const xs = P.map(q => q.x), a = Math.min(...xs) - tol, b = Math.max(...xs) + 60; kena = (x >= a && x <= b && levelFib(g).some(([, v]) => Math.abs(y - yAt(v)) <= tol)) || dekat(A, B); }
    else if (t === 'channel' && C) { const d = C.y - (A.y + B.y) / 2; kena = dekat(A, B) || dekat({ x: A.x, y: A.y + d }, { x: B.x, y: B.y + d }); }
    else if (t === 'pitch' && C) { const m = { x: (B.x + C.x) / 2, y: (B.y + C.y) / 2 }, d = { x: m.x - A.x, y: m.y - A.y }; kena = dekat(A, jauh(A, m)) || [B, C].some(q => dekat(q, jauh(q, { x: q.x + d.x, y: q.y + d.y }))); }
    else if (t === 'tri' && C) kena = dekat(A, B) || dekat(B, C) || dekat(C, A);
    else kena = dekat(A, B);
    if (kena) return { k, pegang: -1 };
  }
  return null;
}
