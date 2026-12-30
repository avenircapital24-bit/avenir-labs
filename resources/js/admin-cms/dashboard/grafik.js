/* ---------- Grafik, digambar sendiri tanpa pustaka. Semua warna dari C (token mode yang aktif). ---------- */
const widthOf = el => Math.max(200, Math.round(el.clientWidth || 640));
const f1 = n => +n.toFixed(1);
function skala(lo, hi, n, bulat) { const raw = (hi - lo) / n || 1, m = 10 ** Math.floor(Math.log10(raw)); let st = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 10].find(k => k * m >= raw * .999) * m; if (bulat) st = Math.max(1, Math.ceil(st)); const a = Math.floor(lo / st + 1e-9) * st, t = []; for (let v = a; t.push(v), v < hi - st * 1e-6;) v += st; return t; }
const txt = (x, y, s, a = 'start', f = C.mute, w = 400, z = 12) => `<text x="${f1(x)}" y="${f1(y)}" text-anchor="${a}" fill="${f}" font-size="${z}" font-weight="${w}" font-family="${C.font.replace(/"/g, "'")}">${esc(s)}</text>`;
/* d = desimal tambahan, dipakai kalau dua label sumbu jadi kembar */
const axis = (n, d = 0) => Math.abs(n) >= 1e9 ? nf(n / 1e9, d ? d : n % 1e9 ? 1 : 0) + ' B' : Math.abs(n) >= 1e6 ? nf(n / 1e6, d ? d : n % 1e6 ? 1 : 0) + ' M' : n >= 1e4 ? nf(n / 1e3, d) + ' K' : nf(n, d);
const pc0 = (v, d = 0) => pc(v, d);
const svg = (w, h, s, t, role = 'img') => `<svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" role="${role}" aria-label="${esc(t)}">${s}</svg>`;
const jalur = (v, x, y) => v.map((d, i) => `${i ? 'L' : 'M'}${f1(x(i))} ${f1(y(d))}`).join('');

/* ---------- Satu grafik buat semua halaman ----------
   Satu grafik menjawab satu pertanyaan dan punya satu sumbu. Angka besarnya ada di atas grafik: waktu jari, kursor, atau tombol panah
   menunjuk satu titik, angkanya ikut titik itu, dan waktu dilepas kembali ke angka awal. Ditekan = buka rinciannya.
   grafik(o) mengembalikan HTML, pasang(akar) menggambar semua yang ada di dalamnya. Isi o:
   id, h dan d (tinggi HP dan desktop), jenis 'garis' atau 'batang', seri [{ l, v, c }] (batang lebih dari satu seri = ditumpuk),
   lawan [angka] (garis putus, periode sebelumnya), lawanAwal (total periode sebelumnya, kalau angka besarnya juga total), target, maks (batas atas sumbu, misalnya 1 buat persen), fx (angka lengkap), sumbu (angka pendek), v dan sub (angka awal),
   head(i) tanggalnya, ket(i) keterangan tambahan, lab(i) label sumbu, labI, nol (sumbu mulai dari 0), sorot (batang yang ditonjolkan), pick(i), tabel(), medan (di kartu hijau). */
