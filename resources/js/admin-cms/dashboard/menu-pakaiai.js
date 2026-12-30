/* ================= AI Usage & Logs, bagian Biaya =================
   Biaya, token, kegagalan, dan lama jawaban semua fitur AI (khusus admin). Isi pertanyaannya nggak ikut dikirim ke sini.
   Biayanya dari jawaban OpenRouter. Penyedia yang nggak menyebut biaya dihitung nol, dan jumlahnya disebut. */
const BA = () => K('ai').biaya, RENTANG_AI = [['7', '7 hari'], ['30', '30 hari'], ['bulan', 'Bulan ini']];
const usd = v => `US$${nf(v, v && v < .1 ? 4 : 2)}`;
const rupiahAi = v => BA().kurs ? rp(v * BA().kurs.n) : '', usdRp = v => `${usd(v)}${BA().kurs && v ? `<small> ${rupiahAi(v)}</small>` : ''}`;
const UKUR_AI = { biaya: { l: 'Biaya', f: usd, s: v => `$${nf(v, !v || v >= 10 ? 0 : v < .1 ? 3 : 2)}` }, token: { l: 'Token', f: nf, s: axis }, minta: { l: 'Permintaan', f: nf, s: axis } };
const totalAi = k => sum(BA().fitur, x => x[k]), tokenAi = x => x.masuk + x.keluar, rentangAi = () => RENTANG_AI.find(r => r[0] === BA().rentang)[1].toLowerCase();

