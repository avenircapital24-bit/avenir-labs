/* ================= Data Makro: isi banyak seri sekaligus =================
   Satu halaman buat semua seri, dan tempel banyak baris. Dua-duanya lewat pratinjau yang sama, dan server memeriksa ulang waktu disimpan.
   Yang sudah diketik disimpan di S.mki, jadi nggak hilang waktu halamannya digambar ulang. */
const mkIsi = () => S.mki ||= { b: {}, tgl: '', sumber: '', tautan: '' };
const MK_PASAR = ['gold', 'silver', 'copper', 'eurusd', 'usdjpy', 'btcusd', 'kre', 'bizd', 'bkln'];
const mkGrup = x => x.per === 'daily' ? x.id.startsWith('idx_') ? 'Indeks saham dunia, harian' : MK_PASAR.includes(x.id) ? 'Komoditas, valas, dan aset lain, harian' : `${x.wilayah === 'domestik' ? 'Domestik' : 'Global'}, harian` : `${x.wilayah === 'domestik' ? 'Domestik' : 'Global'}, mingguan sampai kuartalan`;
const mkPakaiTanggal = x => ['daily', 'weekly'].includes(x.per) || x.sendiri;
const mkContohPer = x => mkPakaiTanggal(x) ? '30/12/2026' : x.per === 'quarterly' ? '3Q26' : 'Nov 2026';

