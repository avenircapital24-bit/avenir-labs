/* ---------- Halaman lain ---------- */
V['member-pendapatan'] = () => {
  const r = rng(), br = bridge(r.a, r.b), d = br.akhir - br.awal, k = kas(r.a, r.b), k0 = kas(r.pa, r.pb), act = aktif(r.b).length;
  return {
    html: top(d >= 0 ? `MRR naik ${rp(d)}, ${br.g.baru.length} member baru menutup ${br.g.berhenti.length} yang berhenti` : `MRR turun ${rp(-d)}, ${br.g.berhenti.length} member berhenti dan ${br.g.baru.length} yang baru`, 'MRR dihitung dari harga yang benar-benar dibayar, dan paket tahunan dibagi 12.', rangeBtn() + csvBtn('mrr'))
      + figs([['MRR', rp(br.akhir), delta(br.akhir, br.awal, r)], ['Kas masuk', rp(k), delta(k, k0, r)], ['Member aktif', nf(act), delta(act, aktif(r.a - 1).length, r)], ['MRR berhenti', rp(-br.net('berhenti')), `${pc(-br.net('berhenti') / br.awal)} dari MRR awal`]])
      + grid(sec('MRR per bulan', '', mrrBulan(210, 286), `<span class="dua"><button type="button" class="link" data-do="target">Ubah target</button>${tblBtn('mrr')}</span>`, 'w7'),
        sec('Perubahan MRR', '', ubahMrr(r), '', 'w5'),
        sec('Perubahan terbaru', `${act ? `Rata-rata ${rp(br.akhir / act)} per member per bulan` : 'Belum ada member aktif'}`, pita(r, 8).replace('class="pita"', 'class="pita dua-"'))),
  };
};

/* Kelompok panjang dilipat, di HP lebih pendek */
const lipat = ms => ms.length > 14 ? (wide() ? 12 : 6) : 999;
const dueRow = m => { const p = m.pays.at(-1), wait = nunggu(m); return row({ do: 'open:member:' + m.id, title: m.name, sub: `${lencanaPaket(p.pkg)} ${m.until > T ? 'habis' : 'sudah habis'} ${lama(m.until)}${wait ? '. <span class="up">Transfer nunggu dicek</span>' : m.reminded ? '. <span class="up">Sudah diingatkan</span>' : rawan(m) ? `. <span class="warn">Rawan, baca ${m.reads} kali</span>` : ''}`, end: rpx(hargaTempo(m)) }); };
V['member-tempo'] = () => {
  const all30 = due(1, 30), lost = due(-14, 0).reverse(), risk = all30.filter(rawan), un = perluIngat(7), tg = masaTunggu().length, belum = perluIngat(30);
  const f = { semua: all30, belum, rawan: risk, habis: lost }[S.due];
  const list = S.dueDay ? D.members.filter(m => m.until === S.dueDay) : f, groups = S.due === 'habis' && !S.dueDay ? [['Habis dalam 14 hari terakhir', f]] : S.dueDay ? [[tglx(S.dueDay), list]] : [['Dalam 3 hari', f.filter(m => m.until <= T + 3)], ['4 sampai 7 hari', f.filter(m => m.until > T + 3 && m.until <= T + 7)], ['8 sampai 30 hari', f.filter(m => m.until > T + 7)]];
  const rr = renew(T - 29, T);
  return {
    html: top(`${rp(sum(all30, hargaTempo))} jatuh tempo dalam 30 hari`, `Pembayarannya transfer manual, jadi tiap perpanjangan perlu diingatkan. Nilainya pakai harga di tanggal habisnya, termasuk promo. ${risk.length} dari ${all30.length} member ini jarang baca dan rawan berhenti.`, `${un.length ? `<button type="button" class="btn main" data-do="open:due:7">${ic('send')}Ingatkan ${un.length} member</button>` : ''}${csvBtn('tempo')}`) + pilihStatus('tempo')
      + figs([['Jatuh tempo 7 hari', nf(due(1, 7).length), rp(sum(due(1, 7), hargaTempo))], ['Belum diingatkan', nf(un.length), `dari ${due(1, 7).length} yang 7 hari ini`], ['Rawan berhenti', nf(risk.length), rp(sum(risk, hargaTempo))], ['Perpanjangan', pc(rr.rate, 0), `${rr.ok} dari ${rr.due} bayar lagi dalam ${TUNGGU} hari. ${tg} masih ditunggu`]])
      + grid(sec('Jatuh tempo', 'Tekan satu tanggal buat menyaring daftarnya.', jatuhTempo(200, 262), '', 'w5 lengket'),
        polos(`<span id="dl"></span>${chips('due', S.dueDay ? '' : S.due, [['semua', 'Semua', all30.length], ['belum', 'Belum diingatkan', belum.length], ['rawan', 'Rawan berhenti', risk.length], ['habis', 'Baru habis', lost.length]], { l: 'Yang ditampilkan', kosong: S.dueDay ? `Habis ${tgl(S.dueDay)}` : '' })}
        ${groups.filter(g => g[1].length).map(([h, ms]) => `<div class="group"><h4>${h}<span class="n">${ms.length} member, ${rp(sum(ms, hargaTempo))}</span></h4><ul class="queue">${ms.slice(0, S.buka.has(h) ? 999 : lipat(ms)).map(m => `<li>${dueRow(m)}</li>`).join('')}</ul>${ms.length > lipat(ms) ? `<button type="button" class="link" data-do="buka:${esc(h)}" aria-expanded="${S.buka.has(h)}">${S.buka.has(h) ? 'Ringkas lagi' : `Tampilkan ${ms.length - lipat(ms)} member lagi`}</button>` : ''}</div>`).join('') || empty('Nggak ada member di filter ini', 'Coba pilih filter lain.', '<button type="button" class="btn" data-do="set:due:semua">Lihat semua</button>')}`, 'w7')),
  };
};

