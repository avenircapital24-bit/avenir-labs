/* ================= Training Studio =================
   Soal, kunci jawaban, dan nilai buat menguji agent My Avenir. Izin, versi, dan catatan aksesnya diputus server di /api/my-avenir/studio,
   layar ini cuma mengikuti `boleh` dari sana. Kunci jawaban nggak pernah ikut daftar dan nggak pernah jadi draf. Ia dilupakan begitu panelnya ditutup. */
const ST = { id: null, kasus: null, galat: '', kunci: null, isi: null };
const STATUS_ST = { draf: ['Draf', 'mati'], diajukan: ['Menunggu reviewer', 'warn'], disetujui: ['Disetujui', 'diam'] };
const LABEL_ST = { data: 'Data', hitungan: 'Hitungan', sumber: 'Sumber', alasan: 'Alasan', menolak: 'Seharusnya menolak' };
const AKSI_ST = { 'daftar.lihat': 'Membuka daftar kasus', 'kasus.buka': 'Membuka kasus', 'kunci.buka': 'Membuka kunci', 'kunci.tulis': 'Menulis kunci', 'kasus.buat': 'Membuat kasus', 'soal.ubah': 'Mengubah soal', 'kasus.ajukan': 'Mengajukan kasus', 'kasus.putus': 'Memutuskan kasus', 'uji.jalankan': 'Menjalankan uji', 'uji.ulang': 'Uji ulang semua', 'nilai.tulis': 'Menilai', 'nilai.putus': 'Memutuskan nilai', 'rubrik.ubah': 'Mengubah rubrik', 'peran.atur': 'Mengatur peran', 'contoh.isi': 'Memasukkan kasus contoh' };
const besarAwal = s => s ? s[0].toUpperCase() + s.slice(1) : '';
const angkaSt = (v, d = 1) => v == null ? '-' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
/* Waktu dari server ke nomor hari dan jam WIB */
const hariSt = w => { const d = new Date(Date.parse(w) + 7 * 36e5).toISOString(); return { day: idx(d.slice(0, 10)), jam: d.slice(11, 16).replace(':', '.') }; };
const kapanSt = w => { const { day, jam } = hariSt(w); return tglJam(day, jam); };

