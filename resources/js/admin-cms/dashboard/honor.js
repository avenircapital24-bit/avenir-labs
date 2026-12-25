/* ------------------------------------------------------------------ *
 * HONOR MITRA MENURUT PEDOMAN
 * Angka resminya selalu dari server (app/Services/Honor). Hitungan di sini cuma pratinjau selagi editor mengisi nilai.
 * D.nilai[id] = satu tulisan mitra (r12 atau a7), D.aturan[no] = tarif, ambang, dan skor peringkat yang berlaku buat tulisan itu.
 * ------------------------------------------------------------------ */
const PEDOMAN = !!CMS.pedoman, UNSUR = [['akurasi', 'Akurasi data dan sumber', 30], ['analisis', 'Kedalaman analisis', 30], ['originalitas', 'Orisinalitas temuan', 25], ['penyajian', 'Struktur dan penyajian', 15]];
const GERBANG = [['data', 'Datanya asli, nggak ada yang direkayasa'], ['orisinal', 'Tulisannya orisinal, bukan plagiarisme'], ['sumber', 'Sumbernya ada dan bisa dibuka'], ['material', 'Nggak ada kesalahan material yang belum dibetulkan'], ['konflik', 'Konflik kepentingan sudah diungkapkan'], ['mandiri', 'Karya utuh, bukan pecahan atau duplikat tulisan lain']];
const TAHAP = { belum: ['Belum dinilai', ''], dinilai: ['Sedang dinilai', 'warn'], revisi: ['Revisi diminta', 'warn'], ditolak: ['Ditolak', 'down'], tayang: ['Belum tayang', 'warn'], hitung: ['Menghitung pembaca', 'warn'], saldo: ['Masuk saldo', 'up'], siap: ['Siap ditransfer', 'warn'], dibayar: ['Sudah dibayar', 'up'] };
const PITA_NILAI = [[90, 'Institutional Grade', 'koreksi kosmetik saja'], [80, 'Advanced', 'perbaikan minor'], [70, 'Standard', 'kedalaman atau validasi belum merata'], [60, 'Basic', 'wajib perbaikan final'], [0, 'Perlu revisi', 'ada kekurangan material']];
const kataJenis = j => j === 'r' ? 'riset' : 'artikel', satuanHonor = j => j === 'r' ? 'laporan' : 'artikel';
const nilaiTulis = id => PEDOMAN ? D.nilai?.[id] : undefined, aturanNo = no => D.aturan?.[no], daftarNilai = () => Object.values(D.nilai || {});
const namaAturan = a => a.pembaca ? 'mutu dan pembaca' : 'mutu saja';
const bulanBatch = p => `${BLNP[+p.slice(5) - 1]} ${p.slice(0, 4)}`;
/* Belum pernah tayang dan sedang menunggu keputusan editor. Tulisan yang sudah tayang sebelum sistem nilai ada tidak ikut. */
const menungguNilai = n => n.tanpaNilai && n.aturan || ['belum', 'dinilai', 'revisi'].includes(n.tahap) && !['published', 'hilang', 'rejected'].includes(n.st) && n.aturan;
const hitungMutu = s => s.some(v => v === '' || v == null || !Number.isInteger(+v) || +v < 0 || +v > 100) ? null : Math.floor((UNSUR.reduce((t, u, i) => t + +s[i] * u[2], 0) + 50) / 100);
const honorMutu = (a, q, khusus) => khusus && a.khusus ? a.khusus : (a.tarif.find(p => q >= p.min) || a.tarif.at(-1)).honor;
const pakaiPembaca = (a, khusus) => a.pembaca > 0 && !khusus;

/* Isian formulir: yang sedang diketik, lalu draf yang ditahan, lalu yang sudah tersimpan */
function isianNilai(id) {
  const n = nilaiTulis(id), key = 'qc:' + id, hidup = $('insp').dataset.key === key, draf = DRAF[key] || {};
  const baca = (k, asal) => { const e = hidup && $('qc-' + k); return e ? e.type === 'checkbox' ? e.checked : e.value.trim() : draf['qc-' + k] ?? asal; };
  return { n, skor: UNSUR.map(u => String(baca(u[0], n[u[0]] ?? '') ?? '')), gate: Object.fromEntries(GERBANG.map(([k]) => [k, !!baca('g-' + k, n.gate?.[k])])), kekuatan: baca('kekuatan', n.kekuatan || ''), perbaikan: baca('perbaikan', n.perbaikan || ''), catatan: baca('catatan', n.catatan || ''), final: !!baca('final', n.final), alasan: baca('alasan', '') };
}
const skorBerubah = v => v.n.kualitas != null && UNSUR.some((u, i) => String(v.n[u[0]] ?? '') !== v.skor[i]);
function hasilNilai(id) {
  const v = isianNilai(id), a = aturanNo(v.n.aturan), q = hitungMutu(v.skor), aman = GERBANG.filter(([k]) => v.gate[k]).length;
  if (q == null) return `<p class="big">-</p><p>Isi keempat nilainya, 0 sampai 100.</p>`;
  const p = PITA_NILAI.find(x => q >= x[0]), m = honorMutu(a, q, v.n.khusus), gagal = v.n.j === 'r' && q < 60, b = pakaiPembaca(a, v.n.khusus);
  return `<p class="big">${q} <small>${p[1]}, ${p[2]}</small></p><p>${gagal ? '<span class="down">Riset di bawah 60 belum bisa diterima, jadi belum ada honornya.</span>' : `Honor ${v.n.khusus ? 'brief khusus, tetap' : 'mutu'} <b>${rpx(m)}</b>${b ? `. Setelah ${a.hari} hari ditambah honor pembaca, totalnya ${rpx(Math.max(a.minimal, m))} sampai ${rpx(Math.max(a.minimal, m + a.pembaca))}` : ''}.`}</p>${aman < GERBANG.length ? `<p><span class="warn">${GERBANG.length - aman} syarat dasar belum dicentang, jadi belum bisa disetujui.</span></p>` : ''}`;
}
document.addEventListener('input', e => { if (!e.target.id?.startsWith('qc-')) return; const id = S.stack.at(-1)?.id, h = $('qc-hasil'); if (!h || !nilaiTulis(id)) return; h.innerHTML = hasilNilai(id); const w = $('qc-w-alasan'); if (w) w.hidden = !skorBerubah(isianNilai(id)); const f = $('qc-w-final'); if (f) { const q = hitungMutu(isianNilai(id).skor); f.hidden = !(q >= 60 && q < 70); } });

