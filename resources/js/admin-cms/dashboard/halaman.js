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
const dueRow = m => { const p = m.pays.at(-1), wait = nunggu(m); return row({ do: 'open:member:' + m.id, title: m.name, sub: `${esc(pkgOf(p.pkg).name)}, ${m.until > T ? 'habis' : 'sudah habis'} ${lama(m.until)}${wait ? '. <span class="up">Transfer nunggu dicek</span>' : m.reminded ? '. <span class="up">Sudah diingatkan</span>' : rawan(m) ? `. <span class="warn">Rawan, baca ${m.reads} kali</span>` : ''}`, end: rpx(hargaTempo(m)) }); };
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
  const vl = Object.entries(via).filter(e => e[0]).sort((p, q) => q[1] - p[1]).slice(0, 6);
  const steps = [['akun', 'Akun baru', x.akun, 1, 'daftar gratis', D.series.daftar], ['trial', 'Mulai trial', x.trial, x.trial / x.akun, `${pc(x.trial / x.akun, 0)} dari akun baru`, D.series.trial], ['bayar', 'Bayar pertama', x.bayar, x.bayar / x.akun, `${pc(x.bayar / x.trial)} dari trial`, deret().baru]], pilih_ = steps.find(z => z[0] === S.corong) || steps[0];
  const dist = [['Subscriber', sub, 'var(--s1)', 'aktif'], ['Trial', tr, 'var(--s2)', 'trial'], ['Nonaktif', jumlah('habis'), 'var(--s3)', 'habis'], ['Gratis', jumlah('gratis'), 'var(--prev)', 'gratis']];
  return {
    html: top(`${pc(x.bayar / x.trial, 0)} orang yang trial lanjut bayar`, `${nf(x.trial - x.bayar)} trial nggak lanjut, ${r.label}. ${x.bayar / x.trial < x.trial / x.akun ? 'Di sini paling banyak orang berhenti.' : 'Paling banyak orang berhenti sebelum sempat trial.'}`, rangeBtn())
      + figs([['Konversi trial', pc(x.bayar / x.trial), deltaP(x.bayar / x.trial, y.bayar / y.trial, r)], ['Trial nggak lanjut', pc(1 - x.bayar / x.trial), deltaP(1 - x.bayar / x.trial, 1 - y.bayar / y.trial, r, 1)], ['Akun baru', nf(x.akun), delta(x.akun, y.akun, r)], ['Perpanjangan', pc(rr.rate, 0), `${rr.ok} dari ${rr.due} bayar lagi, 30 hari sampai ${tgl(r.b)}`]])
      + grid(sec('Dari daftar sampai bayar', 'Tekan satu tahap buat lihat angka hariannya.', `<div class="tahap" role="group" aria-label="Tahap">${steps.map(([k, n, v, w, e]) => `<button type="button" data-do="set:corong:${k}" aria-pressed="${k === pilih_[0]}"><b>${n}<small>${e}</small></b><span class="n">${nf(v)}</span><span class="track"><i style="width:${Math.max(1, w * 100).toFixed(1)}%"></i></span></button>`).join('')}</div>${grafik({ id: 'corong', h: 130, d: 130, kecil: true, jenis: 'batang', seri: [{ l: pilih_[1], v: pilih_[5].slice(r.a, r.b + 1) }], fx: nf, v: nf(pilih_[2]), sub: `${pilih_[1].toLowerCase()}, ${r.label}`, head: i => `${pilih_[1].toLowerCase()}, ${tglx(r.a + i)}`, lab: i => tgl(r.a + i), pick: bukaHari(r, { akun: 'daftar', trial: 'trial', bayar: 'bayar' }[pilih_[0]]), aria: pilih_[1] + ' per hari' })}`, '', 'w5'),
        sec('Bacaan yang bikin orang bayar', 'Konten terakhir yang dibuka sebelum pembayaran pertama.', vl.length ? `<div class="bars wide">${vl.map(([id, n]) => bar(con(id).title, nf(n) + ' member', n / vl[0][1], { do: 'open:content:' + id })).join('')}</div>` : empty('Belum ada pembayaran pertama di periode ini', 'Pilih periode yang lebih panjang.'), '', 'w7'),
        sec('Semua akun', `${nf(tot)} akun, ${nf(sub + tr)} di antaranya punya akses penuh. Akun mitra dihitung terpisah.`, `<div class="split" role="img" aria-label="${dist.map(d => `${d[0]} ${d[1]}`).join(', ')}">${dist.map(d => `<i style="--c:${d[2]};flex:${d[1]} 1 0" data-tip="${d[0]}|${nf(d[1])} akun|${pc(d[1] / tot)} dari semua akun"></i>`).join('')}</div><div class="bars porsi">${dist.map(d => `<button type="button" class="bar" data-do="ltab:member:${d[3]}"><b><i style="--c:${d[2]}"></i>${d[0]}</b><span class="n">${nf(d[1])}<small>${pc(d[1] / tot)}</small></span></button>`).join('')}</div>`, '<a class="link" href="#member-daftar">Lihat akunnya</a>')),
  };
};

