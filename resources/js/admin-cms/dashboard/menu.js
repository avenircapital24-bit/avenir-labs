/* ------------------------------------------------------------------ *
 * POLA BERSAMA SEMUA HALAMAN MENU
 * Tiap menu cuma mengisi KEL[id] (judul, angka kunci, bagian), L[id] (daftar: cari, saring, kolom, detail),
 * dan F[id] (form). Yang menggambar, menyaring, mengurutkan, memilih banyak, mengekspor, memvalidasi,
 * dan menampilkan kosong, memuat, atau gagal ada di sini, jadi semua menu pasti seragam.
 * ------------------------------------------------------------------ */
const KEL = {}, L = {}, F = {}, AKSI = {};
const K = id => D.kel[id];
const kosongkan = () => ({ q: '', tab: null, f: {}, sort: null, dir: 1, n: 12, sel: new Set() });
const lst = id => S.l[id] ||= kosongkan();
/*@admin*/
const SEKTOR = () => [...new Set([...(D.sectors || []).map(s => s.name), ...(K('emiten')?.rows || []).map(x => x.sektor)])].filter(Boolean).sort();
/*@umum*/
/* Status. Yang butuh perhatian berwarna (warn, down), yang sudah beres tenang (diam), jadi mata langsung ke yang perlu dikerjakan. Tulisannya selalu ada, jadi nggak bergantung warna. */
const tag = (l, c = '') => `<span class="tag ${c}">${c === 'diam' ? ic('check') : '<i class="dot"></i>'}${esc(l)}</span>`;
const cap = (l, c = '') => `<span class="cap ${c}">${esc(l)}</span>`;
/*@admin*/
/* Nama paket jadi lencana: Pro bergaris, Platinum penuh, gabungan memakai dua-duanya. Paket di luar itu memakai lencana netral. */
function lencanaPaket(id) {
  const n = pkgOf(id).name, per = /bulanan|tahunan/i.exec(n)?.[0] || '', dasar = n.replace(/\([^)]*\)/g, '').replace(/\bavenir\b|\bbulanan\b|\btahunan\b/gi, '').replace(/\s+/g, ' ').trim();
  const isi = /^(pro|platinum)( ?[+&] ?(pro|platinum))?$/i.test(dasar) ? dasar.split(/ ?[+&] ?/).map(x => cap(x, /pro/i.test(x) ? 'pro' : 'plat')).join('<span class="sr"> + </span>') : cap(dasar || n);
  return `<span class="paket"><span class="caps">${isi}</span>${per ? `<span class="mt"> ${esc(per)}</span>` : ''}</span>`;
}
/* Status akses dihitung dari tanggal habisnya, terpisah dari status pembayarannya */
const SEGERA = 7;
const kelAkses = u => u > T + SEGERA ? 'aktif' : u > T ? 'segera' : 'habis';
const AKSES = { aktif: ['Aktif', 'up'], segera: ['Segera habis', 'warn'], habis: ['Habis', 'mati'], lama: ['Pembayaran lama', 'mati'] };
/*@umum*/
/* Pembatas di dalam daftar, per hari atau per bulan. kol = kolom tanggalnya: kalau daftarnya diurutkan pakai kolom lain, pembatasnya hilang. */
const perHari = f => x => [f(x), f(x) === T ? 'Hari ini' : f(x) === T - 1 ? 'Kemarin' : tglx(f(x))];
const perBulan = f => x => { const d = at(f(x)); return [d.getUTCFullYear() * 12 + d.getUTCMonth(), `${BLNP[d.getUTCMonth()]} ${d.getUTCFullYear()}`]; };
const tglJam = (d, j) => `${tgl(d)}${j ? `, ${esc(j)}` : ''}`;
const thn = i => i > TANPA_BATAS ? 'tanpa batas' : `${tgl(i)} ${at(i).getUTCFullYear()}`;
const teks = h => String(h ?? '').replace(/<(small|br)[^>]*>/g, ' ').replace(/<[^>]*>/g, '').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'").trim();
/* Angka gaya Indonesia: titik ribuan, koma desimal */
const keAngka = s => { s = String(s).trim().replace(/\./g, '').replace(',', '.'); return s && /^-?\d+(\.\d+)?$/.test(s) ? Number(s) : NaN; };
let nomorBaru = 0;
const idBaru = p => p + 'x' + (++nomorBaru) + Date.now().toString(36).slice(-4);
const jamKini = () => new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }).replace(':', '.');

