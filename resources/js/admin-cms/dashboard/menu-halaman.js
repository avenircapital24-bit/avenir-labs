/* ================= Halaman statis =================
   Tampil di Web Settings. Isinya dibagi per bagian, dan bentuk tiap bagian mengikuti kuncinya: hero, features, testimonials, content, atau data lain. */
const JENIS_BAGIAN = { hero: 'Pembuka', features: 'Daftar fitur', testimonials: 'Testimoni', content: 'Isi tulisan' };
const cariHalaman = r => K('halaman')?.rows.find(x => x.id === r);
const bagianHalaman = (r, tampil) => rinci('hal' + r, () => API.menu('halaman', { id: r }), d => tampil(d.bagian));
const cariBagian = r => { const [h, b] = r.split('.'), x = S.naskah['hal' + h]?.bagian?.find(y => y.id === b); return x && { ...x, hal: h }; };
L.halaman = {
  satuan: 'halaman', hint: 'Cari judul atau alamat', data: () => K('halaman').rows, cari: x => `${x.nama} ${x.slug}`,
  kolom: [{ l: 'Halaman', v: x => x.nama, sub: x => `/p/${esc(x.slug)}`, s: x => x.nama }, { l: 'Bagian', num: 1, v: x => x.bagian ? nf(x.bagian) : '<span class="warn">Belum ada</span>', c: x => x.bagian, s: x => x.bagian }, { l: 'Status', hp: '', pos: 'status', v: x => tag(x.aktif ? 'Tampil di situs' : 'Disembunyikan', x.aktif ? 'diam' : 'mati'), s: x => x.aktif ? 0 : 1 }, { l: 'Diubah', v: x => thn(x.day), s: x => x.day, nihil: x => x.day == null }],
  detail: x => ({ title: 'Halaman statis', body: `<div><p class="jdl">${esc(x.nama)}</p><p class="say" style="margin-top:4px;color:var(--mute)">/p/${esc(x.slug)}</p></div>${facts([['Status', tag(x.aktif ? 'Tampil di situs' : 'Disembunyikan', x.aktif ? 'diam' : 'mati')], ['Deskripsi di Google', esc(x.seo || 'Belum diisi')]])}<div><h3>Isi halaman</h3>${bagianHalaman(x.id, l => l.length ? `<ul class="queue">${l.map(b => `<li>${row({ do: `push:form:bagian:${x.id}.${b.id}`, icon: 'doc', title: b.nama || JENIS_BAGIAN[b.kunci] || b.kunci, sub: `${esc(JENIS_BAGIAN[b.kunci] || b.kunci)}${b.aktif ? '' : ', disembunyikan'}`, end: 'Ubah' })}</li>`).join('')}</ul>` : '<p class="say">Halaman ini belum punya bagian, jadi pengunjung melihat tulisan belum ada konten. Bagiannya dibuat developer, setelah itu isinya bisa diubah di sini.</p>')}</div>${x.aktif ? keluar('/p/' + encodeURIComponent(x.slug), 'Lihat di situs', 'link') : ''}`, foot: B('Hapus', 'push:yakin:halaman.hapus:' + x.id, 'bad') + tombolUbah('halaman', x, 'Ubah judul dan alamat') }),
  kosong: ['Belum ada halaman statis', 'Tambah halaman pertama, misalnya Syarat dan Ketentuan.'],
};
/* Alamat dirapikan dengan cara yang sama di server */
const rapikanAlamat = s => s.toLowerCase().normalize('NFKD').replace(/[^a-z0-9\s_-]/g, '').replace(/[\s_-]+/g, '-').replace(/^-|-$/g, '');
F.halaman = {
  judul: x => x ? `Ubah ${esc(x.nama)}` : 'Tambah halaman', ambil: cariHalaman, tombol: x => x ? 'Simpan' : 'Tambah halaman', pesan: x => x ? '' : 'Halaman baru langsung tampil di situs. Isinya kosong sampai developer membuat bagiannya, jadi sembunyikan dulu kalau belum siap.',
  isi: x => [{ k: 'nama', l: 'Judul', w: 1, max: 100 }, { k: 'slug', l: 'Alamat', w: !!x, max: 100, p: 'tentang-kami', h: x ? 'Di belakang /p/. Kalau diganti, link yang sudah dibagikan nggak kebuka lagi' : 'Di belakang /p/. Kosongkan biar dibuat dari judulnya' }, { k: 'seo', l: 'Deskripsi di Google', t: 'area', r: 3, max: 500 }, ...(x ? [{ k: 'aktif', l: 'Tampilkan di situs', t: 'switch' }] : [])],
  cek: (v, x) => { const s = rapikanAlamat(v.slug || v.nama); return !s ? ['slug', 'Alamatnya butuh huruf atau angka'] : K('halaman').rows.some(y => y.id !== x?.id && y.slug === s) ? ['slug', `/p/${s} sudah dipakai halaman lain`] : null; },
  simpan: (v, x) => ({ nama: x ? 'page.update' : 'page.create', data: { id: x?.id, ...v }, pesan: x ? `Halaman ${v.nama} disimpan` : `Halaman ${v.nama} ditambahkan`, jenis: 'Sistem', fn: ref => { const o = { nama: v.nama, seo: v.seo, slug: ref.slug, day: T }; if (x) ubahBaris('halaman', x.id, { ...o, aktif: v.aktif }); else if (K('halaman')) K('halaman').rows.push({ id: ref.id, aktif: true, bagian: 0, ...o }); } }),
};
YAKIN['halaman.hapus'] = r => { const x = cariHalaman(r); return x && { judul: 'Hapus halaman ini?', isi: `<b>${esc(x.nama)}</b> hilang dari situs${x.bagian ? `, termasuk ${nf(x.bagian)} bagian isinya` : ''}. Link /p/${esc(x.slug)} nggak kebuka lagi, dan ini nggak bisa dibatalkan. Kalau cuma mau disembunyikan, matikan Tampilkan di situs.`, tombol: 'Hapus halaman', lakukan: () => change('page.delete', { id: r }, `Halaman ${x.nama} dihapus`, 'Sistem', () => buangBaris('halaman')([r])) }; };

