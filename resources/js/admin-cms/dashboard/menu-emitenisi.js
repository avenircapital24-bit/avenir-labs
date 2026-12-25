/* ================= Profil emiten, semua isian =================
   Form lengkap di Emiten Hub, tulisan dan dokumen yang dikaitkan, dan pengisian dari PDF lewat AI atau JSON. */
/* ---------- Daftar berulang di dalam form ----------
   Nilainya JSON di textarea tersembunyi (fm-<kunci>), jadi draf dan pengirimannya sama dengan kolom lain. Barisnya digambar setelah draf dikembalikan. */
const ULANG = {
  sorotan: { nama: 'sorotan', kolom: [['title', 'Judul', 'Laba bersih'], ['value', 'Nilai', 'Rp15,2 T'], ['change', 'Perubahan', '+10,5%'], ['type', 'Arah', [['up', 'Naik'], ['down', 'Turun']]]], baru: { title: '', value: '', change: '', type: 'up', icon: 'TrendingUp' } },
  rasio: { nama: 'rasio', kolom: [['name', 'Nama', 'PER'], ['value', 'Nilai', '12,5x'], ['period', 'Periode', 'TTM'], ['change', 'Perubahan', '-5,2%']], baru: { name: '', value: '', period: '', change: '' } },
  risikoUtama: { nama: 'risiko' }, risikoKunci: { nama: 'risiko' }, segmen: { nama: 'segmen' }, unggul: { nama: 'keunggulan' },
};
const nilaiUlang = k => { try { const l = JSON.parse($('fm-' + k)?.value || '[]'); return Array.isArray(l) ? l : []; } catch { return []; } };
const kotakUlang = (k, l, h = '') => ({ k, gambar: (id, v) => `<div class="penuh"><span class="label" id="${id}-l">${l}</span>${h ? `<p class="bantu">${h}</p>` : ''}<daftar-ulang data-kunci="${k}" role="group" aria-labelledby="${id}-l"></daftar-ulang><textarea id="${id}" hidden aria-labelledby="${id}-l">${esc(typeof v === 'string' ? v : JSON.stringify(v || []))}</textarea>${B(ic('plus') + 'Tambah ' + ULANG[k].nama, 'kel:ulang.tambah:' + k, 'kecil')}</div>` });
function gambarUlang(e) {
  const k = e.dataset.kunci, o = ULANG[k], l = nilaiUlang(k), kotak = (i, f, v, n, p) => Array.isArray(p) ? `<select class="in" data-ul="${k}:${i}:${f}" aria-label="${n} ${i + 1}">${opsi(p, v || p[0][0])}</select>` : `<input class="in" data-ul="${k}:${i}:${f}" aria-label="${n} ${i + 1}" placeholder="${esc(p)}" value="${esc(v)}" autocomplete="off">`;
  e.innerHTML = l.length ? `<ul class="ulang">${l.map((x, i) => `<li><div class="${o.kolom ? 'ulang-4' : ''}">${o.kolom ? o.kolom.map(([f, n, p]) => kotak(i, f, x?.[f] ?? '', n, p)).join('') : `<textarea class="in" rows="2" data-ul="${k}:${i}:" aria-label="${o.nama} ${i + 1}">${esc(typeof x === 'string' ? x : JSON.stringify(x))}</textarea>`}</div><button type="button" class="ib" data-do="kel:ulang.buang:${k}.${i}" aria-label="Hapus ${o.nama} ${i + 1}">${ic('x')}</button></li>`).join('')}</ul>` : '<p class="say ulang-kosong">Belum ada.</p>';
}
if (!customElements.get('daftar-ulang')) customElements.define('daftar-ulang', class extends HTMLElement { connectedCallback() { queueMicrotask(() => { if (this.isConnected) gambarUlang(this); }); } });
const simpanUlang = (k, l) => { $('fm-' + k).value = JSON.stringify(l); }, gantiUlang = (k, l) => { simpanUlang(k, l); gambarUlang($('insp').querySelector(`daftar-ulang[data-kunci="${k}"]`)); };
const ketikUlang = e => { const d = e.target.dataset?.ul; if (!d) return; const [k, i, f] = d.split(':'), l = nilaiUlang(k); if (!(i in l)) return; if (f) l[i] = { ...l[i], [f]: e.target.value }; else l[i] = e.target.value; simpanUlang(k, l); };
document.addEventListener('input', ketikUlang); document.addEventListener('change', ketikUlang);
AKSI['ulang.tambah'] = k => { gantiUlang(k, [...nilaiUlang(k), ULANG[k].baru ? { ...ULANG[k].baru } : '']); const e = all(`[data-ul^="${k}:"]`, $('insp')); e.find(x => x.dataset.ul.startsWith(`${k}:${nilaiUlang(k).length - 1}:`))?.focus(); };
AKSI['ulang.buang'] = r => { const [k, i] = r.split('.'); gantiUlang(k, nilaiUlang(k).filter((_, n) => n !== +i)); };

