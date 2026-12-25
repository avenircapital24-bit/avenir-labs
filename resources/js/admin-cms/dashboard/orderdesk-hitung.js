/* ---------- Rumus Order Desk ----------
   Dipindahkan apa adanya dari halaman lama (Pages/Admin/OrderDesk/Index.vue), jadi usulan, lot, biaya, kas, dan posisi nggak berubah.
   tests/orderdesk-hitung.mjs menjalankan kode lama dan kode ini berdampingan dengan data yang sama. Di sini nggak ada yang menyentuh layar.
   tutup(kode) = harga penutupan terakhir yang ada, atau null kalau kodenya nggak dikenal. */
const odFraksi = px => { const v = Number(px || 0); return v < 200 ? 1 : v < 500 ? 2 : v < 2000 ? 5 : v < 5000 ? 10 : 25; };
const odBulat = px => { const v = Number(px || 0); if (v <= 0) return 0; const t = odFraksi(v); return Math.max(t, Math.round(v / t) * t); };
/* Tombol tambah dan kurang harga: satu fraksi */
const odLangkah = (px, arah) => { const v = Number(px || 0); return Math.max(1, v + arah * odFraksi(arah < 0 && v > 0 ? v - 1 : v)); };
/* Lot dari porsi NAV, sudah termasuk biaya beli */
const odLotPorsi = (persen, px, nav, cfg) => px > 0 ? Math.max(1, Math.floor(nav * (persen / 100) / (px * 100 * (1 + Number(cfg.buyFee || .15) / 100)))) : null;
/* Tanggal eksekusi bawaan. Halaman lama menghitung hari bursa berikutnya lalu mengubahnya ke UTC, dan di WIB hasilnya mundur sehari:
   sinyal Senin sampai Kamis jadi hari itu juga, sinyal Jumat jadi Minggu. Sengaja disamakan, karena tanggal ini menentukan kapan posisi muncul di situs. */
function odTanggal(asof, hariIni) {
  if (!asof) return hariIni;
  const d = new Date(asof + 'T00:00:00Z'), maju = n => d.setUTCDate(d.getUTCDate() + n);
  maju(1); if (d.getUTCDay() === 6) maju(2); if (d.getUTCDay() === 0) maju(1); maju(-1);
  return d.toISOString().slice(0, 10);
}

/* Portofolio dari modal awal (seed) ditambah semua order yang sudah terisi */
function odPorto(cfg, order, tutup) {
  const seed = cfg.seed, modal = Number(cfg.modal || 1e8), beli = Number(cfg.buyFee || .15) / 100, jual = Number(cfg.sellFee || .25) / 100, hold = new Map(), jualan = [];
  let kas_ = seed ? Number(seed.cash || 0) : modal, real = 0, saham = 0, jalan_ = 0;
  for (const h of seed?.hold || []) if ((h.q || 0) > 0) hold.set(h.s, { s: h.s, q: Number(h.q), cost: Number(h.cost), sl: h.sl ?? null, tp: h.tp ?? null, first: h.first || seed.date });
  const isi_ = order.filter(o => o.status === 'isi').slice().sort((a, b) => (a.fillDate || a.date).localeCompare(b.fillDate || b.date) || (a.created || '').localeCompare(b.created || ''));
  for (const o of isi_) {
    const px = Number(o.fillPx || o.px), day = o.fillDate || o.date, q = Number(o.fillLot || o.lot) * 100;
    if (o.side === 'B') {
      const total = q * px * (1 + beli), x = hold.get(o.s) || { s: o.s, q: 0, cost: 0, sl: o.sl ?? null, tp: o.tp ?? null, first: day };
      kas_ -= total; x.q += q; x.cost += total;
      if (o.sl != null) x.sl = o.sl; if (o.tp != null) x.tp = o.tp;
      hold.set(o.s, x);
    } else {
      const x = hold.get(o.s); if (!x || x.q <= 0) continue;
      const n = Math.min(q, x.q), net = n * px * (1 - jual), avg = x.cost / x.q, modalJual = avg * n, pnl = net - modalJual;
      kas_ += net; real += pnl; x.cost -= modalJual; x.q -= n;
      jualan.push({ id: o.id, date: day, s: o.s, lot: Math.floor(n / 100), avg, px, pnl, pnlPct: modalJual > 0 ? pnl / modalJual * 100 : 0, src: o.src });
      if (x.q <= 0) hold.delete(o.s);
    }
  }
  const list = [...hold.values()].map(h => { const avg = h.cost / h.q, last = tutup(h.s) ?? avg, value = h.q * last, pl = value - h.cost; saham += value; jalan_ += pl; return { ...h, lot: Math.floor(h.q / 100), avg, last, value, pl, plPct: h.cost > 0 ? pl / h.cost * 100 : 0, since: h.first }; });
  const nav = kas_ + saham, antre = order.filter(o => o.status === 'antre'), dipesan = antre.filter(o => o.side === 'B').reduce((s, o) => s + o.lot * 100 * o.px * (1 + beli), 0);
  for (const h of list) h.weight = nav > 0 ? h.value / nav * 100 : 0;
  list.sort((a, b) => b.value - a.value);
  return { seeded: seed != null, modal, nav, cash: kas_, dipesan, freeCash: Math.max(0, kas_ - dipesan), equityPct: nav > 0 ? saham / nav * 100 : 0, realized: real, floating: jalan_, holdings: list, realizedList: jualan.reverse(), antre };
}

