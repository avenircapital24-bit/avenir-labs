/* ---------- Panel detail ---------- */
const facts = l => `<dl class="facts">${l.map(([k, v]) => `<div><dt>${k}</dt><dd>${v}</dd></div>`).join('')}</dl>`;
const B = (t, d, c = '') => `<button type="button" class="btn ${c}" data-do="${esc(d)}">${t}</button>`;
const list = ms => `<ul class="queue">${ms.map(({ m, end, sub }) => `<li>${row({ do: 'push:member:' + m.id, title: m.name, sub: sub || esc(pkgOf(m.pays.at(-1).pkg).name), end })}</li>`).join('')}</ul>`;
const TEKS = 'Halo {nama}, akses {paket} kamu di AvenirLabs habis {tanggal}. Kalau mau lanjut, perpanjang di menu Langganan lalu unggah bukti transfernya. Makasih sudah baca riset kami.';
const DET = {
  pay(id) {
    const p = D.pendings.find(x => x.id === id); if (!p) return;
    const m = mem(p.m), g = pkgOf(p.pkg), { d: beda, kata, rp: jml_ } = selisih(p), last = m.pays.at(-1), next = Math.max(m.until, T) + g.days, same = D.payments.filter(x => x.m === m.id && x.day > T - 5).length;
    return { title: 'Cek pembayaran', body: `<div><p class="big">${rpx(p.nominal)}</p><p>${esc(m.name)}, ${esc(m.id)}</p></div>
      <div class="proof">${ic('img')}<span>Bukti transfer ${esc(p.bank)} tampil di sini</span></div>
      <ul class="checks"><li class="${beda ? 'no' : ''}">${ic(beda ? 'need' : 'check')}<span>${beda ? `${kata === 'lebih' ? 'Lebih' : 'Kurang'} ${jml_} dari harga` : 'Nominal cocok dengan harga paket'}</span><small>${esc(g.name)}, ${rpx(p.harga)}${p.harga < g.price ? ` setelah promo ${g.off}%` : ''}${beda > 0 ? `. ${p.nominal === g.price ? 'Member bayar harga normal. ' : ''}Lebihnya masuk kas, MRR tetap pakai harga paket` : ''}</small></li><li class="${same ? 'no' : ''}">${ic(same ? 'need' : 'check')}<span>${same ? 'Ada pembayaran lain dalam 5 hari' : 'Bukan pembayaran ganda'}</span></li></ul>
      ${facts([['Nomor', esc(p.id)], ['Masuk', `${esc(p.jam)} jam lalu`], ['Paket sekarang', esc(pkgOf(last.pkg).name)], ['Akses jadi sampai', `${tgl(next)} ${at(next).getUTCFullYear()}`]])}<button type="button" class="link" data-do="push:member:${esc(m.id)}">Lihat riwayat member</button>`,
      foot: B('Tolak', 'reject:' + id, 'bad') + B(beda > 0 ? 'Terima lebihnya' : beda ? 'Terima selisih' : 'Verifikasi', 'verify:' + id, 'main') };
  },
  tolak(id) {
    const p = D.pendings.find(x => x.id === id); if (!p) return;
    const { kata, rp: jml_ } = selisih(p), A = [...(kata ? [`Nominal ${kata} dari harga paket`] : []), 'Bukti transfer nggak terbaca', 'Transfer belum masuk ke rekening', 'Bukti yang sama sudah dipakai'];
    return { title: 'Tolak transfer', body: `<div><p class="big">${rpx(p.nominal)}</p><p>${esc(mem(p.m).name)}, ${esc(p.id)}</p></div><div><label class="label" for="d-tolak">Alasan, dikirim ke member</label><textarea class="in" id="d-tolak" style="min-height:88px" placeholder="Wajib diisi, biar member tahu yang harus dibetulkan">${kata ? `Transfernya ${kata} ${jml_} dari harga paket.` : ''}</textarea></div><div class="alasan">${A.map(a => `<button type="button" class="btn" data-do="alasan:${a}">${a}</button>`).join('')}</div>`, foot: B('Kembali', 'pop') + B('Tolak transfer', 'reject:' + id, 'bad') };
  },
  art(id) {
    const q = D.queue.find(x => x.id === id), c = SYARAT(q), ok = c.every(x => x[0]);
    const isi = q.isi || [], N_ = x => x[0] === 'h' ? `<h4>${esc(x[1])}</h4>` : x[0] === 't' ? `<div class="scroll"><table><tbody>${x[1].map((b, i) => `<tr>${b.map((s, k) => `<${i ? 'td' : 'th'} class="${k ? 'r' : ''}">${esc(s)}</${i ? 'td' : 'th'}>`).join('')}</tr>`).join('')}</tbody></table></div>` : `<p class="${x[0] === 's' ? 'src' : ''}">${esc(x[1])}</p>`;
    return { title: q.t === 'r' ? 'Riset' : 'Artikel', lebar: true, body: `<div><p class="jdl">${esc(q.title)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(q.author)}, ${esc(q.cat)}${q.premium ? ' <span class="lbl">Premium</span>' : ''}</p></div>
      ${q.alasan ? `<p class="say"><b class="warn">Dikembalikan.</b> ${esc(q.alasan)}</p>` : ''}
      <article class="naskah" aria-label="Isi tulisan"><p class="src">Cuplikan contoh. Naskah aslinya ${nf(q.kata)} kata.</p>${isi.map(N_).join('')}${q.status === 'pending' || q.status === 'jadwal' ? `${keForm(q.t, 'Buka tulisan di editor', 'link')}<p class="src">${KOSONG}</p>` : ''}</article>
      <div><h3>Cek otomatis</h3><ul class="checks">${c.map(([y, a, b]) => `<li class="${y ? '' : 'no'}">${ic(y ? 'check' : 'need')}<span>${y ? a : b}</span></li>`).join('')}</ul></div>
      ${q.status === 'pending' ? `<div><label class="label" for="d-tgl">Tanggal terbit</label><input class="in" id="d-tgl" type="date" min="${iso(T)}" value="${iso(T)}"></div><div><label class="label" for="d-why">Catatan buat penulis</label><textarea class="in" id="d-why" style="min-height:88px" placeholder="Wajib diisi kalau dikembalikan">${esc(c.filter(x => !x[0]).map(x => x[2]).join('. '))}</textarea></div>` : facts([['Status', { jadwal: `Terbit ${tgl(q.tayang)}`, draft: 'Draft', ditolak: 'Perlu revisi', terbit: 'Terbit' }[q.status]], ['Terakhir diubah', q.umur ? `${q.umur} hari lalu` : 'hari ini']])}${lainnyaTulis(q)}`,
      foot: q.status === 'pending' ? B('Kembalikan', 'back:' + id, 'bad') + B(ok ? 'Setujui' : 'Tetap setujui', 'approve:' + id, 'main') : q.status === 'jadwal' ? B('Batalkan jadwal', 'unschedule:' + id) + B('Terbitkan sekarang', 'publish:' + id, 'main') : `<p>${KOSONG}</p>${keForm(q.t, 'Buka di editor')}` };
  },
  due(n) {
    const ms = perluIngat(+n), tr = due(1, +n).filter(nunggu).length;
    if (!ms.length) return { title: 'Pengingat', body: empty('Semua sudah diingatkan', 'Member yang jatuh tempo berikutnya muncul di sini.'), foot: B('Tutup', 'close') };
    return { title: `Ingatkan ${ms.length} member`, body: `<div><p class="big">${rp(sum(ms, hargaTempo))}</p><p>jatuh tempo dalam ${+n} hari${tr ? `. ${tr} member lain sudah transfer dan nunggu dicek` : ''}</p></div>
      <div><label class="label" for="d-msg">Pesan</label><textarea class="in" id="d-msg" rows="6">${TEKS}</textarea><p class="say" style="margin-top:6px;font-size:12px;color:var(--mute)">{nama}, {paket}, dan {tanggal} terisi otomatis per member.</p></div>
      ${list(ms.map(m => ({ m, end: lama(m.until), sub: `${esc(pkgOf(m.pays.at(-1).pkg).name)}${rawan(m) ? '. <span class="warn">Jarang baca</span>' : ''}` })))}`, foot: B('Salin pesan', 'copymsg') + B(`Ingatkan ${ms.length}`, 'remind:' + ms.map(m => m.id).join(','), 'main') };
  },
  promo() {
    const l = promoHabis(); if (!l.length) return { title: 'Promo', body: empty('Nggak ada promo yang mau habis', 'Atur promo baru di halaman Paket.'), foot: B('Tutup', 'close') };
    return { title: 'Promo mau habis', body: `<p class="say">Kalau dibiarkan, harga balik normal setelah tanggal ini. Member yang mau perpanjang bakal lihat harga lebih mahal.</p>${facts(l.map(p => [esc(p.name), `${rpx(hargaKini(p))}<br><span style="font-weight:400;color:var(--mute)">sampai ${tgl(p.promo)}</span>`]))}<div><label class="label" for="d-promo">Perpanjang sampai</label><input class="in" id="d-promo" type="date" min="${iso(T + 1)}" value="${iso(T + 39)}"></div>`, foot: B('Biarkan habis', 'promoend') + B('Perpanjang promo', 'promo', 'main') };
  },
  pool() {
    const p = pool();
    return { title: `Honor mitra ${bulanIni}`, body: `<div><p class="big">${rpx(p.total)}</p><p>${p.set ? 'budget yang sudah diatur buat bulan ini' : `rumus contoh, 10% dari kas masuk ${sejakBulan}`}</p></div>${facts(p.rows.map(x => [`${esc(x.name)}<br><span style="font-size:12px">${x.tahan ? ketHonor(x) : `${nf(x.v)} tayangan, ${x.q} tulisan layak${x.sampai != null ? `. ${ketHonor(x)}` : ''}`}</span>`, x.tahan ? '-' : rpx(x.pay)]))}<p class="say">${ATURAN_HONOR}</p><p class="say">${D.poolOk ? 'Daftarnya sudah terkunci.' : `Angkanya masih bergerak sampai ${tgl(ujungBulan)}. Setelah disetujui, daftar ini terkunci dan siap ditransfer.`}</p>`, foot: D.poolOk ? B('Tutup', 'close') : B('Ekspor CSV', 'csv:penulis') + B('Setujui', 'pool', 'main') };
  },
  src(id) {
    const s = D.sources.find(x => x.id === id), bad = s.runs.at(-1) === 2;
    return { title: esc(s.name), body: `<div><p class="big ${bad ? 'down' : 'up'}">${bad ? 'Gagal' : 'Normal'}</p><p>Terakhir berhasil ${esc(s.last)}</p></div>${s.ket ? `<p class="say">${esc(s.ket)}</p>` : ''}<div><h3>14 sinkron terakhir</h3><div class="runs">${s.runs.map(x => `<i class="k${x}" style="height:28px"></i>`).join('')}</div></div>${facts([['Jadwal', `${esc(s.jadwal)}, ${esc(s.jam)}`], ['Berhasil', `${s.runs.filter(x => x < 2).length} dari 14`]])}${bad ? '<ul class="checks"><li>' + ic('list') + '<span>Cek token atau kuota di akun penyedia</span></li><li>' + ic('list') + '<span>Coba sinkron ulang</span></li><li>' + ic('list') + '<span>Kalau masih gagal, kabari developer</span></li></ul>' : ''}`, foot: B(ic('sync') + 'Sinkronkan ulang', 'sync:' + id, bad ? 'main' : '') };
  },
  member(id) {
    const m = mem(id), p = m.pays.at(-1), on = m.until > T, total = sum(m.pays, uang), via = m.via && con(m.via), pend = D.pendings.find(x => x.m === id);
    return { title: 'Member', body: `<div><p class="big">${esc(m.name)}</p><p>${m.id}, gabung ${tgl(m.start)}</p></div>
      ${rawan(m) && on ? `<p class="say"><b class="warn">Rawan berhenti.</b> Cuma baca ${m.reads} kali dalam 30 hari, terakhir ${m.seen} hari lalu.</p>` : ''}
      ${facts([['Paket', esc(pkgOf(p.pkg).name)], ['Masa aktif', on ? `<span class="${m.until <= T + 7 ? 'warn' : ''}">habis ${lama(m.until)}</span>` : `<span class="down">habis ${lama(m.until)}</span>`], ['Per bulan', rpx(nilai(m))], ['Total bayar', rpx(total)], ['Dibaca 30 hari', `${m.reads} kali`], ['Daftar setelah baca', via ? esc(via.title) : 'Langsung'], ['Pengingat', m.reminded ? 'Sudah, hari ini' : 'Belum'], ...kontakAkun(id)])}<button type="button" class="link" data-do="push:form:akun:${esc(id)}">Ubah kontak dan akun</button>
      <div><h3>Riwayat bayar</h3>${facts(m.pays.slice(-5).reverse().map(x => [`${tgl(x.day)} ${at(x.day).getUTCFullYear()}<br><span style="font-size:12px">${esc(pkgOf(x.pkg).name)}</span>`, `${rpx(uang(x))}${uang(x) > x.price ? `<br><span style="font-weight:400;font-size:12px;color:var(--mute)">lebih ${rpx(uang(x) - x.price)}</span>` : ''}`]))}</div>`,
      foot: pend ? B('Cek transfernya', 'push:pay:' + pend.id, 'main') : m.reminded ? B('Tutup', 'close') : B('Salin pesan', 'copyone:' + id) + B('Ingatkan', 'remind:' + id, 'main') };
  },
  content(id) {
    const c = con(id), r = rng(), v = D.views(c, r.a, r.b), ms = D.members.filter(m => m.via === id), last = Array.from({ length: 14 }, (_, k) => c.daily[T - 13 + k]); return { title: c.t === 'r' ? 'Riset' : 'Artikel', body: `<div><p class="jdl">${esc(c.title)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(c.author)}, ${esc(c.cat)}</p></div>
      <div><p class="big">${nf(v)}</p><p>tayangan, ${r.label}</p></div><div><h3>14 hari terakhir</h3>${grafik({ id: 'isi14', h: 96, jenis: 'batang', kecil: true, seri: [{ l: 'Tayangan', v: last }], fx: nf, v: nf(sum(last)), sub: 'tayangan dalam 14 hari', head: k => `tayangan, ${tglx(T - 13 + k)}`, lab: k => tgl(T - 13 + k), aria: 'Tayangan 14 hari terakhir' })}</div>
      ${facts([['Terbit', `${tgl(c.day)}, ${lama(c.day)}`], ['Akses', c.premium ? 'Premium' : 'Gratis'], ['Pembaca unik', nf(v * c.unik)], ['Suka dan komentar', `${c.likes} dan ${c.komentar}`], ['Panjang', `${nf(c.kata)} kata`], ['Jadi member', `${ms.length} orang, ${rp(sum(ms, m => m.pays[0].price))}`]])}`, foot: `<p>${KOSONG}</p>${keForm(c.t, 'Buka di editor')}` };
  },
  /* Rincian satu hari, dibuka dari grafik. Angka yang ditekan jadi angka besarnya, sisanya di bawah. id = nomor hari:angka yang ditekan */
  day(id) {
    const [h, apa = 'web'] = String(id).split(':'), i = +h, q = deret(), s = D.series, r = rng(), dr = Math.min(r.a, i), pays = D.payments.filter(p => p.day === i), out = D.contents.filter(c => c.day === i), rr = renew(i - 29, i), habis = D.members.filter(m => m.pays.some(p => p.until === i)), konten = ['web', 'webkum', 'r', 'rkum', 'a', 'akum', 'baca', 'unik'].includes(apa), jenis_ = apa[0] === 'r' ? 'r' : apa[0] === 'a' ? 'a' : '';
    const arus = d => { const n = Math.min(7, i), b = n ? sum(d.slice(i - n, i)) / n : 0; return b ? `, <span class="${d[i] >= b ? 'up' : 'down'}">${sg(d[i] / b - 1, z => pc(z, 0))}</span> dari rata-rata 7 hari sebelumnya` : ''; };
    const stok = (d, f) => { const x = i ? d[i] - d[i - 1] : 0; return Math.abs(x) < .5 ? ', sama dengan hari sebelumnya' : `, <span class="${x > 0 ? 'up' : 'down'}">${sg(x, f)}</span> dari hari sebelumnya`; };
    const kum = k => [nf(jml(k, dr, i)), `terkumpul sejak ${tgl(dr)}. Hari itu saja ${nf(s[k][i])}`], A = {
      mrr: () => [rpx(q.mrr[i]), `MRR${stok(q.mrr, rpx)}`], kas: () => [rpx(q.kas[i]), 'kas masuk hari itu'], kaskum: () => [rpx(kas(dr, i)), `kas terkumpul sejak ${tgl(dr)}. Hari itu saja ${rpx(q.kas[i])}`],
      member: () => [nf(q.member[i]), `member aktif${stok(q.member, nf)}`], baru: () => [nf(q.baru[i]), 'member baru hari itu'], bayar: () => [nf(q.baru[i]), 'pembayaran pertama hari itu'], renew: () => [pc(q.renew[i]), `perpanjangan, ${rr.ok} dari ${rr.due} member dalam 30 hari sampai ${tgl(i)}`], tempo: () => [nf(q.tempo[i]), 'member jatuh tempo hari itu'],
      unik: () => [nf(s.unik[i]), `pengunjung unik${arus(s.unik)}`], daftar: () => [nf(s.daftar[i]), `akun baru${arus(s.daftar)}`], trial: () => [nf(s.trial[i]), `mulai trial${arus(s.trial)}`], baca: () => [nf(q.baca[i]), `tayangan riset dan artikel${arus(q.baca)}`],
      web: () => [nf(s.web[i]), `tayangan website${arus(s.web)}`], r: () => [nf(s.r[i]), `tayangan riset${arus(s.r)}`], a: () => [nf(s.a[i]), `tayangan artikel${arus(s.a)}`], webkum: () => kum('web'), rkum: () => kum('r'), akum: () => kum('a') };
    const [v, ket] = (A[apa] || A.web)(), sisa = [['mrr', 'MRR', () => rpx(q.mrr[i])], ['kas', 'Kas masuk', () => `${rpx(q.kas[i])} dari ${pays.length} pembayaran`], ['member', 'Member aktif', () => nf(q.member[i])], ['baru', 'Member baru', () => nf(q.baru[i])], ['web', 'Tayangan website', () => nf(s.web[i])], ['unik', 'Pengunjung unik', () => nf(s.unik[i])], ['daftar', 'Akun baru', () => nf(s.daftar[i])]].filter(x => x[0] !== apa && !(x[0] === 'baru' && apa === 'bayar')).map(x => [x[1], x[2]()]);
    const l = D.contents.filter(c => !jenis_ || c.t === jenis_).map(c => [c, c.daily[i]]).sort((a, b) => b[1] - a[1]).slice(0, 5).filter(x => x[1]), orang = apa === 'tempo' ? habis.map(m => ({ m, end: '' })) : pays.filter(p => !['baru', 'bayar'].includes(apa) || mem(p.m).pays[0].day === i).map(p => ({ m: mem(p.m), end: rpx(uang(p)), sub: `${esc(pkgOf(p.pkg).name)}, ${mem(p.m).pays[0].day === i ? 'baru' : 'perpanjang'}` }));
    const bacaan_ = l.length ? `<div><h3>Paling dibaca hari itu</h3><div class="bars">${l.map(([c, n]) => bar(c.title, nf(n), n / l[0][1], { do: 'push:content:' + c.id })).join('')}</div></div>` : '', bayaran = `<div><h3>${apa === 'tempo' ? 'Yang jatuh tempo' : ['baru', 'bayar'].includes(apa) ? 'Member barunya' : 'Pembayaran hari itu'}</h3>${orang.length ? list(orang) : '<p class="say">Nggak ada.</p>'}</div>`;
    return { title: tglx(i), body: `<div><p class="big">${v}</p><p>${ket}</p></div>${konten ? bacaan_ : bayaran}<div><h3>Angka lain hari itu</h3>${facts([...sisa, ['Konten terbit', out.length ? out.map(c => esc(c.title)).join('<br>') : 'Nggak ada']])}</div>`, foot: '' };
  },
  bridge(k) {
    const r = rng(), g = bridge(r.a, r.b).g, pk = k.startsWith('paket.') ? k.slice(6) : '', l = (pk ? gerakan(r).filter(x => paketGerak(x, r) === pk) : k === 'masuk' ? [...g.baru, ...g.kembali] : g[k] || []).sort((a, b) => Math.abs(b.d) - Math.abs(a.d)), t = sum(l, x => x.d);
    return { title: { masuk: 'Member baru dan yang kembali', baru: 'Member baru', kembali: 'Member yang kembali', ganti: 'Harga atau paket berubah', berhenti: 'Member yang berhenti' }[k] || `Masuk dan berhenti, ${singkat(pk)}`, body: `<div><p class="big ${t >= 0 ? 'up' : 'down'}">${sg(t, rp)}</p><p>MRR dari ${l.length} member, ${r.label}</p></div>${k === 'ganti' && l.length ? `<p class="say">${l.filter(x => payAt(x.m, r.a - 1).pkg === payAt(x.m, r.b).pkg).length} dari ${l.length} member paketnya tetap, yang berubah harga bayarnya karena promo.</p>` : ''}${l.length ? list(l.map(({ m, d }) => ({ m, end: sg(d, rpx) }))) : empty('Nggak ada', 'Belum ada perubahan jenis ini di periode yang dipilih.')}`, foot: '' };
  },
  bulan(k) {
    k = +k; const i = akhirBulan[k], v = mrr(i), p = perJenis(i), br = k ? bridge(akhirBulan[k - 1] + 1, i) : null, d = br && v - br.awal;
    return { title: i === T ? `MRR sampai ${tgl(T)}` : `MRR akhir ${namaBulan(i)}`, body: `<div><p class="big">${rpx(v)}</p><p>${br ? `<span class="${d < 0 ? 'down' : 'up'}">${sg(Math.round(d), rpx)}</span> dari akhir ${namaBulan(akhirBulan[k - 1])}` : `${nf(aktif(i).length)} member aktif`}</p></div>${facts([['Pro', rpx(p.Pro)], ['Platinum', rpx(p.Platinum)], ['Member aktif', nf(aktif(i).length)], ['Dari target', pc(v / S.target, 0)]])}${br ? `<div><h3>Yang mengubahnya</h3>${facts([['baru', 'Member baru'], ['kembali', 'Kembali berlangganan'], ['ganti', 'Harga atau paket berubah'], ['berhenti', 'Berhenti']].map(([z, n]) => [`${n}<br><span style="font-size:12px">${br.g[z].length} member</span>`, Math.round(br.net(z)) ? sg(Math.round(br.net(z)), rpx) : 'Rp0']))}</div>` : ''}`, foot: '' };
  },
  sector(id) {
    const s = D.sectors.find(x => x.id === id);
    return { title: esc(s.name), body: `<div><p class="big">${s.isi} dari ${s.total}</p><p>emiten sudah dibahas</p></div><p class="say">${s.basi} di antaranya terakhir diperbarui lebih dari 90 hari lalu, jadi layak ditinjau ulang.</p><div><h3>Paling dicari, belum dibahas</h3><div class="bars">${s.cari.map(x => bar(x.kode, `${x.n} cari`, x.n / s.cari[0].n)).join('')}</div></div>`, foot: keForm('r', 'Tulis riset sektor ini', 'btn main') };
  },
  call(id) {
    const c = D.calls.find(x => x.id === id), h = hasil(c);
    return { title: `${esc(c.kode)}, ${esc(c.rek)}`, body: `<div><p class="big ${h.salah ? 'down' : 'up'}">${sg(h.ret, pc)}</p><p>hasil sejak riset terbit ${lama(c.day)}</p></div>${facts([['Harga saat terbit', nf(c.awal)], ['Harga sekarang', nf(c.kini)], ['Target', nf(c.target)], ['Sisa ke target', h.hit && c.rek !== 'HOLD' ? 'Tercapai' : sg((c.target - c.kini) / c.kini, pc)], ['Lawan IHSG', sg(h.vs, pc)], ['Analis', esc(c.author)]])}<p class="say">${h.salah ? 'Harganya bergerak berlawanan dengan rekomendasi. Tinjau tesisnya, lalu perbarui target atau turunkan rekomendasinya.' : h.hit ? 'Sudah sampai sasaran. Terbitkan pembaruan supaya member tahu langkah berikutnya.' : 'Masih searah dengan tesis awal.'}</p>`, foot: `<p>Kebuka di tab baru. Di versi contoh, riset lamanya belum ikut terbuka.</p>${keForm('r', 'Tulis pembaruan', `btn ${h.salah || h.hit ? 'main' : ''}`)}` };
  },
  ad(id) {
    const a = id === 'baru' ? { nama: '', slot: 'Halaman berita, bawah artikel', judul: '', cta: 'Lihat paket', url: '/langganan', mulai: iso(T), selesai: iso(T + 30), aktif: true } : D.ads.find(x => x.id === id); if (!a) return; const f = (k, l, t = 'text') => `<div><label class="label" for="ad-${k}">${l}</label><input class="in" id="ad-${k}" type="${t}" value="${esc(a[k])}"></div>`;
    return { title: id === 'baru' ? 'Kampanye baru' : 'Edit kampanye', body: `<div class="fields">${f('nama', 'Nama kampanye')}${f('slot', 'Posisi')}${f('judul', 'Judul iklan')}${f('cta', 'Teks tombol')}${f('url', 'Link tujuan')}${f('mulai', 'Mulai', 'date')}${f('selesai', 'Selesai', 'date')}<label class="switch"><span>Tayangkan</span><input id="ad-aktif" type="checkbox" role="switch" ${a.aktif ? 'checked' : ''}></label></div>`, foot: B('Batal', 'close') + B('Simpan', 'adsave:' + id, 'main') };
  },
  target() { return { title: 'Target MRR', body: `<p class="say">Garis target ini tampil di grafik MRR per bulan.</p><div><label class="label" for="d-target">Target per bulan (Rp)</label><input class="in" id="d-target" inputmode="numeric" value="${nf(S.target)}"></div>`, foot: B('Batal', 'close') + B('Simpan', 'settarget', 'main') }; },
};
/* Isian yang belum disimpan ditahan per panel, jadi filter, putar layar, ganti mode, atau panel yang ketutup nggak menghapusnya.
   Waktu halaman ditinggal, isian disimpan di tab ini saja (sessionStorage) dan kembali kalau halamannya dibuka lagi. */
const DRAF = (() => { try { const o = JSON.parse(sessionStorage.getItem('avenir-dash-draf')); return o && typeof o === 'object' && !Array.isArray(o) ? o : {}; } catch { return {}; } })();
addEventListener('pagehide', () => { try { tahan(); sessionStorage.setItem('avenir-dash-draf', JSON.stringify({ ...DRAF, 'form:setrek': undefined })); } catch { /* mode privat */ } });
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
  if ($('or-hit')) ubahTiket();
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

