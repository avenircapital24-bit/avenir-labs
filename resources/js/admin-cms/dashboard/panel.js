/* ---------- Panel detail ---------- */
const facts = l => `<dl class="facts">${l.map(([k, v]) => `<div><dt>${k}</dt><dd>${v}</dd></div>`).join('')}</dl>`;
const B = (t, d, c = '') => `<button type="button" class="btn ${c}" data-do="${esc(d)}">${t}</button>`;
/*@admin*/
const list = ms => `<ul class="queue">${ms.map(({ m, end, sub }) => `<li>${row({ do: 'push:member:' + m.id, title: m.name, sub: sub || esc(pkgOf(m.pays.at(-1).pkg).name), end })}</li>`).join('')}</ul>`;
/* Pesan pengingat yang diubah tersimpan di browser ini, jadi nggak perlu diketik ulang */
const pesanIngat = () => load('pesan') || TEKS;
const TEKS = 'Halo {nama}, akses {paket} kamu di AvenirLabs habis {tanggal}. Kalau mau lanjut, perpanjang di menu Langganan lalu unggah bukti transfernya. Makasih sudah baca riset kami.';
const waTeks = (hp, t) => { const n = String(hp || '').replace(/\D/g, '').replace(/^0/, '62').replace(/^8/, '628'); return n.length >= 10 ? `https://wa.me/${n}?text=${encodeURIComponent(t)}` : ''; };
/* Bukti transfer dibuka di tab baru. Gambar ditampilkan langsung, file lain cukup tautannya. */
const buktiBayar = url => !url ? `<div class="proof">${ic('need')}<span>Bukti transfernya nggak ada</span></div>` : `<a class="proof ada" href="${esc(url)}" target="_blank" rel="noopener">${/\.(png|jpe?g|webp|gif)(\?|$)/i.test(url) ? `<img src="${esc(url)}" alt="Bukti transfer" loading="lazy">` : ic('doc')}<span>Buka bukti transfer</span></a>`;
const jenisTulis = t => t === 'r' ? 'katalog' : 'artikel';
/* Naskah lengkap diambil waktu panelnya dibuka, lalu ditaruh di bingkai tertutup: tampil, tapi skrip dan formulir di dalamnya nggak jalan */
function bacaNaskah(q) {
  const n = S.naskah[q.id];
  if (!n) { S.naskah[q.id] = { muat: 1 }; API.isi(jenisTulis(q.t), q.id.slice(1)).then(d => { S.naskah[q.id] = d; }).catch(e => { S.naskah[q.id] = { gagal: e.message }; }).then(() => { if (S.stack.at(-1)?.id === q.id) { $('insp').dataset.jaga = '1'; paintInsp(); } }); }
  const x = S.naskah[q.id];
  if (x.muat) return `<div class="rangka" role="status" aria-label="Memuat naskah"><div class="isi">${'<i class="g"></i>'.repeat(5)}</div></div>`;
  if (x.gagal) return `<p class="say"><b class="down">Naskahnya gagal dimuat.</b> ${esc(x.gagal)}</p>${B('Coba lagi', 'naskah:' + q.id)}`;
  const css = `:root{color-scheme:${terang() ? 'light' : 'dark'}}body{margin:0;padding:2px 14px 16px 0;font:15px/1.65 ${C.font.replace(/"/g, "'")};color:${C.ink};background:transparent;overflow-wrap:anywhere}img,svg,video,iframe{max-width:100%;height:auto}table{border-collapse:collapse;display:block;overflow-x:auto;font-size:13px}td,th{border-bottom:1px solid ${C.line};padding:6px 10px 6px 0;text-align:left}a{color:inherit}h1,h2,h3{line-height:1.3;font-size:1.15em}`;
  return `${x.cover ? `<img class="cover" src="${esc(x.cover)}" alt="Cover" loading="lazy">` : ''}${x.pdf ? `<p>${keluar(x.pdf, ic('doc') + 'Buka PDF-nya')}</p>` : ''}${x.kata ? `<iframe class="naskah-isi" title="Isi tulisan" sandbox="" referrerpolicy="no-referrer" srcdoc="${esc(`<!doctype html><meta charset="utf-8"><base target="_blank"><style>${css}</style>${x.html}`)}"></iframe>` : x.pdf ? '' : '<p class="say">Naskahnya masih kosong.</p>'}`;
}
const DET = {
  pay(id) {
    const p = D.pendings.find(x => x.id === id); if (!p) return;
    const m = mem(p.m), g = pkgOf(p.pkg), last = m.pays.at(-1), next = Math.max(m.until > TANPA_BATAS ? m.until : m.until, T) + p.hari, same = D.payments.filter(x => x.m === p.m && x.day > T - 5).length, dua = D.pendings.filter(x => x.m === p.m).length > 1;
    return { title: 'Cek pembayaran', body: `<div><p class="big">${rpx(p.harga)}</p><p>${esc(m.name)}, ${esc(p.email || m.email)}</p></div>
      ${buktiBayar(p.bukti)}
      <ul class="checks"><li>${ic('list')}<span>Cocokkan bukti dan mutasi rekening dengan <b>${rpx(p.harga)}</b></span><small>${esc(g.name)}, harga waktu member mengirim bukti${g.off && p.harga < g.price ? `, setelah promo ${Math.round((1 - p.harga / g.price) * 100)}%` : ''}</small></li><li class="${same || dua ? 'no' : ''}">${ic(same || dua ? 'need' : 'check')}<span>${dua ? 'Member ini mengirim lebih dari satu bukti' : same ? 'Ada pembayaran lain dalam 5 hari' : 'Nggak ada pembayaran lain yang berdekatan'}</span></li></ul>
      ${facts([['Masuk', `${jamLalu(p.jam)}<br><span style="font-weight:400;font-size:12px;color:var(--mute)">${tglJam(p.day, p.pukul)}</span>`], ['Paket sekarang', last ? esc(pkgOf(last.pkg).name) : 'Belum pernah bayar'], ['Durasi', `${nf(p.hari)} hari`], ['Akses jadi sampai', next > TANPA_BATAS ? 'tanpa batas' : `sekitar ${thn(next)}`]])}<button type="button" class="link" data-do="push:member:${esc(p.m)}">Lihat akunnya</button>`,
      foot: B('Tolak', 'reject:' + id, 'bad') + B('Terima, aktifkan akses', 'verify:' + id, 'main') };
  },
  tolak(id) {
    const p = D.pendings.find(x => x.id === id); if (!p) return;
    const A = ['Nominalnya nggak sama dengan harga paket', 'Bukti transfer nggak terbaca', 'Transfer belum masuk ke rekening', 'Bukti yang sama sudah dipakai'];
    return { title: 'Tolak transfer', body: `<div><p class="big">${rpx(p.harga)}</p><p>${esc(mem(p.m).name)}, ${esc(p.email || '')}</p></div><p class="say">Member dikirimi email bahwa pembayarannya ditolak dan diminta mengunggah ulang bukti.</p><div><label class="label" for="d-tolak">Alasan, tersimpan di catatan pembayaran</label><textarea class="in" id="d-tolak" style="min-height:88px" maxlength="1000" placeholder="Wajib diisi. Emailnya belum memuat alasan ini, jadi kabari member kalau perlu"></textarea></div><div class="alasan">${A.map(a => `<button type="button" class="btn" data-do="alasan:${a}">${a}</button>`).join('')}</div>`, foot: B('Kembali', 'pop') + B('Tolak transfer', 'reject:' + id, 'bad') };
  },
  art(id) {
    const q = D.queue.find(x => x.id === id); if (!q) return; const c = SYARAT(q), ok = c.every(x => x[0]);
    return { title: q.t === 'r' ? 'Riset' : 'Artikel', lebar: true, body: `<div><p class="jdl">${esc(q.title)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(q.author)}, ${esc(q.cat)}${q.premium ? ' <span class="lbl">Premium</span>' : ''}</p></div>
      ${q.alasan ? `<p class="say"><b class="warn">Dikembalikan.</b> ${esc(q.alasan)}</p>` : ''}
      <article class="naskah" aria-label="Isi tulisan">${bacaNaskah(q)}</article>
      <div><h3>Cek otomatis</h3><ul class="checks">${c.map(([y, a, b]) => `<li class="${y ? '' : 'no'}">${ic(y ? 'check' : 'need')}<span>${y ? a : b}</span></li>`).join('')}</ul></div>${honorBaris(q)}
      ${q.status === 'pending' && !honorTombol(q) ? `<div><label class="label" for="d-tgl">Tanggal terbit</label><input class="in" id="d-tgl" type="date" min="${iso(T)}" value="${iso(T)}"><p class="bantu">Hari ini berarti langsung terbit. Tanggal lain terbit otomatis jam 09.00.</p></div><div><label class="label" for="d-why">Catatan buat penulis</label><textarea class="in" id="d-why" style="min-height:88px" maxlength="2000" placeholder="Wajib diisi kalau dikembalikan, dikirim lewat email">${esc(c.filter(x => !x[0]).map(x => x[2]).join('. '))}</textarea></div>` : q.status === 'pending' ? '' : facts([['Status', { jadwal: `Terbit ${tgl(q.tayang)}, ${esc(q.jam)}`, draft: 'Draft', ditolak: 'Perlu revisi', terbit: 'Terbit' }[q.status]], ['Terakhir diubah', q.umur ? `${q.umur} hari lalu` : 'hari ini']])}${lainnyaTulis(q)}`,
      foot: keForm(q.t, 'Buka di editor', 'btn', q.id) + (q.status === 'pending' && honorTombol(q) ? honorTombol(q) : q.status === 'pending' ? (nilaiTulis(id)?.tahap === 'tayang' ? '' : B('Kembalikan', 'back:' + id, 'bad')) + B(ok ? 'Setujui' : 'Tetap setujui', 'approve:' + id, 'main') : q.status === 'jadwal' ? B('Batalkan jadwal', 'unschedule:' + id) + B('Terbitkan sekarang', 'publish:' + id, 'main') : '') };
  },
  due(n) {
    const ms = perluIngat(+n), tr = due(1, +n).filter(nunggu).length;
    if (!ms.length) return { title: 'Pengingat', body: empty('Semua sudah diingatkan', 'Member yang jatuh tempo berikutnya muncul di sini.'), foot: B('Tutup', 'close') };
    return { title: `Ingatkan ${ms.length} member`, body: `<div><p class="big">${rp(sum(ms, hargaTempo))}</p><p>jatuh tempo dalam ${+n} hari${tr ? `. ${tr} member lain sudah transfer dan nunggu dicek` : ''}</p></div>
      <p class="say">Pesannya kamu kirim sendiri: tekan nama member, lalu Kirim lewat WhatsApp. Setelah selesai, tandai di sini supaya nggak diingatkan dua kali.</p>
      <div><label class="label" for="d-msg">Pesan</label><textarea class="in" id="d-msg" rows="6">${esc(pesanIngat())}</textarea><p class="say" style="margin-top:6px;font-size:12px;color:var(--mute)">{nama}, {paket}, dan {tanggal} terisi otomatis per member.</p></div>
      ${list(ms.map(m => ({ m, end: lama(m.until), sub: `${esc(pkgOf(m.pays.at(-1).pkg).name)}${rawan(m) ? '. <span class="warn">Jarang baca</span>' : ''}` })))}`, foot: B('Salin pesan', 'copymsg') + B(`Tandai ${ms.length} sudah diingatkan`, 'remind:' + ms.map(m => m.id).join(','), 'main') };
  },
  promo() {
    const l = promoHabis(); if (!l.length) return { title: 'Promo', body: empty('Nggak ada promo yang mau habis', 'Atur promo baru di halaman Paket.'), foot: B('Tutup', 'close') };
    return { title: 'Promo mau habis', body: `<p class="say">Kalau dibiarkan, harga balik normal setelah tanggal ini. Member yang mau perpanjang bakal lihat harga lebih mahal.</p>${facts(l.map(p => [esc(p.name), `${rpx(hargaKini(p))}<br><span style="font-weight:400;color:var(--mute)">sampai ${tgl(p.promo)}</span>`]))}<div><label class="label" for="d-promo">Perpanjang sampai</label><input class="in" id="d-promo" type="date" min="${iso(T + 1)}" value="${iso(T + 39)}"></div>`, foot: B('Biarkan habis', 'promoend') + B('Perpanjang promo', 'promo', 'main') };
  },
  pool(id) {
    const asal = semuaPool().find(x => x.id === id); if (!asal) return; const p = pool(asal), jalan = asal === D.pool;
    return { title: `Honor mitra ${bulanPool(asal)}`, body: `<div><p class="big">${rpx(p.pay)}</p><p>dari budget ${rpx(p.total)}</p></div>${facts(p.rows.map(x => [`${esc(x.name)}<br><span style="font-size:12px">${nf(x.v)} tayangan. ${ketHonor(x)}</span>`, rpx(x.pay)]))}<p class="say">${ATURAN_HONOR}</p><p class="say">${p.ok ? 'Daftarnya sudah terkunci.' : jalan ? `Angkanya masih bergerak sampai ${tgl(ujungBulan)}, dan bisa disetujui mulai tanggal 1. Kalau disetujui sekarang, tayangan sesudah ini nggak ikut dihitung.` : 'Bulannya sudah selesai, jadi angkanya nggak bergerak lagi. Setelah disetujui, daftar ini terkunci dan siap ditransfer.'}</p>`, foot: p.ok ? B('Tutup', 'close') + B('Ekspor CSV', 'csv:penulis:' + id) : B('Ekspor CSV', 'csv:penulis:' + id) + (jalan ? B('Setujui lebih awal', 'open:yakin:honor.awal:' + id) : B('Setujui', 'pool:' + id, 'main')) };
  },
  src(id) {
    const s = D.sources.find(x => x.id === id); if (!s) return; const bad = s.runs.at(-1) === 2, n = s.runs.length;
    return { title: esc(s.name), body: `<div><p class="big ${bad ? 'down' : 'up'}">${bad ? 'Perlu dicek' : 'Normal'}</p><p>Data terakhir ${esc(s.last)}</p></div>${s.ket ? `<p class="say">${esc(s.ket)}</p>` : ''}${n > 1 ? `<div><h3>${n} sinkron terakhir</h3><div class="runs">${s.runs.map(x => `<i class="k${x}" style="height:28px"></i>`).join('')}</div></div>` : ''}${facts([['Jadwal', esc(s.jadwal)], ...(n > 1 ? [['Berhasil', `${s.runs.filter(x => x < 2).length} dari ${n}`]] : [])])}${bad ? '<ul class="checks"><li>' + ic('list') + '<span>Cek token atau kuota di akun penyedia</span></li><li>' + ic('list') + '<span>Coba sinkron atau unggah ulang</span></li><li>' + ic('list') + '<span>Kalau masih gagal, kabari developer</span></li></ul>' : ''}`, foot: (!s.buka ? '' : s.buka[0] === '#' ? `<a class="btn" href="${esc(s.buka)}">Buka halamannya</a>` : keluar(s.buka, 'Buka halamannya')) + (s.sync ? B(ic('sync') + 'Sinkronkan ulang', 'sync:' + id, bad ? 'main' : '') : '') };
  },
  member(id) {
    const m = mem(id); if (m.baru) return cariBaris('member', id) ? L.member.detail(cariBaris('member', id)) : { title: 'Akun', body: `<div><p class="big">${esc(m.name)}</p><p>${esc(m.email)}</p></div>`, foot: B('Tutup', S.stack.length > 1 ? 'pop' : 'close') };
    const p = m.pays.at(-1), on = m.until > T, total = sum(m.pays, uang), via = m.via && con(m.via), pend = D.pendings.find(x => x.m === id), wa = waTeks(m.hp, isi(m, pesanIngat()));
    return { title: 'Member', body: `<div><p class="big">${esc(m.name)}</p><p>${esc(m.email)}, member sejak ${thn(m.start)}</p></div>
      ${rawan(m) && on ? `<p class="say"><b class="warn">Rawan berhenti.</b> ${m.reads ? `Cuma baca ${m.reads} kali` : 'Belum membaca apa pun'} dalam 30 hari${m.seen == null ? '' : m.seen ? `, terakhir ${m.seen} hari lalu` : ', terakhir hari ini'}.</p>` : ''}
      ${facts([['Paket', esc(pkgOf(p.pkg).name)], ['Masa aktif', on ? `<span class="${m.until <= T + 7 ? 'warn' : ''}">${m.until > TANPA_BATAS ? 'tanpa batas' : `habis ${lama(m.until)}`}</span>` : `<span class="down">habis ${lama(m.until)}</span>`], ['Per bulan', rpx(nilai(m))], ['Total bayar', rpx(total)], ['Dibaca 30 hari', `${nf(m.reads)} kali`], ['Bayar setelah baca', via ? esc(via.title) : 'Nggak tercatat'], ['Pengingat', m.reminded != null ? `Sudah, ${lama(m.reminded)}` : 'Belum']])}
      <div><h3>Riwayat bayar</h3>${facts(m.pays.slice(-6).reverse().map(x => [`${thn(x.day)}<br><span style="font-size:12px">${esc(pkgOf(x.pkg).name)}</span>`, rpx(uang(x))]))}</div>${bagianAkun(cariBaris('member', id), true)}`,
      foot: pend ? B('Cek transfernya', 'push:pay:' + pend.id, 'main') : !on && T - m.until > 30 || m.until > TANPA_BATAS ? B('Tutup', S.stack.length > 1 ? 'pop' : 'close') : (wa ? keluar(wa, 'Kirim lewat WhatsApp') : B('Salin pesan', 'copyone:' + id)) + (m.reminded != null ? '' : B('Tandai diingatkan', 'remind:' + id, 'main')) };
  },
  content(id) {
    const c = con(id); if (!c) return; const r = rng(), v = D.views(c, r.a, r.b), ms = D.members.filter(m => m.via === id), last = Array.from({ length: 14 }, (_, k) => c.daily[T - 13 + k]); return { title: c.t === 'r' ? 'Riset' : 'Artikel', body: `<div><p class="jdl">${esc(c.title)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(c.author)}, ${esc(c.cat)}</p></div>
      <div><p class="big">${nf(v)}</p><p>tayangan, ${r.label}</p></div><div><h3>14 hari terakhir</h3>${grafik({ id: 'isi14', h: 96, jenis: 'batang', kecil: true, seri: [{ l: 'Tayangan', v: last }], fx: nf, v: nf(sum(last)), sub: 'tayangan dalam 14 hari', head: k => `tayangan, ${tglx(T - 13 + k)}`, lab: k => tgl(T - 13 + k), aria: 'Tayangan 14 hari terakhir' })}</div>
      ${facts([['Terbit', `${thn(c.day)}, ${lama(c.day)}`], ['Akses', c.premium ? 'Premium' : 'Gratis'], ['Pembaca unik', `sekitar ${nf(v * c.unik)}`], ['Suka dan komentar', `${nf(c.likes)} dan ${nf(c.komentar)}`], ['Panjang', `${nf(c.kata)} kata`], ...(ADMIN ? [['Jadi member', ms.length ? `${ms.length} orang, ${rp(sum(ms, m => m.pays[0].price))}` : 'Belum ada']] : [])])}`, foot: (c.url ? keluar(c.url, 'Lihat di situs') : '') + keForm(c.t, 'Buka di editor', 'btn', c.id) };
  },
  /* Rincian satu hari, dibuka dari grafik. Angka yang ditekan jadi angka besarnya, sisanya di bawah. id = nomor hari:angka yang ditekan */
  day(id) {
    const [h, apa = 'web'] = String(id).split(':'), i = +h, q = deret(), s = D.series, r = rng(), dr = Math.min(r.a, i), pays = D.payments.filter(p => p.day === i), out = D.contents.filter(c => c.day === i), rr = renew(i - 29, i), habis = D.members.filter(m => m.pays.some(p => p.until === i)), konten = ['web', 'webkum', 'r', 'rkum', 'a', 'akum', 'baca', 'unik'].includes(apa), jenis_ = apa[0] === 'r' ? 'r' : apa[0] === 'a' ? 'a' : '';
    const arus = d => { const n = Math.min(7, i), b = n ? sum(d.slice(i - n, i)) / n : 0; return b ? `, <span class="${d[i] >= b ? 'up' : 'down'}">${sg(d[i] / b - 1, z => pc(z, 0))}</span> dari rata-rata 7 hari sebelumnya` : ''; };
    const stok = (d, f) => { const x = i ? d[i] - d[i - 1] : 0; return Math.abs(x) < .5 ? ', sama dengan hari sebelumnya' : `, <span class="${x > 0 ? 'up' : 'down'}">${sg(x, f)}</span> dari hari sebelumnya`; };
    const kum = k => [nf(jml(k, dr, i)), `terkumpul sejak ${tgl(dr)}. Hari itu saja ${nf(s[k][i])}`], A = {
      mrr: () => [rpx(q.mrr[i]), `MRR${stok(q.mrr, rpx)}`], kas: () => [rpx(q.kas[i]), 'kas masuk hari itu'], kaskum: () => [rpx(kas(dr, i)), `kas terkumpul sejak ${tgl(dr)}. Hari itu saja ${rpx(q.kas[i])}`],
      member: () => [nf(q.member[i]), `member aktif${stok(q.member, nf)}`], baru: () => [nf(q.baru[i]), 'member baru hari itu'], bayar: () => [nf(q.baru[i]), 'pembayaran pertama hari itu'], renew: () => [pc(q.renew[i]), `perpanjangan, ${rr.ok} dari ${rr.due} member dalam 30 hari sampai ${tgl(i)}`], tempo: () => [nf(q.tempo[i]), 'member jatuh tempo hari itu'],
      unik: () => [nf(s.unik[i]), `pengunjung hari itu${arus(s.unik)}`], daftar: () => [nf(s.daftar[i]), `akun baru${arus(s.daftar)}`], trial: () => [nf(s.trial[i]), `mulai trial${arus(s.trial)}`], baca: () => [nf(q.baca[i]), `tayangan riset dan artikel${arus(q.baca)}`],
      web: () => [nf(s.web[i]), `tayangan website${arus(s.web)}`], r: () => [nf(s.r[i]), `tayangan riset${arus(s.r)}`], a: () => [nf(s.a[i]), `tayangan artikel${arus(s.a)}`], webkum: () => kum('web'), rkum: () => kum('r'), akum: () => kum('a') };
    const [v, ket] = (A[apa] || A.web)(), sisa = [['mrr', 'MRR', () => rpx(q.mrr[i])], ['kas', 'Kas masuk', () => `${rpx(q.kas[i])} dari ${pays.length} pembayaran`], ['member', 'Member aktif', () => nf(q.member[i])], ['baru', 'Member baru', () => nf(q.baru[i])], ['web', 'Tayangan website', () => nf(s.web[i])], ['unik', 'Pengunjung', () => nf(s.unik[i])], ['daftar', 'Akun baru', () => nf(s.daftar[i])]].filter(x => x[0] !== apa && !(x[0] === 'baru' && apa === 'bayar')).map(x => [x[1], x[2]()]);
    const l = D.contents.filter(c => !jenis_ || c.t === jenis_).map(c => [c, c.daily[i]]).sort((a, b) => b[1] - a[1]).slice(0, 5).filter(x => x[1]), orang = apa === 'tempo' ? habis.map(m => ({ m, end: '' })) : pays.filter(p => !['baru', 'bayar'].includes(apa) || mem(p.m).pays[0]?.day === i).map(p => ({ m: mem(p.m), end: rpx(uang(p)), sub: `${esc(pkgOf(p.pkg).name)}, ${mem(p.m).pays[0].day === i ? 'baru' : 'perpanjang'}` }));
    const bacaan_ = l.length ? `<div><h3>Paling dibaca hari itu</h3><div class="bars">${l.map(([c, n]) => bar(c.title, nf(n), n / l[0][1], { do: 'push:content:' + c.id })).join('')}</div></div>` : '', bayaran = `<div><h3>${apa === 'tempo' ? 'Yang jatuh tempo' : ['baru', 'bayar'].includes(apa) ? 'Member barunya' : 'Pembayaran hari itu'}</h3>${orang.length ? list(orang) : '<p class="say">Nggak ada.</p>'}</div>`;
    return { title: tglx(i), body: `<div><p class="big">${v}</p><p>${ket}</p></div>${konten ? bacaan_ : bayaran}<div><h3>Angka lain hari itu</h3>${facts([...sisa, ['Konten terbit', out.length ? out.map(c => esc(c.title)).join('<br>') : 'Nggak ada']])}</div>`, foot: '' };
  },
  bridge(k) {
    const r = rng(), g = bridge(r.a, r.b).g, pk = k.startsWith('paket.') ? k.slice(6) : '', l = (pk ? gerakan(r).filter(x => paketGerak(x, r) === pk) : k === 'masuk' ? [...g.baru, ...g.kembali] : g[k] || []).sort((a, b) => Math.abs(b.d) - Math.abs(a.d)), t = sum(l, x => x.d);
    return { title: { masuk: 'Member baru dan yang kembali', baru: 'Member baru', kembali: 'Member yang kembali', ganti: 'Harga atau paket berubah', berhenti: 'Member yang berhenti' }[k] || `Masuk dan berhenti, ${singkat(pk)}`, body: `<div><p class="big ${t >= 0 ? 'up' : 'down'}">${sg(t, rp)}</p><p>MRR dari ${l.length} member, ${r.label}</p></div>${k === 'ganti' && l.length ? `<p class="say">${l.filter(x => payAt(x.m, r.a - 1).pkg === payAt(x.m, r.b).pkg).length} dari ${l.length} member paketnya tetap, yang berubah harga bayarnya karena promo.</p>` : ''}${l.length ? list(l.map(({ m, d }) => ({ m, end: sg(d, rpx) }))) : empty('Nggak ada', 'Belum ada perubahan jenis ini di periode yang dipilih.')}`, foot: '' };
  },
  bulan(k) {
    k = +k; const i = akhirBulan[k], v = mrr(i), p = perJenis(i), br = k ? bridge(akhirBulan[k - 1] + 1, i) : null, d = br && v - br.awal;
    return { title: i === T ? `MRR sampai ${tgl(T)}` : `MRR akhir ${namaBulan(i)}`, body: `<div><p class="big">${rpx(v)}</p><p>${br ? `<span class="${d < 0 ? 'down' : 'up'}">${sg(Math.round(d), rpx)}</span> dari akhir ${namaBulan(akhirBulan[k - 1])}` : `${nf(aktif(i).length)} member aktif`}</p></div>${facts([...KELOMPOK().map(k => [k, rpx(p[k])]), ['Member aktif', nf(aktif(i).length)], ...(D.target ? [['Dari target', pc(v / D.target, 0)]] : [])])}${br ? `<div><h3>Yang mengubahnya</h3>${facts([['baru', 'Member baru'], ['kembali', 'Kembali berlangganan'], ['ganti', 'Harga atau paket berubah'], ['berhenti', 'Berhenti']].map(([z, n]) => [`${n}<br><span style="font-size:12px">${br.g[z].length} member</span>`, Math.round(br.net(z)) ? sg(Math.round(br.net(z)), rpx) : 'Rp0']))}</div>` : ''}`, foot: '' };
  },
  sector(id) {
    const s = D.sectors.find(x => x.id === id);
    return { title: esc(s.name), body: `<div><p class="big">${s.isi} dari ${s.total}</p><p>emiten sudah dibahas</p></div><p class="say">${s.basi ? `${s.basi} di antaranya terakhir dibahas lebih dari 90 hari lalu, jadi layak ditinjau ulang.` : 'Semua bahasannya masih dalam 90 hari terakhir.'}</p>${s.cari.length ? `<div><h3>Paling ramai ditransaksikan, belum dibahas</h3><div class="bars">${s.cari.map(x => bar(x.kode, rp(x.n), x.n / s.cari[0].n)).join('')}</div></div>` : ''}`, foot: keForm('r', 'Tulis riset sektor ini', 'btn main') };
  },
  call(id) {
    const c = D.calls.find(x => x.id === id), h = hasil(c);
    return { title: `${esc(c.kode)}, ${esc(c.rek)}`, body: `<div><p class="big ${h.salah ? 'down' : 'up'}">${sg(h.ret, pc)}</p><p>hasil sejak riset terbit ${lama(c.day)}</p></div>${facts([['Harga saat terbit', nf(c.awal)], ['Harga penutupan terakhir', `${nf(c.kini)}, ${tgl(c.per)}`], ['Target', nf(c.target)], ['Sisa ke target', h.hit && c.rek !== 'HOLD' ? 'Tercapai' : sg((c.target - c.kini) / c.kini, pc)], ['Analis', esc(c.author)]])}<p class="say">${h.salah ? 'Harganya bergerak berlawanan dengan rekomendasi. Tinjau tesisnya, lalu perbarui target atau turunkan rekomendasinya.' : h.hit ? 'Sudah sampai sasaran. Terbitkan pembaruan supaya member tahu langkah berikutnya.' : 'Masih searah dengan tesis awal.'}</p>`, foot: keForm('r', 'Buka risetnya', 'btn', c.riset) + keForm('r', 'Tulis pembaruan', `btn ${h.salah || h.hit ? 'main' : ''}`) };
  },
  target() { return { title: 'Target MRR', body: `<p class="say">Garis target ini tampil di grafik MRR per bulan, sama buat semua admin.</p><div><label class="label" for="d-target">Target per bulan (Rp)</label><input class="in" id="d-target" inputmode="numeric" value="${D.target ? nf(D.target) : ''}"></div>`, foot: B('Batal', 'close') + B('Simpan', 'settarget', 'main') }; },
};
/*@umum*/
/* Isian yang belum disimpan ditahan per panel, jadi filter, putar layar, ganti mode, atau panel yang ketutup nggak menghapusnya.
   Waktu halaman ditinggal, isian disimpan di tab ini saja (sessionStorage) dan kembali kalau halamannya dibuka lagi. */