/* Posisi model waktu portofolio baru mau dimulai. h = hasil simulasi Avenir Picks, idx = indeks Avenir Investing. */
const odNilaiPasar = (hold, tutup) => hold.reduce((s, x) => s + x.q * (tutup(x.s) ?? x.cost / x.q), 0);
function odModelPicks(h, asof, tutup) {
  if (!h) return null;
  const hold = (h.active || []).map(p => ({ s: p.symbol, q: p.qty, cost: p.qty * p.avgCost, sl: p.stop, tp: p.target, first: p.entryDate })), nav = h.points.at(-1)?.nav ?? h.config.initial;
  return { date: asof, cash: Math.max(0, nav - odNilaiPasar(hold, tutup)), hold, navs: h.points.map(p => [p.date, p.nav]), start: h.first, nav };
}
function odModelInvest(idx, asof, tutup) {
  if (!idx) return null;
  const hold = (idx.holdings || []).map(h => { const q = h.shares != null ? Number(h.shares) : Number(h.lots || 0) * 100; return { s: h.symbol || h.ticker, q, cost: q * Number(h.avg || 0), sl: null, tp: null, first: h.entryDate || idx.start || asof }; }).filter(x => x.s && x.q > 0);
  const nav = Number(Array.isArray(idx.nav) ? idx.nav.at(-1)?.[1] : idx.nav ?? idx.navs?.at(-1)?.[1] ?? 1e8);
  return { date: idx.asof || asof, cash: idx.cash != null ? Number(idx.cash) : Math.max(0, nav - odNilaiPasar(hold, tutup)), hold, navs: idx.navs || (Array.isArray(idx.nav) ? idx.nav : []), start: idx.start || idx.navs?.[0]?.[0] || '2026-07-01', nav };
}

/* Kandidat dan porsi model hari ini. E dan T = mesin Avenir Picks, sama dengan yang dipakai halaman Watchlist. Butuh minimal 26 hari bursa. */
function odPasarPicks(E, T, hari) {
  if (hari < 26) return { g: null, rows: [], kandidat: [] };
  const i = hari - 1, g = E.regime(i, {}), rows = E.allocate(E.candidates(i, T.settings({})), 20, {}, g?.exposure ?? 80, g?.sectorRotation?.multipliers || {}).rows || [], plan = new Map(rows.map(r => [r.symbol, r]));
  return { g, rows, kandidat: E.consensus(i, 2).map(p => { const r = plan.get(p.symbol), naik = p.change >= 13; return { s: p.symbol, name: p.name, close: p.price, chg: p.change, net: p.net, techScore: p.tech?.score ?? 0, planWeight: r?.weight ?? 0, sl: r?.level?.stop ?? p.defaultLevels?.stop ?? null, tp: r?.level?.target ?? p.defaultLevels?.target ?? null, fp5: E.foreignPct5(p.symbol, i), tag: r ? 'Plan' : naik ? 'Naik ≥13%' : null }; }) };
}
const odKandidatInvest = (idx, tutup) => (idx?.holdings || []).map(x => { const s = x.symbol || x.ticker; return { s, name: x.name || s, close: tutup(s) ?? x.last ?? x.close ?? 0, chg: 0, weight: x.weight ?? 0, sector: x.sector || '', tag: 'Holding' }; });