/* ---------- Memuat data satu menu ----------
   Data menu diambil waktu menunya pertama kali dibuka. Selagi menunggu ada kerangka abu-abu, kalau gagal ada tombol coba lagi. */
function muat(id, ulang) {
  if (K(id) || (S.muat[id] && !ulang)) return;
  S.muat[id] = 'jalan';
  (KEL[id]?.ambil || API.menu)(id).then(d => {
    D.kel[id] = d; delete S.muat[id];
  }).catch(e => { console.error(e); S.muat[id] = 'gagal'; S.galat = e.message; }).then(() => { if ((S.view === 'kelola' || S.tab === id) && butuhData(S.tab).includes(id)) render(true); if ($('pal').open) paintPal(); });
}
/* Halaman gabungan memakai data dari beberapa menu sekaligus */
const butuhData = id => KEL[id]?.butuh || [id];
const kerangka = () => `<div class="rangka" role="status" aria-label="Memuat data"><div class="figs">${'<div><i></i><i class="b"></i><i></i></div>'.repeat(4)}</div><div class="pg"><section class="sec"><div class="isi">${'<i class="g"></i>'.repeat(7)}</div></section></div></div>`;
function halamanMenu(id) {
  const o = KEL[id];
  const kurang = butuhData(id).filter(x => !K(x));
  if (kurang.length) {
    kurang.forEach(x => muat(x)); const gagal = kurang.some(x => S.muat[x] === 'gagal');
    return { html: top(gagal ? 'Datanya gagal dimuat' : 'Memuat data', o.ket, '', o.label) + (gagal ? grid(polos(empty('Datanya belum bisa dibuka', esc(S.galat || 'Cek koneksimu, lalu coba lagi.'), B(ic('sync') + 'Coba lagi', 'muat:' + kurang.join(','), 'main')))) : kerangka()) };
  }
  const d = K(id), bag = o.bagian && Object.fromEntries(Object.entries(o.bagian(d))), b = bag && (bag[S.bag[id]] ? S.bag[id] : Object.keys(bag)[0]);
  const isi = bag ? bag[b].isi() : o.isi(d), h = typeof isi === 'string' ? { html: isi } : isi;
  return {
    html: top(o.judul(d, b), o.ket, o.alat ? o.alat(d, b) : '', o.label)
      + (bag ? barisPilih(pilihan('bag-' + id, b, Object.entries(bag).map(([k, x]) => [k, x.l, x.n]), v => `#kelola-${id}-${v}`, { l: 'Bagian ' + o.label }), o.samping?.(d) || '') : '')
      + (o.angka ? (a => figs(a, a.length === 3 ? 'three' : ''))(o.angka(d, b)) : '') + (o.atas ? o.atas(d, b) : '') + h.html,
    after: h.after,
  };
}