/* Angka gaya Indonesia dan gaya Inggris dua-duanya diterima. Yang bisa dibaca dua cara dipilih dari batas wajar serinya, kalau tetap ragu ditolak. */
function mkAngka(s, batas) {
  s = String(s ?? '').trim().replace(/[\u2212\u2013]/g, '-').replace(/\s|%/g, '').replace(/^(rp|us\$|\$)/i, '');
  if (!/^[+-]?\d[\d.,]*$/.test(s)) return { galat: 'Nilainya belum terbaca.' };
  const tanda = [...s].filter(c => c === '.' || c === ','), jenis = new Set(tanda), jadi = d => Number(s.replace(/[.,]/g, (c, i) => i === d ? '.' : ''));
  const ribuan = t => /^[+-]?\d{1,3}([.,]\d{3})+$/.test(t);
  if (!tanda.length) return { v: Number(s) };
  if (jenis.size === 2) { const d = Math.max(s.lastIndexOf('.'), s.lastIndexOf(',')); return s.indexOf(s[d]) === d && ribuan(s.slice(0, d)) ? { v: jadi(d) } : { galat: 'Titik dan komanya belum terbaca.' }; }
  if (tanda.length > 1) return ribuan(s) ? { v: jadi(-1) } : { galat: 'Titik dan komanya belum terbaca.' };
  const d = s.indexOf(tanda[0]); if (!ribuan(s) || /^[+-]?0/.test(s)) return { v: jadi(d) };
  const bisa = [jadi(d), jadi(-1)].filter(v => !batas || (v >= batas[0] && v <= batas[1]));
  return bisa.length === 1 ? { v: bisa[0] } : { galat: bisa.length ? `Bisa dibaca ${nf(bisa[0], 3)} atau ${nf(bisa[1])}. Tulis tanpa tanda ribuan.` : 'Nilainya di luar batas wajar serinya.' };
}
/* Tanggal jadi 2026-12-30. Hari selalu di depan bulan, kecuali kalau tahunnya yang di depan. */
function mkTanggal(s) {
  const l = String(s ?? '').trim().toLowerCase(); let m, y, b, d;
  if ((m = l.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/))) [, y, b, d] = m; else if ((m = l.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4}|\d{2})$/))) [, d, b, y] = m;
  else if ((m = l.match(/^(\d{1,2})[ -]([a-z]+)[ -](\d{4}|\d{2})$/))) { const k = m[2].slice(0, 3), i = MK_BULAN.indexOf(k); d = m[1]; y = m[3]; b = (i >= 0 ? i : MK_LAIN[k] ?? -1) + 1; } else return null;
  y = String(y).length === 2 ? 2000 + +y : +y; const t = new Date(Date.UTC(y, b - 1, +d));
  return t.getUTCFullYear() === y && t.getUTCMonth() === b - 1 && t.getUTCDate() === +d ? t.toISOString().slice(0, 10) : null;
}
/* Yang dikirim ke server: tanggal, atau hari terakhir periodenya */
function mkPer(x, s) {
  if (mkPakaiTanggal(x)) return mkTanggal(s);
  const a = mkAkhir(x, s); return a == null ? null : iso(a);
}
const mkSederhana = s => String(s ?? '').toLowerCase().replace(/&/g, 'dan').replace(/\btahun\b|\bthn\b/g, 'y').replace(/[^a-z0-9]/g, '');
function mkKamus(seri) {
  const k = new Map(), ganda = new Set(), tambah = (n, x) => { n = mkSederhana(n); if (!n) return; if (k.has(n) && k.get(n) !== x) ganda.add(n); else k.set(n, x); };
  for (const x of seri) { tambah(x.id, x); tambah(x.nama, x); if (x.id.startsWith('idx_')) tambah(x.id.slice(4), x); tambah(x.nama.replace(/\s*\([^)]*\)/g, ''), x); }
  for (const n of ganda) if (!seri.some(x => mkSederhana(x.id) === n)) k.delete(n); else k.set(n, seri.find(x => mkSederhana(x.id) === n));
  return s => k.get(mkSederhana(s));
}
/* Satu baris: seri, tanggal, nilai, sumber, tautan, catatan. Kolom yang diawali http dibaca sebagai tautan di mana pun letaknya sesudah sumber. Pemisahnya tab, titik koma, atau garis tegak. Koma cuma kalau kolomnya jelas. */
function mkBacaTempel(teks_, seri, sumber = '', tautan = '') {
  const cari = mkKamus(seri), hasil = [];
  String(teks_).split(/\r?\n/).forEach((l, i) => {
    if (!l.trim()) return;
    const p = ['\t', ';', '|'].find(c => l.includes(c)) || ',', k = l.split(p).map(s => s.trim().replace(/^"(.*)"$/, '$1')); if (p === '|' && k[0] === '') k.shift();
    if (!hasil.length && /^(seri|kode|kunci|nama|series)/i.test(k[0]) && !cari(k[0])) return;
    if (/^[-:|\s]+$/.test(l)) return;
    const b = { no: i + 1, asal: l.trim() }, tolak = pesan => hasil.push({ ...b, st: 'tolak', pesan });
    if (p === ',' && (k.length < 3 || /^[\d.]+$/.test(k[3] || ''))) return tolak('Kolomnya belum terbaca. Pisahkan pakai titik koma atau tab.');
    if (k.length < 3) return tolak('Kolomnya kurang. Urutannya seri, tanggal, nilai, sumber.');
    const x = cari(k[0]); if (!x) return tolak('Serinya nggak dikenal. Pakai nama atau kunci seri di halaman ini.');
    const sisa = k.slice(3), t = sisa.findIndex(s => /^https?:/i.test(s)), url = t < 0 ? tautan : sisa.splice(t, 1)[0];
    hasil.push(mkSusun(x, k[1], k[2], sisa[0] || sumber, sisa.slice(1).filter(Boolean).join(' '), b, url));
  });
  return hasil;
}
function mkSusun(x, tanggal, nilai, sumber, catatan, b = {}, tautan = '') {
  const y = { ...b, id: x.id, nama: x.nama, satuan: x.satuan, sumber: String(sumber || '').trim(), tautan: String(tautan || '').trim(), catatan: String(catatan || '').trim() }, tolak = pesan => ({ ...y, st: 'tolak', pesan }), a = mkAngka(nilai, x.batas), per = mkPer(x, tanggal);
  if (per == null) return tolak(String(tanggal || '').trim() ? `${mkPakaiTanggal(x) ? 'Tanggal' : 'Periode'}nya belum terbaca. Tulis seperti ${mkContohPer(x)}.` : `${mkPakaiTanggal(x) ? 'Tanggal' : 'Periode'}nya belum diisi.`);
  if (a.galat) return tolak(a.galat);
  if (!y.sumber) return tolak('Sumbernya belum diisi.');
  if (mkTautan(y.tautan)) return tolak(mkTautan(y.tautan) + '.');
  return y.sumber.length > 120 ? tolak('Sumbernya kepanjangan, paling banyak 120 huruf.') : { ...y, per, nilai: a.v };
}

