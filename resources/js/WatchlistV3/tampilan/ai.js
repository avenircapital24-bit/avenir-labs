// Tab AI Screener: kriteria bahasa bebas, skor model, saham berpola mirip, dan Analis AI milik situs.
import { deret } from '../deret.js';
import { esc, num, pct, rp, tgl, tglPanjang, uang } from '../format.js';
import { angka, batang, catatan, csv, emiten, kosong, nada, persen, pilihan, saklar, strip, tabel, unduh } from './alat.js';
import { gambar, garisKecil } from './grafik.js';
import { F, PRESETS, SECTORS, buatKriteria, format, ops, uniqueRules, validRule } from './kriteria.js';

const SIMPAN = 'avenir.ai-screener.saved.v1', UKURAN = 20;
const URUT = { ai_prob: 'Skor AI', anomaly: 'Anomali', traded_value: 'Nilai transaksi', market_cap: 'Kapitalisasi', pe: 'P/E terendah', roe: 'ROE tertinggi', profit_growth_ttm: 'Pertumbuhan laba TTM', volume_ratio: 'Lonjakan volume', rsi14: 'RSI terendah', konsensus: 'Skor konsensus', return20: 'Return 20 sesi', high63_gap: 'Terdekat ke tertinggi 63 sesi', volatility20: 'Volatilitas terendah', symbol: 'Kode A sampai Z' };
const NAIK = ['pe', 'symbol', 'volatility20', 'rsi14'];
const KEPALA = { price: 'Harga', change_pct: '1 hari', pe: 'P/E', roe: 'ROE', volume_ratio: 'Volume/20D', frequency_ratio: 'Frekuensi/20D', traded_value: 'Nilai transaksi', ai_prob: 'Skor AI', anomaly: 'Anomali', rsi14: 'RSI', konsensus: 'Konsensus', volatility20: 'Volatilitas 20D', high63_gap: 'Dari tertinggi', low63_gap: 'Dari terendah', bidoffer: 'Bid/offer', ma20_gap: 'vs MA20', ma60_gap: 'vs MA60', ma_trend: 'MA20/60', return5: 'Return 5D', return20: 'Return 20D', return63: 'Return 63D', obv_delta20: 'OBV 20D', ad_delta20: 'A/D 20D', foreign_net5_shares: 'Asing 5D', foreign_net20_shares: 'Asing 20D', foreign_pct5: 'Asing/volume 5D', profit_growth_ttm: 'Laba TTM', profit_growth: 'Laba YoY', revenue_growth: 'Pendapatan YoY', npm_ttm: 'NPM', range63: 'Rentang 63D', lots_per_trade: 'Lot/transaksi', lot_ratio: 'Lot vs 20D' };
const BERWARNA = new Set(['change_pct', 'return5', 'return20', 'return63', 'ma20_gap', 'ma60_gap', 'ma_trend', 'foreign_pct5', 'bidoffer', 'profit_growth', 'profit_growth_ttm', 'revenue_growth']);
const KE_ANALIS = ['symbol', 'name', 'sector', 'price', 'change_pct', 'ai_prob', 'anomaly', 'pe', 'pbv', 'roe', 'npm_ttm', 'profit_growth_ttm', 'revenue_growth', 'traded_value', 'volume_ratio', 'rsi14', 'konsensus', 'ma20_gap', 'return20', 'foreign_pct5'];
const median = a => { const v = a.filter(Number.isFinite).sort((x, y) => x - y), m = v.length >> 1; return !v.length ? null : v.length % 2 ? v[m] : (v[m - 1] + v[m]) / 2; };
const dasar = (k, r) => ['pe', 'pbv', 'roe'].includes(k) ? `rasio per ${r.ratio_period ? tgl(r.ratio_period) : '–'}` : k.includes('growth') || k === 'npm_ttm' || k === 'der' ? `laporan ${r.report_period || '–'}` : '';