/* ---------- Isian satu emiten ---------- */
const STATUS_PROFIL = [['Draft', 'Draft'], ['Review', 'Perlu dicek'], ['Published', 'Terbit']];
const namaStatusProfil = s => STATUS_PROFIL.find(x => x[0] === s)?.[1] || s || 'Belum diisi';
/* Isian yang sedang dibuka di form. Selalu dibaca ulang dari server waktu formnya dibuka, jadi nggak menimpa perubahan orang lain dengan isian lama. */
const ISI_EMITEN = {};
function profilEmiten(p) {
  const x = S.naskah['isi' + p.id], dasar = [['Sektor', p.sektor ? esc(p.sektor) : '<span class="warn">Belum diisi</span>'], ['Rekomendasi', esc(p.rek || 'Belum ada')], ['Diperbarui', p.day == null ? '-' : thn(p.day)]];
  return (x && !x.muat && !x.gagal ? '' : facts(dasar)) + rinci('isi' + p.id, () => API.menu('emitenisi', { id: p.id }), x => `${facts([...dasar, ['Status', esc(namaStatusProfil(x.status))], ['Harga', x.harga == null ? '-' : `Rp${nf(x.harga)}`], ['Target harga', x.target == null ? '-' : `Rp${nf(x.target)}`], ['Sub-sektor', esc(x.sub || '-')], ['Industri', esc(x.industri || '-')], ['Papan', esc(x.papan || '-')], ['Tanggal listing', x.listing ? thn(idx(x.listing)) : '-'], ['Website', esc(x.website || '-')], ...(x.tags ? [['Tag', esc(x.tags)]] : []), ['Sorotan dan rasio', `${nf(x.sorotan.length)} dan ${nf(x.rasio.length)}`]])}
  <p class="say" style="margin-top:10px"><b>Profil.</b> ${esc(x.profil || x.deskripsi || 'Belum diisi')}</p><p class="say"><b>Risiko.</b> ${esc(x.risiko || [...x.risikoKunci, ...x.risikoUtama].filter(y => typeof y === 'string').join('. ') || 'Belum diisi')}</p>
  <div style="margin-top:16px"><h3>Tulisan dan dokumen</h3>${x.artikel.length + x.dok.length ? `<ul class="ringkas-kait">${[...x.artikel.map(a => [a.judul, 'Artikel']), ...x.dok.map(d => [d.judul, d.jenis || 'Keterbukaan informasi'])].slice(0, 6).map(([j, k]) => `<li>${esc(j)}<small>${esc(k)}</small></li>`).join('')}</ul>${x.artikel.length + x.dok.length > 6 ? `<p class="bantu">dan ${x.artikel.length + x.dok.length - 6} lainnya</p>` : ''}` : '<p class="say">Belum ada yang dikaitkan.</p>'}${B('Atur kaitannya', 'push:emitenkait:' + p.id)}</div>`);
}
ACT.isiemiten = r => {
  $('canvas').classList.add('is-busy'); const baru = r.startsWith('baru');
  API.menu('emitenisi', baru ? undefined : { id: r }).then(d => { ISI_EMITEN[r] = baru ? { ...d, ...(r.includes('.') ? emitenBaru(r.split('.')[1]) : {}) } : d; if (!baru) S.naskah['isi' + r] = d; openD('form', 'emitenisi:' + r, true); }).catch(e => toast(e.message)).finally(() => $('canvas').classList.remove('is-busy'));
};
const KUNCI_ULANG = Object.keys(ULANG), KOLOM_RUSAK = { company_profile: 'data perusahaan', financial_highlights: 'sorotan keuangan', financial_ratios: 'rasio', main_risks: 'risiko utama', key_risks: 'risiko kunci', business_segments: 'segmen bisnis', competitive_advantage: 'keunggulan' };
F.emitenisi = {
  judul: x => x.id ? `Semua isian ${esc(x.kode)}` : 'Tambah emiten', ambil: r => ISI_EMITEN[r] && { ...ISI_EMITEN[r], r }, lebar: true, tombol: x => x.id ? 'Simpan' : 'Tambah emiten',
  pesan: x => `${x.rusak?.length ? `<b class="warn">Isi ${esc(x.rusak.map(k => KOLOM_RUSAK[k] || k).join(', '))} rusak dan nggak bisa dibaca.</b> Kalau disimpan, isian di bawah menggantikannya. ` : ''}${S.isiAi === x.r ? '<b class="warn">Baru diisi otomatis, belum disimpan.</b> Cocokkan angkanya dengan dokumen aslinya dulu.' : 'Isi sendiri, atau biarkan AI membaca laporan perusahaannya.'}<span class="alat" style="margin:10px 0 0">${B('Isi dari PDF dengan AI', 'push:form:emitenai:' + esc(x.r))}${B('Tempel JSON', 'push:form:emitenjson:' + esc(x.r))}</span>`,
  isi: x => {
    const m = K('master')?.rows.find(y => y.kode === String(x.kode || '').split('.')[0].toUpperCase());
    return [
      { k: 'kode', l: 'Kode', s: 1, w: 1, max: 10, besar: 1 }, { k: 'status', l: 'Status', t: 'select', s: 1, d: 'Draft', o: [...STATUS_PROFIL, ...(x.status && !STATUS_PROFIL.some(s => s[0] === x.status) ? [[x.status, x.status]] : [])], h: 'Cuma penanda kerja, situs belum menyaringnya' },
      { k: 'nama', l: 'Nama perusahaan', w: 1, max: 255 }, { k: 'sektor', l: 'Sektor', s: 1, max: 255, h: m?.sektor ? `Di data induk: ${esc(m.sektor)}` : '' }, { k: 'sub', l: 'Sub-sektor', s: 1, max: 255 }, { k: 'industri', l: 'Industri', max: 255 }, { k: 'deskripsi', l: 'Deskripsi perusahaan', t: 'area', max: 20000 },
      { t: 'judul', l: 'Data pasar' }, { k: 'harga', l: 'Harga (Rp)', t: 'angka', s: 1 }, { k: 'target', l: 'Target harga (Rp)', t: 'angka', s: 1 }, { k: 'papan', l: 'Papan pencatatan', s: 1, max: 50, p: 'Utama' }, { k: 'listing', l: 'Tanggal listing', t: 'date', s: 1 }, { k: 'marketCap', l: 'Kapitalisasi pasar', s: 1, max: 500, p: 'Rp600 T' }, { k: 'outstandingShares', l: 'Saham beredar', s: 1, max: 500, p: '150 miliar' },
      { t: 'judul', l: 'Kontak' }, { k: 'website', l: 'Website', s: 1, max: 255 }, { k: 'logo', l: 'Link logo', s: 1, max: 255 }, { k: 'phone', l: 'Telepon', s: 1, max: 500 }, { k: 'email', l: 'Email', s: 1, max: 500 }, { k: 'address', l: 'Alamat', t: 'area', r: 2 },
      { t: 'judul', l: 'Analisis' }, { k: 'rek', l: 'Rekomendasi', t: 'select', s: 1, kosong: 'Belum ada', o: pilihanSaja(REK, x.rek) }, { k: 'tags', l: 'Tag', s: 1, max: 500, p: 'Banking, BUMN' }, { k: 'ringkas', l: 'Ringkasan singkat', t: 'area', r: 3, h: 'Tampil paling atas di profil' }, { k: 'profil', l: 'Ringkasan bisnis', t: 'area' }, { k: 'business', l: 'Bisnis dalam satu kalimat' }, { k: 'sudut', l: 'Sudut investasi', t: 'area', r: 3 }, { k: 'risiko', l: 'Ringkasan risiko', t: 'area', r: 3 },
      kotakUlang('risikoUtama', 'Risiko utama'), kotakUlang('risikoKunci', 'Risiko kunci', 'Kalau diisi, ini yang dipakai menggantikan risiko utama'), kotakUlang('segmen', 'Segmen bisnis'), kotakUlang('unggul', 'Keunggulan'),
      { t: 'judul', l: 'Keuangan' }, kotakUlang('sorotan', 'Sorotan keuangan'), kotakUlang('rasio', 'Rasio keuangan'), { k: 'lain', gambar: (id, v) => `<textarea id="${id}" hidden aria-label="Isian tambahan dari AI">${esc(v)}</textarea>` },
    ];
  },
  cek(v, x) {
    const inti = v.kode.replace(/\.JK$/, ''), sama = x.id && v.kode === x.kode.toUpperCase();
    return !sama && !/^[A-Z]{4,5}(\.JK)?$/.test(v.kode) ? ['kode', KODE[1]] : K('emiten')?.rows.some(y => y.id !== x.id && y.kode === inti) ? ['kode', `${inti} sudah punya profil`] : null;
  },
  simpan(v, x) {
    const data = { id: x.id, ...v, listing: v.listing == null ? null : iso(v.listing), lain: v.lain ? JSON.parse(v.lain) : undefined, ...Object.fromEntries(KUNCI_ULANG.map(k => [k, JSON.parse(v[k] || '[]')])) }, kode = v.kode.split('.')[0];
    return { nama: 'emiten.lengkap', data, pesan: `Profil ${kode} disimpan`, jenis: 'Emiten', fn: ref => {
      delete ISI_EMITEN[x.r]; delete S.naskah['isi' + ref.id]; if (S.isiAi === x.r) S.isiAi = null; const l = K('emiten')?.rows, o = { kode, nama: v.nama, sektor: v.sektor, rek: v.rek, profil: v.profil, risiko: v.risiko, day: T };
      if (l) x.id ? ubahBaris('emiten', x.id, o) : l.unshift({ id: ref.id, dok: 0, ...o });
    } };
  },
};

