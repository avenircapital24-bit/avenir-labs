/* ================= DRAFT DI PERANGKAT DAN VERSI SITUS =================
   Waktu tulisan dari situs dibuka, sidik jari barisnya (T.s) dan isi formnya (T.f) ikut disimpan. Dari situ ketahuan
   apakah yang berubah cuma di sini, cuma di situs, atau dua-duanya. Kalau dua-duanya, pemakainya yang memilih,
   dan yang tidak dipilih masuk Versi lengkap dengan judul dan pengaturannya. Berlaku di ketiga form. */
function cap(t) { // sidik jari pendek, cuma buat tahu sama atau beda
  let a = 0xdeadbeef, b = 0x41c6ce57;
  for (const c of String(t)) { const n = c.codePointAt(0); a = Math.imul(a ^ n, 2654435761); b = Math.imul(b ^ n, 1597334677); }
  a = Math.imul(a ^ (a >>> 16), 2246822507) ^ Math.imul(b ^ (b >>> 13), 3266489909);
  b = Math.imul(b ^ (b >>> 16), 2246822507) ^ Math.imul(a ^ (a >>> 13), 3266489909);
  return (4294967296 * (2097151 & b) + (a >>> 0)).toString(36);
}
const KOLOM_BARIS = { title: 'judul', excerpt: 'ringkasan', subtitle: 'ringkasan', content: 'isi', status: 'status', published_at: 'waktu terbit', scheduled_at: 'jadwal', category: 'kategori', cover_image: 'cover', image: 'cover', pdf_path: 'PDF', is_paid: 'akses', is_premium: 'akses', is_featured: 'berita utama', slug: 'alamat', sentiment: 'sentimen', source: 'sumber', source_url: 'link sumber', primary_ticker: 'emiten', badge: 'badge', ticker: 'ticker', sector: 'sektor', recommendation: 'rekomendasi', target_price: 'target harga', upside: 'upside', report_type: 'tipe laporan', format_type: 'format', seo_title: 'SEO', meta_description: 'SEO', seo_keywords: 'SEO', canonical_url: 'SEO', og_title: 'SEO', og_description: 'SEO', og_image: 'SEO', schema_type: 'SEO', seo_manual: 'SEO' };
function nilaiBaris(d, k) { // supaya 1, "1", dan true tidak dianggap beda
  const x = d[k];
  if (x === null || x === undefined || x === '') return '';
  if (/^is_/.test(k)) return +x || x === true ? '1' : '0';
  if (/_at$/.test(k)) return waktuDb(x);
  if (k === 'seo_manual') { try { return (typeof x === 'string' ? JSON.parse(x) : x).slice().sort().join(); } catch { return ''; } }
  return String(x);
}
const capBaris = d => Object.fromEntries(Object.keys(KOLOM_BARIS).filter(k => k in d).map(k => [k, cap(nilaiBaris(d, k))]));
function isianUtuh(p) { const x = isiForm(p); return { f: x.f, e: x.e, sm: slugManual }; }
function capForm(p) {
  const { f, e } = isiForm(p), T = dataTerbit(p) || {}, out = { isi: cap(e ? e.html + (e.raw ? 1 : 0) : ''), cover: cap(T.cover || ''), pdf: cap(T.pdf || '') };
  for (const id in f) if (!id.endsWith('-terbit')) out[id] = cap(f[id]);
  return out;
}
const adaFile = p => all('.drop input', FORM[p]).some(i => i.files.length);
function yangDiubah(p) { // id isian yang berubah sejak tulisannya dibuka
  const T = dataTerbit(p), a = (T && T.f) || {}, b = capForm(p);
  return [...new Set([...Object.keys(a), ...Object.keys(b)])].filter(k => a[k] !== b[k]);
}
function adaUbahan(p) {
  const T = dataTerbit(p), x = isiForm(p);
  return adaFile(p) || (T && T.f ? yangDiubah(p).length > 0 : !!x.e || Object.keys(x.f).length > 0);
}
function bedaSitus(p, d) { // nama kolom yang berubah di situs sejak dibuka di sini
  const T = dataTerbit(p), baru = capBaris(d);
  if (!T || !T.s) return ['isinya'];
  return uniq(Object.keys(baru).filter(k => (T.s[k] || cap('')) !== baru[k]).map(k => KOLOM_BARIS[k]));
}
const idTerbit = p => { const T = dataTerbit(p); return T && T.id !== '' && T.id !== undefined && T.id !== null ? String(T.id) : ''; };