/* Paling banyak tiga fitur punya warna sendiri, sisanya digabung. Urutannya tetap dari biaya, jadi warnanya nggak pindah waktu ukurannya diganti. */
function seriAi(u) {
  const d = BA(), urut = d.fitur.map(f => d.harian.find(h => h.id === f.id)).filter(Boolean), n = d.hari.length, muka = urut.length > 4 ? urut.slice(0, 3) : urut.slice(0, 4), sisa = urut.slice(muka.length);
  return [...muka.map((h, i) => ({ l: esc(h.nama), v: h[u], c: ['s1', 's2', 's3', 'prev'][i] })), ...(sisa.length ? [{ l: 'Lainnya', v: Array.from({ length: n }, (_, i) => sum(sisa, h => h[u][i])), c: 'prev' }] : [])];
}
function grafikAi() {
  const d = BA(), u = S.pakaiukur || 'biaya', k = UKUR_AI[u], seri = seriAi(u), tot = d.hari.map((_, i) => sum(seri, s => s.v[i])), semua = sum(tot);
  return grafik({ id: 'pakaiai', legHari: true, h: 190, d: 250, jenis: 'batang', seri, fx: k.f, sumbu: k.s, v: k.f(semua), sub: `${rentangAi()}${u === 'biaya' && d.kurs && semua ? `, setara ${rupiahAi(semua)}` : ''}`, head: i => tglx(d.hari[i]), ket: i => `${nf(sum(d.harian, h => h.minta[i]))} permintaan`, lab: i => tgl(d.hari[i]), aria: `${k.l} AI per hari`,
    tabel: () => table([['Tanggal'], ...seri.map(s => [s.l, 1]), ['Total', 1]], tot.map((v, i) => `<tr>${td(tgl(d.hari[i]))}${seri.map(s => num(k.f(s.v[i]))).join('')}${num(k.f(v))}</tr>`).reverse()) });
}
/* Dari yang paling mahal. Kalau belum ada biayanya, batangnya memakai jumlah permintaan. */
function batangAi(l, nama, ket) {
  const pakai = Math.max(...l.map(x => x.biaya)) > 0 ? 'biaya' : 'minta', atas = Math.max(...l.map(x => x[pakai])) || 1;
  return `<ul class="batas-ai">${l.map(x => `<li><div><b>${esc(nama(x))}</b><span>${usdRp(x.biaya)}</span></div><span class="track"><i style="width:${(x[pakai] / atas * 100).toFixed(1)}%"></i></span><small>${[ket?.(x), `${nf(x.minta)} permintaan`, `${axis(tokenAi(x))} token`, x.ms ? lamaAi(x.ms) : ''].filter(Boolean).join(', ')}${x.gagal ? `, <span class="down">${nf(x.gagal)} gagal</span>` : ''}</small></li>`).join('')}</ul>`;
}
const barisBatas = x => `<li><div><b>${esc(x.nama)}</b><span>${usdRp(x.terpakai)}${x.batas == null ? '' : ` dari ${usd(x.batas)}`}</span></div>${x.batas == null ? '' : `<span class="track"><i style="width:${Math.min(100, x.terpakai / (x.batas || 1) * 100).toFixed(1)}%${x.terpakai >= x.batas * .8 ? ';background:var(--warn)' : ''}"></i></span>`}<small>${x.batas == null ? '' : `Sisa ${usd(Math.max(0, x.batas - x.terpakai))}. `}Perkiraan akhir bulan ${usd(x.batas == null ? x.perkiraan : Math.min(x.perkiraan, x.batas))}${x.batas != null && x.perkiraan > x.batas ? ', <b class="warn">batasnya habis duluan</b>' : ''}</small></li>`;
function saldoAi() {
  const s = BA().saldo;
  if (!s) return '<p class="say" role="status">Menanyakan ke OpenRouter...</p>';
  if (s.pesan) return `<p class="say">${esc(s.pesan)} ${B('Coba lagi', 'pakai.saldo')}</p>`;
  return facts([['Hari ini', s.hari == null ? '-' : usdRp(s.hari)], ['Bulan ini', s.bulan == null ? '-' : usdRp(s.bulan)], ['Sisa batas kunci', s.sisa == null ? 'Kuncinya nggak dibatasi' : `${usd(s.sisa)}${s.batas == null ? '' : ` dari ${usd(s.batas)}`}`], ['Saldo akun', s.saldo == null ? 'Nggak bisa dibaca kunci biasa. Lihat di openrouter.ai' : usdRp(s.saldo)]]);
}
function biayaAi() {
  const d = BA(), minta = totalAi('minta'), b = d.bulan, tanpa = totalAi('tanpaBiaya'), g = sum(d.gagal, x => x.n);
  if (!minta) return grid(sec('Bulan ini', '', `<ul class="batas-ai">${[b.semua, ...b.batas].map(barisBatas).join('')}</ul>`, '', 'w6'), sec('Menurut OpenRouter', '', `<div id="saldo-ai">${saldoAi()}</div>`, '', 'w6'), polos(empty(`Belum ada pemakaian AI ${d.rentang === 'bulan' ? 'bulan ini' : `dalam ${rentangAi()}`}`, 'Biaya dan tokennya muncul sesudah ada fitur AI yang dipakai.')));
  return grid(
    sec('Pemakaian per hari', tanpa ? `${nf(tanpa)} permintaan dari penyedia yang nggak menyebut biayanya, jadi dihitung nol.` : '', `<div class="atur-g">${saringGrafik('pakaiukur', S.pakaiukur || 'biaya', Object.entries(UKUR_AI).map(([k, x]) => [k, x.l]), 'Ukuran')}</div>${grafikAi()}`, tblBtn('pakaiai'), 'w8'),
    sec('Bulan ini', `${nf(b.sisa)} hari lagi. Perkiraannya dari rata-rata tujuh hari terakhir.`, `<ul class="batas-ai">${[b.semua, ...b.batas].map(barisBatas).join('')}</ul>`, '', 'w4'),
    sec('Per fitur', '', batangAi(d.fitur, x => x.nama), '', 'w6'), sec('Per model', '', batangAi(d.model.slice(0, 12), x => x.model || '-', x => namaAi(x.provider)), '', 'w6'),
    sec('Per admin', 'Member digabung, tanpa nama.', batangAi(d.orang, x => x.nama), '', 'w6'),
    sec('Yang gagal', g ? `${nf(totalAi('gagal'))} dari ${nf(minta)} permintaan, ${rentangAi()}.${totalAi('gagal') > g ? ` Rinciannya cuma dari ${nf(g)} yang terbaru.` : ''}` : '', d.gagal.length ? `<ul class="batas-ai">${d.gagal.slice(0, 8).map(x => `<li><div><b>${esc(x.sebab)}</b><span>${nf(x.n)} kali</span></div><small>${esc(x.fitur)}, terakhir ${tglJam(x.day, x.jam)}</small></li>`).join('')}</ul>` : empty('Nggak ada yang gagal', `Semua permintaan ${d.rentang === 'bulan' ? 'bulan ini' : `dalam ${rentangAi()}`} terjawab.`), '', 'w6'),
    sec('Menurut OpenRouter', 'Tagihan sebenarnya ada di sana, termasuk pemakaian kunci ini di luar situs.', `<div id="saldo-ai">${saldoAi()}</div>`),
    sec('Catatan permintaan', 'Isi pertanyaan dan jawabannya nggak ditampilkan di sini.', daftar('ailog'), `<button type="button" class="btn" data-do="pakai.unduh">${ic('save')}<span>Unduh semua</span></button>`));
}
const angkaBiaya = () => { const d = BA(), m = totalAi('minta'), g = totalAi('gagal'), b = totalAi('biaya'); return [['Biaya', usd(b), d.kurs ? `setara ${rupiahAi(b)}, kurs ${d.kurs.per}` : rentangAi()], ['Permintaan', nf(m), m ? `${nf(g)} gagal, ${pc(g / m)}` : rentangAi()], ['Token', axis(totalAi('masuk') + totalAi('keluar')), `${axis(totalAi('masuk'))} masuk, ${axis(totalAi('keluar'))} keluar`], ['Waktu jawab', lamaAi(d.lama.tengah), d.lama.n ? `5% terlama di atas ${lamaAi(d.lama.lambat)}` : 'belum ada yang berhasil']]; };
{
  const k = KEL.ai, { judul, angka: angkaLama, bagian, alat } = k, biaya = (d, b) => d.biaya && b === 'biaya';
  Object.assign(k, {
    ket: 'Biaya, token, dan kegagalan fitur AI, ditambah pertanyaan member ke Analis AI.',
    judul: (d, b) => biaya(d, b) ? `${usd(d.biaya.bulan.semua.terpakai)} terpakai buat AI bulan ini` : judul(d, b), alat: (d, b) => biaya(d, b) ? '<a class="btn" href="#kelola-setting-ai">Atur model AI</a>' : alat(d, b), angka: (d, b) => biaya(d, b) ? angkaBiaya() : angkaLama(d, b),
    samping: d => d.biaya && (S.bag.ai || 'biaya') === 'biaya' ? pilihan('pakai-r', d.biaya.rentang, RENTANG_AI, v => `pakai.rentang:${v}`, { l: 'Rentang', daftar: true }) : '',
    bagian: d => ({ ...(d.biaya ? { biaya: { l: 'Biaya', isi: () => ({ html: biayaAi(), after: () => { if (!BA().saldo) ACT['pakai.saldo'](); } }) } } : {}), ...bagian(d) }),
  });
}
ACT['pakai.rentang'] = async v => {
  if (v === BA().rentang) return;
  $('canvas').classList.add('is-busy');
  try { const { saldo } = BA(), d = await API.menu('ai', { bagian: 'biaya', rentang: v }); if (!K('ai')) return; K('ai').biaya = { ...d, saldo }; if (S.tab === 'ai') { render(true); if (kunciJauh(mintaJauh('ailog'))) cariJauh('ailog'); } } catch (e) { toast(e.message); } finally { $('canvas').classList.remove('is-busy'); }
};
ACT['pakai.saldo'] = async () => {
  const w = BA(), gambar_ = () => { const e = $('saldo-ai'); if (e && K('ai')?.biaya === w) e.innerHTML = saldoAi(); }; if (w.nanya) return;
  w.nanya = true; w.saldo = null; gambar_();
  try { w.saldo = await API.menu('ai', { bagian: 'saldo' }); } catch (e) { w.saldo = { pesan: e.message }; }
  w.nanya = false; gambar_();
};
/* Semua yang cocok diambil dulu dari server, jadi yang diunduh bukan cuma yang sudah tampil */
ACT['pakai.unduh'] = async () => {
  const w = BA(), p = mintaJauh('ailog'); $('canvas').classList.add('is-busy');
  try { const d = await API.menu('ai', { bagian: 'catatan', rentang: w.rentang, unduh: 1, ...p }); if (K('ai')?.biaya !== w) return; tambahBaris('ailog', d.rows); catatSisa(w.log, p, d); gambarTabel('ailog'); await exportCSV('l.ailog'); if (d.batas) toast(`Baru ${nf(d.rows.length)} baris terbaru yang diunduh. Persempit rentang atau saringannya buat sisanya.`); } catch (e) { toast(e.message); } finally { $('canvas').classList.remove('is-busy'); }
};
L.ailog = {
  menu: 'ai', satuan: 'permintaan', hint: 'Cari model atau sebab gagalnya', data: () => K('ai').biaya?.log.rows || [], cari: x => `${x.nama} ${x.model} ${x.sebab}`,
  jauh: { lagi: true, saring: true, tab: 'status', wadah: () => K('ai')?.biaya?.log, get tambah() { return { bagian: 'catatan', rentang: BA().rentang }; } },
  tab: { opsi: () => [['semua', 'Semua status'], ...Object.entries(STATUS_AI).map(([k, v]) => [k, k === 'rate_limited' ? 'Kena batas' : v[0]])], ...cbg(x => x.status) },
  saring: [{ k: 'fitur', l: 'Semua fitur', o: () => BA().fitur.map(x => [x.id, x.nama]), cocok: (x, v) => x.fitur === v }, { k: 'model', l: 'Semua model', o: () => [...new Set(BA().model.map(x => x.model))].map(m => [m, m]), cocok: (x, v) => x.model === v }, { k: 'orang', l: 'Semua orang', o: () => BA().orang.map(x => [x.id, x.nama]), cocok: (x, v) => x.ke === v }],
  kolom: [{ l: 'Fitur', v: x => x.nama, sub: x => esc(x.orang), s: x => x.nama }, { l: 'Model', hp: '', v: x => `${esc(x.model || '-')}<small>${esc(namaAi(x.provider))}</small>`, c: x => x.model, s: x => x.model }, { l: 'Token masuk', hp: 'Masuk', num: 1, v: x => nf(x.masuk), s: x => x.masuk, nihil: x => !x.masuk }, { l: 'Token keluar', hp: 'Keluar', num: 1, v: x => nf(x.keluar), s: x => x.keluar, nihil: x => !x.keluar }, { l: 'Biaya US$', hp: 'Biaya', num: 1, v: x => x.biaya == null ? '-' : usd(x.biaya), c: x => x.biaya ?? '', s: x => x.biaya }, { l: 'Waktu jawab', num: 1, drop: 1, v: x => lamaAi(x.ms), c: x => x.ms, s: x => x.ms }, { l: 'Status', hp: '', pos: 'status', v: x => `${tagAi(x)}${x.sebab ? `<small>${esc(x.sebab)}</small>` : ''}`, c: x => [(STATUS_AI[x.status] || [x.status])[0], x.sebab].filter(Boolean).join(', '), s: x => x.status }, { l: 'Waktu', hp: '', v: x => tglJam(x.day, x.jam), c: x => `${iso(x.day)} ${x.jam}`, s: x => x.day + parseFloat(x.jam) / 100 }],
  grup: { kol: 'Waktu', f: perHari(x => x.day) },
  detail: x => ({ title: esc(x.nama), body: `<div><p class="big">${x.biaya == null ? 'Biayanya nggak tercatat' : usd(x.biaya)}</p><p>${x.biaya && BA().kurs ? `setara ${rupiahAi(x.biaya)}, ` : ''}${tglJam(x.day, x.jam)}</p></div>${facts([['Oleh', esc(x.orang)], ['Status', tagAi(x)], ...(x.sebab ? [['Sebab', esc(x.sebab)]] : []), ['Provider', esc(namaAi(x.provider))], ['Model', esc(x.model || '-')], ['Token masuk', nf(x.masuk)], ['Token keluar', nf(x.keluar)], ['Waktu jawab', lamaAi(x.ms)]])}`, foot: B('Tutup', 'close') }),
  kosong: ['Belum ada permintaan', 'Tiap panggilan ke AI muncul di sini, termasuk yang gagal.'],
};