/* ---------- Halaman ---------- */
function mkHalamanIsi(d) {
  const s = mkIsi(), kini = new Map([...d.manual, ...d.harian].map(x => [x.id, x])); let lalu;
  const kotak = (x, k, o) => `<input class="in" type="text" id="mki-${x.id}-${k}" data-mki="${esc(x.id)}:${k}" value="${esc(s.b[x.id]?.[k] || '')}" autocomplete="off" aria-label="${o.l} ${esc(x.nama)}" placeholder="${esc(o.p)}" ${k === 'n' ? 'inputmode="decimal"' : k === 'u' ? 'inputmode="url" style="margin-top:6px"' : ''} maxlength="${k === 'u' ? 500 : 120}">`;
  const isi_ = d.seri.map(x => {
    const g = mkGrup(x), y = kini.get(x.id), kepala = g === lalu ? '' : `<tr class="grup"><th colspan="4" scope="colgroup"><span>${g}</span></th></tr>`; lalu = g;
    const akhir = y && y.status !== 'kosong' ? `Terakhir ${mkNilai(y.nilai, x.satuan)}, ${y.per !== 'daily' && y.periode ? esc(y.periode) : y.day == null ? '-' : thn(y.day)}, ${esc(y.sumber || '-')}` : x.satuan ? `Dalam ${esc(x.satuan)}` : '';
    return kepala + `<tr>${td(`<b>${esc(x.nama)}</b><small>${akhir}</small>`)}${td(kotak(x, 'n', { l: 'Nilai', p: 'Nilai' }), 'class="lebar-" data-l=""')}${td(kotak(x, 't', { l: mkPakaiTanggal(x) ? 'Tanggal' : 'Periode', p: x.per === 'daily' ? 'Ikut tanggal di atas' : mkContohPer(x) }), 'class="lebar-" data-l=""')}${td(kotak(x, 's', { l: 'Sumber', p: 'Ikut sumber di atas' }) + kotak(x, 'u', { l: 'Tautan sumber', p: 'Ikut tautan di atas' }), 'class="lebar-" data-l=""')}</tr>`;
  });
  return grid(polos(`<p class="bantu" style="margin:0 0 12px">Isi yang ada angkanya saja, sisanya dibiarkan kosong. Belum ada yang tersimpan sebelum pratinjaunya disetujui. Angka yang diisi di sini nggak akan ditimpa penarik otomatis.</p>
    <div class="fields dua-" style="margin-bottom:14px"><div><label class="label" for="mki-tgl">Tanggal data harian</label><input class="in" type="date" id="mki-tgl" data-mki=":tgl" value="${esc(s.tgl)}" max="${iso(T)}"></div><div><label class="label" for="mki-sumber">Sumber</label><input class="in" type="text" id="mki-sumber" data-mki=":sumber" value="${esc(s.sumber)}" maxlength="120" placeholder="Nama penerbitnya" autocomplete="off"></div><div><label class="label" for="mki-tautan">Tautan sumber</label><input class="in" type="url" id="mki-tautan" data-mki=":tautan" value="${esc(s.tautan || '')}" maxlength="500" placeholder="https://" autocomplete="off"></div></div>
    ${table([['Seri'], ['Nilai'], ['Tanggal atau periode'], ['Sumber dan tautan']], isi_, 'stackable')}
    <div class="alat" style="margin-top:14px">${B('Periksa isian', 'mkperiksa', 'main')}${B('Kosongkan', 'mkkosong')}</div>`));
}
function mkKumpul() {
  const s = mkIsi(), hasil = [];
  for (const x of mkD().seri || []) { const b = s.b[x.id]; if (!b?.n?.trim()) continue; hasil.push(mkSusun(x, b.t?.trim() || (x.per === 'daily' ? s.tgl : ''), b.n, b.s?.trim() || s.sumber, '', { dari: 'isi' }, b.u?.trim() || s.tautan)); }
  return hasil;
}
document.addEventListener('input', e => { const m = e.target.dataset?.mki; if (m == null) return; const [id, k] = m.split(':'), s = mkIsi(); if (!id) s[k] = e.target.value; else (s.b[id] ||= {})[k] = e.target.value; });