/* Versi lengkap: isi tulisan, judul, dan semua pengaturannya */
function simpanUtuh(p, label) {
  const u = isianUtuh(p);
  if (!u.e && !Object.keys(u.f).length) return false;
  return simpanVersi(p, { h: ED[p].get(), n: ED[p].count(), raw: ED[p].isRaw(), utuh: { f: u.f, sm: u.sm } }, label);
}
function simpanBaris(p, d, label) { // versi situs yang tidak dipilih
  const { content, structured_data, ...baris } = d, h = String(content || '');
  if (structured_data && String(nilaiBaris(d, 'seo_manual')).includes('structured_data')) baris.structured_data = structured_data;
  return simpanVersi(p, { h, n: wordsIn(new DOMParser().parseFromString(h, 'text/html').body), raw: false, t: String(d.title || ''), utuh: { baris } }, label);
}
const alamatTulisan = p => { // alamat halaman ikut tulisan yang sedang terbuka
  if (p !== page) return;
  const id = idTerbit(p);
  ruteTerakhir = id && `${p}/${id}`;
  tulisAlamat(`#${JENIS[p]}${id ? '/' + encodeURIComponent(id) : ''}`);
  judulHalaman();
};
const adaDi = (ok, apa) => ok ? `${apa} ada di Tinjau, Versi.` : `${apa} cuma bisa dikembalikan dari sini, karena penyimpanan perangkat ini penuh atau diblokir.`;
function pasangUtuh(p, u) { // u: { f, e, sm }
  kosongkan(p);
  apply({ f: u.f, e: u.e ? { [p]: u.e } : {}, slugManual: u.sm }, p);
  alamatTulisan(p);
  kotor[p] = true;
  if (p === page) { grow(); refresh(); }
  saveNow(p);
}
function pulihkanUtuh(p, v) {
  if (v.utuh.baris) { isiBaris(p, { ...v.utuh.baris, content: v.h }); alamatTulisan(p); }
  else pasangUtuh(p, { f: v.utuh.f || {}, e: v.h ? { html: v.h, raw: v.raw } : null, sm: v.utuh.sm });
}

const beda = {}; // baris situs yang menunggu dipilih, per form
const lupakanBeda = p => { if (beda[p]) { delete beda[p]; lepasTetap('situs'); } };
function gabungkan(p, d) { // ubahan di sini dipakai, kolom yang tidak disentuh ikut versi situs
  const kini = isianUtuh(p), T0 = dataTerbit(p), ubah = yangDiubah(p), file = all('.drop input', FORM[p]).map(i => [i, i.files]);
  isiBaris(p, d);
  const T = dataTerbit(p), baru = isianUtuh(p), f = { ...baru.f };
  let sm = baru.sm;
  ubah.forEach(id => { if (/^(?:isi|cover|pdf)$/.test(id)) return; if (id in kini.f) f[id] = kini.f[id]; else delete f[id]; if (/^k-(?:slug|seo5)$/.test(id)) sm = kini.sm; });
  ['cover', 'pdf'].forEach(k => { if (ubah.includes(k)) T[k] = T0[k]; });
  if (ubah.includes('pdf') && T0.pdfHapus) T.pdfHapus = true;
  f[p + '-terbit'] = JSON.stringify(T);
  pasangUtuh(p, { f, e: ubah.includes('isi') ? kini.e : baru.e, sm });
  file.forEach(([i, L]) => { if (L.length) { try { i.files = L; } catch { /* browser lama */ } paintFile(i); } });
  if (p === page) refresh();
}
function tanyaSitus(p) {
  const d = beda[p], K = bedaSitus(p, d), k = K.length > 4 ? [...K.slice(0, 3), 'dan lainnya'] : K;
  toast(`${NAMA_FORM[p]} ini sudah berubah di situs sejak kamu buka di sini (${k.join(', ')}). Ubahanmu di sini belum dikirim, jadi pilih dulu yang dipakai.`, { tetap: true, id: 'situs', aksi: [
    ['Pakai ubahanku', () => { lupakanBeda(p); const ok = simpanBaris(p, d, 'Versi dari situs'); gabungkan(p, d); toast('Ubahanmu dipakai, dan yang nggak kamu ubah ikut versi situs.' + (ok ? ' Versi situsnya ada di Tinjau, Versi.' : ''), { lama: 9000 }); }],
    ['Pakai versi situs', () => { lupakanBeda(p); const lama = isianUtuh(p), ok = simpanUtuh(p, 'Ubahanmu sebelum ambil dari situs'); isiBaris(p, d); toast('Versi situs dipakai. ' + adaDi(ok, 'Ubahanmu'), { lama: 15000, aksi: [['Kembalikan', () => { pasangUtuh(p, lama); toast('Ubahanmu kembali. File PDF dan cover perlu dipilih lagi.'); }]] }); }],
  ] });
}
function samakan(p, d) { // tulisan yang sama dibuka lagi. Jawabannya: 'sama', 'baru', atau 'tanya'
  if (!bedaSitus(p, d).length) { lupakanBeda(p); return 'sama'; }
  if (!adaUbahan(p)) { lupakanBeda(p); isiBaris(p, d); return 'baru'; }
  beda[p] = d;
  tanyaSitus(p);
  return 'tanya';
}
/* Membuka tulisan yang sudah ada dari satu baris database */
function bukaTulisan(p, d) {
  if (!FORM[p] || !d || typeof d !== 'object') return false;
  const id = idTerbit(p);
  if (id && id === String(d.id)) {
    const h = samakan(p, d);
    if (h !== 'tanya') toast(h === 'baru' ? 'Versi terbaru dari situs sudah dibuka.' : adaUbahan(p) ? 'Ubahanmu yang belum dikirim masih ada di sini.' : `${NAMA_FORM[p]}nya terbuka.`);
    return true;
  }
  lupakanBeda(p);
  const ada = adaUbahan(p), lama = ada && isianUtuh(p);
  const ok = ada && simpanUtuh(p, 'Sebelum buka tulisan lain');
  isiBaris(p, d);
  if (ada) toast(`${NAMA_FORM[p]}nya terbuka. ${adaDi(ok, 'Isian sebelumnya')}`, { lama: 15000, aksi: [['Kembalikan', () => { pasangUtuh(p, lama); toast('Isiannya kembali. File PDF dan cover perlu dipilih lagi.'); }]] });
  else toast(`${NAMA_FORM[p]}nya terbuka.`);
  return true;
}
