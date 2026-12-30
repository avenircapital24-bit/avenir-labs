/* ================= AI Usage & Logs =================
   Pertanyaan member ke Analis AI, token per model, dan log audit (khusus admin). Jawaban lengkapnya diambil waktu barisnya dibuka. */
const STATUS_AI = { ok: ['Berhasil', 'diam'], rate_limited: ['Kena batas harian', 'warn'], error: ['Gagal', 'down'] };
const tagAi = x => tag(...(STATUS_AI[x.status] || [x.status || 'Belum tercatat', '']));
const NAMA_AI = { datadunia: 'Datadunia', gemini: 'Gemini', openai: 'OpenAI', openrouter: 'OpenRouter' }, namaAi = p => NAMA_AI[p] || p || '-';
const lamaAi = ms => ms ? ms < 1000 ? `${nf(ms)} ms` : `${nf(ms / 1000, 1)} detik` : '-';
/* Rincian satu baris, diambil sekali lalu disimpan sampai datanya dimuat ulang. Tombol coba lagi memakai ACT.naskah yang sudah ada. */
function rinci(kunci, ambil, tampil) {
  if (!S.naskah[kunci]) { const w = S.naskah; w[kunci] = { muat: 1 }; ambil().then(d => { w[kunci] = d; }).catch(e => { w[kunci] = { gagal: e.message }; }).then(() => { if (w === S.naskah && S.stack.length) { $('insp').dataset.jaga = '1'; paintInsp(); } }); }
  const x = S.naskah[kunci];
  return x.muat ? `<div class="rangka" role="status" aria-label="Memuat rincian"><div class="isi">${'<i class="g"></i>'.repeat(4)}</div></div>` : x.gagal ? `<p class="say"><b class="down">Rinciannya gagal dimuat.</b> ${esc(x.gagal)}</p>${B('Coba lagi', 'naskah:' + kunci)}` : tampil(x);
}
const kotakTeks = (judul, t, kode) => `<div><h3>${judul}</h3><div class="kotak-teks${kode ? ' kode' : ''}" ${kode ? 'tabindex="0"' : ''}>${esc(t)}</div></div>`;
KEL.ai = {
  label: 'AI Usage & Logs', ket: 'Pertanyaan member ke Analis AI, token yang terpakai, dan model yang menjawab.',
  judul: ({ n }) => n.gagal ? `${nf(n.gagal)} pertanyaan AI gagal dijawab dalam 7 hari` : n.hari ? `${nf(n.hari)} pertanyaan ke AI hari ini` : 'Belum ada pertanyaan ke AI hari ini',
  alat: (d, b) => csvBtn(b === 'model' ? 'l.aimodel' : b === 'audit' ? 'l.aiaudit' : 'l.ai'),
  angka: ({ n, model, batasHari }) => [['Permintaan', nf(n.semua), `${nf(n.hari)} hari ini, batasnya ${nf(batasHari)} per orang per hari`], ['Token terpakai', nf(n.token), `${nf(n.token_hari)} hari ini`], ['Rata-rata waktu jawab', lamaAi(n.latensi), 'dari yang berhasil'], ['Model terpakai', nf(model.length), n.mentok ? `${nf(n.mentok)} kali kena batas harian dalam 7 hari` : 'nggak ada yang kena batas dalam 7 hari']],
  bagian: d => ({
    pakai: { l: 'Pertanyaan', isi: () => grid(polos(daftar('ai'))) },
    model: { l: 'Per model', n: d.model.length, isi: () => grid(polos(daftar('aimodel'))) },
    ...(d.audit ? { audit: { l: 'Log audit', n: d.audit.semua, isi: () => grid(sec('Log audit model', 'Keluaran mentah dari fitur yang memakai AI, buat menelusuri jawaban yang keliru. Cuma admin yang bisa melihat bagian ini.', daftar('aiaudit'))) } } : {}),
    ...(d.proyeksi ? { proyeksi: { l: 'Proyeksi harga', isi: proyeksiAi } } : {}),
  }),
};
L.ai = {
  satuan: 'pertanyaan', hint: 'Cari orang, pertanyaan, atau model', data: () => K('ai').rows, cari: x => `${x.nama} ${x.email} ${x.soal} ${x.model} ${x.saring}`, jauh: { lagi: true, saring: true, tab: 'status' },
  tab: { opsi: () => [['semua', 'Semua status'], ...Object.entries(STATUS_AI).map(([k, v]) => [k, v[0]])], ...cbg(x => x.status) },
  saring: [{ k: 'provider', l: 'Semua provider', o: () => [...new Set([...Object.keys(NAMA_AI), ...K('ai').model.map(x => x.provider)])].filter(Boolean).map(p => [p, namaAi(p)]), cocok: (x, v) => x.provider === v }],
  kolom: [{ l: 'Pertanyaan', v: x => x.soal || 'Tanpa isi', sub: x => `${esc(x.nama)}${x.email ? `, ${esc(x.email)}` : ''}`, s: x => x.soal }, { l: 'Model', hp: '', v: x => `${esc(namaAi(x.provider))}<small>${esc(x.model)}</small>`, s: x => x.provider + x.model }, { l: 'Token', num: 1, v: x => nf(x.token), s: x => x.token, nihil: x => !x.token }, { l: 'Waktu jawab', num: 1, drop: 1, v: x => lamaAi(x.ms), s: x => x.ms }, { l: 'Status', hp: '', pos: 'status', v: tagAi, s: x => x.status }, { l: 'Waktu', hp: '', v: x => tglJam(x.day, x.jam), s: x => x.day + parseFloat(x.jam) / 100 }],
  grup: { kol: 'Waktu', f: perHari(x => x.day) },
  detail: x => ({ title: 'Pertanyaan ke AI', lebar: true, body: `<div><p class="big">${esc(x.nama)}</p><p>${x.email ? `${esc(x.email)}, ` : ''}${tglJam(x.day, x.jam)}</p></div>${rinci('ai' + x.id, () => API.menu('ai', { id: x.id }), d => kotakTeks('Pertanyaan', d.soal || '-') + (d.saring ? kotakTeks('Saringan yang dibuat', d.saring, 1) : '') + kotakTeks('Jawaban', d.isi || 'Nggak ada jawaban yang tersimpan.'))}${facts([['Status', tagAi(x)], ['Provider', esc(namaAi(x.provider))], ['Model', esc(x.model || '-')], ['Token pertanyaan', nf(x.tanya)], ['Token jawaban', nf(x.jawab)], ['Token total', nf(x.token)], ['Waktu jawab', lamaAi(x.ms)]])}`, foot: B('Tutup', 'close') }),
  kosong: ['Belum ada pertanyaan', 'Pertanyaan member ke Analis AI muncul di sini.'],
};
L.aimodel = {
  menu: 'ai', satuan: 'model', hint: 'Cari provider atau model', data: () => K('ai').model, cari: x => `${namaAi(x.provider)} ${x.provider} ${x.model}`,
  kolom: [{ l: 'Model', v: x => x.model || '-', sub: x => esc(namaAi(x.provider)), s: x => x.model }, { l: 'Permintaan', num: 1, v: x => nf(x.minta), s: x => x.minta }, { l: 'Token pertanyaan', num: 1, v: x => nf(x.tanya), s: x => x.tanya }, { l: 'Token jawaban', num: 1, v: x => nf(x.jawab), s: x => x.jawab }, { l: 'Token total', hp: 'Total', num: 1, v: x => `<b>${nf(x.token)}</b>`, c: x => x.token, s: x => x.token }],
  detail: x => ({ title: esc(x.model || 'Model'), body: `<div><p class="big">${nf(x.token)}</p><p>token, ${esc(namaAi(x.provider))}</p></div>${facts([['Permintaan', nf(x.minta)], ['Token pertanyaan', nf(x.tanya)], ['Token jawaban', nf(x.jawab)], ['Rata-rata per permintaan', nf(x.minta ? Math.round(x.token / x.minta) : 0)]])}`, foot: B('Tutup', 'close') }),
  kosong: ['Belum ada model yang dipakai', 'Model muncul setelah ada pertanyaan pertama.'],
};
L.aiaudit = {
  menu: 'ai', satuan: 'log', hint: 'Cari fitur, model, atau hash', data: () => K('ai').audit?.rows || [], cari: x => `${x.fitur} ${x.model} ${x.sidik}`, jauh: { lagi: true, wadah: () => K('ai')?.audit, tambah: { bagian: 'audit' } },
  kolom: [{ l: 'Fitur', v: x => x.fitur || '-', sub: x => `#${esc(x.id)}`, s: x => x.fitur }, { l: 'Model', hp: '', v: x => esc(x.model || '-'), s: x => x.model }, { l: 'Hash masukan', drop: 1, v: x => x.sidik ? esc(x.sidik.slice(0, 16)) + (x.sidik.length > 16 ? '...' : '') : '-', c: x => x.sidik }, { l: 'Waktu', hp: '', v: x => tglJam(x.day, x.jam), s: x => x.day + parseFloat(x.jam) / 100 }],
  grup: { kol: 'Waktu', f: perHari(x => x.day) },
  detail: x => ({ title: `Log audit #${esc(x.id)}`, lebar: true, body: `${facts([['Fitur', esc(x.fitur || '-')], ['Model', esc(x.model || '-')], ['Waktu', tglJam(x.day, x.jam)], ['Hash masukan', `<span style="overflow-wrap:anywhere">${esc(x.sidik || '-')}</span>`]])}${rinci('audit' + x.id, () => API.menu('ai', { bagian: 'audit', id: x.id }), d => (d.sumber ? kotakTeks('Sumber', d.sumber, 1) : '') + kotakTeks('Keluaran mentah', d.isi || '-', 1))}`, foot: B('Tutup', 'close') }),
  kosong: ['Belum ada log audit', 'Log muncul setelah ada fitur yang memakai AI Generator.'],
};