V['member-corong'] = () => {
  const r = rng(), f = (a, b) => { const first = D.members.filter(m => m.pays[0].day >= a && m.pays[0].day <= b); return { akun: jml('daftar', a, b), trial: jml('trial', a, b), bayar: first.length, first }; };
  const x = f(r.a, r.b), y = f(r.pa, r.pb), rr = renew(r.b - 29, r.b), semua = barisAkun(), jumlah = v => semua.filter(x => L.member.tab.cocok(x, v)).length, tot = semua.length, sub = jumlah('aktif'), tr = jumlah('trial');
  const via = {}; x.first.forEach(m => via[m.via || ''] = (via[m.via || ''] || 0) + 1);
  const vl = Object.entries(via).filter(e => con(e[0])).sort((p, q) => q[1] - p[1]).slice(0, 6);
  const steps = [['akun', 'Akun baru', x.akun, x.akun ? 1 : 0, 'daftar gratis', D.series.daftar], ['trial', 'Mulai trial', x.trial, rasio(x.trial, x.akun), x.akun ? `${pc(x.trial / x.akun, 0)} dari akun baru` : 'belum ada akun baru', D.series.trial], ['bayar', 'Bayar pertama', x.bayar, rasio(x.bayar, x.akun), x.trial ? `${pc(x.bayar / x.trial)} dari trial` : 'belum ada trial', deret().baru]], pilih_ = steps.find(z => z[0] === S.corong) || steps[0];
  const dist = [['Subscriber', sub, 'var(--s1)', 'aktif'], ['Trial', tr, 'var(--s2)', 'trial'], ['Nonaktif', jumlah('habis'), 'var(--s3)', 'habis'], ['Gratis', jumlah('gratis'), 'var(--prev)', 'gratis']];
  return {
    html: top(x.trial ? `${nf(x.bayar)} orang bayar pertama kali, ${nf(x.trial)} mulai trial` : `${nf(x.bayar)} orang bayar pertama kali`, `Perbandingan kasar, ${r.label}: orang yang bayar di periode ini bisa saja mulai trial sebelumnya, atau langsung bayar tanpa trial.`, rangeBtn())
      + figs([['Bayar dibanding trial', pc(x.bayar / x.trial), deltaP(x.bayar / x.trial, y.bayar / y.trial, r)], ['Bayar pertama', nf(x.bayar), delta(x.bayar, y.bayar, r)], ['Akun baru', nf(x.akun), delta(x.akun, y.akun, r)], ['Perpanjangan', pc(rr.rate, 0), `${rr.ok} dari ${rr.due} bayar lagi, 30 hari sampai ${tgl(r.b)}`]])
      + grid(sec('Dari daftar sampai bayar', 'Tekan satu tahap buat lihat angka hariannya.', `<div class="tahap" role="group" aria-label="Tahap">${steps.map(([k, n, v, w, e]) => `<button type="button" data-do="set:corong:${k}" aria-pressed="${k === pilih_[0]}"><b>${n}<small>${e}</small></b><span class="n">${nf(v)}</span><span class="track"><i style="width:${Math.max(1, w * 100).toFixed(1)}%"></i></span></button>`).join('')}</div>${grafik({ id: 'corong', h: 130, d: 130, kecil: true, jenis: 'batang', seri: [{ l: pilih_[1], v: pilih_[5].slice(r.a, r.b + 1) }], fx: nf, v: nf(pilih_[2]), sub: `${pilih_[1].toLowerCase()}, ${r.label}`, head: i => `${pilih_[1].toLowerCase()}, ${tglx(r.a + i)}`, lab: i => tgl(r.a + i), pick: bukaHari(r, { akun: 'daftar', trial: 'trial', bayar: 'bayar' }[pilih_[0]]), aria: pilih_[1] + ' per hari' })}`, '', 'w5'),
        sec('Bacaan sebelum orang bayar', 'Tulisan terakhir yang dibuka sebelum pembayaran pertama.', vl.length ? `<div class="bars wide">${vl.map(([id, n]) => bar(con(id)?.title || 'Tulisan yang sudah dihapus', nf(n) + ' member', n / vl[0][1], { do: 'open:content:' + id })).join('')}</div>` : empty('Belum ada pembayaran pertama di periode ini', 'Pilih periode yang lebih panjang.'), '', 'w7'),
        sec('Semua akun', `${nf(tot)} akun, ${nf(sub + tr)} di antaranya punya akses. Akun mitra dan tim yang belum pernah bayar nggak ikut dihitung.`, `<div class="split" role="img" aria-label="${dist.map(d => `${d[0]} ${d[1]}`).join(', ')}">${dist.map(d => `<i style="--c:${d[2]};flex:${d[1]} 1 0" data-tip="${d[0]}|${nf(d[1])} akun|${pc(d[1] / tot)} dari semua akun"></i>`).join('')}</div><div class="bars porsi">${dist.map(d => `<button type="button" class="bar" data-do="ltab:member:${d[3]}"><b><i style="--c:${d[2]}"></i>${d[0]}</b><span class="n">${nf(d[1])}<small>${pc(d[1] / tot)}</small></span></button>`).join('')}</div>`, '<a class="link" href="#member-daftar">Lihat akunnya</a>')),
  };
};

V['member-paket'] = () => {
  const rows = D.packages.filter(p => p.tampil || D.members.some(m => payAt(m, T)?.pkg === p.id)).map(p => { const ms = D.members.filter(m => payAt(m, T)?.pkg === p.id); return { p, n: ms.length, v: sum(ms, m => mon(m, T)) }; }).sort((a, b) => b.v - a.v), tot = sum(rows, r => r.v), yr = sum(rows.filter(r => r.p.months > 1), r => r.v);
  return {
    html: top(tot ? `${esc(rows[0].p.name)} menyumbang ${pc(rows[0].v / tot, 0)} MRR` : 'Belum ada member yang bayar', `Paket tahunan ${pc(tot ? yr / tot : 0, 0)} dari MRR. Makin besar porsinya, makin sedikit perpanjangan yang harus dikejar.`, `${keluar('/langganan', ic('out') + 'Halaman langganan')}`)
      + grid(sec('MRR per paket', 'Tekan buat lihat membernya.', `<div class="bars wide">${rows.map(r => bar(r.p.name, rp(r.v), r.v / (rows[0].v || 1), { do: 'pkg:' + r.p.id })).join('')}</div>`, '<a class="link" href="#member-pendapatan">Per bulan</a>'),
        sec('Harga dan promo', 'Yang dibayar member di halaman langganan. Tekan paketnya buat mengubah.', table([['Paket'], ['Member', 1], ['Harga normal', 1], ['Dibayar sekarang', 1], ['Keterangan'], ['Di situs']], [...D.packages].sort((a, b) => (b.tampil !== false) - (a.tampil !== false) || a.price - b.price).map(p => { const bln = D.packages.find(x => x.months === 1 && jenis(x.id) === jenis(p.id)); return `<tr data-open="open:form:paket:${esc(p.id)}">${td(`<button type="button" class="cell" data-do="open:form:paket:${esc(p.id)}">${esc(p.name)}</button><small>${p.days} hari</small>`)}${num(rows.find(r => r.p === p)?.n || 0, 'Member')}${num(rpx(p.price), 'Normal')}${num(`<b>${rpx(hargaKini(p))}</b>`, 'Sekarang')}${td(p.off ? (promoAktif(p) ? `<span class="${p.promo != null && p.promo - T <= 8 ? 'warn' : ''}">Diskon ${p.off}%${p.promo == null ? '' : ` sampai ${tgl(p.promo)}`}</span>` : `Promo ${p.off}% selesai ${tgl(p.promo)}`) : bln && p.months >= 12 && hargaKini(bln) * 12 > p.price ? `Hemat ${rpx(hargaKini(bln) * 12 - p.price)} dari bayar bulanan 12 kali` : '', 'data-l=""')}${td(p.tampil === false ? tag('Disembunyikan') : tag('Ditampilkan', 'diam'), 'class="p-status" data-l=""')}</tr>`; }), 'stackable'))),
  };
};