/* Rincian yang sudah disetujui */
const barisPembaca = n => { const k = n.kira || n, a = aturanNo(n.aturan); return !a || !pakaiPembaca(a, n.khusus) || n.tahap === 'ditolak' ? [] : n.pembaca == null && !n.kira ? [['Skor pembaca', 'dihitung setelah tayang']] : [['Pembaca', `${nf(k.pembaca)}${k.link ? `, ${nf(k.link)} dari link mitra` : ''}`], ['Peringkat', k.pembaca ? `${nf(k.peringkat)} dari ${nf(k.peserta)} ${kataJenis(n.j)} mitra` : 'belum ada pembaca'], [n.kira ? 'Skor pembaca sementara' : 'Skor pembaca', `<b>${k.skor}</b> dari 100`]]; };
const rincianNilai = n => facts([['Tahap', tag(...TAHAP[n.tahap])], ['Nilai mutu', n.kualitas ?? '-'], ...barisPembaca(n), ...(n.mutu == null ? [] : [['Honor mutu', rpx(n.mutu)]]), ...(n.hPembaca ? [['Honor pembaca', rpx(n.hPembaca)]] : []), ...(n.honor != null ? [['Honor', `<b>${rpx(n.honor)}</b>`]] : n.kira ? [['Honor sementara', rpx(n.kira.honor)]] : []), ...(n.setuju == null ? [] : [['Disetujui', thn(n.setuju)]]), ...(n.tayang == null ? [] : [['Tayang', thn(n.tayang)]]), ...(n.selesai == null ? [] : [[n.honor == null ? 'Dikunci' : 'Terkunci', thn(n.selesai)]]), ...(n.versi ? [['Versi yang dinilai', `<span class="n">${esc(n.versi)}</span>`]] : []), ...(n.periode ? [['Batch', bulanBatch(n.periode)]] : []), ...(n.transfer == null ? [] : [['Ditransfer', thn(n.transfer)]])]);
const kotakArea = (k, l, v, h, r = 3) => `<div><label class="label" for="qc-${k}">${l}</label><textarea class="in" id="qc-${k}" rows="${r}" maxlength="3000"${h ? ` aria-describedby="qc-${k}-h"` : ''}>${esc(v)}</textarea>${h ? `<p class="bantu" id="qc-${k}-h">${h}</p>` : ''}</div>`;

