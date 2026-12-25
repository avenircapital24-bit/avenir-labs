/* ---------- Potongan bisnis yang dipakai di beberapa halaman ---------- */
const KAT = { bayar: ['Transfer', 'cash'], member: ['Member', 'users'], konten: ['Konten', 'pen'], sistem: ['Sistem', 'pulse'] };
const turun = (d, pp) => d == null ? '' : pp ? `<span class="dl ${Math.abs(d) < 5e-5 ? '' : d > 0 ? 'up' : 'down'}">${poin(d)}</span>` : `<span class="dl ${Math.abs(d) < .0005 ? '' : d > 0 ? 'up' : 'down'}">${sg(d, pc)}</span>`;
const pilih = t => S.kind && S.kind !== 'semua' ? t.filter(x => x.kind === S.kind) : t;
const kunci = t => { const c = S.stack[0]; return c && c.k + ':' + c.id === t.id ? 'aria-current="true"' : ''; };
const antre = l => l.length ? `<ul class="queue">${l.map(t => `<li>${row({ ...t, do: 'task:' + t.id, sub: `${t.end ? `<span class="nom">${t.end}. </span>` : ''}${t.sub}` }, kunci(t))}<button type="button" class="btn kecil" data-do="${esc(t.go || 'task:' + t.id)}" aria-label="${t.a}: ${esc(t.title)}">${t.a}</button></li>`).join('')}</ul>` : empty('Bagian ini kosong', 'Hal baru muncul di sini begitu ada yang perlu diputuskan.');

