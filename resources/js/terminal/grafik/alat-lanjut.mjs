/**
 * Alat gambar yang bentuknya dihitung dulu, baru dilukis: proyeksi posisi, VWAP berjangkar, profil volume, stabilo, penanda, dan garis banyak titik.
 * Tiap alat menyusun daftar bentuk sederhana, lalu `lukisBentuk` menggambarnya dan `kenaBentuk` mengenali ketukan di atasnya,
 * jadi yang terlihat dan yang bisa dipegang selalu sama. Hitungannya tidak menyentuh kanvas dan diuji di tests/js/alat-lanjut.test.mjs.
 *
 * Bentuk: { g: titik, tutup, putus, w, tebal, alfa } garis, { b: titik, w, alfa, kena } bidang, { s: tulisan, x, y, rata, w, latar } tulisan.
 * Sifat alat: `titik` banyaknya titik (Infinity sampai diselesaikan), `harga` hanya di panel harga, `lengkapi` melengkapi titik sesudah satu ketukan,
 * `ikat` menjaga titik lain saat satu titik ditarik, `pegangan` letak pegangannya kalau tidak di titiknya sendiri, `label` nilai yang ditulis di sumbu harga.
 */
import { teksVolume as satuan } from './pengaturan.mjs';

const koma = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const jepit = (v, a, b) => Math.max(a, Math.min(b, v)), ada = v => v != null && Number.isFinite(v) && v > 0;

/** VWAP dari satu bar sampai bar terakhir: jumlah harga khas kali volume dibagi jumlah volume. Hari tanpa transaksi melanjutkan nilai sebelumnya. */
export function vwapDari(D, i0) {
  const hasil = new Array(D.close.length).fill(null); let pv = 0, v = 0;
  for (let i = jepit(Math.round(i0), 0, D.close.length - 1); i < D.close.length; i++) {
    const c = D.close[i], q = D.vol?.[i]; if (ada(c) && q > 0) { pv += ((ada(D.high[i]) ? D.high[i] : c) + (ada(D.low[i]) ? D.low[i] : c) + c) / 3 * q; v += q; }
    hasil[i] = v > 0 ? pv / v : null;
  }
  return hasil;
}

/**
 * Volume menurut harga di antara dua bar. Volume satu bar dibagi rata ke baris harga yang dilewati rentang tinggi rendahnya.
 * `poc` baris bervolume terbesar, `va` baris terbawah dan teratas yang memuat 70% volume, dihitung meluas dari poc ke sisi yang volumenya lebih besar.
 */
export function profilVolume(D, i0, i1, baris = 24) {
  const a = Math.max(0, Math.round(Math.min(i0, i1))), b = Math.min(D.close.length - 1, Math.round(Math.max(i0, i1))); let lo = Infinity, hi = -Infinity; const isi = [];
  for (let i = a; i <= b; i++) {
    const c = D.close[i], v = D.vol?.[i]; if (!ada(c) || !(v > 0)) continue; const h = ada(D.high[i]) ? D.high[i] : c, l = ada(D.low[i]) ? D.low[i] : c;
    const o = D.kosong?.[i] || !ada(D.open[i]) ? (D.close[i - 1] ?? c) : D.open[i]; isi.push([l, h, v, c >= o]); lo = Math.min(lo, l); hi = Math.max(hi, h);
  }
  if (!isi.length) return null; if (!(hi > lo)) { hi = lo * 1.001; lo *= 0.999; }
  const t = (hi - lo) / baris, naik = new Array(baris).fill(0), turun = new Array(baris).fill(0);
  isi.forEach(([l, h, v, ke]) => {
    const r = ke ? naik : turun, p = jepit(Math.floor((l - lo) / t), 0, baris - 1), q = jepit(Math.ceil((h - lo) / t) - 1, p, baris - 1);
    if (p === q || !(h > l)) { r[p] += v; return; }
    for (let k = p; k <= q; k++) r[k] += v * Math.max(0, Math.min(h, lo + (k + 1) * t) - Math.max(l, lo + k * t)) / (h - l);
  });
  const jumlah = naik.map((v, k) => v + turun[k]), total = jumlah.reduce((s, v) => s + v, 0), poc = jumlah.indexOf(Math.max(...jumlah)); let x = poc, y = poc, dapat = jumlah[poc];
  while (dapat < total * 0.7 && (x > 0 || y < baris - 1)) { const bawah = x > 0 ? jumlah[x - 1] : -1, atas = y < baris - 1 ? jumlah[y + 1] : -1; if (atas >= bawah) dapat += jumlah[++y]; else dapat += jumlah[--x]; }
  return { a, b, lo, hi, t, naik, turun, jumlah, total, poc, va: [x, y], harga: k => lo + (k + 0.5) * t };
}