/* ---------- Daftar ---------- */
/* Satu menu bisa punya beberapa daftar. Datanya diambil dari menunya, bukan dari nama daftarnya. */
const menuDaftar = id => L[id].menu || id;
const isiDaftar = id => { const c = L[id], s = lst(id); return c.tab ? s.tab ?? c.tab.awal?.() ?? c.tab.opsi()[0][0] : null; };
function saringan(id, { tab = true } = {}) {
  const c = L[id], s = lst(id), q = s.q.trim().toLowerCase(), t = isiDaftar(id);
  return c.data().filter(x => (!q || c.cari(x).toLowerCase().includes(q)) && (!tab || !c.tab || c.tab.cocok(x, t)) && (c.saring || []).every(f => !s.f[f.k] || f.cocok(x, s.f[f.k])));
}
const kolomDaftar = c => typeof c.kolom === 'function' ? c.kolom() : c.kolom;
function baris(id) {
  const c = L[id], s = lst(id), k = kolomDaftar(c).find(k => k.l === s.sort), rows = saringan(id);
  if (!k?.s) return rows;
  return [...rows].sort((a, b) => { const x = k.s(a), y = k.s(b); if (x == null || y == null) return x == null ? y == null ? 0 : 1 : -1; return (typeof x === 'string' ? x.localeCompare(y, 'id') : x - y) * s.dir; });
}
const opsi = (l, cur) => l.map(o => { const [v, t] = Array.isArray(o) ? o : [o, o]; return `<option value="${esc(v)}" ${String(v) === String(cur ?? '') ? 'selected' : ''}>${esc(t)}</option>`; }).join('');
/* Status jadi baris pilihan sendiri. Kalau halamannya sudah punya baris pilihan, status ikut ke deretan filter. */
function daftar(id, atas = '') {
  const c = L[id], s = lst(id), t = isiDaftar(id), bag = S.view === 'kelola' && KEL[S.tab].bagian, tab = c.tab && !c.tab.luar;
  const hit = tab && saringan(id, { tab: false }), st = tab && c.tab.opsi().map(([v, l]) => [v, l, hit.filter(x => c.tab.cocok(x, v)).length]);
  const pil = tab ? pilihan('st-' + id, t, st, v => `ltab:${id}:${v}`, { l: c.tab.l || 'Status', daftar: !!bag }) : '', dalam = pil && bag && wide(), n = 1 + (c.saring?.length || 0) + (dalam ? 1 : 0);
  return `${dalam ? '' : pil}${atas}
    <div class="filters f${n}"><input class="in" type="search" id="lq-${id}" data-cari="${id}" placeholder="${esc(c.hint)}" aria-label="${esc(c.hint)}" value="${esc(s.q)}">${dalam ? pil : ''}${(c.saring || []).map(f => `<select class="in" id="lf-${id}-${f.k}" data-saring="${id}:${f.k}" aria-label="${esc(f.l)}"><option value="">${esc(f.l)}</option>${opsi(f.o(), s.f[f.k])}</select>`).join('')}</div>
    <div id="lt-${id}">${tabelDaftar(id)}</div>`;
}
function tabelDaftar(id) {
  const c = L[id], s = lst(id), kol = kolomDaftar(c), rows = baris(id), show = c.matriks ? rows : rows.slice(0, s.n), ada = new Set(rows.map(x => x.id)); for (const x of s.sel) if (!ada.has(x)) s.sel.delete(x);
  const disaring = s.q || Object.values(s.f).some(Boolean) || (c.tab && s.tab != null && s.tab !== c.tab.opsi()[0][0]);
  if (!rows.length && c.jauh && wadahJauh(id)?.sibuk) return empty('Lagi dicari', 'Mencari di semua data yang tersimpan.');
  /* Yang dicari ada, tapi di status lain */
  const lain = !rows.length && c.tab && (s.q || Object.values(s.f).some(Boolean)) && isiDaftar(id) !== 'semua' && c.tab.opsi().some(o => o[0] === 'semua') ? saringan(id, { tab: false }).length : 0;
  if (lain) return empty('Nggak ada di status ini', `${nf(lain)} ${c.satuan} yang cocok ada di status lain.`, B('Lihat di semua status', `ltab:${id}:semua`, 'main') + B('Hapus filter', 'lreset:' + id));
  if (!rows.length) return c.data().length && disaring ? empty('Nggak ada yang cocok', 'Cek ejaannya, atau longgarkan filternya.', B('Hapus filter', 'lreset:' + id)) : empty(c.kosong[0], c.kosong[1], c.kosong[2] || '');
  const semua = show.every(x => s.sel.has(x.id)), buka = x => c.buka ? c.buka(x) : `open:k:${id}:${x.id}`;
  const head = kol.map((k, i) => [`${i === 0 && c.massal ? `<input type="checkbox" class="cek" data-semua="${id}" aria-label="Pilih semua yang tampil" ${semua ? 'checked' : ''}>` : ''}${k.s ? `<button type="button" data-do="lsort:${id}:${esc(k.l)}">${k.l}${s.sort === k.l ? ic(s.dir > 0 ? 'upw' : 'down') : ''}</button>` : k.l}`, k.num, `${k.drop ? 'data-drop' : ''} ${s.sort === k.l ? `aria-sort="${s.dir > 0 ? 'ascending' : 'descending'}"` : ''}`]);
  /* Jumlah di pembatas dihitung dari semua baris yang cocok, bukan cuma yang sudah tampil */
  const g = c.grup && (!s.sort || s.sort === c.grup.kol) && (s.sort && c.grup.urut ? { ...c.grup, f: c.grup.urut } : c.grup), isiGrup = {}; if (g) for (const x of rows) (isiGrup[g.f(x)[0]] ||= []).push(x);
  let grupLalu;
  const isi = show.map(x => { const [gk, gl] = g ? g.f(x) : [], batas = g && gk !== grupLalu ? `<tr class="grup"><th colspan="${kol.length}" scope="colgroup"><span>${esc(gl)}</span><small>${g.ket ? g.ket(isiGrup[gk]) : `${nf(isiGrup[gk].length)} ${c.satuan}`}</small></th></tr>` : ''; grupLalu = gk; return batas + `<tr data-open="${esc(buka(x))}">${kol.map((k, i) => {
    /* pos = letaknya di HP: kanan (sejajar judul), status (baris paling bawah), sisanya di tengah. Isi yang kosong nggak ikut tampil di HP. */
    if (i) { const v = k.v(x), kelas = [k.num && 'r', k.drop && 'drop', k.w && 'lebar-', k.pos && 'p-' + k.pos, k.xhp && 'hide', (v === '-' || v === '' || k.nihil?.(x)) && 'nihil'].filter(Boolean).join(' '); return td(v, `${kelas ? `class="${kelas}"` : ''} data-l="${esc(k.hp ?? k.l)}"`); }
    const isi = `<button type="button" class="cell" data-do="${esc(buka(x))}">${esc(k.v(x))}</button>${k.sub ? `<small>${k.sub(x)}</small>` : ''}`;
    return td(c.massal ? `<div class="pil"><input type="checkbox" class="cek" data-pilih="${id}:${esc(x.id)}" aria-label="Pilih ${esc(k.v(x))}" ${s.sel.has(x.id) ? 'checked' : ''}><div>${isi}</div></div>` : isi);
  }).join('')}</tr>`; });
  const pilihan = c.massal && s.sel.size ? `<div class="massal" role="group" aria-label="Tindakan buat yang dipilih"><b>${s.sel.size} dipilih</b>${c.massal.map(m => { const n = rows.filter(x => s.sel.has(x.id) && (!m.boleh || m.boleh(x))).length; return `<button type="button" class="btn ${m.c || ''}" data-do="lmassal:${id}:${m.k}" ${n ? '' : 'disabled'}>${m.l}${n && n < s.sel.size ? ` (${n})` : ''}</button>`; }).join('')}<button type="button" class="link" data-do="lbatal:${id}">Batal pilih</button></div>` : '';
  const tabelHtml = c.matriks
    ? `<div class="scroll scroll-matriks" tabindex="0" role="region" aria-label="Tabel matriks, bisa digeser ke samping dan ke bawah">${table(head, isi, 'matriks-tbl')}</div>`
    : table(head, isi, 'stackable');
  return pilihan + tabelHtml + `<div class="more"><span>${nf(show.length)} dari ${nf(rows.length)} ${c.satuan}</span>${!c.matriks && show.length < rows.length ? `<button type="button" class="link" data-do="lmore:${id}">Tampilkan lagi</button>` : !c.matriks && c.jauh?.lagi && ![1, 2].includes(s.q.trim().length) && sisaJauh(id) ? `<button type="button" class="link" data-do="ljauh:${id}">Muat yang lebih lama</button>` : ''}</div>`;
}
const gambarTabel = id => { const e = $('lt-' + id); if (e) e.innerHTML = tabelDaftar(id); };
const csvDaftar = id => { const kol = kolomDaftar(L[id]); return [kol.flatMap(k => k.sub ? [k.l, 'keterangan'] : [k.l]), ...baris(id).map(x => kol.flatMap(k => { const v = k.c ? k.c(x) : k.num && k.s ? k.s(x) : teks(k.sub ? esc(k.v(x)) : k.v(x)); return k.sub ? [v, teks(k.sub(x))] : [v]; }))]; };

