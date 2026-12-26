/* ------------------------------------------------------------------ *
 * HONOR MITRA MENURUT PEDOMAN
 * Angka resminya selalu dari server (app/Services/Honor). Hitungan di sini cuma pratinjau selagi editor mengisi nilai.
 * D.nilai[id] = satu tulisan mitra (r12 atau a7), D.aturan[no] = tarif dan ambang yang berlaku buat tulisan itu.
 * Honor mutu dibayar sekali per tulisan. Dana pembaca dibagi tiap bulan: n.kini = perkiraan bulan ini, n.dana = bagian bulan yang sudah ditutup.
 * ------------------------------------------------------------------ */
const PEDOMAN = !!CMS.pedoman, UNSUR = [['akurasi', 'Akurasi data dan sumber', 30], ['analisis', 'Kedalaman analisis', 30], ['originalitas', 'Orisinalitas temuan', 25], ['penyajian', 'Struktur dan penyajian', 15]];
const GERBANG = [['data', 'Datanya asli, nggak ada yang direkayasa'], ['orisinal', 'Tulisannya orisinal, bukan plagiarisme'], ['sumber', 'Sumbernya ada dan bisa dibuka'], ['material', 'Nggak ada kesalahan material yang belum dibetulkan'], ['konflik', 'Konflik kepentingan sudah diungkapkan'], ['mandiri', 'Karya utuh, bukan pecahan atau duplikat tulisan lain']];
const TAHAP = { belum: ['Belum dinilai', ''], dinilai: ['Sedang dinilai', 'warn'], revisi: ['Revisi diminta', 'warn'], ditolak: ['Ditolak', 'down'], tayang: ['Belum tayang', 'warn'], hitung: ['Menunggu dikunci', 'warn'], saldo: ['Masuk saldo', 'up'], siap: ['Siap ditransfer', 'warn'], dibayar: ['Sudah dibayar', 'up'] };
const PITA_NILAI = [[90, 'Institutional Grade', 'koreksi kosmetik saja'], [80, 'Advanced', 'perbaikan minor'], [70, 'Standard', 'kedalaman atau validasi belum merata'], [60, 'Basic', 'wajib perbaikan final'], [0, 'Perlu revisi', 'ada kekurangan material']];
const kataJenis = j => j === 'r' ? 'riset' : 'artikel', satuanHonor = j => j === 'r' ? 'laporan' : 'artikel';
const nilaiTulis = id => PEDOMAN ? D.nilai?.[id] : undefined, aturanNo = no => D.aturan?.[no], daftarNilai = () => Object.values(D.nilai || {});
const bulanBatch = p => `${BLNP[+p.slice(5) - 1]} ${p.slice(0, 4)}`;
/* Belum pernah tayang dan sedang menunggu keputusan editor. Tulisan yang sudah tayang sebelum sistem nilai ada tidak ikut. */
const menungguNilai = n => n.tanpaNilai && n.aturan || ['belum', 'dinilai', 'revisi'].includes(n.tahap) && !['published', 'hilang', 'rejected'].includes(n.st) && n.aturan;
const hitungMutu = s => s.some(v => v === '' || v == null || !Number.isInteger(+v) || +v < 0 || +v > 100) ? null : Math.floor((UNSUR.reduce((t, u, i) => t + +s[i] * u[2], 0) + 50) / 100);
const honorMutu = (a, q, khusus) => khusus && a.khusus ? a.khusus : Math.max(a.minimal, (a.tarif.find(p => q >= p.min) || a.tarif.at(-1)).honor);
const geserBulan = (p, n) => { const d = new Date(Date.UTC(+p.slice(0, 4), +p.slice(5) - 1 + n, 1)); return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`; };
const honorBelumDibayar = kunci => sum(daftarNilai().filter(n => kunci == null || n.kunci === kunci), n => (['saldo', 'siap'].includes(n.tahap) ? n.honor : 0) + sum((n.dana || []).filter(d => ['saldo', 'siap'].includes(d.k)), d => d.honor));
const KEADAAN_DANA = { saldo: 'masuk saldo', tahan: 'ditahan, tulisannya sedang nggak tayang', hangus: 'nggak dibayar, tulisannya dihapus atau ditolak', siap: 'siap ditransfer', dibayar: 'sudah dibayar' };
const danaCair = n => sum(n.dana || [], d => d.honor);
/* Isi satu batch per tulisan: honor mutu, bagian dana pembaca, atau dua-duanya */
const isiBatch = no => daftarNilai().map(n => ({ n, mutu: String(n.batch ?? '') === no ? n.honor : 0, dana: sum((n.dana || []).filter(d => String(d.batch ?? '') === no), d => d.honor) })).filter(x => x.mutu || x.dana);
const barisBatch = l => l.map(({ n, mutu, dana }) => `<li>${row({ do: 'push:qc:' + n.id, title: n.judul, sub: [mutu && `Mutu ${rpx(mutu)}, nilai ${n.kualitas}`, dana && `Dana pembaca ${rpx(dana)}`].filter(Boolean).join('. '), end: rpx(mutu + dana) })}</li>`).join('');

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
  const p = PITA_NILAI.find(x => q >= x[0]), m = honorMutu(a, q, v.n.khusus), gagal = v.n.j === 'r' && q < 60;
  return `<p class="big">${q} <small>${p[1]}, ${p[2]}</small></p><p>${gagal ? '<span class="down">Riset di bawah 60 belum bisa diterima, jadi belum ada honornya.</span>' : `Honor ${v.n.khusus ? 'brief khusus, tetap' : 'mutu'} <b>${rpx(m)}</b>, dibayar sekali.`}</p>${aman < GERBANG.length ? `<p><span class="warn">${GERBANG.length - aman} syarat dasar belum dicentang, jadi belum bisa disetujui.</span></p>` : ''}`;
}
document.addEventListener('input', e => { if (!e.target.id?.startsWith('qc-')) return; const id = S.stack.at(-1)?.id, h = $('qc-hasil'); if (!h || !nilaiTulis(id)) return; h.innerHTML = hasilNilai(id); const w = $('qc-w-alasan'); if (w) w.hidden = !skorBerubah(isianNilai(id)); const f = $('qc-w-final'); if (f) { const q = hitungMutu(isianNilai(id).skor); f.hidden = !(q >= 60 && q < 70); } });

/* Rincian yang sudah disetujui */
const danaTulisan = n => { const k = n.kini, l = n.dana || []; return !k && !l.length ? '' : `<div><h3>Dana pembaca</h3>${k?.tanda.length && !k.dikoreksi ? `<p class="say"><b class="warn">Cek pembacanya.</b> ${k.tanda.map(esc).join('. ')}. Tetap dihitung sampai kamu mengoreksinya.</p>` : ''}${facts([...(k ? [[`Pembaca ${bulanBatch(D.dana.bulan)}`, `${nf(k.pembaca)}${k.dikoreksi ? `, dikoreksi dari ${nf(k.sistem)}` : ''}${k.link ? `, ${nf(k.link)} dari link mitra` : ''}`], ['Perkiraan sampai hari ini', k.honor == null ? 'dananya belum diisi' : rpx(k.honor)]] : []), ...l.map(d => [bulanBatch(d.periode), `<b>${rpx(d.honor)}</b><br>${nf(d.pembaca)} pembaca, ${KEADAAN_DANA[d.k]}${d.cair ? `, pencairan ${bulanBatch(d.cair)}` : ''}`])])}</div>`; };
const koreksiPembaca = n => ADMIN && n.kini ? B('Koreksi pembaca', 'push:form:danakoreksi:' + n.id) : '';
const rincianNilai = n => facts([['Tahap', tag(...TAHAP[n.tahap])], ['Nilai mutu', n.kualitas ?? '-'], ...(n.honor ?? n.mutu ?? null) == null ? [] : [[n.khusus ? 'Honor brief khusus' : 'Honor mutu', `<b>${rpx(n.honor ?? n.mutu)}</b>`]], ...(n.setuju == null ? [] : [['Disetujui', thn(n.setuju)]]), ...(n.tayang == null ? [] : [['Tayang', thn(n.tayang)]]), ...(n.selesai == null ? [] : [['Masuk saldo', thn(n.selesai)]]), ...(n.versi ? [['Versi yang dinilai', `<span class="n">${esc(n.versi)}</span>`]] : []), ...(n.periode ? [['Batch', bulanBatch(n.periode)]] : []), ...(n.transfer == null ? [] : [['Ditransfer', thn(n.transfer)]])]) + danaTulisan(n);
const kotakArea = (k, l, v, h, r = 3) => `<div><label class="label" for="qc-${k}">${l}</label><textarea class="in" id="qc-${k}" rows="${r}" maxlength="3000"${h ? ` aria-describedby="qc-${k}-h"` : ''}>${esc(v)}</textarea>${h ? `<p class="bantu" id="qc-${k}-h">${h}</p>` : ''}</div>`;

DET.qc = id => {
  const n = nilaiTulis(id); if (!n) return; const a = aturanNo(n.aturan), q = naskah(id), kepala = `<div><p class="jdl">${esc(n.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(n.nama)}, ${kataJenis(n.j)}, masuk ${n.masuk == null ? '-' : thn(n.masuk)}</p></div>`;
  const baca = (q ? B('Baca naskahnya', 'push:art:' + id) : '') + (n.st === 'hilang' ? '' : keForm(n.j, 'Buka di editor', 'btn', id)), title = `Nilai ${kataJenis(n.j)}`;
  if (!a) return { title, body: `${kepala}<p class="say">${n.tanpaNilai ? '<b class="warn">Terbit tanpa honor.</b> ' : ''}Artikel ini dikirim sebelum aturan honor artikel berlaku, jadi belum bisa dinilai dan belum ada honornya.${n.st === 'published' ? ' Kalau dibaca, artikel ini tetap ikut dana pembaca.' : ''}${D.aturanKini[n.j] ? '' : ' Aturannya mulai jalan setelah bulan mulainya diisi.'}</p>${danaTulisan(n)}`, foot: baca + koreksiPembaca(n) + (ADMIN && D.aturanKini[n.j] ? B('Ikutkan ke aturan sekarang', 'push:form:honorikut:' + id) : '') };
  if (n.tahap === 'ditolak') return { title, body: `${kepala}<p class="say"><b class="down">Ditolak.</b> Tulisan ini nggak dibayar.</p>${rincianNilai(n)}`, foot: baca + (ADMIN ? B('Buka lagi', 'push:form:honorbuka:' + id) : '') };
  if (!['belum', 'dinilai', 'revisi'].includes(n.tahap)) return { title, body: `${kepala}${rincianNilai(n)}${n.tahap === 'tayang' ? `<p class="say">${n.tayang == null ? 'Nilainya sudah dikunci. Honornya mulai jalan setelah tulisannya tayang.' : 'Tulisannya sedang diturunkan. Tanggalnya tetap, tapi honornya baru bisa cair setelah tayang lagi.'}</p>` : ''}<div><h3>Catatan editor</h3>${facts([['Kekuatan', esc(n.kekuatan)], ['Perbaikan', esc(n.perbaikan)], ...(n.catatan ? [['Catatan dalam', esc(n.catatan)]] : [])])}</div>`, foot: (n.url ? keluar(n.url, 'Lihat di situs') : '') + (n.tahap === 'tayang' && q ? B('Terbitkan', 'push:art:' + id, 'main') : '') + koreksiPembaca(n) + (ADMIN && !n.batch ? B('Koreksi nilai', 'push:form:honorkoreksi:' + id) : '') };
  const v = isianNilai(id), q0 = hitungMutu(v.skor), lamaTayang = n.st === 'published';
  return { title, lebar: true, body: `${kepala}
    ${n.tanpaNilai ? '<p class="say"><b class="warn">Terbit tanpa nilai.</b> Tulisan ini tayang sebelum nilainya disetujui. Honornya baru dihitung setelah kamu menilai dan menyetujuinya.</p>' : lamaTayang ? '<p class="say"><b class="warn">Sudah tayang sebelum sistem nilai ini ada.</b> Kalau disetujui, honornya ikut dihitung dan dibayar. Pastikan memang sudah diputuskan ikut.</p>' : ''}
    ${facts([...(n.target == null ? [] : [['Target keputusan', `<span class="${n.target < T ? 'warn' : ''}">${thn(n.target)}</span>`]]), ['Putaran revisi', `${n.putaran || 0} dari 2`], ['Aturan honor', n.khusus ? `Brief khusus ${rpx(a.khusus)}` : `berlaku sejak ${thn(a.mulai)}`], ...(n.khusus ? [['Kesepakatan', esc(n.ketKhusus)]] : [])])}
    <div id="qc-ai">${kotakAgen(id)}</div>
    <div class="qc-skor">${UNSUR.map(([k, l, b], i) => `<label for="qc-${k}"><span>${l}<small>bobot ${b}%</small></span><input class="in n" id="qc-${k}" type="text" inputmode="numeric" maxlength="3" autocomplete="off" value="${esc(n[k] ?? '')}" placeholder="0-100"></label>`).join('')}</div>
    <div class="qc-hasil" id="qc-hasil" aria-live="polite">${hasilNilai(id)}</div>
    <div id="qc-w-alasan" ${skorBerubah(v) ? '' : 'hidden'}><label class="label" for="qc-alasan">Alasan skornya diubah<span class="wajib"> wajib</span></label><input class="in" id="qc-alasan" maxlength="1000" autocomplete="off"></div>
    <div><h3>Syarat dasar</h3><p class="bantu">Kalau ada satu yang nggak aman, tulisannya nggak dibayar berapa pun nilainya.</p><div class="qc-cek">${GERBANG.map(([k, l]) => `<label><input type="checkbox" class="cek" id="qc-g-${k}" ${n.gate?.[k] ? 'checked' : ''}><span>${l}</span></label>`).join('')}</div></div>
    ${n.j === 'r' ? `<div class="qc-cek" id="qc-w-final" ${q0 >= 60 && q0 < 70 ? '' : 'hidden'}><label><input type="checkbox" class="cek" id="qc-final" ${n.final ? 'checked' : ''}><span>Perbaikan finalnya sudah masuk (wajib buat nilai 60 sampai 69)</span></label></div>` : ''}
    ${kotakArea('kekuatan', 'Yang sudah kuat', n.kekuatan || '', 'Minimal satu. Dibaca penulisnya.')}${kotakArea('perbaikan', 'Yang perlu diperbaiki', n.perbaikan || '', 'Minimal satu. Dibaca penulisnya, dan ikut di email kalau revisi diminta.')}${kotakArea('catatan', 'Catatan dalam', n.catatan || '', 'Cuma dibaca tim.', 2)}
    ${n.j === 'r' ? `<div class="qc-lain">${n.khusus ? `<button type="button" class="link" data-do="push:form:honorkhusus:${id}">Lepas tarif brief khusus</button>` : n.kualitas == null && a.khusus ? `<button type="button" class="link" data-do="push:form:honorkhusus:${id}">Ini brief khusus ${rpx(a.khusus)}</button>` : ''}${n.aturanAsli !== n.aturan ? `<button type="button" class="link" data-do="push:form:honorpenugasan:${id}">Pakai aturan yang berlaku waktu naskahnya masuk</button>` : Object.values(D.aturan).some(x => x.j === n.j && x.mulai != null && x.id < a.id && x.mulai <= a.mulai) ? `<button type="button" class="link" data-do="push:form:honorpenugasan:${id}">Penugasannya sebelum tanggal mulai aturan ini</button>` : ''}</div>` : ''}${danaTulisan(n)}`,
  foot: baca + koreksiPembaca(n) + B('Simpan', 'qcsimpan:' + id) + (n.st === 'pending_approval' || q?.status === 'pending' ? (n.putaran < 2 ? B('Minta revisi', 'qcrevisi:' + id) : '') : '') + B('Tolak', 'push:form:honortolak:' + id, 'bad') + B('Setujui nilai', 'qcsetuju:' + id, 'main') };
};
/* Usulan AI. Cuma mengisi kolom yang masih kosong setelah editor menekan tombolnya, nggak pernah mencentang syarat dasar, menyimpan, atau menyetujui. */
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
    ${u.perintah.length ? '' : `<div class="qc-lain"><button type="button" class="link" data-do="qcpakai:${id}">Isi kolom yang masih kosong dengan usulan ini</button></div>`}${jatah}${tombol}</div>`;
}
function pakaiAgen(id) {
  const u = D.agen?.usulan?.[id]; if (!u || u.perintah.length || $('insp').dataset.key !== 'qc:' + id) return 0; let n = 0;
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
YAKIN['nilai.setuju'] = id => { const n = nilaiTulis(id); if (!n) return; const v = isianNilai(id), q = hitungMutu(v.skor), a = aturanNo(n.aturan); if (q == null) return; return { judul: 'Setujui nilainya?', isi: `Nilai, honor mutu, dan versi naskah <b>${esc(n.judul)}</b> dikunci. Setelah ini cuma admin yang bisa mengoreksi, dengan alasan yang tercatat.`, fakta: [['Nilai mutu', q], [n.khusus ? 'Honor brief khusus' : 'Honor mutu', rpx(honorMutu(a, q, n.khusus))]], c: 'main', tombol: 'Setujui dan kunci', lakukan: () => change('nilai.setuju', kirimanNilai(id).data, `Nilai “${n.judul}” disetujui, ${q}`, 'Honor', lupaDraf(id)) }; };
YAKIN['nilai.revisi'] = id => { const n = nilaiTulis(id); return n && { judul: `Minta revisi putaran ${n.putaran + 1}?`, isi: `<b>${esc(n.nama)}</b> dikirimi email berisi yang sudah kuat dan yang perlu diperbaiki. Revisi paling banyak 2 putaran.`, c: 'main', tombol: 'Minta revisi', lakukan: () => change('nilai.revisi', kirimanNilai(id).data, `Revisi “${n.judul}” diminta`, 'Honor', lupaDraf(id)) }; };
Object.assign(ACT, {
  qcpakai(id) { toast(pakaiAgen(id) ? 'Diisi dari usulan AI. Periksa dulu sebelum disimpan.' : 'Nggak ada kolom kosong yang bisa diisi'); },
  async qcagen(id) {
    if (agenSibuk.has(id)) return; const gambar = () => { if ($('insp').dataset.key === 'qc:' + id && $('qc-ai')) $('qc-ai').innerHTML = kotakAgen(id); };
    agenSibuk.add(id); gambar();
    try {
      const { usulan, sisa } = await minta(`${RUTE.data.replace(/data$/, '')}honor/agen/${id}`, { method: 'POST', headers: { 'X-CSRF-TOKEN': CMS.csrf } });
      if (Array.isArray(D.agen.usulan)) D.agen.usulan = {}; D.agen.usulan[id] = usulan; D.agen.sisa = sisa; agenSibuk.delete(id); gambar();
      /* Nggak pernah mengisi kolom sendiri. Editor membaca alasannya dulu, lalu menekan tombolnya kalau setuju. */
      toast(usulan.perintah.length || usulan.yakin === 'rendah' ? 'Usulannya ada, tapi baca dulu peringatannya' : 'Usulan AI sudah ada. Baca alasannya dulu.');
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
const honorBaris = q => { const n = nilaiTulis(q.id); if (!n) return ''; if (!n.aturan) return n.st === 'published' ? '' : `<div><h3>Honor mitra</h3><ul class="checks"><li class="no">${ic('need')}<span>Kalau diterbitkan sekarang, artikel ini nggak punya honor, karena ${D.aturanKini[n.j] ? 'dikirim sebelum aturan honor artikel berlaku' : 'aturan honor artikel belum berlaku'}</span></li></ul></div>`; const siap = !['belum', 'dinilai', 'revisi', 'ditolak'].includes(n.tahap); return `<div><h3>Nilai mitra</h3><ul class="checks"><li class="${siap ? '' : 'no'}">${ic(siap ? 'check' : 'need')}<span>${siap ? `Nilai ${n.kualitas} sudah disetujui` : `${TAHAP[n.tahap][0]}. Tulisan mitra baru bisa terbit setelah nilainya disetujui`}</span></li></ul></div>`; };
const honorTombol = q => { const n = nilaiTulis(q.id); return n && n.aturan && ['belum', 'dinilai', 'revisi'].includes(n.tahap) ? B(n.kualitas == null ? 'Nilai tulisan' : 'Lanjutkan nilai', 'push:qc:' + q.id, 'main') : ''; };
/* Yang perlu diurus di Ringkasan */
function tugasHonor() {
  const l = [], siap = {}, masukSiap = (n, no, p, h) => { siap[no] ||= { n, no, p, t: 0 }; siap[no].t += h; }; let tanpa = 0;
  if (!PEDOMAN) return l;
  for (const n of daftarNilai()) {
    if (n.tahap === 'siap') masukSiap(n, n.batch, n.periode, n.honor);
    for (const d of n.dana || []) if (d.k === 'siap') masukSiap(n, d.batch, d.cair, d.honor);
    if (n.tanpaNilai && !n.aturan) tanpa++; else if (n.tanpaNilai) l.push({ id: 'qc:' + n.id, a: 'Nilai', kind: 'konten', icon: 'need', hot: 'hot', title: `“${n.judul}” terbit tanpa nilai`, sub: `${esc(n.nama)}, ${kataJenis(n.j)}`, end: '', w: 60 });
    if (n.kini?.tanda.length && !n.kini.dikoreksi && ADMIN) l.push({ id: 'qc:' + n.id, a: 'Cek', kind: 'konten', icon: 'need', hot: 'hot', title: `Pembaca “${n.judul}” perlu dicek`, sub: esc(n.kini.tanda[0]), end: '', w: 58 });
  }
  if (ADMIN && tanpa) l.push({ id: 'honor:tanpa', a: 'Lihat', go: '#kelola-honor-nilai', kind: 'konten', icon: 'need', hot: '', title: `${tanpa} tulisan mitra terbit tanpa honor`, sub: D.aturanKini.a ? 'Dikirim sebelum aturan honornya berlaku' : 'Aturan honor artikel belum berlaku', end: '', w: 40 });
  if (ADMIN && D.dana.kosong && D.dana.mulai <= geserBulan(D.dana.bulan, 1)) { const p = D.dana.jalan ? D.dana.bulan : D.dana.mulai; l.push({ id: 'form:dana:' + p, a: 'Isi', go: 'open:form:dana:' + p, kind: 'konten', icon: 'cash', hot: D.dana.jalan ? 'hot' : '', title: `Dana pembaca ${bulanBatch(p)} belum diisi`, sub: 'Kalau tetap kosong sampai akhir bulan, bulan itu nggak ada honor pembaca', end: '', w: D.dana.jalan && T > ujungBulan - 10 ? 86 : 45 }); }
  if (ADMIN) for (const { n, no, p, t } of Object.values(siap)) l.push({ id: 'batch:' + no, a: 'Transfer', go: '#kelola-honor-batch', kind: 'konten', icon: 'cash', hot: 'hot', title: `Transfer honor ${n.nama}`, sub: `${n.j === 'r' ? 'Riset' : 'Artikel'}, ${bulanBatch(p)}`, end: rpx(t), w: 86 });
  return l;
}

DET.batch = no => { const l = isiBatch(no), n = l[0]?.n; return n && { title: `Honor ${bulanBatch(String(n.batch) === no ? n.periode : n.dana.find(d => String(d.batch) === no).cair)}`, body: `<div><p class="big">${rpx(sum(l, x => x.mutu + x.dana))}</p><p>${esc(n.nama)}, ${l.length} ${satuanHonor(n.j)}</p></div>`, foot: '<a class="btn main" href="#kelola-honor-batch">Buka pencairan</a>' }; };

/* ---------- Halaman Honor Mitra ---------- */
const petak = (n, ambang) => `<span class="petak" role="img" aria-label="${n} dari ${ambang}">${Array.from({ length: ambang }, (_, i) => `<i class="${i < n ? 'on' : ''}"></i>`).join('')}</span>`;
const saldoSel = (s, j) => `${petak(Math.min(s.n, s.ambang), s.ambang)}<small>${s.n} dari ${s.ambang} ${satuanHonor(j)}</small>`;
const honorK = () => K('honor');
L.honormitra = {
  menu: 'honor', satuan: 'mitra', hint: 'Cari nama mitra', data: () => honorK().mitra, cari: x => x.nama,
  kolom: [{ l: 'Mitra', v: x => x.nama, sub: x => x.aktif ? 'aktif' : 'aksesnya sudah dicabut', s: x => x.nama }, { l: 'Riset', v: x => saldoSel(x.r, 'r'), s: x => x.r.n, c: x => `${x.r.n} dari ${x.r.ambang}` }, { l: 'Saldo riset', num: 1, v: x => rpx(x.r.saldo), s: x => x.r.saldo }, { l: 'Artikel', v: x => saldoSel(x.a, 'a'), s: x => x.a.n, c: x => `${x.a.n} dari ${x.a.ambang}` }, { l: 'Saldo artikel', num: 1, v: x => rpx(x.a.saldo), s: x => x.a.saldo }, { l: 'Siap ditransfer', num: 1, v: x => rpx(x.r.siap + x.a.siap), s: x => x.r.siap + x.a.siap }, { l: 'Sudah dibayar', num: 1, drop: 1, v: x => rpx(x.r.dibayar + x.a.dibayar), s: x => x.r.dibayar + x.a.dibayar }],
  detail: x => { const l = daftarNilai().filter(n => n.kunci === x.id && (n.tahap !== 'belum' || n.dana?.length || n.kini)); return { title: 'Honor mitra', body: `<div><p class="big">${rpx(x.r.saldo + x.a.saldo + x.r.siap + x.a.siap)}</p><p>saldo ${esc(x.nama)} yang belum dibayar</p></div>${['r', 'a'].map(j => { const s = x[j]; return `<div><h3>${j === 'r' ? 'Riset' : 'Artikel'}</h3>${petak(Math.min(s.n, s.ambang), s.ambang)}<p class="say">${s.kurang ? `${s.n} dari ${s.ambang} ${satuanHonor(j)}, kurang ${s.kurang} lagi. Saldonya pindah ke bulan berikutnya sampai cukup.` : `Sudah cukup ${s.ambang}, jadi masuk batch waktu bulannya selesai.`}</p>${facts([['Saldo', rpx(s.saldo)], ...(s.pembaca ? [['Dari dana pembaca', rpx(s.pembaca)]] : []), ...(s.tahan ? [['Ditahan, tulisannya sedang nggak tayang', rpx(s.tahan)]] : []), ...(s.siap ? [['Siap ditransfer', rpx(s.siap)]] : []), ['Disetujui, belum tayang', `${s.nunggu} ${satuanHonor(j)}`], ['Sudah dibayar', `${rpx(s.dibayar)}, ${s.nDibayar} ${satuanHonor(j)}`]])}</div>`; }).join('')}${l.length ? `<div><h3>Tulisannya</h3><ul class="queue">${l.map(n => `<li>${row({ do: 'push:qc:' + n.id, title: n.judul, sub: `${TAHAP[n.tahap][0]}${n.kualitas == null ? '' : `, nilai ${n.kualitas}`}`, end: n.honor == null && !danaCair(n) ? '' : rpx((n.honor || 0) + danaCair(n)) })}</li>`).join('')}</ul></div>` : ''}`, foot: B('Tutup', 'close') }; },
  kosong: ['Belum ada mitra', 'Mitra muncul di sini setelah punya tulisan.'],
};
const KELOMPOK_NILAI = [['perlu', 'Perlu dinilai', n => menungguNilai(n)], ['jalan', 'Menunggu tayang', n => ['tayang', 'hitung'].includes(n.tahap)], ['tanpa', 'Terbit tanpa honor', n => !!n.tanpaNilai && !n.aturan], ['saldo', 'Masuk saldo', n => n.tahap === 'saldo'], ['cair', 'Sudah masuk batch', n => ['siap', 'dibayar'].includes(n.tahap)], ['ditolak', 'Ditolak atau dikembalikan', n => n.tahap === 'ditolak' || n.st === 'rejected' && ['belum', 'dinilai', 'revisi'].includes(n.tahap)], ['lama', 'Lama, belum dinilai', n => ['belum', 'dinilai', 'revisi'].includes(n.tahap) && !menungguNilai(n) && n.st !== 'rejected'], ['semua', 'Semua', () => true]];
L.honornilai = {
  menu: 'honor', satuan: 'tulisan', hint: 'Cari judul atau mitra', data: daftarNilai, cari: n => `${n.judul} ${n.nama}`, buka: n => 'open:qc:' + n.id,
  tab: { l: 'Tahap', awal: () => 'perlu', opsi: () => KELOMPOK_NILAI.map(k => k.slice(0, 2)), cocok: (n, v) => KELOMPOK_NILAI.find(k => k[0] === v)[2](n) },
  saring: [{ k: 'j', l: 'Riset dan artikel', o: () => [['r', 'Riset'], ['a', 'Artikel']], cocok: (n, v) => n.j === v }],
  kolom: [{ l: 'Tulisan', v: n => n.judul, sub: n => `${esc(n.nama)}, ${kataJenis(n.j)}`, s: n => n.judul }, { l: 'Tahap', hp: '', v: n => n.tanpaNilai ? tag(n.aturan ? 'Terbit tanpa nilai' : 'Terbit tanpa honor', n.aturan ? 'down' : 'warn') : tag(...TAHAP[n.tahap]), s: n => n.tahap }, { l: 'Mutu', num: 1, v: n => n.kualitas ?? '-', s: n => n.kualitas }, { l: 'Honor mutu', num: 1, v: n => n.honor == null ? '-' : rpx(n.honor), s: n => n.honor }, { l: 'Dana pembaca', num: 1, v: n => danaCair(n) ? rpx(danaCair(n)) : '-', s: danaCair }, { l: 'Pembaca bulan ini', num: 1, drop: 1, v: n => n.kini ? nf(n.kini.pembaca) : '-', s: n => n.kini?.pembaca }, { l: 'Masuk', drop: 1, v: n => n.masuk == null ? '-' : thn(n.masuk), s: n => n.masuk }],
  kosong: ['Nggak ada tulisan di sini', 'Tulisan mitra muncul setelah dikirim buat ditinjau.'],
};
L.honorbatch = {
  menu: 'honor', satuan: 'pencairan', hint: 'Cari nama mitra', data: () => honorK().batch, cari: b => b.nama,
  tab: { l: 'Status', opsi: () => [['siap', 'Siap ditransfer'], ['dibayar', 'Sudah dibayar'], ['semua', 'Semua']], cocok: cbg(b => b.status).cocok },
  saring: [{ k: 'p', l: 'Semua bulan', o: () => [...new Set(honorK().batch.map(b => b.periode))].map(p => [p, bulanBatch(p)]), cocok: (b, v) => b.periode === v }],
  kolom: [{ l: 'Mitra', v: b => b.nama, sub: b => `${b.jumlah} ${satuanHonor(b.j)}${b.j === 'r' ? ' riset' : ''}`, s: b => b.nama }, { l: 'Bulan', v: b => bulanBatch(b.periode), s: b => b.periode }, { l: 'Total', num: 1, v: b => rpx(b.total), s: b => b.total }, { l: 'Status', v: b => tag(...(b.status === 'dibayar' ? ['Dibayar', 'up'] : ['Siap ditransfer', 'warn'])), s: b => b.status }, { l: 'Transfer', hp: 'Transfer', v: b => b.transfer != null ? thn(b.transfer) : `<span class="${b.target < T ? 'warn' : ''}">target ${thn(b.target)}</span>`, s: b => b.transfer ?? b.target }],
  detail: b => { const l = isiBatch(b.id); return { title: `Honor ${bulanBatch(b.periode)}`, body: `<div><p class="big">${rpx(b.total)}</p><p>${esc(b.nama)}, ${b.jumlah} ${satuanHonor(b.j)}${b.j === 'r' ? ' riset' : ''}</p></div>${b.status === 'siap' ? '<p class="say">Transfernya kamu lakukan sendiri lewat bank. Setelah selesai, catat di sini supaya mitranya tahu.</p>' : ''}${facts([['Status', tag(...(b.status === 'dibayar' ? ['Dibayar', 'up'] : ['Siap ditransfer', 'warn']))], ...(b.dana ? [['Honor mutu', rpx(b.total - b.dana)], ['Dana pembaca', rpx(b.dana)]] : []), ['Target transfer', thn(b.target)], ...(b.transfer == null ? [] : [['Tanggal transfer', thn(b.transfer)]]), ...(b.ref ? [['Referensi', esc(b.ref)]] : [])])}<div><h3>Tulisan yang dibayar</h3><ul class="queue">${barisBatch(l)}</ul></div>`, foot: (b.bukti ? keluar(b.bukti, 'Lihat bukti') : '') + (b.status === 'siap' ? B('Catat sudah ditransfer', 'push:form:honorbayar:' + b.id, 'main') : B('Batalkan tanda bayar', 'push:form:honorbatal:' + b.id, 'bad')) }; },
  kosong: ['Belum ada pencairan', 'Batch dibuat sendiri setelah bulannya selesai, buat mitra yang tulisannya sudah cukup.'],
};
const NAMA_AKSI = { simpan: 'Nilai disimpan', setujui: 'Nilai disetujui', revisi: 'Revisi diminta', tolak: 'Ditolak', koreksi: 'Dikoreksi', buka: 'Dibuka lagi', final: 'Honor dikunci', tayang: 'Tayang', turun: 'Diturunkan', 'tayang.lagi': 'Tayang lagi', 'tayang.batal': 'Penerbitan diurungkan', ikutkan: 'Diikutkan ke aturan honor', khusus: 'Brief khusus dipasang', 'khusus.lepas': 'Brief khusus dilepas', 'penugasan.lama': 'Pakai aturan sebelumnya', 'penugasan.baru': 'Kembali ke aturan waktu masuk', 'pdf.diganti': 'PDF diganti setelah dinilai', tutup: 'Batch dibuat', bayar: 'Ditandai dibayar', 'batal.bayar': 'Tanda bayar dicabut', aturan: 'Aturan diubah', mulai: 'Bulan mulai diubah', 'dana.isi': 'Dana pembaca diisi', 'dana.setelan': 'Setelan dana pembaca diubah', 'dana.koreksi': 'Jumlah pembaca dikoreksi', 'dana.tutup': 'Dana pembaca dibagi', 'dana.batal': 'Dana yang disiapkan dibatalkan' };
const objekCatatan = c => c.tulisan ? nilaiTulis(c.tulisan)?.judul || 'Tulisan yang sudah dihapus' : c.objek === 'dana' ? `Dana pembaca ${bulanBatch(`${String(c.no).slice(0, 4)}-${String(c.no).slice(4)}`)}` : c.objek === 'setelan' ? 'Dana pembaca' : c.objek === 'nilai' ? daftarNilai().find(n => n.no === c.no)?.judul || `Nilai ${c.no}` : c.objek === 'batch' ? (b => b ? `${b.nama}, ${bulanBatch(b.periode)}` : `Batch ${c.no}`)(honorK().batch.find(b => +b.id === c.no)) : `Aturan ${kataJenis(aturanNo(c.no)?.j)}`;
L.honorcatatan = {
  menu: 'honor', satuan: 'catatan', hint: 'Cari judul, mitra, atau alasan', data: () => honorK().catatan, cari: c => `${objekCatatan(c)} ${c.siapa} ${c.alasan} ${NAMA_AKSI[c.aksi] || c.aksi}`,
  kolom: [{ l: 'Perubahan', v: c => NAMA_AKSI[c.aksi] || c.aksi, sub: c => esc(objekCatatan(c)), s: c => NAMA_AKSI[c.aksi] || c.aksi }, { l: 'Alasan', w: 1, v: c => c.alasan ? esc(c.alasan) : '-' }, { l: 'Oleh', v: c => esc(c.siapa), s: c => c.siapa }, { l: 'Waktu', v: c => tglJam(c.hari, c.jam), s: c => c.hari }],
  detail: c => ({ title: 'Catatan honor', body: `<div><p class="big">${esc(NAMA_AKSI[c.aksi] || c.aksi)}</p><p>${esc(objekCatatan(c))}</p></div>${facts([['Oleh', esc(c.siapa)], ['Waktu', tglJam(c.hari, c.jam)], ['Alasan', c.alasan ? esc(c.alasan) : '-']])}` }),
  kosong: ['Belum ada catatan', 'Tiap perubahan nilai, honor, dan pencairan tercatat di sini.'],
};
const kartuAturan = (j, w) => {
  const a = aturanNo(D.aturanKini[j]), b = aturanNo(D.aturanNanti[j]), isiA = x => `${facts([...x.tarif.map((p, i) => [`Nilai ${i ? `${p.min} sampai ${x.tarif[i - 1].min - 1}` : `${p.min} ke atas`}`, rpx(p.honor)]), ...(x.minimal ? [['Paling rendah per tulisan', rpx(x.minimal)]] : []), ...(x.khusus ? [['Brief khusus', `${rpx(x.khusus)}${x.khususDihitung ? '' : ', nggak menambah hitungan'}`]] : []), ['Cair mulai dari', `${x.ambang} ${satuanHonor(x.j)}`]])}${x.usulan ? '<p class="bantu">Pembagian per nilai masih usulan, bisa diubah.</p>' : ''}`;
  return sec(j === 'r' ? 'Honor mutu riset' : 'Honor mutu artikel', a ? `Berlaku sejak ${thn(a.mulai)}.` : 'Belum berlaku.', `${a ? isiA(a) : ''}${b ? `<h3>Aturan berikutnya</h3><p class="bantu">${b.mulai == null ? 'Menunggu bulan mulai.' : `Mulai ${thn(b.mulai)}, buat tulisan yang masuk sejak hari itu.`}</p>${isiA(b)}` : ''}`, B('Ubah', 'open:form:honoraturan:' + j), w);
};
/* ---------- Dana pembaca ---------- */
const tombolDua = isi => `<div class="sec-alat">${isi}</div>`;
const kartuSetelanDana = w => { const s = honorK().dana.setelan; return sec('Dana pembaca', s.mulai ? `Mulai ${bulanBatch(s.mulai)}.` : 'Menunggu bulan mulai.', facts([['Mulai', s.mulai ? bulanBatch(s.mulai) : 'belum diisi'], ['Bagian riset', `${s.porsi}%`], ['Bagian artikel', `${100 - s.porsi}%`], ['Paling banyak satu tulisan', `${s.batas}% dari dana jenisnya`], ['Usulan dana', `${s.persen}% dari langganan bulan sebelumnya`], ['Tamu dianggap mesin', `membuka ${s.mesin[0]} tulisan dalam ${s.mesin[1]} menit`]]) + '<p class="bantu">Pembaca dihitung sekali per orang per tulisan tiap bulan. Penulisnya, tim, sesama mitra, dan mesin nggak dihitung.</p>', tombolDua((D.dana.jalan ? '' : B('Bulan mulai', 'open:form:honormulai')) + B('Ubah', 'open:form:danasetelan:dana')), w); };
const isiBagian = (b, kira) => facts([...(b.baru == null ? [] : [['Dana baru', rpx(b.baru)]]), ['Sisa bulan sebelumnya', rpx(b.masuk)], ['Dana seluruhnya', rpx(b.dana)], ['Pembaca', nf(b.pembaca)], [kira ? 'Perkiraan dibagi' : 'Dibagi', `<b>${rpx(b.dibagi)}</b>`], [kira ? 'Perkiraan sisa' : 'Sisa, pindah ke bulan berikutnya', rpx(b.sisa)]]);
L.danakini = {
  menu: 'honor', satuan: 'tulisan', hint: 'Cari judul atau mitra', data: () => honorK().dana.kini?.tulisan || [], cari: x => `${x.judul} ${x.nama}`, buka: x => 'open:qc:' + x.id,
  saring: [{ k: 'j', l: 'Riset dan artikel', o: () => [['r', 'Riset'], ['a', 'Artikel']], cocok: (x, v) => x.jenis === v }],
  kolom: [{ l: 'Tulisan', v: x => x.judul, sub: x => `${esc(x.nama)}, ${kataJenis(x.jenis)}${x.tanda.length && !x.dikoreksi ? ', <span class="warn">perlu dicek</span>' : ''}`, s: x => x.judul }, { l: 'Pembaca', num: 1, v: x => nf(x.pembaca), s: x => x.pembaca }, { l: 'Porsi', num: 1, drop: 1, v: x => pc(x.pembaca / (honorK().dana.kini[x.jenis].pembaca || 1)), s: x => x.pembaca / (honorK().dana.kini[x.jenis].pembaca || 1) }, { l: 'Perkiraan', num: 1, v: x => honorK().dana.kini.nominal == null ? '-' : rpx(x.honor), s: x => x.honor }],
  kosong: ['Belum ada pembaca bulan ini', 'Tulisan mitra muncul di sini setelah dibaca.'],
};
L.danalalu = {
  menu: 'honor', satuan: 'bulan', data: () => honorK().dana.lalu, cari: b => bulanBatch(b.id),
  kolom: [{ l: 'Bulan', v: b => bulanBatch(b.id), s: b => b.id }, { l: 'Dana diisi', num: 1, v: b => b.nominal == null ? 'nggak diisi' : rpx(b.nominal), s: b => b.nominal }, { l: 'Dibagi', num: 1, v: b => rpx(b.r.dibagi + b.a.dibagi), s: b => b.r.dibagi + b.a.dibagi }, { l: 'Sisa', num: 1, v: b => rpx(b.r.sisa + b.a.sisa), s: b => b.r.sisa + b.a.sisa }],
  detail: b => { const l = daftarNilai().map(n => ({ n, d: n.dana?.find(d => d.periode === b.id) })).filter(x => x.d).sort((x, y) => y.d.honor - x.d.honor); return { title: `Dana pembaca ${bulanBatch(b.id)}`, body: `<div><p class="big">${b.nominal == null ? 'Nggak diisi' : rpx(b.nominal)}</p><p>${b.nominal == null ? 'Bulan ini nggak ada honor pembaca. Sisa bulan sebelumnya pindah utuh.' : `riset ${b.porsi}%, paling banyak ${b.batas}% per tulisan`}</p></div><div><h3>Riset</h3>${isiBagian(b.r)}</div><div><h3>Artikel</h3>${isiBagian(b.a)}</div>${l.length ? `<div><h3>Tulisannya</h3><ul class="queue">${l.map(({ n, d }) => `<li>${row({ do: 'push:qc:' + n.id, title: n.judul, sub: `${esc(n.nama)}, ${nf(d.pembaca)} pembaca`, end: rpx(d.honor) })}</li>`).join('')}</ul></div>` : ''}`, foot: B('Tutup', 'close') }; },
  kosong: ['Belum ada bulan yang ditutup', 'Bulan yang selesai ditutup sendiri di malam tanggal 1.'],
};
function halamanDana() {
  const d = honorK().dana, k = d.kini, u = d.usulan, p = d.awal, isi_ = danaBulan(p), nanti = d.nanti.filter(x => x.periode !== p);
  if (!d.setelan.mulai) return grid(sec('Dana pembaca belum mulai', '', '<p class="say">Tiap bulan kamu mengisi satu nominal. Nominal itu dibagi ke tulisan mitra menurut porsi pembacanya, dan yang nggak terbagi pindah ke bulan berikutnya. Isi bulan mulainya setelah mitra diberi tahu.</p>', B('Isi bulan mulai', 'open:form:honormulai')));
  const atas = isi_ == null ? `<p class="say"><b class="warn">Belum diisi.</b> ${d.jalan ? 'Selama kosong, bulan ini nggak ada honor pembaca. Pembacanya tetap dihitung.' : 'Bisa disiapkan dari sekarang.'}</p>` : `<p class="big">${rpx(isi_)}</p>`;
  return grid(sec(`Dana ${bulanBatch(p)}`, d.jalan ? `Masih perkiraan sampai ${tgl(ujungBulan)}, lalu dikunci dan masuk saldo mitra.` : 'Belum mulai dihitung.', `${atas}${p === D.dana.bulan ? `<p class="bantu">Usulan ${rpx(u.nominal)}, ${u.persen}% dari langganan ${bulanBatch(u.bulan)} (${rpx(u.masuk)}).</p>` : ''}${nanti.length ? facts(nanti.map(x => [`<button type="button" class="link" data-do="open:form:dana:${x.periode}">${bulanBatch(x.periode)}</button>`, x.nominal == null ? 'belum diisi' : rpx(x.nominal)])) : ''}`, tombolDua(B(isi_ == null ? 'Isi dana' : 'Ubah dana', 'open:form:dana:' + p, isi_ == null ? 'main' : '') + B('Bulan berikutnya', 'open:form:dana:' + geserBulan(nanti.at(-1)?.periode ?? p, 1))), k ? '' : 'w6'),
    ...(k ? [sec('Riset', 'Perkiraan bulan ini.', isiBagian(k.r, 1), '', 'w6'), sec('Artikel', 'Perkiraan bulan ini.', isiBagian(k.a, 1), '', 'w6'), sec('Tulisan yang dibaca bulan ini', `Paling banyak ${d.setelan.batas}% dari dana jenisnya buat satu tulisan.`, daftar('danakini'))] : []),
    sec('Bulan yang sudah ditutup', 'Angkanya terkunci.', daftar('danalalu')));
}
const statistikPenulis = () => {
  const r = rng(), au = D.authors.map(n => { const own = D.contents.filter(c => c.author === n); return { n, v: sum(own, c => D.views(c, r.a, r.b)), k: own.filter(c => c.day >= r.a && c.day <= r.b).length }; }).sort((a, b) => b.v - a.v), tot = sum(au, a => a.v);
  return grid(sec('Tayangan per penulis', `${nf(tot)} tayangan, ${r.label}. Cuma statistik. Dana pembaca menghitung orangnya, bukan tayangannya.`, `<div class="bars wide">${au.map(a => bar(a.n, pc(a.v / (tot || 1)), a.v / (tot || 1), { full: 1, do: 'author:' + a.n, extra: `${nf(a.k)} terbit` })).join('') || empty('Belum ada tayangan', 'Pilih periode yang lebih panjang.')}</div>`, rangeBtn(), 'w7'),
    sec('Honor dengan cara lama', 'Pembagian budget menurut tayangan, sebelum pedoman ini. Cuma riwayat.', honorK().lama.length ? honorK().lama.map(p => `<h3>${BLNP[p.bl - 1]} ${p.th}, ${rpx(p.total)}</h3>${facts((p.rows || []).map(x => [esc(x.name || x.nama || 'Mitra'), rpx(p.total * (x.persen || 0))]))}`).join('') : empty('Belum ada', 'Nggak ada bulan yang disetujui dengan cara lama.'), '', 'w5'));
};
const alamatRekap = p => `${RUTE.data.replace(/data$/, '')}honor/rekap/${p}`;
if (PEDOMAN) KEL.honor = {
  label: 'Honor Mitra', ket: 'Honor mutu sekali per tulisan, dana pembaca tiap bulan, dan pencairannya di akhir bulan.',
  judul: () => { const s = honorK().batch.filter(b => b.status === 'siap'), n = daftarNilai().filter(menungguNilai).length; return s.length ? `${rpx(sum(s, b => b.total))} siap ditransfer ke ${s.length} mitra` : n ? `${n} tulisan mitra perlu dinilai` : 'Semua honor sudah beres'; },
  alat: () => { const p = honorK().batch[0]?.periode; return (p ? keluar(alamatRekap(p), ic('doc') + `Rekap ${bulanBatch(p)}`) : '') + csvBtn('honor'); },
  angka: () => { const m = honorK().mitra, s = f => sum(m, x => f(x.r) + f(x.a)); return [['Perlu dinilai', nf(daftarNilai().filter(menungguNilai).length), 'target keputusan 3 hari kerja', 'kelola-honor-nilai'], ['Saldo berjalan', rp(s(x => x.saldo)), 'belum cukup atau bulannya belum selesai'], ['Siap ditransfer', rp(s(x => x.siap)), 'paling lambat 7 hari kerja setelah akhir bulan', 'kelola-honor-batch'], ['Sudah dibayar', rp(s(x => x.dibayar)), 'sejak pedoman ini dipakai']]; },
  atas: () => D.dana.mulai ? '' : `<div class="kabar">${ic('need')}<span><b>Honor yang baru belum berlaku.</b> Sampai bulan mulainya diisi, riset memakai pedoman lama, artikel belum dinilai, dan belum ada dana pembaca. Isi setelah mitra diberi tahu.</span>${B('Isi bulan mulai', 'open:form:honormulai')}</div>`,
  bagian: () => ({
    mitra: { l: 'Saldo mitra', isi: () => grid(polos(daftar('honormitra'))) },
    nilai: { l: 'Nilai tulisan', isi: () => grid(polos(daftar('honornilai'))) },
    batch: { l: 'Pencairan', isi: () => grid(polos(daftar('honorbatch') + `<p class="bantu">Batch bulan yang sudah selesai dibuat otomatis tiap malam. <button type="button" class="link" data-do="honortutup">Buat sekarang</button></p>`)) },
    dana: { l: 'Dana pembaca', isi: halamanDana },
    aturan: { l: 'Aturan', isi: () => grid(kartuAturan('r', ''), kartuAturan('a', ''), kartuSetelanDana(''), sec('Riwayat perubahan', 'Siapa mengubah apa, dan alasannya.', daftar('honorcatatan'))) },
    tayangan: { l: 'Tayangan', isi: statistikPenulis },
  }),
};

/* ---------- Form ---------- */
const alasanWajib = (l = 'Alasan', p) => ({ k: 'alasan', l, t: 'area', r: 3, w: 1, max: 1000, p });
const ambilNilai = r => nilaiTulis(r), takAda = () => {};
F.honortolak = { judul: () => 'Tolak tulisan', ambil: ambilNilai, pesan: n => `Penulisnya dikirimi email berisi alasan ini. “${esc(n.judul)}” nggak dibayar.`, tombol: 'Tolak', isi: [alasanWajib('Alasan yang bisa ditindaklanjuti')], simpan: (v, n) => ({ nama: 'nilai.tolak', data: { ...kirimanNilai(n.id).data, alasan_tolak: v.alasan }, pesan: `“${n.judul}” ditolak`, jenis: 'Honor', fn: lupaDraf(n.id) }) };
F.honorbuka = { judul: () => 'Buka penolakan', ambil: ambilNilai, tombol: 'Buka lagi', isi: [alasanWajib()], simpan: (v, n) => ({ nama: 'nilai.buka', data: { id: n.no, alasan: v.alasan }, pesan: `Penolakan “${n.judul}” dibuka lagi`, jenis: 'Honor', fn: takAda }) };
F.honorkhusus = { judul: n => n.khusus ? 'Lepas tarif brief khusus' : 'Brief khusus', ambil: ambilNilai, pesan: n => n.khusus ? 'Laporannya kembali memakai honor biasa dan ikut dana pembaca.' : `Honornya tetap ${rpx(aturanNo(n.aturan).khusus)}, dan laporannya nggak ikut dana pembaca. Cuma buat brief yang disepakati sebelum naskahnya dikirim, dan nggak bisa dipakai buat menurunkan honor riset penuh.`, tombol: n => n.khusus ? 'Lepas' : 'Pasang', isi: n => [!n.khusus && { k: 'tanggal', l: 'Tanggal disepakati', t: 'date', w: 1 }, { k: 'catatan', l: 'Catatan kesepakatan', t: 'area', r: 3, w: 1, max: 400 }], simpan: (v, n) => ({ nama: 'nilai.khusus', data: { id: n.id, pasang: !n.khusus, tanggal: v.tanggal == null ? null : iso(v.tanggal), catatan: v.catatan }, pesan: n.khusus ? 'Tarif brief khusus dilepas' : 'Tarif brief khusus dipasang', jenis: 'Honor', fn: takAda }) };
F.honorpenugasan = { judul: () => 'Tanggal penugasan', ambil: ambilNilai, pesan: n => n.aturanAsli === n.aturan ? 'Penugasan yang sudah berjalan sebelum aturan baru tetap memakai aturan sebelumnya, walaupun naskahnya baru dikirim sekarang.' : 'Laporannya kembali memakai aturan yang berlaku waktu naskahnya masuk.', tombol: n => n.aturanAsli === n.aturan ? 'Pakai aturan sebelumnya' : 'Kembalikan', isi: [alasanWajib('Keterangan', 'Contoh: ditugaskan 12 November lewat WhatsApp')], simpan: (v, n) => ({ nama: 'nilai.penugasan', data: { id: n.id, lama: n.aturanAsli === n.aturan, alasan: v.alasan }, pesan: 'Aturan honornya diganti', jenis: 'Honor', fn: takAda }) };
F.honorikut = { judul: () => 'Ikutkan ke aturan honor', ambil: ambilNilai, pesan: 'Artikel ini dinilai dan dibayar memakai aturan yang berlaku sekarang. Pakai kalau mitranya memang dijanjikan honor.', tombol: 'Ikutkan', isi: [alasanWajib()], simpan: (v, n) => ({ nama: 'nilai.ikutkan', data: { id: n.id, alasan: v.alasan }, pesan: `“${n.judul}” ikut aturan honor sekarang`, jenis: 'Honor', fn: takAda }) };
F.honorkoreksi = { judul: () => 'Koreksi honor mutu', ambil: ambilNilai, pesan: 'Koreksi dan alasannya tercatat. Tulisan yang sudah masuk batch nggak bisa dikoreksi lagi.', tombol: 'Simpan koreksi', isi: n => [...UNSUR.map(u => ({ k: u[0], l: u[1], t: 'angka', s: 1, w: 1, maks: 100, bulat: 1 })), n.tayang != null && n.tahap !== 'tayang' && { k: 'terbit', l: 'Tanggal tayang', t: 'date', s: 1, d: n.tayang }, alasanWajib()], simpan: (v, n) => ({ nama: 'nilai.koreksi', data: { ...v, id: n.no, terbit: v.terbit == null ? undefined : iso(v.terbit) }, pesan: `Honor “${n.judul}” dikoreksi`, jenis: 'Honor', fn: takAda }) };
const ambilBatch = r => honorK()?.batch.find(b => b.id === r);
F.honorbayar = { judul: () => 'Catat transfer', ambil: ambilBatch, pesan: b => `${rpx(b.total)} buat <b>${esc(b.nama)}</b>. Sistem ini nggak mengirim uang, cuma mencatat transfer yang sudah kamu lakukan.`, tombol: 'Tandai dibayar', isi: [{ k: 'tanggal', l: 'Tanggal transfer', t: 'date', w: 1, s: 1, d: () => T }, { k: 'ref', l: 'Nomor referensi', s: 1, max: 200 }, { k: 'bukti', l: 'Bukti transfer', t: 'file', accept: '.pdf,.jpg,.jpeg,.png,.webp', h: 'PDF atau gambar, paling besar 5 MB' }], cek: v => v.tanggal > T ? ['tanggal', 'Tanggalnya belum lewat'] : !v.ref && !v.bukti.length && ['ref', 'Isi nomor referensi atau lampirkan buktinya'], simpan: (v, b) => ({ nama: 'honor.bayar', data: { id: b.id, tanggal: iso(v.tanggal), ref: v.ref, bukti: v.bukti }, pesan: `Honor ${b.nama} ${bulanBatch(b.periode)} ditandai dibayar`, jenis: 'Honor', fn: takAda }) };
F.honorbatal = { judul: () => 'Batalkan tanda bayar', ambil: ambilBatch, pesan: b => `Batch ${esc(b.nama)} kembali ke Siap ditransfer. Uangnya nggak ikut bergerak.`, tombol: 'Batalkan tanda bayar', isi: [alasanWajib()], simpan: (v, b) => ({ nama: 'honor.batalbayar', data: { id: b.id, alasan: v.alasan }, pesan: `Tanda bayar ${b.nama} dicabut`, jenis: 'Honor', fn: takAda }) };
const pilihBulan = (dari, n) => Array.from({ length: n }, (_, i) => geserBulan(dari, i)).map(p => [p, bulanBatch(p)]);
F.honormulai = { judul: () => 'Bulan mulai', pesan: 'Mulai tanggal 1 bulan ini, naskah yang masuk memakai honor mutu yang baru dan dana pembaca mulai dihitung. Isi setelah mitra diberi tahu. Setelah bulannya berjalan, nggak bisa diganti lagi.', isi: () => [{ k: 'bulan', l: 'Mulai berlaku', t: 'select', d: D.dana.mulai ?? '', o: [['', 'Belum ditentukan'], ...pilihBulan(geserBulan(D.dana.bulan, 1), 12)] }], simpan: v => ({ nama: 'honor.mulai', data: { bulan: v.bulan || null }, pesan: v.bulan ? `Honor yang baru mulai ${bulanBatch(v.bulan)}` : 'Bulan mulai dikosongkan', jenis: 'Honor', fn: takAda }) };
const danaBulan = p => { const d = honorK()?.dana; return d && (d.kini?.periode === p ? d.kini.nominal : d.nanti.find(x => x.periode === p)?.nominal ?? null); };
F.dana = {
  judul: x => `Dana pembaca ${bulanBatch(x.id)}`, ambil: p => /^20\d\d-\d\d$/.test(p) ? { id: p, nominal: danaBulan(p) } : null,
  pesan: x => { const u = honorK()?.dana.usulan; return `${u && x.id === D.dana.bulan ? `Usulannya <b>${rpx(u.nominal)}</b>, ${u.persen}% dari langganan ${bulanBatch(u.bulan)} (${rpx(u.masuk)}). ` : ''}Dikosongkan berarti bulan itu nggak ada honor pembaca. Rp0 berarti cuma sisa bulan sebelumnya yang dibagi. Setelah bulannya selesai, angkanya terkunci.`; },
  isi: x => [{ k: 'nominal', l: 'Dana sebulan', t: 'uang', s: 1, bulat: 1, maks: 1e9 }, ...(x.nominal == null ? [] : [{ ...alasanWajib('Alasan diubah'), max: 500 }])],
  simpan: (v, x) => ({ nama: 'dana.isi', data: { periode: x.id, nominal: v.nominal ?? null, alasan: v.alasan || null }, pesan: v.nominal == null ? `Dana pembaca ${bulanBatch(x.id)} dikosongkan` : `Dana pembaca ${bulanBatch(x.id)} ${rpx(v.nominal)}`, jenis: 'Honor', fn: takAda }),
};
F.danakoreksi = { judul: () => 'Koreksi pembaca', ambil: ambilNilai, pesan: n => `Pembaca “${esc(n.judul)}” di ${bulanBatch(D.dana.bulan)} menurut sistem: <b>${nf(n.kini?.sistem || 0)}</b>. Koreksi cuma bisa selama bulannya belum selesai, dan ikut mengubah bagian tulisan lain.`, tombol: 'Simpan koreksi', isi: n => [{ k: 'pembaca', l: 'Jumlah pembaca', t: 'angka', s: 1, bulat: 1, maks: 1e6, d: n.kini?.pembaca, h: 'Kosongkan buat kembali ke hitungan sistem' }, alasanWajib()], simpan: (v, n) => ({ nama: 'dana.koreksi', data: { id: n.id, pembaca: v.pembaca ?? null, alasan: v.alasan }, pesan: `Pembaca “${n.judul}” dikoreksi`, jenis: 'Honor', fn: takAda }) };
F.danasetelan = {
  judul: () => 'Setelan dana pembaca', ambil: () => { const s = honorK()?.dana.setelan; return s && { id: 'dana', porsi: s.porsi, batas: s.batas, persen: s.persen, mesinN: s.mesin[0], mesinM: s.mesin[1] }; }, pesan: 'Berlaku mulai bulan yang sedang jalan. Bulan yang sudah selesai nggak berubah.',
  isi: () => [{ k: 'porsi', l: 'Bagian riset (%)', t: 'angka', w: 1, s: 1, maks: 100, bulat: 1, h: 'Sisanya buat artikel' }, { k: 'batas', l: 'Paling banyak buat satu tulisan (%)', t: 'angka', w: 1, s: 1, min: 1, maks: 100, bulat: 1, h: 'Dari dana jenisnya' }, { k: 'persen', l: 'Usulan dana (% dari langganan bulan lalu)', t: 'angka', w: 1, s: 1, maks: 100, bulat: 1 }, { t: 'judul', l: 'Tamu dianggap mesin' }, { k: 'mesinN', l: 'Membuka berapa tulisan', t: 'angka', w: 1, s: 1, min: 3, maks: 500, bulat: 1 }, { k: 'mesinM', l: 'Dalam berapa menit', t: 'angka', w: 1, s: 1, min: 1, maks: 1440, bulat: 1 }, { ...alasanWajib(), max: 500 }],
  simpan: v => ({ nama: 'dana.setelan', data: { porsi_riset: v.porsi, batas_tulisan: v.batas, persen_usulan: v.persen, mesin_tulisan: v.mesinN, mesin_menit: v.mesinM, alasan: v.alasan }, pesan: 'Setelan dana pembaca disimpan', jenis: 'Honor', fn: takAda }),
};
F.honoraturan = {
  judul: a => `Aturan honor ${kataJenis(a.j)}`, ambil: j => { const n = D.aturanNanti[j], a = aturanNo(n ?? D.aturanKini[j]); return a && { ...a, id: a.j, nanti: n != null, ...Object.fromEntries(a.tarif.map((p, i) => ['t' + i, p.honor])), hitung: a.khususDihitung }; },
  pesan: a => a.nanti ? 'Aturan ini belum berlaku, jadi bisa langsung diubah.' : 'Yang sudah berlaku nggak ditimpa. Perubahannya cuma buat naskah yang masuk sejak tanggal mulainya, jadi kabari mitra dulu.',
  isi: a => [{ t: 'judul', l: 'Honor mutu' }, ...a.tarif.map((p, i) => ({ k: 't' + i, l: `Nilai ${p.min} ke atas`, t: 'uang', w: 1, s: 1, bulat: 1 })), { t: 'judul', l: 'Lainnya' }, { k: 'minimal', l: 'Paling rendah per tulisan', t: 'uang', w: 1, s: 1, bulat: 1 }, { k: 'ambang', l: 'Cair mulai dari berapa tulisan', t: 'angka', w: 1, s: 1, min: 1, maks: 100, bulat: 1 }, a.j === 'r' && { k: 'khusus', l: 'Tarif brief khusus', t: 'uang', w: 1, s: 1, bulat: 1 }, a.j === 'r' && { k: 'hitung', l: 'Brief khusus menambah hitungan', t: 'switch' }, !a.nanti && { k: 'mulaiBaru', l: 'Mulai berlaku', t: 'date', w: 1, s: 1 }, { ...alasanWajib(), max: 500 }],
  simpan: (v, a) => ({ nama: 'honor.aturan', data: { jenis: a.j, ambang: v.ambang, tarif: a.tarif.map((_, i) => v['t' + i]), khusus: a.j === 'r' ? v.khusus : null, khusus_dihitung: v.hitung ?? true, minimal: v.minimal, mulai: v.mulaiBaru == null ? null : iso(v.mulaiBaru), alasan: v.alasan }, pesan: `Aturan honor ${kataJenis(a.j)} diubah`, jenis: 'Honor', fn: takAda }),
};
/* Semua catatan yang diwajibkan pedoman, tanpa data rekening. Honor mutu dan tiap bulan dana pembaca punya barisnya sendiri. */
const csvHonor = () => {
  const h = i => i == null ? '' : iso(i), b = Object.fromEntries(honorK().batch.map(x => [x.id, x])), m = Object.fromEntries(honorK().mitra.map(x => [x.id, x.no])), bukti = x => x ? x.ref || (x.bukti ? 'file' : '') : '';
  const awal = n => [m[n.kunci] ?? '', n.nama, kataJenis(n.j), n.id, n.judul], url = n => n.url ? location.origin + n.url : '';
  return [['id_mitra', 'mitra', 'jenis', 'id_tulisan', 'judul', 'macam_honor', 'bulan_dana', 'nilai_mutu', 'pembaca', 'honor', 'tanggal_disetujui', 'tanggal_tayang', 'url', 'status', 'periode_batch', 'tanggal_transfer', 'bukti'],
    /* Saringan cuma dipakai kalau yang terbuka memang daftar tulisannya. Dari bagian lain semuanya ikut. */
    ...(location.hash === '#kelola-honor-nilai' ? baris('honornilai') : daftarNilai()).flatMap(n => [[...awal(n), 'mutu', '', n.kualitas ?? '', '', n.honor ?? '', h(n.setuju), h(n.tayang), url(n), TAHAP[n.tahap][0], n.periode ?? '', h(n.transfer), bukti(b[n.batch])],
      ...(n.dana || []).map(d => [...awal(n), 'dana pembaca', d.periode, '', d.pembaca, d.honor, '', h(n.tayang), url(n), KEADAAN_DANA[d.k][0].toUpperCase() + KEADAAN_DANA[d.k].slice(1), d.cair ?? '', h(b[d.batch]?.transfer), bukti(b[d.batch])])])];
};
