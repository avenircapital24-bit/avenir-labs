/* ================= SEO OTOMATIS =================
   Semua isian SEO dibuat dari tulisannya sendiri: judul, ringkasan, isi, emiten, sektor, kategori.
   Aturannya: hanya memilih kalimat yang sudah ada, tidak pernah menulis fakta atau angka baru.
   Judul dan slug selalu utuh, deskripsi selalu kalimat utuh, supaya artinya tidak berubah. */
const SITUS = 'https://researchavenir.com', MEREK = 'Avenir Research', JALUR = { a: 'artikel', k: 'katalog', n: 'news' };
const rapat = s => String(s || '').replace(/[\s\u00a0\ufffc]+/g, ' ').trim();
const SINGKATAN = /(?:^|[\s("“])(?:PT|CV|Tbk|No|Dr|Ir|Prof|Mr|Mrs|Ms|vs|dll|dsb|dst|dkk|hlm|Inc|Corp|Ltd|Co|Jl|St|Rp|US|\p{Lu}|(?:\p{L}\.)+\p{L})$/u;
function kalimat(t) { // pecah jadi kalimat; "Rp33,0", "PT.", dan "U.S." tidak dianggap akhir kalimat
  const s = rapat(t), out = [];
  let dari = 0;
  for (const m of s.matchAll(/[.!?…]+["”’)]*\s+(?=["“‘(]?[\p{Lu}\d])/gu)) {
    if (m[0][0] === '.' && SINGKATAN.test(s.slice(dari, m.index))) continue;
    out.push(s.slice(dari, m.index + m[0].length).trim());
    dari = m.index + m[0].length;
  }
  if (dari < s.length) out.push(s.slice(dari));
  return out;
}

/* Tidak ada bagian kalimat yang dibuang. Bantahan, syarat, dan pembalikan bisa ditulis dengan kata apa saja,
   jadi daftar kata tidak akan pernah lengkap. Yang tidak muat di layar dipendekkan Google sendiri dengan titik tiga. */
const potongKata = (t, maks) => t.slice(0, maks - 1).replace(/\s+\S*$/, '').replace(/[\s,;:(–—-]+$/, '') + '…';

/* ---- Bahasa ---- */
const KATA_ID = /\b(?:yang|dan|di|dengan|untuk|dari|pada|ini|itu|tidak|akan|adalah|dalam|sebagai|saham|naik|turun|laba|masih|saat|karena|tahun)\b/gi, KATA_EN = /\b(?:the|and|of|to|is|are|with|for|from|that|this|as|by|on|has|have|we|its|but|not|shares|earnings|year)\b/gi;
const bahasa = t => (t.match(KATA_EN) || []).length > (t.match(KATA_ID) || []).length ? 'en' : 'id';

/* ---- Isi tulisan ---- */
const BUKAN_ISI = /^(?:sumber|source|catatan|note|disclaimer|penafian|cara membaca|metodologi|foto|gambar|grafik|tabel)\b/i;
const ingatIsi = {};
function bacaIsi(p) {
  const h = ED[p] ? ED[p].get() : '', c = ingatIsi[p];
  if (c && c.h === h) return c;
  const b = bacaHTML(h).body;
  all('script,style,noscript,template,nav,iframe,svg,[hidden]', b).forEach(e => e.remove());
  const tanpaAlt = all('img', b).filter(i => !(i.getAttribute('alt') || '').trim());
  const L = linesOf(b).map(l => ({ e: l.el, t: rapat(lineText(l)) })).filter(l => l.t && l.t !== '/');
  const judul = L.filter(l => l.e.closest('h1,h2,h3,h4,h5,h6')).map(l => l.t);
  const paragraf = L.filter(l => !l.e.closest('h1,h2,h3,h4,h5,h6,table,figure,figcaption,pre') && l.t.length >= 40 && /[.!?…]["”’)\]]*$/.test(l.t) && !BUKAN_ISI.test(l.t) && !/\[[^\]\d][^\]]{2,}\]/.test(l.t)).map(l => l.t); // teks panduan [seperti ini] belum jadi tulisan
  return ingatIsi[p] = { h, judul, paragraf, tanpaAlt: tanpaAlt.filter(i => !ketGambar(i)).length, gambar: (all('img', b).map(i => i.getAttribute('src') || '').find(s => /^https:\/\//.test(s))) || '' };
}
function ketGambar(img) { // keterangan di bawah gambar, tanpa baris sumbernya
  const f = img.closest('figure'), c = f && f.querySelector('figcaption');
  if (!c) return '';
  return rapat(linesOf(c).map(lineText).join('\n').split('\n').filter(t => t.trim() && !/^\s*(?:sumber|source)\b/i.test(t)).join(' ').replace(/\s*(?:sumber|source)\s*:.*$/i, '')).slice(0, 160);
}
function isiAlt(markup) { // gambar tanpa teks alternatif memakai keterangannya sendiri
  if (!/<img\b/i.test(markup)) return markup;
  const b = bacaHTML(markup).body;
  let ada = false;
  all('img', b).forEach(i => { const k = (i.getAttribute('alt') || '').trim() ? '' : ketGambar(i); if (k) { i.setAttribute('alt', k); ada = true; } });
  return ada ? b.innerHTML : markup;
}

/* ---- Judul ---- */
const NAMA_EMITEN = Object.fromEntries(TICKERS.filter(t => t.name).map(t => [t.code, t.name]));
const UMUM = new Set('Bank Indonesia Jaya Persada Sumber Semen Internasional International Nusantara Resources Minerals Energi Energy Utama Karya Group Global Indo Prima Abadi Makmur Sejahtera Sentosa Mandala Mitra Multi Bumi Surya Sarana Solusi Pabrik'.split(' '));
const bersihJudul = s => rapat(s).replace(/[\s.,;:|–—-]+$/, '');
const rx = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const emitenUtama = s => rapat(s).toUpperCase().split(/[\s,;/]+/).filter(x => /^[A-Z]{1,5}(?:\.[A-Z])?$/.test(x));
const SEBUTAN = { BRI: 'BBRI', BNI: 'BBNI', BTN: 'BBTN', BCA: 'BBCA', BSI: 'BRIS', Alfamart: 'AMRT', Indomaret: 'DNET' }; // panggilan sehari-hari yang bukan bagian nama resminya
const adaKode = (t, kode) => new RegExp(`(?<![A-Za-z])${rx(kode)}(?![A-Za-z])`).test(t);
function denganKode(t, kode, maks) { // "Dividen Saratoga" jadi "Dividen Saratoga (SRTG)"
  if (!kode || adaKode(t, kode) || t.length + kode.length + 3 > maks) return t;
  const sebut = Object.keys(SEBUTAN).find(s => SEBUTAN[s] === kode && adaKode(t, s));
  if (sebut) return t.replace(new RegExp(`(?<![A-Za-z])${sebut}(?![A-Za-z])`), `${sebut} (${kode})`);
  const N = (NAMA_EMITEN[kode] || '').split(' '), i = N.findIndex(w => w.length > 3 && !UMUM.has(w) && new RegExp(`(?<!\\p{L})${rx(w)}(?!\\p{L})`, 'u').test(t));
  if (i < 0) return t; // perusahaannya tidak disebut: jangan ditempel, bisa salah alamat
  let ekor = N[i];
  for (let j = i + 1; j < N.length && t.includes(`${ekor} ${N[j]}`); j++) ekor += ' ' + N[j];
  return t.replace(new RegExp(`(?<!\\p{L})${rx(ekor)}(?!\\p{L})`, 'u'), `$& (${kode})`);
}
const JUDUL_MAKS = 60, KOLOM = 255, DESK_MAKS = 320; // KOLOM: panjang kolom judul dan slug di database
function buatJudul(judul, kode, p = 'a') { // judul utuh, ditambah kode emitennya kalau muat
  const t = bersihJudul(judul);
  if (!t) return '';
  const awalan = p === 'k' && kode && !adaKode(t, kode) && denganKode(t, kode, 999) === t ? `${kode} - ` : ''; // laporan yang judulnya tidak menyebut emitennya: "AMRT - Store Growth Continues, but ..."
  return awalan ? (awalan + t).length <= KOLOM ? awalan + t : t : denganKode(t, kode, JUDUL_MAKS);
}

/* ---- Deskripsi ---- */
const MENUNJUK = /^(?:["“‘(])?(?:namun|tetapi|tapi|selain itu|sementara itu|karena itu|oleh karena|dengan demikian|artinya|akibatnya|hal (?:ini|itu)|ini|itu|angka (?:ini|itu)|mereka|dia|ia|keduanya|di sisi lain|sebaliknya|bahkan|padahal|sehingga|lalu|kemudian|maka|bandingkan|however|but|this|these|those|it|they|that|he|she|instead|meanwhile|therefore|also|and|so|then)\b/i;
const akhiri = s => /[.!?…]["”’)]*$/.test(s) ? s : s.replace(/[\s,;:–—-]+$/, '') + '.';
function rangkai(K, maks) { // kalimat utuh dan berurutan sebanyak yang muat
  let s = '';
  for (const k of K) { const x = s ? `${s} ${akhiri(k)}` : akhiri(k); if (x.length > maks) break; s = x; }
  return s || (K.length ? potongKata(K[0], maks) : '');
}
const kunciJudul = t => new Set(rapat(t).toLowerCase().match(/[\p{L}\d]{4,}/gu) || []);
function kalimatTerbaik(isi, judul) { // tanpa ringkasan: kalimat pembuka yang paling banyak menyebut isi judul
  const J = kunciJudul(judul);
  let best = null;
  isi.paragraf.slice(0, 4).forEach((par, i) => {
    const K = kalimat(par);
    K.forEach((k, j) => {
      if (k.length < 50 || MENUNJUK.test(k) || /\?$/.test(k)) return;
      const kena = [...kunciJudul(k)].filter(w => J.has(w)).length, nilai = kena * 2 + (/\d/.test(k) ? 1.5 : 0) + (k.length <= 160 ? 1.5 : 0) - i * 1.5 - j * .75;
      if (!best || nilai > best.nilai) best = { nilai, K: K.slice(j) };
    });
  });
  return best ? best.K : [];
}
function buatDeskripsi(ringkas, isi, judul) {
  return rangkai(rapat(ringkas).length >= 25 ? kalimat(ringkas) : kalimatTerbaik(isi, judul), DESK_MAKS);
}

/* ---- Kata kunci ---- */
const HENTI = new Set(('yang dan di ke dari untuk pada dengan dalam ini itu adalah akan atau juga oleh sebagai karena lebih masih sudah belum tidak bukan bisa dapat harus hanya namun tetapi tapi sementara sedangkan ketika saat setelah sesudah sebelum sejak sampai hingga antara tentang seperti jika kalau bila maka agar supaya bahwa para ada kami kita kamu anda mereka ia dia nya sang si pun lalu kemudian lagi pula saja sangat paling cukup sekitar hampir per setiap semua seluruh beberapa banyak sedikit satu dua tiga empat lima enam tujuh delapan sembilan sepuluh kali kurang terhadap menjadi jadi berada atas bawah luar tanpa sendiri secara yaitu yakni salah tersebut berikut sama lain baru lama besar kecil tinggi rendah naik turun tahun bulan pekan hari kuartal semester januari februari maret april mei juni juli agustus september oktober november desember senin selasa rabu kamis jumat sabtu minggu miliar triliun juta ribu persen poin rp usd dolar rupiah kecuali padahal benarkah bilang ternyata justru malah ikut mulai selama meski meskipun walau walaupun rupanya kabar disebut menyebut kini nanti hitungan avenir research menurut angka data artinya berarti sebesar mencapai tercatat membuat menunjukkan contoh bagian dibagi dikali dikurangi ' +
  'the a an and or of to in on for with by at from as is are was were be been has have had it its this that these those we our you your they their he she not no but if than then so more most less least over under after before while when which who what how why can could will would should may might about into out up down one two three four five year years month quarter billion million trillion percent per between also only still just new per').split(' '));
const BUKAN_NAMA = /^(?:PT|AS|US|WIB|WITA|WIT|GMT|UTC|YOY|QOQ|MOM|YTD|RP|USD|IDR|CEO|CFO|FY|TBK|II|III|IV|VI|VII|VIII|IX|XI|XII|AND|DAN|THE|PDF|HTML|OK|TV|NO|BUY|HOLD|SELL)$/;
const hitungKata = (t, w) => (t.match(new RegExp(`(?<![\\p{L}\\d])${rx(w)}(?![\\p{L}\\d])`, 'gu')) || []).length;
function emitenDisebut(judul, teks) { // kode emiten yang benar-benar disebut di tulisan
  const J = /\p{Ll}/u.test(judul) ? judul : '', N = {};
  for (const m of `${J}\n${teks}`.matchAll(/(?<![\p{L}\d])[A-Z]{4}(?![\p{L}\d])/gu)) if (KODE.has(m[0])) N[m[0]] = (N[m[0]] || 0) + 1;
  return Object.keys(N).filter(k => N[k] >= 3 || new RegExp(`\\(${k}\\)`).test(teks) || hitungKata(J, k)).sort((a, b) => hitungKata(J, b) - hitungKata(J, a) || N[b] - N[a]);
}
function namaDi(teks, kode) { // nama perusahaan persis seperti ditulis: "Buana Lintas Lautan Tbk (BULL)"
  const m = teks.match(new RegExp(`((?:\\p{Lu}[\\p{L}&.'’-]*\\s){1,5}?)(?:\\(?Persero\\)?\\s)?(?:Tbk\\.?,?\\s)?\\(${rx(kode)}\\)`, 'u'));
  const n = m && m[1].replace(/^(?:.*\s)?PT\s/, '').replace(/\s*Tbk\.?\s*$/, '').trim();
  if (n && n.length > 3 && !HENTI.has(n.toLowerCase())) return n;
  return NAMA_EMITEN[kode] && teks.includes(NAMA_EMITEN[kode]) ? NAMA_EMITEN[kode] : '';
}
const KERJA = /^(?:me(?:ng|ny|n|m)(?!tah$|tara|teri|ara$|jangan|dali$)|di(?!vid|rek|skon|gital|esel|plom|stri|men|sket|ab)|ter(?!nak|minal|sier))/; // kata kerja berimbuhan bukan kata kunci
function buatKunci({ judul, ringkas, isi, kode, sektor }) {
  const badan = [ringkas, ...isi.paragraf].filter(Boolean).join('\n'), semua = `${judul}\n${isi.judul.join('\n')}\n${badan}`, J = judul.toLowerCase(), R = ringkas.toLowerCase(), out = [];
  const pakai = (w, wajib) => {
    const x = rapat(w), b = ` ${x.toLowerCase()} `;
    if (!x || x.length > 60 || out.length >= 8 || [...out, x].join(', ').length > 255) return;
    if (out.some(o => { const a = ` ${o.toLowerCase()} `; return a === b || (!wajib && (a.includes(b) || (b.includes(a) && !kode.includes(o)))) || (!wajib && x.includes(' ') && (a.trim().split(' ').pop() === b.trim().split(' ')[0] || b.trim().split(' ').pop() === a.trim().split(' ')[0])); })) return;
    out.push(x);
  };
  uniq([...kode, ...emitenDisebut(judul, badan)]).slice(0, 3).forEach(k => { pakai(k, true); const n = namaDi(badan, k); if (n) pakai(n, true); });
  const skor = {}, beri = (w, n) => { skor[w] = Math.max(skor[w] || 0, n); };
  // nama diri di tengah kalimat, misalnya Selat Hormuz atau Bank Indonesia
  const aneh = (w, i, L) => HENTI.has(w.toLowerCase()) || (BUKAN_NAMA.test(w) && !(w === 'US' && !i && L.length > 1));
  const nama = new Set();
  for (const m of badan.matchAll(/(?<=[\p{Ll}\d,;]\s["“(]?)\p{Lu}[\p{L}&-]+(?:\s\p{Lu}[\p{L}&-]+){0,2}/gu)) if (!m[0].split(' ').some(aneh) && !KODE.has(m[0])) nama.add(m[0]);
  for (const m of new Set(badan.match(/(?<![\p{L}\d-])\p{Lu}\p{Ll}{2,}(?: \p{Lu}\p{Ll}{2,}){1,2}(?![\p{L}\d-])/gu) || [])) if (!m.split(' ').some(aneh) && hitungKata(badan, m) >= 3) nama.add(m); // selalu di awal kalimat
  for (const m of new Set(badan.match(/(?<![\p{L}\d-])\p{Lu}\p{Ll}{3,}(?![\p{L}\d-])/gu) || [])) if (hitungKata(judul, m) && !hitungKata(badan, m.toLowerCase()) && !HENTI.has(m.toLowerCase()) && !KERJA.test(m.toLowerCase()) && hitungKata(badan, m) >= 3) nama.add(m); // Nike, Danantara
  for (const n of nama) { const c = hitungKata(semua, n), dua = n.includes(' '), dj = hitungKata(judul, n); if (dua ? c >= 2 || (hitungKata(ringkas, n) && !/^(?!US )[A-Z]{2,} /.test(n)) : c >= 3 && dj) beri(n, c * (dj ? 3 : 1.5)); }
  for (const m of new Set(badan.match(/(?<![\p{L}\d(-])[A-Z]{2,6}(?:-[A-Z]\p{Ll}+)?(?![\p{L}\d])/gu) || [])) if (!BUKAN_NAMA.test(m) && !KODE.has(m)) { const c = hitungKata(semua, m); if (c >= 3) beri(m, c * (hitungKata(judul, m) ? 2 : .8)); }
  // dua atau tiga kata yang berulang
  const N = {}, boleh = w => /^\p{L}[\p{L}-]{2,}$/u.test(w) && !HENTI.has(w) && !KERJA.test(w);
  semua.split('\n').forEach(l => l.split(/[^\p{L}\d\s-]+/u).forEach(bag => {
    const T = bag.trim().split(/\s+/).map(w => w.toLowerCase());
    T.forEach((w, i) => { for (const n of [2, 3]) { const g = T.slice(i, i + n); if (g.length === n && g.every(boleh) && !KODE.has(w.toUpperCase()) && !g.some(x => adaKode(judul, x.toUpperCase()) && KODE.has(x.toUpperCase()))) { const b = g.join(' '); N[b] = (N[b] || 0) + 1; } } });
  }));
  const kurang = badan.length > 1500 ? 3 : 2;
  for (const b in N) {
    const dj = J.includes(b), tiga = b.split(' ').length === 3, bagian = tiga ? 0 : Object.keys(N).some(t => t !== b && t.split(' ').length === 3 && ` ${t} `.includes(` ${b} `) && N[t] >= kurang && N[t] >= N[b] * .7);
    if (!bagian && N[b] >= kurang && (dj || R.includes(b) || N[b] >= 5)) beri(tulisAsli(isi.judul.join('\n') + '\n' + badan, judul, b), N[b] * (dj ? 3 : R.includes(b) ? 1.5 : .7) * (tiga ? 1.3 : 1));
  }
  Object.entries(skor).sort((x, y) => y[1] - x[1]).forEach(([w]) => pakai(w));
  if (sektor && out.length) pakai(sektor);
  return out;
}
const tulisAsli = (t, judul, b) => b.split(' ').map(w => { // tiap kata ditulis seperti di tengah kalimatnya: "refund tarif IEEPA"
  if (hitungKata(t, w.toUpperCase()) || hitungKata(judul, w.toUpperCase())) return w.toUpperCase();
  const B = w[0].toUpperCase() + w.slice(1), n = (t.match(new RegExp(`(?<=[\\p{Ll}\\d,;]\\s)${rx(B)}(?![\\p{L}\\d])`, 'gu')) || []).length;
  return n > hitungKata(t, w) ? B : w;
}).join(' ');

/* ---- Slug, jenis, tanggal ---- */
const SLUG_MAKS = 240; // kolomnya 255 huruf, sisanya buat akhiran dari situs kalau ada yang sama
function slugRapi(judul) { // judul utuh, sama seperti alamat tulisan yang sudah terbit
  const s = slug(bersihJudul(judul));
  return s.length <= SLUG_MAKS ? s : s.slice(0, SLUG_MAKS + 1).replace(/-[^-]*$/, '').slice(0, SLUG_MAKS);
}
const BERITA = /^(?:Aksi Korporasi|Market Insight|Makro & Ekonomi)$/;
const jenisSkema = (p, kategori) => p === 'n' || p === 'a' && BERITA.test(kategori) ? 'NewsArticle' : 'Article'; // Report ada di schema.org, tapi belum termasuk jenis artikel yang didukung Google
const wib = d => new Date(+d + 7 * 36e5).toISOString().slice(0, 19) + '+07:00';
const waktuDb = t => { // "2026-12-22 09:30:00" tanpa zona waktu adalah WIB, bukan jam perangkat
  const x = String(t || '').trim().replace(' ', 'T'), d = new Date(/T/.test(x) ? (/(?:Z|[+-]\d\d:?\d\d)$/.test(x) ? x : x + '+07:00') : x ? x + 'T00:00:00+07:00' : NaN);
  return isNaN(d) ? '' : wib(d);
};
const perusahaan = k => ({ '@type': 'Corporation', name: NAMA_EMITEN[k] || k, tickerSymbol: KODE.has(k) ? `IDX:${k}` : k });
function buatSkema(x) {
  const o = { '@context': 'https://schema.org', '@type': x.jenis, mainEntityOfPage: { '@type': 'WebPage', '@id': x.url }, headline: x.judul };
  if (x.desk) o.description = x.desk;
  if (x.gambar) o.image = [x.gambar];
  if (x.terbit) o.datePublished = x.terbit;
  if (x.ubah) o.dateModified = x.ubah;
  o.inLanguage = x.lang === 'en' ? 'en' : 'id-ID';
  o.author = x.penulis || { '@type': 'Organization', name: MEREK, url: SITUS };
  o.publisher = { '@type': 'Organization', name: MEREK, url: SITUS };
  if (x.bagian) o.articleSection = x.bagian;
  if (x.kunci.length) o.keywords = x.kunci;
  if (x.kode.length) o.about = x.kode.map(perusahaan);
  if (x.sebut.length) o.mentions = x.sebut.map(perusahaan);
  // Tanda gratis atau berbayar ditulis situs waktu halamannya dibuka, supaya selalu sama dengan aksesnya
  return o;
}
const tulisJSON = o => JSON.stringify(o, null, 2).replace(/</g, '\\u003c'); // aman di dalam tag script

/* ---- Isian di panel SEO ----
   Isian otomatis selalu dihitung ulang. Begitu diubah tangan, id-nya masuk TANGAN dan nilainya tidak disentuh lagi
   sampai pemakainya menekan "Balikkan ke otomatis" atau mengosongkannya. Hanya isian TANGAN yang ikut draft. */
const TANGAN = { a: new Set(), k: new Set(), n: new Set() };
const KOLOM_SEO = { seo_title: 'seo2', meta_description: 'seo3', seo_keywords: 'seo4', slug: 'seo5', canonical_url: 'seo6', og_title: 'seo7', og_description: 'seo8', og_image: 'seo9', schema_type: 'seo10' }; // nama kolom di database
const BIDANG = ['seo2', 'seo3', 'seo4', 'seo5', 'seo6', 'seo7', 'seo8', 'seo9', 'seo10'];
const bidangSeo = id => { const m = /^([akn])-(seo\d+)$/.exec(id); return m && BIDANG.includes(m[2]) ? m : null; };
let ditunda = ''; // isian yang baru dikosongkan: tunggu kursornya pergi, baru diisi lagi
const tangan = (p, k) => TANGAN[p].has(k);
function tandaiTangan(id) { // dipanggil tiap isian SEO diketik
  const m = bidangSeo(id);
  if (!m) return;
  const isi = val(id);
  TANGAN[m[1]][isi ? 'add' : 'delete'](m[2]);
  ditunda = isi ? '' : id;
}
function keOtomatis(p, daftar) {
  const lama = daftar.filter(k => tangan(p, k)).map(k => [k, $(`${p}-${k}`).value]);
  lama.forEach(([k]) => TANGAN[p].delete(k));
  if (p === 'k' && daftar.includes('seo5')) slugManual = false;
  ditunda = '';
  touch();
  return () => { lama.forEach(([k, v]) => { $(`${p}-${k}`).value = v; TANGAN[p].add(k); if (p === 'k' && k === 'seo5') { slugManual = true; $('k-slug').value = v; } }); touch(); };
}
/* Tulisan yang sudah terbit: slug-nya tetap walau judulnya diganti, supaya tautan yang sudah dibagikan tidak mati */
function dataTerbit(p) { try { const o = JSON.parse($(p + '-terbit').value); return o && typeof o.slug === 'string' && /^[\w.~%-]+$/.test(o.slug) ? o : null; } catch { return null; } }
const setTerbit = (p, o) => { $(p + '-terbit').value = o ? JSON.stringify(o) : ''; };
function slugDariTautan(u, milik) { // https://researchavenir.com/artikel/xxx; alamat pendek /artikel/xxx cuma dipercaya kalau filenya memang dari situs ini
  const m = /^(?:https?:\/\/(?:www\.)?researchavenir\.com)?\/(artikel|katalog|news)\/([\w-]+)\/?(?:[?#]|$)/i.exec((u || '').trim());
  return m && (/^http/i.test(u.trim()) || milik) ? { p: { artikel: 'a', katalog: 'k', news: 'n' }[m[1].toLowerCase()], slug: m[2].toLowerCase() } : null;
}
function lepasTerbit(p) { // "Ini tulisan baru"
  const o = $(p + '-terbit').value;
  setTerbit(p, null);
  TANGAN[p].delete('seo5');
  if (p === 'k') slugManual = false;
  touch();
  return () => { $(p + '-terbit').value = o; touch(); };
}
const gratis = p => { if (p === 'n') return val('n-akses') !== '1'; const T = dataTerbit(p); return !!(T && T.gratis); }; // cuma News yang aksesnya bisa dipilih
/* Tulisan yang judul atau alamatnya sama dengan yang sudah terbit, supaya tidak jadi kembar di alamat baru */
const polos = s => rapat(s).toLowerCase().normalize('NFD').replace(/[^\p{L}\p{N}]+/gu, '');
const slugLama = s => s.toLowerCase().normalize('NFD').replace(/[^a-z0-9\s-]/g, '').trim().replace(/[\s-]+/g, '-'); // cara lama: "5,9%" jadi "59"
function kembar(p) {
  const t = val(p + '-judul'), T = dataTerbit(p), S = val(p + '-seo5'), n = polos(t);
  const kunci = [n, S, T && T.id || ''].join('|'), c = KEMBAR[p];
  if (!n || n.length < 6) return null;
  if (c.kunci === kunci) return c.x;
  c.kunci = kunci; c.x = null; // dijawab situs, lalu ringkasan di sampingnya diperbarui
  clearTimeout(c.tunggu);
  c.tunggu = setTimeout(async () => {
    let x = null;
    try { x = await API.kembar(p, t, [...new Set([S, slugLama(t), T ? '' : slugRapi(t)])].filter(Boolean).join(','), T && T.id); } catch { if (c.kunci === kunci) c.gagal = true; return; }
    if (c.kunci !== kunci) return;
    c.x = x;
    if (x && ready) refresh();
  }, 700);
  return null;
}
const KEMBAR = { a: { x: null }, k: { x: null }, n: { x: null } };
/* Pilihan yang tidak ada di form (misalnya kategori lama) ditambahkan, supaya nilainya tidak hilang */
function pastikanPilihan(e, v) {
  if (!e.dataset.pick || !v || [...e.options].some(o => o.value === v)) return;
  const o = new Option(v, v), b = document.createElement('button');
  o.dataset.lama = b.dataset.lama = '1';
  e.add(o);
  b.type = 'button'; b.setAttribute('role', 'radio'); b.dataset.v = v; b.textContent = v; b.title = 'Dari tulisan lama';
  e.nextElementSibling.append(b);
}
function hitungSeo(p) { // semua nilai otomatis untuk satu form, belum melihat yang diubah tangan
  const judul = bersihJudul(val(p + '-judul')), ringkas = rapat(val(p + '-ringkas')), isi = bacaIsi(p), kodeIsi = p === 'n' ? '' : val(p === 'a' ? 'a-emiten' : 'k-ticker');
  const kode = emitenUtama(kodeIsi), T = dataTerbit(p), kunci = [judul, ringkas, kodeIsi, val('k-sektor'), val('a-kategori'), val('n-kategori'), $(p + '-terbit').value].join('\u0001'), c = ingatSeo[p];
  if (c && c.kunci === kunci && c.isi === isi) return c;
  const badan = isi.paragraf.join('\n');
  return ingatSeo[p] = {
    kunci, isi, judul, kode, terbit: T,
    seo2: buatJudul(judul, kode[0], p), seo3: buatDeskripsi(ringkas, isi, judul), seo4: buatKunci({ judul, ringkas, isi, kode: kode.slice(0, 3), sektor: p === 'k' ? val('k-sektor') : '' }).join(', '),
    seo5: T && (!T.bebas || !judul) ? T.slug : slugRapi(judul), seo7: judul, seo8: buatDeskripsi(ringkas, isi, judul), seo9: '', seo10: jenisSkema(p, val('a-kategori')),
    dariIsi: rapat(ringkas).length < 25 && !!isi.paragraf.length, sebut: emitenDisebut(judul, `${ringkas}\n${badan}`).filter(k => !kode.includes(k)).slice(0, 5), lang: bahasa(`${judul}\n${ringkas}\n${badan.slice(0, 4000)}`),
  };
}
const ingatSeo = {};
const alamat = (p, s) => `${SITUS}/${JALUR[p]}/${s}`;
function skemaOtomatis(p, H, waktu) {
  const g = val(p + '-seo9') || COVER_LAMA[p] || (COVER[p] ? '' : H.isi.gambar);
  return buatSkema({ jenis: val(p + '-seo10'), url: val(p + '-seo6') || alamat(p, val(p + '-seo5')), judul: H.judul, desk: val(p + '-seo3'), gambar: /^https:\/\//.test(g) ? g : '', lang: H.lang, bagian: p === 'k' ? val('k-sektor') : val(p + '-kategori'), kunci: val(p + '-seo4').split(',').map(rapat).filter(Boolean), kode: H.kode.filter(k => KODE.has(k) || k.length < 6).slice(0, 5), sebut: H.sebut, penulis: API.penulis || null, ...waktu });
}
const ASAL = {
  seo2: H => H.seo2 !== H.judul ? 'Dari judul, ditambah kode emitennya.' : H.judul.length > JUDUL_MAKS ? 'Sama dengan judul. Kalau nggak muat, Google memendekkan tampilannya sendiri.' : 'Sama dengan judul.', seo3: H => H.dariIsi ? 'Dari paragraf awal, karena ringkasannya kosong.' : 'Dari ringkasan.',
  seo4: () => 'Dari emiten dan istilah yang paling sering muncul. Google nggak memakainya, tapi mesin pencari lain bisa.', seo5: H => !H.terbit || H.terbit.bebas ? 'Dari judul.' : H.terbit.naskah ? 'Dikunci ke slug yang tersimpan.' : `Dikunci ke slug yang sudah terbit, jadi tautan lama tetap jalan.${H.terbit.id ? '' : ' <button type="button" class="link" data-tulisan-baru>Ini tulisan baru</button>'}`,
  seo6: () => 'Ikut slug. Dibuat situs waktu disimpan.', seo7: () => 'Dari judul lengkap.', seo8: () => 'Sama dengan meta description.', seo9: () => 'Dari cover.', seo10: () => 'Dari kategori.',
};
function seo(p) {
  const root = $(p + '-p-seo'), H = hitungSeo(p), v = k => val(`${p}-${k}`);
  $(p + '-seo1').value = val(p + '-judul');
  if (p === 'k') TANGAN.k[slugManual && v('seo5') ? 'add' : 'delete']('seo5'); // slug katalog punya dua kolom
  BIDANG.forEach(k => {
    const e = $(`${p}-${k}`), id = e.id;
    if (tangan(p, k) || ditunda === id || (k === 'seo5' && ditunda === p + '-slug')) return;
    const isi = k === 'seo6' ? (v('seo5') ? alamat(p, v('seo5')) : '') : H[k];
    if (e.value !== isi) e.value = isi;
    if (k === 'seo10') syncPick(e);
    if (id === 'k-seo5' && $('k-slug').value !== isi) $('k-slug').value = isi;
  });
  // keterangan tiap isian dan tombol baliknya
  const ada = !!(H.judul || H.seo3), ubah = BIDANG.filter(k => tangan(p, k)), custom = v('jsonld');
  all('[data-asal]', root).forEach(e => {
    const k = e.dataset.asal, manual = tangan(p, k), ganda = k === 'seo2' && manual && /avenir\s*(?:research|labs)\s*$/i.test(v('seo2')), pindah = k === 'seo5' && manual && H.terbit && !H.terbit.bebas && v('seo5') !== H.terbit.slug;
    e.classList.toggle('is-tangan', manual);
    setHTML(e, manual ? `<span${ganda || pindah ? ' class="bad"' : ''}>${ganda ? 'Nama situs sudah ditambah otomatis, jadi nggak usah ditulis.' : pindah ? 'Tautan lama bakal mati kecuali dialihkan.' : 'Diubah sendiri.'}</span> <button type="button" class="link" data-otomatis="${k}">Balikkan ke otomatis</button>` : ada ? ASAL[k](H) : 'Terisi sendiri begitu kamu nulis.');
  });
  setHTML(root.querySelector('[data-seo-info]'), !ada ? 'Terisi sendiri begitu kamu mulai nulis.' : !ubah.length && !custom ? `${icon('check')}<span>Semua terisi otomatis dan ikut berubah sama tulisannya.</span>` : `<span>${ubah.length + (custom ? 1 : 0)} isian diubah sendiri, sisanya otomatis.</span> <button type="button" class="link" data-otomatis="semua">Balikkan semua</button>`);
  const catat = [];
  if (ada && !rapat(val(p + '-ringkas'))) catat.push([p + '-ringkas', `Isi ${{ a: 'excerpt', k: 'subtitle', n: 'ringkasan' }[p]} supaya deskripsinya lebih pas.`]);
  if (H.isi.tanpaAlt) catat.push([p + '-editor', `${H.isi.tanpaAlt} gambar belum punya keterangan atau teks alternatif.`]);
  const K = kembar(p);
  if ((!H.terbit || H.terbit.bebas) && !tangan(p, 'seo5') && slug(H.judul).length > SLUG_MAKS) catat.push([p + '-seo5', 'Judulnya kepanjangan buat alamat, jadi ujungnya nggak ikut. Cek slug-nya.']);
  if (H.judul && !v('seo5')) catat.push([p + '-seo5', 'Slug-nya masih kosong. Judulnya nggak punya huruf yang bisa dipakai di alamat.']);
  if (H.judul && !$(p + '-cover').files.length && !fileLama(p + '-cover') && !v('seo9') && !H.isi.gambar) catat.push([p + '-cover', 'Pasang cover, dipakai waktu tautannya dibagikan.']);
  setHTML(root.querySelector('[data-seo-catat]'), catat.map(([to, t]) => `<li><button type="button" data-goto="${to}">${icon('dot')}<span>${t}</span></button></li>`).join(''));
  setHTML(root.querySelector('[data-seo-kembar]'), K ? tautKembar(K) : '');
  root.querySelector('[data-seo-kembar]').hidden = !K;
  // JSON-LD
  const help = $(p + '-jsonld-h');
  let bad = false, json = H.judul ? tulisJSON(skemaOtomatis(p, H)) : 'Muncul setelah judulnya diisi.';
  if (custom) { try { json = tulisJSON(JSON.parse(custom)); } catch { bad = true; } }
  $(p + '-jsonld').setAttribute('aria-invalid', bad);
  help.textContent = bad ? 'JSON-LD ini belum valid. Cek tanda kutip dan komanya.' : custom ? 'Yang ini dipakai, versi otomatisnya nggak dikirim. Kosongkan buat balik ke otomatis.' : 'Kosong berarti pakai versi otomatis di atas.';
  const out = { slug: v('seo5') || 'slug-url', title: v('seo2') || 'Judul belum diisi', desc: v('seo3') || 'Ringkasan muncul di sini.', ogtitle: v('seo7') || 'Judul belum diisi', ogdesc: v('seo8') || 'Ringkasan muncul di sini.', json };
  all('[data-seo]', root).forEach(e => { e.textContent = out[e.dataset.seo]; });
  return !bad;
}
const tautKembar = K => `Sudah ada tulisan terbit yang judul atau alamatnya sama. Kalau disimpan, jadinya dobel. <a href="${SITUS}${esc(K.u)}" target="_blank" rel="noopener">Buka ${K.u.startsWith('/news/') ? 'berita' : 'artikel'} lamanya</a>`;
function kirimSeo(p, out) { // yang dihitung waktu disimpan
  const H = hitungSeo(p), kini = new Date(), T = H.terbit;
  if (!tangan(p, 'seo6')) out.canonical_url = null; // situs yang membuatnya dari slug akhir, karena slug kembar bisa diberi akhiran
  if (!out.og_image && !COVER[p] && H.isi.gambar) out.og_image = H.isi.gambar;
  if (out.structured_data) { try { out.structured_data = tulisJSON(JSON.parse(out.structured_data)); } catch { /* ditahan di Cek sebelum simpan */ } }
  else if (H.judul) {
    const tayang = out.status === 'published', lama = p === 'n' ? (tayang ? out.published_at : '') : T ? waktuDb(T.at) : '';
    out.structured_data = tulisJSON(skemaOtomatis(p, H, tayang || lama ? { terbit: lama || wib(kini), ubah: p === 'n' && lama > wib(kini) ? lama : wib(kini) } : {}));
  }
  out.seo_manual = [...Object.keys(KOLOM_SEO).filter(k => tangan(p, KOLOM_SEO[k])), ...(val(p + '-jsonld') ? ['structured_data'] : [])]; // disimpan supaya kolom lain tetap otomatis waktu tulisannya dibuka lagi
  if (T && T.id) out.id = T.id;
  const kolom = p === 'k' ? 'image' : 'cover_image';
  if (!out[kolom] && T && T.cover) { if (T.cover === 'ada') delete out[kolom]; else out[kolom] = T.cover; } // cover lama tetap dipakai, bukan dikosongkan; yang tersimpan sebagai data panjang tidak dikirim ulang
  if (p === 'k' && !out.pdf && T && T.pdf) delete out.pdf; // PDF lama tetap dipakai
}
/* Draft yang belum pernah tayang belum punya tautan yang perlu dijaga, jadi slug-nya masih ikut judul */
function slugBebas(d, M) {
  if (MITRA) return !d.pernah_tayang && !(M && M.includes('slug'));
  const w = waktuDb(d.published_at);
  if (!d.status || d.status === 'published' || d.status === 'rejected' || (w && w <= wib(new Date()))) return false;
  return M ? !M.includes('slug') : /^(?:draft|tanpa-judul)-[a-z0-9]{6,10}$/.test(d.slug || '');
}
/* Mengisi form dari satu baris database. Yang memutuskan boleh tidaknya menimpa isian: bukaTulisan di banding.js */
function isiBaris(p, d) {
  const { slug: _, ...S } = KOLOM_SEO;
  let M = d.seo_manual; // kolom SEO yang diisi tangan. null: tulisan dari sebelum ada tanda ini
  try { if (typeof M === 'string') M = JSON.parse(M); } catch { M = null; }
  if (!Array.isArray(M)) M = null;
  kosongkan(p);
  all('[name]', FORM[p]).forEach(e => { const x = d[e.name]; if (x === undefined || x === null || e.type === 'file' || S[e.name] || /^(slug|structured_data)$/.test(e.name) || (p === 'n' && KHUSUS_NEWS.test(e.name))) return; if (e.type === 'radio') e.checked = e.value === String(x); else { if (e.tagName === 'SELECT') pastikanPilihan(e, String(x)); e.value = String(x); } });
  if (MITRA) { $(p + '-status').value = 'pending_approval'; if (p === 'a') $('a-emiten').value = d.primary_ticker || ''; } // yang dikirim ditentukan tombolnya
  if (d.content) ED[p].set(d.content, { raw: jejak(d.content).ada || /<style\b/i.test(d.content), diam: true });
  if (p === 'n') bukaNews(d);
  const akses = d[p === 'k' ? 'is_premium' : 'is_paid'], teks = x => typeof x === 'string' && x.length < 600 ? x : '';
  if (d.slug) setTerbit(p, { slug: String(d.slug), at: d.published_at || '', id: d.id || '', rev: d.rev || '', st: d.status || '', jadwal: d.scheduled_at || '', naskah: !!d.status && d.status !== 'published' || !!d.scheduled_at, bebas: slugBebas(d, M), gratis: akses !== undefined && akses !== null && !+akses, cover: teks(d.cover_image || d.image) || (d.cover_image || d.image ? 'ada' : ''), pdf: teks(d.pdf_path), ...(MITRA ? barisMitra(d) : {}) });
  lukisLama(p);
  const H = hitungSeo(p);
  const sama = { seo_title: [d.title], og_title: [d.title, d.seo_title], meta_description: [d.excerpt || d.subtitle], og_description: [d.excerpt || d.subtitle, d.meta_description], canonical_url: [alamat(p, d.slug)] }; // salinan judul atau ringkasan bukan tulisan tangan
  const isiTangan = n => M ? M.includes(n) : String(d[n]) !== H[S[n]] && !(sama[n] || []).some(x => x && rapat(x) === rapat(d[n]));
  if (M && M.includes('slug') && d.slug) { $(p + '-seo5').value = String(d.slug); TANGAN[p].add('seo5'); if (p === 'k') { slugManual = true; $('k-slug').value = String(d.slug); } }
  for (const n in S) if (d[n] && isiTangan(n)) { $(`${p}-${S[n]}`).value = String(d[n]); TANGAN[p].add(S[n]); } // yang sudah ditulis redaksi tetap dipakai
  if (d.structured_data && (M ? M.includes('structured_data') : d.structured_data_manual)) $(p + '-jsonld').value = typeof d.structured_data === 'string' ? d.structured_data : JSON.stringify(d.structured_data, null, 2);
  const T = dataTerbit(p);
  if (T) setTerbit(p, { ...T, s: capBaris(d), f: capForm(p) });
  kotor[p] = true;
  if (p === page) { grow(); refresh(); }
  saveNow(p);
}