/* Usulan harian: beda antara porsi model dan yang dipegang sekarang */
function odUsulan(pf, p, cfg, order, asof, rows, idx, tutup) {
  if (!p.seeded) return [];
  const fee = 1 + Number(cfg.buyFee || .15) / 100, punya = new Map(p.holdings.map(h => [h.s, h])), sudah = new Set([...p.antre.map(o => o.s), ...order.filter(o => o.status === 'isi' && o.signal === asof).map(o => o.s)]), out = [];
  const lotTarget = (bobot, px) => Math.floor(bobot / 100 * p.nav / (px * 100 * fee)), aksi = (kini, beda) => kini === 0 ? 'Buy' : beda > 0 ? 'Add' : 'Trim';
  const keluar_ = (h, note, sl, tp) => out.push({ s: h.s, name: h.s, a: 'Sell', cur: h.weight, tgt: 0, side: 'S', lot: h.lot, px: h.last, type: 'open', sl, tp, pend: sudah.has(h.s), note });
  if (pf === 'picks') {
    for (const r of rows) {
      const h = punya.get(r.symbol), kini = h ? h.lot : 0, px = odBulat(r.price * .98) || r.price, beda = lotTarget(r.weight, px) - kini;
      if (beda === 0) continue;
      out.push({ s: r.symbol, name: r.name, a: aksi(kini, beda), cur: h ? h.weight : 0, tgt: r.weight, side: beda > 0 ? 'B' : 'S', lot: Math.abs(beda), px: beda > 0 ? px : r.price, type: beda > 0 ? 'limit' : 'open', sl: r.level?.stop ?? null, tp: r.level?.target ?? null, pend: sudah.has(r.symbol), note: '' });
    }
    const plan = new Set(rows.map(r => r.symbol));
    for (const h of p.holdings) if (!plan.has(h.s)) keluar_(h, 'Keluar konsensus', h.sl, h.tp);
    return out;
  }
  const model = idx?.holdings || [], ada = new Set(model.map(m => m.symbol || m.ticker));
  for (const m of model) {
    const s = m.symbol || m.ticker, px = tutup(s) ?? m.last ?? m.close ?? 0; if (px <= 0) continue;
    const h = punya.get(s), kini = h ? h.lot : 0, target = lotTarget(Number(m.weight), px), beda = target - kini;
    /* Beda di bawah seperempat target dibiarkan */
    if (Math.abs(beda) >= Math.max(1, Math.round(.25 * target))) out.push({ s, name: m.name || s, a: aksi(kini, beda), cur: h ? h.weight : 0, tgt: Number(m.weight), side: beda > 0 ? 'B' : 'S', lot: Math.abs(beda), px, type: 'limit', sl: null, tp: null, pend: sudah.has(s), note: '' });
  }
  for (const h of p.holdings) if (!ada.has(h.s)) keluar_(h, 'Keluar model QVM', null, null);
  return out;
}

/* Tiket order: nilai, biaya, bobot, dan risiko ke SL */
function odNilaiOrder(o, cfg, nav) {
  const lot = Number(o.lot || 0), px = Number(o.px || 0), val = lot * 100 * px, fee = val * (Number(o.side === 'B' ? cfg.buyFee : cfg.sellFee) / 100), risk = o.sl > 0 ? Math.max(0, lot * 100 * (px - Number(o.sl))) : 0;
  return { val, fee, total: o.side === 'B' ? val + fee : Math.max(0, val - fee), weight: nav > 0 ? val / nav * 100 : 0, risk, riskPct: nav > 0 ? risk / nav * 100 : 0 };
}
const odBisaJual = (p, s) => (p.holdings.find(x => x.s === s)?.lot || 0) - p.antre.filter(o => o.s === s && o.side === 'S').reduce((a, o) => a + o.lot, 0);
/* salah = order ditolak, awas = boleh lanjut tapi perlu dilihat lagi */
function odCek(o, cfg, p, tutup, ada) {
  const salah = [], awas = [], s = String(o.s || '').trim().toUpperCase(), px = Number(o.px || 0), lot = Number(o.lot || 0), cl = tutup(s);
  if (!s || !ada(s)) salah.push(['s', 'Kode sahamnya nggak ada di daftar saham']);
  if (lot < 1 || px <= 0) salah.push([px <= 0 ? 'px' : 'lot', 'Lot dan harga harus lebih dari nol']);
  if (o.side === 'B' && odNilaiOrder(o, cfg, p.nav).total > p.freeCash + 1) salah.push(['lot', 'Total belinya melebihi kas bebas']);
  if (o.side === 'S' && s && lot > odBisaJual(p, s)) salah.push(['lot', `Yang bisa dijual cuma ${odBisaJual(p, s)} lot`]);
  if (px > 0 && px % odFraksi(px) !== 0) awas.push(`Harganya bukan kelipatan fraksi Rp${odFraksi(px)}`);
  if (cl > 0 && (px > cl * 1.35 || px < cl * .85)) awas.push('Harganya di luar 0,85 sampai 1,35 kali penutupan terakhir');
  if (o.side === 'B' && o.sl > 0 && o.sl >= px) awas.push('Stop loss-nya nggak di bawah harga beli');
  return { salah, awas };
}