/* ---------- Form ----------
   F[nama] = { judul, isi: [kolom], cek, simpan }. Kolom: k kunci, l label, t jenis, w wajib, o pilihan, p contoh isian, h keterangan.
   Jenis 'kaya' = teks berformat (kaya.js). File dengan multi dan kumpul bisa dipilih bertahap dan dibuang satu per satu. */
const BERKAS = {};
const kolomForm = (f, x) => (typeof f.isi === 'function' ? f.isi(x) : f.isi).filter(Boolean);
const nilaiForm = (c, x) => { const v = x?.[c.k] ?? (typeof c.d === 'function' ? c.d(x) : c.d) ?? ''; return c.t === 'date' && typeof v === 'number' ? iso(v) : c.t === 'time' ? String(v).replace('.', ':') : c.t === 'uang' && typeof v === 'number' ? nf(v) : c.t === 'angka' && typeof v === 'number' ? nf(v, String(v).split('.')[1]?.length || 0) : v; };
function kotakForm(c, x, key) {
  const id = 'fm-' + c.k, v = nilaiForm(c, x), wajib = c.w ? '<span class="wajib" aria-hidden="true"> wajib</span>' : '', ket = c.h ? `<p class="bantu" id="${id}-h">${c.h}</p>` : '', atr = `id="${id}" ${c.w ? 'aria-required="true"' : ''} ${c.h ? `aria-describedby="${id}-h"` : ''} ${c.p ? `placeholder="${esc(c.p)}"` : ''}`;
  if (c.t === 'judul') return `<h3 class="penuh">${c.l}</h3>`;
  if (c.gambar) return c.gambar(id, v, c);
  if (c.t === 'switch') return `<label class="switch ${c.s ? '' : 'penuh'}"><span>${c.l}${c.h ? `<small>${c.h}</small>` : ''}</span><input id="${id}" type="checkbox" role="switch" ${v ? 'checked' : ''}></label>`;
  if (c.t === 'file') { const l = (BERKAS[key + c.k] || []).map(f => f.name); return `<div class="penuh"><span class="label">${c.l}${wajib}</span><label class="unggah">${ic(c.icon || 'import')}<span><b>${l.length ? esc(l.length > 2 ? `${l[0]} dan ${l.length - 1} lainnya` : l.join(', ')) : c.ada ? 'Ganti filenya' : c.multi ? 'Pilih file' : 'Pilih satu file'}</b><small>${c.ada && !l.length ? 'Yang lama tetap dipakai kalau nggak diganti. ' : ''}${c.h || ''}</small></span><input type="file" id="${id}" data-berkas="${esc(key + c.k)}" accept="${c.accept || ''}" ${c.multi ? 'multiple' : ''} ${c.kumpul ? 'data-kumpul="1"' : ''} aria-label="${esc(teks(c.l))}"></label>${c.kumpul ? daftarBerkas(key + c.k) : ''}</div>`; }
  const isi = c.t === 'select' ? `<select class="in" ${atr}>${c.kosong ? `<option value="">${c.kosong}</option>` : ''}${opsi(typeof c.o === 'function' ? c.o(x) : c.o, v)}</select>`
    : c.t === 'kaya' ? kotakKaya(c, id, v) : c.t === 'area' ? `<textarea class="in" ${atr} rows="${c.r || 4}">${esc(v)}</textarea>`
      : `<input class="in" ${atr} type="${{ date: 'date', time: 'time', email: 'email', url: 'url', tel: 'tel', password: 'password' }[c.t] || 'text'}" ${['uang', 'angka'].includes(c.t) ? 'inputmode="decimal"' : ''} ${c.t === 'password' ? 'autocomplete="new-password"' : ''} ${c.max ? `maxlength="${c.max}"` : ''} value="${esc(v)}" autocomplete="off">`;
  return `<div class="${c.s ? '' : 'penuh'}"><label class="label" for="${id}">${c.l}${wajib}</label>${isi}${ket}</div>`;
}
/* Membaca dan memeriksa isian. Yang salah ditandai, diberi keterangan, dan langsung dituju. */
function bacaForm(f, x, key) {
  const v = {}, salah = [];
  for (const c of kolomForm(f, x)) {
    if (c.t === 'judul') continue;
    if (c.t === 'file') { v[c.k] = BERKAS[key + c.k] || []; const ext = (c.accept || '').split(',').filter(Boolean); if (c.w && !v[c.k].length) salah.push([c.k, 'Pilih filenya dulu']); else if (v[c.k].some(n => ext.length && !ext.some(e => n.name.toLowerCase().endsWith(e)))) salah.push([c.k, `Filenya harus ${ext.join(' atau ')}`]); continue; }
    const e = $('fm-' + c.k); if (!e) continue;
    if (c.t === 'switch') { v[c.k] = e.checked; continue; }
    const s = e.value.trim();
    if (c.w && !s) { salah.push([c.k, `${teks(c.l)} belum diisi`]); continue; }
    if (['uang', 'angka'].includes(c.t)) { v[c.k] = s ? keAngka(s) : null; if (s && !Number.isFinite(v[c.k])) salah.push([c.k, `${teks(c.l)} harus angka`]); else if (s && v[c.k] < (c.min ?? 0)) salah.push([c.k, `${teks(c.l)} paling kecil ${nf(c.min ?? 0)}`]); else if (s && c.maks != null && v[c.k] > c.maks) salah.push([c.k, `${teks(c.l)} paling besar ${nf(c.maks)}`]); else if (s && c.bulat && !Number.isInteger(v[c.k])) salah.push([c.k, `${teks(c.l)} harus bilangan bulat`]); continue; }
    if (c.t === 'date') { v[c.k] = s ? idx(s) : null; if (s && !Number.isFinite(v[c.k])) salah.push([c.k, 'Tanggalnya belum benar']); continue; }
    if (s && c.t === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s)) salah.push([c.k, 'Alamat emailnya belum benar']);
    if (s && c.t === 'url' && !/^https?:\/\/[^\s]+\.[^\s]+/.test(s)) salah.push([c.k, 'Linknya harus diawali https://']);
    if (s && c.pola && !c.pola[0].test(s)) salah.push([c.k, c.pola[1]]);
    v[c.k] = c.besar ? s.toUpperCase() : s;
  }
  const lain = !salah.length && f.cek?.(v, x); if (lain) salah.push(lain);
  return { v, salah };
}
function tandai(salah) {
  for (const e of all('[aria-invalid]', $('insp'))) e.removeAttribute('aria-invalid'); for (const e of all('.galat', $('insp'))) e.remove();
  for (const [k, p] of salah) { const e = $('fm-' + k); if (!e) continue; e.setAttribute('aria-invalid', 'true'); const g = document.createElement('p'); g.className = 'galat'; g.textContent = p; (e.closest('.unggah') || e).after(g); }
  toast(salah[0][1]); $('fm-' + salah[0][0])?.focus();
}
const cariBaris = (id, r) => L[id].data().find(x => x.id === r);
const pisah = (s, n = 2) => { const p = s.split(':'); return n > p.length ? p : [...p.slice(0, n - 1), p.slice(n - 1).join(':')]; };