/* ---------- Pratinjau ---------- */
const mkPerlu = x => x.st === 'otomatis' || (x.st !== 'tolak' && x.st !== 'sama' && x.loncat);
const mkIkut = l => l.filter(x => ['baru', 'ganti', 'otomatis'].includes(x.st) && (!mkPerlu(x) || x.yakin));
async function mkPratinjau(l, asal) {
  const maks = mkD().maksIsian || 150, cek = l.filter(x => x.st !== 'tolak');
  if (!l.length) return toast('Belum ada angka yang diisi');
  if (cek.length > maks) return toast(`Paling banyak ${maks} baris sekali simpan. Bagi dua dulu.`);
  let h = []; $('canvas').classList.add('is-busy');
  try { if (cek.length) h = Object.values((await API.menu('makro', { periksa: cek.map(x => `${x.id}*${x.per}*${x.nilai}`).join('*') })).periksa); } catch (e) { return toast(e.message, () => mkPratinjau(l, asal), 'Coba lagi'); } finally { $('canvas').classList.remove('is-busy'); }
  let i = 0; S.mkp = { asal, l: l.map(x => x.st === 'tolak' ? x : { ...x, ...h[i++], yakin: false }) };
  openD('mkpratinjau', 'x', asal === 'tempel');
}
const mkCatatanBaris = x => {
  if (x.st === 'tolak') return `<b class="down">Ditolak.</b> ${esc(x.pesan)}`;
  if (x.st === 'sama') return '<span class="mt">Sudah sama, dilewati</span>';
  const p = []; if (x.st === 'baru') p.push('Tanggal baru'); if (x.st === 'ganti') p.push(`Mengganti isian tangan ${mkNilai(x.lama, x.satuan)}`); if (x.st === 'otomatis') p.push(`<b class="warn">Sudah ada ${mkNilai(x.lama, x.satuan)} dari ${esc(x.sumberLama || 'sumber lain')}, bukan isian tangan</b>`);
  if (x.loncat) p.push(`<b class="warn">Jauh dari ${mkNilai(x.banding, x.satuan)} per ${thn(idx(x.bandingPer))}, cek lagi</b>`); else if (x.banding == null) p.push('belum ada pembandingnya');
  return p.join('. ');
};
DET.mkpratinjau = () => {
  const p = S.mkp; if (!p) return; const ikut = mkIkut(p.l), n = f => p.l.filter(f).length, tolak = n(x => x.st === 'tolak'), perlu = n(mkPerlu), sama = n(x => x.st === 'sama'), urut = [...p.l.keys()].sort((a, b) => { const u = x => x.st === 'tolak' ? 0 : mkPerlu(x) ? 1 : x.st === 'sama' ? 3 : 2; return u(p.l[a]) - u(p.l[b]) || a - b; });
  const baris_ = urut.map(i => { const x = p.l[i], nama = x.nama || x.asal || x.id; return `<tr>${td(`${mkPerlu(x) ? `<label class="pil"><input type="checkbox" class="cek" data-mkyakin="${i}" ${x.yakin ? 'checked' : ''} aria-label="Tetap pakai ${esc(nama)}"><span><b>${esc(nama)}</b></span></label>` : `<b>${esc(nama)}</b>`}<small>${x.no ? `Baris ${x.no}. ` : ''}${x.sumber ? esc(x.sumber) : ''}${mkBuka(x.tautan) ? `. ${mkBuka(x.tautan)}` : ''}</small>`)}${td(x.nilai == null ? '-' : `<b>${mkNilai(x.nilai, x.satuan)}</b>`, 'class="r p-kanan" data-l="Nilai"')}${td(x.periode ? esc(/^\d{4}-/.test(x.periode) ? thn(idx(x.per)) : x.periode) : '-', 'data-l=""')}${td(mkCatatanBaris(x), 'class="p-status"')}</tr>`; });
  return { title: 'Pratinjau, belum disimpan', lebar: true, body: `<p class="say">${ikut.length ? `<b>${ikut.length} angka</b> akan langsung tampil di Dashboard Makro.` : 'Belum ada yang bisa disimpan.'}${perlu ? ` ${perlu} baris perlu dicentang dulu kalau memang benar.` : ''}${tolak ? ` ${tolak} baris ditolak dan nggak ikut disimpan.` : ''}${sama ? ` ${sama} baris dilewati karena sudah sama.` : ''}</p>${table([['Seri'], ['Nilai', 1], ['Tanggal'], ['Keterangan']], baris_, 'stackable')}`,
    foot: B('Kembali', S.stack.length > 1 ? 'pop' : 'close') + (ikut.length ? B(`Simpan ${ikut.length} angka`, 'mksimpan', 'main') : '') };
};
document.addEventListener('change', e => { const i = e.target.dataset?.mkyakin; if (i == null || !S.mkp) return; S.mkp.l[+i].yakin = e.target.checked; $('insp').dataset.jaga = '1'; paintInsp(); $('insp').querySelector(`[data-mkyakin="${i}"]`)?.focus({ preventScroll: true }); });

