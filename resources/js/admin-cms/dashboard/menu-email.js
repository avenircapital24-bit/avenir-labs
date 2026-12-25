/* ================= Email Marketing =================
   Tiga halaman: daftar (#kelola-email), satu email dan laporan kirimnya (#kelola-emaillihat-ID), dan editornya (#kelola-emailtulis-ID atau -baru).
   Mengirim dan menjadwalkan selalu dari email yang sudah tersimpan, lewat panel yang jumlah penerimanya dihitung server saat itu. */

/* Dipakai juga di menu-notifikasi.js */
/* Data kecil dari server, diambil sekali per kunci. Disimpan di S.naskah, jadi ikut dikosongkan waktu semua data dibaca ulang. */
function ambilSekali(kunci, janji) {
  if (S.naskah[kunci]) return S.naskah[kunci];
  const o = S.naskah[kunci] = { muat: 1 };
  janji().catch(e => ({ galat: e.message })).then(d => { if (S.naskah[kunci] === o) { S.naskah[kunci] = d; render(true); } });
  return o;
}
const alamatSah = s => /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/.test((/<([^>]+)>\s*$/.exec(s)?.[1] || s).trim());
const pecahAlamat = s => [...new Map(String(s).split(/[\r\n,;]+/).flatMap(x => { x = x.trim(); return /</.test(x) ? [x] : x.split(/\s+/); }).filter(Boolean).map(x => [(/<([^>]+)>\s*$/.exec(x)?.[1] || x).trim().toLowerCase(), x])).values()];
const orangKirim = n => `${nf(n)} orang`;
{
const STATUS_EMAIL = { draft: ['Draft', ''], scheduled: ['Terjadwal', 'warn'], processing: ['Sedang dikirim', 'warn'], completed: ['Selesai', 'diam'], failed: ['Gagal', 'down'], cancelled: ['Dibatalkan', 'mati'] };
const tagEmail = x => tag(...(STATUS_EMAIL[x.status] || [x.status || 'Draft', '']));
const TARGET_EMAIL = { all_users: 'Semua akun', subscription_status: 'Status langganan', role: 'Peran tertentu', manual_list: 'Alamat yang diketik', custom_csv: 'Alamat dari file' };
const LANGGANAN = { active: ['Aktif', 'Langganan masih jalan, termasuk mitra terverifikasi'], trial: ['Trial', 'Masa trial masih jalan'], expired: ['Habis', 'Langganan atau trial sudah habis'], free: ['Gratis', 'Belum pernah langganan'], cancelled: ['Dibatalkan', 'Situs nggak mencatat status ini, jadi nggak ada yang cocok'] };
const namaPilih = (t, k) => t === 'role' ? K('email').peran.find(p => p[0] === k)?.[1] || k : LANGGANAN[k]?.[0] || k;
const kelompokEmail = x => { const l = (x.pilih || []).map(k => namaPilih(x.target, k)); return ['role', 'subscription_status'].includes(x.target) ? `${x.target === 'role' ? 'Peran' : 'Langganan'}: ${l.join(', ') || 'belum dipilih'}` : TARGET_EMAIL[x.target] || x.target; };
/* Kategori cuma mengisi awalan nama, pengirim, dan template. Nggak ikut tersimpan, sama seperti di halaman lama. */
const JENIS_EMAIL = { research: ['Riset emiten', '[Riset Emiten]', 'newsletter@avenirresearch.web.id', 'Avenir Newsletter'], news: ['Berita pasar', '[Berita Pasar]', 'newsletter@avenirresearch.web.id', 'Avenir Newsletter'], article: ['Edukasi', '[Edukasi Saham]', 'newsletter@avenirresearch.web.id', 'Avenir Newsletter'], promo: ['Penawaran', '[Penawaran Khusus]', 'marketing@avenirresearch.web.id', 'Tim Avenir Research'], webinar: ['Undangan webinar', '[Undangan Webinar]', 'events@avenirresearch.web.id', 'Avenir Events'], announcement: ['Pengumuman', '[Pengumuman Resmi]', 'info@avenirresearch.web.id', 'Avenir Info'] };
const GAYA_EMAIL = [['light', 'Terang'], ['dark', 'Gelap'], ['formal', 'Formal']];

const surat = id => ambilSekali('surat:' + id, () => API.menu('email', { satu: id }));
const kuotaEmail = () => ambilSekali('kuota', () => API.menu('email', { kuota: 1 }));
const teksKuota = q => q.muat ? ['Dicek', 'sebentar'] : q.galat || q.st === 'putus' ? ['<span class="warn">Terputus</span>', 'tekan buat cek lagi'] : q.st === 'kosong' ? ['<span class="warn">Belum ada</span>', 'kunci Brevo belum diisi'] : q.sisa == null ? ['Tersambung', 'sisanya nggak diberi tahu'] : q.sisa === -1 ? ['Tanpa batas', 'server tersambung'] : [q.sisa > 0 ? nf(q.sisa) : '<span class="down">Habis</span>', 'email lagi, server tersambung'];
/* Daftar dibaca ulang di belakang layar, yang lama tetap tampil selama menunggu */
const segarEmail = () => API.menu('email').then(d => { D.kel.email = d; render(true); }).catch(() => {});
const lupaSurat = id => { for (const k in S.naskah) if (k === 'surat:' + id || k === 'tanya:' + id || k.startsWith(`log:${id}:`)) delete S.naskah[k]; };

const sudahSurat = id => { if (TULIS[id]) TULIS[id].ikut = 1; lupaSurat(id); segarEmail(); };

KEL.email = {
  label: 'Email Marketing', ket: 'Kirim kabar riset, promo, dan pengumuman ke member lewat Brevo.',
  judul: ({ jumlah: n }) => n.processing ? `${n.processing} email sedang dikirim` : n.scheduled ? `${n.scheduled} email nunggu jadwalnya` : n.failed ? `${n.failed} email gagal terkirim` : 'Nggak ada email yang nunggu dikirim',
  alat: () => csvBtn('l.email') + `<a class="btn main" href="#kelola-emailtulis-baru">${ic('plus')}Buat email</a>`,
  angka: d => [['Kuota Brevo', ...teksKuota(kuotaEmail()), 'email.kuota:cek'], ['Terjadwal', nf(d.jumlah.scheduled || 0), d.jumlah.draft ? `${nf(d.jumlah.draft)} lagi masih draft` : 'nggak ada draft', 'kelist:email:scheduled'], ['Terkirim 30 hari', nf(d.bulan.ok), `dari ${nf(d.bulan.n)} email`], ['Gagal 30 hari', nf(d.bulan.gagal), 'alamat yang nggak menerima']],
  isi: () => grid(polos(daftar('email'))),
};
const tungguKirim = x => x.status === 'scheduled' || x.status === 'processing';
L.email = {
  satuan: 'email', jauh: { lagi: true }, hint: 'Cari nama atau subjek', cari: x => `${x.judul} ${x.subjek}`, buka: x => '#kelola-emaillihat-' + x.id,
  data: () => [...K('email').rows].sort((a, b) => tungguKirim(b) - tungguKirim(a) || (b.day ?? -1) - (a.day ?? -1) || b.jam.localeCompare(a.jam) || b.id - a.id),
  tab: { opsi: () => [['semua', 'Semua'], ...Object.entries(STATUS_EMAIL).map(([k, v]) => [k, v[0]])], ...cbg(x => x.status) },
  saring: [{ k: 'tg', l: 'Semua penerima', o: () => Object.entries(TARGET_EMAIL), cocok: (x, v) => x.target === v }],
  kolom: [{ l: 'Email', v: x => x.judul || 'Tanpa nama', sub: x => `${esc(x.subjek || 'Tanpa subjek')}<br>oleh ${esc(x.oleh)}${x.lampiran ? `, ${x.lampiran} lampiran` : ''}`, s: x => x.judul }, { l: 'Penerima', hp: '', v: x => esc(kelompokEmail(x)), s: kelompokEmail }, { l: 'Terkirim', hp: '', num: 1, pos: 'kanan', v: x => x.total ? `<b>${nf(x.ok)}</b><small>dari ${nf(x.total)}${x.gagal ? `, <span class="down">${nf(x.gagal)} gagal</span>` : ''}</small>` : '-', s: x => x.total ? x.ok : null, c: x => x.total ? `${x.ok} dari ${x.total}` : '-' }, { l: 'Status', hp: '', pos: 'status', v: tagEmail, s: x => x.status }, { l: 'Waktu', hp: '', v: x => x.day == null ? '-' : tglJam(x.day, x.jam), s: x => x.day }],
  grup: { kol: 'Waktu', f: x => tungguKirim(x) ? ['tunggu', 'Nunggu dikirim'] : x.day == null ? [0, 'Tanpa tanggal'] : perBulan(y => y.day)(x) },
  kosong: ['Belum ada email', 'Email pertama bisa dibuat dari sini.', '<a class="btn main" href="#kelola-emailtulis-baru">Buat email</a>'],
};
ACT['email.kuota'] = () => { delete S.naskah.kuota; render(true); };

/* ---------- Pratinjau ----------
   Dibungkus persis seperti waktu dikirim, dan ditaruh di bingkai tertutup: skrip, formulir, dan tautannya nggak jalan. */
const suratUtuh = h => ['<html', '<!DOCTYPE', '<table role="presentation"'].some(x => h.includes(x));
const jadiSurat = (h, subjek, nama) => { h = String(h || ''); return (!h.trim() ? '<p></p>' : suratUtuh(h) ? h : K('email').bungkus.replaceAll('[[SUBJEK]]', () => esc(subjek)).replace('[[PENGIRIM]]', () => esc(nama || 'Avenir Research')).replace('[[ISI]]', () => h)).replaceAll('{{name}}', 'Budi Santoso').replaceAll('{{email}}', 'budi.santoso@example.com'); };
const bingkaiSurat = html => `<div class="surat ${S.surat === 'hp' ? 'hp-' : ''}"><iframe id="surat-pra" title="Pratinjau email" sandbox="" referrerpolicy="no-referrer" srcdoc="${esc(html)}"></iframe></div>`;
const lebarSurat = () => seg('surat', S.surat || 'pc', [['pc', 'Komputer'], ['hp', 'HP']], 'Lebar pratinjau');

/* ---------- Satu email dan laporan kirimnya ---------- */
const bolehKirim = x => !x.larang;
const contohSisa = x => { try { return JSON.parse(x.susunan || '{}').blok?.filter(b => b.contoh).length || 0; } catch { return 0; } };
const ukuranUnggah = n => n ? n >= 1048576 ? `${nf(n / 1048576, 1)} MB` : `${nf(Math.max(1, Math.round(n / 1024)))} KB` : '';
const nomorSurat = () => S.bag.emaillihat || '';
const lihatSurat = f => (d, b) => { const x = surat(nomorSurat()); return f(x.muat || x.galat || !x.ada ? null : x, x, d, b); };
/* Berapa orang yang masuk kelompok ini sekarang. Alamat ketikan dihitung di layar, angka pastinya tetap dari server waktu konfirmasi. */
const hitungKelompok = (t, pilih) => ambilSekali(`hitung:${t}:${[...pilih].sort()}`, () => API.menu('email', { hitung: t, pilih: pilih.join(',') }));
const jumlahKini = (t, pilih, emails) => { if (/manual|csv/.test(t)) return orangKirim(emails.filter(alamatSah).length); if (t !== 'all_users' && !pilih.length) return 'belum ada yang dipilih'; const h = hitungKelompok(t, pilih); return h.muat ? 'menghitung' : h.galat || h.pesan ? `<span class="warn">${esc(h.galat || h.pesan)}</span>` : orangKirim(h.n); };

KEL.emaillihat = {
  butuh: ['email'], label: 'Email Marketing',
  get ket() { const x = surat(nomorSurat()); return x.ada ? `Subjek: ${esc(x.subjek || 'belum diisi')}` : ''; },
  judul: lihatSurat((x, y) => x ? esc(x.judul || 'Tanpa nama') : y.muat ? 'Memuat email' : 'Emailnya nggak ketemu'),
  alat: lihatSurat(x => `<a class="btn" href="#kelola-email">${ic('back')}Semua email</a>` + (!x ? '' : (tungguKirim(x) ? B(x.status === 'processing' ? 'Hentikan' : 'Batalkan jadwal', 'open:yakin:email.batal:' + x.id, 'bad') : '')
    + (bolehKirim(x) ? `<a class="btn" href="#kelola-emailtulis-${esc(x.id)}">Ubah</a>${B(x.status === 'scheduled' ? 'Ganti jadwal' : 'Jadwalkan', 'email.tanya:jadwal:' + x.id)}${B(ic('send') + 'Kirim', 'email.tanya:kirim:' + x.id, 'main')}` : ''))),
  angka: lihatSurat(x => { if (!x?.total) return []; const p = n => `${pc(n / x.total)} dari semua`; return [['Penerima', nf(x.total), 'waktu dikirim'], ['Terkirim', nf(x.ok), p(x.ok)], ['Gagal', x.gagal ? `<span class="down">${nf(x.gagal)}</span>` : '0', p(x.gagal)], ['Belum diproses', nf(x.antre), x.status === 'processing' ? 'sedang jalan' : 'nggak ada catatannya']]; }),
  isi: lihatSurat((x, y) => {
    if (y.muat) return kerangka(); if (!x) return grid(polos(empty('Emailnya nggak ketemu', esc(y.galat || 'Mungkin sudah dihapus.'), '<a class="btn" href="#kelola-email">Semua email</a>')));
    const brevo = x.mode === 'brevo_template', contoh = contohSisa(x);
    const rinci = facts([['Status', tagEmail(x)], ['Penerima', `${esc(kelompokEmail(x))}${bolehKirim(x) ? `<br><small class="mt">${jumlahKini(x.target, x.pilih, x.emails)} sekarang</small>` : ''}`], ['Pengirim', `${esc(x.nama || '-')}<br><small class="mt">${esc(x.alamat || 'alamat bawaan server')}</small>`],
      ...(x.status === 'scheduled' ? [['Dikirim', `${thn(x.day)}, ${esc(x.jam)}`]] : x.mulai != null ? [['Mulai dikirim', `${thn(x.mulai)}, ${esc(x.mulaiJam)}`]] : []), ...(x.status === 'completed' && x.day != null ? [['Selesai', `${thn(x.day)}, ${esc(x.jam)}`]] : []), ['Dibuat oleh', esc(x.oleh)], ...(brevo ? [['Isi', `Template Brevo nomor ${esc(x.template ?? '-')}`]] : [])]);
    const catatan = [contoh ? `${contoh} blok masih isi contoh dari template. Ganti dulu sebelum dikirim.` : '', x.status === 'failed' ? 'Pengirimannya gagal sebelum ada yang tercatat menerima. Kalau ragu, cek dulu di Brevo sebelum mengirim lagi.' : '', !tungguKirim(x) && x.status !== 'completed' ? x.larang : ''].filter(Boolean);
    return grid(
      sec('Pratinjau', 'Nama dan email penerimanya cuma contoh', brevo ? empty('Isinya ada di Brevo', `Email ini memakai template Brevo nomor ${esc(x.template ?? '-')}, jadi diubah dan dites di sana.`) : bingkaiSurat(jadiSurat(x.isi, x.subjek, x.nama)), brevo ? '' : lebarSurat(), 'w7'),
      sec('Rincian', '', `${catatan.length ? `<ul class="checks">${catatan.map(t => `<li class="no">${ic('need')}<span>${esc(t)}</span></li>`).join('')}</ul>` : ''}${rinci}${x.lampir.length ? `<h4 class="anak">Lampiran</h4><ul class="polos-">${x.lampir.map(a => `<li>${a.url ? keluar(a.url, esc(a.name), 'taut') : esc(a.name)} ${ukuranUnggah(a.size)}</li>`).join('')}</ul>` : ''}<div class="alat" style="margin:14px 0 0">${brevo ? '' : B('Kirim tes', 'open:emailtes:' + x.id)}${x.status === 'processing' ? '' : B('Hapus', 'open:yakin:email.hapus:' + x.id, 'bad')}</div>`, '', 'w5 pendek'),
      x.total || x.mulai != null ? sec('Catatan per penerima', 'Siapa yang sudah menerima dan siapa yang gagal', logSurat(x.id)) : '');
  }),
};
const LOG_ST = { sent: ['Terkirim', 'diam'], failed: ['Gagal', 'down'], pending: ['Belum', 'warn'] };
const ATUR = {}, atur = id => ATUR[id] ||= { st: '', cari: '', hal: 1 };
function logSurat(id) {
  const a = atur(id), d = ambilSekali(`log:${id}:${a.st}:${a.hal}:${a.cari}`, () => API.menu('email', { log: id, st: a.st, cari: a.cari, hal: a.hal }));
  const isi = d.muat ? `<div class="rangka"><div class="isi">${'<i class="g"></i>'.repeat(4)}</div></div>` : d.galat ? empty('Catatannya gagal dimuat', esc(d.galat)) : !d.rows.length ? empty('Nggak ada catatan', a.st || a.cari ? 'Nggak ada penerima yang cocok.' : 'Belum ada penerima yang tercatat.')
    : table([['Penerima'], ['Status'], ['Keterangan'], ['Nomor pesan Brevo', 0, 'data-drop'], ['Waktu']], d.rows.map(r => `<tr>${td(`<b>${esc(r.email)}</b><small>${esc(r.nama || 'Member')}</small>`)}${td(tag(...(LOG_ST[r.st] || [r.st, ''])), 'class="p-status" data-l=""')}${td(esc(r.galat) || '-', `class="${r.galat ? 'down' : 'nihil'}" data-l=""`)}${td(esc(r.nomor) || '-', 'class="drop"')}${td(r.day == null ? '-' : tglJam(r.day, r.jam), `class="${r.day == null ? 'nihil' : ''}" data-l=""`)}</tr>`), 'stackable') + `<div class="more"><span>${nf((d.hal - 1) * d.per + 1)} sampai ${nf((d.hal - 1) * d.per + d.rows.length)} dari ${orangKirim(d.total)}</span><span>${d.hal > 1 ? `<button type="button" class="link" data-do="email.hal:${id}:${d.hal - 1}">Sebelumnya</button> ` : ''}${d.hal * d.per < d.total ? `<button type="button" class="link" data-do="email.hal:${id}:${d.hal + 1}">Berikutnya</button>` : ''}</span></div>`;
  return `<div class="filters f2"><input class="in" type="search" id="log-q" data-logq="${esc(id)}" placeholder="Cari email atau nama" aria-label="Cari penerima" value="${esc(a.cari)}"><select class="in" id="log-st" data-logst="${esc(id)}" aria-label="Status">${opsi([['', 'Semua status'], ...Object.entries(LOG_ST).map(([k, v]) => [k, v[0]])], a.st)}</select></div>${isi}`;
}
ACT['email.hal'] = (id, h) => { atur(id).hal = +h; render(true); };

/* ---------- Konfirmasi kirim dan jadwal ---------- */
ACT['email.tanya'] = (jenis_, id) => { delete S.naskah['tanya:' + id]; openD('email' + jenis_, id); };
ACT['email.ulang'] = (jenis_, id) => { lupaSurat(id); segarEmail(); openD('email' + jenis_, id); };
function tanyaEmail(id, jadwal) {
  const x = surat(id); if (x.muat) return { title: 'Memuat', body: kerangka() }; if (!x.ada) return;
  const h = ambilSekali('tanya:' + id, () => API.menu('email', { penerima: id })), batal_ = B('Batal', 'close'), judul = jadwal ? 'Jadwalkan email?' : 'Kirim sekarang?';
  if (h.muat) return { title: judul, body: '<p class="say" role="status">Menghitung penerimanya.</p>', foot: batal_ };
  const salah = h.galat || h.pesan || h.larang || (h.sidik !== x.sidik ? 'Emailnya baru diubah di tempat lain. Muat ulang data dulu.' : !h.n ? 'Nggak ada penerimanya. Ubah penerimanya dulu.' : !x.subjek && x.mode !== 'brevo_template' ? 'Subjeknya belum diisi.' : '');
  if (salah) return { title: judul, body: `<p class="say"><b class="warn">Belum bisa.</b> ${esc(salah)}</p>`, foot: batal_ + B('Muat ulang', `email.ulang:${jadwal ? 'jadwal' : 'kirim'}:${id}`) };
  const q = h.kuota || {}, sisa = q.sisa, contoh = contohSisa(x), habis = !jadwal && (q.st === 'kosong' || sisa === 0);
  const awas = [AWAS_DEMO, contoh ? `${contoh} blok masih isi contoh dari template` : '', sisa > 0 && sisa < h.n ? `Kuota Brevo tinggal ${nf(sisa)}, jadi sekitar ${orangKirim(h.n - sisa)} nggak kebagian` : '', sisa === 0 ? 'Kuota Brevo sudah habis' : '', q.st === 'kosong' ? 'Kunci Brevo belum diisi di server' : '', q.st === 'putus' ? 'Kuota Brevo nggak kebaca, jadi belum tentu cukup' : '', x.mulai != null && x.status !== 'scheduled' ? `Pernah dicoba kirim ${thn(x.mulai)} dan gagal. Cek dulu di Brevo kalau ragu` : ''].filter(Boolean);
  return {
    title: judul, body: `<div><p class="big">${orangKirim(h.n)}</p><p>${esc(kelompokEmail(x))}, dihitung ${esc(h.jam)}</p></div>
      <p class="say"><b>${esc(x.judul)}</b> ${jadwal ? 'dikirim otomatis pada waktu yang kamu pilih. Penerimanya dihitung lagi waktu itu, jadi jumlahnya bisa sedikit berubah. Jadwalnya bisa dibatalkan sebelum jamnya, sesudah itu emailnya <b>nggak bisa ditarik</b>.' : 'langsung dikirim begitu tombolnya ditekan. Email yang sudah terkirim <b>nggak bisa ditarik</b>.'}</p>
      ${awas.length ? `<ul class="checks">${awas.map(t => `<li class="no">${ic('need')}<span>${esc(t)}</span></li>`).join('')}</ul>` : ''}
      ${jadwal ? `<div class="fields dua-"><div><label class="label" for="d-hari">Tanggal</label><input class="in" id="d-hari" type="date" min="${iso(T)}" value="${esc(x.jadwal >= iso(T) ? x.jadwal.slice(0, 10) : iso(T + 1))}"></div><div><label class="label" for="d-jam">Jam, WIB</label><input class="in" id="d-jam" type="time" value="${esc(x.jadwal >= iso(T) ? x.jadwal.slice(11, 16) : '09:00')}"></div></div>` : ''}
      ${facts([['Subjek', esc(x.subjek || '-')], ['Pengirim', esc(`${x.nama || 'Avenir'}${x.alamat ? `, ${x.alamat}` : ''}`)], ['Lampiran', x.lampir.length ? `${x.lampir.length} file` : 'Nggak ada'], ['Kuota Brevo', teksKuota(q)[0]]])}`,
    foot: batal_ + (habis ? '' : B(`${jadwal ? 'Jadwalkan' : 'Kirim'} ke ${orangKirim(h.n)}`, `email.${jadwal ? 'jadwal' : 'kirim'}:${id}`, 'main')),
  };
}
DET.emailkirim = id => tanyaEmail(id); DET.emailjadwal = id => tanyaEmail(id, true);
/* Ditolak server, misalnya jumlahnya sudah berubah: angkanya dihitung ulang di panel yang sama */
const ulangTanya = id => ok => { if (!ok && /^email(kirim|jadwal):/.test(puncak())) { delete S.naskah['tanya:' + id]; paintInsp(); } return ok; };
ACT['email.kirim'] = id => {
  const h = S.naskah['tanya:' + id], x = surat(id); if (!h?.n || !x.ada) return; let r;
  setTimeout(() => { if (S.kirim) toast('Email sedang dikirim. Tunggu sampai selesai, jangan tutup halaman ini.', null, null, true); }, 400);
  change('email.send', { id, jumlah: h.n, sidik: h.sidik }, `Email ${x.judul} dikirim ke ${orangKirim(h.n)}`, 'Email', ref => { r = ref; sudahSurat(id); delete S.naskah.kuota; }).then(ok => { ulangTanya(id)(ok); if (r) toast(r.pesan || (r.gagal ? `${nf(r.ok)} terkirim, ${nf(r.gagal)} gagal. Daftarnya ada di halaman ini` : `Terkirim ke ${orangKirim(r.ok)}`)); });
};
ACT['email.jadwal'] = id => {
  const h = S.naskah['tanya:' + id], x = surat(id), hari = $('d-hari').value, jam = $('d-jam').value; if (!h?.n || !x.ada) return;
  if (!hari || !jam) return toast('Isi tanggal dan jamnya dulu'); if (idx(hari) < T || (idx(hari) === T && jam <= jamKini().replace('.', ':'))) { toast(`Waktunya sudah lewat, sekarang ${jamKini()}`); $('d-jam').focus(); return; }
  change('email.schedule', { id, jumlah: h.n, sidik: h.sidik, waktu: `${hari} ${jam}` }, `Email dijadwalkan ${tgl(idx(hari))}, ${jam.replace(':', '.')} ke ${orangKirim(h.n)}`, 'Email', () => sudahSurat(id)).then(ulangTanya(id));
};
YAKIN['email.batal'] = id => { const x = surat(id); return x.ada && tungguKirim(x) && { judul: x.status === 'processing' ? 'Hentikan pengiriman?' : 'Batalkan jadwal?', isi: x.status === 'processing' ? `<b>${esc(x.judul)}</b> ditandai dibatalkan. Email yang sudah terkirim nggak bisa ditarik, dan pengiriman yang telanjur jalan bisa tetap selesai.` : `<b>${esc(x.judul)}</b> nggak jadi dikirim ${tgl(x.day)}, ${esc(x.jam)}. Isinya tetap ada dan bisa dijadwalkan lagi.`, tombol: x.status === 'processing' ? 'Hentikan' : 'Batalkan jadwal', lakukan: () => change('email.cancel', { id }, x.status === 'processing' ? 'Pengiriman email ditandai dibatalkan' : 'Jadwal email dibatalkan', 'Email', () => sudahSurat(id)) }; };
YAKIN['email.hapus'] = id => { const x = surat(id); return x.ada && { judul: 'Hapus email ini?', isi: `<b>${esc(x.judul)}</b> hilang permanen${x.total ? `, termasuk catatan ${nf(x.total)} penerimanya` : ''}.${x.status === 'scheduled' ? ' Jadwal kirimnya ikut batal.' : ''} Ini nggak bisa dibatalkan.`, tombol: 'Hapus', lakukan: () => change('email.delete', { ids: [id] }, `Email ${x.judul} dihapus`, 'Email', () => { lupaSurat(id); delete TULIS[id]; K('email').rows = K('email').rows.filter(r => r.id !== id); segarEmail(); pergi('#kelola-email'); }) }; };
DET.emailtes = id => { const x = surat(id); return x.ada && { title: 'Kirim tes', body: `<p class="say">Satu email dikirim ke alamat ini saja, dengan [TEST] di depan subjeknya. Memakai satu kuota Brevo dan nggak bisa ditarik.</p><div><label class="label" for="d-tes">Kirim ke</label><input class="in" id="d-tes" type="email" autocomplete="off" placeholder="nama@contoh.id"></div>`, foot: B('Batal', 'close') + B('Kirim tes', 'email.tes:' + id, 'main') }; };
ACT['email.tes'] = id => { const ke = $('d-tes').value.trim(); if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ke)) { toast('Alamat emailnya belum benar'); $('d-tes').focus(); return; } change('email.test', { id, ke }, 'Email tes dikirim', 'Email', () => { delete S.naskah.kuota; }); };

