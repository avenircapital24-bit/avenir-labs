/* ================= Financial Ratios =================
   Riwayat file, dan kelengkapan kuartal per emiten (dulu dua tab: matriks dua tahun dan audit 18 kuartal). */
const JENIS_RASIO = { laporan_keuangan: 'Laporan keuangan BEI', summary_financial_ratio: 'Ringkasan rasio per industri', financial_ratios: 'Rasio semua emiten' };
const jenisRasio = x => JENIS_RASIO[x.jenis] || x.jenis || '-';
const isiKuartal = x => [...x.ada].filter(v => v === '1').length;
const kelKuartal = x => { const n = isiKuartal(x); return n >= K('rasio').jml ? 'lengkap' : n ? 'kurang' : 'kosong'; };
const kuartalKurang = x => K('rasio').periode.filter((_, i) => x.ada[i] !== '1');
KEL.rasio = {
  label: 'Financial Ratios', ket: 'File laporan keuangan dan rasio, sumber angka di Terminal dan halaman emiten.',
  judul(d, b) {
    if (b === 'lengkap') { const n = d.emiten.filter(x => kelKuartal(x) !== 'lengkap').length; return n ? `Laporan ${nf(n)} emiten belum lengkap` : 'Laporan semua emiten lengkap'; }
    return d.jumlah.gagal ? `${nf(d.jumlah.gagal)} file gagal diproses` : d.jumlah.jalan ? `${nf(d.jumlah.jalan)} file masih diproses` : d.jumlah.semua ? 'Semua file sudah diproses' : 'Belum ada file yang diunggah';
  },
  alat: (d, b) => b === 'lengkap' || b === 'matriks' ? csvBtn(b === 'matriks' ? 'l.rasiomatriks' : 'l.rasiolengkap') + `<a class="btn" href="/admin/financial-ratios/export-missing" target="_blank" rel="noopener">${ic('save')}Unduh yang belum ada</a>` + B(ic('sync') + 'Sync yang belum', 'open:yakin:sectors.batch:x', 'main') : (d.jumlah.jalan ? B(ic('sync') + 'Cek lagi', 'refresh') : '') + csvBtn('l.rasio') + (d.jumlah.gagal ? B(ic('sync') + `Proses ulang ${nf(d.jumlah.gagal)} yang gagal`, 'open:yakin:rasio.ulangsemua:x') : '') + B(ic('import') + 'Unggah file', 'open:form:rasio', 'main'),
  angka(d, b) {
    const n = k => nf(d.emiten.filter(x => kelKuartal(x) === k).length);
    return b === 'lengkap' || b === 'matriks' ? [['Lengkap', n('lengkap'), `${d.periode[0]} sampai ${d.periode.at(-1)}`, 'kelist:rasiolengkap:lengkap'], ['Belum lengkap', n('kurang'), `kurang dari ${d.jml} kuartal`, 'kelist:rasiolengkap:kurang'], ['Belum ada data', n('kosong'), `dari ${nf(d.emiten.length)} emiten`, 'kelist:rasiolengkap:kosong'], ['Laporan tersimpan', nf(d.laporan), `${nf(d.token)} token Sectors terpakai`]]
      : [['File', nf(d.jumlah.semua), 'sejak awal'], ['Baris masuk', nf(d.jumlah.baris), 'dari file yang berhasil'], ['Emiten', nf(d.punya), 'sudah punya laporan'], ['Gagal', nf(d.jumlah.gagal), d.jumlah.jalan ? `${nf(d.jumlah.jalan)} lagi masih diproses` : 'perlu diulang', 'kelist:rasio:gagal']];
  },
  bagian: d => ({
    file: { l: 'Riwayat file', n: d.jumlah.semua, isi: () => ({ html: grid(polos(daftar('rasio', '<div id="rasio-cocok"></div>'))), after: cocokEmiten }) },
    lengkap: { l: 'Kelengkapan kuartal', n: d.emiten.length, isi: () => grid(polos(daftar('rasiolengkap') + `<p class="legend"><span><i style="--c:var(--up)"></i>Laporannya sudah ada</span><span><i style="--c:var(--line)"></i>Belum ada</span></p>`)) },
    matriks: { l: 'Matriks centang', n: d.emiten.length, isi: () => { L.rasiomatriks.kolom = rasioMatriksKolom(); return grid(polos(daftar('rasiomatriks') + `<p class="bantu">Centang hijau menandakan laporan kuartal sudah tersimpan di database. Klik emiten untuk detail dan perbarui data.</p>`)); } },
  }),
};
/* Pesan berhasil cukup di panelnya, supaya di daftar yang gagal langsung kelihatan */
const ketRasio = x => stFile(x) === 'jalan' ? lamaProses(x) : stFile(x) === 'gagal' && x.log ? esc(potongTeks(x.log, 90)) : stFile(x) === 'beres' && !x.baris ? '<span class="warn">nggak ada baris yang masuk</span>' : '';
L.rasio = {
  satuan: 'file', jauh: { lagi: true }, hint: 'Cari nama file atau kode emiten', data: () => K('rasio').rows, cari: x => `${x.file} ${x.oleh} ${jenisRasio(x)}`, tab: tabFile(stFile),
  saring: [{ k: 'j', l: 'Semua jenis', o: () => Object.entries(JENIS_RASIO), cocok: (x, v) => x.jenis === v }],
  kolom: [{ l: 'File', v: x => x.file, sub: x => esc(jenisRasio(x)), s: x => x.file }, { l: 'Status', hp: '', pos: 'status', w: 1, v: x => { const k = ketRasio(x); return tag(...STATUS_FILE[stFile(x)]) + (k ? `<small>${k}</small>` : ''); }, s: stFile }, { l: 'Baris', hp: 'Baris', num: 1, v: x => nf(x.baris), s: x => x.baris }, { l: 'Diproses', v: x => x.day == null ? '-' : tglJam(x.day, x.jam), s: x => x.day }],
  grup: { kol: 'Diproses', f: x => x.day == null ? ['-', 'Tanpa tanggal'] : perHari(y => y.day)(x) },
  detail: x => ({ title: 'File', body: `<p class="jdl" style="overflow-wrap:anywhere">${esc(x.file)}</p>${facts([['Status', tag(...STATUS_FILE[stFile(x)])], ['Jenis', esc(jenisRasio(x))], ['Baris masuk', nf(x.baris)], ['Pengunggah', esc(x.oleh)], ['Diunggah', hariAtau(x.awal, thn)], ['Terakhir diproses', x.day == null ? '-' : `${thn(x.day)}, ${esc(x.jam)}`]])}<div><h3>Pesan dari server</h3><p class="say" style="overflow-wrap:anywhere;white-space:pre-line">${esc(x.log || 'Nggak ada pesan tambahan.')}</p></div>${stFile(x) === 'gagal' && !x.ada ? '<p class="bantu">File aslinya nggak tersimpan, jadi harus diunggah lagi.</p>' : ''}${stFile(x) === 'jalan' && x.umur >= 1 ? '<p class="bantu">Yang berhenti di tengah jalan nggak bisa diproses ulang dari sini. Unggah lagi file dengan nama yang sama, catatannya otomatis diganti.</p>' : ''}`, foot: (x.log ? B(ic('copy') + 'Salin pesan', 'kel:rasio.salin:' + x.id) : '') + (stFile(x) === 'gagal' && x.ada ? B('Proses ulang', 'push:yakin:rasio.ulang:' + x.id, 'main') : B('Tutup', 'close')) }),
  kosong: ['Belum ada file', 'Unggah laporan keuangan pertama dari tombol di atas.'],
};
AKSI['rasio.salin'] = r => copy(cariBaris('rasio', r).log, 'Pesannya disalin');
/* Kalau yang dicari kode emiten, tampilkan juga laporan yang sudah ada di database. File dan isi databasenya sering ditanyakan bersamaan. */
function cocokEmiten() {
  const e = $('rasio-cocok'), q = lst('rasio').q.trim().toUpperCase(), x = e && q.length >= 4 && K('rasio').emiten.find(y => y.kode === q); if (!e) return;
  e.innerHTML = x ? `<ul class="queue" style="margin-bottom:12px"><li>${row({ do: 'open:kuartal:' + x.kode, icon: 'table', title: `${x.kode}, ${x.nama}`, sub: x.fy + x.q ? `${nf(x.fy + x.q)} laporan di database, ${isiKuartal(x)} dari ${K('rasio').jml} kuartal terisi` : 'Belum ada laporan di database', end: ic('fwd') })}</li></ul>` : '';
}
document.addEventListener('input', e => { if (e.target.dataset?.cari === 'rasio') cocokEmiten(); });
const JENIS_UNGGAH = [['auto', 'Kenali otomatis dari filenya'], ['laporan_keuangan', JENIS_RASIO.laporan_keuangan], ['summary_financial_ratio', JENIS_RASIO.summary_financial_ratio]];
/* Aturan penimpaannya mengikuti cara server membaca filenya */
const AKIBAT_RASIO = { laporan_keuangan: 'Laporan emiten di tahun dan kuartal yang sama ditimpa.', summary_financial_ratio: 'Rata-rata EPS, BVPS, PER, PBV, dan DER per industri ditimpa.', auto: 'File FinancialStatement menimpa laporan emiten itu di kuartal yang sama. File rasio semua emiten <b>selalu ditulis ke 1Q26</b>, apa pun periodenya, dan ikut mengganti nama dan sektor di data induk.' };
F.rasio = {
  judul: () => 'Unggah laporan atau rasio', ambil: () => null, tombol: 'Periksa dulu', pesan: () => nungguServer(K('rasio')),
  isi: () => { const m = K('rasio').maks; return [{ k: 'jenis', l: 'Tipe data', t: 'select', o: JENIS_UNGGAH, d: 'auto', h: 'Kode emiten, tahun, dan kuartal dibaca dari filenya' }, { k: 'files', l: 'File', t: 'file', w: 1, multi: 1, accept: '.xlsx,.xls,.csv', h: `Misalnya FinancialStatement-2026-II-BBCA.xlsx. Server ini menerima ${m.n} file sekali unggah, masing-masing sampai ${mb(m.satu)}` }]; },
  cek(v) { const u = cekUkuran(v.files, K('rasio').maks), n = v.files.map(f => f.name), x = n.find((y, i) => n.indexOf(y) !== i); return u ? ['files', u] : x ? ['files', `${x} terpilih dua kali`] : null; }, simpan: siapkanYakin('rasio.unggah'),
};
YAKIN['rasio.unggah'] = () => { const v = S.siap, l = v?.files, d = K('rasio'); if (!l || !d) return; const sudah = l.filter(f => d.rows.some(x => x.file === f.name)); return { judul: `Unggah ${l.length} file?`, isi: `${AKIBAT_RASIO[v.jenis]} Angka lamanya nggak bisa dikembalikan. Setelah masuk, Terminal ikut dibangun ulang. ${nungguServer(d)}`, fakta: [['Tipe data', esc(JENIS_UNGGAH.find(x => x[0] === v.jenis)?.[1])], ...l.slice(0, 5).map((f, i) => [`File ${i + 1}`, `<span style="overflow-wrap:anywhere">${esc(f.name)}</span>`]), ...(l.length > 5 ? [['Lainnya', `${l.length - 5} file`]] : []), ...(sudah.length ? [['Nama yang sudah ada', `<span class="warn">${sudah.length} file, catatannya diganti</span>`]] : [])], tombol: 'Unggah dan timpa', c: 'main', lakukan: () => prosesData('rasio.upload', { files: l, jenis: v.jenis }, `${l.length} file laporan dan rasio diunggah`, 'rasio', lupaForm('rasio')) }; };
YAKIN['rasio.ulang'] = r => { const x = cariBaris('rasio', r), d = K('rasio'); return x && { judul: 'Proses ulang file ini?', isi: `<b style="overflow-wrap:anywhere">${esc(x.file)}</b> dibaca ulang dari file yang tersimpan di server. ${AKIBAT_RASIO[x.jenis] || AKIBAT_RASIO.auto} Nggak bisa dibatalkan. ${nungguServer(d)}`, tombol: 'Proses ulang', c: 'main', lakukan: () => prosesData('rasio.retry', { id: x.id }, `File ${x.file} diproses ulang`, 'rasio') }; };
YAKIN['rasio.ulangsemua'] = () => { const d = K('rasio'); return d?.jumlah.gagal && { judul: `Proses ulang ${nf(d.jumlah.gagal)} file yang gagal?`, isi: `Semuanya dibaca ulang dari file yang tersimpan di server, dan yang berhasil menimpa angka di periode yang sama. File yang sudah nggak ada di server dilewati. Nggak bisa dibatalkan. ${nungguServer(d)}`, tombol: 'Proses ulang semua', c: 'main', lakukan: () => prosesData('rasio.retryall', {}, `${d.jumlah.gagal} file yang gagal diproses ulang`, 'rasio') }; };