/* Detail baris, form, dan konfirmasi hapus. Ketiganya memakai panel samping yang sama. */
DET.k = s => { const [id, r] = pisah(s), x = L[id] && (K(L[id].menu || id) || !(KEL[L[id].menu || id] || L[id].halaman)) && cariBaris(id, r); return x ? L[id].detail(x) : undefined; };
DET.form = s => {
  const [n, r = ''] = pisah(s), f = F[n]; if (!f) return; const x = r ? f.ambil(r) : null; if (r && !x) return;
  const key = `form:${s}:`;
  return { title: f.judul(x), body: `${f.pesan ? `<p class="say">${typeof f.pesan === 'function' ? f.pesan(x) : f.pesan}</p>` : ''}<div class="fields dua-">${kolomForm(f, x).map(c => kotakForm(c, x, key)).join('')}</div>`, foot: B('Batal', S.stack.length > 1 ? 'pop' : 'close') + B(typeof f.tombol === 'function' ? f.tombol(x) : f.tombol || 'Simpan', 'simpan:' + s, 'main'), lebar: f.lebar };
};
/* Tindakan yang susah dibalik atau sampai ke orang lain selalu lewat panel ini dulu */
const YAKIN = {};
DET.yakin = s => { const [n, r = ''] = pisah(s), y = YAKIN[n]?.(r); return y && { title: y.judul, body: `<p class="say">${y.isi}</p>${y.fakta ? facts(y.fakta) : ''}`, foot: B('Batal', S.stack.length > 1 ? 'pop' : 'close') + B(y.tombol, 'yakin:' + s, y.c || 'bad') }; };
/* Hapus satu atau banyak baris. ambil(ids) menghapus dari data. */
function bisaHapus(id, nama, akibat, ambil) {
  YAKIN['hapus.' + id] = r => { const l = r.split(',').map(i => cariBaris(id, i)).filter(Boolean); if (!l.length) return; const satu = L[id].kolom[0].v(l[0]); return { judul: l.length > 1 ? `Hapus ${l.length} ${nama}?` : `Hapus ${nama} ini?`, isi: `${l.length > 1 ? `<b>${esc(satu)}</b> dan ${l.length - 1} lainnya` : `<b>${esc(satu)}</b>`} ${akibat}`, tombol: l.length > 1 ? `Hapus ${l.length}` : 'Hapus', lakukan: () => { const ids = l.map(x => x.id); change(id + '.delete', { ids }, l.length > 1 ? `${l.length} ${nama} dihapus` : `${satu} dihapus`, KEL[L[id].halaman || L[id].menu || id]?.label || 'Data', () => { ambil(ids); }); } }; };
}
const tombolHapus = (id, x) => B('Hapus', `push:yakin:hapus.${id}:${x.id}`, 'bad');
const tombolUbah = (f, x, l = 'Ubah') => B(l, `push:form:${f}:${x.id}`, 'main');
const ubahBaris = (menu, r, o) => { const x = K(menu).rows.find(y => y.id === r); if (x) Object.assign(x, o); };
const buangBaris = menu => ids => { K(menu).rows = K(menu).rows.filter(x => !ids.includes(x.id)); };

