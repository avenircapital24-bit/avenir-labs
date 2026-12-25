/* ================= Akun member =================
   Yang dulu di Kelola akses pengguna: peran, jabatan, aktivasi, hapus, dan ekspor Excel. Daftarnya tetap L.member di halaman.js. */
const PERAN_AKUN = {
  admin: ['Admin', 'Membuka semua halaman dashboard: pembayaran, data member, setelan, dan menghapus data.'], tim_internal: ['Tim internal', 'Membuka dashboard buat tulisan, berita, email, dan data pasar, dan membaca semua riset premium.'],
  editor: ['Editor', 'Belum membuka halaman apa pun di dashboard ini.'], mitra: ['Mitra', 'Membuka dasbor mitra buat menulis. Rekening, honor, dan akses premiumnya diatur di Mitra Analis, jadi lebih aman menerimanya dari sana.'],
  subscriber: ['Subscriber', 'Cuma penanda pernah bayar. Akses premiumnya mengikuti paket dan masa aktif, bukan peran ini.'], user: ['Akun biasa', 'Akun pembaca. Akses premiumnya mengikuti paket dan masa aktif.'],
};
const namaPeran = p => PERAN_AKUN[p]?.[0] || p, peranAkun = x => (x.peran || []).map(namaPeran).join(', ') || namaPeran('user');
/* Yang bukan pembaca biasa. Akun ini nggak ikut dihitung di angka member, jadi munculnya cuma dari pencarian atau saringan peran. */
const peranKhusus = x => ['admin', 'tim_internal', 'editor', 'mitra'].find(p => x.peran?.includes(p));
const akunSaya = x => x.email === CMS.saya.email, bolehHapusAkun = x => !akunSaya(x) && !x.peran?.includes('admin');
const paketAkun = x => x.m ? x.m.pays.at(-1).pkg : x.pkg;
/* Tingkat paket dikenali dari awalan kodenya, sama dengan yang dipakai situs */
const TINGKAT = [['pro', 'Pro', /^pro_/], ['premium', 'Platinum', /^plat_/], ['bundle', 'Pro + Platinum', /^bundle_/]];
const URUT_AKUN = {
  baru: ['Terbaru bergabung', x => -(x.gabung ?? 0)], paket: ['Paket A sampai Z', x => paketAkun(x) ? pkgOf(paketAkun(x)).name : null], periode: ['Periode terpendek', x => x.m ? x.m.pays.at(-1).bln : paketAkun(x) ? pkgOf(paketAkun(x)).months : null], habis: ['Akses segera berakhir', x => x.sampai],
};
function urutAkun(l) {
  const f = URUT_AKUN[lst('member').f.urut]?.[1]; if (!f) return l;
  return l.map(x => [f(x), x]).sort(([a, x], [b, y]) => a == null || b == null ? (a == null) - (b == null) : (typeof a === 'string' ? a.localeCompare(b, 'id') : a - b) || x.nama.localeCompare(y.nama, 'id')).map(z => z[1]);
}
/* Akun mitra, tim, dan akun gratis yang sudah lama nggak ikut terkirim, jadi dicari di server */
const JAUH_AKUN = {
  lagi: true, saring: true, layar: 'daftar', wadah: () => D.akunJauh ||= { rows: [] },
  minta: (p, s, t) => { if (s.f.peran && s.f.peran !== 'user') p.peran = s.f.peran; if (D.akunPenuh) { if (t !== 'semua') p.st = t; if (s.f.ak) p.ak = s.f.ak; if (s.f.peran) p.peran = s.f.peran; } return p; },
};
function akunTemuan() { const l = D.akunJauh?.rows; if (!l?.length) return []; const ada = new Set([...D.members, ...D.akunLain].map(x => x.id)); return l.filter(x => !ada.has(x.id)); }

