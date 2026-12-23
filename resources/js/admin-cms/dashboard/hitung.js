/* ---------- Alat kecil ---------- */
const $ = id => document.getElementById(id);
const all = (sel, root = document) => [...root.querySelectorAll(sel)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const ic = k => `<svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-${k}"/></svg>`;
const wide = () => matchMedia('(min-width:1000px)').matches;
const sum = (list, f = x => x) => list.reduce((s, x) => s + f(x), 0);
const nf = (n, d = 0) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }).format(n);
const rpx = n => (n < 0 ? '-' : '') + 'Rp' + nf(Math.abs(Math.round(n)));
const rp = n => { const a = Math.abs(n), s = n < 0 ? '-' : ''; return a >= 1e9 ? `${s}Rp${nf(a / 1e9, 2)} M` : a >= 1e6 ? `${s}Rp${nf(a / 1e6, a >= 1e8 ? 0 : 1)} jt` : rpx(n); };
const sg = (n, f) => (n > 0 ? '+' : '') + f(n);
const pc = (n, d = 1) => Number.isFinite(n) ? nf(n * 100, d) + '%' : '-';
const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const tgl = i => { const d = at(i); return `${d.getUTCDate()} ${BLN[d.getUTCMonth()]}`; };
const tglx = i => { const d = at(i); return `${HARI[d.getUTCDay()]}, ${tgl(i)} ${d.getUTCFullYear()}`; };
const iso = i => at(i).toISOString().slice(0, 10), idx = s => Math.round((Date.parse(s + 'T00:00:00Z') - TODAY) / DAY) + T;
/* Semua tanggal dihitung dari hari ini, nggak ada bulan atau tahun yang ditulis langsung */
const BLNP = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const awalBulan = T - (at(T).getUTCDate() - 1), ujungBulan = Math.round((Date.UTC(at(T).getUTCFullYear(), at(T).getUTCMonth() + 1, 0) - TODAY) / DAY) + T;
const bulanIni = `${BLNP[at(T).getUTCMonth()]} ${at(T).getUTCFullYear()}`, sejakBulan = `sejak ${tgl(awalBulan)}`;
const lama = i => i === T ? 'hari ini' : i === T + 1 ? 'besok' : i > T ? `${i - T} hari lagi` : i === T - 1 ? 'kemarin' : `${T - i} hari lalu`;
const save = (k, v) => { try { localStorage.setItem('avenir-dash-' + k, JSON.stringify(v)); } catch { /* mode privat */ } };
const load = (k, v) => { try { return JSON.parse(localStorage.getItem('avenir-dash-' + k)) ?? v; } catch { return v; } };

/* Mode tampilan. TOK dibuat build.py dari tokens.css, jadi grafik dan CSS selalu pakai warna yang sama. */
let TEMA = document.documentElement.dataset.theme === 'terang' ? 'terang' : 'gelap', C = TOK[TEMA];
const terang = () => TEMA === 'terang';

/* Setelan tersimpan yang rusak atau di luar data kembali ke bawaan. Periode bebas disimpan sebagai tanggal, bukan nomor hari. */
const angkaAman = (v, d) => typeof v === 'number' && Number.isFinite(v) && v > 0 ? v : d;
function periodeAman(r) {
  if (Number.isInteger(r?.n) && r.n >= 1 && r.n <= N) return { n: r.n };
  const i = v => typeof v === 'number' ? v : /^\d{4}-\d\d-\d\d$/.test(v) ? idx(v) : NaN, a = i(r?.a), b = i(r?.b);
  if (!(a >= 0 && a <= b && b <= T)) return { n: 30 };
  const ok = { a: iso(a), b: iso(b) }; save('range', ok); return ok;
}
const hariKe = v => typeof v === 'number' ? v : idx(v);
let D;
const S = { view: 'hari', tab: '', range: periodeAman(load('range')), cmp: load('cmp', true) !== false, target: angkaAman(load('target'), 45e6), stack: [], tbl: new Set(), buka: new Set(), kirim: false, kind: '', kpi: 'mrr', lihat: 'uang', semua: false, antre: false, met: 'web', mode: 'harian', lawan: '', seri: '', mrr: 'total', ubah: 'jenis', tempo: 'kal', corong: 'akun', jam: 'semua', rapor: 'saham', cakup: 'daftar',
  due: 'semua', dueDay: null, kin: { t: 'semua', cat: '', author: '', q: '', sort: 'v', dir: -1, all: false }, rek: 'semua', gsc: 'semua',
  l: {}, bag: {}, muat: {}, pf: 'picks', broker: null, engine: { fokus: 'LMBH', tingkat: 'semua', tgl: T - 1, sektor: 'Energy', a: T - 180, b: T - 1 } };