/* ---------- Editor ----------
   Isinya HTML, sama dengan yang disimpan sejak dulu. Bisa disusun dari blok, diganti teksnya saja, atau diubah kodenya.
   Cuma bagian yang benar-benar diubah yang dikirim ke server, jadi email lama yang disimpan tanpa diubah isinya tetap sama persis. */
const TULIS = {};
const EM = () => window.AVENIR_EMAIL;
let muatAlat = '';
function alatEmail() {
  if (EM() || muatAlat || !K('email')?.alat) return EM();
  muatAlat = 'jalan'; const s = document.createElement('script'); s.type = 'module'; s.src = K('email').alat; s.onerror = () => { muatAlat = 'gagal'; s.remove(); render(true); }; document.head.append(s);
}
addEventListener('avenir-email', () => { muatAlat = ''; if (D && S.view === 'kelola' && /^email/.test(S.tab)) render(true); });
ACT['email.alat'] = () => { muatAlat = ''; render(true); };
const KEPALA = { showHeader: true, logoType: 'text', brandName: 'AVENIR', brandSuffix: 'RESEARCH', logoImageUrl: '', rightLinkText: 'researchavenir.com →', rightLinkUrl: 'https://researchavenir.com' };
const KAKI = { showFooter: true, companyName: 'PT Avenir Fortuna Corporindo', address: 'Jakarta, Indonesia', unsubscribeText: 'Email ini dikirim ke {{email}} • Kelola Preferensi / Unsubscribe', unsubscribeUrl: 'https://researchavenir.com/profile' };
const POSISI = [['left', 'Kiri'], ['center', 'Tengah'], ['right', 'Kanan']];
/* Isian tiap blok: [kunci, label, jenis, keterangan]. Yang nggak berpengaruh ke email yang jadi (varian warna kotak, gaya garis, rekomendasi) sengaja nggak ditampilkan. */
const BLOK = {
  title: ['Judul', [['text', 'Tulisan'], ['badge', 'Label kecil di atasnya'], ['size', 'Ukuran', [['18px', 'Kecil'], ['20px', 'Sedang'], ['24px', 'Besar'], ['28px', 'Lebih besar'], ['32px', 'Paling besar']]], ['align', 'Posisi', POSISI], ['color', 'Warna', 'color']]],
  text: ['Teks', [['content', 'Isi', 'area', 'Boleh memakai &lt;b&gt;, &lt;i&gt;, dan &lt;a href="..."&gt;. {{name}} dan {{email}} diganti nama dan email penerima.']]],
  image: ['Gambar', [['url', 'Alamat gambar', 'gambar'], ['alt', 'Keterangan kalau gambarnya nggak tampil'], ['caption', 'Tulisan di bawah gambar'], ['linkUrl', 'Link kalau gambarnya ditekan']]],
  button: ['Tombol', [['label', 'Tulisan'], ['url', 'Link'], ['align', 'Posisi', POSISI], ['backgroundColor', 'Warna', 'color'], ['fullWidth', 'Selebar email', 'switch']]],
  dynamic: ['Kotak sorotan', [['title', 'Judul kotak'], ['content', 'Isi', 'area']]],
  product: ['Kartu emiten', [['ticker', 'Kode saham'], ['targetPrice', 'Target harga'], ['companyName', 'Nama perusahaan'], ['description', 'Ulasan singkat', 'area']]],
  video: ['Video', [['title', 'Judul video'], ['videoUrl', 'Link video'], ['thumbnailUrl', 'Alamat gambar sampul', 'gambar']]],
  social: ['Link sosial', [['website', 'Website'], ['linkedin', 'LinkedIn'], ['twitter', 'Twitter/X'], ['telegram', 'Telegram']]],
  navigation: ['Menu link', [['links', 'Satu link per baris', 'links', 'Contoh: Riset | https://researchavenir.com/katalog']]],
  divider: ['Garis pemisah', [['color', 'Warna', 'color']]], spacer: ['Jarak kosong', [['height', 'Tinggi', [['12px', 'Sangat rapat'], ['20px', 'Kecil'], ['28px', 'Sedang'], ['40px', 'Besar'], ['60px', 'Sangat luas']]]]], html: ['Kode HTML', [['code', 'Kode', 'kode']]],
  logo: ['Logo', [['url', 'Link logo']]],
  kepala: ['Kepala email', [['showHeader', 'Tampilkan kepala email', 'switch'], ['logoType', 'Logo', [['text', 'Tulisan'], ['image', 'Gambar']]], ['brandName', 'Nama utama'], ['brandSuffix', 'Nama kedua, berwarna'], ['logoImageUrl', 'Alamat gambar logo', 'gambar'], ['rightLinkText', 'Tulisan link di kanan'], ['rightLinkUrl', 'Alamat link di kanan']]],
  kaki: ['Kaki email', [['showFooter', 'Tampilkan kaki email', 'switch'], ['companyName', 'Nama perusahaan'], ['address', 'Lokasi'], ['unsubscribeText', 'Tulisan berhenti langganan'], ['unsubscribeUrl', 'Link berhenti langganan']]],
};
const PAKET_BLOK = { 'judul-teks': ['Judul dan teks', ['title', 'text']], 'emiten-sorot': ['Kartu emiten dan sorotan', ['product', 'dynamic']], 'tombol-sosial': ['Tombol dan link sosial', ['button', 'social']] };
const nomorTulis = () => S.bag.emailtulis || 'baru';
const salinan = x => JSON.parse(JSON.stringify(x));
/* Keadaan editor. sumber = yang menentukan isi: blok atau html. kotor = bagian yang sudah diubah. */
function tulis() {
  const id = nomorTulis(), ada = TULIS[id];
  if (ada) {
    const x = id === 'baru' ? 0 : surat(id);
    if (x?.ada && x.sidik !== ada.sidik) {
      if (ada.ikut) Object.assign(ada, { sidik: x.sidik, status: x.status, larang: x.larang, ikut: 0 }); // berubahnya karena jadwalnya sendiri, bukan isinya
      else if (!ada.kotor.size) { delete TULIS[id]; return tulis(); }
      else ada.beda = 1;
    }
    return ada;
  }
  const dasar = { id, status: 'draft', mode: 'custom_content', judul: '', subjek: '', nama: '', alamat: '', target: 'all_users', pilih: { role: ['user', 'subscriber', 'mitra'], subscription_status: ['active', 'trial'] }, emails: '', lampir: [], cara: 'blok', sumber: 'blok', isi: '', blok: [], tema: 'light', kepala: { ...KEPALA }, kaki: { ...KAKI }, buka: '', jejak: [], ke: -1, kotor: new Set() };
  if (id === 'baru') { const p = K('email').pengirim; Object.assign(dasar, { nama: p.nama || 'Avenir Newsletter', alamat: p.email || 'newsletter@avenirresearch.web.id', blok: [{ id: 'blk_awal', type: 'text', props: { content: 'Halo {{name}},\n\n' } }], buka: 'blk_awal' }); ingatBlok(dasar); return TULIS[id] = dasar; }
  const x = surat(id); if (x.muat || !x.ada) return x;
  let s; try { s = JSON.parse(x.susunan || ''); } catch { /* disimpan sebelum ada susunan blok */ }
  Object.assign(dasar, { sidik: x.sidik, larang: x.larang, status: x.status, mode: x.mode, judul: x.judul, subjek: x.subjek, nama: x.nama, alamat: x.alamat, target: x.target, emails: x.emails.join('\n'), lampir: [...x.lampir], isi: x.isi, template: x.template, sumber: s ? 'blok' : 'html', cara: s ? 'blok' : 'teks' });
  if (dasar.pilih[x.target]) dasar.pilih[x.target] = [...x.pilih];
  if (s) { Object.assign(dasar, { blok: s.blok || [], tema: s.tema || 'light', kepala: { ...KEPALA, ...s.kepala }, kaki: { ...KAKI, ...s.kaki } }); ingatBlok(dasar); }
  return TULIS[id] = dasar;
}
const gambarBlok = t => EM().html(t.blok, { theme: t.tema, subject: t.subjek || 'Siaran Avenir Research', preheader: t.subjek || 'Informasi terbaru dari Avenir Research.', header: t.kepala, footer: t.kaki });
/* Email yang belum disentuh memakai isi tersimpannya apa adanya, bukan hasil susun ulang */
const isiKini = t => t.sumber === 'blok' && (t.id === 'baru' || t.kotor.has('isi')) ? EM() ? gambarBlok(t) : t.isi : t.isi;
function ingatBlok(t) { const s = JSON.stringify([t.blok, t.tema, t.kepala, t.kaki]); if (t.jejak[t.ke] === s) return; t.jejak = [...t.jejak.slice(0, t.ke + 1), s].slice(-60); t.ke = t.jejak.length - 1; }
const ubahBlok = (t, f) => { f(); t.kotor.add('isi'); t.sumber = 'blok'; ingatBlok(t); render(true); };
const adaIsi = t => t.sumber === 'html' ? !!t.isi.trim() : t.blok.some(b => !['spacer', 'divider'].includes(b.type) && Object.values(b.props || {}).some(v => typeof v === 'string' && v.trim() && v.trim() !== 'Halo {{name}},'));

