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