/* Kalender lima minggu. Makin tua warnanya, makin banyak member yang habis di hari itu. */
function kalender() {
  const mulai = T - (at(T).getUTCDay() + 6) % 7, hari = Array.from({ length: 35 }, (_, i) => { const d = mulai + i, l = d > T ? D.members.filter(m => m.until === d) : []; return { d, l, v: sum(l, hargaTempo) }; });
  return `<div class="cal"><div class="w h" aria-hidden="true">${['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(x => `<span>${x}</span>`).join('')}</div>${[0, 1, 2, 3, 4].map(w => `<div class="w">${hari.slice(w * 7, w * 7 + 7).map(({ d, l, v }) => `<button type="button" class="l${Math.min(4, l.length)} ${d < T ? 'lalu' : d === T ? 'kini' : ''}" data-do="dueday:${d}" aria-pressed="${S.dueDay === d}" ${d <= T ? 'disabled' : ''} aria-label="${tglx(d)}, ${l.length} member" data-tip="${tglx(d)}|${l.length ? l.length + ' member' : 'Nggak ada'}|${l.length ? rp(v) + ' kalau semua perpanjang' : ''}"><small>${at(d).getUTCDate()}</small><b>${l.length || ''}</b></button>`).join('')}</div>`).join('')}</div>
    <div class="ramp"><span>Member habis</span>${[0, 1, 2, 3, 4].map(n => `<i class="l${n}">${n === 4 ? '4+' : n}</i>`).join('')}</div>`;
}
/* Rapor: posisi harga antara terbit dan target */
const kerja = c => ({ c, h: hasil(c) });
const posisi = ({ c, h }) => { const lo = Math.min(c.awal, c.kini, c.target), hi = Math.max(c.awal, c.kini, c.target), p = v => (v - lo) / (hi - lo) * 100; return `<span class="price ${h.salah ? 'down' : ''}" data-tip="${esc(c.kode)}|${nf(c.kini)} sekarang|Awal ${nf(c.awal)}, target ${nf(c.target)}"><i style="left:${Math.min(p(c.awal), p(c.kini))}%;width:${Math.abs(p(c.kini) - p(c.awal))}%"></i><s style="left:${p(c.awal)}%"></s><s class="aim" style="left:${p(c.target)}%"></s><s class="now" style="left:${p(c.kini)}%"></s></span>`; };
const raporTitik = (daftar_ = D.calls) => `<div class="titik">${[['hit', 'Tepat sasaran', h => h.hit], ['go', 'Masih berjalan', h => !h.hit && !h.salah], ['no', 'Berlawanan arah', h => h.salah]].map(([k, l, f]) => { const x = daftar_.map(kerja).filter(z => f(z.h)); return `<div><p>${l}<b>${x.length}</b></p><span>${x.map(({ c, h }) => `<button type="button" class="${k}" data-do="open:call:${esc(c.id)}" data-tip="${esc(c.kode)}, ${esc(c.rek)}|${sg(h.ret, pc)}|sejak terbit ${lama(c.day)}">${esc(c.kode)}</button>`).join('') || '<small>Nggak ada</small>'}</span></div>`; }).join('')}</div>`;
/* MRR yang masuk dan berhenti per paket, seperti bid dan offer */
const singkat = id => pkgOf(id).name;
const gerakan = r => { const g = bridge(r.a, r.b).g; return [...g.baru.map(x => ({ ...x, t: 'Baru', i: x.m.pays[0].day })), ...g.kembali.map(x => ({ ...x, t: 'Kembali', i: payAt(x.m, r.b).day })), ...g.berhenti.map(x => ({ ...x, t: 'Berhenti', i: x.m.pays.filter(p => p.until <= r.b).at(-1).until }))].sort((a, b) => b.i - a.i); };
/* Kenapa MRR berubah. Satu isi, dua cara lihat: per sebab atau per paket. Tiap baris membuka daftar membernya. */
function ubahMrr(r) {
  const br = bridge(r.a, r.b), d = br.akhir - br.awal, atas = `<p class="angka"><strong class="${Math.abs(d) < .5 ? '' : d > 0 ? 'up' : 'down'}">${sg(Math.round(d), rpx)}</strong><span>Dari ${rpx(br.awal)} jadi ${rpx(br.akhir)}, ${r.label}</span></p>`;
  const pilih_ = `<div class="atur-g">${seg('ubah', S.ubah, [['jenis', 'Per sebab'], ['paket', 'Per paket']], 'Cara lihat')}</div>`;
  if (S.ubah !== 'paket') return pilih_ + atas + duaArah([['baru', 'Member baru'], ['kembali', 'Kembali berlangganan'], ['ganti', 'Harga atau paket berubah'], ['berhenti', 'Berhenti']].map(([k, n]) => { const v = br.net(k); return { n, ket: `${br.g[k].length} member`, plus: Math.max(0, v), minus: Math.max(0, -v), nilai: Math.round(v) ? sg(Math.round(v), rpx) : 'Rp0', do: 'open:bridge:' + k }; }));
  const l = gerakan(r), isi = (f, id) => Math.abs(sum(l.filter(x => f(x) && paketGerak(x, r) === id), x => x.d)), rows = D.packages.map(p => ({ p, a: isi(x => x.d > 0, p.id), b: isi(x => x.d < 0, p.id) })), ta = sum(rows, x => x.a), tb = sum(rows, x => x.b), tg = Math.round(br.net('ganti'));
  return pilih_ + atas + duaArah(rows.map(({ p, a, b }) => ({ n: singkat(p.id), ket: `Masuk ${rp(a)}, berhenti ${rp(b)}`, plus: a, minus: b, nilai: Math.round(a - b) ? sg(Math.round(a - b), rpx) : 'Rp0', do: 'open:bridge:paket.' + p.id })))
    + `<div class="imb"><button type="button" data-do="open:bridge:masuk"><span><i style="--c:var(--up)"></i>Masuk</span><b>${sg(Math.round(ta), rpx)}</b></button><button type="button" data-do="open:bridge:berhenti"><span><i style="--c:var(--down)"></i>Berhenti</span><b>${rpx(-tb)}</b></button>${tg ? `<button type="button" data-do="open:bridge:ganti"><span>Harga atau paket berubah</span><b>${sg(tg, rpx)}</b></button>` : ''}<p>Perubahan MRR<b>${sg(Math.round(ta) - Math.round(tb) + tg, rpx)}</b></p></div>`;
}
/* Paket yang dihitung: yang baru dibayar kalau masuk, yang terakhir dipakai kalau berhenti */
const paketGerak = (x, r) => (x.d > 0 ? payAt(x.m, r.b) : payAt(x.m, r.a - 1)).pkg;
/* MRR tiap akhir bulan, total atau dibagi per paket */
function mrrBulan(h, d) {
  const per = S.mrr === 'paket', tot = akhirBulan.map(mrr), pk = akhirBulan.map(perJenis), n = tot.length;
  return `<div class="atur-g">${seg('mrr', S.mrr, [['total', 'Total'], ['paket', 'Per paket']], 'Cara lihat')}</div>` + grafik({ id: 'mrr', h, d, jenis: 'batang', seri: per ? KELOMPOK().map((k, i) => ({ l: k, v: pk.map(x => x[k]), c: ['p1', 'p2', 's3'][i] })) : [{ l: 'MRR', v: tot }], target: D.target || null, sorot: n - 1, f: rp, fx: rpx,
    v: rpx(tot[n - 1]), sub: `${tgl(T)}${D.target ? `, ${pc(tot[n - 1] / D.target, 0)} dari target` : ''}`, head: i => akhirBulan[i] === T ? `${tgl(T)} ${at(T).getUTCFullYear()}` : 'Akhir ' + namaBulan(akhirBulan[i]), ket: i => D.target ? `${pc(tot[i] / D.target, 0)} dari target` : `${nf(aktif(akhirBulan[i]).length)} member aktif`, lab: i => blnPendek(akhirBulan[i]), pick: i => openD('bulan', String(i)), aria: 'MRR tiap akhir bulan',
    tabel: () => table([['Bulan'], ...KELOMPOK().map(k => [k, 1]), ['MRR', 1]], tot.map((v, i) => `<tr>${td(namaBulan(akhirBulan[i]))}${KELOMPOK().map(k => num(rpx(pk[i][k]))).join('')}${num(rpx(v))}</tr>`)) });
}
/* Jatuh tempo: kalender atau grafik nilai per hari, isinya sama. Tekan satu tanggal menyaring daftarnya. */
function jatuhTempo(h, d) {
  const hari = Array.from({ length: 30 }, (_, k) => { const i = T + 1 + k, ms = D.members.filter(m => m.until === i); return { i, ms, v: sum(ms, hargaTempo) }; }), tot = sum(hari, x => x.v), n = sum(hari, x => x.ms.length), p = S.dueDay && D.members.filter(m => m.until === S.dueDay);
  const v = rpx(p ? sum(p, hargaTempo) : tot), sub = p ? `${tglx(S.dueDay)}, ${p.length} member` : `${n} member dalam 30 hari ke depan`, atur = `<div class="atur-g">${seg('tempo', S.tempo, [['kal', 'Kalender'], ['hari', 'Grafik'], ['tabel', 'Tabel']], 'Cara lihat')}</div>`;
  const atas = `${atur}<p class="angka"><strong>${v}</strong><span>${sub}</span></p>`;
  if (S.tempo === 'tabel') return `${atas}<div class="scroll tabel-g">${table([['Tanggal'], ['Member', 1], ['Nilai', 1]], hari.filter(x => x.ms.length).map(x => `<tr data-open="dueday:${x.i}">${td(`<button type="button" class="cell" data-do="dueday:${x.i}">${tglx(x.i)}</button>`)}${num(x.ms.length)}${num(rpx(x.v))}</tr>`))}</div>`;
  if (S.tempo !== 'hari') return atas + kalender();
  const s = hari.findIndex(x => x.i === S.dueDay);
  return atur + grafik({ id: 'due', h, d, jenis: 'batang', seri: [{ l: 'Nilai', v: hari.map(x => x.v) }], sorot: s < 0 ? null : s, fx: rpx, v, sub, head: i => tglx(hari[i].i), ket: i => hari[i].ms.length ? `${hari[i].ms.length} member` : 'nggak ada yang habis', lab: i => tgl(hari[i].i), pick: i => ACT.dueday(hari[i].i), aria: 'Nilai langganan yang jatuh tempo per hari' });
}
/* Tayangan atau akun per hari, dipakai Trafik dan Konversi. Tekan satu hari membuka rinciannya. */
const bukaHari = (r, apa) => i => openD('day', `${r.a + i}:${apa}`);
const pita = (r, n) => { const l = gerakan(r).slice(0, n); return l.length ? `<ul class="pita">${l.map(x => `<li><button type="button" data-do="open:member:${esc(x.m.id)}"><span>${tgl(x.i)}</span><b>${esc(x.m.name)}</b><span>${x.t}</span><em class="${x.d > 0 ? 'up' : 'down'}">${sg(x.d, rp)}</em></button></li>`).join('')}</ul>` : empty('Belum ada perubahan', 'Pilih periode yang lebih panjang.'); };
const bacaan = (a, b) => D.contents.map(c => ({ c, v: D.views(c, a, b) })).sort((x, y) => y.v - x.v);
const sumber = () => `<ul class="sumber">${[...D.sources].sort((a, b) => b.runs.at(-1) - a.runs.at(-1)).slice(0, 7).map(s => `<li><button type="button" data-do="open:src:${esc(s.id)}"><b>${esc(s.name)}</b><span class="${s.runs.at(-1) === 2 ? 'down' : ''}">${s.runs.at(-1) === 2 ? 'Perlu dicek' : esc(s.last.replace('hari ini ', ''))}</span><span class="runs" aria-hidden="true">${s.runs.map(x => `<i class="k${x}"></i>`).join('')}</span></button></li>`).join('')}</ul>`;