/* ---------- Hitungan bisnis ---------- */
const pkgOf = id => D.packages.find(p => p.id === id);
const mem = id => D.members.find(m => m.id === id), con = id => D.contents.find(c => c.id === id);
const payAt = (m, i) => m.pays.filter(p => p.day <= i && i < p.until).at(-1);
const mon = (m, i) => { const p = payAt(m, i); return p ? p.price / pkgOf(p.pkg).months : 0; };
const mrr = i => sum(D.members, m => mon(m, i));
const aktif = i => D.members.filter(m => payAt(m, i));
const jml = (k, a, b) => sum(D.series[k].slice(Math.max(0, a), b + 1));
/* price = nilai paketnya, dasar MRR. masuk = uang yang benar-benar diterima, dasar kas. Bedanya cuma ada kalau member transfer kelebihan. */
const uang = p => p.masuk ?? p.price;
const kas = (a, b) => sum(D.payments.filter(p => p.day >= a && p.day <= b), uang);
/* Selisih transfer dari harga paket: minus berarti kurang, plus berarti lebih */
const selisih = p => { const d = p.nominal - p.harga; return { d, kata: d < 0 ? 'kurang' : d > 0 ? 'lebih' : '', rp: rpx(Math.abs(d)) }; };
const rng = () => {
  const r = S.range, b = r.n ? T : Math.min(T, hariKe(r.b)), a = r.n ? T - r.n + 1 : Math.max(0, hariKe(r.a)), n = b - a + 1;
  return { a, b, n, pa: a - n, pb: a - 1, cmp: S.cmp && a - n >= 0, label: r.n ? `${r.n} hari terakhir` : `${tgl(a)} sampai ${tgl(b)}` };
};
function bridge(a, b) {
  const g = { baru: [], kembali: [], ganti: [], berhenti: [] };
  for (const m of D.members) {
    const x = mon(m, a - 1), y = mon(m, b), d = y - x;
    if (Math.abs(d) < 1) continue;
    g[!x ? (m.pays[0].day >= a ? 'baru' : 'kembali') : !y ? 'berhenti' : 'ganti'].push({ m, d });
  }
  return { g, awal: mrr(a - 1), akhir: mrr(b), net: k => sum(g[k], x => x.d) };
}
/* Angka Perpanjangan di semua halaman selalu 30 hari yang berakhir di tanggal terakhir periode, supaya sama dengan garisnya dan nggak meloncat karena sampelnya cuma beberapa orang. */
/* Perpanjangan: dari member yang masa tunggunya selesai di periode ini, berapa yang bayar lagi paling lambat TUNGGU hari setelah habis.
   Yang masa tunggunya belum lewat nggak dihitung dulu, karena mereka masih bisa memperpanjang. */
const TUNGGU = 7;
function renew(a, b) {
  let due = 0, ok = 0;
  for (const m of D.members) m.pays.forEach((p, k) => { const tutup = p.until + TUNGGU + 1; if (tutup >= a && tutup <= Math.min(b, T)) { due++; if (m.pays[k + 1]?.day <= p.until + TUNGGU) ok++; } });
  return { due, ok, rate: due ? ok / due : 0 };
}
const masaTunggu = () => D.members.filter(m => m.until <= T && m.until + TUNGGU >= T);
const nunggu = m => D.pendings.some(p => p.m === m.id);
const perluIngat = n => due(1, n).filter(m => !m.reminded && !nunggu(m));
const rawan = m => m.reads < 3;
const nilai = m => mon(m, T) || m.pays.at(-1).price / pkgOf(m.pays.at(-1).pkg).months;
/* Nilai perpanjangan: harga paketnya di tanggal masa aktifnya habis, jadi promo cuma ikut kalau saat itu masih berlaku. Bukan harga yang terakhir dibayar. */
const hargaTempo = m => { const p = pkgOf(m.pays.at(-1).pkg); return hargaKini(p, Math.max(m.until, T)); };
const due = (from, to) => D.members.filter(m => m.until >= T + from && m.until <= T + to && m.until > T - 15).sort((x, y) => x.until - y.until);
const dv = (now, prev, invert) => { const d = (now - prev) / prev; return { d, cls: Math.abs(d) < .005 ? '' : (d > 0) !== !!invert ? 'up' : 'down', txt: Number.isFinite(d) ? sg(d, pc) : '-' }; };
/* Angka yang satuannya sudah persen dibandingkan dalam poin persen */
const poin = d => { const v = Math.round(d * 1e4) / 100; return `${sg(v, x => nf(x, Math.abs(x) < 1 ? 2 : 1))} poin<span class="ps"> persen</span>`; };
const deltaP = (now, prev, r, invert) => { const d = now - prev; return !r.cmp || !Number.isFinite(d) ? r.label : `<span class="${Math.abs(d) < 5e-5 ? '' : (d > 0) !== !!invert ? 'up' : 'down'}">${poin(d)}</span>`; };
const delta = (now, prev, r, invert) => { if (!r.cmp) return r.label; const x = dv(now, prev, invert); return `<span class="${x.cls} n">${x.txt}</span> dari sebelumnya`; };