/* ---------- Agent proyeksi harga (khusus admin) ----------
   Muncul di Terminal, menu Technical & Risk. Angka biayanya dari catatan sendiri, bukan dari tagihan OpenRouter. */
const PR = () => K('ai').proyeksi, usd = v => `US$${nf(v, v && v < .1 ? 4 : 2)}`, modelPr = id => PR().daftarModel.find(m => m.id === id) || { nama: id, masuk: 0, keluar: 0 };
const STATUS_PR = { selesai: ['Jadi', 'diam'], ditolak: ['Jawabannya ditolak', 'warn'], gagal: ['Layanan gagal', 'down'], jalan: ['Sedang diproses', ''] };
/* Satu proyeksi: rata-rata 30 hari terakhir kalau sudah ada, selain itu perkiraan dari panjang bahannya */
const biayaPr = (m, premium, rata) => rata ?? ((premium ? PR().perkiraan.penuh : PR().perkiraan.ringkas) * m.masuk + PR().perkiraan.keluar * m.keluar) / 1e6;
const sebulanPr = d => Math.min(d.emiten[d.cakupan], d.batas_hari) * 21 * biayaPr(modelPr(d.model), d.teks_premium, d.rata);
/* Kalau tiap jawaban sepanjang batasnya. Bahannya juga dianggap paling panjang, karena tulisan gratis dikirim lengkap. */
const maksPr = d => { const m = modelPr(d.model); return (d.perkiraan.penuh * m.masuk + d.maksKeluar * m.keluar) / 1e6; };
const semuaPr = d => { const n = d.emiten.semua * 21; return `Sekitar ${usd(n * biayaPr(modelPr(d.model), d.teks_premium, d.rata))} sebulan untuk ${nf(d.emiten.semua)} emiten, paling tinggi ${usd(n * maksPr(d))} kalau jawabannya selalu panjang<small> Ini perkiraan. Agent berhenti sendiri di ${usd(d.batas_bulan)} sebulan atau ${nf(d.batas_hari)} proyeksi sehari, mana yang lebih dulu</small>`; };
const RENTANG_PR = d => d.rentangKurang ? `Harga tertinggi dan terendah belum ada di ${nf(d.rentangKosong)} dari ${nf(d.rentangSesi)} sesi terakhir, jadi emitennya ditolak agent. Unggah ulang Ringkasan Saham dulu sebelum menyalakannya.` : '';
const KIRIM_PR = 'Riset dan artikel gratis dikirim lengkap, karena isinya memang terbuka.';
function proyeksiAi() {
  const d = PR(), m = modelPr(d.model), manual = d.cakupan === 'manual';
  const lewat = !d.kunci ? 'Kunci OpenRouter belum diisi. <a class="link" href="#kelola-setting-ai">Isi di Web Settings</a>.' : d.aturanLewat ? 'Batas auto rejection di setelan sudah lewat masa berlakunya. Minta developer mencocokkannya dengan aturan BEI terbaru.' : RENTANG_PR(d);
  const setelan = facts([['Cakupan', esc(d.pilihan[d.cakupan])], ['Model', `${esc(m.nama)}<small> ${usd(m.masuk)} masuk, ${usd(m.keluar)} keluar per 1 juta token</small>`], ['Batas biaya sebulan', usd(d.batas_bulan)], ['Batas sehari', `${nf(d.batas_hari)} proyeksi`], ['Kalau semua emiten', semuaPr(d)], ['Tulisan gratis', 'Isi lengkapnya dikirim ke penyedia AI'], ['Tulisan premium', d.teks_premium ? tag('Isi lengkapnya dikirim ke penyedia AI', 'warn') : 'Cuma judul dan ringkasan publiknya yang dikirim'], ['Data harga terakhir', d.tanggal == null ? 'Belum ada' : thn(d.tanggal)]]);
  const tombol = (d.aktif ? B('Matikan', 'kel:pr.mati:x') : B('Nyalakan', 'open:yakin:pr.nyala:x', 'main')) + B('Ubah setelan', 'open:form:proyeksi') + (d.aktif ? B('Jalankan satu emiten', 'open:form:proyeksisatu') : '');
  return figs([['Status', d.aktif ? 'Menyala' : 'Mati', d.aktif ? esc(d.pilihan[d.cakupan]) : 'member nggak melihat apa pun'], ['Biaya bulan ini', usd(d.terpakai), `dari batas ${usd(d.batas_bulan)}`], ['Perkiraan sebulan', manual ? '-' : usd(sebulanPr(d)), manual ? 'cuma dijalankan admin' : `${nf(d.emiten[d.cakupan])} emiten, 21 sesi`], ['Proyeksi bulan ini', nf(d.jadi), `${nf(d.tolak)} ditolak, ${nf(d.gagal)} gagal`]])
    + grid(sec('Setelan', lewat ? `<span class="warn">${lewat}</span>` : '', `${setelan}<div class="alat" style="margin:12px 0 0">${tombol}</div>`, '', 'w6')
      + sec('Rekam jejak', `Dibandingkan dengan menebak harganya tetap. Baru bisa dibaca sesudah ${nf(d.minDinilai)} proyeksi dinilai.`, facts(d.rekam.map(r => [`${r.sesi}&nbsp;sesi`, r.n ? `Arah benar ${pc(r.arah / r.n, 0)}, masuk kisaran ${pc(r.kisaran / r.n, 0)}<small> ${nf(r.n)} dinilai. Meleset ${nf(r.meleset, 2)}%, tebakan harga tetap ${nf(r.patokan, 2)}%</small>` : 'Belum ada yang dinilai'])), '', 'w6'))
    + grid(sec('Terakhir diproses', '', d.akhir.length ? facts(d.akhir.map(x => [`${esc(x.kode)}, ${thn(x.day)}`, `${tag(...(STATUS_PR[x.status] || [esc(x.status), '']))} ${usd(x.biaya)}${x.sebab ? `<small> ${esc(x.sebab)}</small>` : ''}`])) : empty('Belum ada proyeksi', 'Nyalakan agent-nya, lalu jalankan satu emiten buat mencoba.')));
}
YAKIN['pr.nyala'] = () => {
  const d = PR();
  return d && {
    judul: 'Nyalakan agent proyeksi?', isi: `Tiap proyeksi dibayar lewat akun OpenRouter Avenir. Yang dikirim ke penyedia modelnya: angka teknikal, isi lengkap riset dan artikel gratis, dan ${d.teks_premium ? '<b>isi lengkap yang premium</b>' : 'judul serta ringkasan publik yang premium'}. Data member nggak ikut. Hasilnya langsung terlihat member yang punya akses Terminal.${d.rentangKurang ? ` <b class="warn">${RENTANG_PR(d)}</b>` : ''}`,
    fakta: [['Cakupan', esc(d.pilihan[d.cakupan])], ['Model', esc(modelPr(d.model).nama)], ['Perkiraan sebulan', d.cakupan === 'manual' ? 'Sesuai yang dijalankan admin' : `${usd(sebulanPr(d))}, paling tinggi ${usd(Math.min(d.emiten[d.cakupan], d.batas_hari) * 21 * maksPr(d))}`], ['Berhenti sendiri di', `${usd(d.batas_bulan)} sebulan`]],
    tombol: 'Nyalakan', lakukan: () => change('proyeksi.nyala', { aktif: true }, 'Agent proyeksi harga dinyalakan', 'Sistem', () => { PR().aktif = true; }),
  };
};
AKSI['pr.mati'] = () => change('proyeksi.nyala', { aktif: false }, 'Agent proyeksi harga dimatikan', 'Sistem', () => { PR().aktif = false; });
F.proyeksi = {
  judul: () => 'Setelan proyeksi harga', ambil: () => null,
  isi: () => { const d = PR(); return [
    { k: 'cakupan', l: 'Cakupan', t: 'select', w: 1, d: d.cakupan, o: Object.entries(d.pilihan).map(([k, l]) => [k, k === 'manual' ? l : `${l} (${nf(d.emiten[k])})`]) },
    { k: 'model', l: 'Model', t: 'select', w: 1, d: d.model, o: d.daftarModel.map(m => [m.id, `${m.nama}, sekitar ${usd(biayaPr(m, d.teks_premium) * 1000)} per 1.000 proyeksi`]), h: `Harga dibaca di OpenRouter ${thn(d.hargaDibaca)}` },
    { k: 'batas_bulan', l: 'Batas biaya sebulan, US$', t: 'angka', s: 1, w: 1, min: .1, maks: 500, d: d.batas_bulan }, { k: 'batas_hari', l: 'Batas proyeksi sehari', t: 'angka', s: 1, w: 1, min: 1, maks: 1000, bulat: 1, d: d.batas_hari },
    { k: 'teks_premium', l: 'Kirim isi tulisan premium', t: 'switch', d: d.teks_premium, h: `${KIRIM_PR} Kalau ini dinyalakan, isi yang berbayar juga keluar dari situs ke penyedia AI. Nyalakan cuma kalau CEO sudah setuju.` }]; },
  simpan: v => ({ nama: 'proyeksi.atur', data: v, pesan: 'Setelan proyeksi harga disimpan', jenis: 'Sistem', fn: () => Object.assign(PR(), v.model !== PR().model || v.teks_premium !== PR().teks_premium ? { rata: null } : {}, v) }),
};
F.proyeksisatu = {
  judul: () => 'Jalankan satu emiten', ambil: () => null, tombol: 'Jalankan', pesan: 'Satu emiten cuma bisa diproses sekali untuk tiap sesi. Biasanya selesai dalam satu menit.', isi: [{ k: 'kode', l: 'Kode emiten', w: 1, besar: 1, max: 10, p: 'Misalnya BBCA' }],
  simpan: v => ({ nama: 'proyeksi.jalan', data: v, pesan: `Proyeksi ${v.kode} diproses`, jenis: 'Sistem', fn: r => { const d = PR(); d.akhir.unshift({ kode: r.kode, day: d.tanggal, status: r.status, sebab: r.sebab, biaya: r.biaya, model: d.model }); d.terpakai += r.biaya; d.n++; d[{ selesai: 'jadi', ditolak: 'tolak' }[r.status] || 'gagal']++; } }),
};