DET.qc = id => {
  const n = nilaiTulis(id); if (!n) return; const a = aturanNo(n.aturan), q = naskah(id), kepala = `<div><p class="jdl">${esc(n.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(n.nama)}, ${kataJenis(n.j)}, masuk ${n.masuk == null ? '-' : thn(n.masuk)}</p></div>`;
  const baca = (q ? B('Baca naskahnya', 'push:art:' + id) : '') + (n.st === 'hilang' ? '' : keForm(n.j, 'Buka di editor', 'btn', id)), title = `Nilai ${kataJenis(n.j)}`;
  if (!a) return { title, body: `${kepala}<p class="say">Artikel ini masuk sebelum aturan honor artikel berlaku, jadi belum bisa dinilai dan belum ada honornya.</p>`, foot: baca };
  if (n.tahap === 'ditolak') return { title, body: `${kepala}<p class="say"><b class="down">Ditolak.</b> Tulisan ini nggak dibayar.</p>${rincianNilai(n)}`, foot: baca + (ADMIN ? B('Buka lagi', 'push:form:honorbuka:' + id) : '') };
  if (!['belum', 'dinilai', 'revisi'].includes(n.tahap)) return { title, body: `${kepala}${n.tanda?.length ? `<p class="say"><b class="warn">Cek pembacanya.</b> ${n.tanda.map(esc).join('. ')}. Honornya tetap dihitung sampai kamu mengoreksinya.</p>` : ''}${rincianNilai(n)}${n.tahap === 'tayang' ? '<p class="say">Nilainya sudah dikunci. Honornya mulai jalan setelah tulisannya tayang.</p>' : ''}<div><h3>Catatan editor</h3>${facts([['Kekuatan', esc(n.kekuatan)], ['Perbaikan', esc(n.perbaikan)], ...(n.catatan ? [['Catatan dalam', esc(n.catatan)]] : [])])}</div>`, foot: (n.url ? keluar(n.url, 'Lihat di situs') : '') + (n.tahap === 'tayang' && q ? B('Terbitkan', 'push:art:' + id, 'main') : '') + (ADMIN && !n.batch ? B('Koreksi', 'push:form:honorkoreksi:' + id) : '') };
  const v = isianNilai(id), q0 = hitungMutu(v.skor), lamaTayang = n.st === 'published';
  return { title, lebar: true, body: `${kepala}
    ${n.tanpaNilai ? '<p class="say"><b class="warn">Terbit tanpa nilai.</b> Tulisan ini tayang sebelum nilainya disetujui. Honornya baru dihitung setelah kamu menilai dan menyetujuinya.</p>' : lamaTayang ? '<p class="say"><b class="warn">Sudah tayang sebelum sistem nilai ini ada.</b> Kalau disetujui, honornya ikut dihitung dan dibayar. Pastikan memang sudah diputuskan ikut.</p>' : ''}
    ${facts([...(n.target == null ? [] : [['Target keputusan', `<span class="${n.target < T ? 'warn' : ''}">${thn(n.target)}</span>`]]), ['Putaran revisi', `${n.putaran || 0} dari 2`], ['Aturan honor', n.khusus ? `Brief khusus ${rpx(a.khusus)}` : `${namaAturan(a)}, sejak ${thn(a.mulai)}`], ...(n.khusus ? [['Kesepakatan', esc(n.ketKhusus)]] : [])])}
    <div id="qc-ai">${kotakAgen(id)}</div>
    <div class="qc-skor">${UNSUR.map(([k, l, b], i) => `<label for="qc-${k}"><span>${l}<small>bobot ${b}%</small></span><input class="in n" id="qc-${k}" type="text" inputmode="numeric" maxlength="3" autocomplete="off" value="${esc(n[k] ?? '')}" placeholder="0-100"></label>`).join('')}</div>
    <div class="qc-hasil" id="qc-hasil" aria-live="polite">${hasilNilai(id)}</div>
    <div id="qc-w-alasan" ${skorBerubah(v) ? '' : 'hidden'}><label class="label" for="qc-alasan">Alasan skornya diubah<span class="wajib"> wajib</span></label><input class="in" id="qc-alasan" maxlength="1000" autocomplete="off"></div>
    <div><h3>Syarat dasar</h3><p class="bantu">Kalau ada satu yang nggak aman, tulisannya nggak dibayar berapa pun nilainya.</p><div class="qc-cek">${GERBANG.map(([k, l]) => `<label><input type="checkbox" class="cek" id="qc-g-${k}" ${n.gate?.[k] ? 'checked' : ''}><span>${l}</span></label>`).join('')}</div></div>
    ${n.j === 'r' ? `<div class="qc-cek" id="qc-w-final" ${q0 >= 60 && q0 < 70 ? '' : 'hidden'}><label><input type="checkbox" class="cek" id="qc-final" ${n.final ? 'checked' : ''}><span>Perbaikan finalnya sudah masuk (wajib buat nilai 60 sampai 69)</span></label></div>` : ''}
    ${kotakArea('kekuatan', 'Yang sudah kuat', n.kekuatan || '', 'Minimal satu. Dibaca penulisnya.')}${kotakArea('perbaikan', 'Yang perlu diperbaiki', n.perbaikan || '', 'Minimal satu. Dibaca penulisnya, dan ikut di email kalau revisi diminta.')}${kotakArea('catatan', 'Catatan dalam', n.catatan || '', 'Cuma dibaca tim.', 2)}
    ${n.j === 'r' ? `<div class="qc-lain">${n.khusus ? `<button type="button" class="link" data-do="push:form:honorkhusus:${id}">Lepas tarif brief khusus</button>` : n.kualitas == null && a.khusus ? `<button type="button" class="link" data-do="push:form:honorkhusus:${id}">Ini brief khusus ${rpx(a.khusus)}</button>` : ''}${n.aturanAsli !== n.aturan ? `<button type="button" class="link" data-do="push:form:honorpenugasan:${id}">Pakai aturan yang berlaku waktu naskahnya masuk</button>` : Object.values(D.aturan).some(x => x.j === n.j && x.mulai != null && x.id < a.id && x.mulai <= a.mulai) ? `<button type="button" class="link" data-do="push:form:honorpenugasan:${id}">Penugasannya sebelum tanggal mulai aturan ini</button>` : ''}</div>` : ''}`,
  foot: baca + B('Simpan', 'qcsimpan:' + id) + (n.st === 'pending_approval' || q?.status === 'pending' ? (n.putaran < 2 ? B('Minta revisi', 'qcrevisi:' + id) : '') : '') + B('Tolak', 'push:form:honortolak:' + id, 'bad') + B('Setujui nilai', 'qcsetuju:' + id, 'main') };
};
/* Usulan AI. Cuma mengisi kolom yang masih kosong, nggak pernah mencentang syarat dasar, menyimpan, atau menyetujui. */
const agenSibuk = new Set();
function kotakAgen(id) {
  const g = D.agen, n = nilaiTulis(id); if (!g || !n) return '';
  const u = g.usulan?.[id], sibuk = agenSibuk.has(id), minta_ = g.siap && g.sisa > 0;
  const tombol = `<div class="qc-lain"><button type="button" class="btn" data-do="qcagen:${id}" ${sibuk || !minta_ ? 'disabled' : ''}>${sibuk ? 'AI sedang membaca naskah...' : u ? 'Baca lagi kalau naskahnya berubah' : 'Minta usulan AI'}</button></div>`;
  const jatah = `<p class="bantu">${!g.siap ? 'Layanan AI-nya belum disambungkan di server.' : g.sisa ? `AI cuma mengusulkan, kamu yang memutuskan. Sisa ${g.sisa} dari ${g.batas} usulan bulan ini.` : `Jatah ${g.batas} usulan bulan ini sudah habis.`}</p>`;
  if (!u) return `<div class="qc-ai"><h3>Usulan AI</h3>${jatah}${tombol}</div>`;
  const beda = (k, v) => n[k] != null && v != null && n[k] !== v ? `, kamu ${n[k]}` : '';
  return `<div class="qc-ai"><h3>Usulan AI</h3>
    ${u.perintah.length ? `<p class="say"><b class="down">Ada kalimat yang mencoba mengatur penilaian.</b> Skornya jangan dipakai sebelum kamu baca sendiri: ${u.perintah.map(k => `“${esc(k)}”`).join(' ')}</p>` : ''}
    ${u.yakin === 'rendah' ? `<p class="say"><b class="warn">AI nggak yakin.</b> ${esc(u.ragu) || 'Baca naskahnya sendiri sebelum memakai skornya.'}</p>` : ''}
    <ul class="qc-usul">${UNSUR.map(([k, l]) => { const x = u.skor[k]; return `<li><b>${l}: ${x.skor ?? 'nggak ada skor'}${beda(k, x.skor)}</b><p>${esc(x.alasan)}</p>${x.kutipan.length ? x.kutipan.map(q => `<q>${esc(q)}</q>`).join('') : '<p class="warn">Kutipannya nggak ketemu di naskah, jadi skornya nggak dipakai.</p>'}</li>`; }).join('')}</ul>
    ${u.syarat.length ? `<div><b class="warn">Perlu kamu cek sebelum mencentang syarat dasar</b><ul class="qc-usul">${u.syarat.map(x => `<li><b>${esc(GERBANG.find(([k]) => k === x.kode)?.[1] || x.kode)}</b><p>${esc(x.catatan)}</p>${x.kutipan ? `<q>${esc(x.kutipan)}</q>` : ''}</li>`).join('')}</ul></div>` : ''}
    ${u.cek.length ? `<div><b>Cocokkan ke sumbernya</b><ul class="qc-usul">${u.cek.map(x => `<li><p>${esc(x)}</p></li>`).join('')}</ul></div>` : ''}
    <p class="bantu">AI nggak membuka internet dan nggak melihat gambar atau grafik. ${esc(u.model)}, ${esc(u.kapan.slice(0, 16))}.</p>
    <div class="qc-lain"><button type="button" class="link" data-do="qcpakai:${id}">Isi kolom yang masih kosong dengan usulan ini</button></div>${jatah}${tombol}</div>`;
}
function pakaiAgen(id) {
  const u = D.agen?.usulan?.[id]; if (!u || $('insp').dataset.key !== 'qc:' + id) return 0; let n = 0;
  const isi = (k, v) => { const e = $('qc-' + k); if (e && !e.value.trim() && v != null && v !== '') { e.value = v; e.dispatchEvent(new Event('input', { bubbles: true })); n++; } };
  UNSUR.forEach(([k]) => isi(k, u.skor[k].skor)); isi('kekuatan', u.kekuatan); isi('perbaikan', u.perbaikan); return n;
}
const kirimanNilai = id => { const v = isianNilai(id); return { v, data: { id, rev: v.n.rev, ...Object.fromEntries(UNSUR.map((u, i) => [u[0], v.skor[i] === '' ? null : v.skor[i]])), gate: v.gate, kekuatan: v.kekuatan, perbaikan: v.perbaikan, catatan: v.catatan, perbaikan_final: v.final, alasan: v.alasan } }; };
/* Isian diperiksa di sini dulu supaya yang kurang langsung dituju. Server memeriksanya lagi. */
function cekNilai(id, lengkap) {
  const { v, data } = kirimanNilai(id), i = v.skor.findIndex(s => s === '' ? lengkap : !/^\d{1,3}$/.test(s) || +s > 100), tuju = (k, p) => { toast(p); $('qc-' + k)?.focus(); return null; };
  if (i >= 0) return tuju(UNSUR[i][0], `${UNSUR[i][1]} harus angka 0 sampai 100`);
  if (skorBerubah(v) && !v.alasan) return tuju('alasan', 'Tulis alasan skornya diubah');
  if (lengkap && !v.kekuatan) return tuju('kekuatan', 'Tulis minimal satu kekuatan');
  if (lengkap && !v.perbaikan) return tuju('perbaikan', 'Tulis minimal satu perbaikan');
  return data;
}
const lupaDraf = id => () => { delete DRAF['qc:' + id]; };
YAKIN['nilai.setuju'] = id => { const n = nilaiTulis(id); if (!n) return; const v = isianNilai(id), q = hitungMutu(v.skor), a = aturanNo(n.aturan); if (q == null) return; return { judul: 'Setujui nilainya?', isi: `Nilai, honor mutu, dan versi naskah <b>${esc(n.judul)}</b> dikunci. Setelah ini cuma admin yang bisa mengoreksi, dengan alasan yang tercatat.`, fakta: [['Nilai mutu', q], [n.khusus ? 'Honor brief khusus' : 'Honor mutu', rpx(honorMutu(a, q, n.khusus))], ...(pakaiPembaca(a, n.khusus) ? [['Honor pembaca', `dihitung ${a.hari} hari setelah tayang`]] : [])], c: 'main', tombol: 'Setujui dan kunci', lakukan: () => change('nilai.setuju', kirimanNilai(id).data, `Nilai “${n.judul}” disetujui, ${q}`, 'Honor', lupaDraf(id)) }; };
YAKIN['nilai.revisi'] = id => { const n = nilaiTulis(id); return n && { judul: `Minta revisi putaran ${n.putaran + 1}?`, isi: `<b>${esc(n.nama)}</b> dikirimi email berisi yang sudah kuat dan yang perlu diperbaiki. Revisi paling banyak 2 putaran.`, c: 'main', tombol: 'Minta revisi', lakukan: () => change('nilai.revisi', kirimanNilai(id).data, `Revisi “${n.judul}” diminta`, 'Honor', lupaDraf(id)) }; };
Object.assign(ACT, {
  qcpakai(id) { toast(pakaiAgen(id) ? 'Diisi dari usulan AI. Periksa dulu sebelum disimpan.' : 'Nggak ada kolom kosong yang bisa diisi'); },
  async qcagen(id) {
    if (agenSibuk.has(id)) return; const gambar = () => { if ($('insp').dataset.key === 'qc:' + id && $('qc-ai')) $('qc-ai').innerHTML = kotakAgen(id); };
    agenSibuk.add(id); gambar();
    try {
      const { usulan, sisa } = await minta(`${RUTE.data.replace(/data$/, '')}honor/agen/${id}`, { method: 'POST', headers: { 'X-CSRF-TOKEN': CMS.csrf } });
      if (Array.isArray(D.agen.usulan)) D.agen.usulan = {}; D.agen.usulan[id] = usulan; D.agen.sisa = sisa; agenSibuk.delete(id); gambar();
      /* Yang mencurigakan atau meragukan nggak diisikan sendiri, supaya editor membacanya dulu */
      toast(usulan.perintah.length || usulan.yakin === 'rendah' ? 'Usulannya ada, tapi baca dulu peringatannya' : pakaiAgen(id) ? 'Diisi dari usulan AI. Periksa dulu sebelum disimpan.' : 'Usulan AI sudah ada');
    } catch (e) { agenSibuk.delete(id); gambar(); toast(e.message); }
  },
  qcsimpan(id) { const d = cekNilai(id); if (d) change('nilai.simpan', d, `Nilai “${nilaiTulis(id).judul}” disimpan`, 'Honor', lupaDraf(id)); },
  qcrevisi(id) { if (cekNilai(id, true)) openD('yakin', 'nilai.revisi:' + id, true); },
  qcsetuju(id) {
    if (!cekNilai(id, true)) return; const v = isianNilai(id), q = hitungMutu(v.skor), g = GERBANG.find(([k]) => !v.gate[k]);
    if (g) { toast(`Belum dicentang: ${g[1]}`); $('qc-g-' + g[0])?.focus(); return; }
    if (v.n.j === 'r' && q < 60) return toast('Riset di bawah 60 belum bisa diterima. Minta revisi atau tolak.');
    if (v.n.j === 'r' && q < 70 && !v.final) { toast('Centang dulu perbaikan finalnya'); $('qc-final')?.focus(); return; }
    openD('yakin', 'nilai.setuju:' + id, true);
  },
  honortutup() { change('honor.tutup', {}, 'Bulan yang sudah selesai ditutup', 'Honor', () => {}); },
});