/* ---------- Isi satu bagian ---------- */
const KOLOM_HERO = [{ k: 'headline', l: 'Judul besar' }, { k: 'subheadline', l: 'Kalimat di bawahnya', t: 'area', r: 3 }, { k: 'cta_text', l: 'Tulisan tombol', s: 1 }, { k: 'cta_url', l: 'Link tombol', s: 1 }];
const BUTIR = { features: { nama: 'fitur', kolom: [['title', 'Nama fitur'], ['description', 'Keterangan']], baru: { title: 'Fitur Baru', description: 'Deskripsi fitur...' } }, testimonials: { nama: 'testimoni', kolom: [['name', 'Nama pengirim'], ['role', 'Jabatan atau perusahaan'], ['comment', 'Komentar']], baru: { name: 'Nama Klien', role: 'Jabatan', comment: 'Komentar testimoni...' } } };
/* Urutan butir disimpan di kolom tersembunyi, jadi ikut ke draf seperti isian lain. Angka = butir asli, b + angka = butir baru. */
const drafBagian = x => DRAF[`form:bagian:${x.hal}.${x.id}`] || {};
const daftarButir = x => Array.isArray(x.isi.items) ? x.isi.items : [];
const urutButir = x => (drafBagian(x)['fm-urut'] ?? daftarButir(x).map((_, i) => i).join(',')).split(',').filter(Boolean);
const kolomButir = (x, b) => { const l = urutButir(x), t = [...b.kolom].at(-1)[0]; return [{ k: 'title', l: 'Judul bloknya' }, { k: 'urut', gambar: id => `<input type="text" id="${id}" value="${esc(daftarButir(x).map((_, i) => i).join(','))}" hidden aria-label="Urutan">` },
  ...l.flatMap((u, n) => { const y = u[0] === 'b' ? b.baru : daftarButir(x)[u] || {}; return [{ t: 'judul', l: `<span class="butir">${esc(b.nama[0].toUpperCase() + b.nama.slice(1))} ${n + 1} ${B('Hapus', `kel:bagian.buang:${x.hal}.${x.id}.${u}`, 'kecil')}</span>` }, ...b.kolom.map(([k, l]) => ({ k: `i${u}_${k}`, l, d: y[k] ?? '', ...(k === t ? { t: 'area', r: 2 } : { s: b.kolom.length > 2 ? 1 : 0 }) }))]; }),
  { gambar: () => `<div class="penuh">${B(ic('plus') + 'Tambah ' + b.nama, `kel:bagian.tambah:${x.hal}.${x.id}`)}</div>` }]; };