/* ---------- Panel ---------- */
const tombolAktif = x => x.aktif || ['admin', 'tim_internal'].includes(peranKhusus(x)) ? '' : B('Aktifkan akun', 'kel:akun.aktif:' + x.id);
const tombolPeran = x => akunSaya(x) ? '' : B('Ubah peran', 'push:form:peran:' + x.id), tombolHapusAkun = x => bolehHapusAkun(x) ? B('Hapus akun', 'push:yakin:member.hapus:' + x.id, 'bad') : '';
const tombolAkun = x => tombolHapusAkun(x) + tombolPeran(x) + B('Ubah data', 'push:form:akun:' + x.id, 'main');
/* lengkap = tombolnya ikut ditaruh di sini, karena kaki panel member yang bayar sudah dipakai buat pengingat */
function bagianAkun(x, lengkap_) {
  if (!x) return '';
  const tb = [lengkap_ ? B('Ubah data', 'push:form:akun:' + x.id) + tombolPeran(x) : '', tombolAktif(x), lengkap_ ? tombolHapusAkun(x) : ''].join('');
  return `<div><h3>Akun</h3>${facts([['No HP', esc(x.hp || '-')], ['Aktivasi email', x.aktif ? 'Sudah' : '<span class="warn">Belum</span>'], ['Peran', esc(peranAkun(x))], ...(x.jabatan ? [['Jabatan', esc(x.jabatan)]] : []), ...(x.trial == null ? [] : [['Mulai trial', thn(x.trial)]]), ...(x.m && x.gabung != null ? [['Akun dibuat', thn(x.gabung)]] : [])])}${tb ? `<div class="alat" style="margin:12px 0 0">${tb}</div>` : ''}</div>`;
}
AKSI['akun.aktif'] = r => { const x = cariBaris('member', r); if (x) change('account.active', { id: r, aktif: true }, `Akun ${x.nama} aktif`, 'Member', () => { akun(r).aktif = true; }); };
F.peran = {
  judul: x => `Ubah peran ${esc(x.nama)}`, ambil: r => cariBaris('member', r), tombol: 'Periksa dulu', pesan: x => `Sekarang: <b>${esc(peranAkun(x))}</b>. Satu akun cuma punya satu peran sesudah diubah dari sini.`,
  isi: x => [{ k: 'ke', l: 'Peran baru', t: 'select', d: peranKhusus(x) || x.peran?.[0] || 'user', o: D.peranAda.map(p => [p, namaPeran(p)]) }],
  cek: (v, x) => akunSaya(x) ? ['ke', 'Kamu nggak bisa mengubah peranmu sendiri'] : (x.peran?.length ? x.peran.length === 1 && x.peran[0] === v.ke : v.ke === 'user') ? ['ke', 'Perannya memang sudah itu'] : null,
  simpan: (v, x) => { S.siap = { ...v, id: x.id }; openD('yakin', 'akun.peran:' + x.id, true); },
};
YAKIN['akun.peran'] = r => {
  const x = cariBaris('member', r), ke = S.siap?.id === r && S.siap.ke; if (!x || !ke) return; const khusus = peranKhusus(x), naik = ['admin', 'tim_internal'].includes(ke);
  return {
    judul: `Jadikan ${esc(x.nama)} ${esc(namaPeran(ke).toLowerCase())}?`, isi: `${esc(PERAN_AKUN[ke]?.[1] || 'Peran ini belum dipakai di situs.')}${khusus && khusus !== ke ? ` <b>Akses sebagai ${esc(namaPeran(khusus).toLowerCase())} langsung hilang.</b>` : ''}${x.peran?.includes('mitra') && ke !== 'mitra' ? ' Data mitranya tetap ada, tapi dasbor mitranya nggak bisa dibuka lagi.' : ''} Berlaku mulai halaman berikutnya yang dia buka, dan bisa diubah lagi kapan saja.`,
    fakta: [['Email', esc(x.email)], ['Peran sekarang', esc(peranAkun(x))], ['Jadi', `<b>${esc(namaPeran(ke))}</b>`]], tombol: 'Ya, ubah perannya', c: naik || khusus ? 'bad' : 'main',
    lakukan: () => change('account.role', { id: r, peran: ke }, `${x.nama} jadi ${namaPeran(ke).toLowerCase()}`, 'Member', () => { akun(r).peran = ke === 'user' ? undefined : [ke]; delete D.kel.tim; }).then(ok => { if (ok) { delete DRAF['form:peran:' + r]; S.siap = null; } }),
  };
};
YAKIN['member.hapus'] = r => {
  const l = r.split(',').map(i => cariBaris('member', i)).filter(x => x && bolehHapusAkun(x)); if (!l.length) return;
  const bayar = l.filter(x => x.m), n = sum(bayar, x => x.m.pays.length), uang_ = sum(bayar, x => sum(x.m.pays, uang)), tunggu = D.pendings.filter(p => l.some(x => x.id === p.m)).length, akses = l.filter(x => x.sampai > T).length, khusus = l.filter(peranKhusus);
  return {
    judul: l.length > 1 ? `Hapus ${l.length} akun?` : 'Hapus akun ini?', isi: `<b>${esc(l[0].nama)}</b>${l.length > 1 ? ` dan ${l.length - 1} lainnya` : ''} nggak bisa masuk lagi, dan profil, bookmark, serta watchlist-nya ikut terhapus.${n ? ` <b class="down">${n} catatan pembayarannya juga hilang</b>, jadi angka pendapatan bulan yang sudah lewat ikut turun.` : ''}${tunggu ? ` ${tunggu} transfer yang masih nunggu dicek ikut terhapus.` : ''}${khusus.length ? ' Tulisannya tetap terbit, tapi tanpa akun penulis.' : ''}${khusus.some(x => x.peran?.includes('mitra')) ? ' <b class="down">Honor mitra yang belum dibayar nggak akan dihitung lagi</b>, jadi selesaikan dulu pembayarannya.' : ''} Nggak bisa dibatalkan.`,
    fakta: [...(l.length === 1 ? [['Email', esc(l[0].email)]] : l.slice(0, 5).map((x, i) => [`Akun ${i + 1}`, esc(x.email)])), ...(l.length > 5 ? [['Lainnya', `${l.length - 5} akun`]] : []), ...(akses ? [['Aksesnya masih aktif', `<span class="warn">${akses} akun</span>`]] : []), ...(n ? [['Pembayaran yang ikut hilang', `${n}, senilai ${rpx(uang_)}`]] : []), ...(khusus.length ? [['Mitra atau tim', khusus.map(x => esc(x.nama)).join(', ')]] : [])],
    tombol: l.length > 1 ? `Hapus ${l.length} akun` : 'Hapus akun', lakukan: () => {
      const ids = l.map(x => x.id), sisa = k => x => !ids.includes(x[k]);
      change('member.delete', { ids }, l.length > 1 ? `${l.length} akun dihapus` : `Akun ${l[0].nama} dihapus`, 'Member', () => { D.members = D.members.filter(sisa('id')); D.akunLain = D.akunLain.filter(sisa('id')); if (D.akunJauh) D.akunJauh.rows = D.akunJauh.rows.filter(sisa('id')); for (const k of ['payments', 'pendings', 'ditolak']) D[k] = D[k].filter(sisa('m')); for (const i of ids) lst('member').sel.delete(i); delete D.kel.tim; delete D.kel.mitra; });
    },
  };
};