const kolomSurat = (k, l, v, o = {}) => `<div class="${o.s ? '' : 'penuh'}"><label class="label" for="s-${k}">${l}${o.w ? '<span class="wajib" aria-hidden="true"> wajib</span>' : ''}</label><input class="in" id="s-${k}" data-surat="${k}" ${o.max ? `maxlength="${o.max}"` : ''} ${o.p ? `placeholder="${esc(o.p)}"` : ''} value="${esc(v)}" autocomplete="off">${o.h ? `<p class="bantu" id="s-${k}-h">${o.h}</p>` : ''}</div>`;
function kolomBlok(kunci, props, [k, l, j, h], i) {
  const id = `b-${kunci}-${k}`, a = `id="${id}" data-blok="${esc(kunci)}:${k}"`, v = props[k] ?? '', ket = h ? `<p class="bantu">${h}</p>` : '';
  if (j === 'switch') return `<label class="switch penuh"><span>${l}</span><input ${a} type="checkbox" role="switch" ${v ? 'checked' : ''}></label>`;
  if (Array.isArray(j)) return `<div><label class="label" for="${id}">${l}</label><select class="in" ${a}>${opsi(j.some(o => o[0] === v) || !v ? j : [[v, v], ...j], v)}</select></div>`;
  if (j === 'color') return `<div><label class="label" for="${id}">${l}</label><input class="in warna" ${a} type="color" value="${/^#[0-9a-f]{6}$/i.test(v) ? v : '#0f172a'}"></div>`;
  if (j === 'links') return `<div class="penuh"><label class="label" for="${id}">${l}</label><textarea class="in" ${a} rows="4">${esc((Array.isArray(v) ? v : []).map(x => `${x.label} | ${x.url}`).join('\n'))}</textarea>${ket}</div>`;
  if (j === 'area' || j === 'kode') return `<div class="penuh"><label class="label" for="${id}">${l}</label><textarea class="in ${j === 'kode' ? 'kode' : ''}" ${a} rows="${j === 'kode' ? 7 : 5}" ${j === 'kode' ? 'spellcheck="false"' : ''}>${esc(v)}</textarea>${ket}</div>`;
  if (j === 'gambar') return `<div class="penuh"><span class="label">${l}</span><label class="unggah">${ic('img')}<span><b>${v ? 'Ganti gambarnya' : 'Pilih gambar'}</b><small>JPG, PNG, WebP, atau GIF, paling besar 5 MB</small></span><input type="file" id="${id}-f" data-gambar="${esc(kunci)}:${k}" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Unggah gambar"></label><input class="in" style="margin-top:6px" ${a} value="${esc(v)}" placeholder="atau tempel alamat https://" aria-label="${l}"></div>`;
  return `<div class="${l.length > 22 || /[uU]rl|url/.test(k) ? 'penuh' : ''}"><label class="label" for="${id}">${l}</label><input class="in" ${a} value="${esc(v)}" autocomplete="off">${ket}</div>`;
}
const cuplik = b => { const p = b.props || {}; return teks(p.text || p.content || p.label || p.title || p.ticker || p.caption || p.alt || p.code || '').replace(/\s+/g, ' ').slice(0, 70); };
function kartuBlok(t, kunci, type, props, i) {
  const [nama, isi] = BLOK[type] || [type, []], buka = t.buka === kunci, tetap = i == null, mati = tetap && !props[type === 'kepala' ? 'showHeader' : 'showFooter'];
  return `<li class="${buka ? 'buka' : ''}"><div class="kop"><button type="button" class="nm" data-do="email.blok:buka:${esc(kunci)}" aria-expanded="${buka}">${ic(buka ? 'down' : 'fwd')}<span><b>${nama}</b><small>${tetap ? mati ? 'disembunyikan' : 'tampil' : `${t.blok[i].contoh ? '<span class="warn">isi contoh.</span> ' : ''}${esc(cuplik({ props }))}`}</small></span></button>${tetap ? '' : `<button type="button" class="ib" data-do="email.blok:naik:${i}" aria-label="Naikkan ${nama}" ${i ? '' : 'disabled'}>${ic('upw')}</button><button type="button" class="ib" data-do="email.blok:turun:${i}" aria-label="Turunkan ${nama}" ${i < t.blok.length - 1 ? '' : 'disabled'}>${ic('down')}</button>`}</div>
    ${buka ? `<div class="fields dua-">${isi.map(c => kolomBlok(kunci, props, c)).join('')}</div><div class="alat">${tetap ? B('Kembalikan ke bawaan', `email.blok:bawaan:${kunci}`) : B('Gandakan', `email.blok:ganda:${i}`) + (t.blok.length > 1 ? B('Hapus blok', `email.blok:buang:${i}`, 'bad') : '')}</div>` : ''}</li>`;
}
const susunBlok = t => `<div class="alat"><select class="in pilihan" data-ke aria-label="Tambah blok"><option value="" selected disabled>Tambah blok</option>${opsi([...Object.entries(PAKET_BLOK).map(([k, v]) => ['email.tambah:' + k, v[0]]), ...EM().jenis.filter(k => BLOK[k]).map(k => ['email.tambah:' + k, BLOK[k][0]])])}</select>${seg('temasurat', t.tema, GAYA_EMAIL, 'Gaya email').replaceAll('data-do="set:temasurat:', 'data-do="email.tema:')}<span class="dua-tombol"><button type="button" class="ib kotak" data-do="email.mundur:-1" aria-label="Urungkan" ${t.ke > 0 ? '' : 'disabled'}>${ic('back')}</button><button type="button" class="ib kotak" data-do="email.mundur:1" aria-label="Ulangi" ${t.ke < t.jejak.length - 1 ? '' : 'disabled'}>${ic('fwd')}</button></span></div>
  <ul class="blok">${kartuBlok(t, 'kepala', 'kepala', t.kepala)}${t.blok.map((b, i) => kartuBlok(t, b.id, b.type, b.props || {}, i)).join('')}${kartuBlok(t, 'kaki', 'kaki', t.kaki)}</ul>`;