/* ---------- Daftar yang perlu diurus, dihitung dari data ---------- */
function tasks() {
  const list = [];
  for (const p of D.pendings) {
    const { d: beda, kata, rp: jml_ } = selisih(p), m = mem(p.m);
    list.push({ id: 'pay:' + p.id, a: 'Cek', kind: 'bayar', icon: 'cash', hot: beda ? 'hot' : '', title: beda ? `Transfer ${m.name} ${kata} ${jml_}` : `Cek transfer ${m.name}`, sub: `${esc(pkgOf(p.pkg).name)}, masuk ${esc(p.jam)} jam lalu`, end: rpx(p.nominal), w: beda ? 95 : 90 + p.jam / 10 });
  }
  for (const s of D.sources) if (s.runs.at(-1) === 2) list.push({ id: 'src:' + s.id, a: 'Ulangi', go: 'sync:' + s.id, kind: 'sistem', icon: 'pulse', hot: 'bad', title: `${s.name} gagal diperbarui`, sub: `Terakhir berhasil ${esc(s.last)}`, end: '', w: 87.5 });
  const soon = perluIngat(3), sudah = due(1, 3).filter(m => m.reminded).length;
  if (soon.length) list.push({ id: 'due:3', a: 'Ingatkan', kind: 'member', icon: 'clock', hot: 'hot', title: `${soon.length} member habis masa aktif dalam 3 hari`, sub: `${soon.filter(rawan).length} jarang baca, ${sudah ? `${sudah} lainnya sudah diingatkan` : 'belum ada yang diingatkan'}`, end: rp(sum(soon, hargaTempo)), w: 88 });
  for (const q of D.queue) if (q.status === 'pending') list.push({ id: 'art:' + q.id, a: 'Baca', kind: 'konten', icon: q.t === 'r' ? 'doc' : 'pen', hot: '', title: q.title, sub: `${esc(q.author)} nunggu persetujuan ${esc(q.umur)} hari`, end: '', w: 70 + q.umur });
  const promo = promoHabis(), cepat = Math.min(...promo.map(p => p.promo));
  if (promo.length && !D.promoOk) list.push({ id: 'promo:x', a: 'Atur', kind: 'member', icon: 'tag', hot: '', title: `Promo ${promo.length} paket mau habis`, sub: `Paling cepat ${tgl(cepat)}, ${lama(cepat)}`, end: `-${promo[0].off}%`, w: 50 });
  if (!D.poolOk) list.push({ id: 'pool:x', a: 'Periksa', kind: 'konten', icon: 'users', hot: '', title: `Setujui honor mitra ${BLNP[at(T).getUTCMonth()]}`, sub: `Batas akhir ${tgl(ujungBulan)}`, end: rp(pool().total), w: 45 });
  return list.sort((a, b) => b.w - a.w);
}
/* Mitra yang nggak ikut pembagian honor. Dicocokkan lewat kunci penulis yang tetap, jadi ganti nama nggak memutus statistiknya. */
const ketHonor = x => x.tahan ? `Nggak ikut, ${x.tahan}` : x.sampai != null ? `Dihitung sampai dicabut ${tgl(x.sampai)}` : '';
const ATURAN_HONOR = 'Mitra yang aksesnya dicabut di tengah bulan tetap dibayar, tayangannya dihitung sampai tanggal dicabut. Aturan contoh: yang honornya dimatikan atau statusnya Banned nggak ikut pembagian bulan berjalan. Honor yang sudah disetujui nggak berubah.';
function pool() {
  if (D.poolOk?.rows) return D.poolOk;
  const a = awalBulan, set = D.budget.find(b => b.bl === at(T).getUTCMonth() + 1 && b.th === at(T).getUTCFullYear()), total = set ? set.total : kas(a, T) * .1, M = D.kel?.mitra?.rows, bekas = D.kel?.mitra?.bekas || [], rows = D.authors.filter(n => n !== 'Tim Avenir').map(kunci => {
    const own = D.contents.filter(c => c.author === kunci), m = M?.find(x => x.kunci === kunci) || bekas.find(x => x.kunci === kunci), cabut = m?.status === 'cabut', sampai = cabut && m.dicabut >= a ? Math.min(T, m.dicabut) : T;
    return { kunci, name: m?.nama || kunci, sampai: sampai < T || (cabut && m.dicabut >= a) ? sampai : null, v: sum(own, c => D.views(c, a, sampai)), q: own.filter(c => c.kata >= 1000 && c.day >= T - 60).length, tahan: !M ? '' : !m ? 'sudah dihapus dari daftar mitra' : cabut && !(m.dicabut >= a) ? m.dicabut == null ? 'tanggal dicabutnya belum tercatat' : 'aksesnya dicabut sebelum bulan ini' : !cabut && m.status !== 'aktif' ? 'belum jadi mitra aktif' : m.patuh === 'Banned' ? 'statusnya Banned' : !m.honor ? 'honornya dimatikan' : '' };
  }).sort((x, y) => !!x.tahan - !!y.tahan || y.v - x.v), ikut = rows.filter(r => !r.tahan), all = sum(ikut, r => r.v);
  rows.forEach(r => { r.share = r.tahan ? 0 : r.v / (all || 1); r.pay = total * r.share; });
  return { set: !!set, total, rows, v: all, q: sum(ikut, r => r.q), target: 14 };
}


