/* ================= Data Makro =================
   Angka yang diisi tangan, kalender rilis, dan seri harian dari API. Semuanya langsung dibaca halaman Dashboard Makro di situs. */
const MK_WILAYAH = { domestik: 'Domestik', global: 'Global (AS)' }, MK_PER = { monthly: 'Bulanan', quarterly: 'Kuartalan', daily: 'Harian' }, MK_DAMPAK = { high: 'Tinggi', med: 'Sedang', low: 'Rendah' };
/* Waktu data dibaca ulang, panel yang sedang terbuka memakai data terakhir dulu */
let mkLalu = { manual: [], harian: [], jadwal: [], tarik: [] }; const mkD = () => mkLalu = K('makro') || mkLalu;
const mkNilai = (v, satuan) => v == null ? '-' : `${nf(v, Math.min(4, String(v).split('.')[1]?.length || 0))}${satuan ? (satuan[0] === '%' ? '' : ' ') + esc(satuan) : ''}`;
/* Rilis berikutnya biasanya sudah keluar setelah selama ini. Cuma pengingat, angkanya di situs tetap tampil. */
const mkBasi = x => x.status !== 'kosong' && x.day != null && T - x.day > { monthly: 70, quarterly: 150, daily: 6 }[x.per];
const mkSt = x => x.status === 'kosong' ? x.opsional ? 'opsional' : 'kosong' : mkBasi(x) ? 'basi' : 'isi';
const mkTag = x => tag(...{ kosong: ['Belum diisi', 'warn'], opsional: ['Opsional, belum ada', 'mati'], basi: ['Cek rilis baru', 'warn'], isi: ['Terisi', 'diam'] }[mkSt(x)]);
/* Seri harian tanpa sumber otomatis punya batas wajar dari server dan diisi tangan */
const mkTagHarian = x => x.batas ? tag(...{ basi: [`Perlu diisi, terakhir ${tgl(x.day ?? T)}`, 'warn'], isi: ['Diisi tangan', 'diam'] }[mkSt(x)] || ['Belum diisi', 'warn']) : tag(...{ kosong: ['Belum tersedia', 'warn'], opsional: ['Opsional, belum tersedia', 'mati'], basi: [`Berhenti ${tgl(x.day ?? T)}`, 'warn'], isi: ['Dari API', 'diam'] }[mkSt(x)]);
/* Periode yang diketik dibaca jadi hari terakhirnya, sama dengan yang dihitung server. Angkanya disimpan di hari itu, bukan di tanggal rilisnya. */
const MK_BULAN = 'jan feb mar apr mei jun jul agu sep okt nov des'.split(' '), MK_LAIN = { may: 4, ags: 7, agt: 7, aug: 7, oct: 9, nop: 10, dec: 11, peb: 1 }, MK_SENDIRI = ['bi_rate', 'effr', 'us_sloos'];
function mkAkhir(x, s) {
  const l = String(s || '').toLowerCase().replace(/[\s.\-/'’]+/g, ' ').trim(), th = t => t.length === 2 ? 2000 + +t : +t; let b = null, t = null, m;
  if ((m = l.match(/^([a-z]+) ?(\d{4}|\d{2})$/))) { const k = m[1].slice(0, 3), i = MK_BULAN.indexOf(k); b = i >= 0 ? i : MK_LAIN[k] ?? null; t = th(m[2]); }
  else if ((m = l.match(/^(\d{4}) (\d{1,2})$/))) { b = m[2] - 1; t = +m[1]; } else if ((m = l.match(/^(\d{1,2}) (\d{4})$/))) { b = m[1] - 1; t = +m[2]; }
  if (x.per === 'quarterly') { if ((m = l.match(/^([1-4]) ?q ?(\d{4}|\d{2})$/) || l.match(/^(?:q|kuartal|triwulan|tw) ?([1-4]|iv|i{1,3}) (\d{4}|\d{2})$/))) { b = ({ i: 1, ii: 2, iii: 3, iv: 4 }[m[1]] || +m[1]) * 3 - 1; t = th(m[2]); } else if (b != null) b = Math.floor(b / 3) * 3 + 2; }
  return b == null || b < 0 || b > 11 ? null : idx(new Date(Date.UTC(t, b + 1, 0)).toISOString().slice(0, 10));
}
/* Tautan sumber wajib buat angka yang diisi tangan. Server memeriksanya sekali lagi. */
const mkTautan = s => { s = String(s ?? '').trim(); return !s ? 'Tautan sumbernya belum diisi' : s.length > 500 || !/^https?:\/\/[^\s/@]+\.[^\s/@]+(\/|\?|#|$)\S*$/i.test(s) ? 'Tautannya harus lengkap dari https://' : /[?&]((api|app|access|auth|service|subscription|client|user|x)?[_-]?(key|token|secret)|password|signature|sig|auth)=/i.test(s) ? 'Tautannya memuat kunci atau token. Pakai alamat halaman publiknya' : null; };
const mkBuka = s => mkTautan(s) ? '' : `<a href="${esc(s)}" target="_blank" rel="noopener noreferrer">Buka sumber</a>`;
const mkGerak = x => { const d = x.nilai - x.lalu; return x.nilai == null || x.lalu == null || !d ? '' : `<span class="mt">${d > 0 ? 'naik' : 'turun'} dari ${mkNilai(x.lalu, x.satuan)}</span>`; };
const mkHasilKosong = x => x.day != null && x.day <= T && x.day > T - 15 && !x.aktual;
/* Hasil penarikan terakhir tiap sumber. Yang gagal tetap memakai angka lama di situs, lengkap dengan tanggalnya. */
const mkGagal = d => (d.tarik || []).filter(x => x.hasil === 'gagal'), mkJam = t => new Date(t * 1000).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const mkRinci = x => x.rinci?.luar?.length ? `<br><span class="warn">Di luar paket langganan: ${x.rinci.luar.map(k => esc(mkNamaSeri(k))).join(', ')}</span>` : '';
const mkSumber = d => (d.tarik || []).length ? `<div style="margin:0 0 16px"><h3>Penarikan terakhir</h3>${facts(d.tarik.map(x => [esc(x.nama), x.hasil === 'berhasil' ? `Berhasil ${mkJam(x.waktu)}, ${x.baris ? `${nf(x.baris)} angka baru` : 'belum ada angka baru'}${mkRinci(x)}` : x.hasil === 'dilewati' ? `<span class="mt">${esc(x.pesan[0].toUpperCase() + x.pesan.slice(1))}</span>` : `<b class="down">Gagal ${mkJam(x.waktu)}</b><br><span class="mt">${x.sukses ? `Terakhir berhasil ${mkJam(x.sukses)}` : 'Belum pernah berhasil'}. ${x.rinci?.gagal?.length ? `Yang gagal: ${x.rinci.gagal.map(k => esc(mkNamaSeri(k))).join(', ')}. ${x.rinci.masuk ? `${nf(x.rinci.masuk)} angka lain tetap masuk.` : ''}` : esc(x.pesan.replace(/^gagal: /, ''))}</span>${mkRinci(x)}`]))}</div>` : '';
KEL.makro = {
  label: 'Data Makro', ket: 'Angka ekonomi dan kalender rilis yang tampil di Dashboard Makro, domestik dan global.',
  judul: d => { const k = d.manual.filter(x => mkSt(x) === 'kosong').length, b = d.manual.filter(mkBasi).length, h = d.jadwal.filter(mkHasilKosong).length; const g = mkGagal(d), t = d.harian.filter(x => x.batas && mkSt(x) !== 'isi').length; return g.length ? `${g.length} sumber data gagal ditarik: ${g.map(x => esc(x.nama)).join(', ')}` : k ? `${k} indikator belum diisi` : b ? `${b} indikator waktunya dicek lagi` : t ? `${t} seri harian perlu diisi` : h ? `${h} rilis belum ada hasilnya` : 'Semua angka makro sudah terisi'; },
  alat: (d, b) => (b === 'kalender' ? B(ic('plus') + 'Tambah jadwal', 'open:form:mkjadwal', 'main') : '') + (b === 'isi' ? B(ic('import') + 'Tempel banyak baris', 'open:form:mktempel', 'main') : '') + (b === 'sumber' ? '' : B(ic('sync') + 'Tarik data harian', 'open:yakin:mk.sync:x', b === 'harian' ? 'main' : '')),
  angka(d) { const n = f => d.manual.filter(f).length, dekat = d.jadwal.filter(x => x.day >= T && x.day < T + 7).length, api = d.harian.filter(x => x.status !== 'kosong'), akhir = Math.max(...api.map(x => x.day ?? -1)); return [['Belum diisi', nf(n(x => mkSt(x) === 'kosong')), `dari ${d.manual.length} indikator`], ['Waktunya dicek', nf(n(mkBasi)), 'rilis barunya mungkin sudah keluar'], ['Rilis 7 hari ini', nf(dekat), 'di kalender'], ['Seri harian', `${api.length} dari ${d.harian.length}`, api.length && akhir >= 0 ? `terbaru ${tgl(akhir)}` : 'belum ada data']]; },
  bagian: d => ({
    angka: { l: 'Bulanan dan kuartalan', n: d.manual.length, isi: () => grid(polos(daftar('mkangka'))) },
    isi: { l: 'Isi banyak', n: d.seri.length, isi: () => mkHalamanIsi(d) },
    ...(d.sumber ? { sumber: { l: 'Sumber', n: d.sumber.filter(x => x.nyala).length, isi: () => mkHalamanSumber(d) } } : {}),
    kalender: { l: 'Kalender rilis', n: d.jadwal.length, isi: () => grid(polos(daftar('makrojadwal') + (d.jadwalPenuh ? '<p class="bantu">Yang dimuat 100 jadwal terbaru.</p>' : ''))) },
    harian: { l: 'Seri harian', n: d.harian.length, isi: () => grid(polos(daftar('mkharian', `<p class="bantu" style="margin:0 0 12px">Ditarik otomatis Senin sampai Jumat jam 18.00 dan 20.00, ditambah tiap pagi jam 07.30, dari BI, US Treasury, New York Fed, BLS, BPS, dan FRED${d.tradingview ? ', ditambah SBN 5Y dan 10Y dari TradingView' : ''}.${d.fred ? '' : ' <b class="warn">Kunci FRED belum diisi di server, jadi VIX, dolar, dan minyak dilewati.</b>'} SBN${d.tradingview ? ' tenor lain' : ''}, CDS, VIX, indeks saham dunia, dan harga pasar seperti emas dan Bitcoin belum punya sumber otomatis, jadi diisi tangan: buka serinya, lalu tekan Isi angka, atau sekaligus lewat Isi banyak.</p>` + mkSumber(d)))) },
  }),
};
const mkSaringWilayah = { k: 'w', l: 'Semua wilayah', o: () => Object.entries(MK_WILAYAH), cocok: (x, v) => x.wilayah === v };
const mkKolNama = l => ({ l, v: x => x.nama, sub: x => `${MK_WILAYAH[x.wilayah] || esc(x.wilayah)}${x.per === 'daily' ? '' : `, ${(MK_PER[x.per] || '').toLowerCase()}`}`, s: x => x.nama });
const mkKolNilai = { l: 'Nilai', hp: '', num: 1, pos: 'kanan', v: x => x.status === 'kosong' ? '<span class="mt">Belum ada</span>' : `<b>${mkNilai(x.nilai, x.satuan)}</b>`, s: x => x.nilai, c: x => x.nilai ?? '' };
/* Riwayat satu seri diambil waktu panelnya dibuka */
function mkRiwayat(x) {
  const r = (S.mk ||= {})[x.id];
  if (!r) { S.mk[x.id] = { muat: 1 }; API.menu('makro', { riwayat: x.id }).then(d => { S.mk[x.id] = d.riwayat; }).catch(e => { S.mk[x.id] = { gagal: e.message }; }).then(() => { if (S.stack.at(-1)?.id.endsWith(':' + x.id)) { $('insp').dataset.jaga = '1'; paintInsp(); } }); }
  const l = S.mk[x.id]; if (l.muat) return `<div class="rangka" role="status" aria-label="Memuat riwayat"><div class="isi">${'<i class="g"></i>'.repeat(3)}</div></div>`;
  if (l.gagal) return `<p class="say"><b class="down">Riwayatnya gagal dimuat.</b> ${esc(l.gagal)}</p>`;
  if (!l.length) return '<p class="say">Belum ada angka yang tersimpan.</p>';
  const f = v => mkNilai(v, x.satuan).replace(/&#39;|&quot;|&amp;/g, ''), a = l.at(-1), label = y => x.per === 'daily' || !y.periode ? tgl(y.day) : y.periode;
  return (l.length > 1 ? grafik({ id: 'mkriwayat', h: 120, kecil: true, seri: [{ l: x.nama, v: l.map(y => y.nilai) }], fx: f, sumbu: (v, d = 0) => nf(v, Math.max(d, Number.isInteger(v) ? 0 : 1)), v: f(a.nilai), sub: esc(label(a)), head: i => label(l[i]), lab: i => label(l[i]), aria: `Riwayat ${x.nama}` }) : '')
    + (x.per === 'daily' ? '' : facts(l.slice(-6).reverse().map(y => [`${esc(y.periode || tgl(y.day))}<br><span style="font-size:12px">berlaku ${thn(y.day)}, ${esc(y.sumber)}${y.oleh ? `, diisi ${esc(y.oleh)}` : ''}${mkBuka(y.tautan) ? `. ${mkBuka(y.tautan)}` : ''}</span>`, mkNilai(y.nilai, x.satuan)])));
}
const mkDetail = (x, foot, st) => ({ title: esc(x.nama), body: `<div><p class="big">${x.status === 'kosong' ? 'Belum ada' : mkNilai(x.nilai, x.satuan)}</p><p>${x.status === 'kosong' ? 'Di situs tertulis Data belum tersedia' : `${esc(x.periode && x.per !== 'daily' ? x.periode : x.day != null ? thn(x.day) : '-')}${x.lalu == null ? '' : `, ${mkGerak(x) || 'sama dengan sebelumnya'}`}`}</p></div>${facts([['Status', st(x)], ['Wilayah', MK_WILAYAH[x.wilayah] || esc(x.wilayah)], ['Berlaku', x.day == null ? '-' : thn(x.day)], ['Sumber', `${esc(x.sumber || '-')}${mkBuka(x.tautan) ? `<br>${mkBuka(x.tautan)}` : ''}`], ...(x.oleh ? [['Diisi oleh', `${esc(x.oleh)}${x.diisi == null ? '' : `, ${thn(x.diisi)}`}`]] : []), ...(x.ubah != null ? [['Terakhir disimpan', thn(x.ubah)]] : []), ...(x.catatan ? [['Catatan', esc(x.catatan)]] : []), ['Kunci seri', esc(x.id)]])}<div><h3>Riwayat</h3>${mkRiwayat(x)}</div>`, foot });

L.mkangka = {
  menu: 'makro', satuan: 'indikator', hint: 'Cari indikator atau sumber', data: () => mkD().manual, cari: x => `${x.nama} ${x.id} ${x.sumber}`,
  tab: { opsi: () => [['semua', 'Semua status'], ['kosong', 'Belum diisi'], ['basi', 'Cek rilis baru'], ['isi', 'Terisi']], ...cbg(mkSt) },
  saring: [mkSaringWilayah, { k: 'p', l: 'Bulanan dan kuartalan', o: () => [['monthly', 'Bulanan'], ['quarterly', 'Kuartalan']], cocok: (x, v) => x.per === v }],
  kolom: [mkKolNama('Indikator'), mkKolNilai, { l: 'Sebelumnya', num: 1, v: x => mkNilai(x.lalu, x.satuan), s: x => x.lalu }, { l: 'Periode', hp: '', v: x => esc(x.periode || '-'), s: x => x.periode || null }, { l: 'Berlaku', v: x => x.day == null || x.status === 'kosong' ? '-' : thn(x.day), s: x => x.day }, { l: 'Sumber', drop: 1, v: x => esc(x.sumber || '-'), s: x => x.sumber }, { l: 'Status', hp: '', pos: 'status', v: mkTag, s: mkSt }],
  detail: x => mkDetail(x, B('Isi angka', 'push:form:mkangka:' + x.id, 'main'), mkTag), kosong: ['Belum ada indikator', 'Daftarnya diatur di server.'],
};
L.mkharian = {
  menu: 'makro', satuan: 'seri', hint: 'Cari seri', data: () => mkD().harian, cari: x => `${x.nama} ${x.id} ${x.sumber}`, saring: [mkSaringWilayah],
  kolom: [mkKolNama('Seri'), mkKolNilai, { l: 'Sebelumnya', num: 1, v: x => mkNilai(x.lalu, x.satuan), s: x => x.lalu }, { l: 'Tanggal data', hp: '', v: x => x.day == null ? '-' : thn(x.day), s: x => x.day }, { l: 'Sumber', hp: '', v: x => esc(x.sumber || '-'), s: x => x.sumber }, { l: 'Status', hp: '', pos: 'status', v: mkTagHarian, s: mkSt }],
  detail: x => mkDetail(x, x.batas ? B('Isi angka', 'push:form:mkharian:' + x.id, 'main') : B('Tutup', 'close'), mkTagHarian), kosong: ['Belum ada data harian', 'Tekan Tarik data harian di atas.'],
};
/* Yang akan datang dari yang paling dekat, lalu yang sudah lewat dari yang paling baru */
const mkUrut = l => [...l.filter(x => x.day >= T).sort((a, b) => a.day - b.day || a.jam.localeCompare(b.jam)), ...l.filter(x => !(x.day >= T)).sort((a, b) => (b.day ?? 0) - (a.day ?? 0) || b.jam.localeCompare(a.jam))];
L.makrojadwal = {
  menu: 'makro', satuan: 'jadwal', hint: 'Cari rilis atau sumber', data: () => mkUrut(mkD().jadwal), cari: x => `${x.nama} ${x.periode} ${x.sumber}`,
  tab: { opsi: () => [['semua', 'Semua jadwal'], ['nanti', 'Akan datang'], ['lewat', 'Sudah lewat'], ['hasil', 'Hasil belum diisi']], cocok: (x, v) => v === 'semua' || (v === 'nanti' ? x.day >= T : v === 'lewat' ? x.day < T : mkHasilKosong(x)) },
  saring: [mkSaringWilayah, { k: 'd', l: 'Semua dampak', o: () => Object.entries(MK_DAMPAK), cocok: (x, v) => x.dampak === v }],
  kolom: [{ l: 'Rilis', v: x => x.nama, sub: x => `${MK_WILAYAH[x.wilayah] || esc(x.wilayah)}${x.periode ? `, ${esc(x.periode)}` : ''}`, s: x => x.nama }, { l: 'Tanggal', xhp: 1, v: x => x.day == null ? '-' : tgl(x.day), s: x => x.day }, { l: 'Jam', hp: '', pos: 'kanan', v: x => esc(x.jam || '-'), s: x => x.jam || null }, { l: 'Dampak', v: x => esc(MK_DAMPAK[x.dampak] || x.dampak || '-'), s: x => ['high', 'med', 'low'].indexOf(x.dampak) }, { l: 'Hasil', v: x => x.aktual ? `<b>${esc(x.aktual)}</b>` : '-', s: x => x.aktual || null }, { l: 'Perkiraan', v: x => esc(x.perkiraan || '-') }, { l: 'Sebelumnya', v: x => esc(x.lalu || '-') }, { l: 'Sumber', drop: 1, v: x => esc(x.sumber || '-'), s: x => x.sumber }, { l: '', hp: '', pos: 'status', v: x => mkHasilKosong(x) ? tag('Hasil belum diisi', 'warn') : '', nihil: x => !mkHasilKosong(x) }],
  grup: { kol: 'Tanggal', f: perHari(x => x.day ?? 0) },
  detail: x => ({ title: 'Jadwal rilis', body: `<div><p class="jdl">${esc(x.nama)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${x.day == null ? '-' : tglx(x.day)}${x.jam ? `, ${esc(x.jam)} WIB` : ''}</p></div>${facts([['Wilayah', MK_WILAYAH[x.wilayah] || esc(x.wilayah)], ['Periode', esc(x.periode || '-')], ['Dampak', esc(MK_DAMPAK[x.dampak] || x.dampak)], ['Hasil', x.aktual ? esc(x.aktual) : mkHasilKosong(x) ? '<span class="warn">Belum diisi</span>' : '-'], ['Perkiraan', esc(x.perkiraan || '-')], ['Sebelumnya', esc(x.lalu || '-')], ['Sumber', esc(x.sumber || '-')]])}`, foot: tombolHapus('makrojadwal', x) + tombolUbah('mkjadwal', x) }),
  kosong: ['Belum ada jadwal', 'Tambah rilis pertama dari tombol di atas.'],
};
bisaHapus('makrojadwal', 'jadwal', 'hilang dari kalender di Dashboard Makro. Nggak bisa diurungkan, jadi harus diisi ulang kalau ternyata masih perlu.', ids => { const d = mkD(); d.jadwal = d.jadwal.filter(x => !ids.includes(x.id)); });

/* ---------- Form ----------
   Angkanya langsung dilihat pengunjung, jadi selalu diperiksa sekali lagi sebelum disimpan */
const mkPeriksa = (kunci, x, v) => { S.mkBaru = { kunci, id: x?.id || '', v }; openD('yakin', `${kunci}:${x?.id || 'baru'}`, true); };
const mkSelesai = form => ok => { if (ok) { delete DRAF['form:' + form]; S.mkBaru = null; } };
F.mkangka = {
  judul: x => esc(x.nama), ambil: r => cariBaris('mkangka', r), tombol: 'Periksa dulu', pesan: x => MK_SENDIRI.includes(x.id) ? 'Tanggal yang sama menimpa angka lama. Tanggal baru menambah riwayat.' : 'Posisinya di grafik ikut periodenya. Periode yang sama menimpa angka lama, periode baru menambah riwayat.',
  isi: x => [{ k: 'nilai', l: `Nilai (${esc(x.satuan)})`, t: 'angka', s: 1, min: -1e12, d: x.nilai, h: 'Kosongkan kalau memang belum ada' }, { k: 'lalu', l: 'Angka sebelumnya', t: 'angka', s: 1, min: -1e12, d: x.lalu, ...(x.nilai == null ? {} : { h: `Buat periode baru: ${mkNilai(x.nilai, x.satuan)}` }) }, { k: 'periode', l: 'Periode', s: 1, w: 1, max: 48, p: x.per === 'quarterly' ? '3Q26' : 'Des 2026' }, MK_SENDIRI.includes(x.id) ? { k: 'tanggal', l: 'Tanggal berlaku', t: 'date', s: 1, w: 1, d: x.day ?? T } : { k: 'tanggal', l: 'Tanggal rilis', t: 'date', s: 1, w: 1, d: T, h: 'Cuma masuk ke catatan' }, { k: 'sumber', l: 'Sumber resmi', w: 1, max: 120, p: 'Bank Indonesia, BPS' }, { k: 'tautan', l: 'Tautan sumber', d: '', max: 500, p: 'https://', h: 'Alamat halaman tempat angkanya dibaca' }, { k: 'catatan', l: 'Catatan', max: 255 }],
  cek(v, x) {
    const g = v.nilai == null && !v.tautan ? null : mkTautan(v.tautan); if (g) return ['tautan', g];
    const a = mkAkhir(x, v.periode), contoh = x.per === 'quarterly' ? '3Q26' : 'Nov 2026', awal = a == null ? '' : iso(a - (x.per === 'quarterly' ? 62 : 0)).slice(0, 7);
    if (a == null) return ['periode', `Periodenya belum terbaca, tulis seperti ${contoh}`];
    if (MK_SENDIRI.includes(x.id)) return iso(v.tanggal).slice(0, 7) >= awal && v.tanggal <= a ? null : ['tanggal', 'Tanggalnya di luar periode itu'];
    return a > T ? ['periode', 'Periodenya belum selesai'] : v.tanggal > T ? ['tanggal', 'Tanggal rilisnya belum lewat'] : iso(v.tanggal).slice(0, 7) < awal ? ['tanggal', 'Tanggal rilisnya lebih dulu dari periodenya'] : null;
  },
  simpan: (v, x) => mkPeriksa('mk.angka', x, v),
};
YAKIN['mk.angka'] = r => {
  const b = S.mkBaru, x = cariBaris('mkangka', r); if (!x || b?.kunci !== 'mk.angka' || b.id !== r) return; const v = b.v, sendiri = MK_SENDIRI.includes(x.id), per = sendiri ? v.tanggal : mkAkhir(x, v.periode), ada = x.day != null && x.ubah != null, lebihTua = ada && per < x.day, sama = ada && per === x.day;
  return { judul: `Pakai angka ini buat ${esc(x.nama)}?`, isi: `${lebihTua ? `${sendiri ? 'Tanggalnya' : 'Periodenya'} lebih lama dari angka yang tampil sekarang (${sendiri ? thn(x.day) : esc(x.periode)}), jadi di situs angka utamanya tetap. Angka ini cuma masuk ke riwayat dan grafiknya.` : `Dashboard Makro langsung menampilkan ${v.nilai == null ? '<b>Data belum tersedia</b> buat indikator ini' : 'angka ini'}. ${sama ? `Angka lama di ${sendiri ? 'tanggal' : 'periode'} yang sama ditimpa.` : ada ? 'Angka lama tetap jadi riwayat.' : ''}`} Bisa diurungkan.${per > T ? ' <b class="warn">Tanggal berlakunya belum lewat.</b>' : ''}`,
    fakta: [['Tampil sekarang', x.status === 'kosong' ? 'Belum ada' : `${mkNilai(x.nilai, x.satuan)}, ${esc(x.periode)}`], ['Jadi', `<b>${v.nilai == null ? 'Kosong' : mkNilai(v.nilai, x.satuan)}</b>, ${esc(v.periode)}`], ['Angka sebelumnya', mkNilai(v.lalu, x.satuan)], [sendiri ? 'Berlaku' : 'Rilis', thn(v.tanggal)], ['Sumber', `${esc(v.sumber)}${mkBuka(v.tautan) ? `<br>${mkBuka(v.tautan)}` : ''}`]], tombol: 'Simpan', c: 'main',
    lakukan: () => change('makro.save', { id: r, ...v, tanggal: iso(v.tanggal) }, `${x.nama} ${v.periode} disimpan`, 'Data', ref => { const l = mkD().manual, i = l.findIndex(y => y.id === r); if (i >= 0) l[i] = ref.baris; delete S.mk?.[r]; }).then(mkSelesai('mkangka:' + r)) };
};
/* Seri harian: kotaknya selalu mulai kosong, supaya angka lama nggak tersimpan lagi dengan tanggal baru */
F.mkharian = {
  judul: x => esc(x.nama), ambil: r => { const x = cariBaris('mkharian', r); return x?.batas && { ...x, nilai: null, sumber: null, tautan: null, catatan: null, akhir: x.nilai }; }, tombol: 'Periksa dulu', pesan: x => `${x.akhir == null ? 'Belum ada angkanya.' : `Terakhir ${mkNilai(x.akhir, x.satuan)} per ${thn(x.day)}.`} Tanggal yang sama menimpa angka lama, tanggal baru menambah riwayat.`,
  isi: x => [{ k: 'nilai', l: `Nilai (${esc(x.satuan)})`, t: 'angka', s: 1, w: 1, min: x.batas[0], maks: x.batas[1], p: x.satuan === '%' ? '7,75' : '106' }, { k: 'tanggal', l: 'Tanggal data', t: 'date', s: 1, w: 1, h: 'Tanggal penutupan di sumbernya, bukan tanggal mengisi' }, { k: 'sumber', l: 'Sumber', w: 1, max: 120, p: 'Nama penerbitnya' }, { k: 'tautan', l: 'Tautan sumber', w: 1, max: 500, p: 'https://', h: 'Alamat halaman tempat angkanya dibaca' }, { k: 'catatan', l: 'Catatan', max: 255 }],
  cek: v => mkTautan(v.tautan) ? ['tautan', mkTautan(v.tautan)] : iso(v.tanggal) < '2020-01-01' ? ['tanggal', 'Tanggalnya terlalu lama, cek lagi tahunnya'] : v.tanggal > T ? ['tanggal', 'Tanggalnya belum lewat'] : [0, 6].includes(at(v.tanggal).getUTCDay()) ? ['tanggal', 'Tanggalnya akhir pekan, pasar tutup'] : null,
  simpan: (v, x) => mkPeriksa('mk.harian', x, v),
};
YAKIN['mk.harian'] = r => {
  const b = S.mkBaru, x = cariBaris('mkharian', r); if (!x || b?.kunci !== 'mk.harian' || b.id !== r) return;
  const v = b.v, ada = x.nilai != null && x.day != null, r_ = Array.isArray(S.mk?.[r]) ? S.mk[r].find(y => y.day === v.tanggal) : null, timpa = r_ ? r_.nilai : ada && x.day === v.tanggal ? x.nilai : null, jauh = ada && Math.abs(v.nilai - x.nilai) > (x.satuan === '%' ? 1 : x.nilai * .3);
  return { judul: `Pakai angka ini buat ${esc(x.nama)}?`, isi: `${ada && v.tanggal < x.day ? `Tanggalnya lebih lama dari yang tampil sekarang (${thn(x.day)}), jadi cuma masuk ke riwayat dan grafiknya.` : 'Dashboard Makro langsung menampilkan angka ini dengan tanggal dan sumbernya.'} ${timpa == null ? '' : `Angka lama di tanggal itu, ${mkNilai(timpa, x.satuan)}, ditimpa. `}Bisa diurungkan.${jauh ? ` <b class="warn">Bedanya jauh dari angka terakhir, ${mkNilai(x.nilai, x.satuan)}. Cek lagi ketikannya.</b>` : ''}`,
    fakta: [['Tampil sekarang', ada ? `${mkNilai(x.nilai, x.satuan)}, ${thn(x.day)}` : 'Belum ada'], ['Jadi', `<b>${mkNilai(v.nilai, x.satuan)}</b>, ${thn(v.tanggal)}`], ['Sumber', `${esc(v.sumber)}${mkBuka(v.tautan) ? `<br>${mkBuka(v.tautan)}` : ''}`]], tombol: 'Simpan', c: 'main',
    lakukan: () => change('makro.save', { id: r, ...v, tanggal: iso(v.tanggal) }, `${x.nama} ${tgl(v.tanggal)} disimpan`, 'Data', ref => { const l = mkD().harian, i = l.findIndex(y => y.id === r); if (i >= 0) l[i] = ref.baris; delete S.mk?.[r]; }).then(mkSelesai('mkharian:' + r)) };
};
F.mkjadwal = {
  judul: x => x ? 'Ubah jadwal' : 'Tambah jadwal', ambil: r => cariBaris('makrojadwal', r), tombol: 'Periksa dulu',
  isi: x => [{ k: 'nama', l: 'Nama rilis', w: 1, max: 160, p: 'RDG BI Rate' }, { k: 'tanggal', l: 'Tanggal rilis', t: 'date', s: 1, w: 1, d: x ? x.day : T }, { k: 'jam', l: 'Jam (WIB)', s: 1, max: 16, d: x ? '' : '14:30', p: '14:30' }, { k: 'wilayah', l: 'Wilayah', t: 'select', s: 1, d: 'domestik', o: Object.entries(MK_WILAYAH) }, { k: 'dampak', l: 'Dampak', t: 'select', s: 1, d: 'high', o: Object.entries(MK_DAMPAK) }, { k: 'periode', l: 'Periode', s: 1, max: 48, p: 'Des 2026' }, { k: 'sumber', l: 'Sumber', s: 1, w: 1, max: 120, d: x ? '' : 'Bank Indonesia' }, { k: 'perkiraan', l: 'Perkiraan', s: 1, max: 48, p: '6,00%' }, { k: 'lalu', l: 'Sebelumnya', s: 1, max: 48, p: '6,00%' }, { k: 'aktual', l: 'Hasil', max: 48, h: 'Diisi setelah rilisnya keluar' }],
  simpan: (v, x) => mkPeriksa('mk.jadwal', x, v),
};
YAKIN['mk.jadwal'] = r => {
  const b = S.mkBaru, x = r === 'baru' ? null : cariBaris('makrojadwal', r); if (b?.kunci !== 'mk.jadwal' || (b.id || 'baru') !== r || (r !== 'baru' && !x)) return; const v = b.v;
  return { judul: x ? 'Simpan perubahan jadwal ini?' : 'Tambah jadwal ini?', isi: `Langsung tampil di kalender Dashboard Makro${v.aktual ? ', termasuk hasilnya' : ''}. Bisa diurungkan.`, fakta: [['Rilis', esc(v.nama)], ['Tanggal', `${tglx(v.tanggal)}${v.jam ? `, ${esc(v.jam)} WIB` : ''}`], ['Wilayah dan dampak', `${MK_WILAYAH[v.wilayah]}, ${MK_DAMPAK[v.dampak].toLowerCase()}`], ['Hasil', esc(v.aktual || '-')], ['Perkiraan', esc(v.perkiraan || '-')], ['Sebelumnya', esc(v.lalu || '-')], ['Sumber', esc(v.sumber)]], tombol: x ? 'Simpan' : 'Tambah jadwal', c: 'main',
    lakukan: () => change(x ? 'makrojadwal.update' : 'makrojadwal.create', { id: x?.id, ...v, tanggal: iso(v.tanggal) }, `Jadwal ${v.nama} ${x ? 'disimpan' : 'ditambahkan'}`, 'Data', ref => { const d = mkD(); d.jadwal = [ref.baris, ...d.jadwal.filter(y => y.id !== ref.baris.id)]; }).then(mkSelesai(x ? 'mkjadwal:' + x.id : 'mkjadwal')) };
};
YAKIN['mk.sync'] = () => { const d = mkD(); return { judul: 'Tarik data harian sekarang?', isi: `Mengambil angka terbaru dari semua sumber yang menyala, lalu langsung tampil di Dashboard Makro. Angka yang diisi tangan nggak ditimpa. Berjalan di belakang, jadi halaman ini boleh ditinggal. Bisa ditarik lagi lima menit kemudian, dan nggak bisa diurungkan.${d.fred ? '' : ' Minyak, dolar, klaim pengangguran, PDB, PCE, dan ritel AS dilewati karena kunci FRED belum diisi.'}`, tombol: 'Tarik sekarang', c: 'main', lakukan: () => { change('makro.sync', {}, 'Penarikan data makro dimulai', 'Data', () => { if (K('makro')) K('makro').jalan = true; }).then(ok => { if (ok) mkPantau(); }); } }; };