F.mktempel = {
  judul: () => 'Tempel banyak baris', ambil: () => null, tombol: 'Periksa dulu', lebar: true,
  pesan: 'Satu baris satu angka: seri; tanggal; nilai; sumber; tautan; catatan. Bisa disalin langsung dari Excel atau Google Sheets. Serinya boleh pakai nama atau kuncinya, misalnya SBN 1 Tahun atau sbn_1y.',
  isi: () => [{ k: 'teks', l: 'Barisnya', t: 'area', r: 14, w: 1, p: 'sbn_1y; 30/12/2026; 7,67; Nama penerbit; https://...\nKOSPI; 30/12/2026; 5246,43; Nama penerbit; https://...\nInflasi (IHK YoY); Nov 2026; 3,01; BPS; https://...' }, { k: 'sumber', l: 'Sumber', max: 120, p: 'Nama penerbitnya', h: 'Dipakai buat baris yang nggak menulis sumbernya' }, { k: 'tautan', l: 'Tautan sumber', max: 500, p: 'https://', h: 'Dipakai buat baris yang nggak menulis tautannya' }],
  simpan: v => { mkPratinjau(mkBacaTempel(v.teks, mkD().seri || [], v.sumber, v.tautan), 'tempel'); },
};
Object.assign(ACT, {
  mkperiksa() { mkPratinjau(mkKumpul(), 'isi'); },
  mkkosong() { S.mki = null; render(true); },
  mksimpan() {
    const p = S.mkp, l = p && mkIkut(p.l); if (!l?.length) return;
    const baris_ = l.map(x => ({ id: x.id, per: x.per, nilai: x.nilai, sumber: x.sumber, tautan: x.tautan, catatan: x.catatan || null, yakin: !!x.yakin }));
    change('makro.banyak', { baris: baris_ }, `${l.length} angka makro disimpan`, 'Data', () => { S.mk = {}; if (p.asal === 'tempel') delete DRAF['form:mktempel']; else for (const x of l) delete S.mki?.b[x.id]; S.mkp = null; });
  },
});
