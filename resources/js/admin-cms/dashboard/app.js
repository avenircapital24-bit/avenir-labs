/* ---------- Tindakan ----------
   Urutannya: kirim ke server, tunggu jawabannya, baru layar berubah. Kalau gagal, data dan panel tetap seperti semula dan bisa dicoba lagi.
   Tiap tindakan masuk RIWAYAT. Membatalkan satu tindakan juga dikirim ke server, lalu tindakan sesudahnya dipasang ulang,
   jadi yang lama tetap bisa dibatalkan tanpa merusak yang baru. fn harus mencari data lewat id dan aman kalau datanya sudah nggak ada. */
const KEEP = ['members', 'payments', 'pendings', 'queue', 'sources', 'ads', 'packages', 'poolOk', 'promoOk', 'kel', 'ditolak', 'lapkeuBaca', 'akunUbah', 'budget'];
const RIWAYAT = [], TUNGGU_SERVER = 20000;
let antri = Promise.resolve(), nomor = 0;
const jalan = new Set();
const kunciBaru = () => globalThis.crypto?.randomUUID?.() || `${Date.now()}-${++nomor}-${Math.random().toString(36).slice(2)}`;
const potret = () => JSON.stringify(Object.fromEntries(KEEP.map(k => [k, D[k]])));
const catat = (apa, jenis, no) => D.log.unshift({ jam: jamKini(), siapa: 'Kamu', apa, jenis, no });
const puncak = () => { const c = S.stack.at(-1); return c ? c.k + ':' + c.id : ''; };
function kunciTombol(on) { for (const b of all('footer button', $('insp'))) b.disabled = on; $('insp').setAttribute('aria-busy', on); }
/* Antrean satu per satu. Tindakan yang sama persis dan belum dijawab nggak dikirim dua kali. */
function kirim(name, payload, sukses, ulang) {
  const sidik = name + JSON.stringify({ ...payload, kunci: 0 }); if (jalan.has(sidik)) return Promise.resolve(false);
  jalan.add(sidik); S.kirim = true; kunciTombol(true);
  const lambat = setTimeout(() => toast('Menyimpan', null, null, true), 300);
  const p = antri.then(async () => {
    let t; try {
      const ref = await Promise.race([API.act(name, payload), new Promise((_, no) => { t = setTimeout(() => no(new Error('lama')), TUNGGU_SERVER); })]);
      return { ok: true, ref };
    } catch (e) { return { ok: false, lama: e?.message === 'lama' }; } finally { clearTimeout(t); }
  }).then(r => {
    clearTimeout(lambat); jalan.delete(sidik); S.kirim = jalan.size > 0; kunciTombol(S.kirim);
    if (r.ok) sukses(r.ref);
    else toast(r.lama ? 'Gagal, server belum menjawab. Belum ada yang berubah di layar ini.' : 'Gagal disimpan, belum ada yang berubah.', ulang, 'Coba lagi');
    return r.ok;
  });
  antri = p.catch(e => { console.error(e); }); return p;
}
/* Yang sudah sampai ke orang atau sudah diganti di server nggak bisa ditarik lagi, jadi nggak ditawari Urungkan */
const TETAP = new Set(['email.send', 'mcp.rotate']);
function change(name, payload, msg, jenis, fn, kunci = kunciBaru()) {
  const asal = puncak(); tahan(); const draf = DRAF[asal];
  return kirim(name, { ...payload, kunci }, ref => {
    const r = { no: ++nomor, name, payload, msg, jenis, fn, ref, before: potret(), asal, draf };
    const tetap = TETAP.has(name); RIWAYAT.push(r); fn(); catat(msg, jenis, tetap ? null : r.no); VER++;
    /* Panel yang tindakannya selesai ditutup. Di desktop lanjut ke hal berikutnya, jadi antrean bisa dihabiskan tanpa bolak-balik. */
    if (puncak() === asal) {
      const next = S.antre && wide() && S.view === 'hari' ? pilih(tasks())[0] : null;
      $('insp').dataset.key = ''; S.stack = next ? [bagi(next.id)] : []; if (!next) S.antre = false;
    }
    delete DRAF[asal]; render(true); toast(msg, tetap ? null : () => batalkan(r));
  }, () => change(name, payload, msg, jenis, fn, kunci));
}
function batalkan(r, kunci = kunciBaru()) {
  if (r.batal) return toast('Tindakan ini sudah dibatalkan');
  return kirim(r.name + '.undo', { ...r.payload, ref: r.ref, kunci }, () => {
    r.batal = true; const i = RIWAYAT.indexOf(r);
    Object.assign(D, JSON.parse(r.before));
    for (const x of RIWAYAT.slice(i + 1)) if (!x.batal) { x.before = potret(); x.fn(); }
    const l = D.log.find(x => x.no === r.no); if (l) l.batal = true;
    catat(`Membatalkan: ${r.msg}`, r.jenis); VER++;
    if (r.draf) DRAF[r.asal] = r.draf;
    S.stack = []; S.antre = false; render(true); toast(`Dibatalkan. ${r.msg.length > 60 ? 'Datanya' : `“${r.msg}”`} kembali seperti semula`);
  }, () => batalkan(r, kunci));
}
const bagi = x => { const [k, ...id] = x.split(':'); return { k, id: id.join(':') }; };
/* Kategori yang diubah lewat edit cepat dipakai juga di halaman Konten */
const sinkronTulisan = () => { for (const c of D.contents) { c.cat0 ??= c.cat; c.cat = D.kel.artikel?.ubah[c.id]?.cat ?? c.cat0; } };
const lunas = id => { const p = D.pendings.find(x => x.id === id); if (!p) return; const m = mem(p.m), g = pkgOf(p.pkg), n = { m: m.id, day: T, pkg: p.pkg, price: Math.min(p.nominal, p.harga), masuk: p.nominal, until: Math.max(m.until, T) + g.days }; m.pays.push(n); m.until = n.until; D.payments.push(n); D.pendings = D.pendings.filter(x => x.id !== p.id); };
const naskah = id => D.queue.find(x => x.id === id);
const isi = (m, t) => t.replaceAll('{nama}', m.name.split(' ')[0]).replaceAll('{paket}', pkgOf(m.pays.at(-1).pkg).name).replaceAll('{tanggal}', `${tgl(m.until)} ${at(m.until).getUTCFullYear()}`);
Object.assign(ACT, {
  task(k, id) { S.antre = true; openD(k, id); }, open(k, id) { S.antre = false; openD(k, id); },
  geser(d) { const l = pilih(tasks()), c = S.stack[0], i = l.findIndex(t => t.id === c.k + ':' + c.id), n = l[i + +d]; if (n) { S.stack = [bagi(n.id)]; render(true); $('insp').querySelector(`[data-do="geser:${d}"]:not(:disabled)`)?.focus({ preventScroll: true }); } },
  theme() { pasangTema(terang() ? 'gelap' : 'terang'); lukis(true); }, kpi(k) { S.kpi = k; S.seri = ''; save('kpi', k); render(true); },
  unpal() { $('pal').close(); },
  push: (k, id) => openD(k, id, true),
  pop() { S.stack.pop(); render(true); }, close: closeD,
  verify(id) { const p = D.pendings.find(x => x.id === id); if (p) change('payment.verify', { ids: [id] }, `${id} diverifikasi, akses ${mem(p.m).name} diperpanjang${selisih(p).kata ? `, ${selisih(p).kata} ${selisih(p).rp}` : ''}`, 'Pembayaran', () => lunas(id)); },
  verifyall() { const l = D.pendings.filter(p => p.harga === p.nominal).map(p => p.id); if (l.length) change('payment.verify', { ids: l }, `${l.length} transfer diverifikasi`, 'Pembayaran', () => l.forEach(lunas)); },
  /* Menolak butuh alasan, jadi tombol pertama cuma membuka kolom alasannya */
  reject(id) {
    const e = $('d-tolak'); if (!e) return openD('tolak', id, true);
    const why = e.value.trim(); if (!why) { toast('Isi alasannya dulu, biar member tahu yang harus dibetulkan'); e.focus(); return; }
    change('payment.reject', { id, alasan: why }, `${id} ditolak`, 'Pembayaran', () => { const p = D.pendings.find(x => x.id === id); if (!p) return; D.ditolak = [{ ...p, alasan: why, day: T }, ...D.ditolak]; D.pendings = D.pendings.filter(x => x.id !== id); });
  },
  alasan(t) { const e = $('d-tolak'); e.value = t; e.focus(); },
  approve(id) { const i = Math.max(T, idx($('d-tgl')?.value || iso(T)) || T); change('article.approve', { id, tanggal: iso(i) }, i > T ? `Dijadwalkan terbit ${tgl(i)}` : 'Tulisan disetujui dan terbit', 'Konten', () => { const q = naskah(id); if (q) { q.status = i > T ? 'jadwal' : 'terbit'; q.tayang = i; q.umur = 0; } }); },
  publish(id) { change('article.publish', { id }, 'Tulisan terbit', 'Konten', () => { const q = naskah(id); if (q) { q.status = 'terbit'; q.tayang = T; } }); },
  unschedule(id) { change('article.unschedule', { id }, 'Jadwal dibatalkan, tulisan balik ke antrean', 'Konten', () => { const q = naskah(id); if (q) { q.status = 'pending'; delete q.tayang; } }); },
  back(id) { const why = $('d-why').value.trim(); if (!why) { toast('Isi catatannya dulu, biar penulis tahu yang harus diperbaiki'); $('d-why').focus(); return; } change('article.return', { id, alasan: why }, 'Tulisan dikembalikan ke penulis', 'Konten', () => { const q = naskah(id); if (q) { q.status = 'ditolak'; q.alasan = why; q.umur = 0; } }); },
  remind(ids) { const l = ids.split(','), pesan = $('d-msg')?.value || TEKS; change('member.remind', { ids: l, pesan }, `${l.length} member ditandai sudah diingatkan`, 'Member', () => l.forEach(i => { const m = mem(i); if (m) m.reminded = T; })); },
  copymsg() { copy($('d-msg').value, 'Pesan disalin'); }, copyone(id) { copy(isi(mem(id), TEKS), 'Pesan disalin'); },
  promo() { const i = idx($('d-promo').value); if (!(i >= T)) return toast('Pilih tanggal hari ini atau sesudahnya'); const paket = promoHabis().map(p => p.id); change('promo.extend', { paket, sampai: iso(i) }, `Promo diperpanjang sampai ${tgl(i)}`, 'Paket', () => { D.packages.forEach(p => { if (paket.includes(p.id)) p.promo = i; }); D.promoOk = true; }); },
  promoend() { change('promo.keep', {}, 'Promo dibiarkan habis sesuai tanggal', 'Paket', () => { D.promoOk = true; }); },
  pool() { change('pool.approve', {}, `Honor mitra ${bulanIni} disetujui`, 'Pembayaran', () => { D.poolOk = pool(); }); },
  sync(id) { const s = D.sources.find(x => x.id === id); $('canvas').classList.add('is-busy'); change('source.sync', { id }, `${s.name} disinkronkan`, 'Data', () => { const x = D.sources.find(y => y.id === id); x.runs = [...x.runs.slice(1), 0]; x.last = 'barusan'; if (id !== 'gsc') x.ket = ''; if (id === 'lapkeu' && K('lapkeu')) K('lapkeu').cek = `${tgl(T)}, ${jamKini()}`; }).finally(() => $('canvas').classList.remove('is-busy')); },
  adsave(id) { const v = {}; for (const k of ['nama', 'slot', 'judul', 'cta', 'url', 'mulai', 'selesai']) v[k] = $('ad-' + k).value.trim(); v.aktif = $('ad-aktif').checked; if (!v.nama) return toast('Nama kampanye belum diisi'); if (v.selesai < v.mulai) return toast('Tanggal selesai lebih awal dari tanggal mulai'); const baru = id === 'baru', kode = baru ? idBaru('i') : id; change(baru ? 'ad.create' : 'ad.update', { id: baru ? undefined : id, ...v }, baru ? 'Kampanye ditambahkan' : 'Kampanye disimpan', 'Iklan', () => { const a = D.ads.find(x => x.id === kode); if (a) Object.assign(a, v); else if (baru) D.ads.push({ id: kode, ...v, r: 0, v: 0, k: 0 }); }); },
  batal(no) { const r = RIWAYAT.find(x => x.no === +no); if (r) batalkan(r); },
  bersih() { delete DRAF[puncak()]; $('insp').dataset.key = ''; paintInsp(); $('insp').querySelector('h2')?.focus({ preventScroll: true }); },
  buka(h) { S.buka.has(h) ? S.buka.delete(h) : S.buka.add(h); render(true); },
  target() { openD('target', 'x'); },
  /* Dari menu Buat: pindah ke halamannya, lalu buka formnya setelah datanya siap */
  baru(id, apa) { unmenu(); const [k, r] = apa.split('.'), buka = n => { if (S.view === 'kelola' && S.tab === id && butuhData(id).every(K)) return openD(k, r); if (n < 100 && S.muat[id] !== 'gagal') setTimeout(() => buka(n + 1), 100); }; if (S.view !== 'kelola' || S.tab !== id) pergi('#kelola-' + id); setTimeout(() => buka(0), 0); },
  settarget() { const n = Number($('d-target').value.replace(/\D/g, '')); if (!n) return toast('Isi targetnya pakai angka'); S.target = n; save('target', n); delete DRAF[puncak()]; $('insp').dataset.key = ''; S.stack = []; render(true); toast(`Target MRR jadi ${rp(n)}`); },
  lawan() { S.lawan = S.lawan ? '' : 1; render(true); },
  set(path, v) { const [a, b] = path.split('.'); if (b) { S[a][b] = v; if (a === 'kin') S.kin.cat = ''; } else S[a] = v; if (a === 'due') S.dueDay = null; if (a === 'kind') S.antre = false; render(true); },
  sort(k, c) { const s = S[k]; if (s.sort === c) s.dir *= -1; else { s.sort = c; s.dir = c === 'title' ? 1 : -1; } render(true); },
  allkin() { S.kin.all = !S.kin.all; render(true); }, resetkin() { Object.assign(S.kin, { cat: '', author: '', q: '' }); render(true); },
  table(k) { S.tbl.has(k) ? S.tbl.delete(k) : S.tbl.add(k); render(true); },
  dueday(i) { i = +i; if (S.tab !== 'tempo') { S.dueDay = i; pergi('#member-tempo'); return; } S.dueDay = S.dueDay === i ? null : i; render(true); if (S.dueDay && !wide()) $('dl')?.scrollIntoView?.({ block: 'center' }); },
  pkg(id) { S.l.member = { ...kosongkan(), f: { pkg: id } }; pergi('#member-daftar'); },
  author(n) { Object.assign(S.kin, { author: n, t: 'semua', cat: '', q: '' }); pergi('#konten-kinerja'); },
  csv: exportCSV, refresh() { unmenu(); busy(() => { render(true); toast('Data sudah yang terbaru'); }); },
  palette: () => palette(),
  range(btn) { menu(btn, rangeMenu()); }, bell(btn) { menu(btn, bellMenu()); }, add(btn) { menu(btn, addMenu()); }, me(btn) { menu(btn, meMenu()); },
  preset(n) { S.range = { n: +n }; save('range', S.range); unmenu(); render(true); },
  custom() { const a = idx($('r-a').value), b = idx($('r-b').value); if (!(a >= 0 && b <= T && a <= b)) return toast('Tanggal mulai harus sebelum tanggal selesai, paling jauh setahun ke belakang'); S.range = { a: iso(a), b: iso(b) }; save('range', S.range); unmenu(); render(true); },
  bellread() { const l = lapkeuBaru().map(([k]) => ({ id: 'L' + k })); unmenu(); if (l.length) setBaca(l, true); },
  demo() { unmenu(); toast('Tombol ini belum aktif di versi contoh'); },
});
function busy(fn) { $('canvas').classList.add('is-busy'); setTimeout(() => { $('canvas').classList.remove('is-busy'); fn(); }, 450); }
async function copy(t, msg) { try { await navigator.clipboard.writeText(t); toast(msg); } catch { toast('Browser ini menolak salin otomatis'); } }
let toastT;
function toast(msg, fn, label = 'Urungkan', diam) {
  const b = $('toast'); b.replaceChildren(document.createTextNode(msg)); b.hidden = false; clearTimeout(toastT);
  if (fn) { const u = document.createElement('button'); u.type = 'button'; u.textContent = label; u.onclick = () => { b.hidden = true; fn(); }; b.append(u); }
  if (!diam) toastT = setTimeout(() => { b.hidden = true; }, fn ? label === 'Urungkan' ? 7000 : 15000 : 3600);
}
async function exportCSV(k) {
  const r = rng(), rows = k.startsWith('l.') ? csvDaftar(k.slice(2)) : ({
    mrr: () => { const b = bridge(r.a, r.b); return [['jenis', 'member', 'nama', 'perubahan_mrr'], ...Object.entries(b.g).flatMap(([j, l]) => l.map(x => [j, x.m.id, x.m.name, Math.round(x.d)]))]; },
    tempo: () => [['member', 'nama', 'paket', 'habis', 'nilai_perpanjangan', 'dibaca_30_hari'], ...due(1, 30).map(m => [m.id, m.name, pkgOf(m.pays.at(-1).pkg).name, iso(m.until), hargaTempo(m), m.reads])],
    member: () => [['member', 'nama', 'paket', 'habis', 'per_bulan', 'dibaca_30_hari'], ...baris('member').filter(x => x.m).map(({ m }) => [m.id, m.name, pkgOf(m.pays.at(-1).pkg).name, iso(m.until), Math.round(nilai(m)), m.reads])],
    konten: () => [['jenis', 'judul', 'kategori', 'penulis', 'terbit', 'tayangan', 'pembaca', 'jadi_member'], ...kinRows().map(x => [x.c.t === 'r' ? 'riset' : 'artikel', x.c.title, x.c.cat, x.c.author, iso(x.c.day), x.v, x.u, x.k])],
    rapor: () => [['kode', 'rekomendasi', 'terbit', 'harga_awal', 'harga_sekarang', 'target', 'hasil_persen'], ...D.calls.map(c => [c.kode, c.rek, iso(c.day), c.awal, c.kini, c.target, Math.round(hasil(c).ret * 1000) / 10])],
    cakupan: () => [['sektor', 'emiten', 'sudah_dibahas', 'perlu_diperbarui'], ...D.sectors.map(s => [s.name, s.total, s.isi, s.basi])],
    penulis: () => [['mitra', 'tulisan_layak', 'tayangan', 'porsi_persen', 'honor', 'keterangan'], ...pool().rows.map(x => [x.name, x.q, x.v, Math.round(x.share * 1000) / 10, Math.round(x.pay), ketHonor(x)])],
    trafik: () => [['tanggal', 'website', 'riset', 'artikel', 'unik', 'akun_baru'], ...Array.from({ length: r.n }, (_, i) => r.a + i).map(i => [iso(i), D.series.web[i], D.series.r[i], D.series.a[i], D.series.unik[i], D.series.daftar[i]])],
    iklan: () => [['kampanye', 'posisi', 'aktif', 'mulai', 'selesai'], ...D.ads.map(a => [a.nama, a.slot, a.aktif ? 'ya' : 'tidak', a.mulai, a.selesai])],
    log: () => [['waktu', 'oleh', 'tindakan', 'jenis'], ...D.log.map(l => [l.jam, l.siapa, l.apa, l.jenis])],
  })[k]();
  /* Excel berbahasa Indonesia memakai titik koma sebagai pemisah dan koma untuk desimal. Teks yang bisa dibaca sebagai rumus diberi tanda petik di depan. */
  const cell = v => { if (typeof v === 'number') return Number.isFinite(v) ? String(v).replace('.', ',') : ''; v = String(v ?? ''); if (/^[\s]*[=+\-@\t\r]/.test(v)) v = "'" + v; return /[";,\n\r]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v; };
  const data = rows.map(x => x.map(cell).join(';')).join('\r\n'), filename = `contoh-${k.replace('l.', '')}-${iso(T)}.csv`, n = nf(rows.length - 1);
  return unduh(filename, data, 'text/csv', `${n} baris diekspor`, `${n} baris disalin, tinggal tempel di Excel`);
}
/* Di claude.ai file disimpan lewat izin unduh, kalau nggak ada isinya disalin. Di browser biasa langsung terunduh. */
async function unduh(filename, data, type, pesan, salin = 'Isinya disalin') {
  if (window.claude?.use) {
    const dl = await window.claude.use('downloads');
    if (dl) { try { await dl.save({ filename, data }); toast(pesan); } catch { toast('File batal disimpan'); } return; }
    return copy(data, salin);
  }
  const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([(type === 'text/csv' ? '\ufeff' : '') + data], { type })); a.download = filename; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1e3);
  toast(pesan);
}