/* ---------- Mengisi form dari AI atau JSON ----------
   Cuma mengisi form yang sedang dibuka. Yang kosong di hasilnya nggak menimpa isian yang sudah ada. */
function terapkanProfil(r, d) {
  const kunci = 'form:emitenisi:' + r, x = ISI_EMITEN[r] || {}, p = d.company_profile && typeof d.company_profile === 'object' ? d.company_profile : {}, isi_ = { ...DRAF[kunci] }, ada = v => v != null && typeof v !== 'object' && String(v).trim() !== '';
  const taruh = (k, v) => { if (ada(v)) isi_['fm-' + k] = String(v).trim(); };
  for (const [k, v] of Object.entries({ nama: d.company_name, deskripsi: d.description, sektor: d.sector, sub: d.sub_sector, industri: d.industry, papan: p.board, website: p.website, marketCap: p.marketCap, outstandingShares: p.outstandingShares, address: p.address, phone: p.phone, email: p.email, business: p.business, tags: Array.isArray(p.tags) ? p.tags.filter(ada).join(', ') : p.tags })) taruh(k, v);
  for (const [k, v] of [['sorotan', d.financial_highlights], ['rasio', d.financial_ratios], ['risikoUtama', d.main_risks]]) if (Array.isArray(v) && v.length) isi_['fm-' + k] = JSON.stringify(v);
  const lain_ = Object.fromEntries(['industry', 'board', 'listingDate', 'website'].filter(k => ada(p[k])).map(k => [k, String(p[k])])); if (Object.keys(lain_).length) isi_['fm-lain'] = JSON.stringify(lain_);
  const n = Object.keys(isi_).filter(k => isi_[k] !== DRAF[kunci]?.[k] && isi_[k] !== (typeof x[k.slice(3)] === 'object' ? JSON.stringify(x[k.slice(3)]) : String(x[k.slice(3)] ?? ''))).length;
  if (!n) return 0;
  DRAF[kunci] = isi_; S.isiAi = r; const i = S.stack.findIndex(c => c.k === 'form' && c.id === 'emitenisi:' + r); $('insp').dataset.key = ''; S.stack = i < 0 ? [{ k: 'form', id: 'emitenisi:' + r }] : S.stack.slice(0, i + 1); render(true); return n;
}
const drafEmiten = r => { const d = DRAF['form:emitenisi:' + r] || {}, x = ISI_EMITEN[r] || {}; return k => d['fm-' + k] ?? (typeof x[k] === 'number' ? nf(x[k], String(x[k]).split('.')[1]?.length || 0) : x[k]) ?? ''; };
F.emitenai = {
  judul: () => 'Isi dari PDF dengan AI', ambil: r => { const f = drafEmiten(r); return ISI_EMITEN[r] && { r, kode: f('kode'), nama: f('nama'), harga: f('harga'), maks: ISI_EMITEN[r].maks }; }, tombol: 'Periksa dulu',
  pesan: 'AI membaca laporan keuangan atau profil perusahaannya, lalu mengisi form. Hasilnya belum disimpan sampai kamu menekan Simpan.',
  isi: x => [{ k: 'kode', l: 'Kode', s: 1, w: 1, max: 10, besar: 1 }, { k: 'harga', l: 'Harga sekarang (Rp)', t: 'angka', s: 1, h: 'Buat menghitung valuasi' }, { k: 'nama', l: 'Nama perusahaan' }, { k: 'pdf', l: 'Dokumen PDF', t: 'file', multi: 1, kumpul: 1, accept: '.pdf', h: `Paling banyak ${x.maks.n} file, masing-masing sampai 20 MB` }],
  cek(v, x) { const l = v.pdf, besar = l.find(f => f.size > 20971520), kirim_ = sum(l, f => f.size > 15e5 ? f.size * 1.37 : f.size); return l.length > x.maks.n ? ['pdf', `Paling banyak ${x.maks.n} file sekaligus`] : besar ? ['pdf', `${besar.name} lebih besar dari 20 MB`] : x.maks.semua && kirim_ > x.maks.semua * .97 ? ['pdf', `Totalnya lebih besar dari yang diterima server ini, sekitar ${mb(Math.floor(x.maks.semua / 1.37))}. Kurangi filenya`] : null; },
  simpan: (v, x) => { S.siap = { ...v, r: x.r }; openD('yakin', 'emiten.ai:' + x.r, true); },
};
/* File di atas 1,5 MB dikirim sebagai teks, sama dengan form lama, karena batas per file di server lebih kecil dari batas satu kiriman */
const jadiTeks = f => new Promise((ok, no) => { const b = new FileReader(); b.onload = () => ok(b.result); b.onerror = () => no(new Error(`${f.name} nggak bisa dibaca`)); b.readAsDataURL(f); });
YAKIN['emiten.ai'] = r => {
  const v = S.siap; if (v?.r !== r) return; const l = v.pdf || [];
  return {
    judul: `Baca ${l.length ? `${l.length} PDF` : 'profil'} ${esc(v.kode)} dengan AI?`, isi: `Memakai kuota OpenRouter sekali jalan, dan ${l.length ? 'isi PDF-nya dikirim ke penyedia modelnya' : '<b class="warn">tanpa PDF angkanya cuma perkiraan model</b>, jadi jangan dipakai tanpa dicek'}. Isian form yang sama ditimpa, tapi belum ada yang disimpan ke situs. Bisa sampai beberapa menit.`,
    fakta: [['Emiten', `${esc(v.kode)}${v.nama ? `, ${esc(v.nama)}` : ''}`], ...l.map((f, i) => [`File ${i + 1}`, `<span style="overflow-wrap:anywhere">${esc(f.name)}</span>`])], tombol: 'Baca sekarang', c: 'main',
    lakukan: async () => {
      let teks_; try { teks_ = await Promise.all(l.filter(f => f.size > 15e5).map(jadiTeks)); } catch (e) { return toast(e.message); }
      const kecil = l.filter(f => f.size <= 15e5), asal_ = puncak(); $('canvas').classList.add('is-busy'); setTimeout(() => { if (S.kirim) toast('AI sedang membaca. Biarkan halaman ini terbuka.', null, null, true); }, 400);
      kirim('emiten.ai', { kunci: kunciBaru(), catatan_log: `Isian ${v.kode} dibaca AI`, kode: v.kode, nama: v.nama, harga: v.harga ?? undefined, pdf_files: kecil.length ? kecil : undefined, pdf_base64: teks_.length ? teks_ : undefined }, ref => {
        delete BERKAS[`form:emitenai:${r}:pdf`]; delete DRAF['form:emitenai:' + r]; S.siap = null; if (!ref.hasil || !ISI_EMITEN[r]) return toast('Hasilnya nggak bisa dipakai. Coba sekali lagi.');
        /* Kalau panelnya sudah ditinggal, isiannya tetap disimpan sebagai draf */
        const pindah = puncak() !== asal_, n = terapkanProfil(r, ref.hasil); toast(n ? `${n} isian terisi${pindah ? '' : ', belum disimpan'}` : 'AI nggak menemukan isian baru di dokumennya');
      }).finally(() => $('canvas').classList.remove('is-busy'));
    },
  };
};
const promptEmiten = ({ kode, nama, harga }) => `You are a professional Equity Research Analyst focused on the Indonesian stock market (IDX). Provide comprehensive profile and financial estimates for the given company in JSON format exactly matching the schema provided. Format the monetary values in Indonesian Rupiah (e.g. 'Rp 100,5 T', 'Rp 15,2 T') and percentages with commas (e.g. '12,5%'). CRITICAL: If source document text is provided, extract the data STRICTLY from the text. Do not hallucinate or guess numbers. If a specific metric is not found in the text, return null or an empty string. CRITICAL: ALL text values (description, business summary, risks, etc) MUST be written in Bahasa Indonesia. Translate them if the source document is in English. CRITICAL: DO NOT translate or modify the JSON keys. The output MUST exactly match the JSON schema keys provided.

===

Generate data for Ticker: ${kode || '[TICKER]'} (Company: ${nama || '[NAMA PERUSAHAAN]'}).${harga ? ` The current stock price is Rp ${harga}. Use this for valuation metrics if relevant.` : ''} Return a JSON object with this exact structure:
{
  "company_name": "Full legal name of the company",
  "description": "A professional summary of the company's main business, market position, and strengths. (1-2 paragraphs)",
  "sector": "The company's primary sector (e.g., Financials, Energy, Consumer Goods)",
  "sub_sector": "The company's sub-sector",
  "industry": "Industry name",
  "company_profile": {
    "board": "Utama or Pengembangan",
    "listingDate": "e.g., 10 November 2003",
    "website": "Company website URL",
    "business": "Short description of business activities",
    "marketCap": "e.g., Rp 600 T",
    "outstandingShares": "e.g., 150 Miliar",
    "address": "Company headquarters address",
    "phone": "Company phone number",
    "email": "Corporate secretary email",
    "tags": ["Array", "of", "3-4", "keywords", "like", "Bluechip", "SOE"]
  },
  "main_risks": [
    "Array of 4-5 main business or macroeconomic risks facing the company"
  ],
  "financial_highlights": [
    { "title": "Net Profit", "value": "Rp X T", "change": "+Y%", "type": "up", "icon": "TrendingUp" },
    { "title": "Total Assets", "value": "Rp Z T", "change": "+W%", "type": "up", "icon": "Building2" }
  ],
  "financial_ratios": [
    { "name": "PER", "value": "XX,Xx", "period": "TTM", "change": "+Y%" },
    { "name": "PBV", "value": "X,Xx", "period": "TTM", "change": "-Z%" },
    { "name": "ROE", "value": "XX,X%", "period": "TTM", "change": "+W%" }
  ]
}`;
const bacaJson = s => JSON.parse(s.trim().replace(/^```(json)?\s*/, '').replace(/```\s*$/, ''));
F.emitenjson = {
  judul: () => 'Tempel JSON', ambil: r => ISI_EMITEN[r] && { r }, tombol: 'Isi ke form', lebar: true, pesan: x => `Buat kalau AI di sini kehabisan kuota. Salin perintahnya ke ChatGPT atau Claude bersama isi laporannya, lalu tempel jawabannya.<span class="alat" style="margin:10px 0 0">${B(ic('copy') + 'Salin perintah', 'kel:emiten.perintah:' + esc(x.r))}</span>`,
  isi: () => [{ k: 'json', l: 'Jawaban JSON', t: 'area', r: 14, w: 1, p: '{ "company_name": "PT Telkom Indonesia", ... }' }],
  cek: v => { let d; try { d = bacaJson(v.json); } catch { return ['json', 'Tulisannya belum JSON yang benar. Cek tanda kutip dan komanya']; } return !d || typeof d !== 'object' || Array.isArray(d) ? ['json', 'Isinya harus berbentuk objek, diawali kurung kurawal'] : null; },
  simpan: (v, x) => { const n = terapkanProfil(x.r, bacaJson(v.json)); if (n) delete DRAF['form:emitenjson:' + x.r]; toast(n ? `${n} isian terisi, belum disimpan` : 'Nggak ada isian yang dikenal di JSON itu'); },
};
AKSI['emiten.perintah'] = r => { const f = drafEmiten(r); copy(promptEmiten({ kode: f('kode'), nama: f('nama'), harga: f('harga') }), 'Perintahnya disalin'); };