/** Angka satu posisi: untung dan rugi dalam persen dari harga masuk, dan perbandingannya. */
export function hitungPosisi([masuk, target, stop]) {
  const u = Math.abs(target.p - masuk.p), r = Math.abs(stop.p - masuk.p), pct = v => (masuk.p > 0 ? v / masuk.p * 100 : null);
  return { target: pct(target.p - masuk.p), stop: pct(stop.p - masuk.p), rasio: r > 0 ? u / r : null };
}

const kotak = (x1, y1, x2, y2) => [{ x: x1, y: y1 }, { x: x2, y: y1 }, { x: x2, y: y2 }, { x: x1, y: y2 }];
const persen = v => (v == null ? '' : ` (${v >= 0 ? '+' : '−'}${koma(Math.abs(v), 2)}%)`);

function posisi(arah) {
  return {
    titik: 1, harga: true,
    lengkapi: ([m], { lebar, rentang }) => { const r = Math.min(rentang * 0.12, m.p * 0.5) * arah, i = m.i + Math.max(6, lebar * 0.2); return [m, { i, p: m.p + r * 2 }, { i, p: Math.max(0, m.p - r) }]; },
    ikat(p, k) {
      if (k === 1) p[2].i = p[1].i; if (k === 2) p[1].i = p[2].i;
      if (k > 0) p[k].p = (k === 1 ? arah : -arah) > 0 ? Math.max(p[0].p, p[k].p) : Math.min(p[0].p, p[k].p);
      else [1, 2].forEach(j => { p[j].p = (j === 1 ? arah : -arah) > 0 ? Math.max(p[0].p, p[j].p) : Math.min(p[0].p, p[j].p); });
    },
    bentuk({ P: [M, U, R], g, T, w, teksHarga }) {
      if (!U || !R) return []; const x1 = Math.min(M.x, U.x), x2 = Math.max(M.x, U.x), x = (x1 + x2) / 2, h = hitungPosisi(g.pts), atas = U.y < M.y;
      return [
        { b: kotak(x1, M.y, x2, U.y), w: T.up, alfa: 0.2, kena: true }, { b: kotak(x1, M.y, x2, R.y), w: T.dn, alfa: 0.2, kena: true }, { g: [{ x: x1, y: M.y }, { x: x2, y: M.y }], w },
        { s: `Target ${teksHarga(g.pts[1].p)}${persen(h.target)}`, x, y: U.y + (atas ? -11 : 11), rata: 'center', latar: T.up }, { s: `Stop ${teksHarga(g.pts[2].p)}${persen(h.stop)}`, x, y: R.y + (atas ? 11 : -11), rata: 'center', latar: T.dn },
        { s: `Rasio ${h.rasio == null ? '–' : koma(h.rasio, 2)}`, x, y: M.y, rata: 'center', latar: w },
      ];
    },
  };
}

/** Penanda panah satu ketukan; ujungnya di titik yang dipilih. */
const tandaPanah = (dx, dy) => ({
  titik: 1,
  bentuk({ P: [A], w, tebal }) { const s = 5 + tebal * 1.6, k = (m, n) => ({ x: A.x - dx * m - dy * n, y: A.y - dy * m + dx * n }); return [{ b: [k(0, 0), k(s * 1.5, s), k(s * 1.5, s * 0.42), k(s * 3.2, s * 0.42), k(s * 3.2, -s * 0.42), k(s * 1.5, -s * 0.42), k(s * 1.5, -s)], w, alfa: 1, kena: true }]; },
});

