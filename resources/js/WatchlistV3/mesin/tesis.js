// Tesis & Forecast: tesis teknikal tiap saham konsensus dan kisaran 10 hari bursa dari analog historis.
// Forecast pada hari `at` hanya memakai kejadian analog yang hasil 10 sesinya sudah diketahui pada hari itu.
import { AMBANG_NILAI, SECTIONS } from '../aturan.js';
import { deret } from '../deret.js';
import { esc, num, pct as persen, rp, sah } from '../format.js';

const H = 10, K = 80, MINI = 60, LEBAR = 1.65;
export const FITUR_ANALOG = ['return 5 sesi', 'return 20 sesi', 'jarak MA20', 'jarak MA60', 'RSI', 'histogram MACD', 'volume', 'ATR', 'posisi 20 sesi'];
const GRUP = new Map(SECTIONS.flatMap(S => S.items.map(F => [F.n, S.n])));
const dec = (x, d = 2) => num(x, d);
const pct = (x, d = 2) => persen(x, d);
const tick = p => p < 200 ? 1 : p < 500 ? 2 : p < 2000 ? 5 : p < 5000 ? 10 : 25;
const bulat = p => { const t = tick(p); return Math.round(p / t) * t; };
const kuantil = (a, q) => { const pos = (a.length - 1) * q, lo = Math.floor(pos), hi = Math.ceil(pos); return a[lo] + (a[hi] - a[lo]) * (pos - lo); };
const gabung = a => a.length <= 1 ? (a[0] || '') : a.slice(0, -1).join(', ') + ' dan ' + a.at(-1);