V['member-paket'] = () => {
  const rows = D.packages.map(p => { const ms = D.members.filter(m => payAt(m, T)?.pkg === p.id); return { p, n: ms.length, v: sum(ms, m => mon(m, T)) }; }).sort((a, b) => b.v - a.v), tot = sum(rows, r => r.v), yr = sum(rows.filter(r => r.p.months > 1), r => r.v);
  return {
    html: top(`${esc(rows[0].p.name)} menyumbang ${pc(rows[0].v / tot, 0)} MRR`, `Paket tahunan ${pc(yr / tot, 0)} dari MRR. Makin besar porsinya, makin sedikit perpanjangan yang harus dikejar.`, `<a class="btn" href="https://researchavenir.com/langganan" target="_blank" rel="noopener">${ic('out')}Halaman langganan</a>`)
      + grid(sec('MRR per paket', 'Tekan buat lihat membernya.', `<div class="bars wide">${rows.map(r => bar(r.p.name, rp(r.v), r.v / rows[0].v, { do: 'pkg:' + r.p.id })).join('')}</div>`, '<a class="link" href="#member-pendapatan">Per bulan</a>'),
        sec('Harga dan promo', 'Sama dengan halaman langganan di situs. Tekan paketnya buat mengubah.', table([['Paket'], ['Member', 1], ['Harga normal', 1], ['Dibayar sekarang', 1], ['Keterangan'], ['Di situs']], D.packages.map(p => { const bln = D.packages.find(x => x.months === 1 && jenis(x.id) === jenis(p.id)); return `<tr data-open="open:form:paket:${esc(p.id)}">${td(`<button type="button" class="cell" data-do="open:form:paket:${esc(p.id)}">${esc(p.name)}</button><small>${p.days} hari</small>`)}${num(rows.find(r => r.p === p).n, 'Member')}${num(rpx(p.price), 'Normal')}${num(`<b>${rpx(hargaKini(p))}</b>`, 'Sekarang')}${td(p.off ? (promoAktif(p) ? `<span class="${p.promo != null && p.promo - T <= 8 ? 'warn' : ''}">Diskon ${p.off}%${p.promo == null ? '' : ` sampai ${tgl(p.promo)}`}</span>` : `Promo ${p.off}% selesai ${tgl(p.promo)}`) : bln ? `Hemat ${rpx(hargaKini(bln) * 12 - p.price)} dari bayar bulanan 12 kali` : '', 'data-l=""')}${td(p.tampil === false ? tag('Disembunyikan') : tag('Ditampilkan', 'up'), 'data-l=""')}</tr>`; }), 'stackable'))),
  };
};