const ujungPanah = (a, b, r) => { const s = Math.atan2(b.y - a.y, b.x - a.x); return [0.45, -0.45].map(d => ({ x: b.x - r * Math.cos(s - d), y: b.y - r * Math.sin(s - d) })); };
const lingkaran = (A, r, n = 72) => Array.from({ length: n }, (_, k) => ({ x: A.x + r * Math.cos(k / n * 2 * Math.PI), y: A.y + r * Math.sin(k / n * 2 * Math.PI) }));

export const LANJUT = {
  long: { nama: 'Posisi beli', ...posisi(1) },
  short: { nama: 'Posisi jual', ...posisi(-1) },
  avwap: {
    nama: 'VWAP dari titik', titik: 1, harga: true,
    pegangan: ({ g, data, xAt, yAt }) => { const i = jepit(Math.round(g.pts[0].i), 0, data.close.length - 1), v = vwapDari(data, i)[i]; return [{ x: xAt(i), y: yAt(v ?? g.pts[0].p) }]; },
    label: ({ g, data }) => vwapDari(data, g.pts[0].i).at(-1),
    bentuk({ g, data, xAt, yAt, w, a, b, H: [M] }) { const v = vwapDari(data, g.pts[0].i), d = []; for (let i = Math.max(0, a - 1); i <= Math.min(v.length - 1, b + 1); i++) if (v[i] != null) d.push({ x: xAt(i), y: yAt(v[i]) }); return [{ g: d, w }, { b: lingkaran(M, 3, 16), w, alfa: 1 }]; },
  },
  frvp: {
    nama: 'Profil volume rentang', harga: true,
    bentuk({ g, data, xAt, yAt, w, T, teksHarga, satuanVolume }) {
      const v = profilVolume(data, g.pts[0].i, g.pts[1].i); if (!v) return [];
      const x1 = xAt(v.a), x2 = Math.max(x1 + 2, xAt(v.b)), y1 = yAt(v.hi), y2 = yAt(v.lo), mx = v.jumlah[v.poc], hasil = [{ b: kotak(x1, y1, x2, y2), w, alfa: 0.05, kena: true }];
      v.jumlah.forEach((q, k) => {
        if (!q) return; const ya = yAt(v.lo + (k + 1) * v.t) + 0.5, yb = yAt(v.lo + k * v.t) - 0.5, l = (x2 - x1) * 0.5 * q / mx, xn = x1 + l * v.naik[k] / q, alfa = k >= v.va[0] && k <= v.va[1] ? 0.62 : 0.28;
        hasil.push({ b: kotak(x1, ya, xn, yb), w: T.up, alfa }, { b: kotak(xn, ya, x1 + l, yb), w: T.dn, alfa });
      });
      const yp = yAt(v.harga(v.poc)); [y1, y2].forEach(y => hasil.push({ g: [{ x: x1, y }, { x: x2, y }], w, tebal: 1, alfa: 0.5 }));
      [v.lo + v.va[0] * v.t, v.lo + (v.va[1] + 1) * v.t].forEach(p => hasil.push({ g: [{ x: x1, y: yAt(p) }, { x: x2, y: yAt(p) }], w, tebal: 1, putus: [3, 3] }));
      hasil.push({ g: [{ x: x1, y: yp }, { x: x2, y: yp }], w, tebal: 1.8 }, { s: `POC ${teksHarga(v.harga(v.poc))}`, x: x2, y: yp - 9, rata: 'right', w }, { s: `Vol ${satuan(v.total)} ${satuanVolume}`, x: x2, y: y2 + 10, rata: 'right', w });
      return hasil;
    },
  },
  daterange: {
    nama: 'Rentang tanggal',
    bentuk({ P: [A, B], g, data, panel, w, satuanVolume }) {
      const i0 = Math.round(Math.min(g.pts[0].i, g.pts[1].i)), i1 = Math.round(Math.max(g.pts[0].i, g.pts[1].i)), y = (A.y + B.y) / 2, D = data.dates, hari = D[i0] && D[i1] ? Math.round((Date.parse(D[i1]) - Date.parse(D[i0])) / 864e5) : null; let v = 0;
      for (let i = Math.max(0, i0 + 1); i <= Math.min(data.close.length - 1, i1); i++) v += data.vol?.[i] || 0; const L = { x: Math.min(A.x, B.x), y }, K = { x: Math.max(A.x, B.x), y }, u = K.x - L.x > 14 ? ujungPanah(L, K, 7) : null;
      return [{ b: kotak(L.x, panel.top, K.x, panel.top + panel.h), w, alfa: 0.12, kena: true }, ...[L.x, K.x].map(x => ({ g: [{ x, y: panel.top }, { x, y: panel.top + panel.h }], w, tebal: 1 })), { g: [L, K], w, tebal: 1.2 }, ...(u ? [{ g: [u[0], K, u[1]], w, tebal: 1.2 }] : []),
        { s: `${i1 - i0} bar${hari == null ? '' : `, ${hari} hari`}${v ? `, vol ${satuan(v)} ${satuanVolume}` : ''}`, x: (L.x + K.x) / 2, y: y - 13, rata: 'center', latar: w }];
    },
  },
  highlighter: { nama: 'Stabilo', kuas: true, bentuk: ({ P, w, tebal }) => [{ g: P, w, tebal: 8 + tebal * 4, alfa: 0.32 }] },
  marker: {
    nama: 'Panah tebal',
    bentuk({ P: [A, B], w, tebal }) { const r = Math.hypot(B.x - A.x, B.y - A.y); if (r < 4) return []; const u = { x: (B.x - A.x) / r, y: (B.y - A.y) / r }, l = 2 + tebal * 1.7, q = Math.min(r * 0.6, l * 3.4), k = (m, n) => ({ x: A.x + u.x * m - u.y * n, y: A.y + u.y * m + u.x * n }); return [{ b: [k(0, l * 0.35), k(r - q, l), k(r - q, l * 2.1), B, k(r - q, -l * 2.1), k(r - q, -l), k(0, -l * 0.35)], w, alfa: 0.9, kena: true }]; },
  },
  markup: { nama: 'Panah naik', ...tandaPanah(0, -1) }, markdown: { nama: 'Panah turun', ...tandaPanah(0, 1) }, markleft: { nama: 'Panah kiri', ...tandaPanah(-1, 0) }, markright: { nama: 'Panah kanan', ...tandaPanah(1, 0) },
  rotrect: { nama: 'Persegi miring', titik: 3, bentuk({ P: [A, B, C], w }) { if (!C) return [{ g: [A, B], w }]; const r = Math.hypot(B.x - A.x, B.y - A.y) || 1, n = { x: -(B.y - A.y) / r, y: (B.x - A.x) / r }, d = (C.x - A.x) * n.x + (C.y - A.y) * n.y, q = [[A, d], [B, d], [B, -d], [A, -d]].map(([z, e]) => ({ x: z.x + n.x * e, y: z.y + n.y * e })); return [{ b: q, w, alfa: 0.12 }, { g: q, w, tutup: true }]; } },
  circle: { nama: 'Lingkaran', bentuk({ P: [A, B], w }) { const q = lingkaran(A, Math.hypot(B.x - A.x, B.y - A.y)); return [{ b: q, w, alfa: 0.12 }, { g: q, w, tutup: true }]; } },
  path: { nama: 'Jalur panah', titik: Infinity, bentuk({ P, w, tebal }) { const n = P.length; if (n < 2) return []; const [a, b] = [P[n - 2], P[n - 1]], hasil = [{ g: P, w }]; if (Math.hypot(b.x - a.x, b.y - a.y) > 3) { const u = ujungPanah(a, b, 8 + tebal * 1.5); hasil.push({ g: [u[0], b, u[1]], w }); } return hasil; } },
  polyline: { nama: 'Garis bersambung', titik: Infinity, bentuk({ P, g, w }) { const n = P.length, [a, z] = [g.pts[0], g.pts[n - 1]], tutup = n > 3 && a.i === z.i && a.p === z.p; return [...(tutup ? [{ b: P, w, alfa: 0.12 }] : []), { g: P, w }]; } },
};