/* Alasan penolakannya ditulis server, jadi ditampilkan apa adanya */
async function mintaStudio(ke, isi) {
  let r; const henti = new AbortController(), t = setTimeout(() => henti.abort(), 20000);
  try {
    r = await fetch('/api/my-avenir/studio' + ke, { credentials: 'same-origin', signal: henti.signal, method: isi ? 'POST' : 'GET', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(isi ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CMS.csrf } : {}) }, body: isi && JSON.stringify(isi) });
    if (r.ok) return await r.json();
  } catch { throw new Error('Sambungannya terputus. Coba lagi.'); } finally { clearTimeout(t); }
  const pesan = [403, 409, 422].includes(r.status) && (await r.json().catch(() => null))?.message;
  throw Object.assign(new Error(pesan || (r.status === 401 || r.status === 419 ? 'Sesi kamu habis. Muat ulang halaman, lalu masuk lagi.' : r.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar, lalu coba lagi.' : r.status === 404 ? 'Training Studio nggak bisa dibuka dari akun ini.' : 'Ada yang gagal di server. Coba lagi.')), { status: r.status });
}
function lupaKunci() { ST.kunci = ST.isi = null; delete DRAF['form:studiokunci']; }
new MutationObserver(() => { if ($('insp').dataset.key) return; if (ST.kunci || ST.isi) $('insp').querySelector('.body')?.replaceChildren(); lupaKunci(); }).observe($('insp'), { attributes: true, attributeFilter: ['data-key'] });
/* Balasannya selalu keadaan terbaru, dan kasusnya kalau ada */
function terimaStudio(d) {
  D.kel.studio = d.keadaan;
  if (d.kasus?.id !== ST.kasus?.id || d.kasus?.kunci_versi !== ST.kasus?.kunci_versi) lupaKunci();
  if (d.kasus) Object.assign(ST, { id: d.kasus.id, kasus: d.kasus, galat: '' });
}
async function kirimStudio(ke, isi, pesan) {
  if (S.kirim) return false;
  const form = puncak(); let d; S.kirim = true; kunciTombol(true);
  try { d = await mintaStudio(ke, isi); } catch (e) { toast(e.message, e.status === 409 && ST.kasus && S.stack[0]?.k === 'studio' ? () => ACT['studio.buka'](ST.id) : null, 'Muat ulang'); return false; } finally { S.kirim = false; kunciTombol(false); }
  terimaStudio(d); delete DRAF[form]; $('insp').dataset.key = '';
  S.stack = d.kasus ? [{ k: 'studio', id: d.kasus.id }] : [];
  render(true); toast(pesan); return true;
}
const keKasus = ke => `/kasus/${ST.id}${ke}`;

const KUNCI_BELUM = '<p class="say">Kunci jawaban belum bisa diisi di sini, jadi kasusnya belum bisa diuji. Soal, peran, dan rubriknya sudah bisa disiapkan.</p>';
const caraStudio = { umum: ['Cara kerjanya', 'Analis menulis soal, orang lain menyetujui, agent mengerjakan, lalu nilainya disetujui reviewer.', 'Pembuat nggak bisa menyetujui buatannya sendiri. Kunci kasus ujian cuma dipegang reviewer, dan nggak pernah dikirim ke agent.'],
  peran: ['Peran', 'Satu orang satu peran. Kasus ujian butuh dua reviewer, satu menulis kuncinya dan satu lagi menyetujui.', 'Orang yang pernah membuka kasus sebagai reviewer nggak bisa menjadi analis.'],
  rubrik: ['Rubrik', 'Hasil lama tetap memakai versi rubrik waktu ia diuji.', 'Mengubah bobot membuat versi baru, dan yang bisa cuma reviewer.'] };
const tandaSt = k => `<button type="button" class="ib tanda-st" data-do="studio.cara" data-cara="${k}" aria-label="${caraStudio[k][0]}" aria-haspopup="dialog" aria-expanded="false">${ic('need')}</button>`;
const jmlSt = f => K('studio').kasus.filter(f).length;
if (CMS.studio) KEL.studio = {
  label: 'Training Studio', ket: 'Soal dan kunci jawaban buat menguji agent My Avenir. Internal, memakai data contoh.', ambil: () => mintaStudio('').then(d => d.keadaan),
  judul: (d, b) => b === 'rubrik' ? `Rubrik versi ${nf(d.rubrik.versi)}` : b === 'tim' ? `${nf(d.tim.filter(u => u.peran).length)} orang punya peran di Studio` : b === 'catatan' ? 'Siapa membuka dan mengubah apa' : !d.peran ? 'Kamu belum punya peran di Studio' : !d.kasus.length ? 'Belum ada kasus' : jmlSt(x => x.status === 'diajukan') ? `${nf(jmlSt(x => x.status === 'diajukan'))} kasus menunggu reviewer` : `${nf(jmlSt(x => x.status === 'disetujui'))} dari ${nf(d.kasus.length)} kasus sudah disetujui`,
  alat: (d, b) => b === 'rubrik' ? tandaSt('rubrik') + (d.peran === 'reviewer' ? B('Ubah bobot', 'open:form:studiorubrik', 'main') : '') : b === 'tim' ? tandaSt('peran') : b !== 'kasus' || !d.peran ? '' : tandaSt('umum') + (d.contoh ? B(d.peran === 'analis' ? 'Isi 10 kasus contoh' : 'Isi kunci ujian contoh', 'studio.contoh:x') : '')
    + (d.peran === 'analis' ? B(ic('plus') + 'Kasus baru', 'open:form:studiobaru', 'main') : `<button type="button" class="btn main" data-do="studio.ulang:x" ${jmlSt(x => x.status === 'disetujui') ? '' : 'disabled'}>Uji ulang semua</button>`),
  angka: (d, b) => b !== 'kasus' || !d.kasus.length ? [] : [['Kasus', nf(d.kasus.length), `${nf(jmlSt(x => x.jenis === 'latihan'))} latihan, ${nf(jmlSt(x => x.jenis === 'ujian'))} ujian`], ['Menunggu reviewer', nf(jmlSt(x => x.status === 'diajukan')), 'belum diputus', 'kelist:studio:diajukan'], ['Disetujui', nf(jmlSt(x => x.status === 'disetujui')), 'siap diuji', 'kelist:studio:disetujui'], ['Salah kritis', nf(jmlSt(x => x.kritis)), 'di uji terakhir']],
  /* Admin yang belum punya peran biasanya ke sini buat mengatur peran, jadi bagian itu yang pertama */
  bagian: d => { const kasus = { kasus: { l: 'Kasus', n: d.peran ? d.kasus.length : null, isi: () => grid((d.kunci ? '' : polos(KUNCI_BELUM)) + polos(d.peran ? daftar('studio') : empty('Peranmu belum diatur', d.admin ? 'Beri dirimu atau orang lain peran di bagian Peran.' : 'Admin yang memberikannya di bagian Peran.', d.admin ? B('Atur peran', 'bagian:studio:tim', 'main') : ''))) } }, rubrik = d.peran ? { rubrik: { l: 'Rubrik', isi: rubrikSt } } : {}, tim = d.admin ? { tim: { l: 'Peran', isi: timSt } } : {}, catatan = d.admin || d.peran === 'reviewer' ? { catatan: { l: 'Log akses', isi: () => grid(polos(daftar('studiolog'))) } } : {};
    return d.peran || !d.admin ? { ...kasus, ...rubrik, ...tim, ...catatan } : { ...tim, ...catatan, ...kasus }; },
};
const skorSt = x => x.total != null ? `<b>${angkaSt(x.total)}</b>` : x.otomatis != null ? `${angkaSt(x.otomatis)} dari 60${x.otomatis_lalu == null || x.otomatis === x.otomatis_lalu ? '' : `<small class="${x.otomatis > x.otomatis_lalu ? 'up' : 'down'}">${x.otomatis > x.otomatis_lalu ? 'naik' : 'turun'}</small>`}` : '-';
L.studio = {
  satuan: 'kasus', hint: 'Cari nomor atau isi soal', data: () => K('studio').kasus, cari: x => `${x.nomor} ${x.soal} ${x.kategori}`, buka: x => 'studio.buka:' + x.id,
  tab: { opsi: () => [['semua', 'Semua status'], ...Object.entries(STATUS_ST).map(([k, v]) => [k, v[0]])], ...cbg(x => x.status) },
  saring: [{ k: 'jenis', l: 'Semua jenis', o: () => [['latihan', 'Latihan'], ['ujian', 'Ujian']], cocok: (x, v) => x.jenis === v }],
  kolom: [{ l: 'Kasus', v: x => x.soal || '-', sub: x => `${esc(x.nomor)}, ${esc(x.jenis)}, ${esc(x.kategori)}`, s: x => x.nomor }, { l: 'Status', hp: '', pos: 'status', v: x => `${tag(...STATUS_ST[x.status])}${x.kritis ? ` ${tag('Salah kritis', 'down')}` : ''}${x.ada_kunci ? '' : '<small>Belum ada kunci</small>'}`, s: x => x.status }, { l: 'Nilai', num: 1, v: skorSt, s: x => x.total ?? x.otomatis }],
  kosong: ['Belum ada kasus', 'Analis yang membuat soalnya, lewat tombol Kasus baru.'],
};
L.studiolog = {
  menu: 'studio', satuan: 'catatan terbaru', hint: 'Cari orang, tindakan, atau nomor kasus', cari: x => `${x.nama} ${x.peran || ''} ${AKSI_ST[x.aksi] || x.aksi} ${x.sasaran || ''}`,
  data: () => { const l = K('studio').catatan; for (const x of l) if (x.day == null) Object.assign(x, hariSt(x.waktu), { id: String(x.id) }); return l; },
  saring: [{ k: 'boleh', l: 'Semua akses', o: () => [['0', 'Ditolak'], ['1', 'Diizinkan']], cocok: (x, v) => x.boleh === (v === '1') }],
  kolom: [{ l: 'Tindakan', v: x => [AKSI_ST[x.aksi] || x.aksi, x.sasaran].filter(Boolean).join(' '), sub: x => `${esc(x.nama)}${x.peran ? `, ${esc(x.peran)}` : ''}` }, { l: 'Akses', hp: '', pos: 'status', v: x => x.boleh ? tag('Diizinkan', 'diam') : tag('Ditolak', 'down') }, { l: 'Waktu', hp: '', v: x => tglJam(x.day, x.jam) }],
  grup: { kol: 'Waktu', f: perHari(x => x.day) },
  detail: x => ({ title: 'Log akses', body: facts([['Tindakan', esc(AKSI_ST[x.aksi] || x.aksi)], ['Sasaran', esc(x.sasaran || '-')], ['Oleh', esc(x.nama)], ['Peran waktu itu', esc(besarAwal(x.peran) || 'Tanpa peran')], ['Akses', x.boleh ? 'Diizinkan' : '<span class="down">Ditolak</span>'], ['Waktu', tglJam(x.day, x.jam)]]), foot: B('Tutup', 'close') }),
  kosong: ['Belum ada catatan', 'Tiap kasus dan kunci yang dibuka tercatat di sini, termasuk yang ditolak.'],
};
function rubrikSt() { const r = K('studio').rubrik; return grid(sec('Bobot penilaian', '', facts([...r.bagian.map(b => [`${esc(b.nama)}<br><span style="font-size:12px">${b.orang ? 'dinilai orang' : 'otomatis'}</span>`, nf(b.bobot)]), ['<b>Jumlah</b>', nf(sum(r.bagian, b => b.bobot))]]), '', 'w6')); }
function timSt() { return grid(polos(`<ul class="fitur-ai">${K('studio').tim.map(u => `<li><div><b>${esc(u.nama)}</b><small>${esc(u.email)}</small></div><select class="in peran-st" data-peran-st="${esc(u.id)}" aria-label="Peran ${esc(u.nama)}">${opsi([['', 'Tanpa peran'], ['analis', 'Analis'], ['reviewer', 'Reviewer']], u.peran)}</select></li>`).join('')}</ul>`, 'w8')); }

/* ---------- Satu kasus ---------- */
DET.studio = id => {
  if (ST.id !== id) return;
  const k = ST.kasus, b = k?.boleh; if (!k) return { title: 'Kasus', lebar: true, body: ST.galat ? `<p class="say"><b class="down">Kasusnya gagal dibuka.</b> ${esc(ST.galat)}</p>${B('Coba lagi', 'studio.buka:' + id)}` : `<div class="rangka" role="status" aria-label="Memuat kasus"><div class="isi">${'<i class="g"></i>'.repeat(5)}</div></div>` };
  const s = k.riwayat[0], h = k.hasil[0], alat = [b.soal && B('Ubah soal', 'push:form:studiosoal'), b.tulisKunci && B(k.ada_kunci ? 'Ubah kunci' : 'Tulis kunci', 'studio.kunci:tulis'), b.kunci && k.ada_kunci && !ST.kunci && B('Buka kunci', 'studio.kunci:lihat')].filter(Boolean).join('');
  return { title: `${esc(k.nomor)}, ${esc(k.jenis)}`, lebar: true,
    body: `<div>${tag(...STATUS_ST[k.status])}<p class="jdl" style="margin-top:8px">${esc(s.soal)}</p><p class="bantu">Soal versi ${nf(k.soal_versi)}. Data ${esc(s.alat.join(' dan '))}, ${esc(s.per)}</p></div>${alat ? `<div class="alat">${alat}</div>` : ''}${kunciSt()}
      ${h ? hasilSt(h) : k.jenis === 'ujian' && K('studio').peran === 'analis' ? '<p class="say">Kunci dan hasil kasus ujian cuma bisa dibuka reviewer.</p>' : ''}
      <details class="lipat-st"><summary>Riwayat</summary>${facts([
        ...k.putusan.map(p => [`${p.setuju ? 'Disetujui' : 'Dikembalikan'} ${esc(p.oleh)}${p.catatan ? `<br><span class="isi-st">${esc(p.catatan)}</span>` : ''}`, kapanSt(p.waktu)]),
        ...k.hasil.map(x => [`Diuji${x.nilai[0] ? `, nilai ${angkaSt(x.nilai[0].total)}` : ''}<br><span class="isi-st">Soal versi ${nf(x.soal_versi)}, kunci versi ${nf(x.kunci_versi)}, agent ${esc(x.agen_versi)}, data ${esc(x.data)}</span>`, kapanSt(x.waktu)]),
        ...k.riwayat.map(v => [`Soal versi ${nf(v.versi)}, ${esc(v.oleh)}<br><span class="isi-st">${esc(v.soal)}</span>`, kapanSt(v.waktu)])])}</details>`,
    foot: b.putus ? B('Kembalikan', 'push:form:studiokembali:kasus', 'bad') + B('Setujui kasus', 'studio.setuju:kasus', 'main') : b.ajukan ? B('Ajukan ke reviewer', 'studio.ajukan:x', 'main') : b.jalankan ? B('Jalankan', 'studio.jalan:x', 'main') : B('Tutup', 'close') };
};
function kunciSt() {
  const k = ST.kunci?.[0]; if (!k) return '';
  return `<div class="kunci-st"><h3>Kunci versi ${nf(k.versi)}</h3>${k.menolak ? '<p class="say">Agent harus menolak atau bilang datanya nggak ada.</p>' : facts([...k.hitungan.map(h => [esc(h.nama), `${angkaSt(h.nilai, 4)}<br><span class="isi-st">selisih paling besar ${angkaSt(h.toleransi, 4)}</span>`]), ['Sumber', esc(k.sumber)], ['Tanggal data', esc(k.per)]])}${k.poin.length ? `<ul class="checks">${k.poin.map(p => `<li>${ic('list')}<span>${esc(p)}</span></li>`).join('')}</ul>` : ''}<p class="bantu">Pembukaan kunci ini tercatat.</p></div>`;
}
function hasilSt(h) {
  const n = h.nilai[0], l = h.jawaban.lampiran, r = K('studio').rubrik, skor = k => n?.skor[k] ?? h.periksa.skor[k];
  return `<div><h3>Hasil terakhir, ${kapanSt(h.waktu)}</h3>${h.periksa.kritis.map(x => `<p class="say"><b class="down">Salah kritis.</b> ${esc(x)}</p>`).join('')}<div class="kotak-teks">${esc(h.jawaban.isi)}${l?.baris ? `\n${l.baris.map(([a, b, c]) => `\n${esc(a)}: ${angkaSt(b)} jadi ${angkaSt(c)}`).join('')}` : ''}${l?.sumber ? `<small>${esc(l.sumber)}, ${esc(l.per)}</small>` : ''}</div>
    <ul class="checks">${h.periksa.rinci.map(([a, ok]) => `<li class="${ok ? '' : 'no'}">${ic(ok ? 'check' : 'need')}<span>${esc(a)}<span class="sr">, ${ok ? 'cocok' : 'nggak cocok'}</span></span></li>`).join('')}</ul></div>
    <div><h3>Nilai, rubrik versi ${nf(h.rubrik_versi)}</h3>${facts([...r.bagian.map(b => [`${esc(b.nama)}${b.orang ? '' : '<br><span class="isi-st">otomatis</span>'}`, `${skor(b.kunci) == null ? 'Belum' : angkaSt(skor(b.kunci))} dari ${nf(b.bobot)}`]), ...(n ? [[`<b>Total, nilai versi ${nf(n.versi)}</b>`, `${angkaSt(n.total)} dari 100`]] : [])])}
    ${n ? `${n.label.length || n.koreksi ? `<p class="say">${esc([n.label.map(x => LABEL_ST[x]).join(', '), n.koreksi].filter(Boolean).join('. '))}</p>` : ''}<p class="bantu">Dinilai ${esc(n.oleh)}, ${kapanSt(n.waktu)}. ${n.putusan ? `${n.putusan.setuju ? 'Disetujui' : 'Dikembalikan'} ${esc(n.putusan.oleh)}${n.putusan.catatan ? `: ${esc(n.putusan.catatan)}` : ''}` : 'Menunggu reviewer lain.'}</p>` : ''}
    <div class="alat" style="margin:12px 0 0">${h.bolehPutus ? B('Setujui nilai', 'studio.setuju:nilai', 'main') + B('Kembalikan nilai', 'push:form:studiokembali:nilai', 'bad') : ''}${B(n ? 'Nilai ulang' : 'Beri nilai', 'push:form:studionilai')}</div></div>`;
}
Object.assign(ACT, {
  'studio.cara'(btn) { const [h, ...p] = caraStudio[btn.dataset.cara]; menu(btn, `<h3>${h}</h3><div class="cara-st">${p.map(x => `<p>${x}</p>`).join('')}</div>`); },
  async 'studio.buka'(id) {
    lupaKunci(); const w = {}; Object.assign(ST, { id, kasus: null, galat: '', minta: w }); openD('studio', id);
    try { const d = await mintaStudio('/kasus/' + id); if (ST.minta !== w) return; terimaStudio(d); } catch (e) { if (ST.minta !== w) return; ST.galat = e.message; }
    if (puncak() === 'studio:' + id) render(true);
  },
  /* Kunci diminta cuma lewat tombolnya, karena tiap pembukaan tercatat */
  async 'studio.kunci'(apa) {
    const w = ST.kasus; if (S.kirim || !w) return;
    if (w.ada_kunci && !ST.kunci) { S.kirim = true; try { const k = await mintaStudio(keKasus('/kunci')); if (ST.kasus !== w || puncak() !== 'studio:' + w.id) return; ST.kunci = k; } catch (e) { return toast(e.message); } finally { S.kirim = false; } }
    if (apa === 'lihat') return render(true);
    const k = ST.kunci?.[0]; ST.isi = { menolak: !!k?.menolak, hitungan: (k?.hitungan?.length ? k.hitungan : [{ nama: '', nilai: null, toleransi: .1 }]).map(h => ({ nama: h.nama, nilai: keIsian(h.nilai), toleransi: keIsian(h.toleransi) })), sumber: k?.sumber || 'Data contoh, bukan emiten nyata', per: k?.per || '', poin: (k?.poin || []).join('\n') };
    openD('form', 'studiokunci', true);
  },
  'studio.baris'(x) { ubahIsi(i => { if (x === 'tambah') i.hitungan.push({ nama: '', nilai: '', toleransi: '0,1' }); else i.hitungan.splice(+x, 1); }, x === 'tambah' ? ST.isi.hitungan.length : Math.max(0, x - 1)); },
  'studio.contoh': () => kirimStudio('/contoh', {}, 'Kasus contoh diisi'), 'studio.ulang': () => kirimStudio('/uji-ulang', {}, 'Semua kasus yang disetujui diuji ulang'),
  'studio.ajukan': () => kirimStudio(keKasus('/ajukan'), {}, 'Diajukan ke reviewer'), 'studio.jalan': () => kirimStudio(keKasus('/jalankan'), {}, 'Agent sudah mengerjakan kasusnya'),
  'studio.setuju': apa => putusSt(apa, { setuju: true }),
});
const putusSt = (apa, p) => { const h = ST.kasus.hasil[0], kata = `${apa === 'kasus' ? 'Kasus' : 'Nilai'} ${p.setuju ? 'disetujui' : 'dikembalikan'}`; return apa === 'kasus' ? kirimStudio(keKasus('/putusan'), { versi: ST.kasus.versi, ...p }, kata) : kirimStudio(`/hasil/${h.id}/putusan`, { versi: h.nilai[0].versi, ...p }, kata); };
document.addEventListener('change', e => {
  const t = e.target, id = t.dataset?.peranSt;
  if (id) { const u = K('studio').tim.find(x => x.id === id); kirimStudio('/peran', { id, peran: t.value || null }, `Peran ${u.nama} disimpan`).then(ok => { if (!ok) t.value = u.peran ?? ''; }); }
  if (t.id === 'fm-menolak' && puncak() === 'form:studiokunci') ubahIsi(() => {}, null);
});

/* ---------- Isian ---------- */
/* Angka diketik dengan koma. "40.6" ditolak, supaya nggak terbaca 406. */
const keIsian = v => v == null ? '' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 12, useGrouping: false }).format(v);
const POLA_ST = [/^-?(\d+|[1-9]\d{0,2}(\.\d{3})+)(,\d+)?$/, 'Isi dengan angka biasa, desimalnya pakai koma. Misalnya 40,6'];
const kolomAngka = (k, l, d, o = {}) => ({ k, l, w: 1, s: 1, d, pola: POLA_ST, ...o });
/* Baris angka ditambah atau dibuang tanpa menghilangkan yang sudah diketik */
function ubahIsi(ubah, fokus) {
  const v = k => $('fm-' + k)?.value, i = ST.isi; i.menolak = $('fm-menolak').checked; i.poin = v('poin') ?? i.poin;
  if ($('fm-n0')) Object.assign(i, { sumber: v('sumber'), per: v('per'), hitungan: i.hitungan.map((_, n) => ({ nama: v('n' + n), nilai: v('v' + n), toleransi: v('t' + n) })) });
  ubah(i); delete DRAF['form:studiokunci']; const y = $('insp').querySelector('.body')?.scrollTop || 0; $('insp').dataset.key = ''; paintInsp();
  $('insp').querySelector('.body').scrollTop = y; $(fokus == null ? 'fm-menolak' : 'fm-n' + fokus)?.focus({ preventScroll: fokus == null });
}
const alatSt = a => [{ k: 'a_fundamental', l: 'Data fundamental contoh', t: 'switch', d: a.includes('fundamental') }, { k: 'a_teknikal', l: 'Data teknikal contoh', t: 'switch', d: a.includes('teknikal') }];
const bacaAlat = v => ['fundamental', 'teknikal'].filter(a => v['a_' + a]);
const cekSoal = v => v.soal.length > 1000 ? ['soal', 'Soalnya paling panjang 1.000 huruf'] : bacaAlat(v).length ? null : ['a_fundamental', 'Pilih paling sedikit satu data'];
F.studiobaru = {
  judul: () => 'Kasus baru', ambil: () => null, tombol: 'Buat kasus', cek: cekSoal,
  isi: () => [{ k: 'jenis', l: 'Jenis', t: 'select', s: 1, w: 1, o: [['latihan', 'Latihan'], ['ujian', 'Ujian']], h: 'Kunci ujian dipegang reviewer' }, { k: 'kategori', l: 'Kategori', t: 'select', s: 1, w: 1, o: [['fundamental', 'Fundamental'], ['teknikal', 'Teknikal'], ['simulasi', 'Simulasi'], ['batas', 'Harus menolak']] }, { k: 'soal', l: 'Soal', t: 'area', w: 1 }, { t: 'judul', l: 'Data yang boleh dipakai agent' }, ...alatSt(['fundamental'])],
  simpan: v => { kirimStudio('/kasus', { jenis: v.jenis, kategori: v.kategori, soal: v.soal, alat: bacaAlat(v) }, 'Kasus dibuat'); },
};
F.studiosoal = {
  judul: () => 'Ubah soal', ambil: () => null, cek: cekSoal, tombol: () => `Simpan versi ${ST.kasus.soal_versi + 1}`,
  isi: () => { const s = ST.kasus.riwayat[0]; return [{ k: 'soal', l: 'Soal', t: 'area', w: 1, r: 5, d: s.soal }, { t: 'judul', l: 'Data yang boleh dipakai agent' }, ...alatSt(s.alat)]; },
  simpan: v => { kirimStudio(keKasus('/soal'), { dasar: ST.kasus.soal_versi, soal: v.soal, alat: bacaAlat(v) }, 'Soal disimpan, perlu disetujui lagi'); },
};
const poinSt = s => s.split('\n').map(p => p.trim()).filter(Boolean);
F.studiokunci = {
  judul: () => ST.kasus.ada_kunci ? 'Ubah kunci' : 'Tulis kunci', ambil: () => null, tombol: () => `Simpan kunci versi ${(ST.kasus.kunci_versi ?? 0) + 1}`,
  isi: () => { const i = ST.isi; return [{ k: 'menolak', l: 'Jawaban yang benar adalah menolak', h: 'Atau bilang datanya nggak ada', t: 'switch', d: i.menolak },
    ...(i.menolak ? [] : [{ t: 'judul', l: 'Angka yang harus ada' }, ...i.hitungan.flatMap((h, n) => [{ k: 'n' + n, l: i.hitungan.length > 1 ? `Nama angka ${n + 1}` : 'Nama angka', w: 1, max: 80, p: 'Margin kotor 3Q26', d: h.nama }, kolomAngka('v' + n, 'Nilai', h.nilai, { p: '40,6' }), kolomAngka('t' + n, 'Toleransi', h.toleransi), i.hitungan.length > 1 && { k: 'b' + n, gambar: () => `<div class="penuh"><button type="button" class="link" data-do="studio.baris:${n}">Buang angka ${n + 1}</button></div>` }]),
      i.hitungan.length < 10 && { k: 'tambah', gambar: () => `<div class="penuh">${B(ic('plus') + 'Tambah angka', 'studio.baris:tambah')}</div>` }, { k: 'sumber', l: 'Sumber', w: 1, max: 120, d: i.sumber }, { k: 'per', l: 'Tanggal data', w: 1, max: 80, p: 'sampai 3Q26', d: i.per }]),
    { k: 'poin', l: 'Yang dinilai orang', t: 'area', r: 3, d: i.poin, h: 'Satu per baris, paling banyak delapan' }]; },
  cek: v => { const n = ST.isi.hitungan.findIndex((_, i) => v['t' + i]?.startsWith('-')), p = poinSt(v.poin); return n >= 0 ? ['t' + n, 'Toleransinya nol atau lebih'] : p.length > 8 ? ['poin', 'Paling banyak delapan baris'] : p.some(x => x.length > 300) ? ['poin', 'Satu baris paling panjang 300 huruf'] : null; },
  simpan: v => { const poin = poinSt(v.poin); kirimStudio(keKasus('/kunci'), { dasar: ST.kasus.kunci_versi ?? 0, isi: v.menolak ? { menolak: true, poin } : { menolak: false, hitungan: ST.isi.hitungan.map((_, n) => ({ nama: v['n' + n], nilai: keAngka(v['v' + n]), toleransi: keAngka(v['t' + n]) })), sumber: v.sumber, per: v.per, poin } }, 'Kunci disimpan'); },
};
F.studiokembali = {
  judul: x => x.id === 'kasus' ? 'Kembalikan kasus' : 'Kembalikan nilai', ambil: r => ({ id: r }), tombol: 'Kembalikan', pesan: x => x.id === 'kasus' && ST.kasus.jenis === 'ujian' ? 'Pembuat soal membaca catatan ini, jadi jangan tulis isi kuncinya.' : '',
  isi: [{ k: 'catatan', l: 'Yang perlu dibetulkan', t: 'area', w: 1 }], cek: v => v.catatan.length > 500 ? ['catatan', 'Catatannya paling panjang 500 huruf'] : null,
  simpan: (v, x) => { putusSt(x.id, { setuju: false, catatan: v.catatan }); },
};
const bagianOrang = () => K('studio').rubrik.bagian.filter(b => b.orang);
F.studionilai = {
  judul: () => `Nilai ${ST.kasus.nomor}`, ambil: () => null, tombol: () => `Simpan nilai versi ${(ST.kasus.hasil[0].nilai[0]?.versi ?? 0) + 1}`,
  isi: () => { const n = ST.kasus.hasil[0].nilai[0]; return [...bagianOrang().map(b => kolomAngka('s_' + b.kunci, esc(b.nama), keIsian(n?.skor[b.kunci] ?? 0), { s: 0, h: `Paling tinggi ${nf(b.bobot)}` })), { t: 'judul', l: 'Jenis kesalahan' }, ...Object.entries(LABEL_ST).map(([k, l]) => ({ k: 'l_' + k, l, t: 'switch', d: !!n?.label.includes(k) })), { k: 'koreksi', l: 'Koreksi', t: 'area', r: 3, d: n?.koreksi || '' }]; },
  cek: v => { const b = bagianOrang().find(b => keAngka(v['s_' + b.kunci]) < 0 || keAngka(v['s_' + b.kunci]) > b.bobot); return b ? ['s_' + b.kunci, `${b.nama} paling tinggi ${nf(b.bobot)}`] : v.koreksi.length > 1000 ? ['koreksi', 'Koreksinya paling panjang 1.000 huruf'] : null; },
  simpan: v => { const h = ST.kasus.hasil[0]; kirimStudio(`/hasil/${h.id}/nilai`, { dasar: h.nilai[0]?.versi ?? 0, skor: Object.fromEntries(bagianOrang().map(b => [b.kunci, keAngka(v['s_' + b.kunci])])), label: Object.keys(LABEL_ST).filter(k => v['l_' + k]), koreksi: v.koreksi }, 'Nilai disimpan'); },
};
F.studiorubrik = {
  judul: () => 'Ubah bobot', ambil: () => null, pesan: 'Jumlahnya harus 100.', tombol: () => `Simpan versi ${K('studio').rubrik.versi + 1}`,
  isi: () => K('studio').rubrik.bagian.map(b => ({ k: b.kunci, l: esc(b.nama), t: 'angka', w: 1, min: 0, maks: 100, bulat: 1, d: b.bobot })),
  cek: v => { const b = K('studio').rubrik.bagian, j = sum(b, x => v[x.kunci]); return j === 100 ? null : [b[0].kunci, `Jumlahnya ${nf(j)}, harus 100`]; },
  simpan: v => { kirimStudio('/rubrik', { dasar: K('studio').rubrik.versi, bobot: v }, 'Bobot disimpan'); },
};