/* Iklan yang tanggalnya sudah lewat atau belum mulai nggak ditulis Aktif */
const statusIklan = a => !a.aktif ? 'Mati' : a.selesai && a.selesai < iso(T) ? 'Selesai' : a.mulai && a.mulai > iso(T) ? 'Terjadwal' : 'Aktif';
const th = (key, k, l, r, sembunyi) => [`<button type="button" data-do="sort:${key}:${k}">${l}${S[key].sort === k ? ic(S[key].dir > 0 ? 'upw' : 'down') : ''}</button>`, r, `${sembunyi ? 'data-drop ' : ''}${S[key].sort === k ? `aria-sort="${S[key].dir > 0 ? 'ascending' : 'descending'}"` : ''}`];
/* Semua akun: yang pernah bayar (D.members) dan yang belum (akunLain) */
const barisAkun = () => [...[...D.members].sort((x, y) => (y.until > T) - (x.until > T) || (x.until > T ? x.until - y.until : y.until - x.until)).map(m => ({ id: m.id, m, nama: m.name, sampai: m.until })), ...akunLain()];
L.member = {
  satuan: 'akun', hint: 'Cari nama, nomor, email, atau HP', data: barisAkun, cari: x => `${x.nama} ${x.id} ${akun(x.id).email} ${akun(x.id).hp}`, buka: x => x.m ? 'open:member:' + x.id : 'open:k:member:' + x.id,
  tab: { luar: true, ke: v => v === 'tempo' ? '#member-tempo' : '#member-daftar', opsi: () => [['aktif', 'Aktif'], ['tempo', 'Jatuh tempo'], ['trial', 'Trial'], ['gratis', 'Gratis'], ['habis', 'Nonaktif'], ['semua', 'Semua akun']], cocok: (x, v) => v === 'semua' || (v === 'aktif' ? !!x.m && x.sampai > T : v === 'tempo' ? !!x.m && x.sampai > T && x.sampai <= T + 30 : v === 'habis' ? !!x.m && x.sampai <= T : x.st === v) },
  saring: [{ k: 'hb', l: 'Masa akses', o: () => [['7', 'Habis 7 hari ini'], ['30', 'Habis 30 hari ini']], cocok: (x, v) => !!x.m && x.sampai > T && x.sampai <= T + +v }, { k: 'pkg', l: 'Semua paket', o: () => D.packages.map(p => [p.id, p.name]), cocok: (x, v) => x.m?.pays.at(-1).pkg === v }, { k: 'per', l: 'Semua periode', o: () => [['1', 'Bulanan'], ['12', 'Tahunan']], cocok: (x, v) => x.m && pkgOf(x.m.pays.at(-1).pkg).months === +v }, { k: 'ak', l: 'Aktivasi', o: () => [['belum', 'Belum aktivasi'], ['wa', 'Sudah di grup WA'], ['nowa', 'Belum di grup WA']], cocok: (x, v) => { const a = akun(x.id); return v === 'belum' ? !a.aktif : v === 'wa' ? a.wa : !a.wa; } }],
  massal: [{ k: 'ingat', l: 'Tandai diingatkan', c: 'main', boleh: x => x.m && x.sampai > T && !x.m.reminded, lakukan: l => ACT.remind(l.map(x => x.id).join(',')) }, { k: 'wa', l: 'Tandai masuk grup WA', boleh: x => !akun(x.id).wa, lakukan: l => { const ids = l.map(x => x.id); change('account.group', { ids }, `${ids.length} akun ditandai masuk grup WA`, 'Member', () => { for (const i of ids) D.akunUbah[i] = { ...D.akunUbah[i], wa: true }; }); } }],
  kolom: [{ l: 'Member', v: x => x.nama, sub: x => esc(x.id), s: x => x.nama }, { l: 'Paket', hp: '', v: x => x.m ? esc(pkgOf(x.m.pays.at(-1).pkg).name) : x.st === 'trial' ? 'Trial' : 'Gratis', s: x => x.m ? pkgOf(x.m.pays.at(-1).pkg).name : 'zz' }, { l: 'Akses sampai', hp: 'Habis', v: x => x.sampai ? `<span class="${x.sampai > T && x.sampai <= T + 7 ? 'warn' : ''}">${lama(x.sampai)}</span>` : '-', s: x => x.sampai ?? null }, { l: 'Dibaca 30 hari', hp: 'Dibaca', num: 1, v: x => x.m ? nf(x.m.reads) : '-', s: x => x.m ? x.m.reads : null }, { l: 'Per bulan', num: 1, v: x => x.m ? rpx(nilai(x.m)) : '-', s: x => x.m ? nilai(x.m) : null }, { l: 'Akun', drop: 1, v: x => { const a = akun(x.id); return `${a.aktif ? 'Aktif' : '<span class="warn">Belum aktivasi</span>'}<small>${a.wa ? 'Di grup WA' : 'Belum di grup WA'}</small>`; }, s: x => akun(x.id).aktif ? 1 : 0 }, { l: 'Bergabung', drop: 1, v: x => thn(x.m ? x.m.start : x.gabung), s: x => x.m ? x.m.start : x.gabung }],
  detail: x => ({ title: x.st === 'trial' ? 'Akun trial' : 'Akun gratis', body: `<div><p class="big">${esc(x.nama)}</p><p>${esc(x.id)}, gabung ${thn(x.gabung)}</p></div>${facts([['Paket', x.st === 'trial' ? `Trial, habis ${lama(x.sampai)}` : 'Gratis'], ...kontakAkun(x.id)])}`, foot: B('Ubah data', 'push:form:akun:' + x.id, 'main') }),
  kosong: ['Nggak ada akun di sini', 'Akun baru muncul setelah ada yang mendaftar.'],
};
const kontakAkun = id => { const a = akun(id); return [['Email', esc(a.email)], ['No HP', esc(a.hp)], ['Aktivasi email', a.aktif ? 'Sudah' : '<span class="warn">Belum</span>'], ['Grup WA', a.wa ? 'Sudah masuk' : 'Belum']]; };
F.akun = { judul: x => `Ubah data ${esc(x.nama)}`, ambil: r => { const x = cariBaris('member', r); return x && { ...x, ...akun(r) }; }, isi: [{ k: 'email', l: 'Email', t: 'email', w: 1 }, { k: 'hp', l: 'No HP', t: 'tel' }, { k: 'aktif', l: 'Email sudah diaktivasi', t: 'switch', h: 'Nyalakan kalau orangnya nggak menerima email aktivasi' }, { k: 'wa', l: 'Sudah masuk grup WA', t: 'switch' }], simpan: (v, x) => ({ nama: 'account.update', data: { id: x.id, ...v }, pesan: `Data ${x.nama} disimpan`, jenis: 'Member', fn: () => { D.akunUbah[x.id] = v; } }) };
/* Satu halaman Subscriber: daftar akun dan jatuh tempo cuma beda pilihan status */
const pilihStatus = cur => { const l = barisAkun(); return barisPilih(pilihan('st-member', cur, L.member.tab.opsi().map(([v, t]) => [v, t, l.filter(x => L.member.tab.cocok(x, v)).length]), v => `ltab:member:${v}`, { l: 'Status akun' })); };
V['member-daftar'] = () => {
  if (isiDaftar('member') === 'tempo') lst('member').tab = 'aktif';
  const l = barisAkun(), n = v => l.filter(x => L.member.tab.cocok(x, v)).length, segera = l.filter(x => L.member.saring[0].cocok(x, '7')).length, belum = l.filter(x => x.m && x.sampai > T && !akun(x.id).aktif).length;
  return { html: top(`${nf(n('aktif'))} subscriber aktif`, `Paket berbayar yang masih jalan. ${nf(n('trial'))} orang lagi trial dan ${nf(n('gratis'))} akun gratis bisa ditawari.`, `<a class="btn" href="#kelola-email">${ic('send')}Kirim email</a>` + csvBtn(['trial', 'gratis'].includes(isiDaftar('member')) ? 'l.member' : 'member')) + pilihStatus(isiDaftar('member'))
    + figs([['Subscriber', nf(n('aktif')), `${segera} habis 7 hari ini`, 'member-tempo'], ['Trial', nf(n('trial')), 'selama 7 hari'], ['Nonaktif', nf(n('habis')), 'pernah bayar, sudah habis'], ['Belum aktivasi', nf(belum), 'subscriber yang emailnya belum aktif']]) + grid(polos(daftar('member'))) };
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
    html: top(lead ? `“${esc(lead.c.title)}” paling banyak dibaca` : 'Nggak ada konten di filter ini', best?.k ? `Yang paling banyak menghasilkan member justru ${best.c === lead.c ? 'konten yang sama' : `“${esc(best.c.title)}”`}, ${best.k} orang bayar setelah membacanya.` : 'Belum ada pembayaran pertama dari konten di periode ini.', rangeBtn() + csvBtn('konten'))
      + figs([['Tayangan', nf(tot), delta(tot, sum(rows, x => x.p), r)], ['Pembaca unik', nf(sum(rows, x => x.u)), 'tanpa tim Avenir'], ['Jadi member', nf(sum(rows, x => x.k)), 'dari konten ini'], ['Suka dan komentar', nf(sum(rows, x => x.c.likes + x.c.komentar)), `${nf(sum(rows, x => x.c.likes))} suka, ${nf(sum(rows, x => x.c.komentar))} komentar`]])
      + grid(polos(`${chips('kin.t', S.kin.t, [['semua', 'Riset dan artikel'], ['r', 'Riset'], ['a', 'Artikel']])}<div class="filters f3"><input class="in" type="search" id="k-q" placeholder="Cari judul atau penulis" aria-label="Cari judul atau penulis" value="${esc(S.kin.q)}"><select class="in" id="k-cat" aria-label="Kategori atau sektor">${opt([...new Set(D.contents.filter(c => S.kin.t === 'semua' || c.t === S.kin.t).map(c => c.cat))].sort(), S.kin.cat, 'Semua kategori')}</select><select class="in" id="k-au" aria-label="Penulis">${opt(D.authors, S.kin.author, 'Semua penulis')}</select></div>
      ${rows.length ? table([th('kin', 'title', 'Judul'), th('kin', 'day', 'Terbit', 0, 1), th('kin', 'v', 'Tayangan', 1), th('kin', 'u', 'Pembaca', 1, 1), th('kin', 'k', 'Jadi member', 1)], show.map(x => `<tr data-open="open:content:${esc(x.c.id)}">${td(`<button type="button" class="cell" data-do="open:content:${esc(x.c.id)}">${esc(x.c.title)}</button><small>${x.c.t === 'r' ? 'Riset' : 'Artikel'}, ${esc(x.c.author)}${x.c.premium ? ', premium' : ''}</small>`)}${td(tgl(x.c.day), 'class="n drop"')}${num(nf(x.v), 'Tayangan')}${`<td class="r drop">${nf(x.u)}</td>`}${num(x.k || '-', 'Jadi member')}</tr>`), 'stackable') + `<div class="more"><span>${show.length} dari ${rows.length} konten</span>${rows.length > 10 ? `<button type="button" class="link" data-do="allkin">${S.kin.all ? 'Sepuluh teratas saja' : 'Tampilkan semua'}</button>` : ''}</div>` : empty('Nggak ada konten yang cocok', 'Ganti kategori atau penulisnya.', '<button type="button" class="btn" data-do="resetkin">Hapus filter</button>')}`)),
    after() { $('k-q').oninput = e => { S.kin.q = e.target.value; lukis(true); }; $('k-cat').onchange = e => { S.kin.cat = e.target.value; render(true); }; $('k-au').onchange = e => { S.kin.author = e.target.value; render(true); }; },
  };
};