/* ---------- Menu kecil ---------- */
const opt = (icon, l, s, o) => `<${o.href ? 'a' : 'button type="button"'} class="opt" ${o.href ? `href="${o.href}"${o.baru ? ' target="_blank" rel="noopener"' : ''}` : `data-do="${o.do}"`}>${icon ? ic(icon) : ''}<span>${l}${s ? `<small>${s}</small>` : ''}</span>${o.on ? ic('check') : ''}</${o.href ? 'a' : 'button'}>`;
const rangeMenu = () => { const r = rng(); return `<h3>Periode</h3>${[7, 14, 28, 30, 90].map(n => opt('', `${n} hari terakhir`, '', { do: 'preset:' + n, on: S.range.n === n })).join('')}<hr><h3>Pilih tanggal</h3><div class="custom"><input class="in" id="r-a" type="date" aria-label="Dari" min="${iso(0)}" max="${iso(T)}" value="${iso(r.a)}"><input class="in" id="r-b" type="date" aria-label="Sampai" min="${iso(0)}" max="${iso(T)}" value="${iso(r.b)}"><button type="button" class="btn" data-do="custom">Pakai tanggal ini</button></div><hr><label class="switch"><span>Bandingkan periode sebelumnya</span><input type="checkbox" id="r-cmp" role="switch" ${S.cmp ? 'checked' : ''}></label>`; };
const bellMenu = () => `<h3>Lapkeu IDX terbaru</h3>${lapkeuBaru().length ? lapkeuBaru().map(([k, t, j]) => opt('doc', `<b>${esc(k)}</b> ${esc(t)}`, esc(j), { href: '#kelola-lapkeu' })).join('') + '<hr>' + opt('check', 'Tandai sudah dibaca', '', { do: 'bellread' }) : '<p style="padding:4px 10px 12px;font-size:13px;color:var(--mute)">Belum ada laporan baru.</p><hr>'}${opt('list', 'Buka semua laporan', '', { href: '#kelola-lapkeu' })}`;
const addMenu = () => `<h3>Buat baru</h3>${opt('pen', 'Artikel', '', { href: formTulis('a'), baru: 1 })}${opt('doc', 'Katalog riset', '', { href: formTulis('r'), baru: 1 })}${opt('news', 'Berita pasar', '', { href: formTulis('n'), baru: 1 })}${opt('send', 'Email ke member', '', { do: 'baru:email:form.email' })}${opt('pulse', 'Desk Brief', '', { do: 'baru:deskbrief:form.deskdata' })}${opt('candle', 'Order saham', '', { do: 'baru:orderdesk:order.baru' })}`;
const meMenu = () => `<h3>Admin Avenir</h3>${matchMedia('(min-width:350px)').matches ? '' : opt('find', 'Cari', '', { do: 'palette' }) + opt('bell', 'Lapkeu IDX', nunggu_(lapkeuBaru().length, 'laporan baru'), { href: '#kelola-lapkeu' })}${opt('globe', 'Lihat situs', '', { href: 'https://researchavenir.com/' })}${opt('users', 'Profil', '', { href: 'https://researchavenir.com/profile' })}${opt('sync', 'Muat ulang data', '', { do: 'refresh' })}<hr>${opt('exit', 'Keluar', '', { do: 'demo' })}`;
let menuBtn;
function menu(btn, html) {
  const m = $('menu'); if (menuBtn === btn && !m.hidden) return unmenu();
  unmenu(); menuBtn = btn; btn.setAttribute('aria-expanded', 'true'); m.innerHTML = html; m.hidden = false; m.removeAttribute('style');
  if (matchMedia('(min-width:640px)').matches) { const b = btn.getBoundingClientRect(); m.style.top = b.bottom + 8 + 'px'; m.style.left = Math.max(8, Math.min(b.left, innerWidth - 328)) + 'px'; m.style.maxHeight = innerHeight - b.bottom - 24 + 'px'; } else $('scrim-menu').hidden = false;
  const c = $('r-cmp'); if (c) c.onchange = () => { S.cmp = c.checked; save('cmp', S.cmp); render(true); };
  latar(); m.querySelector('button,a')?.focus({ preventScroll: true });
}
function unmenu() { const m = $('menu'); if (m.hidden) return; m.hidden = true; $('scrim-menu').hidden = true; menuBtn?.setAttribute('aria-expanded', 'false'); menuBtn = null; latar(); }

