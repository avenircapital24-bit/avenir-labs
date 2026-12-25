/* ================= Katalog riset dan artikel =================
   Baris datang dari antrean redaksi dan konten yang sudah terbit, jadi review, jadwal, dan daftarnya ada di satu halaman. */
const STATUS_TULIS = { pending: ['Nunggu persetujuan', 'warn'], jadwal: ['Terjadwal', ''], draft: ['Draft', ''], ditolak: ['Perlu revisi', 'down'], terbit: ['Terbit', 'diam'] };
const LENCANA = ['Insight', 'Analisis Makro', 'Analisis Pasar', 'Deep Dive', 'Corporate History', 'Bedah Pubex', 'Konglomerat Story', 'Thematic Research', 'Analisis Komoditas'];
const KATEGORI = ['Analisis Saham', 'Makro & Ekonomi', 'Sektor & Industri', 'Edukasi', 'Strategi Investasi', 'Aksi Korporasi', 'Market Insight'];
const TIPE_RISET = ['Equity Research', 'Thematic Research', 'Industry Research', 'Sector Research', 'Makro Research'];
const REK = ['BUY', 'HOLD', 'SELL'];
const acak = s => [...s].reduce((h, c) => (h * 33 + c.charCodeAt(0)) % 9973, 7);
function tulisan(t) {
  const u = K(t === 'r' ? 'katalog' : 'artikel'), info = x => ({ ...x, lencana: x.badge || '', pilihan: D.pilihTerpisah ? !!x.pilih : x.badge === PILIHAN });
  return [...D.queue.filter(q => q.t === t).map(q => ({ ...q, naskah: true, judul: q.title, penulis: q.author, day: q.tayang ?? T - q.umur })), ...D.contents.filter(c => c.t === t).map(c => ({ ...c, judul: c.title, penulis: c.author, status: 'terbit' }))].map(info).sort((a, b) => b.day - a.day);
}
const PILIHAN = 'Pilihan Editor';
const asal = x => x.mitra ? 'Mitra' : 'Tim internal';
const tabTulis = { opsi: () => [['semua', 'Semua'], ['pending', 'Nunggu persetujuan'], ['terbit', 'Terbit'], ['jadwal', 'Terjadwal'], ['ditolak', 'Perlu revisi'], ['draft', 'Draft']], ...cbg(x => x.status) };
/* Selama ada yang nunggu persetujuan, itu yang tampil duluan */
const tabTulisan = t => ({ ...tabTulis, awal: () => pendingTulis(t) ? 'pending' : 'semua' });
const saringPenulis = { k: 'asal', l: 'Semua penulis', o: () => ['Mitra', 'Tim internal'], cocok: (x, v) => asal(x) === v };
const massalTulis = menu => [{ k: 'setuju', l: 'Setujui', c: 'main', boleh: x => x.status === 'pending', lakukan: l => { const ids = l.map(x => x.id); change('article.approve', { ids, tanggal: iso(T) }, `${ids.length} tulisan disetujui dan terbit`, 'Konten', () => { for (const id of ids) { const q = naskah(id); if (q) { jadiTerbit(q); } } }); } }, { k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', `hapus.${menu}:${l.map(x => x.id).join(',')}`) }];
const hapusTulis = () => ids => { D.queue = D.queue.filter(q => !ids.includes(q.id)); D.contents = D.contents.filter(c => !ids.includes(c.id)); };
/* Tulisan yang baru terbit pindah dari antrean ke daftar terbit */
const jadiTerbit = q => { D.queue = D.queue.filter(x => x.id !== q.id); if (!con(q.id)) D.contents.push({ ...q, status: undefined, day: T, daily: new Array(N).fill(0), sum: new Array(N + 1).fill(0), unik: 0, likes: 0, komentar: 0 }); };
const judulTulis = l => { const n = l.filter(x => x.status === 'pending').length; return n ? `${n} tulisan nunggu persetujuan` : `${nf(l.filter(x => x.status === 'terbit').length)} tulisan sudah terbit`; };
const figsTulis = t => { const id = t === 'r' ? 'katalog' : 'artikel', l = tulisan(t), n = s => l.filter(x => x.status === s).length, v = l.filter(x => !x.naskah).map(x => con(x.id)); return [['Terbit', nf(n('terbit')), 'tampil di situs', `kelist:${id}:terbit`], ['Nunggu persetujuan', nf(n('pending')), n('ditolak') ? `${n('ditolak')} lagi perlu revisi` : 'nggak ada yang perlu revisi', `kelist:${id}:pending`], ['Draft dan terjadwal', nf(n('draft') + n('jadwal')), `${n('jadwal')} sudah ada jadwalnya`], ['Tayangan 30 hari', nf(sum(v, c => D.views(c, T - 29, T))), 'dari yang masih terbit']]; };
const faktaTulis = x => x.t === 'r' ? [['Sektor', esc(x.cat)], ['Kode emiten', esc(x.kode || '-')], ['Rekomendasi', esc(x.rek || 'Tanpa rekomendasi')], ['Tipe', esc(x.tipe || '-')], ['Format', esc(x.format)]] : [['Kategori', esc(x.cat)], ['Badge', esc(x.badge || '-')], ...(D.pilihTerpisah && x.pilih ? [['Pilihan editor', 'Ya']] : [])];
const detailTulis = (menu, t) => x => ({
  title: t === 'r' ? 'Riset' : 'Artikel', body: `<div><p class="jdl">${esc(x.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(x.penulis)}, ${asal(x).toLowerCase()} <span class="lbl">${x.premium ? 'Premium' : 'Gratis'}</span></p></div>${facts([['Status', tag(...STATUS_TULIS[x.status])], [x.status === 'terbit' ? 'Terbit' : x.status === 'jadwal' ? 'Dijadwalkan' : 'Diubah', thn(x.day)], ...faktaTulis(x)])}<button type="button" class="link" data-do="push:${x.naskah ? 'art' : 'content'}:${esc(x.id)}">${x.naskah ? 'Review isian dan naskahnya' : 'Lihat tayangan dan pembacanya'}</button>${x.url && !x.naskah ? keluar(x.url, 'Lihat di situs', 'link') : ''}`,
  foot: tombolHapus(menu, x) + B('Edit cepat', `push:form:cepat${t}:${x.id}`) + keForm(t, 'Buka di editor', 'btn main', x.id),
});
const statusTulis = x => { const q = x.naskah && x.status !== 'terbit' && naskah(x.id), ok = q && SYARAT(q).filter(y => y[0]).length; return tag(...STATUS_TULIS[x.status]) + (q ? `<small class="${ok === 5 ? 'up' : 'warn'}">${ok} dari 5 syarat</small>` : ''); };
const rekTeks = x => x.rek ? `<b class="${{ BUY: 'up', SELL: 'down' }[x.rek] || ''}">${esc(x.rek)}</b>` : '<span class="mt">Tanpa</span>';
const bukaTulis = menu => x => x.naskah ? 'open:art:' + x.id : `open:k:${menu}:${x.id}`;
/* Bagian bawah panel review. Cuma ada kalau dibuka dari halamannya, karena datanya dimuat di sana. */
const lainnyaTulis = q => { const menu = q.t === 'r' ? 'katalog' : 'artikel', x = K(menu) && cariBaris(menu, q.id); return x ? `<div><h3>Data tulisan</h3>${facts(faktaTulis(x))}<div class="alat" style="margin:12px 0 0">${B('Edit cepat', `push:form:cepat${q.t}:${q.id}`)}${B('Hapus', `push:yakin:hapus.${menu}:${q.id}`, 'bad')}</div></div>` : ''; };
KEL.katalog = { label: 'Katalog Riset', ket: 'Semua riset, dari draft, review, sampai terbit. Ditulis di editor dan otomatis premium.', judul: () => judulTulis(tulisan('r')), alat: () => csvBtn('l.katalog') + keForm('r', ic('plus') + 'Tulis riset', 'btn main'), angka: () => figsTulis('r'), atas: () => jadwalTerbit('r'), isi: () => grid(polos(daftar('katalog'))) };
L.katalog = {
  satuan: 'riset', hint: 'Cari judul, kode, atau penulis', data: () => tulisan('r'), cari: x => `${x.judul} ${x.kode} ${x.penulis}`, tab: tabTulisan('r'),
  saring: [saringPenulis, { k: 'rek', l: 'Rekomendasi', o: () => [...REK, ['-', 'Tanpa rekomendasi']], cocok: (x, v) => (x.rek || '-') === v }], massal: massalTulis('katalog'), detail: detailTulis('katalog', 'r'), buka: bukaTulis('katalog'),
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.penulis)}, ${asal(x).toLowerCase()}`, s: x => x.judul }, { l: 'Kode', hp: '', v: x => x.kode ? `<b>${esc(x.kode)}</b>` : '-', s: x => x.kode || null, c: x => x.kode || '-' }, { l: 'Rekomendasi', hp: '', v: rekTeks, s: x => x.rek || null, nihil: x => !x.rek }, { l: 'Tipe', drop: 1, v: x => esc(x.tipe), s: x => x.tipe }, { l: 'Status', hp: '', pos: 'status', v: statusTulis, s: x => x.status }, { l: 'Tanggal', hp: '', v: x => tgl(x.day), s: x => x.day }],
  grup: { kol: 'Tanggal', f: perBulan(x => x.day) },
  kosong: ['Belum ada riset', 'Riset pertama ditulis di editor.'],
};
bisaHapus('katalog', 'riset', 'nggak tampil lagi di katalog. Data tayangannya tetap ada di laporan.', hapusTulis('katalog'));
const COVER = { k: 'cover', l: 'Ganti cover', t: 'file', icon: 'img', accept: '.jpg,.jpeg,.png,.webp', h: 'JPG, PNG, atau WebP, paling besar 10 MB. Kosongkan kalau nggak diganti' };
const pilihanSaja = (l, x) => [...new Set([...l, x].filter(Boolean))];
F.cepatr = { judul: () => 'Edit cepat', ambil: r => cariBaris('katalog', r), isi: x => [{ k: 'kode', l: 'Kode emiten', s: 1, max: 60, besar: 1, pola: [/^[A-Za-z]{4,5}(\s*,\s*[A-Za-z]{4,5})*$/, 'Kode emiten 4 atau 5 huruf, pisahkan dengan koma'], h: 'Kosongkan kalau bukan satu emiten' }, { k: 'rek', l: 'Rekomendasi', t: 'select', s: 1, kosong: 'Tanpa rekomendasi', o: REK }, { k: 'tipe', l: 'Tipe riset', t: 'select', o: pilihanSaja(TIPE_RISET, x.tipe) }, COVER], cek: v => v.rek && !v.kode ? ['kode', 'Rekomendasi butuh kode emiten'] : null, simpan: (v, x) => simpanCepat(x, { kode: v.kode, rek: v.rek, tipe: v.tipe }, v) };
KEL.artikel = { label: 'Artikel Edukasi', ket: 'Semua artikel, dari draft, review, sampai terbit. Ditulis di editor dan otomatis premium.', judul: () => judulTulis(tulisan('a')), alat: () => csvBtn('l.artikel') + keForm('a', ic('plus') + 'Tulis artikel', 'btn main'), angka: () => figsTulis('a'), atas: () => jadwalTerbit('a'), isi: () => grid(polos(daftar('artikel'))) };
L.artikel = {
  satuan: 'artikel', hint: 'Cari judul, kategori, atau penulis', data: () => tulisan('a'), cari: x => `${x.judul} ${x.cat} ${x.penulis} ${x.lencana}`, tab: tabTulisan('a'),
  saring: [saringPenulis, { k: 'cat', l: 'Semua kategori', o: () => [...new Set(tulisan('a').map(x => x.cat))].sort(), cocok: (x, v) => x.cat === v }], massal: massalTulis('artikel'), detail: detailTulis('artikel', 'a'), buka: bukaTulis('artikel'),
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.penulis)}, ${asal(x).toLowerCase()}${x.lencana && x.lencana !== PILIHAN ? `. ${esc(x.lencana)}` : ''}`, s: x => x.judul }, { l: 'Kategori', hp: '', v: x => esc(x.cat), s: x => x.cat }, { l: 'Pilihan editor', v: x => `<button type="button" class="bintang" data-do="kel:pilihan:${esc(x.id)}" aria-pressed="${x.pilihan}" aria-label="Pilihan editor, ${esc(x.judul)}">${ic('star')}</button>`, s: x => x.pilihan ? 0 : 1, c: x => x.pilihan ? 'ya' : 'tidak' }, { l: 'Status', hp: '', pos: 'status', v: statusTulis, s: x => x.status }, { l: 'Tanggal', hp: '', v: x => tgl(x.day), s: x => x.day }],
  grup: { kol: 'Tanggal', f: perBulan(x => x.day) },
  kosong: ['Belum ada artikel', 'Artikel pertama ditulis di editor.'],
};
bisaHapus('artikel', 'artikel', 'nggak tampil lagi di situs. Data tayangannya tetap ada di laporan.', hapusTulis('artikel'));
F.cepata = { judul: () => 'Edit cepat', ambil: r => cariBaris('artikel', r), isi: x => [{ k: 'cat', l: 'Kategori', t: 'select', s: 1, o: pilihanSaja([...KATEGORI, ...D.contents.filter(c => c.t === 'a').map(c => c.cat)], x.cat).sort() }, { k: 'lencana', l: 'Badge', t: 'select', s: 1, kosong: 'Tanpa badge', o: pilihanSaja([...(D.pilihTerpisah ? [] : [PILIHAN]), ...LENCANA], x.lencana), h: 'Satu artikel cuma punya satu badge' }, COVER], simpan: (v, x) => simpanCepat(x, { cat: v.cat, badge: v.lencana }, v) };
const simpanCepat = (x, isi_, v) => ({ nama: 'article.quick', data: { id: x.id, ...v }, pesan: 'Perubahan disimpan', jenis: 'Konten', fn: () => { const q = naskah(x.id) || con(x.id); if (q) Object.assign(q, isi_, v.cover?.length ? { cover: true } : {}); delete S.naskah[x.id]; } });
AKSI.pilihan = r => { const x = cariBaris('artikel', r), v = !x.pilihan; change('article.pick', { id: r, pilihan: v }, v ? `Masuk pilihan editor${x.lencana && !D.pilihTerpisah ? `, menggantikan badge ${x.lencana}` : ''}` : 'Keluar dari pilihan editor', 'Konten', () => { const q = naskah(r) || con(r); if (q) D.pilihTerpisah ? q.pilih = v : q.badge = v ? PILIHAN : ''; }); };