const SYARAT = q => [[q.kata >= 1000, `${nf(q.kata)} kata`, 'Minimal 1.000 kata'], [!q.title.includes(':'), 'Judul tanpa titik dua', 'Judulnya masih pakai titik dua'], [q.cover, 'Cover sudah ada', 'Cover belum diunggah'], [q.sumber, 'Sumber data dicantumkan', 'Sumber data belum ada'], [q.posisi, 'Pernyataan kepemilikan saham diisi', 'Penulis belum mengisi pernyataan kepemilikan saham']];
/* Kalender terbit di halaman Artikel Edukasi dan Katalog Riset. Tulisan jenis lain di hari yang sama cukup jumlahnya, biar jadwalnya nggak tabrakan. */
const jadwalTerbit = t => { const l = D.queue.filter(q => q.status === 'jadwal'), lain = t === 'r' ? 'artikel' : 'riset'; const bebas = Array.from({ length: 7 }, (_, k) => T + k).filter(i => !l.some(q => q.tayang === i)).length; return grid(sec('Jadwal terbit 7 hari', bebas === 7 ? 'Belum ada yang dijadwalkan. Tanggalnya dipilih waktu menyetujui tulisan.' : `${bebas} hari masih kosong.`, `<div class="scroll"><div class="jadwal">${Array.from({ length: 7 }, (_, k) => { const i = T + k, own = l.filter(q => q.t === t && q.tayang === i), n = l.filter(q => q.t !== t && q.tayang === i).length; return `<div class="${own.length || n ? '' : 'kosong'}"><p>${k ? HARI[at(i).getUTCDay()] : 'Hari ini'}, ${at(i).getUTCDate()}</p>${own.map(q => `<button type="button" data-do="open:art:${esc(q.id)}">${esc(q.title)}</button>`).join('') || (n ? '' : '<span>Kosong</span>')}${n ? `<span>${n} ${lain}</span>` : ''}</div>`; }).join('')}</div></div>`)); };

const hasil = c => { const g = (c.kini - c.awal) / c.awal, ret = c.rek === 'SELL' ? -g : g, hit = c.rek === 'BUY' ? c.kini >= c.target : c.rek === 'SELL' ? c.kini <= c.target : Math.abs(g) <= .1; return { ret, hit, vs: ret - (c.rek === 'SELL' ? -1 : 1) * c.ihsg / 100, salah: c.rek === 'HOLD' ? Math.abs(g) > .1 : ret < 0 }; };
V['konten-rapor'] = () => {
  const list = D.calls.filter(c => S.rek === 'semua' || c.rek === S.rek).map(c => ({ c, h: hasil(c) })).sort((a, b) => b.h.ret - a.h.ret), hit = list.filter(x => x.h.hit).length, bad = list.filter(x => x.h.salah), avg = sum(list, x => x.h.vs) / list.length;
  return {
    html: top(`${hit} dari ${list.length} rekomendasi sudah tepat sasaran`, bad.length ? `${esc(bad.map(x => x.c.kode).join(' dan '))} bergerak berlawanan arah. Layak ditinjau ulang atau dibuatkan riset lanjutan.` : 'Nggak ada yang bergerak berlawanan arah.', csvBtn('rapor'))
      + figs([['Tepat sasaran', pc(hit / list.length, 0), `${hit} dari ${list.length}`], ['Rata-rata lawan IHSG', sg(avg, pc), 'sejak riset terbit'], ['Berlawanan arah', nf(bad.length), 'perlu ditinjau']], 'three')
      + grid(polos(`${chips('rek', S.rek, ['semua', 'BUY', 'HOLD', 'SELL'].map(x => [x, x === 'semua' ? 'Semua' : x, x === 'semua' ? D.calls.length : D.calls.filter(c => c.rek === x).length]))}
        <div class="atur-g">${seg('rapor', S.rapor, [['saham', 'Per saham'], ['hasil', 'Per hasil']], 'Cara lihat')}</div>
        ${S.rapor === 'hasil' ? raporTitik(list.map(x => x.c)) : `<div>${list.map(({ c, h }) => `<button type="button" class="call" data-do="open:call:${esc(c.id)}"><span><b>${esc(c.kode)}</b><small>${esc(c.rek)}</small></span>${posisi({ c, h })}<span class="end n"><span class="${h.salah ? 'down' : h.ret > 0 ? 'up' : ''}">${sg(h.ret, pc)}</span><small>${h.hit ? 'Tepat' : h.salah ? 'Berlawanan' : 'Berjalan'}</small></span></button>`).join('')}</div>
        <div class="legend"><span><i class="bul" style="--c:var(--mute)"></i>Harga saat terbit</span><span><i class="bul" style="--c:var(--up)"></i>Harga sekarang</span><span><i class="teg" style="--c:var(--ink)"></i>Target</span></div>`}`)),
  };
};