const gantiUrut = (r, f) => { const e = $('fm-urut'); if (!e) return; e.value = f(e.value.split(',').filter(Boolean)).join(','); tahan(); paintInsp(); };
AKSI['bagian.tambah'] = r => { gantiUrut(r, l => [...l, 'b' + (1 + Math.max(-1, ...l.filter(u => u[0] === 'b').map(u => +u.slice(1))))]); const e = all('#insp textarea').at(-1); e?.closest('div')?.scrollIntoView?.({ block: 'center' }); };
AKSI['bagian.buang'] = r => { const u = r.split('.')[2]; gantiUrut(r, l => l.filter(y => y !== u)); };
const jenisIsi = x => x.mentah ? 'lain' : BUTIR[x.kunci] ? 'butir' : ['hero', 'content'].includes(x.kunci) ? x.kunci : 'lain';
F.bagian = {
  judul: x => `Ubah ${esc(x.nama || JENIS_BAGIAN[x.kunci] || x.kunci)}`, ambil: cariBagian, lebar: true, tombol: 'Simpan bagian',
  pesan: x => x.mentah ? '<b class="warn">Isi bagian ini rusak dan nggak bisa dibaca.</b> Kalau disimpan, isi di bawah menggantikannya.' : '',
  isi: x => [{ k: 'nama', l: 'Nama bagian', w: 1, max: 100, h: 'Cuma buat penanda di dashboard' }, { k: 'aktif', l: 'Tampilkan bagian ini di situs', t: 'switch' }, ...{
    hero: () => KOLOM_HERO.map(c => ({ ...c, d: x.isi[c.k] ?? '' })), butir: () => kolomButir({ ...x }, BUTIR[x.kunci]).map(c => c.k === 'title' ? { ...c, d: x.isi.title ?? '' } : c),
    content: () => [{ k: 'body', l: 'Isi', d: x.isi.body ?? '', gambar: (id, v) => penulisKecil(id, v, x) }], lain: () => [{ k: 'json', l: 'Data bagian (JSON)', t: 'area', r: 12, w: 1, d: x.mentah || JSON.stringify(x.isi, null, 2), h: 'Bagian ini nggak punya form sendiri, jadi datanya diubah langsung' }],
  }[jenisIsi(x)]()],
  cek: (v, x) => { if (jenisIsi(x) === 'lain') { let o; try { o = JSON.parse(v.json); } catch { return ['json', 'Tulisannya belum JSON yang benar. Cek tanda kutip dan komanya']; } if (!o || typeof o !== 'object') return ['json', 'Isinya harus berbentuk objek, diawali kurung kurawal']; } return null; },
  simpan(v, x) {
    const j = jenisIsi(x), isi_ = j === 'lain' ? JSON.parse(v.json) : { ...x.isi };
    if (j === 'hero') for (const c of KOLOM_HERO) if (v[c.k] || c.k in isi_) isi_[c.k] = v[c.k];
    if (j === 'content') isi_.body = v.body;
    if (j === 'butir') { const b = BUTIR[x.kunci], asli = daftarButir(x); if (v.title || 'title' in isi_) isi_.title = v.title; isi_.items = v.urut.split(',').filter(Boolean).map(u => ({ ...(u[0] === 'b' ? {} : asli[u]), ...Object.fromEntries(b.kolom.map(([k]) => [k, v[`i${u}_${k}`] ?? ''])) })); }
    return { nama: 'page.section', data: { id: x.hal, bagian: x.id, nama: v.nama, isi: isi_, aktif: v.aktif }, pesan: `Bagian ${v.nama} disimpan`, jenis: 'Sistem', fn: () => { delete S.naskah['hal' + x.hal]; ubahBaris('halaman', x.hal, { day: T }); } };
  },
};

/* ---------- Penulis kecil buat isi halaman ----------
   Yang disimpan selalu kolom kodenya. Tampilan bacanya cuma dipakai kalau semua isinya aman ditampilkan di situ, dan kode baru ditulis kalau isinya diketik,
   jadi membuka lalu menyimpan nggak pernah mengubah apa-apa. */
