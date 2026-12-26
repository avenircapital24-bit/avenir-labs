/* ================= Halaman workspace mitra ================= */
const STATUS_TULIS = { ditolak: ['Perlu revisi', 'down'], pending: ['Nunggu persetujuan', 'warn'], draft: ['Draft', ''], jadwal: ['Terjadwal', ''], terbit: ['Terbit', 'diam'] };
const JENIS = { a: 'Artikel', r: 'Riset' }, PILIHAN = 'Pilihan Editor';
const satu = id => D.tulisan.find(x => x.id === id), berstatus = s => D.tulisan.filter(x => x.status === s).sort((a, b) => b.day - a.day);
const tayang = (a, b, l = D.tulisan) => sum(l, x => D.views(x, a, b));
/* "Artikel, Edukasi" atau "Riset, BBCA, BUY" */
const golong = x => [JENIS[x.t], ...(x.t === 'r' ? [x.kode || x.kat, x.rek] : [x.kat])].filter(Boolean).join(', ');
/* Alamat editornya dari server, jadi editor lama dan baru memakai tombol yang sama. id kosong = tulisan baru */
const keEditor = (t, l, cls = 'btn', id = '') => `<a class="${cls}" href="${esc(id ? RUTE.editor[t][1].replace(':id', id.slice(1)) : RUTE.editor[t][0])}">${l}</a>`;
const tombolTulis = () => keEditor('a', ic('pen') + 'Tulis artikel') + keEditor('r', ic('doc') + 'Tulis riset');
const palingBaca = (a, b) => D.tulisan.map(c => ({ c, v: D.views(c, a, b) })).filter(x => x.v).sort((x, y) => y.v - x.v);
const kosongTulis = () => empty('Belum ada tulisan', 'Mulai dari draft. Tulisan baru tampil di situs setelah disetujui editor.', `<div class="alat">${tombolTulis()}</div>`);
const catatan = x => `<div class="kotak-teks">${esc(x.catatan)}</div>`;