V['konten-cakupan'] = () => {
  const list = [...D.sectors].sort((a, b) => b.isi / b.total - a.isi / a.total), low = list.at(-1), isi = sum(list, s => s.isi), tot = sum(list, s => s.total), want = D.sectors.flatMap(s => s.cari.map(x => ({ ...x, s }))).sort((a, b) => b.n - a.n).filter((x, i, l) => l.findIndex(y => y.kode === x.kode) === i).slice(0, 6);
  return {
    html: top(`${esc(low.name)} paling jarang dibahas`, `Baru ${low.isi} dari ${low.total} emiten. Secara keseluruhan ${isi} dari ${tot} emiten sudah punya riset atau artikel.`, csvBtn('cakupan'))
      + grid(sec('Cakupan per sektor', S.cakup === 'peta' ? 'Luas kotak = jumlah emiten. Hijau di atas rata-rata, merah di bawah.' : 'Porsi emiten yang sudah dibahas. Tekan buat lihat celahnya.', `<div class="atur-g">${seg('cakup', S.cakup, [['daftar', 'Daftar'], ['peta', 'Peta']], 'Cara lihat')}</div>${S.cakup === 'peta' ? `<div class="plot" id="p-peta" data-gr="peta" data-h="340" style="min-height:340px"></div>` : barSektor(list)}`, '', 'w7'),
        sec('Dicari pembaca, belum ada risetnya', 'Bahan tulisan berikutnya, dari pencarian 30 hari terakhir.', `<div class="bars wide">${want.map(w => bar(w.kode, nf(w.n) + ' cari', w.n / want[0].n, { do: 'open:sector:' + w.s.id })).join('')}</div>`, '', 'w5')),
  };
};

V['konten-penulis'] = () => {
  const r = rng(), p = pool(), au = D.authors.map(n => { const own = D.contents.filter(c => c.author === n); return { n, v: sum(own, c => D.views(c, r.a, r.b)), k: own.filter(c => c.day >= r.a && c.day <= r.b).length }; }).sort((a, b) => b.v - a.v), tot = sum(au, a => a.v);
  const lk = sum(D.contents, c => c.likes), km = sum(D.contents, c => c.komentar);
  return {
    html: top(tot ? `${esc(au[0].n)} menyumbang ${pc(au[0].v / tot, 0)} tayangan` : 'Belum ada tayangan di periode ini', `Dari ${nf(tot)} tayangan riset dan artikel, ${r.label}.`, rangeBtn() + csvBtn('penulis'))
      + grid(sec('Porsi tayangan per penulis', r.label, `<div class="bars wide">${au.map(a => bar(a.n, pc(a.v / (tot || 1)), a.v / (tot || 1), { full: 1, do: 'author:' + a.n })).join('')}</div>`, '', 'w5'),
        sec(`Honor mitra ${bulanIni}`, D.poolOk ? '<span class="up">Sudah disetujui, siap ditransfer.</span>' : p.set ? `Budget ${rp(p.total)}, dibagi menurut tayangan.` : 'Rumus contoh: 10% dari kas masuk bulan ini, dibagi menurut tayangan.', table([['Mitra'], ['Tulisan layak', 1], ['Tayangan', 1, 'data-drop'], ['Porsi', 1], ['Honor', 1]], p.rows.map(x => `<tr>${td(`<b>${esc(x.name)}</b>${ketHonor(x) ? `<small>${ketHonor(x)}</small>` : ''}`)}${num(x.q, 'Layak')}${`<td class="r drop">${nf(x.v)}</td>`}${num(pc(x.share), 'Porsi')}${num(x.tahan ? '-' : rpx(x.pay), 'Honor')}</tr>`), 'stackable') + `<p class="bantu">${ATURAN_HONOR}</p>`, D.poolOk ? '' : '<button type="button" class="btn main" data-do="open:pool:x">Periksa dan setujui</button>', 'w7'))
      + figs([['Total honor', rp(p.total), 'bulan ini'], ['Tulisan layak', `${p.q} dari ${p.target}`, 'target bulanan'], ['Tayangan mitra', nf(p.v), sejakBulan], ['Skor interaksi', nf(lk + km), `${nf(lk)} suka, ${nf(km)} komentar`]])
      + grid(sec('Budget pool per bulan', 'Total yang dibagi ke mitra. Bulan yang belum diatur memakai rumus di atas.', daftar('budget'), B(ic('plus') + 'Atur budget', 'open:form:budget'))),
  };
};