/* ---------- Pencarian cepat ---------- */
let palSel = 0, palList = [];
/* Emiten membuka panelnya di Emiten Hub. Datanya diambil waktu pencarian pertama kali dipakai. */
const cariEmiten = hit => (K('master')?.rows || []).filter(x => hit(`${x.kode} ${x.nama}`)).slice(0, 6).map(x => ({ g: 'Emiten', i: 'globe', l: x.kode, s: x.nama, go: () => ACT.baru('emiten', 'emiten.' + x.kode) }));
function palItems(q) {
  const hal = Object.entries(BAGIAN).flatMap(([b, o]) => o.isi ? daftarHalaman(b).map(h => ({ g: q ? 'Halaman' : o.label, i: h.icon, l: h.label, s: q ? o.label : '', cari: `${h.label} ${h.ket} ${h.cari || ''} ${o.label}`, go: () => pergi('#' + h.id) })) : [{ g: q ? 'Halaman' : 'Buka', i: o.icon, l: o.label, s: '', cari: o.label, go: () => pergi('#' + b) }]);
  const base = [{ g: 'Tindakan', i: 'cash', l: 'Cek transfer yang masuk', s: `${D.pendings.length} nunggu`, go: () => { S.kind = 'bayar'; pergi('#hari'); render(true); if (D.pendings[0]) openD('pay', D.pendings[0].id); } },
    { g: 'Tindakan', i: 'send', l: 'Ingatkan member yang mau habis', s: '7 hari', go: () => { pergi('#member-tempo'); setTimeout(() => openD('due', '7'), 0); } },
    { g: 'Tindakan', i: 'save', l: 'Ekspor data member', s: 'CSV', go: () => exportCSV('member') }];
  if (!q) return [...hal, ...base];
  const kata = q.split(/\s+/), hit = s => { s = s.toLowerCase(); return kata.every(k => s.includes(k)); }, depan = hal.filter(x => x.l.toLowerCase().startsWith(q));
  return [...depan, ...hal.filter(x => !depan.includes(x) && hit(x.cari)), ...base.filter(x => hit(x.l + ' ' + x.s)), ...cariEmiten(hit), ...D.members.filter(m => hit(m.name + ' ' + m.id)).slice(0, 6).map(m => ({ g: 'Member', i: 'users', l: m.name, s: m.id, go: () => openD('member', m.id) })), ...D.contents.filter(c => hit(c.title + ' ' + c.author)).slice(0, 6).map(c => ({ g: 'Konten', i: c.t === 'r' ? 'doc' : 'pen', l: c.title, s: c.author, go: () => openD('content', c.id) })), ...D.calls.filter(c => hit(c.kode)).map(c => ({ g: 'Rekomendasi', i: 'candle', l: c.kode, s: c.rek, go: () => openD('call', c.id) })), ...D.sectors.filter(s => hit(s.name)).map(s => ({ g: 'Sektor', i: 'chart', l: s.name, s: `${s.isi}/${s.total}`, go: () => openD('sector', s.id) }))].slice(0, 24);
}
function paintPal() {
  const q = $('pal-q').value.trim().toLowerCase(); palList = palItems(q); palSel = Math.min(palSel, Math.max(0, palList.length - 1));
  let g; $('pal-list').innerHTML = palList.map((x, i) => `${x.g !== g ? `<h3>${g = x.g}</h3>` : ''}<button type="button" role="option" id="po-${i}" tabindex="-1" aria-selected="${i === palSel}" data-pal="${i}">${ic(x.i)}<span>${esc(x.l)}</span><small>${esc(x.s)}</small></button>`).join('') || `<p style="padding:24px 10px;font-size:13px;color:var(--mute)">Nggak ketemu “${esc(q)}”. Coba nama member, judul, kode emiten, atau nama halaman.</p>`;
  $('pal-q').setAttribute('aria-activedescendant', 'po-' + palSel); $('po-' + palSel)?.scrollIntoView?.({ block: 'nearest' });
}
function palette() { unmenu(); $('pal-q').value = ''; palSel = 0; paintPal(); $('pal').showModal(); $('pal-q').focus(); selaras(); }
function palGo(i) { const x = palList[i]; if (!x) return; $('pal').close(); x.go(); }