/** Kuas dan stabilo: titiknya mengikuti gerakan penunjuk. */
export const KUAS = new Set(['brush', ...Object.keys(LANJUT).filter(k => LANJUT[k].kuas)]);

function siapkan(alat, g) {
  const { xAt, yAt, kanan, panel, T, data, teksHarga, satuanVolume = 'lembar', a = 0, b = data.close.length - 1 } = alat, L = LANJUT[g.type], h = { g, xAt, yAt, kanan, panel, T, data, teksHarga, satuanVolume, a, b, w: g.color || '#e0a940', tebal: g.w || 2, P: g.pts.map(q => ({ x: xAt(q.i), y: yAt(q.p) })) };
  h.H = L.pegangan ? L.pegangan(h) : h.P; return h;
}
export const bentukAlat = (alat, g) => { const h = siapkan(alat, g); return g.pts.length < 2 && ![1, Infinity].includes(LANJUT[g.type].titik) && !LANJUT[g.type].kuas ? [] : LANJUT[g.type].bentuk(h); };
/** Letak pegangan gambar di layar. */
export const pegangan = (alat, g) => (LANJUT[g.type] ? siapkan(alat, g).H : g.pts.map(q => ({ x: alat.xAt(q.i), y: alat.yAt(q.p) })));

/** Warna tulisan yang terbaca di atas `w`. */
const tinta = w => { const h = w?.[0] === '#' ? w : '#888888', [r, g, b] = [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16)); return r * 0.299 + g * 0.587 + b * 0.114 > 140 ? '#07110c' : '#fff'; };