/* Pembagian yang aman kalau penyebutnya nol */
const rasio = (a, b) => b ? a / b : 0;
const th = (key, k, l, r, sembunyi) => [`<button type="button" data-do="sort:${key}:${k}">${l}${S[key].sort === k ? ic(S[key].dir > 0 ? 'upw' : 'down') : ''}</button>`, r, `${sembunyi ? 'data-drop ' : ''}${S[key].sort === k ? `aria-sort="${S[key].dir > 0 ? 'ascending' : 'descending'}"` : ''}`];
/* Semua akun: yang pernah bayar (D.members) dan yang belum (akunLain) */
const barisAkun = () => [...[...D.members].sort((x, y) => (y.until > T) - (x.until > T) || (x.until > T ? x.until - y.until : y.until - x.until)).map(m => ({ id: m.id, m, nama: m.name, sampai: m.until, email: m.email, hp: m.hp, aktif: m.aktif, peran: m.peran, jabatan: m.jabatan, trial: m.trial, gabung: m.gabung ?? m.start })), ...akunLain()];
L.member = {
  satuan: 'akun', hint: 'Cari nama, email, atau nomor HP', data: () => urutAkun([...barisAkun(), ...akunTemuan()]), jauh: JAUH_AKUN, cari: x => `${x.nama} ${x.email} ${x.hp}`, buka: x => x.m ? 'open:member:' + x.id : 'open:k:member:' + x.id,
  tab: { luar: true, ke: v => v === 'tempo' ? '#member-tempo' : '#member-daftar', opsi: () => [['aktif', 'Aktif'], ['tempo', 'Jatuh tempo'], ['trial', 'Trial'], ['gratis', 'Gratis'], ['habis', 'Nonaktif'], ['semua', 'Semua akun']], cocok: (x, v) => v === 'semua' || (v === 'aktif' ? x.st === 'akses' || !!x.m && x.sampai > T : v === 'tempo' ? !!x.m && x.sampai > T && x.sampai <= T + 30 : v === 'habis' ? x.st === 'bekas' || !!x.m && x.sampai <= T : x.st === v) },
  saring: [{ k: 'hb', l: 'Masa akses', o: () => [['7', 'Habis 7 hari ini'], ['30', 'Habis 30 hari ini']], cocok: (x, v) => !!x.m && x.sampai > T && x.sampai <= T + +v }, { k: 'pkg', l: 'Semua paket', o: () => [...TINGKAT.map(([k, l]) => ['tk.' + k, `Semua ${l}`]), ...D.packages.map(p => [p.id, p.name])], cocok: (x, v) => { const p = paketAkun(x); return !!p && (v.startsWith('tk.') ? TINGKAT.find(t => t[0] === v.slice(3))?.[2].test(p) : p === v); } }, { k: 'per', l: 'Semua periode', o: () => [['1', 'Bulanan'], ['12', 'Tahunan']], cocok: (x, v) => { const p = paketAkun(x), b = x.m ? x.m.pays.at(-1).bln : p && p !== 'trial' ? pkgOf(p).months : 0; return !!b && (v === '12') === (b >= 12); } }, { k: 'ak', l: 'Aktivasi email', o: () => [['sudah', 'Sudah aktivasi'], ['belum', 'Belum aktivasi']], cocok: (x, v) => !!x.aktif === (v === 'sudah') }, { k: 'peran', l: 'Semua peran', o: () => D.peranAda.map(p => [p, namaPeran(p)]), cocok: (x, v) => v === 'user' ? !x.peran : !!x.peran?.includes(v) }, { k: 'urut', l: 'Urutan biasa', o: () => Object.entries(URUT_AKUN).map(([k, v]) => [k, v[0]]), cocok: () => true }],
  massal: [{ k: 'ingat', l: 'Tandai diingatkan', c: 'main', boleh: x => x.m && x.sampai > T && x.sampai < TANPA_BATAS && x.m.reminded == null, lakukan: l => ACT.remind(l.map(x => x.id).join(',')) }, { k: 'hapus', l: 'Hapus', c: 'bad', boleh: bolehHapusAkun, lakukan: l => openD('yakin', 'member.hapus:' + l.map(x => x.id).join(',')) }],
  kolom: [{ l: 'Member', v: x => x.nama, sub: x => esc(x.email), s: x => x.nama }, { l: 'Paket', hp: '', v: x => x.m || x.pkg && x.st === 'akses' ? lencanaPaket(x.m ? x.m.pays.at(-1).pkg : x.pkg) : cap(namaAkses(x)), s: x => x.m ? namaAkses(x) : 'zz' + x.st, c: x => namaAkses(x) }, { l: 'Akses sampai', hp: '', pos: 'status', v: x => x.sampai == null ? '-' : `${tag(...AKSES[kelAkses(x.sampai)])}<small>${x.sampai > TANPA_BATAS ? 'tanpa batas' : `${x.sampai > T ? 'habis ' : ''}${lama(x.sampai)}`}</small>`, s: x => x.sampai ?? null, c: x => x.sampai ? lama(x.sampai) : '-' }, { l: 'Dibaca 30 hari', hp: 'Dibaca', num: 1, v: x => x.m ? nf(x.m.reads) : '-', s: x => x.m ? x.m.reads : null }, { l: 'Per bulan', hp: '', num: 1, pos: 'kanan', v: x => x.m ? `<b>${rpx(nilai(x.m))}</b><small class="hp">per bulan</small>` : '-', s: x => x.m ? nilai(x.m) : null }, { l: 'Akun', drop: 1, v: x => `${x.aktif ? 'Aktif' : '<span class="warn">Belum aktivasi</span>'}${peranKhusus(x) ? `<small>${esc(peranAkun(x))}</small>` : ''}${x.hp ? `<small>${esc(x.hp)}</small>` : ''}`, s: x => x.aktif ? 1 : 0 }, { l: 'Bergabung', drop: 1, v: x => thn(x.m ? x.m.start : x.gabung), s: x => x.m ? x.m.start : x.gabung }],
  detail: x => ({ title: peranKhusus(x) && x.st === 'gratis' ? `Akun ${esc(namaPeran(peranKhusus(x)).toLowerCase())}` : { trial: 'Akun trial', akses: 'Akses tanpa pembayaran', bekas: 'Akses sudah habis' }[x.st] || 'Akun gratis', body: `<div><p class="big">${esc(x.nama)}</p><p>${esc(x.email)}, gabung ${thn(x.gabung)}</p></div>${facts([['Paket', esc(namaAkses(x))], ...(x.sampai == null ? [] : [['Akses', x.sampai > TANPA_BATAS ? 'tanpa batas' : `${x.sampai > T ? 'habis' : 'sudah habis'} ${lama(x.sampai)}`]])])}${bagianAkun(x)}`, foot: tombolAkun(x) }),
  kosong: ['Nggak ada akun di sini', 'Akun baru muncul setelah ada yang mendaftar.'],
};
const namaAkses = x => x.m ? pkgOf(x.m.pays.at(-1).pkg).name : { trial: 'Trial', akses: x.pkg ? pkgOf(x.pkg).name : 'Diberi akses', bekas: 'Pernah trial' }[x.st] || (peranKhusus(x) ? namaPeran(peranKhusus(x)) : 'Gratis');
F.akun = { judul: x => `Ubah data ${esc(x.nama)}`, ambil: r => cariBaris('member', r), isi: [{ k: 'hp', l: 'No HP', t: 'tel', max: 20 }, { k: 'jabatan', l: 'Jabatan', max: 255, h: 'Tampil sebagai keterangan penulis kalau orangnya menulis riset atau artikel' }, { k: 'aktif', l: 'Email sudah diaktivasi', t: 'switch', h: 'Nyalakan kalau orangnya nggak menerima email aktivasi. Kalau dimatikan, dia diminta verifikasi email lagi sebelum bisa membaca yang premium' }], simpan: (v, x) => ({ nama: 'account.update', data: { id: x.id, ...v }, pesan: `Data ${x.nama} disimpan`, jenis: 'Member', fn: () => { Object.assign(akun(x.id), v); } }) };
/* Satu halaman Subscriber: daftar akun dan jatuh tempo cuma beda pilihan status */
const pilihStatus = cur => { const l = barisAkun(); return barisPilih(pilihan('st-member', cur, L.member.tab.opsi().map(([v, t]) => [v, t, l.filter(x => L.member.tab.cocok(x, v)).length]), v => `ltab:member:${v}`, { l: 'Status akun' })); };
V['member-daftar'] = () => {
  if (isiDaftar('member') === 'tempo') lst('member').tab = 'aktif';
  const l = barisAkun(), n = v => l.filter(x => L.member.tab.cocok(x, v)).length, segera = l.filter(x => L.member.saring[0].cocok(x, '7')).length, belum = l.filter(x => L.member.tab.cocok(x, 'aktif') && !x.aktif).length, hadiah = l.filter(x => x.st === 'akses').length;
  return { html: top(`${nf(n('aktif'))} subscriber aktif`, `${hadiah ? `Termasuk ${nf(hadiah)} yang aksesnya diberi tanpa pembayaran. ` : ''}${nf(n('trial'))} orang lagi trial dan ${nf(n('gratis'))} akun gratis bisa ditawari.`, `<a class="btn" href="#kelola-emailtulis-baru">${ic('send')}Kirim email</a>` + csvBtn(['trial', 'gratis'].includes(isiDaftar('member')) ? 'l.member' : 'member') + B(ic('save') + 'Unduh Excel', 'akun.excel')) + pilihStatus(isiDaftar('member'))
    + figs([['Subscriber', nf(n('aktif')), `${segera} habis 7 hari ini`, 'member-tempo'], ['Trial', nf(n('trial')), 'masih jalan'], ['Nonaktif', nf(n('habis')), 'langganan atau trial sudah habis'], ['Belum aktivasi', nf(belum), 'subscriber yang emailnya belum aktif']]) + grid(polos(daftar('member'))), after: () => cariJauh('member') };
};