/* ---------- Beranda ---------- */
/* Yang dikembalikan editor tampil dengan catatan lengkapnya, jadi penulis langsung tahu yang harus dibetulkan */
const kartuRevisi = x => `<li><button type="button" class="cell" data-do="open:k:tulisan:${esc(x.id)}">${esc(x.judul)}</button><small>${esc(golong(x))}. Dikembalikan ${lama(x.day)}</small>${x.catatan ? catatan(x) : '<p class="bantu">Editor nggak menulis catatan. Tanyakan ke tim Avenir kalau bingung.</p>'}${keEditor(x.t, ic('pen') + 'Perbaiki', 'btn main', x.id)}</li>`;
const baris_ = (x, sub, tombol) => `<li>${row({ do: 'open:k:tulisan:' + x.id, title: x.judul, sub: `${esc(golong(x))}. ${sub}` })}${tombol}</li>`;
const semuaTulis = s => `<button type="button" class="link" data-do="lihat:${s}">Semua</button>`;
V.hari = () => {
  const revisi = berstatus('ditolak'), draft = berstatus('draft'), nunggu = berstatus('pending'), jadwal = berstatus('jadwal'), n = t => D.tulisan.filter(x => x.t === t).length;
  const v = tayang(T - 29, T), v0 = tayang(T - 59, T - 30), baca = palingBaca(T - 29, T).slice(0, 5), naik = dv(v, v0);
  const judul = revisi.length ? `${nf(revisi.length)} tulisan perlu kamu perbaiki` : draft.length ? `${nf(draft.length)} draft bisa kamu lanjutkan` : nunggu.length ? 'Tinggal nunggu persetujuan' : D.tulisan.length ? 'Semua sudah beres' : `Halo, ${esc(CMS.saya.nama.split(/\s+/)[0])}`;
  const isi = [revisi.length && `${nf(draft.length)} draft`, nunggu.length && `${nf(nunggu.length)} nunggu persetujuan`, jadwal.length && `${nf(jadwal.length)} terjadwal`, `${nf(berstatus('terbit').length)} sudah terbit`].filter(Boolean).join(', ');
  const urusan = [
    revisi.length && sec('Perlu direvisi', 'Perbaiki sesuai catatan editor, lalu kirim lagi', `<ul class="revisi">${revisi.slice(0, 5).map(kartuRevisi).join('')}</ul>`, revisi.length > 5 ? semuaTulis('ditolak') : ''),
    draft.length && sec('Draft', 'Belum dikirim ke editor', `<ul class="queue">${draft.slice(0, 5).map(x => baris_(x, `Diubah ${lama(x.day)}`, keEditor(x.t, 'Lanjutkan', 'btn kecil', x.id))).join('')}</ul>`, draft.length > 5 ? semuaTulis('draft') : ''),
    nunggu.length && sec('Nunggu persetujuan', 'Sudah dikirim, lagi dibaca editor', `<ul class="queue">${nunggu.slice(0, 5).map(x => baris_(x, `Dikirim ${lama(x.day)}`, '')).join('')}</ul>`, nunggu.length > 5 ? semuaTulis('pending') : ''),
    jadwal.length && sec('Terjadwal', '', `<ul class="queue">${jadwal.slice(0, 5).map(x => baris_(x, `Terbit ${tglJam(x.day, x.jam)}`, '')).join('')}</ul>`, jadwal.length > 5 ? semuaTulis('jadwal') : ''),
  ].filter(Boolean).join('');
  const paling = sec('Paling dibaca', '30 hari terakhir', baca.length ? `<ol class="baca">${baca.map(({ c, v: k }, i) => `<li><button type="button" data-do="open:k:tulisan:${esc(c.id)}"><i>${i + 1}</i><span><b>${esc(c.judul)}</b><small>${esc(golong(c))}</small></span><em>${nf(k)}</em></button></li>`).join('')}</ol>` : empty('Belum ada tayangan', 'Muncul begitu tulisanmu mulai dibaca.'), baca.length ? '<a class="link" href="#statistik">Rincian</a>' : '');
  return {
    html: top(judul, isi + '.', tombolTulis(), `Beranda, ${tglx(T)}`)
      + (D.profil ? '' : `<div class="pg">${sec('Kamu belum terdaftar sebagai mitra', 'Daftar dulu supaya bisa ikut pembagian pendapatan.', `<a class="btn main" href="${esc(RUTE.daftar)}">Daftar sekarang</a>`)}</div>`)
      + figs([['Tayangan', nf(v), `30 hari terakhir${v0 ? `, <span class="${naik.cls} n">${naik.txt}</span>` : ''}`, 'statistik'], ['Tulisan', nf(D.tulisan.length), `${nf(n('r'))} riset, ${nf(n('a'))} artikel`, 'tulisan'], ...D.pendapatan.map(p => [esc(p.l), rpx(p.v), esc(p.ket), ...(RUTE.honor ? ['honor:'] : [])])])
      + `<div class="pg kerja-">${urusan ? `<div class="tumpuk w7">${urusan}</div>` : D.tulisan.length ? `<div class="tumpuk w7">${polos(empty('Nggak ada yang perlu dikerjakan', 'Draft, revisi, dan yang nunggu persetujuan muncul di sini.'))}</div>` : `<div class="tumpuk w7">${polos(kosongTulis())}</div>`}<div class="tumpuk w5">${paling}</div></div>`,
  };
};

/* ---------- Tulisan ----------
   Artikel dan riset dalam satu daftar. Saringan jenis juga dipakai alamat #tulisan-artikel dan #tulisan-riset. */