const DRAF = (() => { try { const o = JSON.parse(sessionStorage.getItem('avenir-dash-draf')); return o && typeof o === 'object' && !Array.isArray(o) ? o : {}; } catch { return {}; } })();
addEventListener('pagehide', () => { try { tahan(); sessionStorage.setItem('avenir-dash-draf', JSON.stringify(Object.fromEntries(Object.entries(DRAF).filter(([k]) => !/^form:(setrek|tim|studio.*)$/.test(k))))); } catch { /* mode privat */ } });
/* File dan rahasia nggak pernah ikut disimpan sebagai draf */
const isian = () => all('input[id]:not([type=file],[type=password]),textarea[id],select[id]', $('insp'));
function tahan() {
  const key = $('insp').dataset.key; if (!key) return;
  const o = {}; for (const e of isian()) { if (e.type === 'checkbox' ? e.checked !== e.defaultChecked : e.value !== (e.tagName === 'SELECT' ? ([...e.options].find(o => o.defaultSelected) || e.options[0])?.value : e.defaultValue)) o[e.id] = e.type === 'checkbox' ? e.checked : e.value; }
  if (Object.keys(o).length) DRAF[key] = o; else delete DRAF[key];
}
function paintInsp() {
  const box = $('insp'), cur = S.stack.at(-1), d = cur && DET[cur.k]?.(cur.id);
  if (cur && !d) { S.stack.pop(); return paintInsp(); }
  tahan();
  box.classList.toggle('is-open', !!d); box.classList.toggle('lebar', !!d?.lebar); box.inert = !d;
  $('scrim-insp').hidden = !d || wide();
  if (!d) { box.dataset.key = ''; latar(); return; }
  const key = cur.k + ':' + cur.id, fresh = box.dataset.key !== key, el = document.activeElement, f = !fresh && box.contains(el) && el.id ? { id: el.id, a: el.selectionStart, b: el.selectionEnd } : null, y = fresh ? 0 : box.querySelector('.body')?.scrollTop;
  box.dataset.key = key;
  const l = S.antre && S.stack.length === 1 ? pilih(tasks()) : [], at_ = l.findIndex(t => t.id === key), draf = DRAF[key];
  box.innerHTML = `<header>${S.stack.length > 1 ? `<button type="button" class="ib" data-do="pop" aria-label="Kembali">${ic('back')}</button>` : ''}<h2 tabindex="-1">${d.title}</h2>${at_ >= 0 && l.length > 1 ? `<span class="n urut">${at_ + 1} dari ${l.length}</span><button type="button" class="ib" data-do="geser:-1" aria-label="Sebelumnya" ${at_ ? '' : 'disabled'}>${ic('back')}</button><button type="button" class="ib" data-do="geser:1" aria-label="Berikutnya" ${at_ < l.length - 1 ? '' : 'disabled'}>${ic('fwd')}</button>` : ''}<button type="button" class="ib" data-do="close" aria-label="Tutup">${ic('x')}</button></header><div class="body">${draf && fresh ? '<p class="pulih">Isianmu yang belum disimpan dikembalikan. <button type="button" class="link" data-do="bersih">Mulai dari awal</button></p>' : ''}${d.body}</div>${d.foot ? `<footer>${d.foot}</footer>` : ''}`;
  for (const id in draf) { const e = $(id); if (e) { if (e.type === 'checkbox') e.checked = draf[id]; else e.value = draf[id]; } }
  if (y) box.querySelector('.body').scrollTop = y;
  if (f && $(f.id)) { $(f.id).focus({ preventScroll: true }); try { $(f.id).setSelectionRange(f.a, f.b); } catch { /* bukan kolom teks */ } }
  pasang(box);
  if (S.kirim) kunciTombol(true);
  latar();
  if (fresh && !wide()) box.querySelector('h2').focus({ preventScroll: true });
}
/* Selama lembar bawah terbuka di HP, halaman di belakangnya nggak bisa dituju tombol Tab */
function latar() { const on = !wide() && (S.stack.length > 0 || !$('menu').hidden); for (const e of [$('canvas'), $('dock'), ...all('.head-in > :not(#b-tema)')]) e.inert = on; selaras(); }
let back;
function openD(k, id, push) {
  if (!push || !S.stack.length) back = document.activeElement;
  S.stack = push ? [...S.stack, { k, id }] : [{ k, id }];
  render(true);
}
function closeD() { S.stack = []; S.antre = false; paintInsp(); all('[aria-current=true]', $('canvas')).forEach(e => e.removeAttribute('aria-current')); drawAll(); (back?.isConnected ? back : back?.dataset?.gr && $(back.id))?.focus?.({ preventScroll: true }); }