const kinRows = () => {
  const r = rng(), k = S.kin, first = {};
  D.members.forEach(m => { if (m.via && m.pays[0].day >= r.a && m.pays[0].day <= r.b) first[m.via] = (first[m.via] || 0) + 1; });
  const q = k.q.trim().toLowerCase();
  return D.contents.filter(c => (!q || `${c.title} ${c.author}`.toLowerCase().includes(q)) && (k.t === 'semua' || c.t === k.t) && (!k.cat || c.cat === k.cat) && (!k.author || c.author === k.author))
    .map(c => { const v = D.views(c, r.a, r.b); return { c, v, u: Math.round(v * c.unik), p: r.cmp ? D.views(c, r.pa, r.pb) : 0, k: first[c.id] || 0 }; })
    .sort((a, b) => (k.sort === 'title' ? a.c.title.localeCompare(b.c.title) : k.sort === 'day' ? a.c.day - b.c.day : a[k.sort] - b[k.sort]) * k.dir);
};
V['konten-kinerja'] = () => {
  const r = rng(), rows = kinRows(), show = S.kin.all ? rows : rows.slice(0, 10), tot = sum(rows, x => x.v), best = [...rows].sort((a, b) => b.k - a.k)[0], opt = (list, cur, l) => `<option value="">${l}</option>` + list.map(x => `<option ${x === cur ? 'selected' : ''}>${esc(x)}</option>`).join('');
  const lead = [...rows].sort((a, b) => b.v - a.v)[0];
  return {
    html: top(lead ? `“${esc(lead.c.title)}” paling banyak dibaca` : 'Nggak ada konten di filter ini', !ADMIN ? `${nf(rows.length)} tulisan, ${r.label}.` : best?.k ? `Paling sering dibuka sebelum orang bayar: ${best.c === lead.c ? 'tulisan yang sama' : `“${esc(best.c.title)}”`}, ${best.k} orang.` : 'Belum ada pembayaran pertama yang didahului bacaan di periode ini.', rangeBtn() + csvBtn('konten'))
      + figs([['Tayangan', nf(tot), delta(tot, sum(rows, x => x.p), r)], ['Pembaca unik', nf(sum(rows, x => x.u)), 'perkiraan, tanpa admin'], ...(ADMIN ? [['Jadi member', nf(sum(rows, x => x.k)), 'bayar setelah membaca']] : []), ['Suka dan komentar', nf(sum(rows, x => x.c.likes + x.c.komentar)), `${nf(sum(rows, x => x.c.likes))} suka, ${nf(sum(rows, x => x.c.komentar))} komentar`]], ADMIN ? '' : 'three')
      + grid(polos(`${chips('kin.t', S.kin.t, [['semua', 'Riset dan artikel'], ['r', 'Riset'], ['a', 'Artikel']])}<div class="filters f3"><input class="in" type="search" id="k-q" placeholder="Cari judul atau penulis" aria-label="Cari judul atau penulis" value="${esc(S.kin.q)}"><select class="in" id="k-cat" aria-label="Kategori atau sektor">${opt([...new Set(D.contents.filter(c => S.kin.t === 'semua' || c.t === S.kin.t).map(c => c.cat))].sort(), S.kin.cat, 'Semua kategori')}</select><select class="in" id="k-au" aria-label="Penulis">${opt(D.authors, S.kin.author, 'Semua penulis')}</select></div>
      ${rows.length ? table([th('kin', 'title', 'Judul'), th('kin', 'day', 'Terbit', 0, 1), th('kin', 'v', 'Tayangan', 1), th('kin', 'u', 'Pembaca', 1, 1), ...(ADMIN ? [th('kin', 'k', 'Jadi member', 1)] : [])], show.map(x => `<tr data-open="open:content:${esc(x.c.id)}">${td(`<button type="button" class="cell" data-do="open:content:${esc(x.c.id)}">${esc(x.c.title)}</button><small>${x.c.t === 'r' ? 'Riset' : 'Artikel'}, ${esc(x.c.author)}${x.c.premium ? ', premium' : ''}</small>`)}${td(tgl(x.c.day), 'class="n drop"')}${num(nf(x.v), 'Tayangan')}${`<td class="r drop">${nf(x.u)}</td>`}${ADMIN ? num(x.k || '-', 'Jadi member') : ''}</tr>`), 'stackable') + `<div class="more"><span>${show.length} dari ${rows.length} konten</span>${rows.length > 10 ? `<button type="button" class="link" data-do="allkin">${S.kin.all ? 'Sepuluh teratas saja' : 'Tampilkan semua'}</button>` : ''}</div>` : empty('Nggak ada konten yang cocok', 'Ganti kategori atau penulisnya.', '<button type="button" class="btn" data-do="resetkin">Hapus filter</button>')}`)),
    after() { $('k-q').oninput = e => { S.kin.q = e.target.value; lukis(true); }; $('k-cat').onchange = e => { S.kin.cat = e.target.value; render(true); }; $('k-au').onchange = e => { S.kin.author = e.target.value; render(true); }; },
  };
};