const GR = {}, LAMA = {}, GERAK = {};
const angka = o => `<strong>${o.v}</strong><span>${o.sub || ''}</span>`;
const jumlahKe = (o, i) => o.jenis === 'batang' ? sum(o.seri, s => s.v[i]) : o.seri[0].v[i];
const diam = () => { try { return matchMedia('(prefers-reduced-motion:reduce)').matches; } catch { return true; } };
function grafik(o) {
  GR[o.id] = o; const t = wide() ? o.d || o.h : o.h, n = o.seri[0].v.length, ujung = o.sorot ?? n - 1, tumpuk = o.seri.length > 1;
  const leg = [...(tumpuk ? o.seri.map((s, k) => `<span><i style="--c:var(--${s.c})"></i>${s.l} <b data-k="${k}">${o.fx(s.v[ujung])}</b></span>`) : []), ...(tumpuk && o.legHari ? [`<span data-hari>${o.lab(ujung)}</span>`] : []), ...(o.target ? [`<span><i class="ds" style="--c:var(--mute)"></i>Target ${o.f ? o.f(o.target) : o.fx(o.target)}</span>`] : [])];
  /* Satu titik nggak membentuk cerita, jadi cukup angkanya */
  const isi = o.tabel && S.tbl.has(o.id) ? `<div class="scroll tabel-g">${o.tabel()}</div>` : n < 2 ? '<p class="petunjuk">Periode satu hari cuma punya satu angka. Pilih yang lebih panjang buat melihat grafiknya.</p>' : `<div class="plot" id="p-${o.id}" data-gr="${o.id}" data-h="${t}" style="min-height:${t}px"></div>${leg.length ? `<div class="legend" id="l-${o.id}">${leg.join('')}</div>` : ''}`;
  return `<div class="gr${o.medan ? ' medan' : ''}">${o.v == null ? '' : `<p class="angka${o.kecil ? ' kecil' : ''}" id="a-${o.id}">${angka(o)}</p>`}${isi}${o.medan && n > 1 && !load('geser') ? '<p class="petunjuk">Geser di grafiknya buat lihat angka per tanggal, tekan buat rinciannya.</p>' : ''}</div>`;
}
/* Tombol pembanding, sekaligus keterangan garis putusnya */
const lawanDiam = o => o.fx(o.lawanAwal ?? o.lawan.at(-1));
const togelLawan = o => o.lawan && o.lawan.length > 1 ? `<button type="button" class="togel" data-do="lawan" aria-pressed="${!!S.lawan}"><i></i>${S.lawan ? 'Sebelumnya' : 'Bandingkan dengan sebelumnya'}${S.lawan ? ` <b id="b-${o.id}">${lawanDiam(o)}</b>` : ''}</button>` : '';
const pasang = akar => { for (const e of all('.plot[data-gr]', akar)) { const o = GR[e.dataset.gr]; if (o) o.lukis ? o.lukis(e) : gambar(e, o); } };
const regang = (a, n) => Array.from({ length: n }, (_, i) => { const p = n < 2 ? a.length - 1 : i * (a.length - 1) / (n - 1), k = Math.floor(p), t = p - k; return a[k] + ((a[k + 1] ?? a[k]) - a[k]) * t; });
const tiang = (x, y, w, h, r) => { r = Math.max(0, Math.min(r, w / 2, h)); return `M${f1(x)} ${f1(y + h)}V${f1(y + r)}Q${f1(x)} ${f1(y)} ${f1(x + r)} ${f1(y)}H${f1(x + w - r)}Q${f1(x + w)} ${f1(y)} ${f1(x + w)} ${f1(y + r)}V${f1(y + h)}Z`; };