const saringGrafik = (k, cur, l, aria) => wide() ? seg(k, cur, l, aria) : chips(k, cur, l, { l: aria, daftar: true });
/* Satu halaman Trafik, tiga sumber angka */
const pilihTrafik = (cur, samping) => barisPilih(pilihan('trafik', cur, [['trafik', 'Situs'], ['ga4', 'Google Analytics'], ['gsc', 'Search Console']], v => '#pembaca-' + v, { l: 'Sumber angka' }), samping);
V['pembaca-trafik'] = () => {
  const r = rng(), M = { web: 'Website', r: 'Riset', a: 'Artikel' }, k = S.met, cum = S.mode === 'akumulasi', acc = v => { let s = 0; return cum ? v.map(x => s += x) : v; }, now = jml(k, r.a, r.b), prev = jml(k, r.pa, r.pb);
  const raw = D.series[k].slice(r.a, r.b + 1), hi = raw.indexOf(Math.max(...raw)), vals = acc(raw), pv = r.cmp ? acc(D.series[k].slice(r.pa, r.pb + 1)) : null;
  const total = jml('web', 0, T), W = jml('web', r.a, r.b), J = jam(r, 190, 236);
  const share = [['/', .19], ['/news', .16], ['/langganan', .11], ['/katalog', .075], ['/login', .06], ['/artikel', .055], ['/desk-brief/watchlist', .04], ['/avenir-terminal', .032]];
  const x = dv(now, prev);
  const o = { id: 'web', h: 210, d: 280, jenis: 'garis', seri: [{ l: 'Tayangan', v: vals }], lawan: pv, lawanAwal: r.cmp ? prev : null, nol: true, fx: nf, v: nf(now), sub: `${r.cmp ? `<span class="${x.cls}">${x.txt}</span> ` : ''}tayangan ${M[k].toLowerCase()}, ${r.label}`, head: i => cum ? `terkumpul sampai ${tgl(r.a + i)}` : tglx(r.a + i), lab: i => tgl(r.a + i), pick: bukaHari(r, k + (cum ? 'kum' : '')), aria: `Tayangan ${M[k]}`,
    tabel: () => table([['Tanggal'], ['Tayangan', 1], ...(pv ? [['Sebelumnya', 1]] : [])], vals.map((v, i) => `<tr>${td(tglx(r.a + i))}${num(nf(v))}${pv ? num(nf(pv[i])) : ''}</tr>`)) };
  return {
    html: top(r.cmp ? `Tayangan ${M[k].toLowerCase()} ${x.d >= 0 ? 'naik' : 'turun'} ${pc(Math.abs(x.d), 0)}` : `${nf(now)} tayangan ${M[k].toLowerCase()}`, `Puncaknya ${tglx(r.a + hi)} dengan ${nf(raw[hi])} tayangan. Tekan satu hari di grafik buat lihat penyebabnya.`, rangeBtn() + csvBtn('trafik')) + pilihTrafik('trafik')
      + grid(polos(`<div class="alat atur">${saringGrafik('met', k, Object.entries(M), 'Yang dihitung')}${saringGrafik('mode', S.mode, [['harian', 'Harian'], ['akumulasi', 'Akumulasi']], 'Cara hitung')}${tblBtn('web')}</div>
        ${grafik(o)}<div class="kaki-g">${S.tbl.has('web') ? '' : togelLawan(o)}</div>`, 'w12'))
      + figs([['Tayangan hari ini', nf(D.series.web[T]), 'website, sampai sekarang'], ['Tayangan bulan ini', nf(jml('web', awalBulan, T)), sejakBulan], ['Pengunjung unik', nf(jml('unik', r.a, r.b)), delta(jml('unik', r.a, r.b), jml('unik', r.pa, r.pb), r)], ['Total setahun', nf(total), `${nf(jml('unik', 0, T))} pengunjung unik`]])
      + grid(sec('Jam ramai', `Paling ramai ${J.puncak} WIB. Cocok buat jadwal terbit.`, J.html, tblBtn('jam'), 'w7'),
        sec('Halaman paling sering dikunjungi', r.label, `<div class="bars wide">${share.map(([u, s]) => bar(u, nf(W * s), s / share[0][1])).join('')}</div>`, '', 'w5')),
  };
};

V['pembaca-ga4'] = () => {
  const r = rng(), s = jml('sesi', r.a, r.b), s0 = jml('sesi', r.pa, r.pb), kan = [['Direct', .41], ['Pencarian organik', .33], ['Sosial', .15], ['Referral', .07], ['Lainnya', .04]].map(([n, w]) => [n, Math.round(s * w)]);
  kan[0][1] += s - sum(kan, x => x[1]);
  const cek = sum(kan, x => x[1]), pg = [['/news', .22, 3.1], ['/', .19, 1.6], ['/langganan', .11, 1.9], ['/avenir-terminal', .09, 3.4], ['/artikel', .08, 2.7], ['/katalog', .07, 2.4]];
  return {
    html: top(`${pc(kan[1][1] / s, 0)} sesi datang dari pencarian Google`, `Data Google Analytics 4, ${r.label}. Angkanya wajar beda dari log situs karena cara hitungnya lain.`, rangeBtn() + '<button type="button" class="btn" data-do="sync:ga" aria-label="Sinkronkan">' + ic('sync') + '<span>Sinkronkan</span></button>') + pilihTrafik('ga4')
      + figs([['Sesi', nf(s), delta(s, s0, r)], ['Tayangan halaman', nf(s * 2.7), '2,7 per sesi'], ['Pengguna aktif', nf(s * .71), delta(s, s0, r)], ['Online 30 menit ini', '11', 'realtime']])
      + grid(sec('Sesi per kanal', cek === s ? 'Jumlah semua kanal cocok dengan total sesi.' : `<span class="warn">Jumlah kanal ${nf(cek)}, beda dari total ${nf(s)}. Jangan dipakai buat proposal dulu.</span>`, `<div class="bars wide">${kan.map(([n, v]) => bar(n, nf(v), v / s, { full: 1, extra: pc(v / s, 0) })).join('')}</div>`, '', 'w5'),
        sec('Halaman teratas', '', table([['Halaman'], ['Sesi', 1], ['Tayangan', 1]], pg.map(([u, w, m]) => `<tr>${td(`<b>${u}</b>`)}${num(nf(s * w))}${num(nf(s * w * m))}</tr>`)), '', 'w7')),
  };
};