export function buatAi(ctx) {
  let host, D, K, simpanan = [], obrolan = [], sibuk = false;
  const st = { rules: [], rows: [], errors: [], notes: [], query: '', cari: '', urut: 'ai_prob', arah: -1, hal: 0 }, $ = s => host.querySelector(s);
  const persentil = (k, v) => { const a = D.stocks.map(r => r[k]).filter(Number.isFinite); return Math.round(100 * a.filter(x => x < v).length / a.length); };

  function kerangka() {
    const M = D.model;
    host.innerHTML = `<div class="wl-bar"><p>${num(D.stocks.length, 0)} saham, penutupan <b>${tglPanjang(D.as_of)}</b></p></div>
      <section class="wl-kartu wl-tulis"><label for="wlTanya">Mau cari saham seperti apa?</label><textarea id="wlTanya" maxlength="700" rows="2" spellcheck="false" placeholder="Contoh: PE di bawah 15, ROE di atas 15%, nilai transaksi minimal 100 juta"></textarea>
        <div class="wl-aksi"><button type="button" class="wl-tombol utama" data-a="jalan">Jalankan screener</button><small>Ctrl atau ⌘ + Enter</small></div>
        <div class="wl-contoh" aria-label="Contoh kriteria">${PRESETS.map((p, i) => `<button type="button" data-contoh="${i}" title="${esc(p.query)}">${esc(p.name)}</button>`).join('')}</div><div data-simpanan></div></section>
      ${ctx.analisAi ? `<section class="wl-kartu" data-analis><header><div><h3>Analis AI</h3></div><span>Menjawab dari data di halaman ini</span></header><div class="wl-obrolan" data-log role="log" aria-live="polite"></div>
        <div class="wl-tanya"><textarea rows="1" maxlength="1200" aria-label="Pertanyaan untuk Analis AI" placeholder="Contoh: sektor mana yang paling kuat hari ini?" data-tanya></textarea><button type="button" class="wl-tombol" data-a="tanya">Tanya</button></div></section>` : ''}
      ${M ? `<section class="wl-kartu"><header><div><h3>Mesin AI</h3></div><button type="button" class="wl-tautan" data-a="model">Detail model</button></header><p class="wl-rekam">Peluang saham mengungguli median pasar dalam 5 sesi, dilatih dari ${num(M.sampel, 0)} contoh.</p>
        ${strip([angka('Akurasi uji (AUC)', num(M.uji.auc, 3), `0,5 = acak, ${M.uji.sesi} sesi uji`), angka('20 skor teratas tiap hari', num(100 * M.uji.atas20, 1) + '%', `mengungguli pasar, acak ${num(100 * M.uji.dasar, 1)}%`, M.uji.atas20 > M.uji.dasar ? 'naik' : 'turun'), angka('Median return 5 sesi', pct(100 * M.uji.medianAtas, 2), `20 teratas, semua saham ${pct(100 * M.uji.medianSemua, 2)}`)])}
        <p class="wl-sub">Skor AI tertinggi</p><div class="wl-contoh">${D.stocks.filter(r => r.ai_prob != null).sort((a, b) => b.ai_prob - a.ai_prob).slice(0, 10).map(r => `<button type="button" data-rinci="${r.symbol}"><b>${r.symbol}</b> ${num(r.ai_prob, 0)}</button>`).join('')}</div></section>` : catatan('Skor AI belum bisa dihitung karena riwayat harga di database belum cukup.')}
      <section class="wl-kartu"><header><div><h3 data-judulfilter>Filter yang digunakan</h3></div><span>Semua syarat harus terpenuhi</span></header><div class="wl-filter" data-filter></div><div data-umpan role="status" aria-live="polite"></div></section>
      <div data-metrik></div><div data-profil></div>
      <section class="wl-kartu"><header><div><h3>Hasil screening</h3></div><span data-jumlah></span></header><div class="wl-alat"><input type="search" placeholder="Cari kode atau nama" aria-label="Cari kode atau nama pada hasil" data-cari><select aria-label="Urutkan hasil" data-urut>${pilihan(Object.entries(URUT), st.urut)}</select><button type="button" class="wl-tombol" data-a="simpan">Simpan kriteria</button><button type="button" class="wl-tombol" data-a="csv">Unduh CSV</button></div><div data-hasil></div></section>
      ${catatan('Data yang tidak tersedia tidak dianggap nol dan tidak bisa meloloskan saham. Skor AI adalah peluang historis, bukan kepastian atau rekomendasi.')}`;
  }

  /* ---------- menjalankan kriteria ---------- */
  function jalan(rules) {
    const q = $('#wlTanya').value.trim(), h = rules ? { rules: uniqueRules(rules), notes: [], errors: rules.length ? [] : ['Tambahkan minimal satu filter.'] } : K.parse(q);
    for (const r of h.rules) if (D.coverage[r.key] === 0 && !h.errors.some(e => e.includes(F[r.key].label))) h.errors.push(`Data ${F[r.key].label} belum tersedia di database.`);
    Object.assign(st, h, { query: q, hal: 0, rows: h.errors.length ? [] : D.stocks.filter(s => h.rules.every(r => K.matches(s, r))) });
    $('[data-judulfilter]').textContent = h.errors.length ? 'Kriteria perlu diperjelas' : 'Filter yang digunakan';
    $('[data-filter]').innerHTML = st.rules.map((r, i) => `<span><button type="button" data-ubah="${i}" title="Ubah filter">${esc(K.ruleLabel(r))}</button><button type="button" data-hapus="${i}" aria-label="Hapus filter ${esc(K.ruleLabel(r))}">×</button></span>`).join('') + '<button type="button" class="wl-tombol" data-a="tambah">Tambah filter</button>';
    $('[data-umpan]').innerHTML = h.errors.length ? catatan(h.errors.map(esc).join('<br>'), 'galat') : h.notes.length ? catatan(h.notes.map(esc).join(' ')) : '';
    const lengkap = D.stocks.filter(s => st.rules.every(r => r.key === 'similar' || s[r.key] != null)).length;
    $('[data-metrik]').innerHTML = h.errors.length ? '' : strip([angka('Data kriteria lengkap', num(lengkap, 0), D.stocks.length - lengkap ? `${num(D.stocks.length - lengkap, 0)} saham kekurangan data` : 'semua saham'), angka('Memenuhi semua filter', num(st.rows.length, 0), `${st.rules.length} syarat diterapkan`, 'naik')]);
    profil(); hasil();
  }
  const ulang = () => { st.rules = uniqueRules(st.rules); $('#wlTanya').value = st.rules.map(K.ruleQuery).join(', '); jalan(st.rules); };

  function profil() {
    const R = st.rows, el = $('[data-profil]');
    if (!R.length) { el.innerHTML = ''; return; }
    const pasar = D.stocks.filter(r => r.traded_value >= 1e8), sektor = {};
    for (const r of R) { const k = SECTORS[r.sector] || r.sector || 'Lainnya'; sektor[k] = (sektor[k] || 0) + 1; }
    const atas = Object.entries(sektor).sort((a, b) => b[1] - a[1]).slice(0, 6), naik = R.filter(r => r.change_pct > 0).length, turun = R.filter(r => r.change_pct < 0).length;
    const isi = [['ai_prob', 'Skor AI', v => num(v, 1)], ['change_pct', 'Perubahan hari ini', v => pct(v, 2)], ['return20', 'Return 20 sesi', v => pct(v, 2)], ['volume_ratio', 'Volume/20D', v => num(v, 2) + '×'], ['rsi14', 'RSI 14', v => num(v, 1)], ['konsensus', 'Skor konsensus', v => num(v, 1)]].filter(([k]) => D.coverage[k])
      .map(([k, l, f]) => { const m = median(R.map(r => r[k])), b = median(pasar.map(r => r[k])); return angka(l, m == null ? '–' : f(m), b == null ? '' : 'pasar ' + f(b)); });
    el.innerHTML = `<section class="wl-kartu"><header><div><h3>Profil hasil</h3></div><span>Median ${num(R.length, 0)} saham lolos dibanding saham likuid</span></header><div class="wl-dua"><div>${strip(isi)}</div><div>${atas.map(([k, n]) => batang(esc(k), 100 * n / atas[0][1], n)).join('')}<p class="wl-sub">Hari ini <span class="naik">${naik} naik</span>, ${R.length - naik - turun} tetap, <span class="turun">${turun} turun</span></p></div></div></section>`;
  }

  function terurut() {
    const q = st.cari.trim().toLowerCase(), k = st.urut;
    return st.rows.filter(r => !q || (r.symbol + ' ' + r.name).toLowerCase().includes(q)).sort((a, b) => a[k] == null ? (b[k] == null ? 0 : 1) : b[k] == null ? -1 : st.arah * (typeof a[k] === 'string' ? a[k].localeCompare(b[k]) : a[k] - b[k]) || a.symbol.localeCompare(b.symbol));
  }
  function kolom() {
    const lewati = ['sector', 'sub_industry', 'symbol', 'is_sharia', 'similar', 'traded_value'], out = ['price', 'change_pct', 'ai_prob', ...st.rules.map(r => r.key).filter(k => !lewati.includes(k))];
    for (const k of ['pe', 'roe', 'volume_ratio', 'rsi14', 'konsensus']) if (new Set(out).size < 9) out.push(k);
    return [...new Set([...out, 'traded_value'])].slice(0, 11);
  }
  const sel = (k, r) => { const v = r[k], t = k === 'change_pct' ? pct(v, 2) : k === 'ai_prob' ? num(v, 0) : k === 'price' ? rp(v) : k === 'konsensus' && v > 0 ? '+' + v : esc(format(k, v)); return `<span class="${BERWARNA.has(k) ? nada(v) : ''}" title="${esc(dasar(k, r))}">${t}</span>`; };
  function hasil() {
    const a = terurut(), hal = Math.ceil(a.length / UKURAN), kol = kolom(), mulai = st.hal * UKURAN;
    $('[data-jumlah]').textContent = st.errors.length ? '' : `${num(a.length, 0)} saham`;
    $('[data-a=simpan]').disabled = !!st.errors.length || !st.rules.length; $('[data-a=csv]').disabled = !a.length;
    $('[data-hasil]').innerHTML = st.errors.length ? kosong('Kriterianya belum lengkap.', 'Perjelas bagian yang ditandai di atas, atau pakai Tambah filter.') : !a.length ? kosong(st.cari ? 'Tidak ada kode atau nama yang cocok.' : 'Belum ada saham yang memenuhi semua syarat.', st.cari ? '' : 'Longgarkan satu batas filter untuk memperluas pencarian.') :
      tabel(['Saham', ...kol.map(k => `<button type="button" data-sort="${k}"${k === st.urut ? ' class="aktif"' : ''}>${esc(KEPALA[k] || F[k].label)}${k === st.urut ? (st.arah > 0 ? ' ↑' : ' ↓') : ''}</button>`), '20 sesi'], a.slice(mulai, mulai + UKURAN).map(r => [emiten(r.symbol, r.name, `data-rinci="${r.symbol}"`), ...kol.map(k => sel(k, r)), garisKecil(r.chart, `Harga ${r.symbol} 20 sesi terakhir`)]), 'Hasil screening') +
      (hal > 1 ? `<div class="wl-halaman"><span>${num(mulai + 1, 0)}–${num(Math.min(mulai + UKURAN, a.length), 0)} dari ${num(a.length, 0)}</span><button type="button" class="wl-tombol" data-hal="-1"${st.hal ? '' : ' disabled'}>Sebelumnya</button><button type="button" class="wl-tombol" data-hal="1"${st.hal < hal - 1 ? '' : ' disabled'}>Berikutnya</button></div>` : '');
  }

  /* ---------- dialog ---------- */
  function rincian(kode) {
    const r = D.stocks.find(s => s.symbol === kode); if (!r) return;
    const alasan = st.rules.map(x => `<li><span>${esc(K.ruleLabel(x))}</span><b>${x.key === 'similar' ? (K.matches(r, x) ? 'cocok' : 'tidak') : esc(format(x.key, r[x.key]))}</b></li>`).join('');
    const d = ctx.dialog(`<h2>${kode}</h2><p class="wl-sub">${esc(r.name)}, ${esc(SECTORS[r.sector] || r.sector || 'sektor belum terpetakan')}${r.sub_industry ? ', ' + esc(r.sub_industry) : ''}</p><p class="wl-harga"><b>${rp(r.price)}</b>${persen(r.change_pct)}<small>nilai ${uang(r.traded_value)}</small></p>
      <div data-rentang></div><div class="wl-grafik" data-grafik>${kosong('Memuat harga…')}</div>
      ${r.ai_prob != null ? `<h3>Skor AI ${num(r.ai_prob, Number.isInteger(r.ai_prob) ? 0 : 1)}, persentil ${r.ai_rank}</h3><ul class="wl-keping">${(r.ai?.naik || []).map(x => `<li class="menarik">${esc(x)}</li>`).join('')}${(r.ai?.turun || []).map(x => `<li class="hindari">${esc(x)}</li>`).join('')}</ul><p class="wl-sub">Hijau mendorong skor, merah menahan. Skor anomali transaksi ${num(r.anomaly, 2)}${r.anomaly >= 1.5 ? ', tidak biasa' : ''}.</p>${r.ai?.mirip?.length ? `<h3>Pola paling mirip</h3><div class="wl-contoh">${r.ai.mirip.slice(0, 6).map(([s, m]) => `<button type="button" data-rinci="${s}"><b>${s}</b> ${m}%</button>`).join('')}</div>` : ''}` : ''}
      <h3>Posisi terhadap pasar</h3>${['return20', 'volume_ratio', 'rsi14', 'roe', 'pe', 'foreign_pct5'].filter(k => r[k] != null).map(k => { const p = persentil(k, r[k]); return batang(esc(F[k].label), p, `${esc(format(k, r[k]))}, persentil ${p}`); }).join('')}
      ${alasan ? `<h3>Terhadap filter Anda</h3><ul class="wl-daftar">${alasan}</ul>` : ''}
      ${strip(['pe', 'pbv', 'roe', 'market_cap', 'profit_growth_ttm', 'npm_ttm', 'frequency_ratio', 'lots_per_trade', 'foreign_net5_shares'].map(k => angka(esc(F[k].label), esc(format(k, r[k])), dasar(k, r))))}
      ${catatan('Ukuran lot, OBV, dan A/D menunjukkan pola transaksi. Identitas pembeli tidak bisa disimpulkan dari data ini.')}`);
    d.querySelectorAll('[data-rinci]').forEach(b => { b.onclick = () => rincian(b.dataset.rinci); });
    const g = d.querySelector('[data-grafik]');
    ctx.saham(kode).then(e => {
      if (!g.isConnected) return;
      const s = deret(e), lukis = n => { const dari = n ? Math.max(0, e.days.length - n) : 0; d.querySelector('[data-rentang]').innerHTML = saklar('n', [[20, '1 bulan'], [63, '3 bulan'], [0, 'Semua']], n, 'Rentang grafik'); gambar(g, { titik: e.days.map((date, i) => ({ date, c: s.c[i], m20: s.ma20[i], m60: s.ma60[i], v: e.v[i] })).slice(dari).filter(p => p.c), garis: [{ kunci: 'c', nama: 'Harga', warna: 'var(--wl-utama)' }, { kunci: 'm20', nama: 'MA20', warna: 'var(--wl-biru)' }, { kunci: 'm60', nama: 'MA60', warna: 'var(--wl-sedang)', putus: true }], isi: true, tinggi: 240, label: 'Harga penutupan ' + kode, rincian: p => p.v ? `Volume ${num(p.v / 1e6, 1)} jt lembar` : '' }); };
      lukis(63); d.querySelector('[data-rentang]').onclick = ev => { const b = ev.target.closest('[data-n]'); if (b) lukis(+b.dataset.n); };
    }).catch(() => { if (g.isConnected) g.innerHTML = kosong('Grafik belum bisa dimuat.', 'Tutup lalu buka lagi rincian ini.'); });
  }
  function detailModel() {
    const M = D.model, mx = Math.max(...M.bobot.map(x => Math.abs(x.w)));
    ctx.dialog(`<h2>Detail model</h2><p>Regresi logistik atas harga, volume, frekuensi, dan arus asing. Model tidak membaca berita atau laporan keuangan. Data latih ${tgl(M.dari)} sampai ${tgl(M.sampai)}. Angka uji berasal dari ${tgl(M.uji.dari)} sampai ${tgl(M.uji.sampai)}, yang tidak ikut melatih model penguji.</p><h3>Mengungguli pasar per kelompok skor</h3>${M.uji.kelompok.map((x, i) => batang(['Terendah', 'Rendah', 'Tengah', 'Tinggi', 'Tertinggi'][i], 100 * x, num(100 * x, 0) + '%', x >= M.uji.dasar ? 'naik' : 'turun')).join('')}<h3>Bobot terbesar</h3>${M.bobot.slice(0, 10).map(x => batang(esc(x.label), 100 * Math.abs(x.w) / mx, x.w >= 0 ? 'menaikkan' : 'menurunkan', x.w >= 0 ? 'naik' : 'turun')).join('')}${D.coverage.bidoffer ? '' : catatan('Fitur antrean bid dan offer belum dipakai karena datanya belum ada di database.')}`);
  }
  function ubahFilter(i) {
    const r = i == null ? { key: 'pe', op: '<', value: 15 } : st.rules[i];
    const d = ctx.dialog(`<h2>${i == null ? 'Tambah filter' : 'Ubah filter'}</h2><form class="wl-form"><label>Metrik<select name="key">${Object.keys(F).map(k => `<option value="${k}"${k === r.key ? ' selected' : ''}${D.coverage[k] === 0 ? ' disabled' : ''}>${esc(F[k].label)}${D.coverage[k] === 0 ? ' (belum tersedia)' : ''}</option>`).join('')}</select></label><label>Syarat<select name="op">${pilihan(Object.entries(ops), r.op)}</select></label><label>Nilai<span data-nilai></span></label><p data-bantu class="wl-sub"></p><p data-galat class="turun" role="alert"></p><button type="submit" class="wl-tombol utama">Terapkan filter</button></form>`);
    const f = d.querySelector('form'), E = f.elements, isi = v => {
      const u = F[E.key.value], teks = ['sector', 'bool', 'text'].includes(u.unit);
      f.querySelector('[data-nilai]').innerHTML = u.unit === 'sector' ? `<select name="value">${pilihan(Object.entries(SECTORS), v)}</select>` : u.unit === 'bool' ? `<select name="value">${pilihan([[1, 'Ya'], [0, 'Tidak']], v)}</select>` : `<input name="value" required ${u.unit === 'text' ? 'type="text" maxlength="80"' : 'type="number" step="any"'} value="${esc(v ?? '')}">`;
      f.querySelector('[data-bantu]').textContent = [u.note, { money: 'Isi dalam rupiah penuh, 100 juta = 100000000.', shares: 'Isi dalam lembar.', pct: 'Isi dalam persen.', multiple: 'Isi sebagai kelipatan.' }[u.unit]].filter(Boolean).join(' ');
      for (const o of E.op.options) o.disabled = teks && !['=', '!='].includes(o.value);
      if (E.op.selectedOptions[0].disabled) E.op.value = '=';
    };
    isi(r.value); E.key.onchange = () => isi('');
    f.onsubmit = e => {
      e.preventDefault();
      const u = F[E.key.value].unit, mentah = E.value.value.trim(), value = ['text', 'sector'].includes(u) ? (['symbol', 'similar'].includes(E.key.value) ? mentah.toUpperCase() : mentah) : Number(mentah), baru = { key: E.key.value, op: E.op.value, value, source: 'manual' };
      if (!mentah || !validRule(baru)) { f.querySelector('[data-galat]').textContent = 'Masukkan nilai filter yang valid.'; return; }
      if (i == null) st.rules.push(baru); else st.rules[i] = baru;
      d.close(); ulang();
    };
  }

  /* ---------- pencarian tersimpan di perangkat pembaca ---------- */
  const tulis = () => { try { localStorage.setItem(SIMPAN, JSON.stringify(simpanan)); return true; } catch { return false; } };
  function baca() { try { const v = JSON.parse(localStorage.getItem(SIMPAN) || '[]'); simpanan = (Array.isArray(v) ? v : []).filter(x => typeof x?.name === 'string' && typeof x.query === 'string' && Array.isArray(x.rules) && x.rules.every(validRule)).slice(0, 10); } catch { simpanan = []; } }
  const tersimpan = () => { $('[data-simpanan]').innerHTML = simpanan.length ? `<p class="wl-sub">Pencarian tersimpan</p><div class="wl-filter">${simpanan.map((x, i) => `<span><button type="button" data-buka="${i}" title="${esc(x.query)}">${esc(x.name)}</button><button type="button" data-buang="${i}" aria-label="Hapus pencarian ${esc(x.name)}">×</button></span>`).join('')}</div>` : ''; };
  function simpan() {
    const d = ctx.dialog('<h2>Simpan kriteria</h2><form class="wl-form"><label>Nama pencarian<input name="nama" maxlength="60" required placeholder="Contoh: Bank PBV rendah"></label><p class="wl-sub">Disimpan di perangkat ini.</p><button type="submit" class="wl-tombol utama">Simpan</button></form>'), f = d.querySelector('form');
    f.onsubmit = e => { e.preventDefault(); const name = f.elements.nama.value.trim(); if (!name) return; simpanan = [{ name, query: st.query, rules: st.rules, date: D.as_of }, ...simpanan.filter(x => x.name !== name)].slice(0, 10); const ok = tulis(); tersimpan(); d.close(); ctx.kabar(ok ? 'Kriteria tersimpan di perangkat ini.' : 'Penyimpanan perangkat tidak tersedia. Kriteria hilang saat halaman ditutup.'); };
  }
  function keCsv() {
    const kol = ['symbol', 'name', 'sector', 'price', 'change_pct', 'ai_prob', 'ai_rank', 'anomaly', 'pe', 'pbv', 'roe', 'profit_growth', 'profit_growth_ttm', 'revenue_growth', 'npm_ttm', 'traded_value', 'market_cap', 'volume', 'frequency', 'volume_ratio', 'frequency_ratio', 'lots_per_trade', 'obv_delta20', 'ad_delta20', 'foreign_net5_shares', 'rsi14', 'volatility20', 'high63_gap', 'turnover', 'bidoffer', 'konsensus', 'ratio_period', 'report_period'];
    unduh(`Avenir_AI_Screener_${D.as_of}.csv`, csv([['Sumber', 'Avenir Research'], ['Tanggal harga', D.as_of], ['Pencarian', st.query], ['Filter', st.rules.map(K.ruleLabel).join(' DAN ')], [], kol, ...terurut().map(r => kol.map(k => r[k] ?? ''))]));
  }

  /* ---------- Analis AI: memakai layanan situs yang sudah ada ---------- */
  const isiPesan = s => esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\b([A-Z]{4})\b/g, (a, k) => D.stocks.some(r => r.symbol === k) ? `<button type="button" class="wl-tautan" data-rinci="${k}">${k}</button>` : a).split(/\n+/).map(x => /^- /.test(x) ? `<span class="butir">${x.slice(2)}</span>` : `<p>${x}</p>`).join('');
  function pesan(siapa, html) { const el = document.createElement('div'); el.className = 'wl-pesan ' + siapa; el.innerHTML = html; $('[data-log]').append(el); $('[data-log]').scrollTop = 1e6; return el; }
  function konteks() {
    const ringkas = r => Object.fromEntries(KE_ANALIS.filter(k => r[k] != null).map(k => [k, typeof r[k] === 'number' ? Math.round(r[k] * 100) / 100 : r[k]])), L = D.stocks.filter(r => r.traded_value >= 1e9), sektor = {};
    for (const r of L) (sektor[r.sector || 'Lainnya'] ||= []).push(r.change_pct);
    return {
      as_of: D.as_of, current_query: st.query.slice(0, 700), examples: PRESETS.map(p => p.query), rows: terurut().slice(0, 30).map(ringkas),
      summary: { saham_likuid: L.length, naik: L.filter(r => r.change_pct > 0).length, turun: L.filter(r => r.change_pct < 0).length, median_perubahan: median(L.map(r => r.change_pct)), median_return20: median(L.map(r => r.return20)), sektor_median: Object.entries(sektor).filter(([, v]) => v.length >= 5).map(([k, v]) => [SECTORS[k] || k, median(v)]).sort((a, b) => b[1] - a[1]), skor_ai_tertinggi: L.filter(r => r.ai_prob != null).sort((a, b) => b.ai_prob - a.ai_prob).slice(0, 10).map(r => `${r.symbol}:${Math.round(r.ai_prob)}`), model_auc: D.model?.uji.auc },
    };
  }
  async function tanya() {
    const el = $('[data-tanya]'), q = el.value.trim(); if (!q || sibuk) return;
    sibuk = true; el.value = ''; $('[data-a=tanya]').disabled = true;
    pesan('saya', esc(q)); const balasan = pesan('ai', 'Menyusun jawaban…');
    try {
      const { data } = await ctx.http.post('/api/watchlist/ai-assist', { question: q, context: konteks(), history: obrolan.slice(-6) }, { timeout: 90000 });
      balasan.innerHTML = isiPesan(data.answer || 'Tidak ada jawaban.') + (data.screener_query ? `<button type="button" class="wl-tombol" data-pakai="${esc(data.screener_query)}">Terapkan filter: ${esc(data.screener_query)}</button>` : '') + (typeof data.remaining === 'number' ? `<small>Sisa ${data.remaining} pertanyaan hari ini</small>` : '');
      obrolan.push({ role: 'user', text: q }, { role: 'assistant', text: (data.answer || '-').slice(0, 4000) });
    } catch (e) { balasan.innerHTML = `<span class="turun">${esc(e?.response?.data?.message || 'Analis AI belum bisa menjawab. Coba lagi sebentar lagi.')}</span>`; }
    sibuk = false; $('[data-a=tanya]').disabled = false; $('[data-log]').scrollTop = 1e6;
  }

  function klik(e) {
    const b = e.target.closest('button'); if (!b) return;
    const d = b.dataset;
    if (d.contoh) { $('#wlTanya').value = PRESETS[+d.contoh].query; st.cari = $('[data-cari]').value = ''; jalan(); }
    else if (d.rinci) rincian(d.rinci);
    else if (d.ubah) ubahFilter(+d.ubah);
    else if (d.hapus) { st.rules.splice(+d.hapus, 1); ulang(); }
    else if (d.sort) { if (st.urut === d.sort) st.arah = -st.arah; else { st.urut = d.sort; st.arah = NAIK.includes(d.sort) ? 1 : -1; } if (URUT[d.sort]) $('[data-urut]').value = d.sort; st.hal = 0; hasil(); }
    else if (d.hal) { st.hal += +d.hal; hasil(); }
    else if (d.buka) { const x = simpanan[+d.buka]; $('#wlTanya').value = x.rules.map(K.ruleQuery).join(', ') || x.query; jalan(x.rules); }
    else if (d.buang) { simpanan.splice(+d.buang, 1); tulis(); tersimpan(); }
    else if (d.pakai) { $('#wlTanya').value = d.pakai; jalan(); $('[data-filter]').scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    else ({ jalan: () => jalan(), tambah: () => ubahFilter(null), simpan, csv: keCsv, model: detailModel, tanya })[d.a]?.();
  }
  return {
    async buka(h) {
      if (D) return;
      const m = await ctx.ambil('data/ai');
      D = { ...m, stocks: m.baris.map(b => Object.fromEntries(m.kolom.map((k, i) => [k, b[i]]))) }; delete D.baris;
      K = buatKriteria(D.stocks, D.coverage); host = h;
      kerangka(); baca(); tersimpan();
      host.addEventListener('click', klik);
      $('#wlTanya').addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); jalan(); } });
      $('[data-tanya]')?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); tanya(); } });
      $('[data-cari]').addEventListener('input', e => { st.cari = e.target.value; st.hal = 0; hasil(); });
      $('[data-urut]').addEventListener('change', e => { st.urut = e.target.value; st.arah = NAIK.includes(st.urut) ? 1 : -1; st.hal = 0; hasil(); });
      $('#wlTanya').value = PRESETS[D.model ? 0 : 4].query; jalan();
    },
  };
}