/* ---------- Tulisan dan dokumen yang dikaitkan ---------- */
const KAIT = { artikel: ['Artikel', 'Cari judul artikel'], dok: ['Keterbukaan informasi', 'Cari judul atau kode'] };
function mulaiKait(r) { const x = S.naskah['isi' + r]; if (S.kait?.r !== r || S.kait.asal !== x) S.kait = { r, asal: x, artikel: [...x.artikel], dok: [...x.dok], hasil: {}, q: {} }; return S.kait; }
const barisKait = (j, x, ada, tetap) => `<li><label class="pil"><input type="checkbox" class="cek" data-kait="${j}:${x.id}" ${ada ? 'checked' : ''} ${tetap ? 'disabled' : ''}><span>${esc(x.judul || 'Tanpa judul')}${x.ket || x.jenis ? `<small>${esc(x.ket || x.jenis)}</small>` : ''}</span></label></li>`;
const isiKait = (j, s) => { const l = s.hasil[j]; return !l ? '' : l.muat ? '<p class="say">Mencari...</p>' : l.gagal ? `<p class="say down">${esc(l.gagal)}</p>` : (b => b.length ? `<ul class="kait">${b.map(x => barisKait(j, x, false)).join('')}</ul>` : `<p class="say">Nggak ada ${s.q[j] ? 'yang cocok' : 'lagi'}.</p>`)(l.filter(x => !s[j].some(y => y.id === x.id))); };
DET.emitenkait = r => {
  const p = K('emiten')?.rows.find(x => x.id === r); if (!p) return; const isi_ = rinci('isi' + r, () => API.menu('emitenisi', { id: r }), () => ''), x = S.naskah['isi' + r]; if (!x || x.muat || x.gagal) return { title: 'Tulisan dan dokumen', lebar: true, body: isi_ };
  const s = mulaiKait(r), asli = new Set(x.dok.map(d => d.id));
  return {
    title: `Tulisan dan dokumen ${esc(p.kode)}`, lebar: true, body: Object.entries(KAIT).map(([j, [l, h]]) => `<div><h3>${l}</h3>${s[j].length ? `<ul class="kait">${s[j].map(y => barisKait(j, y, true, j === 'dok' && asli.has(y.id))).join('')}</ul>` : '<p class="say">Belum ada yang dikaitkan.</p>'}${j === 'dok' ? '<p class="bantu">Satu dokumen selalu milik satu emiten. Yang dipilih di sini pindah ke emiten ini. Buat melepasnya, pilih dari emiten yang benar.</p>' : ''}<input class="in" type="search" data-kaitcari="${j}" placeholder="${h}" aria-label="${h}" value="${esc(s.q[j] || '')}" style="margin:10px 0 6px"><div data-kaithasil="${j}">${isiKait(j, s)}</div></div>`).join(''),
    foot: B('Batal', S.stack.length > 1 ? 'pop' : 'close') + B('Simpan', 'kel:emiten.kait:' + r, 'main'),
  };
};
let jedaKait;
function cariKait(j) {
  const s = S.kait, q = s.q[j].trim(), tulis = () => { const e = $('insp').querySelector(`[data-kaithasil="${j}"]`); if (e && S.kait === s) e.innerHTML = isiKait(j, s); };
  s.hasil[j] = { muat: 1 }; tulis(); clearTimeout(jedaKait); jedaKait = setTimeout(() => API.menu('emitenisi', { cari: j, q }).then(d => { if (s.q[j].trim() === q) s.hasil[j] = d.rows; }).catch(e => { s.hasil[j] = { gagal: e.message }; }).then(tulis), 300);
}
document.addEventListener('input', e => { const j = e.target.dataset?.kaitcari; if (j && S.kait) { S.kait.q[j] = e.target.value; cariKait(j); } });
document.addEventListener('focusin', e => { const j = e.target.dataset?.kaitcari; if (j && S.kait && !S.kait.hasil[j]) { S.kait.q[j] ||= ''; cariKait(j); } });
document.addEventListener('change', e => { const d = e.target.dataset?.kait; if (!d || !S.kait) return; const [j, i] = d.split(':'), s = S.kait; if (e.target.checked) { const x = (Array.isArray(s.hasil[j]) ? s.hasil[j] : []).find(y => y.id === +i); if (x) s[j].push(x); } else s[j] = s[j].filter(y => y.id !== +i); paintInsp(); });
AKSI['emiten.kait'] = r => { const s = S.kait, p = K('emiten').rows.find(x => x.id === r); if (s?.r !== r || !p) return; change('emiten.kait', { id: r, artikel: s.artikel.map(x => x.id), dok: s.dok.map(x => x.id) }, `Tulisan dan dokumen ${p.kode} disimpan`, 'Emiten', () => { delete S.naskah['isi' + r]; S.kait = null; ubahBaris('emiten', r, { dok: s.dok.length }); }); };
YAKIN['master.logo'] = () => { const n = K('master')?.rows.filter(x => !x.logo).length; return { judul: 'Isi logo emiten?', isi: `${n ? `${nf(n)} emiten yang logonya kosong` : 'Emiten yang logonya kosong'}, dan yang masih memakai gambar dari situs BEI, diisi link gambar Stockbit menurut kodenya. Logo yang sudah diganti sendiri nggak disentuh. Kode yang gambarnya nggak ada tetap tampil tanpa logo. Nggak bisa dibatalkan sekaligus.`, tombol: 'Isi logonya', c: 'main', lakukan: () => change('master.logo', {}, 'Logo emiten diisi', 'Emiten', () => {}) }; };