V['pembaca-gsc'] = () => {
  const r = rng(), f = S.gsc === 'berita' ? .64 : 1, k = jml('klik', r.a, r.b) * f, t = jml('tayang', r.a, r.b) * (f < 1 ? .71 : 1), k0 = jml('klik', r.pa, r.pb) * f, t0 = jml('tayang', r.pa, r.pb) * (f < 1 ? .71 : 1);
  const q = (S.gsc === 'berita' ? [['/news/aturan-free-float-baru', .09, .021, 4.1], ['/news/suku-bunga-ditahan', .07, .034, 5.2], ['/news/jadwal-rights-issue-januari', .05, .018, 6.6], ['/news/harga-batu-bara-acuan', .04, .009, 8.9], ['/news/dividen-interim-desember', .035, .041, 3.8]] : [['/', .14, .062, 2.1], ['/news/aturan-free-float-baru', .058, .021, 4.1], ['/katalog', .05, .038, 5.7], ['/news/suku-bunga-ditahan', .045, .034, 5.2], ['/artikel/cara-membaca-laba', .04, .011, 9.4]]).map(([u, w, c, p]) => ({ u, k: Math.max(1, Math.round(k * w)), t: Math.round(k * w / c), c, p })), low = [...q].sort((a, b) => a.c - b.c)[0];
  return {
    html: top(r.cmp && k0 ? `Klik dari Google ${k >= k0 ? 'naik' : 'turun'} ${pc(Math.abs(k - k0) / k0, 0)}` : `${nf(k)} klik dari Google`, `${low.u} sering muncul tapi jarang diklik, CTR ${pc(low.c)}. Judul dan deskripsinya layak dicoba ulang.`, rangeBtn() + '<button type="button" class="btn" data-do="sync:gsc" aria-label="Sinkronkan">' + ic('sync') + '<span>Sinkronkan</span></button>')
      + pilihTrafik('gsc', saringGrafik('gsc', S.gsc, [['semua', 'Semua halaman'], ['berita', 'Berita saja']], 'Halaman yang dihitung'))
      + figs([['Klik', nf(k), delta(k, k0, r)], ['Tayangan di Google', nf(t), delta(t, t0, r)], ['CTR', pc(k / t, 2), deltaP(k / t, k0 / t0, r)], ['Posisi rata-rata', nf(f < 1 ? 7.4 : 8.6, 1), 'makin kecil makin atas']])
      + grid(sec('Halaman teratas di Google', `Data terakhir ${tgl(T - 2)}, Google telat 2 hari.`, table([['Halaman'], ['Klik', 1], ['Tayangan', 1], ['CTR', 1], ['Posisi', 1]], q.map(x => `<tr>${td(`<b style="overflow-wrap:anywhere">${x.u}</b>`)}${num(nf(x.k), 'Klik')}${num(nf(x.t), 'Tayangan')}${num(pc(x.c), 'CTR')}${num(nf(x.p, 1), 'Posisi')}</tr>`), 'stackable'))),
  };
};

const barisIklan = () => { const r = rng(), W = jml('web', r.a, r.b); return D.ads.map(a => { const t = Math.round(W * a.r), v = Math.round(t * a.v); return { id: a.id, a, t, v, k: a.aktif ? Math.round(v * a.k) : 0 }; }); };
L.iklan = {
  satuan: 'kampanye', hint: 'Cari kampanye atau posisi', data: barisIklan, cari: x => `${x.a.nama} ${x.a.slot}`, buka: x => 'open:ad:' + x.id, saring: [{ k: 'st', l: 'Semua status', o: () => ['Aktif', 'Terjadwal', 'Selesai', 'Mati'], cocok: (x, v) => statusIklan(x.a) === v }],
  kolom: [{ l: 'Kampanye', v: x => x.a.nama, sub: x => esc(x.a.slot), s: x => x.a.nama }, { l: 'Status', hp: '', v: x => tag(statusIklan(x.a), statusIklan(x.a) === 'Aktif' ? 'up' : ''), s: x => statusIklan(x.a) }, { l: 'Tampil', num: 1, v: x => nf(x.t), s: x => x.t }, { l: 'Terlihat', num: 1, v: x => nf(x.v), s: x => x.v }, { l: 'Klik', num: 1, v: x => nf(x.k), s: x => x.k }, { l: 'CTR', num: 1, v: x => x.t ? pc(x.k / x.t, 2) : '-', s: x => x.t ? x.k / x.t : null }],
  kosong: ['Belum ada kampanye', 'Tambah iklan pertama buat halaman berita.'],
};
V['pembaca-iklan'] = () => {
  const r = rng(), l = barisIklan(), t = sum(l, x => x.t), v = sum(l, x => x.v), k = sum(l, x => x.k), best = [...l].filter(x => x.t).sort((x, y) => y.k / y.t - x.k / x.t)[0];
  return {
    html: top(!best ? 'Belum ada iklan yang tampil' : `Iklan “${esc(best.a.nama)}” paling sering diklik`, `${best ? `CTR ${pc(best.k / best.t, 2)}, ` : ''}${r.label}. Terlihat berarti minimal separuh iklan tampil selama satu detik.`, rangeBtn() + csvBtn('iklan') + B(ic('plus') + 'Tambah kampanye', 'open:ad:baru', 'main'))
      + figs([['Iklan tampil', nf(t), r.label], ['Benar-benar terlihat', nf(v), pc(v / t) + ' dari yang tampil'], ['Klik', nf(k), `${pc(k / v)} dari yang terlihat`], ['CTR', pc(k / t, 2), 'dari yang tampil']])
      + grid(polos(daftar('iklan'))),
  };
};