export function buatTesis(pasar) {
  const { days, e: E, N } = pasar, SER = new Map();
  const seri = t => { if (!SER.has(t)) SER.set(t, deret(E[t])); return SER.get(t); };

  function fitur(s, i) {
    const c = s.c;
    if (i < MINI || !s.live[i] || !(c[i] > 0 && c[i - 5] > 0 && c[i - 20] > 0) || s.ma60[i] == null || s.rsi[i] == null || s.hist[i] == null || s.atr[i] == null) return null;
    const mx = Math.max(...s.h.slice(i - 19, i + 1)), mn = Math.min(...s.l.slice(i - 19, i + 1));
    return [c[i] / c[i - 5] - 1, c[i] / c[i - 20] - 1, c[i] / s.ma20[i] - 1, c[i] / s.ma60[i] - 1, s.rsi[i] / 100, s.hist[i] / c[i], Math.log(Math.max(0.1, Math.min(10, s.vr[i] || 1))), s.atr[i] / c[i], mx > mn ? (c[i] - mn) / (mx - mn) : 0.5];
  }

  /* Bank analog: semua sampel likuid beserta hasil 10 sesi sesudahnya, relatif terhadap rata-rata hari itu. */
  const bank = [];
  for (const t of Object.keys(E)) {
    const e = E[t];
    if (!e.val.some(x => x >= AMBANG_NILAI)) continue;
    const s = seri(t);
    for (let i = MINI; i + H < N; i++) {
      if ((e.val[i] || 0) < AMBANG_NILAI) continue;
      const depan = e.c.slice(i + 1, i + H + 1), x = depan.every(z => z > 0) ? fitur(s, i) : null;
      if (!x) continue;
      bank.push({ t, i, x, fwd: s.c[i + H] / s.c[i] - 1, up: Math.max(...s.h.slice(i + 1, i + H + 1)) / s.c[i] - 1 });
    }
  }
  const harian = new Map();
  for (const r of bank) { const a = harian.get(r.i) || [0, 0]; a[0] += r.fwd; a[1]++; harian.set(r.i, a); }
  for (const r of bank) { const a = harian.get(r.i); r.ex = r.fwd - a[0] / a[1]; }

  const KOLAM = new Map();
  function kolam(at) {
    if (KOLAM.has(at)) return KOLAM.get(at);
    const isi = bank.filter(r => r.i + H <= at), m = FITUR_ANALOG.length, mu = new Array(m).fill(0), sd = new Array(m).fill(0);
    for (const r of isi) for (let k = 0; k < m; k++) mu[k] += r.x[k] / isi.length;
    for (const r of isi) for (let k = 0; k < m; k++) sd[k] += (r.x[k] - mu[k]) ** 2 / isi.length;
    const out = { isi, sd: sd.map(x => Math.sqrt(x) || 1) };
    KOLAM.set(at, out);
    return out;
  }

  const FC = new Map();
  function forecast(t, at) {
    const kunci = t + ':' + at;
    if (FC.has(kunci)) return FC.get(kunci);
    const s = seri(t), q = fitur(s, at), { isi, sd } = kolam(at);
    if (!q || isi.length < K * 3) return null;
    const dekat = isi.map(r => { let d = 0; for (let k = 0; k < q.length; k++) d += ((r.x[k] - q[k]) / sd[k]) ** 2; return { r, d: Math.sqrt(d) + (r.t === t ? -0.15 : 0) }; }).sort((a, b) => a.d - b.d).slice(0, K).map(z => z.r);
    /* Hasil analog diskalakan ke volatilitas saham ini, kisarannya dilebarkan terhadap median. */
    const sk = r => Math.max(0.4, Math.min(2.5, q[7] / r.x[7])), fws = dekat.map(r => r.ex * sk(r)), urut = fws.slice().sort((a, b) => a - b), med = kuantil(urut, 0.5), lebar = p => med + (kuantil(urut, p) - med) * LEBAR;
    const c = s.c[at], out = { n: K, sendiri: dekat.filter(r => r.t === t).length, med, p10: lebar(0.1), p20: lebar(0.2), p80: lebar(0.8), p90: lebar(0.9), pUp: fws.filter(x => x > 0).length / K, ups: dekat.map(r => r.up * sk(r)), fws, analog: dekat.slice(0, 6).map(r => [r.t, days[r.i], r.ex]) };
    out.proj = c * (1 + med); out.lo = c * (1 + out.p20); out.hi = c * (1 + out.p80);
    let f5 = 0;
    for (let j = Math.max(0, at - 4); j <= at; j++) f5 += s.fn[j] || 0;
    const cek = [Math.sign(c - s.ma20[at]) || -1, Math.sign(c - s.ma60[at]) || -1, s.hist[at] > 0 ? 1 : -1, Math.sign(f5)], total = cek.reduce((a, b) => a + b, 0);
    out.cek = cek.filter(x => x > 0).length;
    out.bias = total >= 3 ? 'Bullish' : total <= -3 ? 'Bearish' : 'Netral';
    const setuju = out.bias === 'Bullish' ? (med > 0 && out.pUp >= 0.55 ? 2 : med > 0 ? 1 : 0) : out.bias === 'Bearish' ? (med < 0 && out.pUp <= 0.45 ? 2 : med < 0 ? 1 : 0) : 0;
    out.konviksi = out.bias === 'Netral' ? 'Rendah' : setuju === 2 && Math.abs(total) === 4 ? 'Tinggi' : setuju >= 1 ? 'Sedang' : 'Rendah';
    FC.set(kunci, out);
    return out;
  }

  /* Level dari pivot dan rata-rata bergerak. */
  function level(s, at) {
    const c = s.c[at], a = s.atr[at] || c * 0.02, res = [], sup = [];
    for (let j = Math.max(3, at - 60); j <= at - 2; j++) {
      let H1 = true, L1 = true;
      for (let k = j - 3; k <= Math.min(at, j + 3); k++) { if (k === j) continue; if (s.h[k] > s.h[j]) H1 = false; if (s.l[k] < s.l[j]) L1 = false; }
      if (H1 && s.h[j] > c * 1.003) res.push(s.h[j]);
      if (L1 && s.l[j] < c * 0.997) sup.push(s.l[j]);
    }
    if (s.l[at] < c * 0.997) sup.push(s.l[at]);
    for (const m of [s.ma20[at], s.ma60[at]]) if (m && m < c * 0.997) sup.push(m); else if (m && m > c * 1.003) res.push(m);
    const pilih = (arr, arah) => { const out = []; for (const x of arr.filter(sah).sort((x, y) => arah * (x - y))) { if (!out.length || Math.abs(x - out.at(-1)) >= 0.5 * a) out.push(x); if (out.length === 2) break; } return out; };
    const R = pilih(res, 1), S = pilih(sup, -1);
    while (R.length < 2) R.push((R.length ? R.at(-1) : c) + a * (R.length ? 1 : 1.2));
    while (S.length < 2) S.push((S.length ? S.at(-1) : c) - a * (S.length ? 1 : 1.2));
    return { r1: bulat(R[0]), r2: bulat(R[1]), s1: bulat(S[0]), s2: bulat(S[1]), atr: a };
  }

  function struktur(s, at) {
    const c = s.c[at], m20 = s.ma20[at], m60 = s.ma60[at], naik = m20 > m60;
    if (c > m20 && naik) {
      if (c >= Math.max(...s.h.slice(at - 20, at))) return { k: 'BREAKOUT', d: 'penembusan di atas puncak 20 sesi', t: 'breakout dalam tren naik' };
      if (c / s.c[at - 5] - 1 < 0) return { k: 'PULLBACK', d: 'koreksi terukur dalam tren naik', t: 'pullback dalam tren naik' };
      return { k: 'TREN NAIK', d: 'kelanjutan tren naik', t: 'kelanjutan tren naik' };
    }
    if (c > m20) return { k: 'PEMULIHAN', d: 'upaya pemulihan di atas MA20 saat MA20 masih di bawah MA60', t: 'pemulihan menuju MA60' };
    if (c < m20 && c > m60) return { k: 'KOREKSI', d: 'koreksi di bawah MA20 namun masih di atas MA60', t: 'koreksi yang tertahan MA60' };
    if (c < m20 && c < m60) return { k: 'TREN TURUN', d: 'tekanan di bawah MA20 dan MA60', t: 'pantulan dari tren turun' };
    return { k: 'KONSOLIDASI', d: 'pergerakan mendatar di sekitar rata-rata', t: 'konsolidasi' };
  }

  function ringkas(T) {
    const t = [], a20 = T.c > T.ma20, a60 = T.c > T.ma60, ma = `(Rp${rp(T.ma20)}/Rp${rp(T.ma60)})`, vR = Math.round(T.vr * 100) / 100, k = T.st.k;
    t.push(`${T.sym} ditutup Rp${rp(T.c)} (${pct(T.chg)}) ${T.chg < 0 ? `setelah menguji Rp${rp(T.low)}` : `setelah sempat menyentuh Rp${rp(T.high)}`}.`);
    t.push(`${T.positif.length ? gabung(T.positif.slice(0, 3).map(p => p[0])) + ' menunjukkan' : 'Struktur harga menunjukkan'} ${T.st.d}.`);
    t.push(a20 && a60 ? `Harga masih di atas MA20/60 ${ma}.` : !a20 && !a60 ? `Harga berada di bawah MA20/60 ${ma}.` : `Harga ${a20 ? 'di atas' : 'di bawah'} MA20 (Rp${rp(T.ma20)}) dan ${a60 ? 'di atas' : 'di bawah'} MA60 (Rp${rp(T.ma60)}).`);
    t.push(`Volume ${dec(T.vr)}× dan frekuensi ${dec(T.fr)}× ${vR < 0.7 && T.chg < 0 ? 'belum menunjukkan tekanan jual meluas' : vR >= 1.5 && T.chg < 0 ? 'menandakan tekanan jual yang nyata' : vR >= 1.5 ? 'mengonfirmasi minat beli' : vR < 0.7 ? 'menunjukkan partisipasi yang tipis' : 'masih di kisaran normal'}.`);
    const mac = T.hist > 0 ? `histogram MACD ${T.hist < T.histP ? 'menyusut' : 'melebar'} ke +${dec(T.hist)}` : `histogram MACD ${T.hist > T.histP ? 'masih negatif tetapi menyempit' : 'makin negatif'} ke ${dec(T.hist)}`;
    t.push(`RSI ${dec(T.rsi, 1)}, ${(T.rsi >= 50) !== (T.hist > T.histP) ? 'tetapi' : 'dan'} ${mac}${T.pos < 0.4 ? ' dan candle berakhir di separuh bawah rentangnya' : T.pos > 0.6 ? ' dan candle ditutup dekat puncak rentangnya' : ''}.`);
    t.push(k === 'PULLBACK' || k === 'KOREKSI' ? (T.pos < 0.5 ? 'Pantulan belum terkonfirmasi.' : 'Ada tanda awal pantulan, tetapi perlu penutupan lanjutan.') : k === 'BREAKOUT' ? (T.vr >= 1.2 ? 'Penembusan didukung volume.' : 'Penembusan belum didukung volume yang meyakinkan.') : k === 'TREN TURUN' ? 'Tren utama belum berbalik.' : 'Arah lanjutan menunggu konfirmasi volume.');
    return t.join(' ');
  }
  function outlook(T) {
    const { s1, s2, r1, r2 } = T.lv, f = T.fc, k = T.st.k, pita = `Rp${rp(s1)}–${rp(s1 + tick(s1) * (s1 < 500 ? 5 : 2))}`;
    const naik = f ? ` (analog menyentuh R1 pada ${f.kenaR1}% kasus)` : '';
    if (k === 'BREAKOUT' || k === 'TREN NAIK') return `Selama bertahan di atas ${pita}, jalur lanjutan mengarah ke Rp${rp(r1)}–${rp(r2)}${naik}. Penutupan di bawah Rp${rp(s2)} membatalkan skenario ${T.st.t}${f ? `; analog yang berakhir di bawahnya ${f.bawahS2}%` : ''}.`;
    return `Uji ${pita} dulu. Jika bertahan, pemulihan berpeluang menguji Rp${rp(r1)}–${rp(r2)}${naik}. Jika jebol, pantau Rp${rp(s2)}; penutupan di bawahnya melemahkan tesis ${T.st.t}${f ? ` (analog yang berakhir di bawahnya ${f.bawahS2}%)` : ''}.`;
  }
  function pendukung(T) {
    const a = T.positif.map(([n, g]) => `Screener <b>${esc(n)}</b> (${esc(g)})`);
    if (T.c > T.ma20 && T.ma20 > T.ma60) a.push('MA20 di atas MA60, tren menengah masih naik');
    if (T.rsi >= 50 && T.rsi <= 70) a.push(`RSI ${dec(T.rsi, 1)} di zona sehat, belum jenuh beli`);
    if (T.hist > 0) a.push('MACD masih di atas garis sinyal');
    if (T.fn5 > 0) a.push('Asing mencatat net beli selama 5 sesi terakhir');
    if (sah(T.bo) && T.bo > 30) a.push(`Antrean beli lebih tebal (bid-offer ${dec(T.bo, 1)})`);
    if (T.vr < 0.7 && T.chg < 0) a.push('Koreksi terjadi dengan volume tipis');
    return a;
  }
  function risiko(T) {
    const a = T.peringatan.map(n => `Peringatan <b>${esc(n)}</b>`), jauh = T.ma20 ? 100 * (T.c / T.ma20 - 1) : 0;
    if (T.hist > 0 && T.hist < T.histP) a.push('Momentum MACD melemah (histogram menyusut)');
    if (T.hist <= 0) a.push('MACD di bawah garis sinyal');
    if (T.rsi > 70) a.push(`RSI ${dec(T.rsi, 1)} sudah jenuh beli`);
    if (T.c < T.ma20) a.push('Harga di bawah MA20');
    if (T.fn5 < 0) a.push('Asing mencatat net jual selama 5 sesi terakhir');
    if (T.pos < 0.4) a.push('Candle ditutup di separuh bawah rentang harian');
    if (T.fc?.konviksi === 'Rendah') a.push('Sebaran hasil analog lebar, keyakinan forecast rendah');
    if (jauh > 8) a.push(`Harga ${dec(jauh, 1)}% di atas MA20, rawan mean reversion`);
    return a;
  }

  /** Tesis lengkap satu saham konsensus pada sesi `at`, siap ditampilkan. */
  function susun(item, at) {
    const t = item.symbol, s = seri(t), c = s.c[at], prev = s.c[at - 1], hl = s.h[at] - s.l[at], f = forecast(t, at), lv = level(s, at), real = at + H < N && E[t].c[at + H] > 0 ? E[t].c[at + H] : null;
    if (s.ma20[at] == null || s.ma60[at] == null) return null;
    const T = {
      sym: t, name: s.name, date: days[at], c, chg: prev ? 100 * (c / prev - 1) : 0, pos: hl > 0 ? (c - s.l[at]) / hl : 0.5, hist: s.hist[at], histP: s.hist[at - 1], rsi: s.rsi[at], vr: s.vr[at] || 0, fr: s.fr[at] || 0,
      fn5: s.fn.slice(at - 4, at + 1).reduce((a, b) => a + (b || 0), 0), bo: E[t].bo?.[at] ?? null, lv, st: struktur(s, at), net: item.net, entryDate: item.entryDate, age: item.age, positif: item.positive.map(n => [n, GRUP.get(n)]), peringatan: item.warnings,
      ma20: s.ma20[at], ma60: s.ma60[at], low: s.l[at], high: s.h[at], real, fc: null,
    };
    if (f) {
      const kena = (a, b) => Math.round(100 * a.filter(b).length / f.n), { ups, fws, ...sisa } = f;
      T.fc = { ...sisa, kenaR1: kena(ups, x => x >= lv.r1 / c - 1), kenaR2: kena(ups, x => x >= lv.r2 / c - 1), bawahS2: kena(fws, x => x <= lv.s2 / c - 1) };
    }
    T.summary = ringkas(T); T.outlook = outlook(T); T.closing = `Tesis tetap berlaku selama struktur ${T.st.t} bertahan di atas Rp${rp(lv.s2)}.`;
    T.pros = pendukung(T); T.cons = risiko(T);
    return T;
  }

  /** Uji forecast lampau: 30 sesi terakhir yang hasilnya sudah diketahui, per skor minimal. */
  function kalibrasi(minScore, sesi = 30) {
    const akhir = N - 1 - H, awal = Math.max(MINI + 5, akhir - sesi + 1), byC = { Tinggi: [0, 0], Sedang: [0, 0], Rendah: [0, 0] };
    const o = { n: 0, masuk: 0, arahN: 0, arahTepat: 0, selisih: 0, turun: 0 };
    for (let at = awal; at <= akhir; at++) for (const it of pasar.consensus(at, minScore)) {
      const f = forecast(it.symbol, at), real = E[it.symbol].c[at + H], c = seri(it.symbol).c[at];
      if (!f || !(real > 0)) continue;
      o.n++; o.selisih += Math.abs(real / f.proj - 1);
      if (real < c) o.turun++;
      if (real >= f.lo && real <= f.hi) o.masuk++;
      if (f.bias !== 'Netral') { const ok = (f.bias === 'Bullish') === (real > c); o.arahN++; byC[f.konviksi][0]++; if (ok) { o.arahTepat++; byC[f.konviksi][1]++; } }
    }
    return { ...o, dari: days[awal], sampai: days[akhir], perKonviksi: byC };
  }
  return { susun, forecast, kalibrasi, awal: MINI + 5, H };
}