const SYARAT = q => [[q.kata >= 1000 || q.format === 'PDF', q.format === 'PDF' && q.kata < 1000 ? 'Naskahnya berupa PDF' : `${nf(q.kata)} kata`, 'Minimal 1.000 kata'], [!q.title.includes(':'), 'Judul tanpa titik dua', 'Judulnya masih pakai titik dua'], [q.cover, 'Cover sudah ada', 'Cover belum diunggah'], [q.sumber, 'Sumber data dicantumkan', 'Sumber data belum ada'], [q.posisi, 'Pernyataan kepemilikan saham diisi', 'Penulis belum mengisi pernyataan kepemilikan saham']];
/* Kalender terbit di halaman Artikel Edukasi dan Katalog Riset. Tulisan jenis lain di hari yang sama cukup jumlahnya, biar jadwalnya nggak tabrakan. */
const jadwalTerbit = t => { const l = D.queue.filter(q => q.status === 'jadwal'), lain = t === 'r' ? 'artikel' : 'riset'; const bebas = Array.from({ length: 7 }, (_, k) => T + k).filter(i => !l.some(q => q.tayang === i)).length; return grid(sec('Jadwal terbit 7 hari', bebas === 7 ? 'Belum ada yang dijadwalkan. Tanggalnya dipilih waktu menyetujui tulisan.' : `${bebas} hari masih kosong.`, `<div class="scroll"><div class="jadwal">${Array.from({ length: 7 }, (_, k) => { const i = T + k, own = l.filter(q => q.t === t && q.tayang === i), n = l.filter(q => q.t !== t && q.tayang === i).length; return `<div class="${own.length || n ? '' : 'kosong'}"><p>${k ? HARI[at(i).getUTCDay()] : 'Hari ini'}, ${at(i).getUTCDate()}</p>${own.map(q => `<button type="button" data-do="open:art:${esc(q.id)}">${esc(q.title)}</button>`).join('') || (n ? '' : '<span>Kosong</span>')}${n ? `<span>${n} ${lain}</span>` : ''}</div>`; }).join('')}</div></div>`)); };

const hasil = c => { const g = (c.kini - c.awal) / c.awal, ret = c.rek === 'SELL' ? -g : g, hit = c.rek === 'BUY' ? c.kini >= c.target : c.rek === 'SELL' ? c.kini <= c.target : Math.abs(g) <= .1; return { ret, hit, salah: c.rek === 'HOLD' ? Math.abs(g) > .1 : ret < 0 }; };
V['konten-rapor'] = () => {
  const list = D.calls.filter(c => S.rek === 'semua' || c.rek === S.rek).map(c => ({ c, h: hasil(c) })).sort((a, b) => b.h.ret - a.h.ret), hit = list.filter(x => x.h.hit).length, bad = list.filter(x => x.h.salah), avg = sum(list, x => x.h.ret) / (list.length || 1);
  if (!D.calls.length) return { html: top('Belum ada rekomendasi yang bisa dihitung', 'Riset muncul di sini kalau punya kode emiten, rekomendasi, target harga, dan harga penutupannya ada.') };
  return {
    html: top(`${hit} dari ${list.length} rekomendasi sudah tepat sasaran`, bad.length ? `${esc(bad.slice(0, 5).map(x => x.c.kode).join(', '))}${bad.length > 5 ? ` dan ${bad.length - 5} lainnya` : ''} bergerak berlawanan arah. Layak ditinjau ulang atau dibuatkan riset lanjutan.` : 'Nggak ada yang bergerak berlawanan arah.', csvBtn('rapor'))
      + figs([['Tepat sasaran', pc(rasio(hit, list.length), 0), `${hit} dari ${list.length}`], ['Rata-rata hasil', sg(avg, pc), 'sejak riset terbit'], ['Berlawanan arah', nf(bad.length), 'perlu ditinjau']], 'three')
      + grid(polos(`${chips('rek', S.rek, ['semua', 'BUY', 'HOLD', 'SELL'].map(x => [x, x === 'semua' ? 'Semua' : x, x === 'semua' ? D.calls.length : D.calls.filter(c => c.rek === x).length]))}
        <div class="atur-g">${seg('rapor', S.rapor, [['saham', 'Per saham'], ['hasil', 'Per hasil']], 'Cara lihat')}</div>
        ${S.rapor === 'hasil' ? raporTitik(list.map(x => x.c)) : `<div>${list.map(({ c, h }) => `<button type="button" class="call" data-do="open:call:${esc(c.id)}"><span><b>${esc(c.kode)}</b><small>${esc(c.rek)}</small></span>${posisi({ c, h })}<span class="end n"><span class="${h.salah ? 'down' : h.ret > 0 ? 'up' : ''}">${sg(h.ret, pc)}</span><small>${h.hit ? 'Tepat' : h.salah ? 'Berlawanan' : 'Berjalan'}</small></span></button>`).join('')}</div>
        <div class="legend"><span><i class="bul" style="--c:var(--mute)"></i>Harga saat terbit</span><span><i class="bul" style="--c:var(--up)"></i>Harga sekarang</span><span><i class="teg" style="--c:var(--ink)"></i>Target</span></div>`}`)),
  };
};