const bintang = x => x.t !== 'a' ? '' : `<button type="button" class="bintang" data-do="pilihan:${esc(x.id)}" aria-pressed="${!!x.badge}" aria-label="${x.badge ? 'Lepas dari' : 'Jadikan'} Pilihan Editor, ${esc(x.judul)}" title="${x.badge ? 'Lepas dari' : 'Jadikan'} Pilihan Editor">${ic('star')}</button>`;
const waktuTulis = x => x.status === 'terbit' ? 'Terbit' : x.status === 'jadwal' ? 'Dijadwalkan' : 'Diubah';
L.tulisan = {
  satuan: 'tulisan', hint: 'Cari judul, kategori, atau kode emiten', data: () => [...D.tulisan].sort((a, b) => b.day - a.day), cari: x => `${x.judul} ${x.kat} ${x.kode || ''} ${x.rek || ''} ${x.badge || ''}`,
  tab: { opsi: () => [['semua', 'Semua'], ['ditolak', 'Perlu revisi'], ['draft', 'Draft'], ['pending', 'Nunggu persetujuan'], ['jadwal', 'Terjadwal'], ['terbit', 'Terbit']], ...cbg(x => x.status) },
  saring: [{ k: 'jenis', l: 'Artikel dan riset', o: () => [['a', 'Artikel saja'], ['r', 'Riset saja']], cocok: (x, v) => x.t === v }],
  massal: [{ k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', `hapus.tulisan:${l.map(x => x.id).join(',')}`) }],
  kolom: [
    { l: 'Judul', v: x => x.judul, sub: x => `${esc(golong(x))}${x.badge ? `. ${esc(x.badge)}` : ''}`, s: x => x.judul },
    { l: 'Pilihan editor', drop: 1, v: bintang, s: x => x.badge ? 0 : 1 },
    { l: 'Tayangan', hp: 'Tayangan', num: 1, v: x => nf(x.tayang), s: x => x.tayang, nihil: x => !x.tayang },
    { l: 'Status', hp: '', pos: 'status', v: x => tag(...STATUS_TULIS[x.status]), s: x => Object.keys(STATUS_TULIS).indexOf(x.status) },
    { l: 'Tanggal', hp: '', pos: 'kanan', v: x => tgl(x.day), s: x => x.day },
  ],
  grup: { kol: 'Tanggal', f: perBulan(x => x.day) },
  kosong: ['Belum ada tulisan', 'Tulisan pertamamu dimulai dari tombol Tulis artikel atau Tulis riset.'],
  detail: x => {
    const c14 = Array.from({ length: 14 }, (_, k) => x.daily[T - 13 + k]), ket = x.status === 'ditolak' ? 'Catatan editor' : 'Catatan editor sebelumnya';
    return {
      title: JENIS[x.t],
      body: `<div><p class="jdl">${esc(x.judul)}</p><p class="say" style="margin-top:6px">${tag(...STATUS_TULIS[x.status])}</p></div>
        ${x.catatan ? `<div><h3>${ket}</h3>${catatan(x)}</div>` : x.status === 'ditolak' ? '<p class="say">Editor nggak menulis catatan. Tanyakan ke tim Avenir kalau bingung.</p>' : ''}
        ${x.tayang ? `<div><h3>14 hari terakhir</h3>${grafik({ id: 'isi14', h: 96, jenis: 'batang', kecil: true, seri: [{ l: 'Tayangan', v: c14 }], fx: nf, v: nf(sum(c14)), sub: 'tayangan dalam 14 hari', head: k => `tayangan, ${tglx(T - 13 + k)}`, lab: k => tgl(T - 13 + k), aria: 'Tayangan 14 hari terakhir' })}</div>` : ''}
        ${facts([[waktuTulis(x), `${thn(x.day)}${x.jam ? `, ${esc(x.jam)}` : ''}`], ...(x.t === 'r' ? [['Sektor', esc(x.kat || '-')], ['Kode emiten', esc(x.kode || '-')], ['Rekomendasi', esc(x.rek || 'Tanpa rekomendasi')], ...(x.tipe ? [['Tipe', esc(x.tipe)]] : [])] : [['Kategori', esc(x.kat || '-')], ['Badge', esc(x.badge || '-')]]), ['Total tayangan', nf(x.tayang)], ['Suka', nf(x.suka)], ['Komentar', nf(x.komentar)], ['Dibagikan', nf(x.bagikan)]])}
        ${x.url || x.t === 'a' ? `<div class="aksi-">${x.url ? keluar(x.url, ic('out') + 'Lihat di situs', 'link') : ''}${x.t === 'a' ? `<button type="button" class="link" data-do="pilihan:${esc(x.id)}">${ic('star')}${x.badge ? 'Lepas dari' : 'Jadikan'} Pilihan Editor</button>` : ''}</div>` : ''}
        ${['terbit', 'jadwal'].includes(x.status) ? `<p class="bantu">${x.status === 'terbit' ? 'Kalau diubah, tulisan ini turun dari situs sampai disetujui lagi.' : 'Kalau diubah, jadwalnya batal dan tulisannya perlu disetujui lagi.'}</p>` : ''}`,
      foot: tombolHapus('tulisan', x) + keEditor(x.t, x.status === 'ditolak' ? 'Perbaiki di editor' : 'Buka di editor', 'btn main', x.id),
    };
  },
};
V.tulisan = () => {
  const n = s => berstatus(s).length;
  return { html: top(n('ditolak') ? `${nf(n('ditolak'))} tulisan perlu kamu perbaiki` : `${nf(n('terbit'))} tulisan sudah terbit`, 'Semua artikel dan risetmu, dari draft sampai terbit.', tombolTulis(), 'Tulisan') + grid(polos(D.tulisan.length ? daftar('tulisan') : kosongTulis())) };
};
bisaHapus('tulisan', 'tulisan', 'dihapus permanen dari akunmu dan dari situs, termasuk cover dan catatan tayangannya. Ini nggak bisa dibatalkan.', ids => { D.tulisan = D.tulisan.filter(x => !ids.includes(x.id)); });
/* Badge lain yang dipasang editor ikut hilang kalau bintangnya dilepas, jadi yang itu ditanyakan dulu */
const gantiPilihan = (id, v) => change('artikel.pilihan', { id, pilihan: v }, v ? 'Masuk Pilihan Editor' : 'Keluar dari Pilihan Editor', 'Tulisan', () => { const x = satu(id); if (x) x.badge = v ? PILIHAN : ''; });
YAKIN.pilihan = id => { const x = satu(id); return x && { judul: `Lepas badge ${x.badge}?`, isi: `<b>${esc(x.judul)}</b> sekarang memakai badge <b>${esc(x.badge)}</b>. Kalau dilepas, badge itu hilang. Bintangnya bisa ditekan lagi, tapi isinya jadi Pilihan Editor.`, tombol: 'Lepas badge', lakukan: () => gantiPilihan(id, false) }; };

/* ---------- Statistik ---------- */
const barisJenis = () => D.tulisan.filter(x => !S.jenis || x.t === S.jenis);
L.bacaan = {
  satuan: 'tulisan', hint: 'Cari judul', data: () => { const r = rng(); return barisJenis().filter(x => x.tayang || x.status === 'terbit').sort((a, b) => D.views(b, r.a, r.b) - D.views(a, r.a, r.b) || b.day - a.day); }, cari: x => `${x.judul} ${x.kat} ${x.kode || ''}`, buka: x => 'open:k:tulisan:' + x.id,
  kolom: [
    { l: 'Judul', v: x => x.judul, sub: x => esc(golong(x)), s: x => x.judul },
    { l: 'Periode ini', hp: '', num: 1, pos: 'kanan', v: x => { const r = rng(); return `<b>${nf(D.views(x, r.a, r.b))}</b>`; }, s: x => { const r = rng(); return D.views(x, r.a, r.b); } },
    { l: 'Sejak awal', num: 1, v: x => nf(x.tayang), s: x => x.tayang, nihil: x => !x.tayang },
    { l: 'Suka', num: 1, v: x => nf(x.suka), s: x => x.suka, nihil: x => !x.suka }, { l: 'Komentar', num: 1, v: x => nf(x.komentar), s: x => x.komentar, nihil: x => !x.komentar }, { l: 'Dibagikan', num: 1, v: x => nf(x.bagikan), s: x => x.bagikan, nihil: x => !x.bagikan },
  ],
  kosong: ['Belum ada tayangan', 'Muncul begitu tulisanmu terbit dan dibaca.'],
};
V.statistik = () => {
  const r = rng(), l = barisJenis(), hari = (a, b) => Array.from({ length: Math.max(0, b - a + 1) }, (_, k) => tayang(a + k, a + k, l)), v = hari(r.a, r.b), t = sum(v), p = r.cmp ? hari(r.pa, r.pb) : null, pt = p ? sum(p) : 0, puncak_ = v.indexOf(Math.max(...v)), r_ = { ...r, cmp: r.cmp && pt > 0 };
  const j = x => tayang(r.a, r.b, D.tulisan.filter(c => c.t === x)), o = { id: 'tayang', h: 190, d: 250, jenis: 'garis', nol: true, seri: [{ l: 'Tayangan', v }], lawan: p, lawanAwal: pt, fx: nf, v: nf(t), sub: `tayangan, ${r.label}`, head: i => tglx(r.a + i), lab: i => tgl(r.a + i), pick: i => openD('hari', String(r.a + i)), aria: 'Tayangan per hari', tabel: () => table([['Tanggal'], ['Tayangan', 1]], v.map((x, i) => `<tr>${td(tglx(r.a + i))}${num(nf(x))}</tr>`).reverse()) };
  return {
    html: top(t ? `${nf(t)} tayangan` : 'Belum ada tayangan di periode ini', `Tulisanmu dibuka pembaca, ${r.label}. Kunjungan admin nggak dihitung.`, rangeBtn(), 'Statistik')
      + figs([['Tayangan', nf(t), delta(t, pt, r_)], ['Rata-rata', nf(t / r.n, t / r.n < 10 ? 1 : 0), 'per hari'], ['Riset dan artikel', `${nf(j('r'))} : ${nf(j('a'))}`, 'riset dibanding artikel'], ['Paling ramai', t ? nf(v[puncak_]) : '-', t ? tgl(r.a + puncak_) : 'belum ada']])
      + grid(sec('Per hari', '', `<div class="atur-g">${seg('jenis', S.jenis, [['', 'Semua'], ['r', 'Riset'], ['a', 'Artikel']], 'Jenis tulisan')}</div>${grafik(o)}<div class="kaki-g">${S.tbl.has('tayang') ? '' : togelLawan(o)}</div>`, tblBtn('tayang')), sec('Per tulisan', S.jenis ? `${JENIS[S.jenis]} saja, mengikuti pilihan di atas` : '', daftar('bacaan'))),
  };
};
DET.hari = d => {
  const i = +d, l = barisJenis().map(c => [c, c.daily[i] || 0]).filter(x => x[1]).sort((a, b) => b[1] - a[1]);
  return { title: tglx(i), body: `<div><p class="big">${nf(sum(l, x => x[1]))}</p><p>tayangan hari itu</p></div>${l.length ? `<div><h3>Yang dibaca</h3><div class="bars">${l.slice(0, 12).map(([c, n]) => bar(c.judul, nf(n), n / l[0][1], { do: 'push:k:tulisan:' + c.id })).join('')}</div></div>` : '<p class="say">Nggak ada tulisan yang dibaca hari itu.</p>'}`, foot: '' };
};

/* ---------- Profil ---------- */
V.profil = () => {
  const p = D.profil, u = CMS.saya, isi = v => v ? esc(v) : '-', tautan = /^https?:\/\//i.test(p?.portofolio || '');
  return {
    html: top(esc(u.nama), 'Data mitramu dan rekening buat pembayaran.', `<a class="btn main" href="${esc(RUTE.profil)}">${ic('pen')}Ubah profil dan foto</a>`, 'Profil')
      + grid(
        sec('Akun', '', `<div class="orang">${u.foto ? `<img src="${esc(u.foto)}" alt="" width="52" height="52">` : `<span class="face" aria-hidden="true">${esc(inisial())}</span>`}<div><b>${esc(u.nama)}</b><small>${esc(u.email)}</small></div></div>${facts([['Status', p ? p.aktif ? tag('Mitra aktif', 'diam') : tag('Menunggu verifikasi', 'warn') : tag('Belum terdaftar', 'warn')]])}${p ? '' : `<a class="btn main" href="${esc(RUTE.daftar)}">Daftar jadi mitra</a>`}`, '', 'w6'),
        p ? sec('Rekening', 'Honor ditransfer ke sini', facts([['Bank', isi(p.bank)], ['Nomor rekening', isi(p.rekening)], ['Atas nama', isi(p.atasNama)]]) + '<p class="bantu">Kalau rekening atau data mitramu berubah, kabari tim Avenir supaya diganti.</p>', '', 'w6') : '',
        p ? sec('Data mitra', '', facts([['Sertifikasi', isi(p.sertifikasi)], ['Spesialisasi', isi(p.spesialisasi)], ['Portofolio', tautan ? `<a class="taut" href="${esc(p.portofolio)}" target="_blank" rel="noopener noreferrer">${esc(p.portofolio)}</a>` : isi(p.portofolio)]])) : ''),
  };
};