V['sistem-data'] = () => {
  const bad = D.sources.filter(s => s.runs.at(-1) === 2);
  return {
    html: top(bad.length ? `${esc(bad.map(s => s.name).join(' dan '))} belum diperbarui` : 'Semua sumber data normal', bad.length ? 'Halaman yang pakai data ini menampilkan angka lama sampai sinkron berhasil lagi.' : 'Semua sinkron terakhir berhasil.')
      + grid(polos(`<ul class="queue two">${[...D.sources].sort((a, b) => b.runs.at(-1) - a.runs.at(-1)).map(s => { const st = s.runs.at(-1); return `<li>${row({ do: 'open:src:' + s.id, icon: st === 2 ? 'warn' : 'pulse', hot: st === 2 ? 'bad' : '', title: s.name, sub: `${st === 2 ? '<span class="down">Gagal.</span> Terakhir berhasil' : 'Berhasil'} ${esc(s.last)}`, end: `<span class="runs" role="img" aria-label="${s.runs.filter(x => x === 2).length} gagal dari 14 sinkron terakhir">${s.runs.map(x => `<i class="k${x}"></i>`).join('')}</span>` })}</li>`; }).join('')}</ul><div class="legend"><span><i style="--c:var(--up)"></i>Berhasil</span><span><i style="--c:var(--warn)"></i>Sebagian</span><span><i style="--c:var(--down)"></i>Gagal</span><span>14 sinkron terakhir</span></div>`)),
  };
};
L.log = {
  satuan: 'tindakan', hint: 'Cari tindakan atau orangnya', data: () => D.log.map((l, i) => ({ id: 'g' + (D.log.length - i), l })), cari: x => `${x.l.apa} ${x.l.siapa}`,
  tab: { l: 'Jenis', opsi: () => [['semua', 'Semua'], ...[...new Set(D.log.map(l => l.jenis))].map(j => [j, j])], ...cbg(x => x.l.jenis) },
  kolom: [{ l: 'Tindakan', v: x => x.l.apa, sub: x => `${esc(x.l.siapa)}${x.l.batal ? ', sudah dibatalkan' : ''}` }, { l: 'Jenis', hp: '', v: x => esc(x.l.jenis), s: x => x.l.jenis }, { l: 'Waktu', v: x => esc(x.l.jam) }, { l: '', num: 1, v: x => x.l.no && !x.l.batal ? `<button type="button" class="btn kecil" data-do="batal:${x.l.no}">Batalkan</button>` : '' }],
  detail: ({ l }) => ({ title: 'Tindakan', body: `<p class="jdl">${esc(l.apa)}</p>${facts([['Oleh', esc(l.siapa)], ['Waktu', esc(l.jam)], ['Jenis', esc(l.jenis)], ['Status', l.batal ? 'Sudah dibatalkan' : l.no ? 'Masih bisa dibatalkan' : 'Tersimpan']])}`, foot: l.no && !l.batal ? B('Batalkan tindakan ini', 'batal:' + l.no, 'bad') : B('Tutup', 'close') }),
  kosong: ['Belum ada catatan', 'Tiap perubahan tercatat di sini.'],
};
V['sistem-log'] = () => ({ html: top('Siapa mengubah apa', 'Tiap tindakan dan pembatalannya tercatat. Tindakan dari sesi ini masih bisa dibatalkan dari sini.', csvBtn('log')) + grid(polos(daftar('log'))) });

/* Paket dan budget pool, dibuka dari halaman yang sudah ada */
F.paket = {
  judul: x => `Ubah ${esc(x.name)}`, ambil: r => pkgOf(r), pesan: 'Harga baru berlaku buat pembayaran berikutnya. Yang sudah dibayar nggak berubah.',
  isi: x => [{ k: 'name', l: 'Nama paket', w: 1 }, { k: 'price', l: 'Harga normal (Rp)', t: 'uang', s: 1, w: 1, min: 1000 }, { k: 'days', l: 'Durasi (hari)', t: 'angka', s: 1, w: 1, min: 1, maks: 3650 }, { k: 'off', l: 'Diskon promo (%)', t: 'angka', s: 1, maks: 90, h: '0 berarti tanpa promo' }, { k: 'promo', l: 'Promo sampai', t: 'date', s: 1, h: 'Kosongkan kalau tanpa batas' }, { k: 'tampil', l: 'Tampilkan di halaman langganan', t: 'switch', d: x.tampil !== false }],
  cek: v => !Number.isInteger(v.days) ? ['days', 'Durasi harus bilangan bulat'] : null,
  simpan: (v, x) => ({ nama: 'package.update', data: { id: x.id, ...v, promo: v.promo == null ? null : iso(v.promo) }, pesan: `Paket ${v.name} disimpan`, jenis: 'Paket', fn: () => { const p = pkgOf(x.id); if (p) Object.assign(p, v, { off: v.off || 0 }); } }),
};
const namaPeriode = b => `${BLNP[b.bl - 1]} ${b.th}`;
L.budget = {
  satuan: 'bulan', hint: 'Cari bulan atau catatan', data: () => [...D.budget].sort((a, b) => b.th - a.th || b.bl - a.bl), cari: x => `${namaPeriode(x)} ${x.catatan}`, buka: x => 'open:form:budget:' + x.id,
  kolom: [{ l: 'Periode', v: namaPeriode, s: x => x.th * 12 + x.bl }, { l: 'Total budget', num: 1, v: x => rpx(x.total), s: x => x.total }, { l: 'Catatan', hp: '', v: x => esc(x.catatan || '-') }, { l: 'Diperbarui', v: x => thn(x.ubah), s: x => x.ubah }], kosong: ['Belum ada budget', 'Atur budget bulan pertama.'],
};
F.budget = {
  judul: x => x ? `Budget ${namaPeriode(x)}` : 'Atur budget pool', ambil: r => D.budget.find(x => x.id === r), isi: [{ k: 'bl', l: 'Bulan', t: 'select', s: 1, d: at(T).getUTCMonth() + 1, o: BLNP.map((b, i) => [i + 1, b]) }, { k: 'th', l: 'Tahun', s: 1, w: 1, d: at(T).getUTCFullYear(), pola: [/^20\d\d$/, 'Tahunnya empat angka, misalnya 2026'] }, { k: 'total', l: 'Total budget (Rp)', t: 'uang', w: 1, min: 1 }, { k: 'catatan', l: 'Catatan', t: 'area', r: 3 }],
  cek: (v, x) => D.budget.some(b => b.id !== x?.id && b.th === +v.th && b.bl === +v.bl) ? ['bl', 'Bulan ini sudah ada budgetnya, ubah yang itu saja'] : null,
  simpan: (v, x) => { const id = x?.id || idBaru('H'), o = { bl: +v.bl, th: +v.th, total: v.total, catatan: v.catatan, ubah: T }; return { nama: 'pool.budget', data: { id: x?.id, ...o, ubah: undefined }, pesan: `Budget ${namaPeriode(o)} disimpan`, jenis: 'Pembayaran', fn: () => { const b = D.budget.find(z => z.id === id); if (b) Object.assign(b, o); else D.budget.push({ id, ...o }); } }; },
};