/* ---------- Kelengkapan kuartal ---------- */
const KUARTAL_TAG = { lengkap: 'up', kurang: 'warn', kosong: 'down' };
function duaTahun(x) {
  const l = K('rasio').dua, kotak = i => `<i class="${x.dua[i] === '1' ? 'ada' : ''}"></i>`, th = i => `<small>${l[i].slice(2)}</small>`;
  return `<span class="dua-th" role="img" aria-label="${esc(l.map((p, i) => `${p} ${x.dua[i] === '1' ? 'ada' : 'belum'}`).join(', '))}">${th(0)}${[0, 1, 2, 3].map(kotak).join('')}${th(4)}${[4, 5, 6, 7].map(kotak).join('')}</span>`;
}
L.rasiolengkap = {
  menu: 'rasio', halaman: 'rasio', satuan: 'emiten', hint: 'Cari kode atau nama', data: () => K('rasio').emiten, cari: x => `${x.kode} ${x.nama}`, buka: x => 'open:kuartal:' + x.kode,
  tab: { l: 'Kelengkapan', opsi: () => [['semua', 'Semua'], ['lengkap', 'Lengkap'], ['kurang', 'Belum lengkap'], ['kosong', 'Belum ada data']], ...cbg(kelKuartal) }, saring: [saringSektor],
  kolom: [kolomEmiten, { l: 'Sektor', drop: 1, v: x => `${esc(x.sektor || '-')}<small>${esc(x.sub)}</small>`, s: x => x.sektor || null }, { l: 'Terisi', hp: '', num: 1, pos: 'kanan', v: x => `<b class="${KUARTAL_TAG[kelKuartal(x)]}">${isiKuartal(x)}/${K('rasio').jml}</b>`, s: isiKuartal }, { l: 'Dua tahun ini', hp: '', v: duaTahun, s: x => [...x.dua].filter(v => v === '1').length, c: x => K('rasio').dua.filter((_, i) => x.dua[i] === '1').join(' ') }, { l: 'Belum ada', drop: 1, w: 1, v: x => { const k = kuartalKurang(x); return k.length ? k.length === K('rasio').jml ? 'Semua kuartal' : esc(potongTeks(k.join(', '), 60)) : '-'; }, s: x => kuartalKurang(x).length, c: x => kuartalKurang(x).join(' ') }, { l: 'Laporan', hp: 'Laporan', num: 1, v: x => x.fy + x.q ? `${x.fy} FY, ${x.q} Q` : '-', s: x => x.fy + x.q }, { l: 'EPS dan BVPS', num: 1, drop: 1, v: x => x.eps == null && x.bvps == null ? '-' : `${x.eps == null ? '-' : nf(x.eps, 1)} / ${x.bvps == null ? '-' : nf(x.bvps)}`, s: x => x.eps }, { l: 'Diperbarui', v: x => hariAtau(x.sync), s: x => x.sync }],
  kosong: ['Belum ada emiten', 'Import data induk di Emiten Hub dulu.'],
};
const rasioSel = (ada, label) => `<span class="${ada ? 'mk-ok' : 'mk-no'}" role="img" aria-label="${esc(label)}">${ada ? '✓' : '✕'}</span>`;
function rasioMatriksKolom() {
  const per = K('rasio')?.periode || [], th = lst('rasiomatriks').f.th || '';
  const idx_ = per.map((p, i) => [p, i]).filter(([p]) => !th || p.endsWith(th));
  return [
    { l: 'Emiten', v: x => x.kode, sub: x => esc(x.nama), s: x => x.kode },
    ...idx_.map(([p, i]) => ({ l: p, hp: p, v: x => rasioSel(x.ada[i] === '1', `${x.kode} ${p} ${x.ada[i] === '1' ? 'ada' : 'belum'}`), s: x => x.ada[i] === '1' ? 1 : 0, c: x => x.ada[i] === '1' ? 'Ada' : 'Belum' })),
    { l: 'Terisi', num: 1, v: x => `<b class="${KUARTAL_TAG[kelKuartal(x)]}">${isiKuartal(x)}</b>/${K('rasio').jml}`, s: isiKuartal },
  ];
}
L.rasiomatriks = {
  menu: 'rasio', halaman: 'rasio', satuan: 'emiten', matriks: 1, hint: 'Cari kode atau nama', data: () => K('rasio').emiten, cari: x => `${x.kode} ${x.nama}`, buka: x => 'open:kuartal:' + x.kode,
  tab: { l: 'Kelengkapan', opsi: () => [['semua', 'Semua'], ['lengkap', 'Lengkap'], ['kurang', 'Belum lengkap'], ['kosong', 'Belum ada data']], ...cbg(kelKuartal) },
  saring: [saringSektor, { k: 'th', l: 'Semua tahun', o: () => [...new Set((K('rasio')?.periode || []).map(p => p.slice(-2)))].reverse().map(y => [y, `20${y}`]), cocok: () => true }],
  kolom: [],
  kosong: ['Belum ada emiten', 'Import data induk di Emiten Hub dulu.'],
};
DET.kuartal = kode => {
  const d = K('rasio'), x = d?.emiten.find(y => y.kode === kode); if (!x) return; const n = isiKuartal(x), k = kuartalKurang(x);
  return { title: `${esc(x.kode)}, ${esc(x.nama)}`, lebar: true, body: `<div><p class="big ${KUARTAL_TAG[kelKuartal(x)]}">${n} dari ${d.jml} kuartal</p><p>${esc(x.sektor || 'Sektor belum diisi')}${x.sub ? `, ${esc(x.sub)}` : ''}</p></div><p class="say">${k.length ? `<b>Belum ada:</b> ${k.length === d.jml ? `semua kuartal dari ${d.periode[0]} sampai ${d.periode.at(-1)}` : esc(k.join(', '))}.` : `Semua kuartal dari ${d.periode[0]} sampai ${d.periode.at(-1)} sudah ada.`}</p><ul class="kuartal">${d.periode.map((p, i) => `<li><i class="${x.ada[i] === '1' ? 'ada' : ''}"></i><span>${esc(p)}<small>${x.ada[i] === '1' ? 'Sudah ada' : 'Belum ada'}</small></span></li>`).join('')}</ul>${facts([['Laporan di database', x.fy + x.q ? `${x.fy} tahunan, ${x.q} kuartalan` : 'Belum ada'], ['Laporan terakhir', esc(x.per || '-')], ['Diperbarui', hariAtau(x.sync, thn)], ['EPS', x.eps == null ? '-' : nf(x.eps, 2)], ['BVPS', x.bvps == null ? '-' : nf(x.bvps, 2)]])}`,
    foot: keluar(terminalEmiten(x.kode), 'Buka Terminal') + (k.length ? B('Unggah laporan', 'push:form:rasio') : '') + B('Lihat laporannya', 'push:dataemiten:' + x.kode, 'main') };
};