/* ---------- Peta menu ----------
   SATU-SATUNYA daftar menu. Menu atas, menu samping, menu bawah di HP, daftar halaman, pencarian, dan judul halaman semuanya membaca dari sini,
   jadi tiap halaman cuma punya satu tempat dan namanya selalu sama.
   Isi satu halaman: [alamat, ikon, nama, keterangan, { juga: alamat lain yang masih halaman yang sama, cari: nama lama atau kata lain, tanda: () => angka yang nunggu }] */
const nunggu_ = (n, kata) => n ? `${nf(n)} ${kata}` : '';
const pendingTulis = t => D.queue.filter(q => q.t === t && q.status === 'pending').length;
const BAGIAN = {
  hari: { label: 'Ringkasan', icon: 'home' },
  member: { label: 'Member', icon: 'users', isi: {
    'Akun dan uang masuk': [
      ['member-daftar', 'users', 'Subscriber', 'Semua akun, jatuh tempo, dan pengingat', { juga: ['member-tempo'], cari: 'daftar member perpanjangan pengguna user akun pelanggan trial gratis nonaktif habis langganan whatsapp wa grup', tanda: () => nunggu_(perluIngat(7).length, 'perlu diingatkan') }],
      ['kelola-pembayaran', 'cash', 'Pembayaran', 'Cek dan verifikasi transfer', { cari: 'bukti bayar rekening transaksi verifikasi tolak riwayat uang masuk', tanda: () => nunggu_(D.pendings.length, 'nunggu') }],
      ['member-paket', 'tag', 'Paket Langganan', 'Harga, durasi, dan promo', { cari: 'diskon harga paket pro platinum bulanan tahunan' }],
      ['kelola-email', 'send', 'Email Marketing', 'Kirim dan jadwalkan email', { cari: 'blast newsletter kampanye penerima kuota draft riwayat' }]],
    'Laporan': [
      ['member-pendapatan', 'chart', 'Pendapatan', 'MRR, kas masuk, dan yang berhenti', { cari: 'omzet revenue penghasilan churn target keuangan' }],
      ['member-corong', 'check', 'Konversi', 'Dari daftar, trial, sampai bayar', { cari: 'corong funnel conversion trial bayar pertama daftar akun' }]] } },
  konten: { label: 'Konten', icon: 'pen', isi: {
    'Tulisan': [
      ['kelola-artikel', 'pen', 'Artikel Edukasi', 'Tulis, review, dan jadwal artikel', { cari: 'antrean redaksi persetujuan setujui draft revisi terbit tulisan konten badge pilihan editor', tanda: () => nunggu_(pendingTulis('a'), 'nunggu') }],
      ['kelola-katalog', 'doc', 'Katalog Riset', 'Tulis, review, dan jadwal riset', { cari: 'antrean redaksi persetujuan setujui draft revisi terbit tulisan konten research laporan pdf', tanda: () => nunggu_(pendingTulis('r'), 'nunggu') }],
      ['kelola-news', 'news', 'News', 'Berita pasar di situs', { cari: 'berita utama draft terbit artikel pasar' }]],
    'Mitra': [
      ['kelola-mitra', 'star', 'Mitra Analis', 'Lamaran, level, dan akses mitra', { cari: 'penulis kontributor contributor partner cabut banned' }],
      ['konten-penulis', 'cash', 'Pool Mitra', 'Honor dan budget per bulan', { cari: 'penulis dan honor pembagian bayaran budget anggaran', tanda: () => D.poolOk ? '' : 'belum disetujui' }]],
    'Hasilnya': [
      ['konten-kinerja', 'chart', 'Kinerja', 'Tulisan yang paling dibaca dan menjual', { cari: 'performa terpopuler tayangan views pembaca konten' }],
      ['konten-rapor', 'candle', 'Rapor rekomendasi', 'Hasil BUY, HOLD, dan SELL', { cari: 'target harga akurasi performa riset' }],
      ['konten-cakupan', 'list', 'Cakupan riset', 'Sektor dan emiten yang belum dibahas', { cari: 'cakupan emiten coverage' }],
      ['pembaca-trafik', 'eye', 'Trafik', 'Situs, Google Analytics, Search Console', { juga: ['pembaca-ga4', 'pembaca-gsc'], cari: 'pembaca pengunjung ga4 gsc analytics traffic klik' }],
      ['pembaca-iklan', 'img', 'Iklan', 'Kampanye di halaman berita', { cari: 'banner ads sponsor ctr' }]] } },
  pasar: { label: 'Pasar', icon: 'candle', isi: {
    'Harian': [
      ['kelola-orderdesk', 'candle', 'Order Desk', 'Portofolio, order, dan usulan', { cari: 'saham beli jual transaksi picks investing konsensus realisasi riwayat' }],
      ['kelola-deskbrief', 'pulse', 'Desk Brief', 'Ringkasan pasar tiap pagi', { cari: 'unggah upload skor harian narasi' }],
      ['kelola-lapkeu', 'doc', 'Lapkeu IDX', 'Laporan keuangan yang baru masuk', { cari: 'bei keterbukaan', tanda: () => nunggu_(lapkeuBaru().length, 'baru') }]],
    'Emiten': [
      ['kelola-emiten', 'globe', 'Emiten Hub', 'Profil, data induk, dan kelengkapannya', { cari: 'master emiten data per emiten kelengkapan kuartal saham perusahaan sektor logo import' }],
      ['kelola-ownership', 'link', 'Ownership Intel', 'Kepemilikan dan pengendali akhir', { cari: 'ksei ubo pemegang saham konglomerat snapshot unggah upload' }]],
    'Data masuk': [
      ['kelola-eod', 'import', 'EOD Uploads', 'Harga harian, broker, API Sectors', { cari: 'stock summary broker summary unggah upload file sinkron token' }],
      ['kelola-rasio', 'table', 'Financial Ratios', 'File laporan dan rasio industri', { cari: 'unggah upload excel laporan keuangan per pbv riwayat' }],
      ['kelola-kurs', 'sync', 'Kurs Valuta', 'Kurs USD per kuartal', { cari: 'dolar rupiah exchange rate mata uang' }]] } },
  sistem: { label: 'Sistem', icon: 'gear', isi: {
    'Pantau': [
      ['sistem-data', 'pulse', 'Sumber data', 'Status sinkron semua sumber', { cari: 'status sinkron error gagal kesehatan koneksi', tanda: () => nunggu_(D.sources.filter(s => s.runs.at(-1) === 2).length, 'gagal') }],
      ['sistem-log', 'list', 'Log aktivitas', 'Siapa mengubah apa, dan pembatalannya', { cari: 'riwayat history aktivitas urungkan batalkan perubahan' }]],
    'Atur': [
      ['kelola-tim', 'users', 'Tim Internal', 'Akun dan peran tim', { cari: 'admin editor pengguna user staf hak akses' }],
      ['kelola-mcp', 'code', 'MCP dan Sektor Engine', 'Sambungan Claude dan indeks sektor', { cari: 'connector konektor token api ai pe sektor' }],
      ['kelola-setting', 'gear', 'Web Settings', 'Setelan situs dan model AI', { cari: 'pengaturan settings rekening bank whatsapp wa kontak maintenance perbaikan tutup sementara logo nama situs harga trial batas baca api key kunci' }]] } },
};
/* HALAMAN[alamat] = halaman yang memuat alamat itu, lengkap dengan bagiannya */
const HALAMAN = {};
for (const [b, o] of Object.entries(BAGIAN)) for (const [grup, l] of Object.entries(o.isi || {})) for (const [id, icon, label, ket, x = {}] of l) { const h = { id, icon, label, ket, grup, bagian: b, ...x }; for (const a of [id, ...(x.juga || [])]) HALAMAN[a] = h; }
const daftarHalaman = b => [...new Set(Object.values(HALAMAN))].filter(h => h.bagian === b);
for (const k in KEL) V['kelola-' + k] = () => halamanMenu(k);
const alamat = () => S.tab ? `${S.view}-${S.tab}` : S.view;
const halaman = () => HALAMAN[alamat()] || { id: S.view, label: BAGIAN[S.view].label, bagian: S.view };
/* Di layar lebar menu bagian tampil di samping. Di HP dan tablet, menekan bagian membuka daftar halamannya. */
const adaSisi = () => matchMedia('(min-width:1200px)').matches;
const barisMenu = (b, isi) => Object.entries(BAGIAN[b].isi).map(([g]) => `<section><h3>${g}</h3>${daftarHalaman(b).filter(h => h.grup === g).map(isi).join('')}</section>`).join('');
for (const b in BAGIAN) if (BAGIAN[b].isi) V[b] = () => ({
  html: `<div class="top"><div><h2>${BAGIAN[b].label}</h2><p>${daftarHalaman(b).length} halaman</p></div></div><nav class="indeks" aria-label="Halaman ${BAGIAN[b].label}">${barisMenu(b, h => { const n = h.tanda?.(); return `<a href="#${h.id}">${ic(h.icon)}<span><b>${esc(h.label)}</b><small>${esc(h.ket)}</small></span>${n ? `<em>${esc(n)}</em>` : ''}${ic('fwd')}</a>`; })}</nav>`,
});
/* Alamat lama yang halamannya digabung, supaya link lama tetap sampai */
const PINDAH = { 'konten-antrean': ['kelola-artikel', () => { S.l.artikel = { ...kosongkan(), tab: 'pending' }; }], 'kelola-master': ['kelola-emiten-laporan'], 'kelola-eod-data': ['kelola-emiten-data'], 'kelola-rasio-matriks': ['kelola-emiten-kuartal'], pembaca: ['pembaca-trafik'], kelola: ['kelola-orderdesk'] };
let after;
const drawAll = () => { pasang($('canvas')); if (S.stack.length) pasang($('insp')); after?.(); };
/* Tombol matahari dan bulan, cara kerjanya sama dengan halaman depan */
function pasangTema(t, simpan = true) {
  TEMA = t; C = TOK[t]; document.documentElement.dataset.theme = t;
  if (simpan) try { localStorage.setItem('avenir-tema', t); } catch { /* mode privat */ }
  tombolTema();
}
/* Mode diganti di tab lain (misalnya form): ikut ganti tanpa menyimpan lagi, panel dan isian tetap */
function ikutTema(v) { const t = v === 'terang' ? 'terang' : 'gelap'; if (t === TEMA || !D) return; pasangTema(t, false); lukis(true); }
addEventListener('storage', e => { if (e.key === 'avenir-tema' || e.key === null) ikutTema(e.newValue); });
addEventListener('pageshow', e => { if (e.persisted) try { ikutTema(localStorage.getItem('avenir-tema')); } catch { /* mode privat */ } });
function tombolTema() { const b = $('b-tema'), l = terang() ? 'Gunakan mode gelap' : 'Gunakan mode terang'; b.innerHTML = ic(terang() ? 'moon' : 'sun'); b.setAttribute('aria-label', l); b.title = l; }
function paintNav() {
  const n = tasks().length, kini = halaman(), tanda = { hari: n };
  const nav = Object.entries(BAGIAN).map(([k, v]) => `<a href="#${k}" ${kini.bagian === k ? `aria-current="${kini.id === k ? 'page' : 'true'}"` : ''}>${ic(v.icon)}<span>${v.label}</span>${tanda[k] ? `<b>${tanda[k]}</b>` : ''}</a>`).join('');
  $('nav').innerHTML = nav; $('dock').innerHTML = nav; $('pip').hidden = !lapkeuBaru().length;
  const sisi_ = !!BAGIAN[kini.bagian].isi; $('tata').classList.toggle('bersisi', sisi_); $('sisi').hidden = !sisi_;
  $('sisi').setAttribute('aria-label', 'Halaman ' + BAGIAN[kini.bagian].label);
  $('sisi').innerHTML = sisi_ ? barisMenu(kini.bagian, h => { const n = h.tanda?.(), a = /^[\d.]+/.exec(n || ''); return `<a href="#${h.id}" title="${esc(h.ket)}" ${h === kini ? 'aria-current="page"' : ''}>${ic(h.icon)}<span>${esc(h.label)}</span>${n ? a ? `<b aria-label="${esc(n)}">${a[0]}</b>` : `<i class="dot" role="img" aria-label="${esc(n)}"></i>` : ''}</a>`; }) : '';
}
function lukis(keep) {
  sinkronTulisan();
  const h = halaman(), y = scrollY, el = document.activeElement, f = el?.dataset?.do, ketik = el?.id && $('canvas').contains(el) ? { id: el.id, a: el.selectionStart, b: el.selectionEnd } : null;
  const p = V[alamat()](), c = $('canvas'), gulir = all('.chips,.scroll', c).map(e => e.scrollLeft);
  $('h1').textContent = h.label; document.title = `${h.label}, Dashboard Admin AvenirLabs`;
  c.innerHTML = `${S.tab ? `<nav class="jejak" aria-label="Lokasi halaman"><a href="#${h.bagian}">${ic('back')}${BAGIAN[h.bagian].label}</a><b>${esc(h.label)}</b></nav>` : ''}${p.html}<p class="note"><b>Data contoh.</b> Belum tersambung ke situs. Diperbarui ${tgl(T)}, 09.42 WIB.</p>`;
  after = p.after && (() => p.after());
  paintNav(); pasang(c); after?.();
  if (keep) { all('.chips,.scroll', c).forEach((e, i) => { if (gulir[i]) e.scrollLeft = gulir[i]; }); scrollTo(0, y); if (ketik && $(ketik.id)) { $(ketik.id).focus({ preventScroll: true }); try { $(ketik.id).setSelectionRange(ketik.a, ketik.b); } catch { /* bukan kolom teks */ } } else if (el?.dataset?.gr && $(el.id) && !$('insp').contains(document.activeElement)) $(el.id).focus({ preventScroll: true }); else if (f && !$('insp').contains(document.activeElement)) all('[data-do]', c).find(e => e.dataset.do === f)?.focus({ preventScroll: true }); } else scrollTo(0, 0);
}
function render(keep) { lukis(keep); paintInsp(); }
/* Alamat: #bagian, #kelompok-halaman, atau #kelompok-halaman-isi. Yang nggak dikenal jatuh ke bagiannya, lalu ke Ringkasan. */
function route() {
  let a = location.hash.slice(1) || 'hari'; const pindah = Object.hasOwn(PINDAH, a) && PINDAH[a];
  if (pindah) { a = pindah[0]; pindah[1]?.(); try { history.replaceState(null, '', '#' + a); } catch { location.replace('#' + a); return; } }
  let [v, t = '', b] = a.split('-');
  if (!Object.hasOwn(HALAMAN, `${v}-${t}`)) { v = Object.hasOwn(BAGIAN, v) ? v : 'hari'; t = ''; }
  if (`${v}-${t}` !== 'member-tempo') S.dueDay = null;
  if (v === 'kelola') S.bag[t] = b;
  S.view = v; S.tab = t; bukaPertama(); S.stack = []; S.antre = false; unmenu(); tip();
  render();
}
/* Kalau menunya sudah tampil di samping, bagian langsung membuka halaman pertamanya */
function bukaPertama() { if (!S.tab && BAGIAN[S.view].isi && adaSisi()) [S.view, S.tab] = daftarHalaman(S.view)[0].id.split('-'); }
/* ---------- Tombol kembali di HP ----------
   Panel, menu kecil, dan pencarian di HP nyaris setinggi layar, jadi orang mengiranya halaman baru. Selama ada yang terbuka, riwayat ditambah
   satu langkah (LAPIS.ada). Kembali menutup yang paling atas dulu. Kalau ditutup lewat tombolnya, langkah itu dibuang lagi,
   dan kalau dari situ pindah halaman, langkah itu dipakai buat halaman barunya. Jadi satu kali kembali selalu satu langkah yang kelihatan. */