/* ---------- Alamat yang langsung membuka satu isi ----------
   Tautan admin lama ke satu tulisan, halaman, atau emiten sampai ke panel atau formnya. Bentuknya #kelola-<menu>-<isi>. */
function lewatAlamat(menu, bagian, pola, buka) { const m = pola.exec(S.bag[menu] || ''); if (m) { S.bag[menu] = bagian; setTimeout(() => buka(m[1], m[2]), 0); } }
function lewatEmiten() { lewatAlamat('emiten', 'profil', /^(isi|lihat)(\w+)$/, (apa, r) => { const p = K('emiten')?.rows.find(x => x.id === r); if (apa === 'isi' && (p || r === 'baru')) return ACT.isiemiten(r); p ? openD('emiten', p.kode) : toast('Profil emitennya sudah nggak ada'); }); }
for (const [m, t] of [['artikel', 'a'], ['katalog', 'r'], ['news', '']]) {
  const asli = KEL[m].isi;
  KEL[m].isi = d => { lewatAlamat(m, '', /^(\d+)$/, r => { const x = cariBaris(m, t + r); if (x) return lakukan(L[m].buka ? L[m].buka(x) : `open:k:${m}:${r}`);
    if (L[m].jauh) return keluarHalaman(formTulis('n', r)); /* berita lama nggak semuanya ada di sini, jadi editornya yang mencari */
    toast(`${m === 'artikel' ? 'Artikel' : 'Riset'}nya sudah nggak ada`); }); return asli(d); };
}