/* Jam ramai 30 hari terakhir: 24 batang, semua hari dijumlah atau satu hari saja. D.jamRamai[0] = Minggu */
function jam(h, d) {
  const hs = [1, 2, 3, 4, 5, 6, 0], cells = hs.flatMap(x => D.jamRamai[x]), pk = cells.indexOf(Math.max(...cells)), n = (a, j) => cells[a * 24 + j], jj = j => String(j % 24).padStart(2, '0') + '.00';
  const satu = S.jam === 'semua' ? null : hs.indexOf(+S.jam), v = Array.from({ length: 24 }, (_, j) => satu == null ? sum(hs.map((_, a) => n(a, j))) : n(satu, j)), m = v.indexOf(Math.max(...v));
  return { puncak: `${HARI[hs[pk / 24 | 0]]} jam ${jj(pk % 24)}`, html: `<div class="atur-g">${saringGrafik('jam', S.jam, [['semua', 'Semua hari'], ...hs.map(x => [String(x), wide() ? HARI[x].slice(0, 3) : HARI[x]])], 'Hari')}</div>` + grafik({ id: 'jam', h, d, jenis: 'batang', seri: [{ l: 'Tayangan', v }], sorot: m, fx: nf, v: nf(v[m]), sub: `tayangan jam ${jj(m)}, paling ramai`, head: j => `tayangan jam ${jj(j)} sampai ${jj(j + 1)}`, lab: jj, labI: [0, 6, 12, 18], aria: 'Tayangan per jam',
    tabel: () => table([['Jam'], ...hs.map(x => [HARI[x].slice(0, 3), 1])], Array.from({ length: 24 }, (_, j) => `<tr>${td(jj(j))}${hs.map((_, a) => num(nf(n(a, j)))).join('')}</tr>`)) }) };
}
/* Porsi emiten yang sudah dibahas per sektor */
const barSektor = l => `<div class="bars wide">${l.map(s => bar(s.name, pc(s.isi / s.total, 0), s.isi / s.total, { full: 1, do: 'open:sector:' + s.id, extra: `${s.isi}/${s.total}` })).join('')}</div>`;
/* Grafik besar di Ringkasan. Angka kunci yang ditekan menentukan ceritanya, pilihan di atasnya mengganti ke angka harian. */
function grafikUtama(k, r) {
  const hari = S.seri === 'hari', kunci_ = S.kpi, awal = { id: 'utama', h: 190, d: 238, medan: true, lab: i => tgl(r.a + i), pick: bukaHari(r, hari ? { mrr: 'kas', kas: 'kas', member: 'baru', renew: 'tempo', unik: 'daftar', tayang: 'baca' }[kunci_] : { kas: 'kaskum', tayang: 'web' }[kunci_] || kunci_) };
  const o = hari ? { ...awal, jenis: 'batang', seri: [{ l: k.vl, v: k.vol }], fx: k.vfx, sumbu: k.vfx === rpx ? axis : nf, v: k.vfx(sum(k.vol)), sub: `${k.vl.replace(' per hari', '').toLowerCase()}, ${r.label}`, head: i => tglx(r.a + i), aria: k.vl }
    : { ...awal, jenis: 'garis', seri: [{ l: k.l, v: k.s }], lawan: k.p, lawanAwal: k.pv, fx: k.fx, sumbu: k.pp ? pc0 : axis, maks: k.pp ? 1 : null, v: k.fx(k.v), sub: `${turun(k.d, k.pp)} ${kunci_ === 'renew' ? `30 hari sampai ${tgl(r.b)}` : r.label}`, head: i => kunci_ === 'renew' ? `30 hari sampai ${tgl(r.a + i)}` : kunci_ === 'kas' ? `terkumpul sampai ${tgl(r.a + i)}` : tglx(r.a + i), nol: ['kas', 'unik', 'tayang'].includes(kunci_), aria: k.l };
  return `<header>${seg('seri', S.seri, [['', k.pil[0]], ['hari', k.pil[1]]], 'Yang digambar')}</header>${grafik(o)}<div class="kaki-g">${rangeBtn()}${togelLawan(o)}</div>`;
}