V['konten-cakupan'] = () => {
  const list = [...D.sectors].sort((a, b) => b.isi / b.total - a.isi / a.total), low = list.at(-1), isi = sum(list, s => s.isi), tot = sum(list, s => s.total), want = D.sectors.flatMap(s => s.cari.map(x => ({ ...x, s }))).sort((a, b) => b.n - a.n).slice(0, 6);
  if (!list.length) return { html: top('Data induk emiten masih kosong', 'Import data induk di Emiten Hub dulu.') };
  return {
    html: top(`${esc(low.name)} paling jarang dibahas`, `Baru ${low.isi} dari ${low.total} emiten. Secara keseluruhan ${isi} dari ${tot} emiten sudah punya riset atau artikel.`, csvBtn('cakupan'))
      + grid(sec('Cakupan per sektor', S.cakup === 'peta' ? 'Luas kotak = jumlah emiten. Hijau di atas rata-rata, merah di bawah.' : 'Porsi emiten yang sudah dibahas. Tekan buat lihat celahnya.', `<div class="atur-g">${seg('cakup', S.cakup, [['daftar', 'Daftar'], ['peta', 'Peta']], 'Cara lihat')}</div>${S.cakup === 'peta' ? `<div class="plot" id="p-peta" data-gr="peta" data-h="340" style="min-height:340px"></div>` : barSektor(list)}`, '', 'w7'),
        sec('Paling ramai ditransaksikan, belum dibahas', 'Nilai transaksi di hari bursa terakhir.', want.length ? `<div class="bars wide">${want.map(w => bar(w.kode, rp(w.n), w.n / want[0].n, { do: 'open:sector:' + w.s.id })).join('')}</div>` : empty('Belum ada data transaksinya', 'Muncul setelah data penutupan masuk.'), '', 'w5')),
  };
};

const secHonor = (asal, w) => { const p = pool(asal); return sec(`Honor mitra ${bulanPool(asal)}`, p.ok ? '<span class="up">Sudah disetujui, siap ditransfer.</span>' : p.total ? `Budget ${rp(p.total)}, dibagi menurut peringkat tayangan. ${asal === D.pool ? `Masih bergerak sampai ${tgl(ujungBulan)}.` : 'Bulannya sudah selesai, tinggal disetujui.'}` : '<span class="warn">Budgetnya belum diatur, jadi honornya masih Rp0.</span>', p.rows.length ? table([['Mitra'], ['Tayangan', 1], ['Porsi', 1], ['Honor', 1]], p.rows.map(x => `<tr>${td(`<b>${esc(x.name)}</b><small>${ketHonor(x)}</small>`)}${num(nf(x.v), 'Tayangan')}${num(pc(x.persen, 0), 'Porsi')}${num(rpx(x.pay), 'Honor')}</tr>`), 'stackable') + `<p class="bantu">${ATURAN_HONOR}</p>` : empty('Belum ada mitra aktif', 'Terima lamaran di halaman Mitra Analis.'), p.ok ? B('Lihat daftarnya', 'open:pool:' + p.id) : !p.rows.length ? '' : p.total ? `<button type="button" class="btn main" data-do="open:pool:${p.id}">${asal === D.pool ? 'Lihat rincian' : 'Periksa dan setujui'}</button>` : B('Atur budget', 'open:form:budget:' + p.id, 'main'), w); };
V['konten-penulis'] = () => {
  const r = rng(), p = pool(), au = D.authors.map(n => { const own = D.contents.filter(c => c.author === n); return { n, v: sum(own, c => D.views(c, r.a, r.b)), k: own.filter(c => c.day >= r.a && c.day <= r.b).length }; }).sort((a, b) => b.v - a.v), tot = sum(au, a => a.v);
  const lk = sum(D.contents, c => c.likes), km = sum(D.contents, c => c.komentar);
  return {
    html: top(tot ? `${esc(au[0].n)} menyumbang ${pc(au[0].v / tot, 0)} tayangan` : 'Belum ada tayangan di periode ini', `Dari ${nf(tot)} tayangan riset dan artikel, ${r.label}.`, rangeBtn() + csvBtn('penulis'))
      + grid(sec('Porsi tayangan per penulis', r.label, `<div class="bars wide">${au.map(a => bar(a.n, pc(a.v / (tot || 1)), a.v / (tot || 1), { full: 1, do: 'author:' + a.n })).join('')}</div>`, '', 'w5'),
        secHonor(D.pool, 'w7'))
      + (D.poolLalu.length ? grid(D.poolLalu.map(x => secHonor(x, '')).join('')) : '')
      + figs([['Total honor', rp(p.pay), p.total ? `dari budget ${rp(p.total)}` : 'budget belum diatur'], ['Tulisan mitra', nf(p.q), `terbit ${sejakBulan}`], ['Tayangan mitra', nf(p.v), sejakBulan], ['Skor interaksi', nf(lk + km), `${nf(lk)} suka, ${nf(km)} komentar`]])
      + grid(sec('Budget pool per bulan', 'Total yang dibagi ke mitra. Bulan yang belum diatur dihitung Rp0.', daftar('budget'), B(ic('plus') + 'Atur budget', 'open:form:budget'))),
  };
};