const semuaBulat = l => l.every(Number.isInteger);
function gambar(el, o) {
  const W = widthOf(el), H = +el.dataset.h, batang = o.jenis === 'batang', n = o.seri[0].v.length, lawan = !batang && S.lawan && o.lawan || null;
  const K = o.medan ? { garis: C['field-line'], tulis: C['field-soft'], utama: C['field-main'], lawan: C['field-prev'], dasar: C.field } : { garis: C.grid, tulis: C.mute, utama: C.s1, lawan: C.prev, dasar: C.panel };
  const tot = Array.from({ length: n }, (_, i) => jumlahKe(o, i)), puncak_ = Math.max(...tot, ...(lawan || []), o.target || 0), dasar = batang || o.nol ? 0 : Math.min(...tot, ...(lawan || []));
  const bulat = !o.maks && semuaBulat([...tot, ...(lawan || []), o.target || 0]); let tk = skala(dasar, puncak_ > dasar ? puncak_ : dasar + (o.maks ? .1 : Math.max(1, dasar * .02)), 2, bulat);
  if (o.maks && tk.at(-1) > o.maks) tk = [...tk.filter(v => v < o.maks - 1e-9), o.maks];
  let des = 0, nama = tk.map(v => (o.sumbu || axis)(v)); while (new Set(nama).size < tk.length && des < 3) { des++; nama = tk.map(v => (o.sumbu || axis)(v, des)); }
  const lo = tk[0], hi = tk.at(-1), G = Math.max(...nama.map(t => t.length)) * 6.8 + 10, U = 8, A = H - 24, w = W - G;
  const step = batang ? w / n : (w - 12) / (n - 1 || 1), x = i => batang ? (i + .5) * step : 6 + (n < 2 ? (w - 12) / 2 : i * step), y = f => U + (A - U) * (1 - f), bagi_ = v => (v - lo) / (hi - lo);
  const bw = Math.max(1.5, Math.min(24, step - Math.max(1.5, step * .28))), jari = Math.min(4, bw / 3), warna = o.seri.map(s => s.c ? C[s.c] : K.utama), diamAwal = o.sorot ?? null, redup = warna.map(c => campur(K.dasar, c, .45));
  const seri = [...o.seri.map(s => s.v), ...(lawan ? [lawan] : [])].map(v => v.map(z => batang ? z / hi : bagi_(z)));
  /* Isi grafik dari nilai 0 sampai 1, dipakai juga buat tiap langkah gerakannya */
  const isi = (S_, aktif) => {
    if (batang) return S_[0].map((_, i) => { let a = 0; const terang_ = aktif == null || aktif === i; return `<g>${S_.map((v, k) => { const h0 = a; a += v[i]; const t = (A - U) * v[i] - (k && h0 ? 2 : 0), atas = k === S_.length - 1 || !S_.slice(k + 1).some(z => z[i] > 0); return t > .4 ? `<path d="${tiang(x(i) - bw / 2, y(a), bw, t, atas ? jari : 0)}" fill="${terang_ ? warna[k] : redup[k]}"/>` : ''; }).join('')}</g>`; }).join('');
    const g = f => jalur(f, x, y), u = S_[0];
    /* Bidang di bawah garis dibaca sebagai besarnya nilai, jadi cuma diisi kalau sumbunya mulai dari nol */
    return `${lo === 0 ? `<path d="${g(u)}L${f1(x(n - 1))} ${A}L${f1(x(0))} ${A}Z" fill="${K.utama}" fill-opacity=".1"/>` : ''}${S_[1] ? `<path d="${g(S_[1])}" fill="none" stroke="${K.lawan}" stroke-width="1.5" stroke-dasharray="4 4"/>` : ''}<path d="${g(u)}" fill="none" stroke="${K.utama}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/><circle cx="${f1(x(n - 1))}" cy="${f1(y(u[n - 1]))}" r="4" fill="${K.utama}" stroke="${K.dasar}" stroke-width="2"/>`;
  };
  const li = o.labI || (n <= 12 && step >= 34 ? tot.map((_, i) => i) : [...new Set(W >= 520 ? [0, .25, .5, .75, 1].map(p => Math.round(p * (n - 1))) : [0, Math.round((n - 1) / 2), n - 1])]);
  let batas = -1; const label = li.map(i => { const t = o.lab(i), l = t.length * 3.4, X = Math.max(l, Math.min(w - l, x(i))); if (X - l < batas) return ''; batas = X + l + 8; return txt(X, H - 5, t, 'middle', K.tulis); }).join('');
  const sumbu = tk.map((v, i) => `<path d="M0 ${f1(y(bagi_(v)))}H${f1(w)}" stroke="${!i && batang ? K.tulis : K.garis}" ${!i && batang ? 'stroke-opacity=".5"' : ''}/>${txt(W, y(bagi_(v)) + 4, nama[i], 'end', K.tulis)}`).join('');
  const target = o.target ? `<path d="M0 ${f1(y(bagi_(o.target)))}H${f1(w)}" stroke="${C.mute}" stroke-width="1.5" stroke-dasharray="6 4"/>` : '';
  el.innerHTML = svg(W, H, `${sumbu}<g class="isi-g">${isi(seri, diamAwal)}</g>${target}${label}${batang ? '' : `<g class="hv" visibility="hidden"><rect y="0" height="${A + 1}" fill="${K.dasar}" fill-opacity=".62"/><path stroke="${K.tulis}" stroke-width="1"/>${lawan ? `<circle r="3.5" fill="${K.lawan}" stroke="${K.dasar}" stroke-width="2"/>` : ''}<circle r="5" fill="${K.utama}" stroke="${K.dasar}" stroke-width="2"/></g>`}`, o.aria);
  const wadah = el.querySelector('.isi-g'), hv = el.querySelector('.hv'), kunci_ = JSON.stringify([o.jenis, seri]), dulu = LAMA[o.id];
  /* Ganti periode atau pilihan: bentuk lama bergerak ke bentuk baru. Yang meminta gerakan dikurangi langsung melihat hasil akhirnya. */
  cancelAnimationFrame?.(GERAK[o.id]); LAMA[o.id] = { kunci: kunci_, seri, jenis: o.jenis };
  let sibuk = false;
  if (dulu && dulu.kunci !== kunci_ && dulu.jenis === o.jenis && !diam()) {
    const dari = seri.map((v, k) => dulu.seri[k] ? regang(dulu.seri[k], v.length) : batang ? v.map(() => 0) : v), t0 = performance.now(); sibuk = true;
    const langkah = t => { if (!el.isConnected || !sibuk) return; const p = Math.min(1, Math.max(0, (t - t0) / 320)), e = 1 - (1 - p) ** 3; wadah.innerHTML = isi(seri.map((v, k) => v.map((z, i) => dari[k][i] + (z - dari[k][i]) * e)), diamAwal); if (p < 1) GERAK[o.id] = requestAnimationFrame(langkah); else sibuk = false; };
    GERAK[o.id] = requestAnimationFrame(langkah);
  }
  geserGrafik(el, o, { n, x, dekat: px => Math.max(0, Math.min(n - 1, batang ? Math.floor(px / step) : Math.round((px - 6) / step))),
    tunjuk(i) {
      if (sibuk) { sibuk = false; wadah.innerHTML = isi(seri, batang ? i : null); }
      if (batang) { wadah.innerHTML = isi(seri, i); return; }
      const X = f1(x(i)), [tutup, garis, ...titik] = hv.children; tutup.setAttribute('x', X); tutup.setAttribute('width', f1(Math.max(0, w + 6 - x(i)))); garis.setAttribute('d', `M${X} ${U}V${A}`);
      titik.forEach((c, k) => { c.setAttribute('cx', X); c.setAttribute('cy', f1(y(seri[titik.length - 1 - k][i]))); }); hv.setAttribute('visibility', 'visible');
    },
    lepas() { if (batang) wadah.innerHTML = isi(seri, diamAwal); else hv.setAttribute('visibility', 'hidden'); } });
}