/* ---------- Layar utama: angka kunci, satu grafik, daftar yang perlu diurus. Sisanya di balik lima tab. ---------- */
const LIHAT = { uang: 'Pendapatan', tempo: 'Jatuh tempo', konten: 'Konten', pembaca: 'Trafik', sistem: 'Sumber data' };
const V = {};
/* Tim internal nggak menerima data member dan pembayaran, jadi Ringkasannya cuma soal tulisan */
const ringkasanTim = () => {
  const t = tasks(), r = rng();
  return { html: top(t.length ? `${t.length} tulisan nunggu persetujuan` : 'Nggak ada tulisan yang nunggu', `${nf(jml('r', r.a, r.b) + jml('a', r.a, r.b))} tayangan riset dan artikel, ${r.label}.`, rangeBtn(), `Ringkasan, ${tglx(T)}`)
    + grid(sec('Perlu dibaca', '', antre(t.slice(0, 8)), '', 'w7'), sec('Paling dibaca minggu ini', '', `<ol class="baca">${bacaan(T - 6, T).slice(0, 5).map((x, i) => `<li><button type="button" data-do="open:content:${esc(x.c.id)}"><i>${i + 1}</i><span><b>${esc(x.c.title)}</b><small>${x.c.t === 'r' ? 'Riset' : 'Artikel'}, ${esc(x.c.author)}</small></span><em>${nf(x.v)}</em></button></li>`).join('')}</ol>`, '<a class="link" href="#konten-kinerja">Semua</a>', 'w5'), sec('Rapor rekomendasi', '', raporTitik(), '<a class="link" href="#konten-rapor">Rincian</a>', '')) };
};
V.hari = () => {
  if (!ADMIN) return ringkasanTim();
  const r = rng(), m = metrik(r), k = m[S.kpi], t = tasks(), minggu = due(1, 7), d = m.mrr.d, tampil = pilih(t), batas = 5;
  const judul = top(`${t.length ? `${t.length} hal perlu kamu urus` : 'Semua sudah beres'}, MRR ${d == null ? rp(m.mrr.v) : `${d < 0 ? 'turun' : 'naik'} ${pc(Math.abs(d))}`}`, `${minggu.length} member habis masa aktif minggu ini, nilainya ${rp(sum(minggu, hargaTempo))}.`, '', `Ringkasan, ${tglx(T)}`);
  const kpi = `<div class="kpis" role="group" aria-label="Angka kunci, tekan buat mengganti grafik">${Object.entries(m).map(([key, x]) => `<button type="button" class="kpi" data-do="kpi:${key}" ${x.pp ? 'data-pp' : ''} aria-pressed="${S.kpi === key}"><small>${x.l}</small><strong>${x.f(x.v)}</strong><em>${turun(x.d, x.pp) || x.sub || x.ket || ''}</em></button>`).join('')}</div>`;
  const target = S.kpi === 'mrr' ? D.target ? `<div class="goal"><div class="track"><i style="width:${Math.min(100, m.mrr.v / D.target * 100).toFixed(0)}%"></i></div><p><span>${pc(m.mrr.v / D.target, 0)} dari target ${rp(D.target)}</span><button type="button" class="link" data-do="target">Ubah</button></p></div>` : '<p class="goal">Belum ada target. <button type="button" class="link" data-do="target">Atur target MRR</button></p>' : S.kpi === 'renew' ? `<p class="goal">${k.sub} member ${k.ket}</p>` : '<span></span>';
  const besar = `<section class="hero w7" aria-labelledby="h-utama"><h3 class="sr" id="h-utama">Grafik ${k.l}</h3>${grafikUtama(k, r)}<footer>${target}<a class="link" href="#${k.href}">Rincian ${k.l === 'MRR' ? 'MRR' : k.l.toLowerCase()}</a></footer></section>`;
  const cnt = x => t.filter(y => y.kind === x).length, saring = chips('kind', S.kind || 'semua', [['semua', 'Semua', t.length], ...Object.entries(KAT).filter(([x]) => cnt(x)).map(([x, [n]]) => [x, n, cnt(x)])]);
  const urus = `<section class="tugas w5" id="kerja"><header><h3>Perlu tindakan</h3>${tampil.length > batas ? `<button type="button" class="link" data-do="set:semua:${S.semua ? '' : 1}" aria-expanded="${!!S.semua}">${S.semua ? 'Ringkas' : `Semua ${tampil.length}`}</button>` : ''}</header>${saring}${antre(S.semua ? tampil : tampil.slice(0, batas))}</section>`;
  const baca = n => `<ol class="baca">${bacaan(T - 6, T).slice(0, n).map((x, i) => `<li><button type="button" data-do="open:content:${esc(x.c.id)}"><i>${i + 1}</i><span><b>${esc(x.c.title)}</b><small>${x.c.t === 'r' ? 'Riset' : 'Artikel'}, ${esc(x.c.author)}</small></span><em>${nf(x.v)}</em></button></li>`).join('')}</ol>`;
  const tempo = () => { const ms = minggu.slice(0, 7); return ms.length ? table([['Member'], ['Paket'], ['Sisa', 1], ['Nilai', 1]], ms.map(x => { const p = x.pays.at(-1), s = x.until - T; return `<tr data-open="open:member:${esc(x.id)}">${td(`<button type="button" class="cell" data-do="open:member:${esc(x.id)}">${esc(x.name)}</button>`)}${td(singkat(p.pkg), 'class="mt"')}${num(`<span class="${s < 4 ? 'warn' : ''}">${s} hari</span>`)}${num(rpx(hargaTempo(x)))}</tr>`; }), 'padat') : empty('Nggak ada yang habis minggu ini', ''); };
  const J = S.lihat === 'pembaca' ? jam(190, 236) : null, link = (h, l) => `<a class="link" href="#${h}">${l}</a>`;
  const isi = {
    uang: () => sec('MRR per bulan', '', mrrBulan(200, 268), link('member-pendapatan', 'Rincian'), 'w7') + sec('Perubahan MRR', '', ubahMrr(r), link('member-pendapatan', 'Rincian'), 'w5'),
    tempo: () => sec('Jatuh tempo', 'Tekan satu tanggal buat lihat membernya', jatuhTempo(200, 262), link('member-tempo', 'Semua'), 'w6') + sec('Habis dalam 7 hari', `${minggu.length} member, ${rp(sum(minggu, hargaTempo))}`, tempo(), link('member-tempo', 'Semua'), 'w6'),
    konten: () => sec('Paling dibaca minggu ini', '', baca(5), link('konten-kinerja', 'Semua'), 'w7') + sec('Rapor rekomendasi', '', raporTitik(), link('konten-rapor', 'Rincian'), 'w5'),
    pembaca: () => sec('Jam ramai', `Puncaknya ${J.puncak} WIB`, J.html, link('pembaca-trafik', 'Rincian'), 'w7') + sec('Sektor paling jarang dibahas', 'Porsi emiten yang sudah punya riset atau artikel', barSektor([...D.sectors].sort((a, b) => a.isi / a.total - b.isi / b.total).slice(0, 6)), link('konten-cakupan', 'Semua'), 'w5'),
    sistem: () => sec('Sumber data', 'Kapan tiap data terakhir masuk', sumber(), link('sistem-data', 'Rincian'), ''),
  }[S.lihat]();
  return {
    html: judul + kpi + `<div class="muka pg">${besar}${urus}</div><section class="lihat"><header><h3>Lihat lebih dalam</h3>${saringGrafik('lihat', S.lihat, Object.entries(LIHAT), 'Yang ditampilkan')}</header>${grid(isi)}</section>`,
  };
};