const saringGrafik = (k, cur, l, aria) => wide() ? seg(k, cur, l, aria) : chips(k, cur, l, { l: aria, daftar: true });
V['pembaca-trafik'] = () => {
  const r = rng(), M = { web: 'Website', r: 'Riset', a: 'Artikel' }, k = S.met, cum = S.mode === 'akumulasi', acc = v => { let s = 0; return cum ? v.map(x => s += x) : v; }, now = jml(k, r.a, r.b), prev = jml(k, r.pa, r.pb);
  const raw = D.series[k].slice(r.a, r.b + 1), hi = raw.indexOf(Math.max(...raw)), vals = acc(raw), pv = r.cmp ? acc(D.series[k].slice(r.pa, r.pb + 1)) : null;
  const total = jml('web', 0, T), J = jam(190, 236), share = D.halaman;
  const x = dv(now, prev);
  const o = { id: 'web', h: 210, d: 280, jenis: 'garis', seri: [{ l: 'Tayangan', v: vals }], lawan: pv, lawanAwal: r.cmp ? prev : null, nol: true, fx: nf, v: nf(now), sub: `${r.cmp ? `<span class="${x.cls}">${x.txt}</span> ` : ''}tayangan ${M[k].toLowerCase()}, ${r.label}`, head: i => cum ? `terkumpul sampai ${tgl(r.a + i)}` : tglx(r.a + i), lab: i => tgl(r.a + i), pick: bukaHari(r, k + (cum ? 'kum' : '')), aria: `Tayangan ${M[k]}`,
    tabel: () => table([['Tanggal'], ['Tayangan', 1], ...(pv ? [['Sebelumnya', 1]] : [])], vals.map((v, i) => `<tr>${td(tglx(r.a + i))}${num(nf(v))}${pv ? num(nf(pv[i])) : ''}</tr>`)) };
  return {
    html: top(r.cmp ? `Tayangan ${M[k].toLowerCase()} ${x.d >= 0 ? 'naik' : 'turun'} ${pc(Math.abs(x.d), 0)}` : `${nf(now)} tayangan ${M[k].toLowerCase()}`, `Puncaknya ${tglx(r.a + hi)} dengan ${nf(raw[hi])} tayangan. Tekan satu hari di grafik buat lihat penyebabnya.`, rangeBtn() + csvBtn('trafik'))
      + grid(polos(`<div class="alat atur">${saringGrafik('met', k, Object.entries(M), 'Yang dihitung')}${saringGrafik('mode', S.mode, [['harian', 'Harian'], ['akumulasi', 'Akumulasi']], 'Cara hitung')}${tblBtn('web')}</div>
        ${grafik(o)}<div class="kaki-g">${S.tbl.has('web') ? '' : togelLawan(o)}</div>`, 'w12'))
      + figs([['Tayangan hari ini', nf(D.series.web[T]), 'website, sampai sekarang'], ['Tayangan bulan ini', nf(jml('web', awalBulan, T)), sejakBulan], ['Pengunjung harian', nf(jml('unik', r.a, r.b)), delta(jml('unik', r.a, r.b), jml('unik', r.pa, r.pb), r)], ['Total setahun', nf(total), '365 hari terakhir']])
      + grid(sec('Jam ramai', `30 hari terakhir. Paling ramai ${J.puncak} WIB, cocok buat jadwal terbit.`, J.html, tblBtn('jam'), 'w7'),
        sec('Halaman paling sering dikunjungi', '30 hari terakhir', share.length ? `<div class="bars wide">${share.map(([u, n]) => bar(u, nf(n), n / share[0][1])).join('')}</div>` : empty('Belum ada kunjungan tercatat', ''), '', 'w5')),
  };
};

V['sistem-data'] = () => {
  const bad = D.sources.filter(s => s.runs.at(-1) === 2);
  return {
    html: top(bad.length ? `${esc(bad.map(s => s.name).join(', '))} perlu dicek` : 'Semua sumber data normal', bad.length ? 'Halaman yang pakai data ini menampilkan angka lama sampai sinkron berhasil lagi.' : 'Semua data terakhir masuk sesuai jadwal.')
      + grid(polos(`<ul class="queue two">${[...D.sources].sort((a, b) => b.runs.at(-1) - a.runs.at(-1)).map(s => { const st = s.runs.at(-1); return `<li>${row({ do: 'open:src:' + s.id, icon: st === 2 ? 'warn' : 'pulse', hot: st === 2 ? 'bad' : '', title: s.name, sub: `${st === 2 ? '<span class="down">Perlu dicek.</span> Data' : 'Data'} terakhir ${esc(s.last)}`, end: `<span class="runs" role="img" aria-label="${s.runs.filter(x => x === 2).length} gagal dari sinkron terakhir">${s.runs.map(x => `<i class="k${x}"></i>`).join('')}</span>` })}</li>`; }).join('')}</ul><div class="legend"><span><i style="--c:var(--up)"></i>Berhasil</span><span><i style="--c:var(--warn)"></i>Sebagian</span><span><i style="--c:var(--down)"></i>Gagal</span><span>Sinkron terakhir, paling banyak 14</span></div>`)),
  };
};
const waktuLog = l => l.hari === T ? `Hari ini, ${esc(l.jam)}` : tglJam(l.hari, l.jam);
/* D.log = yang terbaru dan tindakan dari halaman ini (yang masih bisa dibatalkan). K('log') = isi lengkapnya, hasil pencarian, dan yang lebih lama.
   Keduanya disatukan lewat nomor catatannya. Tindakan barusan belum punya nomor, jadi dicocokkan lewat tulisannya. */
function barisLog() {
  const luar = new Map((K('log')?.rows || []).map(x => [+x.id, x])), isi_ = D.log.filter(l => l.id).map(l => +l.id), ada = new Set(isi_);
  const satu = l => { let y = l.id ? luar.get(+l.id) : null; if (!l.id && l.hari === T) for (const x of luar.values()) if (x.saya && x.day === T && !ada.has(+x.id) && x.apa.startsWith(l.apa.slice(0, 200))) { y = x; break; } if (y) ada.add(+y.id); return { ...y, ...l, id: l.id || y?.id, oleh: y?.oleh ?? (l.id ? undefined : 'tim') }; };
  const l = D.log.map(satu), baru = l.filter(x => !x.id), lain = [...luar.values()].filter(x => !ada.has(+x.id)).map(x => ({ ...x, hari: x.day }));
  return [...baru.map((x, i) => ({ id: 'g' + (baru.length - i), l: x })), ...[...l.filter(x => x.id), ...lain].sort((a, b) => b.id - a.id).map(x => ({ id: 's' + x.id, l: x }))];
}
const OLEH = [['tim', 'Admin dan tim'], ['member', 'Member'], ['sistem', 'Tanpa akun']], KAPAN = [['1', 'Hari ini'], ['7', '7 hari terakhir'], ['30', '30 hari terakhir'], ['90', '90 hari terakhir']];
L.log = {
  satuan: 'tindakan', hint: 'Cari tindakan, nama, email, atau IP', data: barisLog, cari: x => `${x.l.apa} ${x.l.siapa} ${x.l.email || ''} ${x.l.aksi || ''} ${x.l.ip || ''}`, jauh: { lagi: true, saring: true },
  saring: [{ k: 'jenis', l: 'Semua jenis', o: () => K('log')?.jenis || [...new Set(D.log.map(l => l.jenis))], cocok: (x, v) => x.l.jenis === v }, { k: 'oleh', l: 'Semua orang', o: () => OLEH, cocok: (x, v) => x.l.oleh === v }, { k: 'kapan', l: 'Semua waktu', o: () => KAPAN, cocok: (x, v) => x.l.hari > T - v }],
  kolom: [{ l: 'Tindakan', v: x => x.l.apa, sub: x => `${esc(x.l.siapa)}${x.l.batal ? ', sudah dibatalkan' : ''}` }, { l: 'Jenis', hp: '', v: x => cap(x.l.jenis), s: x => x.l.jenis }, { l: 'Waktu', hp: '', v: x => waktuLog(x.l), s: x => x.l.hari + parseFloat(x.l.jam) / 100 }, { l: '', num: 1, v: x => x.l.no && !x.l.batal ? `<button type="button" class="btn kecil" data-do="batal:${x.l.no}">Batalkan</button>` : '' }],
  grup: { kol: 'Waktu', f: perHari(x => x.l.hari) },
  detail: ({ l }) => ({ title: 'Tindakan', body: `<p class="jdl">${esc(l.apa)}</p>${facts([['Oleh', `${esc(l.siapa)}${l.email ? `<br><span style="font-weight:400;font-size:12px;color:var(--mute)">${esc(l.email)}</span>` : ''}`], ['Waktu', waktuLog(l)], ['Jenis', esc(l.jenis)], ...(l.aksi ? [['Nama tindakan', esc(l.aksi)], ['Nomor', '#' + esc(l.id)], ['Alamat IP', esc(l.ip || '-')], ['Perangkat', esc(l.alat || '-')]] : []), ['Status', l.batal ? 'Sudah dibatalkan' : l.no ? 'Masih bisa dibatalkan' : 'Tersimpan']])}`, foot: l.no && !l.batal ? B('Batalkan tindakan ini', 'batal:' + l.no, 'bad') : B('Tutup', 'close') }),
  kosong: ['Belum ada catatan', 'Tiap perubahan tercatat di sini.'],
};
V['sistem-log'] = () => { muat('log'); const n = K('log')?.semua; return { html: top('Siapa mengubah apa', `Tiap tindakan dan pembatalannya tercatat${n ? `, semuanya ${nf(n)}` : ''}. Pencarian dan saringan membaca semua catatan, bukan cuma yang tampil. Tindakanmu sejak halaman ini dibuka masih bisa dibatalkan dari sini.`, csvBtn('log')) + (S.muat.log === 'gagal' ? `<p class="say"><b class="down">Catatan lamanya gagal dimuat.</b> ${esc(S.galat || '')} ${B('Coba lagi', 'muat:log')}</p>` : '') + grid(polos(daftar('log'))) }; };

