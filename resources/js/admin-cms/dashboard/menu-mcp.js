/* ================= MCP dan Sektor Engine =================
   Alamat dan kunci konektor nggak pernah dikirim server, jadi di sini cuma statusnya dan cara memintanya. Hitungannya memakai rumus di server. */
const mesin = () => S.mesin ||= { kode: '', tingkat: 'sub', tgl: iso(Math.min(T, K('mcp').data.sampai ?? T)), sektor: 'A', a: iso(Math.max(K('mcp').data.dari ?? 0, (K('mcp').data.sampai ?? T) - 364)), b: iso(Math.min(T, K('mcp').data.sampai ?? T)), pe: null, indeks: null, jalan: '' };
const isianMesin = (k, l, isi) => `<div><label class="label" for="ms-${k}">${l}</label>${isi}</div>`, pilihMesin = (k, l, o) => isianMesin(k, l, `<select class="in" id="ms-${k}" data-mesin="${k}">${opsi(o, mesin()[k])}</select>`), tglMesin = (k, l) => isianMesin(k, l, `<input class="in" id="ms-${k}" type="date" data-mesin="${k}" min="${iso(K('mcp').data.dari ?? 0)}" max="${iso(T)}" value="${mesin()[k]}">`);
document.addEventListener('change', e => { const k = e.target.dataset?.mesin; if (k) mesin()[k] = k === 'kode' ? e.target.value.trim().toUpperCase() : e.target.value; });
const hariMesin = t => idx(String(t).slice(0, 10));
const kaliPE = v => v == null ? '-' : `${nf(v, 1)}x`;
/* Jawaban yang telat nggak menimpa hitungan yang lebih baru */
function hitungMesin(apa, minta_) {
  const m = mesin(), tanda = m.jalan = apa + kunciBaru(); m[apa] = null; m.galat = {}; render(true);
  API.menu('mcp', minta_).then(d => { if (m.jalan === tanda) m[apa] = d; }).catch(e => { if (m.jalan === tanda) m.galat = { [apa]: e.message }; }).then(() => { if (m.jalan !== tanda) return; m.jalan = ''; S.l.mcppe = S.l.mcpbobot = undefined; if (S.tab === 'mcp') render(true); });
}
AKSI['mcp.pe'] = () => { const m = mesin(), k = m.kode = $('ms-kode').value.trim().toUpperCase(); if (!k) { toast('Isi kode emitennya dulu'); return $('ms-kode').focus(); } if (!K('mcp').emiten.some(x => x[0] === k)) { toast(`${k} nggak ada di data induk`); return $('ms-kode').focus(); } hitungMesin('pe', { pe: k, tingkat: m.tingkat, ...(m.tgl ? { tanggal: m.tgl } : {}) }); };
AKSI['mcp.indeks'] = () => { const m = mesin(); if (!m.a || !m.b || m.a > m.b) return toast('Tanggal mulai harus sebelum tanggal selesai'); hitungMesin('indeks', { indeks: m.sektor, mulai: m.a, selesai: m.b }); };
AKSI['mcp.lihat'] = id => { const s = S.mcpLihat ||= {}; s[id] = !s[id]; if (S.tab === 'mcp') render(true); };
AKSI['mcp.salin'] = (arg) => {
  const [jenis, id] = arg.split(':'), x = K('mcp')?.konektor?.find(k => k.id === id), v = jenis === 'key' ? x?.key : x?.url;
  if (!v) return toast('Belum diatur di server');
  navigator.clipboard?.writeText(v).then(() => toast(`${jenis === 'key' ? 'API Key' : 'URL'} ${x.nama} disalin`)).catch(() => toast('Gagal menyalin otomatis, tampilkan lalu salin manual'));
};
function kartuKonektor(list) {
  const lihat = S.mcpLihat || {};
  return sec('Endpoint & API Key (Khusus Admin)', 'Semua endpoint memakai API Key (X-MCP-KEY / Authorization: Bearer) atau verifikasi kunci di OAuth. Jangan bagikan di grup publik.', list.map(x => `<div style="padding:12px 0;border-bottom:1px solid var(--line)"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap"><b>${esc(x.nama)}</b><small style="color:var(--mute)">${esc(x.ket)}</small></div><div style="margin-top:8px;display:grid;gap:6px;font-size:12.5px"><div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span style="min-width:64px;color:var(--mute)">URL</span><code style="flex:1;min-width:180px;overflow-wrap:anywhere">${esc(x.url)}</code>${B('Salin URL', `kel:mcp.salin:url:${x.id}`)}</div><div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span style="min-width:64px;color:var(--mute)">API Key</span><code style="flex:1;min-width:180px;overflow-wrap:anywhere">${x.key ? (lihat[x.id] ? esc(x.key) : '••••••••••••••••••••••••') : '<span class="down">Belum diatur di .env</span>'}</code>${x.key ? B(lihat[x.id] ? 'Sembunyikan' : 'Tampilkan', `kel:mcp.lihat:${x.id}`) + B('Salin Key', `kel:mcp.salin:key:${x.id}`, 'main') : ''}</div></div></div>`).join(''), '', 'w12');
}
const nungguMesin = (apa, h, p) => { const m = mesin(); return m.jalan.startsWith(apa) ? grid(polos(`<div class="rangka" role="status" aria-label="Menghitung">${'<i class="g"></i>'.repeat(5)}</div>`)) : grid(polos(m.galat?.[apa] ? empty('Belum bisa dihitung', esc(m.galat[apa])) : empty(h, p))); };
function sebaranPER() {
  const m = mesin(), d = m.pe, form = polos(`<div class="fields tiga mesin">${isianMesin('kode', 'Kode emiten', `<input class="in" id="ms-kode" data-mesin="kode" list="ms-emiten" maxlength="10" autocomplete="off" autocapitalize="characters" placeholder="Misalnya AADI" value="${esc(m.kode)}"><datalist id="ms-emiten">${K('mcp').emiten.map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join('')}</datalist>`)}${pilihMesin('tingkat', 'Dibandingkan dengan', [['sub', 'Sub-industri yang sama'], ['sektor', 'Sektor yang sama']])}${tglMesin('tgl', 'Tanggal harga')}</div><div class="alat" style="margin:12px 0 0">${B(m.jalan.startsWith('pe') ? 'Menghitung' : 'Tampilkan sebaran', 'kel:mcp.pe:x', 'main')}</div>`);
  if (!d) return grid(form) + nungguMesin('pe', 'Pilih emiten dulu', 'Isi kodenya, lalu tekan Tampilkan sebaran.');
  const x = d.pe_fokus, med = d.jumlah_berlaba ? d.median_industri : null, mx = Math.max(x || 0, med || 0, 1), hari = d.tanggal ? thn(hariMesin(d.tanggal)) : 'tanggal belum ada';
  const judul = x ? `PER ${esc(d.emiten_fokus)} ${nf(x, 1)} kali${med ? `, ${x > med * 1.02 ? 'di atas' : x < med * .98 ? 'di bawah' : 'sama dengan'} median` : ''}` : `PER ${esc(d.emiten_fokus)} nggak bisa dihitung`;
  return grid(form) + figs([[`PER ${esc(d.emiten_fokus)}`, kaliPE(x), x ? `harga ${hari}` : 'rugi, atau data EPS dan harganya kosong'], ['Median pembanding', kaliPE(med), esc(d.grup)], ['Urutan termurah', x ? esc(d.peringkat_termurah.split(' ')[0]) : '-', `dari ${nf(d.jumlah_berlaba)} emiten yang laba`], ['Tanpa PER', nf(d.jumlah_merugi), `dari ${nf(d.total_emiten)} emiten, rugi atau datanya kosong`]])
    + grid(sec(judul, `${esc(d.grup)}, harga penutupan ${hari} dibagi EPS di laporan terakhir.`, `<div class="bars wide">${bar(d.emiten_fokus, kaliPE(x), (x || 0) / mx, { full: 1, c: 'var(--main)' })}${bar('Median pembanding', kaliPE(med), (med || 0) / mx, { full: 1, c: 'var(--prev)' })}</div>`), sec(`Semua emiten di ${esc(d.grup)}`, '', daftar('mcppe'), csvBtn('l.mcppe')));
}
L.mcppe = {
  menu: 'mcp', satuan: 'emiten', hint: 'Cari kode atau nama', data: () => mesin().pe ? [...mesin().pe.emiten_berlaba, ...mesin().pe.emiten_merugi].map(x => ({ ...x, id: x.kode })) : [], cari: x => `${x.kode} ${x.nama}`,
  tab: { opsi: () => [['semua', 'Semua'], ['laba', 'Laba'], ['rugi', 'Rugi atau kosong']], ...cbg(x => x.pe ? 'laba' : 'rugi') },
  kolom: [{ l: 'Kode', v: x => x.kode, sub: x => `${esc(x.nama || '-')}${x.kode === mesin().pe.emiten_fokus ? ', yang dibandingkan' : ''}`, s: x => x.kode }, { l: 'Harga', num: 1, v: x => x.harga ? rpx(x.harga) : '-', s: x => x.harga }, { l: 'EPS', num: 1, v: x => x.eps ? `<span class="${x.eps < 0 ? 'down' : ''}">${nf(x.eps, 1)}</span>` : '-', c: x => x.eps, s: x => x.eps }, { l: 'PER', num: 1, pos: 'kanan', v: x => `<b>${kaliPE(x.pe)}</b>`, c: x => x.pe ?? '', s: x => x.pe, nihil: x => x.pe == null }, { l: 'Kapitalisasi', num: 1, v: x => x.market_cap_triliun ? `Rp${nf(x.market_cap_triliun, 2)} T` : '-', c: x => x.market_cap_triliun, s: x => x.market_cap_triliun }, { l: 'Status', hp: '', pos: 'status', v: x => tag(...(x.pe ? ['Laba', 'diam'] : x.eps < 0 ? ['Rugi', 'down'] : ['Data belum ada', 'warn'])), s: x => x.pe ? 0 : 1 }],
  detail: x => ({ title: `${esc(x.kode)}, ${esc(x.nama || '-')}`, body: facts([['PER', kaliPE(x.pe)], ['Harga', x.harga ? rpx(x.harga) : 'Belum ada di tanggal itu'], ['EPS', x.eps ? nf(x.eps, 2) : 'Belum ada'], ['Kapitalisasi', x.market_cap_triliun ? `Rp${nf(x.market_cap_triliun, 2)} T` : '-']]), foot: B('Bandingkan dari emiten ini', 'kel:mcp.fokus:' + x.kode, 'main') }),
  kosong: ['Nggak ada emiten', 'Coba bandingkan dengan sektornya.'],
};
AKSI['mcp.fokus'] = r => { closeD(); mesin().kode = r; $('ms-kode').value = r; AKSI['mcp.pe'](); };
function indeksSektor() {
  const m = mesin(), d = m.indeks, form = polos(`<div class="fields tiga mesin">${pilihMesin('sektor', 'Sektor', K('mcp').sektor)}${tglMesin('a', 'Mulai')}${tglMesin('b', 'Selesai')}</div><div class="alat" style="margin:12px 0 0">${B(m.jalan.startsWith('indeks') ? 'Menghitung' : 'Hitung indeks', 'kel:mcp.indeks:x', 'main')}</div>`);
  if (!d) return grid(form) + nungguMesin('indeks', 'Pilih sektor dan tanggalnya', 'Lalu tekan Hitung indeks. Rentang setahun buat satu sektor biasanya selesai dalam beberapa detik.');
  const s = d.series, v = s.map(x => x.nilai_indeks), h = s.map(x => hariMesin(x.tanggal)), r = d.total_return_pct / 100, hi = v.indexOf(Math.max(...v)), lo = v.indexOf(Math.min(...v)), naik = n => `<span class="${n < 0 ? 'down' : 'up'}">${sg(n, pc)}</span>`;
  return { html: grid(form) + figs([['Nilai akhir indeks', nf(d.nilai_akhir, 2), 'mulai dari 100'], ['Total return', naik(r), `${thn(h[0])} sampai ${thn(h.at(-1))}`], ['Tertinggi', nf(v[hi], 2), thn(h[hi])], ['Terendah', nf(v[lo], 2), thn(h[lo])]])
    + grid(sec(esc(d.sektor_nama), `${nf(d.total_hari)} hari bursa. Bobot satu saham paling besar 9%, dari saham yang beredar di publik.`, grafik({ id: 'mcpindeks', h: 210, d: 270, jenis: 'garis', seri: [{ l: 'Indeks', v }], fx: x => nf(x, 2), v: nf(d.nilai_akhir, 2), sub: `${sg(r, pc)} sejak ${thn(h[0])}`, head: i => tglx(h[i]), ket: i => `${nf(s[i].jumlah_emiten)} emiten, ${sg(s[i].return_harian_pct, x => nf(x, 2))}% hari itu`, lab: i => tgl(h[i]), aria: `Indeks ${d.sektor_nama}` })), sec('Bobot terbesar', `${nf(d.constituents.length)} saham dengan bobot terbesar di ${thn(h.at(-1))}.`, daftar('mcpbobot'), csvBtn('l.mcpbobot'))) };
}
L.mcpbobot = {
  menu: 'mcp', satuan: 'saham', hint: 'Cari kode', data: () => (mesin().indeks?.constituents || []).map(x => ({ ...x, id: x.kode })), cari: x => x.kode,
  kolom: [{ l: 'Kode', v: x => x.kode, sub: x => esc(K('mcp').emiten.find(e => e[0] === x.kode)?.[1] || ''), s: x => x.kode }, { l: 'Bobot', num: 1, pos: 'kanan', v: x => `<b>${nf(x.bobot_terkoreksi_pct, 2)}%</b>`, c: x => x.bobot_terkoreksi_pct, s: x => x.bobot_terkoreksi_pct }, { l: 'Sebelum dibatasi', num: 1, v: x => `${nf(x.bobot_murni_pct, 2)}%`, c: x => x.bobot_murni_pct, s: x => x.bobot_murni_pct }, { l: 'Harga', num: 1, v: x => rpx(x.harga), s: x => x.harga }, { l: 'Batas 9%', hp: '', pos: 'status', v: x => x.is_capped ? tag('Kena batas', '') : '-', s: x => x.is_capped ? 0 : 1 }],
  detail: x => ({ title: esc(x.kode), body: facts([['Bobot di indeks', `${nf(x.bobot_terkoreksi_pct, 2)}%`], ['Sebelum dibatasi', `${nf(x.bobot_murni_pct, 2)}%`], ['Harga', rpx(x.harga)], ['Saham beredar di publik', nf(x.free_float_shares)], ['Saham yang dihitung', nf(x.adj_shares)]]), foot: B('Tutup', 'close') }), kosong: ['Belum ada saham', 'Hitung indeksnya dulu.'],
};
KEL.mcp = {
  label: 'MCP dan Sektor Engine', ket: 'Sambungan ke Claude, sebaran PER, dan hitungan indeks sektor.', judul: (d, b) => ({ pe: 'PER satu emiten dibanding kelompoknya', indeks: 'Hitung indeks sektor sendiri', data: d.data.bobot ? 'Bahan hitungan indeks sudah ada' : 'Data free float belum ada' })[b] || `${nf(d.alat.filter(x => x.web).length)} alat bisa dipakai dari Claude`,
  bagian: d => ({
    claude: { l: 'Sambungan Claude', isi: () => grid(
      ...(d.konektor ? [kartuKonektor(d.konektor)] : []),
      sec('Status', '', `${facts([['Konektor di web dan HP', d.web ? tag('Terpasang di server', 'diam') : tag('Belum terpasang', 'down')], ['Program buat Claude Desktop', d.desktop ? tag('Ada di server', 'diam') : tag('Belum ada', 'down')], ['Alamat dan kunci', d.konektor ? 'Ditampilkan di atas (khusus admin)' : 'Khusus admin']])}<p class="bantu">Semua endpoint MCP dilindungi API Key server.</p>`, '', 'w5 pendek'),
      sec('Cara menyambung', '', `<div class="dua-pilih"><div><b>Claude / ChatGPT di web atau HP</b><ol class="langkah"><li>Salin URL konektor dari panel di atas (atau pakai header <code>X-MCP-KEY</code> / <code>Authorization: Bearer</code>).</li><li>Di Claude/ChatGPT, buka Settings → Connectors → Tambah konektor kustom, tempel URL-nya.</li><li>Saat muncul halaman otorisasi, masukkan API Key server sekali saja.</li></ol></div><div><b>Claude Desktop</b><ol class="langkah"><li>Minta isi setelan konektor ke pengelola server. Isinya memuat sandi database, jadi jangan diteruskan lewat chat grup.</li><li>Di Claude Desktop, buka Settings, Developer, Edit Config, lalu tempel ke claude_desktop_config.json.</li><li>Tutup dan buka lagi Claude Desktop.</li></ol></div></div>`, '', 'w7'),
      sec('Alat yang tersedia', 'Dibaca langsung dari konektornya.', daftar('mcpalat'))) },
    pe: { l: 'Sebaran PER', isi: sebaranPER },
    indeks: { l: 'Indeks sektor', isi: indeksSektor },
    data: { l: 'Kelengkapan data', isi: () => grid(sec('Bahan hitungan indeks', d.data.bobot ? '' : '<span class="warn">Belum ada baris yang punya bobot free float, jadi indeksnya memakai semua saham tercatat.</span>', facts([['Baris harga harian', nf(d.data.baris)], ['Punya bobot free float', `${nf(d.data.bobot)}${d.data.baris ? ` (${pc(d.data.bobot / d.data.baris, 0)})` : ''}`], ['Rentang tanggal', d.data.dari == null ? 'Belum ada data' : `${thn(d.data.dari)} sampai ${thn(d.data.sampai)}`]]))) },
  }),
};
L.mcpalat = {
  menu: 'mcp', satuan: 'alat', hint: 'Cari alat', data: () => K('mcp').alat, cari: x => `${x.id} ${x.ket}`,
  kolom: [{ l: 'Kegunaan', v: x => x.ket, sub: x => esc(x.id), s: x => x.ket }, { l: 'Bisa dipakai di', hp: '', v: x => [x.web && 'Web dan HP', x.desktop && 'Desktop'].filter(Boolean).join(', '), s: x => (x.web ? 0 : 2) + (x.desktop ? 0 : 1) }],
  detail: x => ({ title: 'Alat konektor', body: `<p class="jdl">${esc(x.ket)}</p>${facts([['Nama di Claude', esc(x.id)], ['Claude di web dan HP', x.web ? 'Bisa' : 'Nggak ada'], ['Claude Desktop', x.desktop ? 'Bisa' : 'Nggak ada']])}`, foot: B('Tutup', 'close') }), kosong: ['Daftar alatnya belum terbaca', 'Konektornya nggak menjawab. Kabari pengelola server.'],
};
