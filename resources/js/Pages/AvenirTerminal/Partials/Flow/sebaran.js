/**
 * Tata letak Sankey sebaran net beli dan net jual. Bentuknya sama dengan yang lama; yang berubah hanya skalanya:
 * dua sisi memakai skala yang sama, jadi sisi yang totalnya lebih besar tidak lagi meluber keluar kotak.
 */
const JARAK = 3, TEBAL = 9, LABEL = 46, BANYAK = 8;

export function sebaran(beli, jual, lebar) {
  const L = beli.slice(0, BANYAK), R = jual.slice(0, BANYAK);
  if (!L.length || !R.length) return null;
  const jml = a => a.reduce((s, x) => s + x.nilai, 0), n = Math.max(L.length, R.length);
  const tinggi = Math.max(190, Math.min(420, 34 * n)), skala = (tinggi - JARAK * (n - 1) - 2 * n) / Math.max(jml(L), jml(R));
  const x0 = LABEL, x1 = lebar - LABEL - TEBAL;
  const taruh = (a, x) => { let y = 0; return a.map(b => { const t = Math.max(2, b.nilai * skala), r = { ...b, x, y, t, sisa: b.nilai }; y += t + JARAK; return r; }); };
  const kiri = taruh(L, x0), kanan = taruh(R, x1), pita = [];
  let i = 0, j = 0, yk = kiri[0].y, yn = kanan[0].y;
  while (i < kiri.length && j < kanan.length) {
    const ambil = Math.min(kiri[i].sisa, kanan[j].sisa), t = ambil * skala, a = x0 + TEBAL, b = x1, m = (a + b) / 2, h = Math.max(1, t);
    pita.push({ d: `M${a},${yk}C${m},${yk} ${m},${yn} ${b},${yn}L${b},${yn + h}C${m},${yn + h} ${m},${yk + h} ${a},${yk + h}Z`, dari: kiri[i].kode, ke: kanan[j].kode });
    yk += t; yn += t; kiri[i].sisa -= ambil; kanan[j].sisa -= ambil;
    if (kiri[i].sisa <= 1e-6) { i++; if (kiri[i]) yk = kiri[i].y; }
    if (kanan[j].sisa <= 1e-6) { j++; if (kanan[j]) yn = kanan[j].y; }
  }
  return { tinggi, tebal: TEBAL, kiri, kanan, pita };
}