Object.assign(ACT, {
  muat(ids) { for (const id of ids.split(',')) { delete S.muat[id]; muat(id, true); } render(true); },
  ltab(id, v) { Object.assign(lst(id), { tab: v, n: 12 }); lst(id).sel.clear(); const ke = L[id].tab.ke?.(v); if (ke && location.hash !== ke) pergi(ke); else render(true); if (L[id].jauh?.saring) cariJauh(id); },
  /* Angka di atas daftar: menyaring daftarnya, lalu menggulung ke sana */
  kelist(id, v) { S.l[id] = { ...kosongkan(), tab: v }; render(true); $('lt-' + id)?.closest('.sec')?.scrollIntoView?.({ block: 'start' }); },
  lsort(id, l) { const s = lst(id); if (s.sort === l) s.dir *= -1; else { s.sort = l; const k = L[id].kolom.find(k => k.l === l), v = L[id].data().map(k.s).find(x => x != null); s.dir = typeof v === 'string' ? 1 : -1; } gambarTabel(id); $('lt-' + id).querySelector(`[data-do="lsort:${id}:${l}"]`)?.focus({ preventScroll: true }); },
  lmore(id) { lst(id).n += 24; gambarTabel(id); },
  ljauh(id) { $('canvas').classList.add('is-busy'); const p = mintaJauh(id), w = wadahJauh(id); ambilJauh(id, { ...p, sebelum: sisaJauh(id) }).then(d => { catatSisa(w, p, d); tambahBaris(id, d.rows); lst(id).n += 24; gambarTabel(id); }).catch(e => toast(e.message)).finally(() => $('canvas').classList.remove('is-busy')); },
  naskah(id) { delete S.naskah[id]; $('insp').dataset.jaga = '1'; paintInsp(); },
  lreset(id) { S.l[id] = { ...kosongkan(), tab: L[id].tab ? L[id].tab.opsi()[0][0] : null }; render(true); $('lq-' + id)?.focus({ preventScroll: true }); },
  lbatal(id) { lst(id).sel.clear(); gambarTabel(id); },
  lmassal(id, k) { const m = L[id].massal.find(x => x.k === k), l = baris(id).filter(x => lst(id).sel.has(x.id) && (!m.boleh || m.boleh(x))); if (l.length) m.lakukan(l); },
  bagian(id, b) { const ke = `#kelola-${id}-${b}`; if (location.hash === ke) { closeD(); render(true); } else pergi(ke); },
  kel(n, r) { AKSI[n](r); },
  yakin(n, r) { YAKIN[n](r)?.lakukan(); },
  simpan(n, r = '') {
    const f = F[n], x = r ? f.ambil(r) : null, key = `form:${r ? n + ':' + r : n}:`, { v, salah } = bacaForm(f, x, key);
    if (salah.length) return tandai(salah);
    const o = f.simpan(v, x), berkas = Object.keys(BERKAS).filter(k => k.startsWith(key));
    /* File yang nggak dipilih nggak ikut dikirim, supaya cover atau logo lama nggak kosong */
    const data = o && { ...(o.data ?? v) }; for (const c of kolomForm(f, x)) if (o && c.t === 'file' && !data[c.k]?.length) delete data[c.k];
    if (o) change(o.nama, data, o.pesan, o.jenis || 'Data', o.fn).then(ok => { if (ok) for (const k of berkas) delete BERKAS[k]; });
  },
});
/* Kotak cari, saringan, centang, dan pilihan file ditangani di satu tempat buat semua menu */
document.addEventListener('input', e => { const id = e.target.dataset?.cari; if (id) { Object.assign(lst(id), { q: e.target.value, n: 12 }); hitungTab(id); gambarTabel(id); if (L[id].jauh) cariJauh(id); } });
/* Daftar yang terlalu panjang buat dikirim sekaligus (berita, lapkeu, log): yang belum ada di layar dicari di server, lalu ditambahkan.
   jauh = { lagi: ada tombol muat yang lebih lama, saring: saringan dan statusnya ikut dicari di server (tab = nama statusnya di server),
   wadah: tempat { rows, batas } kalau bukan di K(id), tambah: isi permintaan yang selalu ikut }.
   minta: isi permintaannya disusun sendiri, layar: nama halamannya kalau beda dari nama menunya.
   batas = lanjutan daftar tanpa pencarian. Tiap pencarian dan saringan punya lanjutannya sendiri di lanjut. */