/* Paket dan budget pool, dibuka dari halaman yang sudah ada */
F.paket = {
  judul: x => `Ubah ${esc(x.name)}`, ambil: r => pkgOf(r), pesan: 'Harga baru berlaku buat pembayaran berikutnya. Yang sudah dibayar nggak berubah.',
  isi: x => [{ k: 'name', l: 'Nama paket', w: 1 }, { k: 'price', l: 'Harga normal (Rp)', t: 'uang', s: 1, w: 1, min: 1000 }, { k: 'days', l: 'Durasi (hari)', t: 'angka', s: 1, w: 1, min: 1, maks: 3650 }, { k: 'off', l: 'Diskon promo (%)', t: 'angka', s: 1, maks: 90, bulat: 1, h: '0 berarti tanpa promo' }, { k: 'promo', l: 'Promo sampai', t: 'date', s: 1, h: 'Wajib kalau ada diskon' }, { k: 'tampil', l: 'Tampilkan di halaman langganan', t: 'switch', d: x.tampil !== false }],
  cek: v => !Number.isInteger(v.days) ? ['days', 'Durasi harus bilangan bulat'] : v.off && v.promo == null ? ['promo', 'Isi tanggal berakhirnya. Tanpa itu situs memakai harga normal'] : v.off && v.promo < T ? ['promo', 'Tanggalnya sudah lewat'] : null,
  simpan: (v, x) => ({ nama: 'package.update', data: { id: x.id, ...v, promo: v.promo == null ? null : iso(v.promo) }, pesan: `Paket ${v.name} disimpan`, jenis: 'Paket', fn: () => { const p = pkgOf(x.id); if (p) Object.assign(p, v, { off: v.off || 0, promo: v.off ? v.promo : null }); } }),
};
const namaPeriode = b => `${BLNP[b.bl - 1]} ${b.th}`;
L.budget = {
  satuan: 'bulan', hint: 'Cari bulan atau catatan', data: () => [...D.budget].sort((a, b) => b.th - a.th || b.bl - a.bl), cari: x => `${namaPeriode(x)} ${x.catatan}`, buka: x => 'open:form:budget:' + x.id,
  kolom: [{ l: 'Periode', v: namaPeriode, s: x => x.th * 12 + x.bl }, { l: 'Total budget', num: 1, v: x => rpx(x.total), s: x => x.total }, { l: 'Catatan', hp: '', v: x => esc(x.catatan || '-') }, { l: 'Diperbarui', v: x => thn(x.ubah), s: x => x.ubah }], kosong: ['Belum ada budget', 'Atur budget bulan pertama.'],
};
F.budget = {
  judul: x => x ? `Budget ${namaPeriode(x)}` : 'Atur budget pool', ambil: r => D.budget.find(x => x.id === r) || (/^20\d\d-\d{1,2}$/.test(r) ? { id: r, th: +r.slice(0, 4), bl: +r.slice(5), total: null, catatan: '' } : null), isi: x => [{ k: 'bl', l: 'Bulan', t: 'select', s: 1, d: at(T).getUTCMonth() + 1, o: x ? [[x.bl, BLNP[x.bl - 1]]] : BLNP.map((b, i) => [i + 1, b]) }, { k: 'th', l: 'Tahun', s: 1, w: 1, d: at(T).getUTCFullYear(), pola: [/^20\d\d$/, 'Tahunnya empat angka, misalnya 2026'] }, { k: 'total', l: 'Total budget (Rp)', t: 'uang', w: 1, min: 1 }, { k: 'catatan', l: 'Catatan', t: 'area', r: 3 }],
  cek: (v, x) => x && +v.th !== x.th ? ['th', 'Tahunnya nggak bisa dipindah, atur bulan baru saja'] : D.budget.some(b => b.id !== x?.id && b.th === +v.th && b.bl === +v.bl) ? ['bl', 'Bulan ini sudah ada budgetnya, ubah yang itu saja'] : null,
  simpan: (v, x) => { const o = { bl: +v.bl, th: +v.th, total: v.total, catatan: v.catatan, ubah: T }, id = `${o.th}-${o.bl}`; return { nama: 'pool.budget', data: { ...o, ubah: undefined }, pesan: `Budget ${namaPeriode(o)} disimpan`, jenis: 'Honor', fn: () => { const b = D.budget.find(z => z.id === id); if (b) Object.assign(b, o); else D.budget.push({ id, ...o }); const p = semuaPool().find(z => z.id === id); if (p) Object.assign(p, { set: true, total: o.total }); } }; },
};