const LAPIS = { ada: false, buang: false, tunda: null, jadwal: 0 };
const adaLapis = () => !wide() && (S.stack.length > 0 || !$('menu').hidden || $('pal').open);
function selaras() { if (!LAPIS.jadwal) LAPIS.jadwal = setTimeout(() => {
  LAPIS.jadwal = 0; if (LAPIS.buang) return;
  const perlu = adaLapis(); if (perlu === LAPIS.ada) return;
  if (perlu) { try { history.pushState({ lapis: 1 }, ''); LAPIS.ada = true; } catch { /* riwayat nggak boleh diubah, misalnya di bingkai tertutup */ } } else buangLapis();
}, 0); }
function buangLapis() {
  LAPIS.ada = false; LAPIS.buang = true; history.back();
  setTimeout(() => { if (LAPIS.buang) selesaiBuang(); }, 700);
}
function selesaiBuang() { LAPIS.buang = false; const t = LAPIS.tunda; LAPIS.tunda = null; if (t) pergi(t); else selaras(); }
function tutupAtas() { if ($('pal').open) $('pal').close(); else if (!$('menu').hidden) unmenu(); else if (S.stack.length > 1) ACT.pop(); else if (S.stack.length) closeD(); }
addEventListener('popstate', e => {
  if (LAPIS.buang) return selesaiBuang();
  const lapis = !!e.state?.lapis;
  if (LAPIS.ada && !lapis) { LAPIS.ada = false; tutupAtas(); selaras(); }
  /* Maju lagi ke langkah yang panelnya sudah ditutup: dilewati, supaya nggak ada langkah kosong */
  else if (!LAPIS.ada && lapis) buangLapis();
});
/* Semua pindah halaman dari kode lewat sini */
function pergi(ke) {
  if (LAPIS.buang) { LAPIS.tunda = ke; return; }
  if (location.hash === ke) { if (LAPIS.ada) { if ($('pal').open) $('pal').close(); unmenu(); if (S.stack.length) closeD(); } return; }
  const ganti = LAPIS.ada; LAPIS.ada = false;
  try { history[ganti ? 'replaceState' : 'pushState'](null, '', ke); } catch { location.hash = ke; return; }
  route();
}
/* Tindakan dari tombol, baris, dan daftar pilih: nama:isi, atau alamat yang diawali # */
function lakukan(s, btn) { if (s[0] === '#') return pergi(s); const [name, x, ...rest] = s.split(':'); return ACT[name](...(x == null ? [btn] : [x, rest.join(':')])); }