/* ================= News ================= */
const SENTIMEN = [['neutral', 'Netral'], ['positive', 'Positif'], ['negative', 'Negatif']];
/* Berita yang tanggalnya belum lewat belum tampil di situs */
const stBerita = x => x.status === 'published' && x.day > T ? 'jadwal' : x.status, tagBerita = x => tag(...{ draft: ['Draft', 'warn'], jadwal: ['Terjadwal', ''], published: ['Terbit', 'diam'] }[stBerita(x)]);
KEL.news = {
  label: 'News', ket: 'Berita pasar yang tampil di situs. Berita utama muncul paling atas di halaman depan. Ditulis di editor.',
  judul: d => { const n = d.jumlah.draft; return `${nf(d.rows.filter(x => stBerita(x) === 'published' && x.day >= T - 6).length)}${d.jumlah.semua > d.rows.length && d.rows.at(-1)?.day >= T - 6 ? ' lebih' : ''} berita terbit minggu ini${n ? `, ${nf(n)} masih draft` : ''}`; },
  alat: () => csvBtn('l.news') + keForm('n', ic('plus') + 'Tulis berita', 'btn main'),
  angka: ({ jumlah: n }) => [['Terbit', nf(n.published), 'semua yang ada di situs', 'kelist:news:published'], ['Draft', nf(n.draft), n.jadwal ? `${n.jadwal} lagi terjadwal` : 'belum tampil', 'kelist:news:draft'], ['Berita utama', nf(n.utama), 'di halaman depan'], ['Premium', nf(n.premium), 'cuma buat member']],
  isi: () => grid(polos(daftar('news'))),
};
const statusBerita = (l, st) => { const ids = l.map(x => x.id); change('news.status', { ids, status: st }, `${ids.length} berita ${st === 'published' ? 'terbit' : 'jadi draft'}`, 'News', () => ids.forEach(i => { const x = K('news').rows.find(y => y.id === i), n = K('news').jumlah; if (!x) return; const lama_ = stBerita(x); x.status = st; if (st === 'published' && x.day > T) { x.day = T; x.jam = jamKini(); } n[lama_] = Math.max(0, n[lama_] - 1); n[stBerita(x)]++; })); };
L.news = {
  satuan: 'berita', jauh: { lagi: true }, hint: 'Cari judul atau kategori', data: () => K('news').rows, cari: x => `${x.judul} ${x.kat} ${x.penulis}`,
  tab: { opsi: () => [['semua', 'Semua'], ['published', 'Terbit'], ['jadwal', 'Terjadwal'], ['draft', 'Draft']], ...cbg(stBerita) },
  saring: [{ k: 'tipe', l: 'Semua tipe', o: () => ['Gratis', 'Premium'], cocok: (x, v) => x.tipe === v }, { k: 'kat', l: 'Semua kategori', o: () => K('news').kategori, cocok: (x, v) => x.kat === v }],
  massal: [{ k: 'terbit', l: 'Terbitkan', c: 'main', boleh: x => x.status !== 'published', lakukan: l => statusBerita(l, 'published') }, { k: 'draft', l: 'Jadikan draft', boleh: x => x.status !== 'draft', lakukan: l => statusBerita(l, 'draft') }, { k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', 'hapus.news:' + l.map(x => x.id).join(',')) }],
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.media)}, ${esc(x.penulis)}`, s: x => x.judul }, { l: 'Kategori', hp: '', v: x => esc(x.kat), s: x => x.kat }, { l: 'Tipe', hp: '', v: x => x.tipe === 'Premium' ? '<span class="lbl">Premium</span>' : 'Gratis', s: x => x.tipe }, { l: 'Berita utama', v: x => `<button type="button" class="bintang" data-do="kel:news.utama:${esc(x.id)}" aria-pressed="${x.utama}" aria-label="Berita utama, ${esc(x.judul)}">${ic('star')}</button>`, s: x => x.utama ? 0 : 1, c: x => x.utama ? 'ya' : 'tidak' }, { l: 'Status', hp: '', pos: 'status', v: tagBerita, s: stBerita }, { l: 'Tanggal', hp: '', v: x => tglJam(x.day, x.jam), s: x => x.day + parseFloat(x.jam) / 100 }],
  grup: { kol: 'Tanggal', f: perHari(x => x.day) },
  detail: x => ({ title: 'Berita', body: `<div><p class="jdl">${esc(x.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(x.media)}, ${esc(x.penulis)}</p></div>${facts([['Status', tagBerita(x)], ['Tanggal', `${thn(x.day)}, ${esc(x.jam)}`], ['Kategori', esc(x.kat)], ['Sentimen', esc(SENTIMEN.find(s => s[0] === x.sentimen)?.[1] || '-')], ['Tipe', esc(x.tipe)], ['Berita utama', x.utama ? 'Ya' : 'Tidak']])}${x.ringkas ? `<article class="naskah"><p>${esc(x.ringkas)}</p></article>` : ''}<p class="src">Judul, isi, jadwal, akses, cover, dan SEO diubah di editor.</p>${x.url && stBerita(x) === 'published' ? keluar(x.url, 'Lihat di situs', 'link') : ''}${x.link ? ' ' + keluar(x.link, 'Buka sumbernya', 'link') : ''}`, foot: tombolHapus('news', x) + (x.status !== 'published' ? B('Terbitkan', 'kel:news.terbit:' + x.id) : B('Jadikan draft', 'kel:news.draft:' + x.id)) + keForm('n', 'Buka di editor', 'btn main', x.id) }),
  kosong: ['Belum ada berita', 'Tekan tombol di atas buat menulis berita pertama.'],
};
bisaHapus('news', 'berita', 'hilang dari situs. Link yang sudah dibagikan jadi nggak kebuka.', buangBaris('news'));
AKSI['news.terbit'] = r => statusBerita([{ id: r }], 'published'); AKSI['news.draft'] = r => statusBerita([{ id: r }], 'draft');
AKSI['news.utama'] = r => { const v = !cariBaris('news', r).utama; change('news.feature', { id: r, utama: v }, v ? 'Jadi berita utama' : 'Bukan berita utama lagi', 'News', () => ubahBaris('news', r, { utama: v })); };
/* ================= Pembayaran ================= */
/* Kalau satu orang bayar beberapa kali, yang terakhir menentukan aksesnya sekarang. Yang sebelumnya ditandai pembayaran lama. */
const barisBayar = () => { const orang = new Map(D.members.map(m => [m.id, m])); return [...D.pendings.map(p => ({ id: p.id, st: 'tunggu', m: p.m, pkg: p.pkg, n: p.harga, day: p.day, jam: p.jam, bukti: p.bukti, sampai: Math.max(mem(p.m).until, T) + p.hari })), ...[...D.ditolak.map(p => ({ id: 'tolak|' + p.id, st: 'tolak', m: p.m, nama: p.nama, email: p.email, pkg: p.pkg, n: p.harga, day: p.day, alasan: p.alasan, bukti: p.bukti, hari: p.hari, kirim: p.kirim, pukul: p.pukul })), ...[...D.payments].reverse().map((p, i) => { const m = orang.get(p.m), k = m.pays.indexOf(p), akhir = k === m.pays.length - 1; return { id: `${p.m}|${p.day}|${i}`, st: 'cocok', m: p.m, pkg: p.pkg, n: uang(p), day: p.day, sampai: akhir ? m.until : p.until, akses: akhir ? kelAkses(m.until) : 'lama', lagi: akhir ? null : m.pays[k + 1].day, kali: m.pays.length, hari: p.hari, kirim: p.kirim, pukul: p.jam, bukti: D.bukti[`${p.m}|${p.day}`] }; })].sort((a, b) => b.day - a.day)]; };
const aksesBayar = x => x.st === 'tunggu' ? `<span class="mt">Kalau diterima, ${x.sampai > TANPA_BATAS ? '' : 'sampai '}${thn(x.sampai)}</span>` : x.st === 'tolak' ? (x.alasan ? `<span class="mt">Alasan: ${esc(x.alasan)}</span>` : '-') : `${tag(...AKSES[x.akses])}<small>${x.akses === 'lama' ? `sudah bayar lagi ${thn(x.lagi)}` : `${x.sampai > TANPA_BATAS ? '' : x.akses === 'habis' ? 'sejak ' : 'sampai '}${thn(x.sampai)}${x.kali > 1 ? `, terbaru dari ${x.kali} pembayaran` : ''}`}</small>`;
const orangBayar = x => { const m = mem(x.m); return m.baru && x.nama ? { ...m, name: x.nama, email: x.email || m.email } : m; };
const STATUS_BAYAR = { tunggu: ['Nunggu dicek', 'warn'], cocok: ['Terverifikasi', 'diam'], tolak: ['Ditolak', 'down'] };
KEL.pembayaran = {
  label: 'Pembayaran', ket: 'Cocokkan bukti transfer dengan harga paket. Akses member langsung aktif setelah diterima.',
  judul: () => D.pendings.length ? `${D.pendings.length} transfer nunggu dicek` : 'Semua transfer sudah dicek',
  alat: () => csvBtn('l.pembayaran'),
  angka: () => { const l = D.payments.filter(p => p.day >= awalBulan), lalu = Math.max(0, ...D.pendings.map(p => p.jam)); return [['Nunggu dicek', nf(D.pendings.length), rp(sum(D.pendings, p => p.harga)), 'kelist:pembayaran:tunggu'], ['Paling lama nunggu', D.pendings.length ? jamLalu(lalu).replace(' lalu', '') : '-', D.pendings.length ? 'sejak bukti dikirim' : 'nggak ada antrean'], ['Masuk bulan ini', rp(sum(l, uang)), `${l.length} pembayaran`], ['Ditolak', nf(D.ditolak.length), 'sejak awal', 'kelist:pembayaran:tolak']]; },
  isi: () => grid(polos(daftar('pembayaran'))),
};
L.pembayaran = {
  satuan: 'pembayaran', hint: 'Cari nama atau email', data: barisBayar, cari: x => `${orangBayar(x).name} ${orangBayar(x).email}`,
  tab: { opsi: () => [['tunggu', 'Nunggu dicek'], ['cocok', 'Terverifikasi'], ['tolak', 'Ditolak'], ['semua', 'Semua']], awal: () => D.pendings.length ? 'tunggu' : 'cocok', ...cbg(x => x.st) },
  saring: [{ k: 'pkg', l: 'Semua paket', o: () => D.packages.map(p => [p.id, p.name]), cocok: (x, v) => x.pkg === v }, { k: 'akses', l: 'Semua akses', o: () => Object.entries(AKSES).map(([k, v]) => [k, v[0]]), cocok: (x, v) => x.akses === v }], buka: x => x.st === 'tunggu' ? 'open:pay:' + x.id : 'open:k:pembayaran:' + x.id,
  kolom: [{ l: 'Member', v: x => orangBayar(x).name, sub: x => esc(orangBayar(x).email), s: x => orangBayar(x).name }, { l: 'Paket', hp: '', v: x => lencanaPaket(x.pkg), s: x => pkgOf(x.pkg).name, c: x => pkgOf(x.pkg).name }, { l: 'Masuk', hp: '', v: x => x.jam != null ? jamLalu(x.jam) : thn(x.day), s: x => x.day }, { l: 'Akses sampai', hp: '', pos: 'status', v: aksesBayar, s: x => x.sampai ?? null, c: x => x.sampai ? thn(x.sampai) : '-' }, { l: 'Status', xhp: 1, v: x => tag(...STATUS_BAYAR[x.st]), s: x => x.st }, { l: 'Jumlah', hp: '', num: 1, pos: 'kanan', v: x => `<b>${rpx(x.n)}</b><span class="hp">${tag(...STATUS_BAYAR[x.st])}</span>`, s: x => x.n }],
  /* Yang nunggu dicek paling atas, sisanya per bulan. Kalau diurutkan pakai tanggal, semuanya ikut ke bulannya. */
  grup: { kol: 'Masuk', urut: perBulan(x => x.day), f: x => x.st === 'tunggu' ? ['tunggu', 'Nunggu dicek'] : perBulan(y => y.day)(x), ket: l => { const m = l.filter(x => x.st !== 'tolak'); return `${nf(l.length)} pembayaran${m.length ? `, ${rpx(sum(m, x => x.n))}` : ''}`; } },
  detail: x => ({ title: x.st === 'tolak' ? 'Transfer ditolak' : 'Pembayaran', body: `<div><p class="big">${rpx(x.n)}</p><p>${esc(orangBayar(x).name)}, ${esc(orangBayar(x).email)}</p></div>${buktiBayar(x.bukti)}${facts([['Status', tag(...STATUS_BAYAR[x.st])], ['Paket', lencanaPaket(x.pkg)], ...(x.hari ? [['Durasi', `${nf(x.hari)} hari`]] : []), ...(x.kirim != null ? [['Bukti dikirim', `${thn(x.kirim)}${x.pukul ? `, ${esc(x.pukul)}` : ''}`]] : []), [x.st === 'tolak' ? 'Ditolak' : 'Diterima', thn(x.day)], ...(x.akses ? [['Akses', tag(...AKSES[x.akses])], ['Akses sampai', thn(x.sampai)]] : []), ...(x.lagi != null ? [['Bayar lagi', thn(x.lagi)]] : []), ...(x.alasan ? [['Alasan', esc(x.alasan)]] : [])])}`, foot: B('Lihat akunnya', 'push:member:' + x.m) }),
  kosong: ['Belum ada pembayaran', 'Transfer dari member muncul di sini.'],
};