/* ---------- Deret harian setahun, dihitung ulang cuma kalau datanya berubah ---------- */
let VER = 0, memo = { v: -1 };
function deret() {
  if (memo.v === VER) return memo;
  const hari = f => Array.from({ length: N }, (_, i) => f(i)), hit = (list, f) => { const o = hari(() => 0); for (const x of list) { const d = f(x); if (d >= 0 && d < N) o[d]++; } return o; };
  const kasHari = hari(() => 0); for (const p of D.payments) if (p.day >= 0 && p.day < N) kasHari[p.day] += uang(p);
  const semua = D.members.flatMap(m => m.pays.map(p => p.until));
  return memo = { v: VER, mrr: hari(mrr), member: hari(i => aktif(i).length), kas: kasHari, baru: hit(D.members, m => m.pays[0].day), tempo: hit(semua, u => u), renew: hari(i => renew(i - 29, i).rate), baca: hari(i => D.series.r[i] + D.series.a[i]) };
}
/* Enam angka kunci. Yang dipilih mengisi grafik besar, di kedua mode. */
function metrik(r = rng()) {
  const q = deret(), cut = (s, a, b) => s.slice(Math.max(0, a), b + 1), acc = l => { let t = 0; return l.map(v => t += v); }, ada = r.cmp, now = s => cut(s, r.a, r.b), old = s => ada ? cut(s, r.pa, r.pb) : null;
  const stok = (s, o) => ({ s: now(s), p: old(s), v: s[r.b], d: ada ? s[r.b] / s[r.a - 1] - 1 : null, stok: true, ...o });
  const alir = (s, o) => { const v = sum(now(s)); const pv = ada ? sum(old(s)) : null; return { s: now(s), p: old(s), v, pv, d: ada ? v / pv - 1 : null, ...o }; };
  const kas0 = now(q.kas), kv = sum(kas0), rr = renew(r.b - 29, r.b), r0 = ada ? q.renew[r.pb] : 0;
  return {
    mrr: stok(q.mrr, { l: 'MRR', f: rp, fx: rpx, vol: now(q.kas), pil: ['MRR', 'Kas per hari'], vfx: rpx, vl: 'Kas masuk per hari', vf: rp, href: 'member-pendapatan' }),
    kas: { l: 'Kas masuk', s: acc(kas0), p: ada ? acc(old(q.kas)) : null, v: kv, d: ada ? kv / sum(old(q.kas)) - 1 : null, f: rp, fx: rpx, vol: kas0, vl: 'Kas masuk per hari', pil: ['Terkumpul', 'Per hari'], vfx: rpx, vf: rp, ket: 'terkumpul', href: 'member-pendapatan' },
    member: stok(q.member, { l: 'Member aktif', f: nf, fx: nf, vol: now(q.baru), pil: ['Member aktif', 'Member baru'], vfx: nf, vl: 'Member baru per hari', vf: nf, href: 'member-daftar' }),
    renew: { l: 'Perpanjangan', s: now(q.renew), p: old(q.renew), v: rr.rate, d: ada && r0 ? rr.rate - r0 : null, pp: true, f: v => pc(v, 0), fx: v => pc(v), vol: now(q.tempo), pil: ['Perpanjangan', 'Jatuh tempo'], vfx: nf, vl: 'Jatuh tempo per hari', vf: nf, ket: `bayar lagi dalam ${TUNGGU} hari`, sub: `${rr.ok} dari ${rr.due}`, stok: true, href: 'member-tempo' },
    unik: alir(D.series.unik, { l: 'Pengunjung unik', f: nf, fx: nf, vol: now(D.series.daftar), pil: ['Pengunjung', 'Akun baru'], vfx: nf, vl: 'Akun baru per hari', vf: nf, ket: 'per hari', href: 'pembaca-trafik' }),
    tayang: alir(D.series.web, { l: 'Tayangan', f: nf, fx: nf, vol: now(q.baca), pil: ['Semua', 'Riset dan artikel'], vfx: nf, vl: 'Tayangan riset dan artikel', vf: nf, ket: 'per hari', href: 'pembaca-trafik' }),
  };
}
const jenis = id => id.startsWith('pro') ? 'Pro' : 'Platinum';
/* Satu-satunya tempat yang menentukan promo masih jalan atau nggak: hari terakhirnya (p.promo) masih ikut, besoknya sudah harga normal.
   Dipakai halaman Paket, daftar tindakan, nilai jatuh tempo, dan harga yang dicocokkan dengan transfer. */