/* Dipakai panel tulisan (panel.js): baris nilai di badan panel, dan tombol yang menggantikan Setujui selama nilainya belum disetujui */
const honorBaris = q => { const n = nilaiTulis(q.id); if (!n || !n.aturan) return ''; const siap = !['belum', 'dinilai', 'revisi', 'ditolak'].includes(n.tahap); return `<div><h3>Nilai mitra</h3><ul class="checks"><li class="${siap ? '' : 'no'}">${ic(siap ? 'check' : 'need')}<span>${siap ? `Nilai ${n.kualitas} sudah disetujui` : `${TAHAP[n.tahap][0]}. Tulisan mitra baru bisa terbit setelah nilainya disetujui`}</span></li></ul></div>`; };
const honorTombol = q => { const n = nilaiTulis(q.id); return n && n.aturan && ['belum', 'dinilai', 'revisi'].includes(n.tahap) ? B(n.kualitas == null ? 'Nilai tulisan' : 'Lanjutkan nilai', 'push:qc:' + q.id, 'main') : ''; };
/* Yang perlu diurus di Ringkasan */
function tugasHonor() {
  const l = [], siap = {};
  if (!PEDOMAN) return l;
  for (const n of daftarNilai()) {
    if (n.tahap === 'siap') { const k = `${n.kunci}|${n.j}|${n.periode}`; siap[k] ||= { n, t: 0 }; siap[k].t += n.honor; }
    if (n.tanpaNilai) l.push({ id: 'qc:' + n.id, a: 'Nilai', kind: 'konten', icon: 'need', hot: 'hot', title: `“${n.judul}” terbit tanpa nilai`, sub: `${esc(n.nama)}, ${kataJenis(n.j)}`, end: '', w: 60 });
    if (n.tanda?.length && ['saldo', 'hitung'].includes(n.tahap) && ADMIN) l.push({ id: 'qc:' + n.id, a: 'Cek', kind: 'konten', icon: 'need', hot: 'hot', title: `Pembaca “${n.judul}” perlu dicek`, sub: esc(n.tanda[0]), end: '', w: 58 });
  }
  if (ADMIN) for (const { n, t } of Object.values(siap)) l.push({ id: 'batch:' + n.batch, a: 'Transfer', go: '#kelola-honor-batch', kind: 'konten', icon: 'cash', hot: 'hot', title: `Transfer honor ${n.nama}`, sub: `${n.j === 'r' ? 'Riset' : 'Artikel'}, ${bulanBatch(n.periode)}`, end: rpx(t), w: 86 });
  return l;
}

DET.batch = no => { const l = daftarNilai().filter(n => String(n.batch) === no), n = l[0]; return n && { title: `Honor ${bulanBatch(n.periode)}`, body: `<div><p class="big">${rpx(sum(l, x => x.honor))}</p><p>${esc(n.nama)}, ${l.length} ${satuanHonor(n.j)}</p></div>`, foot: '<a class="btn main" href="#kelola-honor-batch">Buka pencairan</a>' }; };