/* Mengganti teks di dalam HTML tanpa menyentuh kode di sekitarnya. pot = letak tiap potongan teks. */
const bukaKode = s => { const e = document.createElement('textarea'); e.innerHTML = s; return e.value; };
function potongHtml(html) {
  const l = []; let i = 0; const ambil = (a, b) => { const s = html.slice(a, b); if (/[^\s\u00a0\u200b-\u200d\ufeff]/.test(bukaKode(s))) l.push([a + /^\s*/.exec(s)[0].length, b - /\s*$/.exec(s)[0].length]); };
  for (const m of html.matchAll(/<!--[\s\S]*?-->|<(style|script|head|title)\b[\s\S]*?<\/\1\s*>|<[^>]*>/gi)) { if (m.index > i) ambil(i, m.index); i = m.index + m[0].length; }
  if (i < html.length) ambil(i, html.length); return l;
}
function gantiTeks(t, k, v) {
  const [a, b] = t.pot[k], baru = v.replace(/\s*[\r\n]+\s*/g, ' ').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'), beda = baru.length - (b - a);
  t.isi = t.isi.slice(0, a) + baru + t.isi.slice(b); t.pot[k][1] += beda; for (let i = k + 1; i < t.pot.length; i++) { t.pot[i][0] += beda; t.pot[i][1] += beda; }
}
const susunTeks = t => { t.pot ||= potongHtml(t.isi); return t.pot.length ? `<p class="bantu" style="margin:0 0 12px">Tiap kotak satu potong tulisan di email. Tata letak dan warnanya tetap. {{name}} dan {{email}} diganti nama dan email penerima.</p><div class="fields">${t.pot.slice(0, 300).map(([a, b], i) => { const v = bukaKode(t.isi.slice(a, b)).replace(/\s+/g, ' '); return v.length > 60 ? `<textarea class="in" id="s-t${i}" data-potong="${i}" rows="${Math.min(8, Math.ceil(v.length / 48) + 1)}" aria-label="Tulisan ${i + 1}">${esc(v)}</textarea>` : `<input class="in" id="s-t${i}" data-potong="${i}" aria-label="Tulisan ${i + 1}" value="${esc(v)}">`; }).join('')}</div>${t.pot.length > 300 ? '<p class="bantu">Sisanya diubah lewat kode HTML.</p>' : ''}` : empty('Belum ada tulisannya', 'Tulis lewat kode HTML, atau susun dari blok.'); };
const susunKode = t => `<div class="alat">${B('+ {{name}}', 'email.sisip:name')}${B('+ {{email}}', 'email.sisip:email')}<label class="btn pilih-file">${ic('import')}Unggah .html<input type="file" id="s-html" data-berkashtml accept=".html,.htm,.txt" aria-label="Unggah file HTML"></label>${EM() ? B('Instruksi buat AI', 'open:emailprompt:x') : ''}</div><textarea class="in kode" id="s-isi" data-surat="isi" rows="22" spellcheck="false" aria-label="Kode HTML email">${esc(isiKini(t))}</textarea><p class="bantu" id="s-isi-h">${nf(isiKini(t).length)} karakter</p>`;
const CARA = [['blok', 'Blok'], ['teks', 'Teks'], ['html', 'Kode HTML']];
function bagianIsi(t) {
  if (t.mode === 'brevo_template') return sec('Isi', 'Isinya diatur di Brevo', `<div class="fields dua-">${kolomSurat('template', 'Nomor template Brevo', t.template ?? '', { w: 1, s: 1 })}</div>`);
  const siap = EM(); if (!siap) alatEmail();
  const tunggu = muatAlat === 'gagal' || !K('email').alat ? empty('Penyusun bloknya gagal dimuat', 'Isi tetap bisa diubah lewat Teks atau Kode HTML.', B('Coba lagi', 'email.alat:x')) : `<div class="rangka" role="status" aria-label="Memuat editor"><div class="isi">${'<i class="g"></i>'.repeat(4)}</div></div>`;
  return sec('Isi', '', `<div class="alat">${seg('cara', t.cara, CARA, 'Cara mengubah isi').replaceAll('data-do="set:cara:', 'data-do="email.cara:')}${siap ? B('Pakai template', 'open:emailtemplat:x') + B('Isi dari publikasi', 'open:emailpub:x') : ''}</div>${t.cara === 'blok' ? !siap ? tunggu : t.sumber === 'blok' ? susunBlok(t) : empty('Email ini belum memakai blok', 'Isinya HTML jadi. Ganti tulisannya lewat Teks, atau mulai lagi dari blok kosong.', B('Mulai dari blok kosong', 'open:yakin:email.kosong:x')) : t.sumber === 'blok' && !siap && t.kotor.has('isi') ? tunggu : t.cara === 'teks' ? susunTeks(t) : susunKode(t)}`);
}
function bagianPenerima(t) {
  const pil = t.pilih[t.target], l = t.target === 'role' ? K('email').peran : t.target === 'subscription_status' ? Object.entries(LANGGANAN).filter(([k]) => k !== 'cancelled' || pil.includes(k)).map(([k, v]) => [k, ...v]) : [], asing = (pil || []).filter(k => !l.some(x => x[0] === k)), manual = /manual|csv/.test(t.target);
  const sasaran = Object.entries(TARGET_EMAIL).filter(([k]) => k !== 'custom_csv' || t.target === k);
  return sec('Penerima', `<span id="s-jml">${jumlahKini(t.target, pil || [], manual ? pecahAlamat(t.emails) : [])}</span>`, `<label class="sr" for="s-target">Kelompok penerima</label><select class="in" id="s-target" data-surat="target">${opsi(sasaran, t.target)}</select>${pil ? `<ul class="saklar dua-" style="margin-top:8px">${[...l, ...asing.map(k => [k, k, 'Nggak ada di situs, hapus centangnya'])].map(([k, n, h]) => `<li><label class="switch"><span>${esc(n)}<small>${esc(h)}</small></span><input class="cek" type="checkbox" data-pilihsurat="${esc(k)}" id="s-p-${esc(k)}" ${pil.includes(k) ? 'checked' : ''}></label></li>`).join('')}</ul>` : ''}${manual ? `<textarea class="in" style="margin-top:8px" id="s-emails" data-surat="emails" rows="6" aria-label="Daftar alamat email" placeholder="budi@contoh.id&#10;Sari Dewi &lt;sari@contoh.id&gt;" spellcheck="false">${esc(t.emails)}</textarea><p class="bantu" id="s-emails-h">${ketAlamat(t)}</p>` : ''}`);
}
const ketAlamat = t => { const l = pecahAlamat(t.emails), s = l.filter(x => !alamatSah(x)); return s.length ? `<span class="warn">${s.length} alamat belum benar: ${esc(s.slice(0, 3).join(', '))}</span>` : 'Satu per baris, atau dipisah koma, titik koma, atau spasi. Bisa tempel banyak sekaligus.'; };
const kotakSkor = t => { if (!EM() || t.mode === 'brevo_template') return ''; const r = EM().skor(t.subjek, isiKini(t), t.alamat), w = r.score >= 80 ? 'up' : r.score >= 55 ? 'warn' : 'down', l = r.issues.filter(x => x.deduction); return `<p><b class="${w}">Skor inbox ${r.score} dari 100.</b> <span class="mt">${r.score >= 80 ? 'Aman, kemungkinan besar masuk inbox.' : 'Bisa masuk spam. Rapikan yang di bawah ini.'}</span></p>${l.length ? `<ul class="checks">${l.map(x => `<li class="no">${ic('need')}<span>${esc(x.title)}, minus ${x.deduction}</span><small>${esc(x.description)}</small></li>`).join('')}</ul>` : ''}${r.suggestions.length ? `<ul class="polos-">${r.suggestions.map(x => `<li>Ganti <b>${esc(x.word)}</b> jadi <b>${esc(x.replacement)}</b></li>`).join('')}</ul>` : ''}`; };
const suratKini = t => t.mode === 'brevo_template' ? '' : jadiSurat(isiKini(t), t.subjek, t.nama);
KEL.emailtulis = {
  butuh: ['email'], label: 'Email Marketing', ket: 'Simpan dulu, lalu cek pratinjaunya, kirim tes, dan baru kirim atau jadwalkan.',
  judul: () => { const t = tulis(); return t.muat ? 'Memuat email' : !t.kotor ? 'Emailnya nggak ketemu' : t.id === 'baru' ? 'Buat email' : `Ubah ${esc(t.judul || 'email')}`; },
  alat: () => { const t = tulis(); return `<a class="btn" href="#kelola-email${t.kotor && t.id !== 'baru' ? 'lihat-' + esc(t.id) : ''}">${ic('back')}Kembali</a>${t.kotor && !t.larang ? (t.kotor.size ? B('Buang perubahan', 'open:yakin:email.buang:x') : '') + B(ic('save') + 'Simpan', 'email.simpan:x', 'main') : ''}`; },
  isi: () => {
    const t = tulis(); if (t.muat) return kerangka(); if (!t.kotor) return grid(polos(empty('Emailnya nggak ketemu', esc(t.galat || 'Mungkin sudah dihapus.'))));
    if (t.larang) return grid(polos(empty('Email ini nggak bisa diubah lagi', esc(t.larang), `<a class="btn" href="#kelola-emaillihat-${esc(t.id)}">Lihat laporannya</a>`)));
    return grid(`<div class="w7 tumpuk">${t.beda ? `<section class="sec"><div class="isi"><ul class="checks"><li class="no">${ic('need')}<span>Email ini sudah diubah orang lain sejak kamu mulai. Salin dulu bagianmu, lalu tekan Buang perubahan buat memuat versi terbaru.</span></li></ul></div></section>` : ''}${t.status === 'scheduled' ? `<section class="sec"><div class="isi"><ul class="checks"><li class="no">${ic('need')}<span>Email ini sudah terjadwal. Kalau disimpan, jadwalnya berhenti dulu dan perlu dikonfirmasi lagi.</span></li></ul></div></section>` : ''}
      ${sec('Judul dan pengirim', '', `<div class="fields dua-">${kolomSurat('judul', 'Nama email', t.judul, { w: 1, max: 255, h: 'Cuma kelihatan di dashboard' })}${kolomSurat('subjek', 'Subjek', t.subjek, { w: t.mode !== 'brevo_template', max: 255, h: `${t.subjek.length} karakter, paling enak dibaca 30 sampai 65` })}${kolomSurat('nama', 'Nama pengirim', t.nama, { max: 255, s: 1 })}<div><span class="label">Email pengirim</span><p class="in diam-">${esc(t.alamat || 'bawaan server')}</p></div></div>`)}
      ${bagianPenerima(t)}${bagianIsi(t)}
      ${sec('Lampiran', t.lampir.length ? `${t.lampir.length} file` : 'Boleh kosong', `${t.lampir.length ? `<ul class="queue">${t.lampir.map((a, i) => `<li><div class="row is-flat"><span><b>${esc(a.name)}</b><small>${ukuranUnggah(a.size)}</small></span></div><button type="button" class="ib" data-do="email.lepas:${i}" aria-label="Lepas ${esc(a.name)}">${ic('x')}</button></li>`).join('')}</ul>` : ''}<label class="unggah">${ic('import')}<span><b>Tambah lampiran</b><small>PDF, Word, Excel, PowerPoint, CSV, ZIP, atau gambar, paling besar 15 MB per file</small></span><input type="file" id="s-lampir" data-lampir multiple accept=".pdf,.xlsx,.xls,.csv,.doc,.docx,.ppt,.pptx,.zip,.png,.jpg,.jpeg" aria-label="Tambah lampiran"></label>`)}
      <div class="alat">${B(ic('save') + 'Simpan', 'email.simpan:x', 'main')}</div></div>`,
      t.mode === 'brevo_template' ? '' : `<div class="w5 lengket">${sec('Pratinjau', '', `${bingkaiSurat(suratKini(t))}<div id="s-skor" class="skor">${kotakSkor(t)}</div>`, lebarSurat())}</div>`);
  },
};
/* Selama mengetik cuma pratinjau, skor, dan keterangannya yang diperbarui */
let jedaSurat;
const segarPratinjau = t => { clearTimeout(jedaSurat); jedaSurat = setTimeout(() => { const e = $('surat-pra'); if (!e || S.tab !== 'emailtulis') return; e.setAttribute('srcdoc', suratKini(t)); $('s-skor').innerHTML = kotakSkor(t); }, 450); };
const isianBlok = (t, kunci) => kunci === 'kepala' ? t.kepala : kunci === 'kaki' ? t.kaki : t.blok.find(b => b.id === kunci)?.props;
document.addEventListener('input', e => {
  const d = e.target.dataset || {}; if (d.logq) { const id = d.logq, v = e.target.value; clearTimeout(jedaSurat); jedaSurat = setTimeout(() => { Object.assign(atur(id), { cari: v.trim(), hal: 1 }); render(true); }, 400); return; }
  if (!(d.surat || d.blok || d.potong != null) || S.tab !== 'emailtulis') return;
  const t = tulis(), v = e.target.type === 'checkbox' ? e.target.checked : e.target.value; if (!t.kotor) return;
  if (d.blok) { const [kunci, k] = pisah(d.blok), p = isianBlok(t, kunci); if (!p) return; p[k] = k === 'links' ? v.split('\n').map(s => s.split('|').map(x => x.trim())).filter(x => x[0] || x[1]).map(([label, url]) => ({ label, url: url || 'https://researchavenir.com' })) : v; const b = t.blok.find(x => x.id === kunci); if (b) delete b.contoh; t.kotor.add('isi'); }
  else if (d.potong != null) { gantiTeks(t, +d.potong, v); t.kotor.add('isi'); t.sumber = 'html'; }
  else {
    if (d.surat === 'isi') { t.sumber = 'html'; delete t.pot; $('s-isi-h').textContent = `${nf(v.length)} karakter`; }
    t[d.surat] = v; t.kotor.add({ emails: 'target' }[d.surat] || d.surat);
    /* Subjek ikut tertulis di dalam email yang disusun dari blok */
    if (d.surat === 'subjek') { $('s-subjek-h').textContent = `${v.length} karakter, paling enak dibaca 30 sampai 65`; if (t.sumber === 'blok' && t.mode !== 'brevo_template') t.kotor.add('isi'); }
    if (d.surat === 'emails') { $('s-emails-h').innerHTML = ketAlamat(t); $('s-jml').innerHTML = jumlahKini(t.target, [], pecahAlamat(v)); }
  }
  segarPratinjau(t);
});
document.addEventListener('change', e => {
  const d = e.target.dataset || {}; if (d.logst) { Object.assign(atur(d.logst), { st: e.target.value, hal: 1 }); return render(true); }
  if (S.tab !== 'emailtulis') return; const t = tulis(); if (!t.kotor) return;
  if (d.surat === 'target') return render(true);
  if (d.pilihsurat) { const l = t.pilih[t.target], i = l.indexOf(d.pilihsurat); e.target.checked ? i < 0 && l.push(d.pilihsurat) : i >= 0 && l.splice(i, 1); t.kotor.add('target'); return render(true); }
  if (d.blok && t.sumber === 'blok') { ingatBlok(t); if (e.target.tagName === 'SELECT' || e.target.type === 'checkbox') render(true); }
  const f = [...(e.target.files || [])]; if (!f.length) return;
  if (d.gambar) { const [kunci, k] = pisah(d.gambar); e.target.value = ''; if (!/^image\//.test(f[0].type) || f[0].size > 5242880) return toast('Gambarnya harus JPG, PNG, WebP, atau GIF, paling besar 5 MB'); change('email.image', { file: f[0], nama: f[0].name, besar: f[0].size }, 'Gambar diunggah', 'Email', ref => { const p = isianBlok(t, kunci); if (p) { p[k] = ref.url; if (k === 'url' && !p.alt) p.alt = f[0].name; if (kunci === 'kepala') p.logoType = 'image'; const b = t.blok.find(x => x.id === kunci); if (b) delete b.contoh; t.kotor.add('isi'); ingatBlok(t); } }); }
  if ('lampir' in d) { e.target.value = ''; for (const x of f) { if (x.size > 15728640) { toast(`${x.name} lebih dari 15 MB`); continue; } change('email.file', { file: x, nama: x.name, besar: x.size }, `Lampiran ${x.name} diunggah`, 'Email', ref => { t.lampir.push(ref.file); t.kotor.add('lampir'); }); } }
  if ('berkashtml' in d) { if (!/\.(html?|txt)$/i.test(f[0].name)) return toast('Filenya harus .html atau .htm'); f[0].text().then(s => { Object.assign(t, { isi: s, sumber: 'html', cara: 'html' }); delete t.pot; t.kotor.add('isi'); render(true); toast(`${f[0].name} dimuat`); }); }
});
const temaJudul = (blok, tema) => { for (const b of blok) if (b.type === 'title') { const c = b.props.color; if (tema === 'dark' ? !c || c === '#0f172a' : !c || c === '#ffffff') b.props.color = tema === 'dark' ? '#ffffff' : '#0f172a'; } return blok; };
Object.assign(ACT, {
  'email.cara'(c) { const t = tulis(); if (t.sumber === 'blok' && c !== 'blok') { t.isi = isiKini(t); delete t.pot; } t.cara = c; render(true); },
  'email.tema'(g) { const t = tulis(); ubahBlok(t, () => { t.tema = g; temaJudul(t.blok, g); }); },
  'email.mundur'(n) { const t = tulis(), s = t.jejak[t.ke + +n]; if (!s) return; t.ke += +n; [t.blok, t.tema, t.kepala, t.kaki] = JSON.parse(s); t.kotor.add('isi'); render(true); },
  'email.tambah'(k) { const t = tulis(); ubahBlok(t, () => { const baru = (PAKET_BLOK[k]?.[1] || [k]).map(j => EM().blokBaru(j)); for (const b of baru) if (['product', 'dynamic', 'text', 'title', 'video'].includes(b.type)) b.contoh = true; temaJudul(baru, t.tema); t.blok.push(...baru); t.buka = baru[0].id; }); },
  'email.blok'(apa, i) {
    const t = tulis(); if (apa === 'buka') { t.buka = t.buka === i ? '' : i; return render(true); }
    ubahBlok(t, () => { if (apa === 'bawaan') { t[i] = { ...(i === 'kepala' ? KEPALA : KAKI) }; return; } i = +i; const l = t.blok; if (apa === 'naik' && i) l.splice(i - 1, 0, l.splice(i, 1)[0]); if (apa === 'turun') l.splice(i + 1, 0, l.splice(i, 1)[0]); if (apa === 'ganda') { const b = { ...salinan(l[i]), id: 'blk_' + idBaru('') }; l.splice(i + 1, 0, b); t.buka = b.id; } if (apa === 'buang' && l.length > 1) l.splice(i, 1); });
  },
  'email.sisip'(k) { const t = tulis(), e = $('s-isi'), a = e.selectionStart ?? e.value.length; e.setRangeText(`{{${k}}}`, a, e.selectionEnd ?? a, 'end'); e.focus(); e.dispatchEvent(new Event('input', { bubbles: true })); t.kotor.add('isi'); },
  'email.lepas'(i) { const t = tulis(); t.lampir.splice(+i, 1); t.kotor.add('lampir'); render(true); },
  'email.simpan'() {
    const t = tulis(), salah = (id, p) => { toast(p); $(id)?.focus(); }; if (!t.kotor) return;
    if (!t.judul.trim()) return salah('s-judul', 'Nama emailnya belum diisi');
    if (t.mode !== 'brevo_template') { if (!t.subjek.trim()) return salah('s-subjek', 'Subjeknya belum diisi'); if (!adaIsi(t)) return salah('s-isi', 'Isi emailnya masih kosong'); if (t.sumber === 'blok' && !EM() && (t.id === 'baru' || t.kotor.has('isi'))) return toast('Penyusun bloknya belum siap. Tunggu sebentar'); } else if (!/^\d+$/.test(String(t.template).trim())) return salah('s-template', 'Nomor templatenya harus angka');
    const pil = t.pilih[t.target], manual = /manual|csv/.test(t.target), l = manual ? pecahAlamat(t.emails) : [];
    if (pil && !pil.length) return salah('s-target', 'Pilih minimal satu kelompok penerima'); if (manual && (!l.length || l.some(x => !alamatSah(x)))) return salah('s-emails', l.length ? 'Ada alamat email yang belum benar' : 'Isi alamat emailnya dulu');
    const semua_ = { judul: t.judul.trim(), subjek: t.subjek.trim(), isi: isiKini(t), nama: t.nama.trim(), alamat: t.alamat, target: t.target, lampir: t.lampir, template: t.template }, baru = t.id === 'baru', data = {};
    for (const k in semua_) if (baru ? k !== 'template' : t.kotor.has(k)) data[k] = semua_[k];
    if ('isi' in data && t.sumber === 'blok') data.susunan = JSON.stringify({ blok: t.blok, tema: t.tema, kepala: t.kepala, kaki: t.kaki });
    if ('target' in data) Object.assign(data, pil ? { pilih: pil } : {}, manual ? { emails: l } : {});
    if (!baru && !Object.keys(data).length) return pergi('#kelola-emaillihat-' + t.id);
    change(t.status === 'scheduled' ? 'email.draft' : 'email.save', { ...(baru ? {} : { id: t.id, sidik: t.sidik }), ...data }, `Email ${t.judul.trim()} disimpan sebagai draft`, 'Email', ref => { delete TULIS[t.id]; lupaSurat(ref.id); segarEmail(); pergi('#kelola-emaillihat-' + ref.id); });
  },
});
/* Pindah halaman di dashboard nggak menghapus isian editor. Menutup tabnya baru menghapus, jadi ditanya dulu. */
addEventListener('beforeunload', e => { if (Object.values(TULIS).some(t => t.kotor.size)) e.preventDefault(); });
YAKIN['email.buang'] = () => ({ judul: 'Buang perubahan?', isi: 'Semua yang belum disimpan di editor ini hilang. Email yang tersimpan nggak berubah.', tombol: 'Buang', lakukan: () => { delete TULIS[nomorTulis()]; closeD(); render(true); } });
YAKIN['email.kosong'] = () => ({ judul: 'Mulai dari blok kosong?', isi: 'Isi email yang sekarang di editor diganti. Yang tersimpan baru berubah kalau kamu menekan Simpan.', tombol: 'Mulai kosong', lakukan: () => { const t = tulis(); isiBlok(t, [EM().blokBaru('text')], 'light'); t.blok[0].props.content = 'Halo {{name}},\n\n'; ingatBlok(t); closeD(); render(true); } });
function isiBlok(t, blok, tema) { Object.assign(t, { blok: temaJudul(salinan(blok), tema), tema, sumber: 'blok', cara: 'blok' }); t.buka = t.blok[0]?.id || ''; t.kotor.add('isi'); ingatBlok(t); }
const gantiIsi = t => adaIsi(t) ? '<p class="say"><b class="warn">Isi yang sekarang di editor diganti.</b> Bisa diurungkan lewat tombol panah di atas blok, selama isinya memang blok.</p>' : '';
DET.emailtemplat = () => EM() && ({ title: 'Pakai template', body: `${gantiIsi(tulis())}<p class="say">Isi template cuma contoh, termasuk kode saham dan target harganya. Ganti semuanya sebelum dikirim.</p>${Object.entries(JENIS_EMAIL).map(([k, j]) => `<div><h3>${j[0]}</h3><div class="alat" style="margin:6px 0 0">${GAYA_EMAIL.map(([g, l]) => { const x = EM().template.find(y => y.kat === k && y.gaya === g); return x ? B(l, 'email.templat:' + x.id) : ''; }).join('')}</div></div>`).join('')}<div><h3>Lainnya</h3><div class="alat" style="margin:6px 0 0">${B('Ajakan langganan', 'email.templat:langganan')}${B('Kosong', 'email.templat:kosong')}</div></div>`, foot: '' });
ACT['email.templat'] = id => {
  const t = tulis(), x = EM().template.find(y => y.id === id), j = x && JENIS_EMAIL[x.kat], p = K('email').pengirim;
  if (id === 'kosong') { isiBlok(t, [{ ...EM().blokBaru('text'), props: { content: 'Halo {{name}},\n\n' } }], 'light'); } else if (!x) isiBlok(t, EM().blokLangganan(), 'light');
  else {
    isiBlok(t, EM().blokTemplate(id).map(b => ['title', 'text', 'product', 'dynamic', 'video'].includes(b.type) ? { ...b, contoh: true } : b), x.gaya);
    if (!t.subjek || t.subjek[0] === '[' || EM().template.some(y => y.subjek === t.subjek)) { t.subjek = x.subjek; t.kotor.add('subjek'); }
    if (t.id === 'baru') { if (!t.judul || t.judul[0] === '[') { t.judul = `${j[1]} ${blnPendek(T)} ${at(T).getUTCFullYear()}`; t.kotor.add('judul'); } t.nama = p.nama || j[3]; t.alamat = p.email || j[2]; }
  }
  closeD(); render(true);
};
DET.emailpub = () => {
  const c = S.pub ||= { j: 'research', q: '' }, d = ambilSekali(`pub:${c.j}:${c.q}`, () => API.menu('email', { publikasi: c.j, cari: c.q }));
  return { title: 'Isi dari publikasi', body: `${gantiIsi(tulis())}<div class="filters f2"><input class="in" type="search" id="d-pubq" data-pubq placeholder="Cari judul" aria-label="Cari judul" value="${esc(c.q)}"><select class="in" id="d-pubj" data-pubj aria-label="Jenis tulisan">${opsi([['research', 'Riset'], ['news', 'Berita'], ['article', 'Artikel']], c.j)}</select></div>${d.muat ? '<p class="say" role="status">Mencari tulisan.</p>' : d.galat ? empty('Gagal dimuat', esc(d.galat)) : d.rows.length ? `<ul class="queue">${d.rows.map((x, i) => `<li>${row({ do: 'email.pub:' + i, title: x.title, sub: esc(x.date || '') })}</li>`).join('')}</ul>` : empty('Nggak ada yang cocok', 'Cuma tulisan yang sudah terbit yang muncul di sini.')}`, foot: '' };
};
ACT['email.pub'] = i => { const c = S.pub, x = S.naskah[`pub:${c.j}:${c.q}`]?.rows?.[+i], t = tulis(); if (!x) return; isiBlok(t, EM().blokPublikasi(x), t.tema); t.subjek = `[${x.typeBadge}] ${x.title}`.slice(0, 255); t.judul = `[Publikasi] ${x.title}`.slice(0, 255); t.kotor.add('subjek').add('judul'); closeD(); render(true); toast('Isinya dimuat dari publikasi'); };
document.addEventListener('input', e => { if (!('pubq' in (e.target.dataset || {}))) return; const v = e.target.value.trim(); clearTimeout(jedaSurat); jedaSurat = setTimeout(() => { S.pub.q = v; $('insp').dataset.jaga = '1'; paintInsp(); }, 400); });
document.addEventListener('change', e => { if ('pubj' in (e.target.dataset || {})) { S.pub.j = e.target.value; paintInsp(); } });
DET.emailprompt = () => ({ title: 'Instruksi buat AI', body: `<p class="say">Salin instruksinya ke Claude atau ChatGPT. Kode HTML yang dihasilkan ditempel di Kode HTML.</p><div class="fields">${[['d-topik', 'Topik', tulis().subjek], ['d-orang', 'Pembacanya', 'Investor Saham & Member Pro Avenir'], ['d-ajakan', 'Ajakannya', 'Membaca analisis lengkap di platform Avenir Research']].map(([id, l, v]) => `<div><label class="label" for="${id}">${l}</label><input class="in" id="${id}" value="${esc(v)}"></div>`).join('')}<div><label class="label" for="d-poin">Poin utama</label><textarea class="in" id="d-poin" rows="4" placeholder="- Laba bersih naik 14% dari tahun lalu"></textarea></div></div>`, foot: B('Tutup', 'close') + B('Salin instruksi', 'email.prompt:x', 'main') });
ACT['email.prompt'] = () => copy(EM().prompt({ category: 'Riset Emiten & Pasar Modal', topic: $('d-topik').value, targetAudience: $('d-orang').value, keyHighlights: $('d-poin').value, ctaGoal: $('d-ajakan').value }), 'Instruksi disalin');
}