const TAG_AMAN = /^(P|H[1-6]|UL|OL|LI|A|STRONG|B|EM|I|U|S|SUB|SUP|BLOCKQUOTE|BR|HR|SPAN|DIV|CODE|PRE|IMG|FIGURE|FIGCAPTION|TABLE|THEAD|TBODY|TR|TD|TH)$/;
function amankan(kode) {
  const d = new DOMParser().parseFromString(kode, 'text/html').body, awal = d.innerHTML;
  for (const e of all('*', d)) {
    if (!TAG_AMAN.test(e.tagName)) { e.remove(); continue; }
    for (const a of [...e.attributes]) if (!/^(href|src|alt|title|target|rel|class|style|colspan|rowspan|width|height)$/.test(a.name) || (/^(href|src)$/.test(a.name) && !/^(https?:|mailto:|tel:|\/|#)/i.test(a.value.trim()))) e.removeAttribute(a.name);
  }
  return { html: d.innerHTML, utuh: d.innerHTML === awal };
}
const ALAT_TULIS = [['bold', '<b>B</b>', 'Tebal'], ['italic', '<i>I</i>', 'Miring'], ['h2', 'Judul', 'Judul bagian'], ['h3', 'Subjudul', 'Subjudul'], ['p', 'Teks', 'Paragraf biasa'], ['insertUnorderedList', ic('list'), 'Daftar'], ['insertOrderedList', '1. 2.', 'Daftar bernomor'], ['link', ic('link'), 'Link']];
function penulisKecil(id, v, x) {
  const isi_ = drafBagian(x)[id] ?? v, { html, utuh } = amankan(isi_), kode = !utuh || S.kodeTulis;
  return `<div class="penuh kaya"><span class="label" id="${id}-l">Isi</span><div class="kaya-alat" role="toolbar" aria-label="Format tulisan">${kode ? '' : ALAT_TULIS.map(([k, l, n]) => `<button type="button" class="btn kecil" data-do="kel:tulis:${k}" title="${n}" aria-label="${n}">${l}</button>`).join('')}${utuh ? `<button type="button" class="link" data-do="kel:tulis.kode:x">${kode ? 'Tampilan biasa' : 'Kode HTML'}</button>` : ''}</div>${utuh ? '' : '<p class="bantu">Isinya memuat kode yang nggak bisa ditampilkan di sini, jadi diubah lewat kode HTML-nya.</p>'}${kode ? '' : `<div class="kaya-isi" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="${id}-l" data-kaya="${id}">${html}</div>`}<textarea class="in${kode ? ' kode' : ''}" id="${id}" rows="16" aria-labelledby="${id}-l" ${kode ? '' : 'hidden'}>${esc(v)}</textarea></div>`;
}
const simpanKaya = e => { const t = $(e.dataset.kaya); if (t) t.value = e.innerHTML === '<br>' ? '' : e.innerHTML; };
document.addEventListener('input', e => { if (e.target.dataset?.kaya) simpanKaya(e.target); });
/* Tombol formatnya nggak boleh merebut kursor dari tulisan */
document.addEventListener('mousedown', e => { if (e.target.closest?.('.kaya-alat .btn')) e.preventDefault(); });
document.addEventListener('paste', e => { const t = e.target.closest?.('[data-kaya]'), h = t && e.clipboardData?.getData('text/html'); if (!h) return; e.preventDefault(); const d = new DOMParser().parseFromString(amankan(h).html, 'text/html').body; for (const x of all('*', d)) { x.removeAttribute('style'); x.removeAttribute('class'); } document.execCommand('insertHTML', false, d.innerHTML); simpanKaya(t); });
AKSI.tulis = k => {
  const e = $('insp').querySelector('[data-kaya]'); if (!e) return; if (!e.contains(document.activeElement)) e.focus();
  if (k === 'link') { const u = prompt('Alamat linknya. Kosongkan buat melepas link.', 'https://'); if (u == null) return; const a = u.trim(); if (a && a !== 'https://' && !/^(https?:\/\/|mailto:|\/)/i.test(a)) return toast('Linknya harus diawali https://'); document.execCommand(a && a !== 'https://' ? 'createLink' : 'unlink', false, a); } else document.execCommand(...(/^(h2|h3|p)$/.test(k) ? ['formatBlock', false, `<${k}>`] : [k]));
  simpanKaya(e);
};
AKSI['tulis.kode'] = () => { S.kodeTulis = !S.kodeTulis; tahan(); paintInsp(); };