/* ---------- Halaman Honor Mitra ---------- */
const petak = (n, ambang) => `<span class="petak" role="img" aria-label="${n} dari ${ambang}">${Array.from({ length: ambang }, (_, i) => `<i class="${i < n ? 'on' : ''}"></i>`).join('')}</span>`;
const saldoSel = (s, j) => `${petak(Math.min(s.n, s.ambang), s.ambang)}<small>${s.n} dari ${s.ambang} ${satuanHonor(j)}</small>`;
const honorK = () => K('honor');
L.honormitra = {
  menu: 'honor', satuan: 'mitra', hint: 'Cari nama mitra', data: () => honorK().mitra, cari: x => x.nama,
  kolom: [{ l: 'Mitra', v: x => x.nama, sub: x => x.aktif ? 'aktif' : 'aksesnya sudah dicabut', s: x => x.nama }, { l: 'Riset', v: x => saldoSel(x.r, 'r'), s: x => x.r.n, c: x => `${x.r.n} dari ${x.r.ambang}` }, { l: 'Saldo riset', num: 1, v: x => rpx(x.r.saldo), s: x => x.r.saldo }, { l: 'Artikel', v: x => saldoSel(x.a, 'a'), s: x => x.a.n, c: x => `${x.a.n} dari ${x.a.ambang}` }, { l: 'Saldo artikel', num: 1, v: x => rpx(x.a.saldo), s: x => x.a.saldo }, { l: 'Siap ditransfer', num: 1, v: x => rpx(x.r.siap + x.a.siap), s: x => x.r.siap + x.a.siap }, { l: 'Sudah dibayar', num: 1, drop: 1, v: x => rpx(x.r.dibayar + x.a.dibayar), s: x => x.r.dibayar + x.a.dibayar }],
  detail: x => { const l = daftarNilai().filter(n => n.kunci === x.id && n.tahap !== 'belum'); return { title: 'Honor mitra', body: `<div><p class="big">${rpx(x.r.saldo + x.a.saldo + x.r.siap + x.a.siap)}</p><p>saldo ${esc(x.nama)} yang belum dibayar</p></div>${['r', 'a'].map(j => { const s = x[j]; return `<div><h3>${j === 'r' ? 'Riset' : 'Artikel'}</h3>${petak(Math.min(s.n, s.ambang), s.ambang)}<p class="say">${s.kurang ? `${s.n} dari ${s.ambang} ${satuanHonor(j)}, kurang ${s.kurang} lagi. Saldonya pindah ke bulan berikutnya sampai cukup.` : `Sudah cukup ${s.ambang}, jadi masuk batch waktu bulannya selesai.`}</p>${facts([['Saldo', rpx(s.saldo)], ...(s.siap ? [['Siap ditransfer', rpx(s.siap)]] : []), ['Belum terkunci', `${s.nunggu} ${satuanHonor(j)}`], ['Sudah dibayar', `${rpx(s.dibayar)}, ${s.nDibayar} ${satuanHonor(j)}`]])}</div>`; }).join('')}${l.length ? `<div><h3>Tulisannya</h3><ul class="queue">${l.map(n => `<li>${row({ do: 'push:qc:' + n.id, title: n.judul, sub: `${TAHAP[n.tahap][0]}${n.kualitas == null ? '' : `, nilai ${n.kualitas}`}`, end: n.honor == null ? '' : rpx(n.honor) })}</li>`).join('')}</ul></div>` : ''}`, foot: B('Tutup', 'close') }; },
  kosong: ['Belum ada mitra', 'Mitra muncul di sini setelah punya tulisan.'],
};
const KELOMPOK_NILAI = [['perlu', 'Perlu dinilai', n => menungguNilai(n)], ['jalan', 'Menunggu tayang atau pembaca', n => ['tayang', 'hitung'].includes(n.tahap)], ['saldo', 'Masuk saldo', n => n.tahap === 'saldo'], ['cair', 'Sudah masuk batch', n => ['siap', 'dibayar'].includes(n.tahap)], ['ditolak', 'Ditolak atau dikembalikan', n => n.tahap === 'ditolak' || n.st === 'rejected' && ['belum', 'dinilai', 'revisi'].includes(n.tahap)], ['lama', 'Lama, belum dinilai', n => ['belum', 'dinilai', 'revisi'].includes(n.tahap) && !menungguNilai(n) && n.st !== 'rejected'], ['semua', 'Semua', () => true]];
const skorBaca = n => n.kira || n;
L.honornilai = {
  menu: 'honor', satuan: 'tulisan', hint: 'Cari judul atau mitra', data: daftarNilai, cari: n => `${n.judul} ${n.nama}`, buka: n => 'open:qc:' + n.id,
  tab: { l: 'Tahap', awal: () => 'perlu', opsi: () => KELOMPOK_NILAI.map(k => k.slice(0, 2)), cocok: (n, v) => KELOMPOK_NILAI.find(k => k[0] === v)[2](n) },
  saring: [{ k: 'j', l: 'Riset dan artikel', o: () => [['r', 'Riset'], ['a', 'Artikel']], cocok: (n, v) => n.j === v }],
  kolom: [{ l: 'Tulisan', v: n => n.judul, sub: n => `${esc(n.nama)}, ${kataJenis(n.j)}`, s: n => n.judul }, { l: 'Tahap', hp: '', v: n => n.tanpaNilai ? tag('Terbit tanpa nilai', 'down') : tag(...TAHAP[n.tahap]), s: n => n.tahap }, { l: 'Mutu', num: 1, v: n => n.kualitas ?? '-', s: n => n.kualitas }, { l: 'Pembaca', num: 1, v: n => skorBaca(n).pembaca == null ? '-' : nf(skorBaca(n).pembaca), s: n => skorBaca(n).pembaca }, { l: 'Peringkat', num: 1, drop: 1, v: n => skorBaca(n).pembaca ? `${skorBaca(n).peringkat} dari ${skorBaca(n).peserta}` : '-', s: n => skorBaca(n).peringkat }, { l: 'Skor pembaca', num: 1, v: n => skorBaca(n).skor ?? '-', s: n => skorBaca(n).skor }, { l: 'Honor', num: 1, v: n => n.honor == null ? '-' : rpx(n.honor), s: n => n.honor }, { l: 'Masuk', drop: 1, v: n => n.masuk == null ? '-' : thn(n.masuk), s: n => n.masuk }],
  kosong: ['Nggak ada tulisan di sini', 'Tulisan mitra muncul setelah dikirim buat ditinjau.'],
};
L.honorbatch = {
  menu: 'honor', satuan: 'pencairan', hint: 'Cari nama mitra', data: () => honorK().batch, cari: b => b.nama,
  tab: { l: 'Status', opsi: () => [['siap', 'Siap ditransfer'], ['dibayar', 'Sudah dibayar'], ['semua', 'Semua']], cocok: cbg(b => b.status).cocok },
  saring: [{ k: 'p', l: 'Semua bulan', o: () => [...new Set(honorK().batch.map(b => b.periode))].map(p => [p, bulanBatch(p)]), cocok: (b, v) => b.periode === v }],
  kolom: [{ l: 'Mitra', v: b => b.nama, sub: b => `${b.jumlah} ${satuanHonor(b.j)}${b.j === 'r' ? ' riset' : ''}`, s: b => b.nama }, { l: 'Bulan', v: b => bulanBatch(b.periode), s: b => b.periode }, { l: 'Total', num: 1, v: b => rpx(b.total), s: b => b.total }, { l: 'Status', v: b => tag(...(b.status === 'dibayar' ? ['Dibayar', 'up'] : ['Siap ditransfer', 'warn'])), s: b => b.status }, { l: 'Transfer', hp: 'Transfer', v: b => b.transfer != null ? thn(b.transfer) : `<span class="${b.target < T ? 'warn' : ''}">target ${thn(b.target)}</span>`, s: b => b.transfer ?? b.target }],
  detail: b => { const l = daftarNilai().filter(n => String(n.batch) === b.id); return { title: `Honor ${bulanBatch(b.periode)}`, body: `<div><p class="big">${rpx(b.total)}</p><p>${esc(b.nama)}, ${b.jumlah} ${satuanHonor(b.j)}${b.j === 'r' ? ' riset' : ''}</p></div>${b.status === 'siap' ? '<p class="say">Transfernya kamu lakukan sendiri lewat bank. Setelah selesai, catat di sini supaya mitranya tahu.</p>' : ''}${facts([['Status', tag(...(b.status === 'dibayar' ? ['Dibayar', 'up'] : ['Siap ditransfer', 'warn']))], ['Target transfer', thn(b.target)], ...(b.transfer == null ? [] : [['Tanggal transfer', thn(b.transfer)]]), ...(b.ref ? [['Referensi', esc(b.ref)]] : [])])}<div><h3>Tulisan yang dibayar</h3><ul class="queue">${l.map(n => `<li>${row({ do: 'push:qc:' + n.id, title: n.judul, sub: `Nilai ${n.kualitas}${n.skor == null ? '' : `, skor pembaca ${n.skor}`}`, end: rpx(n.honor) })}</li>`).join('')}</ul></div>`, foot: (b.bukti ? keluar(b.bukti, 'Lihat bukti') : '') + (b.status === 'siap' ? B('Catat sudah ditransfer', 'push:form:honorbayar:' + b.id, 'main') : B('Batalkan tanda bayar', 'push:form:honorbatal:' + b.id, 'bad')) }; },
  kosong: ['Belum ada pencairan', 'Batch dibuat sendiri setelah bulannya selesai, buat mitra yang tulisannya sudah cukup.'],
};
const NAMA_AKSI = { simpan: 'Nilai disimpan', setujui: 'Nilai disetujui', revisi: 'Revisi diminta', tolak: 'Ditolak', koreksi: 'Dikoreksi', buka: 'Dibuka lagi', final: 'Honor dikunci', tayang: 'Tayang', turun: 'Diturunkan', khusus: 'Brief khusus dipasang', 'khusus.lepas': 'Brief khusus dilepas', 'penugasan.lama': 'Pakai aturan sebelumnya', 'penugasan.baru': 'Kembali ke aturan waktu masuk', 'pdf.diganti': 'PDF diganti setelah dinilai', tutup: 'Batch dibuat', bayar: 'Ditandai dibayar', 'batal.bayar': 'Tanda bayar dicabut', aturan: 'Aturan diubah', mulai: 'Tanggal mulai diubah' };
const objekCatatan = c => c.objek === 'nilai' ? daftarNilai().find(n => n.no === c.no)?.judul || `Nilai ${c.no}` : c.objek === 'batch' ? (b => b ? `${b.nama}, ${bulanBatch(b.periode)}` : `Batch ${c.no}`)(honorK().batch.find(b => +b.id === c.no)) : `Aturan ${kataJenis(aturanNo(c.no)?.j)}`;
L.honorcatatan = {
  menu: 'honor', satuan: 'catatan', hint: 'Cari judul, mitra, atau alasan', data: () => honorK().catatan, cari: c => `${objekCatatan(c)} ${c.siapa} ${c.alasan} ${NAMA_AKSI[c.aksi] || c.aksi}`,
  kolom: [{ l: 'Perubahan', v: c => NAMA_AKSI[c.aksi] || c.aksi, sub: c => esc(objekCatatan(c)), s: c => NAMA_AKSI[c.aksi] || c.aksi }, { l: 'Alasan', w: 1, v: c => c.alasan ? esc(c.alasan) : '-' }, { l: 'Oleh', v: c => esc(c.siapa), s: c => c.siapa }, { l: 'Waktu', v: c => tglJam(c.hari, c.jam), s: c => c.hari }],
  detail: c => ({ title: 'Catatan honor', body: `<div><p class="big">${esc(NAMA_AKSI[c.aksi] || c.aksi)}</p><p>${esc(objekCatatan(c))}</p></div>${facts([['Oleh', esc(c.siapa)], ['Waktu', tglJam(c.hari, c.jam)], ['Alasan', c.alasan ? esc(c.alasan) : '-']])}` }),
  kosong: ['Belum ada catatan', 'Tiap perubahan nilai, honor, dan pencairan tercatat di sini.'],
};
const kartuAturan = (j, w) => {
  const a = aturanNo(D.aturanKini[j]), b = aturanNo(D.aturanNanti[j]), isiA = x => `${facts([...x.tarif.map((p, i) => [`Nilai ${i ? `${p.min} sampai ${x.tarif[i - 1].min - 1}` : `${p.min} ke atas`}`, rpx(p.honor)]), ...(x.pembaca ? [['Honor pembaca paling banyak', rpx(x.pembaca)], ['Skor pembaca peringkat 1 sampai 5', x.skor.slice(0, 5).join(', ')], ['Mulai peringkat 6', `turun merata dari ${x.skor[5]}`], ['Pembaca dihitung', `${x.hari} hari pertama`], ['Dibandingkan dengan', `tulisan mitra ${x.jendela} hari terakhir`], ['Tamu dianggap mesin', `membuka ${x.mesin[0]} tulisan dalam ${x.mesin[1]} menit`]] : []), ...(x.minimal ? [['Paling rendah per tulisan', rpx(x.minimal)]] : []), ...(x.khusus ? [['Brief khusus', `${rpx(x.khusus)}${x.khususDihitung ? '' : ', nggak menambah hitungan'}`]] : []), ['Cair mulai dari', `${x.ambang} ${satuanHonor(x.j)}`]])}${x.usulan ? '<p class="bantu">Pembagian per nilai dan skor per peringkat masih usulan, bisa diubah.</p>' : ''}`;
  return sec(j === 'r' ? 'Riset' : 'Artikel', a ? `Berlaku sejak ${thn(a.mulai)}.` : 'Belum berlaku.', `${a ? isiA(a) : ''}${b ? `<h3>Aturan berikutnya</h3><p class="bantu">${b.mulai == null ? 'Menunggu tanggal mulai.' : `Mulai ${thn(b.mulai)}, buat tulisan yang masuk sejak hari itu.`}</p>${isiA(b)}` : ''}`, B('Ubah', 'open:form:honoraturan:' + j), w);
};
const statistikPenulis = () => {
  const r = rng(), au = D.authors.map(n => { const own = D.contents.filter(c => c.author === n); return { n, v: sum(own, c => D.views(c, r.a, r.b)), k: own.filter(c => c.day >= r.a && c.day <= r.b).length }; }).sort((a, b) => b.v - a.v), tot = sum(au, a => a.v);
  return grid(sec('Tayangan per penulis', `${nf(tot)} tayangan, ${r.label}. Cuma statistik, nggak menentukan honor.`, `<div class="bars wide">${au.map(a => bar(a.n, pc(a.v / (tot || 1)), a.v / (tot || 1), { full: 1, do: 'author:' + a.n, extra: `${nf(a.k)} terbit` })).join('') || empty('Belum ada tayangan', 'Pilih periode yang lebih panjang.')}</div>`, rangeBtn(), 'w7'),
    sec('Honor dengan cara lama', 'Pembagian budget menurut tayangan, sebelum pedoman ini. Cuma riwayat.', honorK().lama.length ? honorK().lama.map(p => `<h3>${BLNP[p.bl - 1]} ${p.th}, ${rpx(p.total)}</h3>${facts((p.rows || []).map(x => [esc(x.name || x.nama || 'Mitra'), rpx(p.total * (x.persen || 0))]))}`).join('') : empty('Belum ada', 'Nggak ada bulan yang disetujui dengan cara lama.'), '', 'w5'));
};
const alamatRekap = p => `${RUTE.data.replace(/data$/, '')}honor/rekap/${p}`;
if (PEDOMAN) KEL.honor = {
  label: 'Honor Mitra', ket: 'Nilai mutu dari editor, skor pembaca dari peringkat, dan pencairannya tiap akhir bulan.',
  judul: () => { const s = honorK().batch.filter(b => b.status === 'siap'), n = daftarNilai().filter(menungguNilai).length; return s.length ? `${rpx(sum(s, b => b.total))} siap ditransfer ke ${s.length} mitra` : n ? `${n} tulisan mitra perlu dinilai` : 'Semua honor sudah beres'; },
  alat: () => { const p = honorK().batch[0]?.periode; return (p ? keluar(alamatRekap(p), ic('doc') + `Rekap ${bulanBatch(p)}`) : '') + csvBtn('honor'); },
  angka: () => { const m = honorK().mitra, s = f => sum(m, x => f(x.r) + f(x.a)); return [['Perlu dinilai', nf(daftarNilai().filter(menungguNilai).length), 'target keputusan 3 hari kerja', 'kelola-honor-nilai'], ['Saldo berjalan', rp(s(x => x.saldo)), 'belum cukup atau bulannya belum selesai'], ['Siap ditransfer', rp(s(x => x.siap)), 'paling lambat 7 hari kerja setelah akhir bulan', 'kelola-honor-batch'], ['Sudah dibayar', rp(s(x => x.dibayar)), 'sejak pedoman ini dipakai']]; },
  atas: () => D.aturanNanti.r && aturanNo(D.aturanNanti.r).mulai == null ? `<div class="kabar">${ic('need')}<span><b>Honor dengan skor pembaca belum berlaku.</b> Sampai tanggal mulainya diisi, riset memakai pedoman lama dan artikel belum dinilai. Isi setelah mitra diberi tahu.</span>${B('Isi tanggal mulai', 'open:form:honormulai')}</div>` : '',
  bagian: () => ({
    mitra: { l: 'Saldo mitra', isi: () => grid(polos(daftar('honormitra'))) },
    nilai: { l: 'Nilai tulisan', isi: () => grid(polos(daftar('honornilai'))) },
    batch: { l: 'Pencairan', isi: () => grid(polos(daftar('honorbatch') + `<p class="bantu">Batch bulan yang sudah selesai dibuat otomatis tiap malam. <button type="button" class="link" data-do="honortutup">Buat sekarang</button></p>`)) },
    aturan: { l: 'Aturan', isi: () => grid(kartuAturan('r', 'w6'), kartuAturan('a', 'w6'), sec('Riwayat perubahan', 'Siapa mengubah apa, dan alasannya.', daftar('honorcatatan'))) },
    tayangan: { l: 'Tayangan', isi: statistikPenulis },
  }),
};