const wadahJauh = id => L[id].jauh.wadah ? L[id].jauh.wadah() : K(L[id].menu || id);
const ambilJauh = (id, p) => API.menu(L[id].menu || id, { ...L[id].jauh.tambah, ...p });
function mintaJauh(id) {
  const c = L[id], s = lst(id), q = s.q.trim(), t = isiDaftar(id), p = q.length > 2 ? { q } : {};
  if (c.jauh.minta) return c.jauh.minta(p, s, t);
  if (c.jauh.saring) { for (const [k, v] of Object.entries(s.f)) if (v) p[k] = v; if (c.jauh.tab && t !== 'semua') p[c.jauh.tab] = t; }
  return p;
}
const kunciJauh = p => new URLSearchParams(p).toString();
const sisaJauh = id => { const w = wadahJauh(id), k = kunciJauh(mintaJauh(id)); return k ? w?.lanjut?.[k] : w?.batas; };
const catatSisa = (w, p, d) => { const k = kunciJauh(p); if (k) (w.lanjut ||= {})[k] = d.batas; else w.batas = d.batas; };
const tambahBaris = (id, rows) => { const d = wadahJauh(id), ada = new Set(d.rows.map(x => x.id)); d.rows = [...d.rows, ...rows.filter(x => !ada.has(x.id))].sort((a, b) => b.day - a.day || String(b.jam).localeCompare(String(a.jam)) || b.id - a.id); };
let jedaCari;
function cariJauh(id) {
  clearTimeout(jedaCari); const p = mintaJauh(id), k = kunciJauh(p), w = wadahJauh(id); if (!w) return;
  if (!k || (w.lanjut && k in w.lanjut)) { if (w.sibuk) { w.sibuk = false; gambarTabel(id); } return; }
  const selesai = () => { w.sibuk = false; if (S.tab === (L[id].jauh.layar || L[id].menu || id) && kunciJauh(mintaJauh(id)) === k) { hitungTab(id); gambarTabel(id); } };
  w.sibuk = true; gambarTabel(id); jedaCari = setTimeout(() => ambilJauh(id, p).then(d => { if (wadahJauh(id) !== w) return; catatSisa(w, p, d); tambahBaris(id, d.rows); selesai(); }).catch(e => { selesai(); toast(e.message); }), p.q ? 350 : 0);
}
document.addEventListener('change', e => {
  const t = e.target, d = t.dataset || {};
  if (d.ke != null) return lakukan(t.value);
  if (d.saring) { const [id, k] = d.saring.split(':'); Object.assign(lst(id), { n: 12 }).f[k] = t.value; hitungTab(id); gambarTabel(id); if (L[id].jauh?.saring) cariJauh(id); }
  if (d.pilih) { const [id, r] = pisah(d.pilih), s = lst(id).sel; t.checked ? s.add(r) : s.delete(r); gambarTabel(id); all('[data-pilih]', $('lt-' + id)).find(x => x.dataset.pilih === d.pilih)?.focus({ preventScroll: true }); }
  if (d.semua) { const s = lst(d.semua), l = baris(d.semua).slice(0, s.n); for (const x of l) t.checked ? s.sel.add(x.id) : s.sel.delete(x.id); gambarTabel(d.semua); $('lt-' + d.semua).querySelector('[data-semua]')?.focus({ preventScroll: true }); }
  if (d.berkas) { BERKAS[d.berkas] = [...(d.kumpul ? BERKAS[d.berkas] || [] : []), ...t.files]; const y = scrollY; $('insp').dataset.jaga = '1'; tahan(); paintInsp(); scrollTo(0, y); $(t.id)?.focus({ preventScroll: true }); }
});
function hitungTab(id) {
  const c = L[id]; if (!c.tab || c.tab.luar) return; const hit = saringan(id, { tab: false }), sel = $('pl-st-' + id);
  for (const [v, l] of c.tab.opsi()) {
    const n = nf(hit.filter(x => c.tab.cocok(x, v)).length), kunci = `ltab:${id}:${v}`;
    if (sel) { const o = [...sel.options].find(o => o.value === kunci); if (o) o.textContent = `${l} (${n})`; } else { const b = all('[data-do]', $('canvas')).find(e => e.dataset.do === kunci)?.querySelector('b'); if (b) b.textContent = n; }
  }
}
const cbg = f => ({ cocok: (x, v) => v === 'semua' || f(x) === v });