/* ---------- Ekspor dan pencarian ----------
   Excel dibuat server memakai saringan yang sedang dipakai, dengan kolom yang sama seperti ekspor lama. Isinya semua akun yang cocok, termasuk mitra dan tim. */
ACT['akun.excel'] = () => {
  const s = lst('member'), t = isiDaftar('member'), p = { search: s.q.trim(), tab: { aktif: 'subscriber_active', gratis: 'free', trial: 'trial_active', habis: 'non_active' }[t] || 'semua', role: s.f.peran, activation: { sudah: 'verified', belum: 'unverified' }[s.f.ak], period: { 1: 'monthly', 12: 'yearly' }[s.f.per], sort: { baru: 'newest', paket: 'package', periode: 'period', habis: 'expiry' }[s.f.urut], expires_in: s.f.hb, ...(s.f.pkg?.startsWith('tk.') ? { package_tier: s.f.pkg.slice(3) } : { package: s.f.pkg }) };
  const a = document.createElement('a'); a.href = '/admin/users/export?' + new URLSearchParams(Object.entries(p).filter(([, v]) => v)); a.download = ''; a.click(); toast('Excel-nya sedang disiapkan, isinya mengikuti saringan yang dipakai');
};
/* Hasil di pencarian cepat. Yang nggak ada di sini masih bisa dicari di semua akun. */
const cariAkunCepat = (hit, q) => [...[...barisAkun(), ...akunTemuan()].filter(x => hit(`${x.nama} ${x.email}`)).slice(0, 6).map(x => ({ g: 'Member', i: 'users', l: x.nama, s: x.email, go: () => lakukan(L.member.buka(x)) })), ...(q.length > 2 ? [{ g: 'Member', i: 'find', l: `Cari “${q}” di semua akun`, s: '', go: () => { S.l.member = { ...kosongkan(), q, tab: 'semua' }; pergi('#member-daftar'); render(true); } }] : [])];
/* Urutan dari pilihan menggantikan urutan dari judul kolom. Pendengar ini terdaftar sesudah yang di menu.js. */
document.addEventListener('change', e => { if (e.target.dataset?.saring === 'member:urut' && lst('member').sort) { lst('member').sort = null; gambarTabel('member'); } });