/* ---------- Form ---------- */
const alasanWajib = (l = 'Alasan', p) => ({ k: 'alasan', l, t: 'area', r: 3, w: 1, max: 1000, p });
const ambilNilai = r => nilaiTulis(r), takAda = () => {};
F.honortolak = { judul: () => 'Tolak tulisan', ambil: ambilNilai, pesan: n => `Penulisnya dikirimi email berisi alasan ini. “${esc(n.judul)}” nggak dibayar.`, tombol: 'Tolak', isi: [alasanWajib('Alasan yang bisa ditindaklanjuti')], simpan: (v, n) => ({ nama: 'nilai.tolak', data: { ...kirimanNilai(n.id).data, alasan_tolak: v.alasan }, pesan: `“${n.judul}” ditolak`, jenis: 'Honor', fn: lupaDraf(n.id) }) };
F.honorbuka = { judul: () => 'Buka penolakan', ambil: ambilNilai, tombol: 'Buka lagi', isi: [alasanWajib()], simpan: (v, n) => ({ nama: 'nilai.buka', data: { id: n.no, alasan: v.alasan }, pesan: `Penolakan “${n.judul}” dibuka lagi`, jenis: 'Honor', fn: takAda }) };
F.honorkhusus = { judul: n => n.khusus ? 'Lepas tarif brief khusus' : 'Brief khusus', ambil: ambilNilai, pesan: n => n.khusus ? 'Laporannya kembali memakai honor biasa.' : `Honornya tetap ${rpx(aturanNo(n.aturan).khusus)}, tanpa skor pembaca. Cuma buat brief yang disepakati sebelum naskahnya dikirim, dan nggak bisa dipakai buat menurunkan honor riset penuh.`, tombol: n => n.khusus ? 'Lepas' : 'Pasang', isi: n => [!n.khusus && { k: 'tanggal', l: 'Tanggal disepakati', t: 'date', w: 1 }, { k: 'catatan', l: 'Catatan kesepakatan', t: 'area', r: 3, w: 1, max: 400 }], simpan: (v, n) => ({ nama: 'nilai.khusus', data: { id: n.id, pasang: !n.khusus, tanggal: v.tanggal == null ? null : iso(v.tanggal), catatan: v.catatan }, pesan: n.khusus ? 'Tarif brief khusus dilepas' : 'Tarif brief khusus dipasang', jenis: 'Honor', fn: takAda }) };
F.honorpenugasan = { judul: () => 'Tanggal penugasan', ambil: ambilNilai, pesan: n => n.aturanAsli === n.aturan ? 'Penugasan yang sudah berjalan sebelum aturan baru tetap memakai aturan sebelumnya, walaupun naskahnya baru dikirim sekarang.' : 'Laporannya kembali memakai aturan yang berlaku waktu naskahnya masuk.', tombol: n => n.aturanAsli === n.aturan ? 'Pakai aturan sebelumnya' : 'Kembalikan', isi: [alasanWajib('Keterangan', 'Contoh: ditugaskan 12 November lewat WhatsApp')], simpan: (v, n) => ({ nama: 'nilai.penugasan', data: { id: n.id, lama: n.aturanAsli === n.aturan, alasan: v.alasan }, pesan: 'Aturan honornya diganti', jenis: 'Honor', fn: takAda }) };
F.honorkoreksi = { judul: () => 'Koreksi honor', ambil: ambilNilai, pesan: 'Koreksi dan alasannya tercatat. Tulisan yang sudah masuk batch nggak bisa dikoreksi lagi.', tombol: 'Simpan koreksi', isi: n => [...UNSUR.map(u => ({ k: u[0], l: u[1], t: 'angka', s: 1, w: 1, maks: 100, bulat: 1 })), n.tayang != null && n.tahap !== 'tayang' && { k: 'terbit', l: 'Tanggal tayang', t: 'date', s: 1, d: n.tayang }, pakaiPembaca(aturanNo(n.aturan), n.khusus) && n.tahap !== 'tayang' && { k: 'pembaca', l: 'Jumlah pembaca', t: 'angka', s: 1, bulat: 1, d: skorBaca(n).pembaca, h: 'Kurangi kalau ada kunjungan yang nggak wajar' }, alasanWajib()], simpan: (v, n) => ({ nama: 'nilai.koreksi', data: { ...v, id: n.no, terbit: v.terbit == null ? undefined : iso(v.terbit), pembaca: v.pembaca == null || v.pembaca === skorBaca(n).pembaca ? undefined : v.pembaca }, pesan: `Honor “${n.judul}” dikoreksi`, jenis: 'Honor', fn: takAda }) };
const ambilBatch = r => honorK()?.batch.find(b => b.id === r);
F.honorbayar = { judul: () => 'Catat transfer', ambil: ambilBatch, pesan: b => `${rpx(b.total)} buat <b>${esc(b.nama)}</b>. Sistem ini nggak mengirim uang, cuma mencatat transfer yang sudah kamu lakukan.`, tombol: 'Tandai dibayar', isi: [{ k: 'tanggal', l: 'Tanggal transfer', t: 'date', w: 1, s: 1, d: () => T }, { k: 'ref', l: 'Nomor referensi', s: 1, max: 200 }, { k: 'bukti', l: 'Bukti transfer', t: 'file', accept: '.pdf,.jpg,.jpeg,.png,.webp', h: 'PDF atau gambar, paling besar 5 MB' }], cek: v => v.tanggal > T ? ['tanggal', 'Tanggalnya belum lewat'] : !v.ref && !v.bukti.length && ['ref', 'Isi nomor referensi atau lampirkan buktinya'], simpan: (v, b) => ({ nama: 'honor.bayar', data: { id: b.id, tanggal: iso(v.tanggal), ref: v.ref, bukti: v.bukti }, pesan: `Honor ${b.nama} ${bulanBatch(b.periode)} ditandai dibayar`, jenis: 'Honor', fn: takAda }) };
F.honorbatal = { judul: () => 'Batalkan tanda bayar', ambil: ambilBatch, pesan: b => `Batch ${esc(b.nama)} kembali ke Siap ditransfer. Uangnya nggak ikut bergerak.`, tombol: 'Batalkan tanda bayar', isi: [alasanWajib()], simpan: (v, b) => ({ nama: 'honor.batalbayar', data: { id: b.id, alasan: v.alasan }, pesan: `Tanda bayar ${b.nama} dicabut`, jenis: 'Honor', fn: takAda }) };
F.honormulai = { judul: () => 'Tanggal mulai', pesan: 'Honor mutu ditambah pembaca berlaku buat naskah yang masuk sejak tanggal ini. Isi setelah mitra diberi tahu. Kosongkan buat menundanya lagi. Setelah tanggalnya lewat, nggak bisa diubah.', isi: () => [{ k: 'tanggal', l: 'Mulai berlaku', t: 'date', d: aturanNo(D.aturanNanti.r || D.aturanNanti.a)?.mulai ?? '' }], cek: v => v.tanggal != null && v.tanggal < T && ['tanggal', 'Pilih hari ini atau sesudahnya'], simpan: v => ({ nama: 'honor.mulai', data: { tanggal: v.tanggal == null ? null : iso(v.tanggal) }, pesan: v.tanggal == null ? 'Tanggal mulai dikosongkan' : `Honor dengan skor pembaca mulai ${thn(v.tanggal)}`, jenis: 'Honor', fn: takAda }) };
F.honoraturan = {
  judul: a => `Aturan honor ${kataJenis(a.j)}`, ambil: j => { const n = D.aturanNanti[j], a = aturanNo(n ?? D.aturanKini[j]); return a && { ...a, id: a.j, nanti: n != null, ...Object.fromEntries(a.tarif.map((p, i) => ['t' + i, p.honor])), ...Object.fromEntries(a.skor.map((s, i) => ['s' + i, s])), hitung: a.khususDihitung, mesinN: a.mesin[0], mesinM: a.mesin[1] }; },
  pesan: a => a.nanti ? 'Aturan ini belum berlaku, jadi bisa langsung diubah.' : 'Yang sudah berlaku nggak ditimpa. Perubahannya cuma buat naskah yang masuk sejak tanggal mulainya, jadi kabari mitra dulu.',
  isi: a => [{ t: 'judul', l: 'Honor mutu' }, ...a.tarif.map((p, i) => ({ k: 't' + i, l: `Nilai ${p.min} ke atas`, t: 'uang', w: 1, s: 1, bulat: 1 })), { t: 'judul', l: 'Honor pembaca' }, { k: 'pembaca', l: 'Paling banyak', t: 'uang', w: 1, s: 1, bulat: 1 }, ...a.skor.map((_, i) => ({ k: 's' + i, l: i < 5 ? `Skor peringkat ${i + 1}` : 'Skor peringkat 6, lalu turun', t: 'angka', w: 1, s: 1, maks: 100, bulat: 1 })), { k: 'mesinN', l: 'Dianggap mesin: tulisan yang dibuka', t: 'angka', w: 1, s: 1, min: 3, maks: 500, bulat: 1 }, { k: 'mesinM', l: 'Dianggap mesin: dalam berapa menit', t: 'angka', w: 1, s: 1, min: 1, maks: 1440, bulat: 1 }, { t: 'judul', l: 'Lainnya' }, { k: 'minimal', l: 'Paling rendah per tulisan', t: 'uang', w: 1, s: 1, bulat: 1 }, { k: 'ambang', l: 'Cair mulai dari berapa tulisan', t: 'angka', w: 1, s: 1, min: 1, maks: 100, bulat: 1 }, a.j === 'r' && { k: 'khusus', l: 'Tarif brief khusus', t: 'uang', w: 1, s: 1, bulat: 1 }, a.j === 'r' && { k: 'hitung', l: 'Brief khusus menambah hitungan', t: 'switch' }, !a.nanti && { k: 'mulaiBaru', l: 'Mulai berlaku', t: 'date', w: 1, s: 1 }, { ...alasanWajib(), max: 500 }],
  simpan: (v, a) => ({ nama: 'honor.aturan', data: { jenis: a.j, ambang: v.ambang, tarif: a.tarif.map((_, i) => v['t' + i]), khusus: a.j === 'r' ? v.khusus : null, khusus_dihitung: v.hitung ?? true, pembaca_maks: v.pembaca, minimal: v.minimal, skor_peringkat: a.skor.map((_, i) => v['s' + i]), mesin_tulisan: v.mesinN, mesin_menit: v.mesinM, mulai: v.mulaiBaru == null ? null : iso(v.mulaiBaru), alasan: v.alasan }, pesan: `Aturan honor ${kataJenis(a.j)} diubah`, jenis: 'Honor', fn: takAda }),
};
/* Semua catatan yang diwajibkan pedoman, tanpa data rekening */
const csvHonor = () => { const h = i => i == null ? '' : iso(i), b = Object.fromEntries(honorK().batch.map(x => [x.id, x])), m = Object.fromEntries(honorK().mitra.map(x => [x.id, x.no])); return [['id_mitra', 'mitra', 'jenis', 'id_tulisan', 'judul', 'nilai_mutu', 'pembaca', 'peringkat', 'jumlah_dibandingkan', 'skor_pembaca', 'honor_mutu', 'honor_pembaca', 'honor', 'tanggal_disetujui', 'tanggal_tayang', 'url', 'tanggal_terkunci', 'status', 'periode_batch', 'tanggal_transfer', 'bukti'], ...baris('honornilai').map(n => { const x = b[n.batch]; return [m[n.kunci] ?? '', n.nama, kataJenis(n.j), n.id, n.judul, n.kualitas ?? '', n.pembaca ?? '', n.peringkat ?? '', n.peserta ?? '', n.skor ?? '', n.mutu ?? '', n.hPembaca ?? '', n.honor ?? '', h(n.setuju), h(n.tayang), n.url ? location.origin + n.url : '', n.honor == null ? '' : h(n.selesai), TAHAP[n.tahap][0], n.periode ?? '', h(n.transfer), x ? x.ref || (x.bukti ? 'file' : '') : '']; })]; };