const promoAktif = (p, i = T) => p.off > 0 && (p.promo == null || i <= p.promo);
const hargaKini = (p, i = T) => Math.round(p.price * (promoAktif(p, i) ? 1 - p.off / 100 : 1));
const promoHabis = () => D.packages.filter(p => p.promo != null && promoAktif(p) && p.promo - T <= 8);
const perJenis = i => { const o = { Pro: 0, Platinum: 0 }; for (const m of D.members) { const p = payAt(m, i); if (p) o[jenis(p.pkg)] += mon(m, i); } return o; };
/* Akhir 12 bulan terakhir, bulan berjalan ditutup di hari ini */
const akhirBulan = Array.from({ length: 12 }, (_, b) => Math.min(T, Math.round((Date.UTC(at(T).getUTCFullYear(), at(T).getUTCMonth() - 10 + b, 0) - TODAY) / DAY) + T)).filter(i => i >= 0);
/* Alamat form menulis (r = katalog riset, a = artikel). Di halaman pribadi claude.ai pakai alamat lengkap, di file yang diunduh cukup file sebelahnya.
   Waktu dipasang di situs, ganti jadi ADM + 'katalog-riset' atau ADM + 'articles' beserta id tulisannya. */
const diClaude = () => location.protocol !== 'file:' && (!!window.claude || !/^https?:$/.test(location.protocol) || /claude/.test(location.hostname));
/* t = a artikel, r katalog riset, n berita. Berita punya alamat sendiri buat yang baru (#news/baru) dan yang diubah (#news/ID). */
const formTulis = (t, id) => (diClaude() ? 'https://claude.ai/artifact/JxDucSN3eiGBEMMnJBLyQq' : 'avenir-form-admin.html') + ({ r: '#katalog', n: '#news/' + encodeURIComponent(id || 'baru') }[t] || '#artikel');
/* Tautan ke form selalu di tab baru, jadi panel dan catatan yang sedang diketik tetap ada */
const keForm = (t, l, cls = 'btn', id = '') => `<a class="${cls}" href="${esc(formTulis(t, id))}"${id ? ` data-titip="${esc(id)}"` : ''} target="_blank" rel="noopener" aria-label="${l.replace(/<[^>]*>/g, '')} (tab baru)">${l}</a>`;
const KOSONG = 'Kebuka di tab baru. Di versi contoh, naskahnya belum ikut terbuka.';
const namaBulan = i => `${BLN[at(i).getUTCMonth()]} ${at(i).getUTCFullYear()}`, blnPendek = i => BLN[at(i).getUTCMonth()];

/* Semua tombol data-do, diisi per berkas */
const ACT = {};