/* Jari, tetikus, dan tombol panah memakai jalan yang sama. Geser ke samping membaca grafik, geser ke atas atau bawah tetap menggulir halaman (touch-action: pan-y). */
function geserGrafik(el, o, g) {
  const a = $('a-' + o.id), leg = $('l-' + o.id), b = $('b-' + o.id), ujung = o.sorot ?? g.n - 1; let kini = ujung, aktif = false, mulai = null, tahan_ = 0, batal = false;
  const nama = i => `${o.head(i)}, ${o.fx(jumlahKe(o, i))}`, isiLeg = i => { if (leg) for (const e of all('b[data-k]', leg)) e.textContent = o.fx(o.seri[+e.dataset.k].v[i]); const h = leg?.querySelector('[data-hari]'); if (h) h.textContent = o.lab(i); if (b && o.lawan) b.textContent = o.fx(o.lawan[i]); }, diamkan = () => { isiLeg(ujung); if (b && o.lawan) b.textContent = lawanDiam(o); if (a) a.innerHTML = angka(o); };
  const aria = i => { el.setAttribute('aria-valuenow', i + 1); el.setAttribute('aria-valuetext', nama(i)); };
  el.tabIndex = 0; el.setAttribute('role', 'slider'); el.setAttribute('aria-label', `${o.aria}. Panah buat pindah${o.pick ? ', Enter buat membuka rinciannya' : ''}`); diamkan(); el.setAttribute('aria-valuemin', 1); el.setAttribute('aria-valuemax', g.n); aria(ujung);
  el.classList.toggle('bisa', !!o.pick);
  const tunjuk = i => { i = Math.max(0, Math.min(g.n - 1, i)); if (aktif && i === kini) return; kini = i; if (!aktif && o.medan && !load('geser')) save('geser', 1); aktif = true; g.tunjuk(i); aria(i); isiLeg(i); if (a) { a.firstElementChild.textContent = o.fx(jumlahKe(o, i)); a.lastElementChild.textContent = o.head(i) + (o.ket ? `, ${o.ket(i)}` : ''); } };
  const lepas = () => { clearTimeout(tahan_); mulai = null; if (!aktif) return; aktif = false; kini = ujung; g.lepas(); aria(ujung); diamkan(); };
  const di = e => g.dekat(e.clientX - el.getBoundingClientRect().left), jari = e => e.pointerType === 'touch';
  el.onpointerdown = e => { batal = false; if (!jari(e)) return; clearTimeout(tahan_); mulai = { x: e.clientX, y: e.clientY, jalan: false }; const i = di(e); tahan_ = setTimeout(() => { batal = true; tunjuk(i); }, 350); };
  el.onpointermove = e => {
    if (!jari(e)) return tunjuk(di(e));
    if (!mulai) return;
    const dx = Math.abs(e.clientX - mulai.x), dy = Math.abs(e.clientY - mulai.y);
    if (!mulai.jalan && !batal && dy > 8 && dy > dx) { clearTimeout(tahan_); return; }
    if (!mulai.jalan && dx > 5 && dx >= dy) { mulai.jalan = batal = true; clearTimeout(tahan_); try { el.setPointerCapture(e.pointerId); } catch { /* sudah dilepas */ } }
    if (mulai.jalan || aktif) tunjuk(di(e));
  };
  el.onpointerup = e => { if (jari(e)) lepas(); };
  el.onpointercancel = lepas; el.onpointerleave = e => { if (!jari(e)) lepas(); }; el.onblur = lepas;
  el.oncontextmenu = e => { if (aktif) e.preventDefault(); };
  /* Ketukan pendek membuka rincian. Kalau grafiknya nggak punya rincian, angkanya ditahan sebentar supaya sempat dibaca. */
  el.onclick = e => { const i = di(e); if (batal && jari(e)) return; if (o.pick) { lepas(); o.pick(i); } else if (jari(e)) { tunjuk(i); tahan_ = setTimeout(lepas, 2500); } };
  el.onfocus = () => { if (el.matches(':focus-visible')) tunjuk(ujung); };
  el.onkeydown = e => {
    const ke = { ArrowLeft: kini - 1, ArrowDown: kini - 1, ArrowRight: kini + 1, ArrowUp: kini + 1, Home: 0, End: g.n - 1, PageDown: kini - 7, PageUp: kini + 7 }[e.key];
    if (ke != null) { e.preventDefault(); tunjuk(ke); } else if ((e.key === 'Enter' || e.key === ' ') && o.pick) { e.preventDefault(); o.pick(kini); } else if (e.key === 'Escape' && aktif) { e.stopPropagation(); lepas(); }
  };
}

