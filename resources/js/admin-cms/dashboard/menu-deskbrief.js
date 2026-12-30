/* ================= Desk Brief =================
   Data pasar diunggah tiap bursa tutup. Unggahan itu menghitung skor, menulis narasi pakai AI, dan langsung membuat briefnya terbit. */
const DESK_SKOR = [
  ['m', 'momentum_score', 'Momentum', .3, 80, ['Mayoritas indikator tren IHSG terpenuhi, misalnya harga di atas MA20.', 'IHSG di bawah MA20 dan MA60, trennya turun.', 'Tren IHSG lagi konsolidasi atau transisi.']],
  ['b', 'breadth_score', 'Market breadth', .25, 80, ['Saham yang naik jauh lebih banyak dari yang turun.', 'Jauh lebih banyak saham yang turun.', 'Saham yang naik dan turun relatif seimbang.']],
  ['f', 'foreign_score', 'Foreign flow', .2, 70, ['Asing mencatat net buy yang deras.', 'Asing masih mencatat net sell yang deras.', 'Aliran dana asing cenderung netral.']],
  ['s', 'sector_score', 'Sector rotation', .15, 70, ['Rotasi berjalan mulus, banyak sektor ikut naik.', 'Kenaikan cuma ditopang sedikit sektor.', 'Partisipasi sektor cukup, tapi belum merata.']],
  ['v', 'rupiah_score', 'Volatility', .1, 70, ['Likuiditas memadai dan volatilitas terjaga.', 'Likuiditas mengering atau volatilitas melonjak.', 'Likuiditas dan volatilitas di batas wajar.']],
];
const DESK_PANEL = [['fm', 'flow_momentum_v2_score', 'Flow Momentum V2'], ['fe', 'flow_exhaustion_score', 'Flow Exhaustion'], ['rp', 'reversal_probability', 'Reversal Probability'], ['ms', 'market_stress_composite', 'Market Stress Composite'], ['mk', 'macro_stress', 'Macro Stress'], ['fi', 'flow_internal_stress', 'Flow dan Internal Stress']];
const DESK_NARASI = [['market_read', 'Market read'], ['so_what', 'So what'], ['what_to_do', 'What to do']];
const deskWarna = s => s == null ? 'mt' : s >= 50 ? 'up' : 'down';
const deskAngka = n => nf(n, Number.isInteger(n) ? 0 : 1);
const deskTag = x => tag(x.status === 'draft' ? 'Draft' : 'Terbit', x.status === 'draft' ? 'warn' : 'diam');
/* AI = briefnya dibuat ulang: yang lama dihapus, narasinya ditulis AI, dan statusnya langsung terbit */
const DESK_FILE = {
  ringkasan: { l: 'Ringkasan Saham', p: 'Market breadth dan sector rotation', tgl: 1, ai: 1, accept: '.xlsx,.xls,.csv', h: 'File Ringkasan Saham dari BEI, paling besar 50 MB', akibat: 'Harga saham, market breadth, dan sector rotation tanggal itu dihitung ulang dari file ini.' },
  flow: { l: 'Foreign Flow', p: 'Foreign net flow dan nilai transaksi', tgl: 1, ai: 1, accept: '.xlsx,.xls', h: 'File Data Foreign Flow, paling besar 50 MB', akibat: 'Foreign flow dan IHSG semua tanggal di dalam file ditimpa, lalu skor semua tanggal dihitung ulang.' },
  master: { l: 'Financial Data & Ratio', p: 'Bulanan, buat Signal Confluence', accept: '.xlsx,.xls,.csv', h: 'File Financial Data and Ratio dari BEI, paling besar 50 MB', akibat: 'Daftar emiten dan rasionya ditimpa isi file ini, dan semua riwayat Signal Confluence dihapus lalu dihitung ulang buat tanggal harga terakhir.' },
  ihsg: { l: 'IHSG historis', p: 'Cadangan kalau harga otomatis gagal', accept: '.csv', h: 'CSV dari Investing.com, paling besar 10 MB', akibat: 'Data IHSG di tanggal yang ada di file ditimpa, dan skor momentum serta volatility di tanggal itu dihitung ulang.' },
  pdf: { l: 'PDF statistik harian', p: 'IDX Daily Statistics', ai: 1, accept: '.pdf', h: 'PDF IDX Daily Statistics, paling besar 10 MB', akibat: 'IHSG dan return sektor di tanggal PDF ditimpa.' },
  makro: { l: 'Data makro Avenir', p: 'GDP, inflasi, M2, FX dan flow', accept: '.xlsx,.xls,.csv', h: 'File Data Makro Avenir, paling besar 20 MB. Tanggal di kolom A, mulai baris 4', akibat: '' },
};
/* Hari bursa terakhir yang datanya mestinya sudah ada. Sebelum 16.00 yang ditunggu masih hari kerja sebelumnya. Libur bursa nggak diketahui. */
function deskHari(d) { let i = d.kini >= 960 ? T : T - 1; while ([0, 6].includes(at(i).getUTCDay())) i--; return i; }
const deskMasuk = (d, k) => { const s = d.sumber[k]; return !s ? 'belum pernah' : ['ringkasan', 'flow'].includes(k) ? `data ${tgl(s.day)}` : s.ubah == null ? 'sudah ada' : tgl(s.ubah); };
const deskKurang = d => ['ringkasan', 'flow'].filter(k => !(d.sumber[k]?.day >= deskHari(d)));
KEL.deskbrief = {
  label: 'Desk Brief', ket: 'Unggah data tiap bursa tutup, cek skor regime, lalu rapikan narasinya.',
  judul(d) { const k = deskKurang(d), n = d.jumlah.semua - d.jumlah.terbit; return k.length ? `${k.map(x => DESK_FILE[x].l).join(' dan ')} ${tgl(deskHari(d))} belum masuk` : n ? `${nf(n)} brief belum terbit` : d.rows.length ? `Brief ${tgl(d.rows[0].day)} sudah terbit` : 'Belum ada brief'; },
  alat: () => B('Hitung skor', 'open:deskhitung:x') + csvBtn('l.deskbrief'),
  angka(d) {
    const x = d.rows[0], y = d.rows.slice(1).find(r => r.skor != null), n = d.jumlah.semua - d.jumlah.terbit, t = d.rows.find(r => r.terbit != null);
    return [['Skor regime', x?.skor == null ? '-' : `<span class="${deskWarna(x.skor)}">${x.skor}</span>`, x ? `${esc(x.label || 'tanpa skor')}, ${tgl(x.day)}` : 'belum ada brief'], ['Dari brief sebelumnya', x?.skor != null && y ? `<span class="${x.skor >= y.skor ? 'up' : 'down'}">${sg(x.skor - y.skor, nf)}</span>` : '-', y ? `${y.skor} di ${tgl(y.day)}` : 'belum ada pembanding'], ['Belum terbit', nf(n), n ? 'masih draft' : `dari ${nf(d.jumlah.semua)} brief`, ...(n ? ['kelist:deskbrief:draft'] : [])], ['Terakhir terbit', t ? tgl(t.terbit) : '-', t?.jam ? `jam ${esc(t.jam)}` : 'belum ada']];
  },
  isi(d) {
    const b = S.bag.deskbrief; if (/^\d+$/.test(b)) { S.bag.deskbrief = ''; setTimeout(() => ACT['desk.edit'](b), 0); }
    const kurang = deskKurang(d), baris_ = k => `<li>${row({ do: 'open:form:desk' + k, icon: 'import', hot: kurang.includes(k) ? 'hot' : '', title: DESK_FILE[k].l, sub: esc(DESK_FILE[k].p), end: `<small class="${kurang.includes(k) ? 'warn' : ''}">${deskMasuk(d, k)}</small>` })}</li>`, buka = S.buka.has('desktambah');
    return grid(sec('Wajib tiap bursa tutup', 'Harga IHSG dan volatilitas masuk otomatis. Pas bursa libur, lewati saja.', `<ul class="queue">${['ringkasan', 'flow'].map(baris_).join('')}</ul><button type="button" class="link" data-do="buka:desktambah" aria-expanded="${buka}">${buka ? 'Tutup data tambahan' : 'Data tambahan'}</button>${buka ? `<ul class="queue">${['master', 'ihsg', 'pdf', 'makro'].map(baris_).join('')}</ul>` : ''}`, '', 'w4 pendek'), polos(daftar('deskbrief'), 'w8'));
  },
};
L.deskbrief = {
  satuan: 'brief', jauh: { lagi: true }, hint: 'Cari judul atau regime', data: () => K('deskbrief').rows, cari: x => `${x.judul} ${x.label} ${tglx(x.day)}`,
  tab: { opsi: () => [['semua', 'Semua'], ['draft', 'Draft'], ['published', 'Terbit']], ...cbg(x => x.status) },
  kolom: [{ l: 'Tanggal', v: x => tglx(x.day), sub: x => esc(x.judul || 'Tanpa headline'), s: x => x.day }, { l: 'Regime', hp: '', pos: 'kanan', v: x => x.skor == null ? '-' : `<b class="${deskWarna(x.skor)}">${x.skor}</b><small>${esc(x.label)}</small>`, s: x => x.skor, c: x => x.skor == null ? '-' : `${x.skor} ${x.label}` }, ...DESK_SKOR.map(([k, , l]) => ({ l: { m: 'Mom.', b: 'Breadth', f: 'Foreign', s: 'Sector', v: 'Volat.' }[k], num: 1, drop: 1, v: x => x[k] == null ? '-' : `<span class="${deskWarna(x[k])}">${x[k]}</span>`, s: x => x[k] })), { l: 'Status', hp: '', pos: 'status', v: x => `${deskTag(x)}${x.terbit != null ? `<small>${tglJam(x.terbit, x.jam)}</small>` : ''}`, s: x => x.terbit ?? null, c: x => x.status === 'draft' ? 'draft' : `terbit ${x.terbit == null ? '' : thn(x.terbit)}` }],
  detail(x) {
    const n = K('deskbrief').isi?.[x.id], ada = x.skor != null, panel = DESK_PANEL.filter(([k]) => x[k] != null);
    if (!n) deskAmbil(x.id).catch(() => {}).then(() => { if (S.stack.at(-1)?.id === 'deskbrief:' + x.id) paintInsp(); });
    const rinci = ada && DESK_SKOR.map(([k, , l, w, atas, cat]) => { const v = x[k] ?? 0; return `<div>${bar(l, `${v} × ${Math.round(w * 100)}% = ${nf(v * w, 2)}`, v / 100, { full: 1 })}<p class="bantu">${cat[v >= atas ? 0 : v <= 30 ? 1 : 2]}</p></div>`; }).join('');
    return {
      title: tglx(x.day), lebar: true,
      body: `<div>${ada ? `<p class="big ${deskWarna(x.skor)}">${x.skor} dari 100</p><p>${esc(x.label)}</p>` : '<p class="big">Tanpa skor</p><p>Skor regime tanggal ini nggak ada.</p>'}</div>${facts([['Status', deskTag(x)], ['Terbit', x.terbit == null ? '-' : `${thn(x.terbit)}${x.jam ? `, ${esc(x.jam)}` : ''}`]])}
        <article class="naskah" aria-label="Isi brief"><h4>${esc(x.judul || 'Tanpa headline')}</h4>${!n ? '<div class="rangka" role="status" aria-label="Memuat narasi"><i class="g"></i><i class="g"></i><i class="g"></i></div>' : n.gagal ? `<p><b class="down">Narasinya gagal dimuat.</b> ${esc(n.gagal)}</p>${B('Coba lagi', 'desk.ulang:' + x.id)}` : DESK_NARASI.map(([k, l]) => `<div><p class="anak">${l}</p>${kosongHtml(n[k]) ? '<p class="src">Belum diisi.</p>' : `<div class="isi-html">${bersihHtml(n[k])}</div>`}</div>`).join('')}</article>
        ${ada ? `<div><h3>Dari mana skornya</h3><div class="bars desk-">${rinci}</div>${facts([['Jumlah', `<b>${nf(sum(DESK_SKOR, ([k, , , w]) => (x[k] ?? 0) * w), 2)}</b>`]])}</div>` : ''}${panel.length ? `<div><h3>Panel 4, diisi manual</h3>${facts(panel.map(([k, , l]) => [l, deskAngka(x[k])]))}</div>` : ''}
        ${keluar('/desk-brief-backup?preview_id=' + encodeURIComponent(x.id), 'Lihat tampilannya di situs', 'link')}`,
      foot: tombolHapus('deskbrief', x) + B('Edit', 'desk.edit:' + x.id, x.status === 'draft' ? '' : 'main') + (x.status === 'draft' ? B('Terbitkan', 'push:yakin:brief.terbit:' + x.id, 'main') : ''),
    };
  },
  kosong: ['Belum ada brief', 'Unggah Ringkasan Saham atau Foreign Flow, briefnya dibuat otomatis.'],
};
bisaHapus('deskbrief', 'brief', 'dihapus permanen, termasuk narasi dan skor regime hari itu. Nggak bisa dibatalkan.', ids => { const d = K('deskbrief'); for (const x of d.rows) if (ids.includes(x.id)) { d.jumlah.semua--; if (x.status === 'published') d.jumlah.terbit--; } buangBaris('deskbrief')(ids); });
/* Narasi diambil waktu briefnya dibuka. Brief lama yang belum ada di daftar ikut ditambahkan. */
function deskAmbil(id) {
  const d = K('deskbrief'), semua = d.isi ||= {}, jalan_ = d.minta ||= {}; if (semua[id] && !semua[id].gagal) return Promise.resolve(semua[id]);
  return jalan_[id] ||= API.menu('deskbrief', { id }).then(h => { if (!d.rows.some(x => x.id === h.row.id)) tambahBaris('deskbrief', [h.row]); return semua[id] = h.isi; }).catch(e => { semua[id] = { gagal: e.message }; throw e; }).finally(() => { delete jalan_[id]; });
}
ACT['desk.ulang'] = id => { delete K('deskbrief').isi[id]; paintInsp(); };
ACT['desk.edit'] = id => deskAmbil(id).then(() => openD('form', 'narasi:' + id, true)).catch(() => toast('Briefnya nggak bisa dibuka. Mungkin sudah dihapus atau diganti yang baru.'));
YAKIN['brief.terbit'] = r => { const x = cariBaris('deskbrief', r); return x && { judul: `Terbitkan brief ${tgl(x.day)}?`, isi: 'Briefnya langsung berstatus terbit dan bisa dibaca member, atas namamu.', tombol: 'Terbitkan', c: 'main', lakukan: () => change('brief.publish', { id: r }, `Brief ${tgl(x.day)} terbit`, 'Desk Brief', () => { ubahBaris('deskbrief', r, { status: 'published', terbit: T, jam: jamKini() }); K('deskbrief').jumlah.terbit++; }) }; };
F.narasi = {
  judul: x => `Edit brief ${tgl(x.day)}`, lebar: true,
  ambil: r => { const x = cariBaris('deskbrief', r), n = K('deskbrief')?.isi?.[r]; return x && n && !n.gagal ? { ...x, ...n, title: x.judul, ...Object.fromEntries([...DESK_SKOR, ...DESK_PANEL].map(([k, kolom]) => [kolom, x[k]])) } : null; },
  isi: x => [{ k: 'title', l: 'Headline', max: 255, p: 'Pasar konstruktif di tengah perbaikan global' }, { k: 'market_read', l: 'Market read', t: 'kaya', p: 'Penjelasan ringkas pasar hari itu' }, { k: 'so_what', l: 'So what', t: 'kaya', p: 'Kenapa skor regimenya di posisi ini' }, { k: 'what_to_do', l: 'What to do', t: 'kaya', p: 'Takeaway buat investor' },
    ...(x.skor == null ? [] : [{ t: 'judul', l: 'Skor regime, 0 sampai 100' }, ...DESK_SKOR.map(([, k, l, w]) => ({ k, l: `${l} (${Math.round(w * 100)}%)`, t: 'angka', s: 1, maks: 100, bulat: 1, d: 0 })), { t: 'judul', l: 'Panel 4, flow dan stress' }, ...DESK_PANEL.map(([, k, l]) => ({ k, l, t: 'angka', s: 1, maks: 100, p: 'Otomatis' }))])],
  pesan: x => x.skor == null ? 'Skor regime tanggal ini nggak ada, jadi yang bisa diubah cuma narasinya.' : 'Tiap kali disimpan, skor total dan labelnya dihitung ulang dari lima komponen, dan tulisan skor di So what ikut disesuaikan. Panel 4 yang kosong memakai hitungan sistem.',
  simpan: (v, x) => ({ nama: 'brief.update', data: { id: x.id, ...v }, pesan: `Brief ${tgl(x.day)} disimpan`, jenis: 'Desk Brief', fn: ref => { if (ref.row) { ubahBaris('deskbrief', x.id, ref.row); K('deskbrief').isi[x.id] = ref.isi; } } }),
};
/* ---------- Unggahan ---------- */
for (const [k, o] of Object.entries(DESK_FILE)) F['desk' + k] = {
  judul: () => `Unggah ${o.l}`, ambil: () => null, tombol: 'Periksa dulu', isi: [...(o.tgl ? [{ k: 'day', l: 'Tanggal data', t: 'date', w: 1, d: T }] : []), { k: 'file', l: 'File', t: 'file', w: 1, accept: o.accept, h: o.h }],
  simpan: v => { S.deskBaru = { ...v, jenis: k }; openD('yakin', 'desk.unggah:' + k, true); },
};
YAKIN['desk.unggah'] = k => {
  const v = S.deskBaru, o = DESK_FILE[k], d = K('deskbrief') || { rows: [], sumber: {}, batas: 1 }; if (!o || v?.jenis !== k) return;
  const lama_ = v.day != null && d.rows.find(x => x.day === v.day), hari = v.day != null && (v.day > T ? 'Tanggalnya belum lewat. ' : [0, 6].includes(at(v.day).getUTCDay()) ? 'Itu akhir pekan, biasanya nggak ada data bursa. ' : '');
  const makro = k === 'makro' ? `${d.sumber.makro?.n ? `${nf(d.sumber.makro.n)} angka makro` : 'Semua angka makro'} dari unggahan sebelumnya dihapus, lalu diganti isi file ini.` : '';
  return {
    judul: `Proses ${o.l}?`, isi: `${hari ? `<b class="warn">${hari}</b>` : ''}${makro || o.akibat}${o.ai ? ` Brief tanggal itu dibuat baru dan <b>langsung berstatus terbit</b>. Kalau sudah ada, yang lama dihapus termasuk narasi yang pernah diedit. ${d.narasiAi ? 'Narasinya ditulis AI, jadi memakai kuota OpenRouter.' : 'AI-nya mati, jadi narasinya memakai kalimat bawaan.'}` : ''} Nggak bisa dibatalkan.`,
    fakta: [['File', `${esc(v.file[0].name)}<br><span style="font-weight:400;color:var(--mute)">${ukuranFile(v.file[0].size)}</span>`], ...(v.day != null ? [['Tanggal data', tglx(v.day)], ['Brief tanggal itu', lama_ ? '<span class="warn">Ada, bakal diganti</span>' : v.day < (d.rows.at(-1)?.day ?? Infinity) && d.batas ? 'Belum dicek' : 'Belum ada']] : [])], tombol: 'Proses sekarang', c: lama_ || k === 'makro' ? 'bad' : 'main',
    lakukan: () => { toast(`${o.l} sedang diproses. Bisa sampai beberapa menit, biarkan halaman ini terbuka.`, null, null, true); change('brief.' + k, { file: v.file, tanggal: v.day == null ? undefined : iso(v.day) }, `${o.l}${v.day == null ? '' : ' ' + tgl(v.day)} selesai diproses`, 'Desk Brief', ref => { delete BERKAS[`form:desk${k}:file`]; delete DRAF['form:desk' + k]; S.deskBaru = null; S.deskHasil = { ...ref, jenis: k }; S.stack = [{ k: 'deskhasil', id: k }]; }); },
  };
};
/* Hasil hitungan setelah unggah, pengganti jendela ringkasan di halaman lama */
DET.deskhasil = k => {
  const h = S.deskHasil; if (h?.jenis !== k) return; const b = h.brief, i = h.ringkas?.ihsg, m = h.ringkas?.breadth, n = (v, d = 2) => Number.isFinite(+v) && v !== null && v !== '' ? nf(+v, d) : '-', p = v => Number.isFinite(+v) && v !== null ? sg(+v, z => pc(z, 2)) : '-';
  return {
    title: `${DESK_FILE[k].l} selesai diproses`, body: `${b ? `<p class="say">${b.id ? `Brief ${b.day == null ? '' : tgl(b.day)} sudah dibuat dan berstatus ${b.status === 'published' ? 'terbit' : 'draft'}. ${b.kosong ? '<b class="warn">Narasi AI-nya kosong, isi sendiri.</b>' : 'Cek dulu narasi yang ditulis AI.'}` : `<b class="down">Datanya masuk, tapi brief ${b.day == null ? '' : tgl(b.day)} nggak jadi dibuat.</b> Biasanya karena data IHSG tanggal itu belum lengkap. Lengkapi datanya, lalu unggah lagi.`}</p>` : `<p class="say">${esc(h.hasil || 'Datanya sudah masuk.')}</p>`}
      ${m ? `<div><h3>Market breadth</h3>${facts([['Saham naik', n(m.advancers, 0)], ['Saham turun', n(m.decliners, 0)], ['Skor mentah', n(m.market_breadth_score_raw, 1)], ['Skor akhir', `<b>${n(m.market_breadth_score, 0)}</b>`], ['Label', esc(m.market_breadth_label || '-')], ...(m.sector_rotation_score != null ? [['Sector rotation', `${n(m.sector_rotation_score, 0)}${m.sector_rotation_label ? `, ${esc(m.sector_rotation_label)}` : ''}`]] : [])])}</div>` : ''}
      ${i ? `<div><h3>Tren IHSG</h3>${facts([['Tanggal terakhir', esc(i.date || '-')], ['Penutupan', n(i.close)], ['MA20', n(i.ma20)], ['MA60', n(i.ma60)], ['Return 5 hari', p(i.ret_5d)], ['Return 20 hari', p(i.ret_20d)], ['Drawdown 20 hari', p(i.drawdown_20d)], ['Skor price trend', `<b>${n(i.score, 0)} dari 100</b>`]])}</div>` : ''}`,
    foot: B('Tutup', 'close') + (b?.id ? B('Cek briefnya', 'desk.lihat:' + b.id, 'main') : ''),
  };
};
/* Datanya sedang dibaca ulang setelah unggah, jadi ditunggu dulu */
ACT['desk.lihat'] = id => { const buka = n => K('deskbrief') ? deskAmbil(id).then(() => openD('k', 'deskbrief:' + id)).catch(e => toast(e.message)) : n < 100 && setTimeout(() => buka(n + 1), 100); buka(0); };
/* Hitung ulang skor satu tanggal, pengganti simulator di halaman lama. Cuma membaca, briefnya nggak berubah. */
DET.deskhitung = () => {
  const t = S.deskHitung, n = (v, d = 2) => v == null || !Number.isFinite(+v) ? '-' : nf(+v, d), p = v => v == null || !Number.isFinite(+v) ? '-' : pc(+v, 2);
  const BAHAN = [['price_trend', 'Momentum', .3, r => [['Penutupan IHSG', n(r.close)], ['MA20', n(r.ma20)], ['MA60', n(r.ma60)], ['Return 5 hari', p(r.ret_5d)], ['Return 20 hari', p(r.ret_20d)], ['Drawdown 20 hari', p(r.drawdown_20d)]]], ['breadth', 'Market breadth', .25, r => [['Saham naik', n(r.advancers, 0)], ['Saham turun', n(r.decliners, 0)]]], ['flow', 'Foreign flow', .2, r => [['Net asing 5 hari', rpm(r.foreign_net_5d)], ['Net institusi 5 hari', rpm(r.institutional_net_5d)]]], ['sector_rotation', 'Sector rotation', .15, () => []], ['volatility_stability', 'Volatility', .1, () => []]];
  return {
    title: 'Hitung skor regime', lebar: true, body: `<p class="say">Menghitung ulang skor satu tanggal dari data pasar yang tersimpan, buat memeriksa angkanya. Brief yang sudah ada nggak berubah.</p>
      <div><label class="label" for="d-hitung">Tanggal</label><input class="in" id="d-hitung" type="date" max="${iso(T)}" value="${t || iso(deskHari(K('deskbrief')))}"></div>
      ${t ? rinci('deskhitung' + t, () => API.menu('deskbrief', { simulasi: t }), h => `${['close', 'ma20', 'advancers', 'decliners'].every(k => !+h.raw_data?.[k]) ? `<ul class="checks"><li class="no">${ic('need')}<span>Data pasar tanggal ini belum ada, jadi skornya cuma nilai bawaan dan jangan dipakai</span></li></ul>` : ''}<div><p class="big ${deskWarna(h.final_score)}">${n(h.final_score, 0)} dari 100</p><p>${esc(String(h.regime || '-').replaceAll('_', ' '))}, ${thn(idx(h.date))}</p></div>
      ${BAHAN.map(([k, l, w, f]) => { const v = h.scores?.[k]; return `<div><h3>${l}</h3>${facts([['Skor', `<b>${n(v, 1)}</b> × ${Math.round(w * 100)}% = ${n((v ?? 0) * w)}`], ...f(h.raw_data || {})])}</div>`; }).join('')}`) : ''}`,
    foot: B('Tutup', 'close') + B('Hitung', 'desk.hitung', 'main'),
  };
};
ACT['desk.hitung'] = () => { const v = $('d-hitung').value; if (!v || v > iso(T)) return toast('Pilih tanggal yang sudah lewat atau hari ini'); delete S.naskah['deskhitung' + v]; S.deskHitung = v; $('insp').dataset.jaga = '1'; paintInsp(); };
