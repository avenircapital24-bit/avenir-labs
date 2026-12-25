/* ================= Notifikasi =================
   Pesan di lonceng situs. Aturan lamanya tetap: membuat notifikasi selalu langsung mengirim email ke penerimanya, tanggal cuma tulisan di notifikasinya. */
{
const SPESIFIK = 'Pilih Email Spesifik (Multi-Select)';
/* Dua kelompok di tengah belum pernah dipisahkan server, jadi ditulis apa adanya supaya nggak ada yang salah kirim */
const TUJUAN_NOTIF = { 'Semua User': ['Semua akun', 'termasuk pelanggan buletin'], 'Mitra & Subscriber Aktif': ['Mitra dan subscriber aktif', 'sekarang masih terkirim ke semua akun'], 'User Trial': ['User trial', 'sekarang masih terkirim ke semua akun'], [SPESIFIK]: ['Alamat tertentu', 'cuma alamat yang kamu isi'] };
const tertentu = x => x.emails.length > 0 || !(x.kelompok in TUJUAN_NOTIF) || x.kelompok === SPESIFIK;
const sasaran = x => tertentu(x) ? x.emails.length === 1 ? x.emails[0] : x.emails.length ? `${nf(x.emails.length)} alamat` : 'Daftar alamatnya rusak' : TUJUAN_NOTIF[x.kelompok][0];
const pukulRapi = s => s.replace(':', '.');
const lamaKirim = n => { const m = Math.ceil(n * 2 / 60); return n < 2 ? 'langsung' : m < 60 ? `sekitar ${m} menit` : `sekitar ${nf(m / 60, 1)} jam`; };
KEL.notifikasi = {
  label: 'Notifikasi', ket: 'Pesan di lonceng situs, sekaligus dikirim lewat email ke penerimanya.',
  judul: d => d.semua ? `${nf(d.semua)} notifikasi ada di lonceng situs` : 'Belum ada notifikasi', alat: () => csvBtn('l.notifikasi') + B(ic('plus') + 'Buat notifikasi', 'open:form:notifikasi', 'main'),
  angka: d => { const l = d.rows, a = l[0]; return [['Semua', nf(d.semua), 'yang pernah dibuat'], ['30 hari terakhir', nf(l.filter(x => x.buat != null && x.buat >= T - 29).length), 'notifikasi baru'], ['Terakhir dibuat', a?.buat != null ? tgl(a.buat) : '-', a?.buat != null ? lama(a.buat) : 'belum ada']]; },
  isi: d => grid(d.ingat ? '' : polos(`<p class="say"><b class="warn">Penerimanya belum tercatat di server.</b> Database belum punya kolom buat menyimpannya. Penerima yang kamu pilih tetap dipakai waktu notifikasi dibuat, tapi mengirim emailnya lagi selalu ke semua akun.</p>`), polos(daftar('notifikasi'))),
};
L.notifikasi = {
  satuan: 'notifikasi', jauh: { lagi: true }, hint: 'Cari judul, tipe, atau link', data: () => K('notifikasi').rows, cari: x => `${x.judul} ${x.kat} ${x.url}`,
  saring: [{ k: 'kat', l: 'Semua tipe', o: () => [...new Set([...K('notifikasi').kategori, ...K('notifikasi').rows.map(x => x.kat)])], cocok: (x, v) => x.kat === v }],
  massal: [{ k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', 'hapus.notifikasi:' + l.map(x => x.id).join(',')) }],
  kolom: [{ l: 'Notifikasi', v: x => x.judul || 'Tanpa judul', sub: x => esc(x.ringkas.length > 110 ? x.ringkas.slice(0, 110) + '...' : x.ringkas) || esc(x.url), s: x => x.judul }, { l: 'Tipe', hp: '', v: x => cap(x.kat), s: x => x.kat, c: x => x.kat }, { l: 'Penerima email', hp: '', pos: 'status', v: x => esc(sasaran(x)), s: sasaran }, { l: 'Tanggal', hp: '', v: x => x.day == null ? '-' : tglJam(x.day, x.jam), s: x => x.day }],
  grup: { kol: 'Tanggal', f: x => x.day == null ? [0, 'Tanpa tanggal'] : perBulan(y => y.day)(x) },
  detail: x => ({ title: 'Notifikasi', body: `<div><p class="jdl">${esc(x.judul)}</p>${x.ringkas ? `<p class="say" style="margin-top:6px">${esc(x.ringkas)}</p>` : ''}</div>${facts([['Tipe', esc(x.kat)], ['Tanggal di lonceng', x.day == null ? '-' : `${thn(x.day)}, ${esc(x.jam)}`], ['Dibuat', x.buat == null ? '-' : thn(x.buat)], ['Penerima email', esc(sasaran(x))]])}${x.emails.length > 1 ? `<p class="say mt">${esc(x.emails.slice(0, 20).join(', '))}${x.emails.length > 20 ? `, dan ${nf(x.emails.length - 20)} lainnya` : ''}</p>` : ''}${/^(https?:\/\/|\/)/i.test(x.url) ? keluar(x.url, 'Buka linknya', 'link') : x.url ? `<p class="say mt">${esc(x.url)}</p>` : ''}`, foot: tombolHapus('notifikasi', x) + B('Kirim email lagi', 'notif.tanya:' + x.id) + tombolUbah('notifikasi', x) }),
  kosong: ['Belum ada notifikasi', 'Notifikasi pertama bisa dibuat dari sini.', B('Buat notifikasi', 'open:form:notifikasi', 'main')],
};
bisaHapus('notifikasi', 'notifikasi', 'hilang dari lonceng situs dan nggak bisa dikembalikan. Email yang sudah terkirim nggak ikut hilang.', ids => { buangBaris('notifikasi')(ids); K('notifikasi').semua = Math.max(0, K('notifikasi').semua - ids.length); });
let SIAP = null;
F.notifikasi = {
  judul: x => x ? 'Ubah notifikasi' : 'Buat notifikasi', ambil: r => { const x = cariBaris('notifikasi', r); return x && { ...x, kelompok: tertentu(x) ? SPESIFIK : x.kelompok, emails: x.emails.join('\n'), asli: x }; }, tombol: x => x ? 'Simpan' : 'Lanjut',
  pesan: x => x ? 'Cuma isi dan penerimanya yang berubah. Emailnya nggak dikirim lagi.' : 'Sebelum dikirim, jumlah penerimanya ditampilkan dulu buat dikonfirmasi.',
  isi: x => [{ k: 'kat', l: 'Tipe', t: 'select', d: 'ARTIKEL', o: () => pilihanSaja(K('notifikasi').kategori, x?.kat) },
    { k: 'judul', l: 'Judul', w: 1, max: 255, h: `<button type="button" class="taut" data-do="notif.pub:${x ? x.id : ''}">Isi dari tulisan yang sudah terbit</button>` }, { k: 'ringkas', l: 'Ringkasan', t: 'area', r: 3, h: K('notifikasi').ringkasan ? 'Tampil di isi emailnya' : 'Dipakai di emailnya, tapi belum bisa disimpan server' }, { k: 'url', l: 'Link', max: 255, p: 'https://researchavenir.com/...' },
    { t: 'judul', l: 'Penerima email' }, { k: 'kelompok', l: 'Kelompok', t: 'select', d: 'Semua User', o: () => Object.entries(TUJUAN_NOTIF).map(([k, v]) => [k, `${v[0]}, ${v[1]}`]) }, { k: 'emails', l: 'Daftar alamat', t: 'area', r: 3, h: `Diisi kalau kelompoknya alamat tertentu. Satu per baris atau dipisah koma. <button type="button" class="taut" data-do="notif.orang:${x ? x.id : ''}">Cari akun</button>` },
    ...(x ? [] : [{ t: 'judul', l: 'Tanggal di lonceng' }, { k: 'tgl', l: 'Tanggal', t: 'date', s: 1, w: 1, d: () => T }, { k: 'pukul', l: 'Jam, WIB', t: 'time', s: 1, w: 1, d: () => jamKini(), h: '<button type="button" class="taut" data-do="notif.waktu:kini">Sekarang</button> atau <button type="button" class="taut" data-do="notif.waktu:besok">besok 09.00</button>. Cuma tulisannya, emailnya tetap langsung dikirim' }])],
  cek: v => { const l = pecahAlamat(v.emails), s = l.filter(e => !alamatSah(e) || /</.test(e)); return v.kelompok === SPESIFIK ? !l.length ? ['emails', 'Isi minimal satu alamat'] : s.length ? ['emails', `Alamat ini belum benar: ${s.slice(0, 3).join(', ')}`] : null : l.length ? ['emails', 'Kosongkan daftar ini, atau ganti kelompoknya jadi alamat tertentu'] : null; },
  simpan: (v, x) => {
    const isi_ = { kat: v.kat, judul: v.judul, ringkas: v.ringkas, url: v.url, kelompok: v.kelompok, emails: v.kelompok === SPESIFIK ? pecahAlamat(v.emails) : [] };
    if (x) return { nama: 'notifikasi.update', data: { id: x.id, ...isi_ }, pesan: 'Notifikasi disimpan', jenis: 'Notifikasi', fn: ref => ubahBaris('notifikasi', x.id, ref.baris) };
    SIAP = { ...isi_, tgl: iso(v.tgl), hari: v.tgl, pukul: v.pukul }; ACT['notif.tanya']('baru');
  },
};
/* Isian form ditahan di DRAF, jadi yang dipilih di panel lain cukup ditaruh di sana sebelum kembali */
const keFormNotif = isi_ => { const c = S.stack.at(-2); if (!c) return; const k = c.k + ':' + c.id; DRAF[k] = { ...DRAF[k], ...isi_ }; $('insp').dataset.key = ''; S.stack.pop(); render(true); };
const CARI = { pub: '', orang: '' };
ACT['notif.pub'] = () => { CARI.kat = $('fm-kat').value; CARI.pub = ''; openD('notifpub', 'x', true); };
ACT['notif.orang'] = () => { CARI.orang = ''; openD('notiforang', 'x', true); };
ACT['notif.waktu'] = w => { $('fm-tgl').value = iso(w === 'besok' ? T + 1 : T); $('fm-pukul').value = w === 'besok' ? '09:00' : jamKini().replace('.', ':'); };
const muatCari = d => d.muat ? '<p class="say" role="status">Mencari.</p>' : d.galat ? empty('Gagal dimuat', esc(d.galat)) : '';
DET.notifpub = () => { const d = ambilSekali(`npub:${CARI.kat}:${CARI.pub}`, () => API.menu('notifikasi', { publikasi: CARI.kat, cari: CARI.pub })); return { title: 'Tulisan terbit', body: `<input class="in" type="search" id="d-nq" data-notifcari="pub" placeholder="Cari judul" aria-label="Cari judul" value="${esc(CARI.pub)}">${muatCari(d) || (d.rows.length ? `<ul class="queue">${d.rows.map((x, i) => `<li>${row({ do: 'notif.pilihpub:' + i, title: x.judul, sub: esc(x.kat) })}</li>`).join('')}</ul>` : empty('Nggak ada yang cocok', 'Cuma tulisan yang sudah terbit yang muncul di sini.'))}`, foot: B('Kembali', 'pop') }; };
ACT['notif.pilihpub'] = i => { const x = S.naskah[`npub:${CARI.kat}:${CARI.pub}`]?.rows?.[+i]; if (x) keFormNotif({ 'fm-kat': x.kat, 'fm-judul': x.judul.slice(0, 255), 'fm-ringkas': x.ringkas, 'fm-url': x.url }); };
DET.notiforang = () => { const d = CARI.orang.length < 2 ? { rows: [] } : ambilSekali('orang:' + CARI.orang, () => API.menu('notifikasi', { orang: CARI.orang })); return { title: 'Cari akun', body: `<input class="in" type="search" id="d-nq" data-notifcari="orang" placeholder="Nama atau email" aria-label="Cari akun" value="${esc(CARI.orang)}">${muatCari(d) || (d.rows.length ? `<ul class="queue">${d.rows.map(([e, n]) => `<li>${row({ do: 'notif.pilihorang:' + e, title: e, sub: esc(n) })}</li>`).join('')}</ul>` : CARI.orang.length < 2 ? '<p class="say mt">Ketik minimal 2 huruf.</p>' : empty('Nggak ada yang cocok', 'Alamat di luar situs bisa diketik langsung di formnya.'))}`, foot: B('Kembali', 'pop') }; };
ACT['notif.pilihorang'] = (a, b) => { const e = b ? `${a}:${b}` : a, c = S.stack.at(-2), d = DRAF[c.k + ':' + c.id] || {}, awal = c.id.includes(':') ? F.notifikasi.ambil(pisah(c.id)[1])?.emails : '', l = pecahAlamat(d['fm-emails'] ?? awal ?? ''); keFormNotif({ 'fm-kelompok': SPESIFIK, 'fm-emails': [...new Set([...l, e])].join('\n') }); };
let jedaNotif;
document.addEventListener('input', e => { const k = e.target.dataset?.notifcari; if (!k) return; const v = e.target.value.trim(); clearTimeout(jedaNotif); jedaNotif = setTimeout(() => { CARI[k] = v; paintInsp(); }, 350); });

/* ---------- Konfirmasi ----------
   Jumlahnya dihitung server waktu panel ini dibuka, lalu dicocokkan lagi waktu mengirim */
const hitungNotif = id => {
  if (id !== 'baru') return API.menu('notifikasi', { penerima: id });
  if (SIAP.kelompok !== SPESIFIK) return API.menu('notifikasi', { hitung: SIAP.kelompok });
  const l = SIAP.emails, p = []; for (let i = 0; i < l.length; i += 80) p.push(l.slice(i, i + 80));
  return Promise.all(p.map(x => API.menu('notifikasi', { email: x.join(' ') }))).then(r => ({ n: sum(r, x => x.n) }));
};
ACT['notif.tanya'] = id => { delete S.naskah['ntanya:' + id]; openD('notifkirim', id, true); };
DET.notifkirim = id => {
  const baru = id === 'baru', x = baru ? SIAP && { ...SIAP, day: SIAP.hari, jam: pukulRapi(SIAP.pukul) } : cariBaris('notifikasi', id); if (!x) return;
  const h = ambilSekali('ntanya:' + id, () => hitungNotif(id)), kembali = B('Batal', S.stack.length > 1 ? 'pop' : 'close'), judul = baru ? 'Buat dan kirim?' : 'Kirim emailnya lagi?';
  if (h.muat) return { title: judul, body: '<p class="say" role="status">Menghitung penerimanya.</p>', foot: kembali };
  if (h.galat || h.pesan || !h.n) return { title: judul, body: `<p class="say"><b class="warn">Belum bisa.</b> ${esc(h.galat || h.pesan || 'Nggak ada penerimanya.')}</p>`, foot: kembali };
  const campur = ['Mitra & Subscriber Aktif', 'User Trial'].includes(x.kelompok) && !x.emails.length;
  return {
    title: judul, body: `<div><p class="big">${orangKirim(h.n)}</p><p>${esc(sasaran(x))}</p></div>${campur || AWAS_DEMO ? `<ul class="checks">${[AWAS_DEMO, campur ? `Server belum memisahkan kelompok ini. Emailnya terkirim ke semua akun, bukan cuma ${esc(TUJUAN_NOTIF[x.kelompok][0].toLowerCase())}` : ''].filter(Boolean).map(t => `<li class="no">${ic('need')}<span>${t}</span></li>`).join('')}</ul>` : ''}
      <p class="say"><b>${esc(x.judul)}</b> ${baru ? `langsung tampil di lonceng situs buat semua pengunjung, dan emailnya langsung dikirim${x.day > T ? ` hari ini juga, walaupun tanggalnya ${tgl(x.day)}` : ''}.` : 'dikirim lagi lewat email, termasuk ke orang yang dulu sudah menerima.'} Email yang sudah dikirim <b>nggak bisa ditarik</b>.</p>
      ${facts([['Tipe', esc(x.kat)], ['Link', esc(x.url || 'halaman depan situs')], ...(baru ? [['Tanggal di lonceng', `${thn(x.day)}, ${esc(x.jam)}`]] : []), ['Selesai terkirim', lamaKirim(h.n)]])}`,
    foot: kembali + B(`Kirim ke ${orangKirim(h.n)}`, 'notif.kirim:' + id, 'main'),
  };
};
ACT['notif.kirim'] = id => {
  const h = S.naskah['ntanya:' + id], baru = id === 'baru', x = baru ? SIAP : cariBaris('notifikasi', id); if (!h?.n || !x) return; let r;
  const data = baru ? { kat: x.kat, judul: x.judul, ringkas: x.ringkas, url: x.url, kelompok: x.kelompok, emails: x.emails, tgl: x.tgl, pukul: x.pukul, jumlah: h.n } : { id, jumlah: h.n, sidik: h.sidik };
  change(baru ? 'notifikasi.create' : 'notifikasi.blast', data, `Notifikasi ${x.judul} dikirim ke ${orangKirim(h.n)}`, 'Notifikasi', ref => {
    r = ref; const d = K('notifikasi'); if (baru) { delete DRAF['form:notifikasi']; SIAP = null; if (d && ref.baris) { d.rows = [ref.baris, ...d.rows]; d.semua++; } } else if (ref.baris) ubahBaris('notifikasi', id, ref.baris);
  }).then(ok => { if (ok) { if (r.pesan) toast(r.pesan); return; } if (puncak() === 'notifkirim:' + id) { delete S.naskah['ntanya:' + id]; paintInsp(); } });
};
}