/* Naik dan turun dari satu garis tengah: yang masuk ke kanan, yang keluar ke kiri. x = [{ n, ket, plus, minus, nilai, do }] */
function duaArah(l) {
  const p = Math.max(...l.map(x => x.plus), 0), m = Math.max(...l.map(x => x.minus), 0), t = p + m || 1, z = m / t * 100, pj = v => v ? Math.max(.8, v / t * 100).toFixed(1) : 0;
  return `<div class="dua-arah" style="--z:${z.toFixed(1)}%">${l.map(x => `<button type="button" data-do="${esc(x.do)}"><b>${esc(x.n)}<small>${x.ket}</small></b><span class="n">${x.nilai}</span><span class="garis" aria-hidden="true">${x.minus ? `<i class="minus" style="width:${pj(x.minus)}%"></i>` : ''}${x.plus ? `<i class="plus" style="width:${pj(x.plus)}%"></i>` : ''}</span></button>`).join('')}</div>`;
}

/* Peta cakupan: luas = jumlah emiten, warna = di bawah atau di atas rata-rata */
const campur = (a, b, k) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.slice(i, i + 2), 16) * (1 - k) + parseInt(b.slice(i, i + 2), 16) * k).toString(16).padStart(2, '0')).join('');
/*@admin*/
const PENDEK = { 'Consumer Cyclicals': 'Cyclicals', 'Consumer Non-Cyclicals': 'Non-Cyclicals', 'Properties & Real Estate': 'Properties', 'Transportation & Logistic': 'Transport', 'Infrastructures': 'Infra', 'Basic Materials': 'Materials' };
function petaChart(el) {
  const w = widthOf(el), h = +el.dataset.h, s = D.sectors, tot = sum(s, x => x.total), rata = sum(s, x => x.isi) / tot, brs = w < 420 ? [s.slice(0, 3), s.slice(3, 6), s.slice(6, 9), s.slice(9)] : [s.slice(0, 3), s.slice(3, 7), s.slice(7)], g = 2; let y = 0;
  el.innerHTML = svg(w, h, brs.map(b => { const t = sum(b, x => x.total), hh = (t / tot * .5 + .5 / brs.length) * h; let x = 0; const o = b.map(z => { const ww = z.total / t * w, q = z.isi / z.total, e = Math.max(-1, Math.min(1, (q - rata) / .11)), muat = s => ww > s.length * 6.4 + 14, nm = muat(z.name) ? z.name : PENDEK[z.name] || z.name, r = `<g data-do="open:sector:${esc(z.id)}" data-tip="${esc(z.name)}|${pc(q, 0)} tercakup|${z.isi} dari ${z.total} emiten" tabindex="0" role="button" aria-label="${esc(z.name)}, ${pc(q, 0)}" style="cursor:pointer"><rect x="${f1(x)}" y="${f1(y)}" width="${f1(ww - g)}" height="${f1(hh - g)}" rx="4" fill="${campur(C.t1, e < 0 ? C.t0 : C.t2, Math.abs(e))}"/>` + (muat(nm) && hh > 38 ? txt(x + 8, y + 19, nm, 'start', C['t-ink']) : '') + txt(x + 8, y + (hh > 44 ? 40 : 18), pc(q, 0), 'start', C['t-ink'], 600, hh > 56 ? 17 : 14) + '</g>'; x += ww; return r; }).join(''); y += hh; return o; }).join(''), 'Cakupan riset per sektor', 'group');
}
GR.peta = { lukis: petaChart };
/*@umum*/
let tipKey;
function tip(x, y, head, rows, foot) {
  const box = $('tip');
  if (head == null) { box.hidden = true; return; }
  const key = head + JSON.stringify(rows);
  if (key !== tipKey) {
    tipKey = key; box.replaceChildren();
    const add = (tag, text, to = box) => { const e = document.createElement(tag); e.textContent = text; to.append(e); return e; };
    add('p', head);
    for (const [name, v, c] of rows) { const d = add('div', ''); if (c) { const i = add('i', '', d); i.style.setProperty('--c', c); } add('b', v, d); add('span', name, d); }
    if (foot) add('p', foot).style.marginTop = '4px';
  }
  box.hidden = false;
  const w = box.offsetWidth, h = box.offsetHeight;
  box.style.left = Math.max(8, Math.min(innerWidth - w - 8, x + 14)) + 'px';
  box.style.top = (y - h - 14 < 8 ? y + 20 : y - h - 14) + 'px';
}