export function lukisBentuk(alat, g) {
  const { ctx, huruf, kanan, panel } = alat, dasar = (g.w || 2) * 0.8, kiri = alat.kiri ?? 0;
  bentukAlat(alat, g).forEach(q => {
    ctx.save(); ctx.globalAlpha = q.alfa ?? 1; ctx.strokeStyle = ctx.fillStyle = q.w ?? '#888888'; ctx.lineJoin = ctx.lineCap = 'round';
    if (q.g?.length || q.b?.length) { const d = q.g ?? q.b; ctx.beginPath(); d.forEach((t, k) => (k ? ctx.lineTo(t.x, t.y) : ctx.moveTo(t.x, t.y))); if (q.b || q.tutup) ctx.closePath(); if (q.b) ctx.fill(); else { ctx.lineWidth = q.tebal ?? dasar; if (q.putus) ctx.setLineDash(q.putus); ctx.stroke(); } }
    if (q.s) {
      ctx.font = huruf(600); ctx.textBaseline = 'middle'; const l = ctx.measureText(q.s).width, lebar = l + (q.latar ? 12 : 0), x0 = jepit(q.rata === 'center' ? q.x - lebar / 2 : q.rata === 'right' ? q.x - lebar : q.x, kiri + 2, Math.max(kiri + 2, kanan - lebar - 2)), y = jepit(q.y, panel.top + 10, panel.top + panel.h - 10); ctx.textAlign = 'left';
      if (q.latar) { ctx.fillStyle = q.latar; ctx.beginPath(); ctx.roundRect(x0, y - 9, lebar, 18, 3); ctx.fill(); ctx.fillStyle = tinta(q.latar); ctx.fillText(q.s, x0 + 6, y + 0.5); } else ctx.fillText(q.s, x0, y);
    }
    ctx.restore();
  });
}

const jarakRuas = (x, y, a, b) => { const dx = b.x - a.x, dy = b.y - a.y, L = dx * dx + dy * dy, t = L ? jepit(((x - a.x) * dx + (y - a.y) * dy) / L, 0, 1) : 0; return Math.hypot(x - a.x - t * dx, y - a.y - t * dy); };
const diDalam = (x, y, d) => { let ya = false; for (let i = 0, j = d.length - 1; i < d.length; j = i++) if (d[i].y > y !== d[j].y > y && x < (d[j].x - d[i].x) * (y - d[i].y) / (d[j].y - d[i].y) + d[i].x) ya = !ya; return ya; };
export function kenaBentuk(alat, g, x, y, tol, terpilih) {
  return bentukAlat(alat, g).some(q => {
    if (q.g) { const t = tol + (q.tebal ?? 2) / 2; return q.g.some((p, k) => k && jarakRuas(x, y, q.g[k - 1], p) <= t) || (q.tutup && q.g.length > 2 && jarakRuas(x, y, q.g.at(-1), q.g[0]) <= t); }
    return q.b && (q.kena || terpilih) && diDalam(x, y, q.b);
  });
}