document.addEventListener('click', e => {
  const pal = e.target.closest('[data-pal]'); if (pal) return palGo(+pal.dataset.pal);
  const b = e.target.closest('[data-do]');
  if (!e.target.closest('#menu') && b !== menuBtn && !(b && ['range', 'bell', 'add', 'me'].includes(b.dataset.do))) unmenu();
  if (b) { tip(); return lakukan(b.dataset.do, b); }
  const tautan = LAPIS.ada && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.target.closest('a[href^="#"]'); if (tautan) { e.preventDefault(); return pergi(tautan.getAttribute('href')); }
  if (e.target.closest('#menu a')) unmenu();
  const tr = !e.target.closest('input,select,label,a') && e.target.closest('tr[data-open]'); if (tr) lakukan(tr.dataset.open, tr);
});
/* Berita yang mau diubah dititipkan di browser, jadi form contoh bisa membukanya kalau alamatnya sama. Di situs, form mengambilnya sendiri lewat ID. */
for (const jenis of ['click', 'auxclick']) document.addEventListener(jenis, e => { const a = e.target.closest?.('a[data-titip]'); if (a) titipBerita(a.dataset.titip); }, true);
const tipOf = (el, x, y) => { const [h, v, f] = el.dataset.tip.split('|'), b = el.getBoundingClientRect(); tip(x ?? b.left + b.width / 2, y ?? b.top, h, [['', v]], f); };
document.addEventListener('pointerover', e => { const t = e.target.closest?.('[data-tip]'); if (t) tipOf(t, e.clientX, e.clientY); else if (!e.target.closest?.('.plot')) tip(); });
document.addEventListener('focusin', e => { if (e.target.matches?.('[data-tip]') && e.target.matches(':focus-visible')) tipOf(e.target); });
addEventListener('scroll', () => tip(), { passive: true });
document.addEventListener('keydown', e => {
  const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
  if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !typing)) { e.preventDefault(); if (!$('pal').open) palette(); return; }
  if ($('pal').open) { if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); palSel = (palSel + (e.key === 'ArrowDown' ? 1 : palList.length - 1)) % (palList.length || 1); paintPal(); } else if (e.key === 'Enter') { e.preventDefault(); palGo(palSel); } return; }
  if (e.key === 'Escape') { if (!$('menu').hidden) { const b = menuBtn; unmenu(); b?.focus(); } else if (S.stack.length) closeD(); return; }
  if ((e.key === 'Enter' || e.key === ' ') && e.target.matches?.('rect[data-do],g[data-do]')) { e.preventDefault(); e.target.dispatchEvent(new MouseEvent('click', { bubbles: true })); return; }
  if (!typing && S.view === 'hari' && (e.key === 'j' || e.key === 'k')) { const l = pilih(tasks()), c = S.stack[0], i = c ? l.findIndex(t => t.id === c.k + ':' + c.id) : -1, n = l[Math.max(0, Math.min(l.length - 1, i + (e.key === 'j' ? 1 : -1)))]; if (n) { S.antre = true; const g = bagi(n.id); openD(g.k, g.id); } }
});
$('pal-q').addEventListener('input', () => { palSel = 0; muat('master'); paintPal(); });
$('pal').addEventListener('close', selaras);
$('pal').addEventListener('click', e => { if (e.target === $('pal')) $('pal').close(); });
addEventListener('hashchange', route);
/* Lebar berubah: grafik digambar ulang. Lewat batas HP dan desktop: susunannya ikut ganti. */
let lastW = 0, susunan = () => `${wide()}${adaSisi()}`, lebar = susunan();
const ro = new ResizeObserver(() => { const w = $('canvas').clientWidth; if (susunan() !== lebar) { lebar = susunan(); lastW = w; bukaPertama(); return render(true); } if (Math.abs(w - lastW) > 1) { lastW = w; drawAll(); } });

(async () => {
  D = lengkapi(await API.load());
  S.kpi = load('kpi', 'mrr'); if (!metrik()[S.kpi]) S.kpi = 'mrr';
  /* Dimuat ulang waktu panel terbuka: panelnya sudah nggak ada, jadi langkahnya dibuang */
  if (history.state?.lapis) buangLapis();
  tombolTema(); route(); ro.observe($('canvas'));
  document.fonts?.ready.then(drawAll);
})();
