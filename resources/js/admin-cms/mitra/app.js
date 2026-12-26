/* ---------- Tindakan ----------
   Kirim ke server, tunggu jawabannya, baru layar berubah. Kalau gagal, layar tetap dan bisa dicoba lagi dengan kunci yang sama, jadi nggak pernah diproses dua kali. */
const kunciBaru = () => globalThis.crypto?.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2)}`;
const puncak = () => { const c = S.stack.at(-1); return c ? c.k + ':' + c.id : ''; };
function kunciTombol(on) { for (const b of all('footer button', $('insp'))) b.disabled = on; $('insp').setAttribute('aria-busy', on); }
async function change(name, payload, msg, jenis, fn, kunci = kunciBaru()) {
  if (S.kirim) return false;
  S.kirim = true; kunciTombol(true);
  const asal = puncak(), c = new AbortController(), habis = setTimeout(() => c.abort(), 30000), lambat = setTimeout(() => toast('Menyimpan', null, null, true), 300);
  let pesan; try { await API.act(name, { ...payload, kunci }, c.signal); } catch (e) { pesan = e?.name === 'AbortError' ? 'Server belum menjawab. Aman dicoba lagi, nggak akan diproses dua kali.' : e.message; }
  clearTimeout(habis); clearTimeout(lambat); S.kirim = false; kunciTombol(false);
  if (pesan) { toast(pesan, () => change(name, payload, msg, jenis, fn, kunci), 'Coba lagi'); return false; }
  fn(); if (puncak() === asal && /^yakin/.test(asal)) S.stack = [];
  render(true); toast(msg); return true;
}
async function segarkan() { D = await API.load(); render(true); }
Object.assign(ACT, {
  open: (k, id) => openD(k, id), push: (k, id) => openD(k, id, true), pop() { S.stack.pop(); render(true); }, close: closeD,
  theme() { pasangTema(terang() ? 'gelap' : 'terang'); lukis(true); },
  set(k, v) { S[k] = v; render(true); }, lawan() { S.lawan = S.lawan ? '' : 1; render(true); }, table(k) { S.tbl.has(k) ? S.tbl.delete(k) : S.tbl.add(k); render(true); },
  range(btn) { menu(btn, rangeMenu()); }, add(btn) { menu(btn, addMenu()); }, me(btn) { menu(btn, meMenu()); },
  preset(n) { S.range = { n: +n }; save('range', S.range); unmenu(); render(true); },
  custom() { const a = idx($('r-a').value), b = idx($('r-b').value); if (!(a >= 0 && b <= T && a <= b)) return toast('Tanggal mulai harus sebelum tanggal selesai, paling jauh setahun ke belakang'); S.range = { a: iso(a), b: iso(b) }; save('range', S.range); unmenu(); render(true); },
  lihat(s) { S.l.tulisan = { ...kosongkan(), tab: s }; pergi('#tulisan'); }, honor() { pergi(RUTE.honor); },
  pilihan(id) { const x = satu(id); if (!x) return; if (x.badge && x.badge !== PILIHAN) return openD('yakin', 'pilihan:' + id, S.stack.length > 0); gantiPilihan(id, !x.badge); },
  refresh() { unmenu(); $('canvas').classList.add('is-busy'); segarkan().then(() => toast('Data sudah yang terbaru')).catch(e => toast(e.message, () => ACT.refresh(), 'Coba lagi')).finally(() => $('canvas').classList.remove('is-busy')); },
  bersih() { delete DRAF[puncak()]; $('insp').dataset.key = ''; paintInsp(); },
  keluar() { const f = document.createElement('form'); f.method = 'POST'; f.action = RUTE.keluar; f.innerHTML = `<input type="hidden" name="_token" value="${esc(CMS.csrf)}">`; document.body.append(f); f.submit(); },
});
let toastT;
function toast(msg, fn, label, diam) {
  const b = $('toast'); b.replaceChildren(document.createTextNode(msg)); b.hidden = false; clearTimeout(toastT);
  if (fn) { const u = document.createElement('button'); u.type = 'button'; u.textContent = label; u.onclick = () => { b.hidden = true; fn(); }; b.append(u); }
  if (!diam) toastT = setTimeout(() => { b.hidden = true; }, fn ? 15000 : 4200);
}

/* ---------- Menu kecil ---------- */
const opt = (icon, l, s, o) => `<${o.href ? 'a' : 'button type="button"'} class="opt" ${o.href ? `href="${esc(o.href)}"` : `data-do="${o.do}"`}>${icon ? ic(icon) : ''}<span>${l}${s ? `<small>${s}</small>` : ''}</span>${o.on ? ic('check') : ''}</${o.href ? 'a' : 'button'}>`;
const rangeMenu = () => { const r = rng(); return `<h3>Periode</h3>${[7, 14, 30, 90, 365].map(n => opt('', n === 365 ? 'Setahun terakhir' : `${n} hari terakhir`, '', { do: 'preset:' + n, on: S.range.n === n })).join('')}<hr><h3>Pilih tanggal</h3><div class="custom"><input class="in" id="r-a" type="date" aria-label="Dari" min="${iso(0)}" max="${iso(T)}" value="${iso(r.a)}"><input class="in" id="r-b" type="date" aria-label="Sampai" min="${iso(0)}" max="${iso(T)}" value="${iso(r.b)}"><button type="button" class="btn" data-do="custom">Pakai tanggal ini</button></div>`; };
const addMenu = () => `<h3>Tulis baru</h3>${opt('pen', 'Tulis artikel', '', { href: RUTE.editor.a[0] })}${opt('doc', 'Tulis riset', '', { href: RUTE.editor.r[0] })}`;
const meMenu = () => `<h3>${esc(CMS.saya.nama)}</h3>${opt('globe', 'Lihat situs', '', { href: '/' })}${opt('users', 'Ubah profil dan foto', '', { href: RUTE.profil })}${opt('sync', 'Muat ulang data', '', { do: 'refresh' })}${opt('back', 'Tampilan lama', 'Buat jaga-jaga', { href: RUTE.lama })}<hr>${opt('exit', 'Keluar', '', { do: 'keluar' })}`;
let menuBtn;
function menu(btn, html) {
  const m = $('menu'); if (menuBtn === btn && !m.hidden) return unmenu();
  unmenu(); menuBtn = btn; btn.setAttribute('aria-expanded', 'true'); m.innerHTML = html; m.hidden = false; m.removeAttribute('style');
  if (matchMedia('(min-width:640px)').matches) { const b = btn.getBoundingClientRect(); m.style.top = b.bottom + 8 + 'px'; m.style.left = Math.max(8, Math.min(b.left, innerWidth - 328)) + 'px'; m.style.maxHeight = innerHeight - b.bottom - 24 + 'px'; } else $('scrim-menu').hidden = false;
  latar(); m.querySelector('button,a')?.focus({ preventScroll: true });
}
function unmenu() { const m = $('menu'); if (m.hidden) return; m.hidden = true; $('scrim-menu').hidden = true; menuBtn?.setAttribute('aria-expanded', 'false'); menuBtn = null; latar(); }

/* ---------- Kerangka ----------
   Satu daftar menu, dipakai menu samping, menu atas, dan menu bawah di HP. Honor cuma ada kalau halamannya sudah ada. */
const BAGIAN = {
  hari: ['Beranda', 'home', () => berstatus('ditolak').length], tulisan: ['Tulisan', 'pen'], statistik: ['Statistik', 'chart'],
  ...(RUTE.honor ? { honor: ['Honor', 'cash', null, RUTE.honor] } : {}), profil: ['Profil', 'users'],
};
/* Alamat dari halaman lama: langsung tersaring jenisnya */
const JENIS_ALAMAT = { artikel: 'a', riset: 'r' };
const halaman = () => ({ id: S.view, label: BAGIAN[S.view][0] });
const inisial = () => CMS.saya.nama.trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase() || 'M';
const drawAll = () => { pasang($('canvas')); if (S.stack.length) pasang($('insp')); };
function pasangTema(t, simpan = true) {
  TEMA = t; C = TOK[t]; document.documentElement.dataset.theme = t;
  if (simpan) try { localStorage.setItem('avenir-theme', t === 'terang' ? 'light' : 'dark'); } catch { /* mode privat */ }
  tombolTema();
}
function ikutTema(v) { const t = v === 'light' ? 'terang' : 'gelap'; if (t === TEMA || !D) return; pasangTema(t, false); lukis(true); }
addEventListener('storage', e => { if (e.key === 'avenir-theme' || e.key === null) ikutTema(e.newValue); });
function tombolTema() { const b = $('b-tema'), l = terang() ? 'Gunakan mode gelap' : 'Gunakan mode terang'; b.innerHTML = ic(terang() ? 'moon' : 'sun'); b.setAttribute('aria-label', l); b.title = l; }
function paintNav() {
  const nav = Object.entries(BAGIAN).map(([k, [l, i, tanda, url]]) => { const n = tanda?.(); return `<a href="${esc(url || '#' + k)}" ${S.view === k ? 'aria-current="page"' : ''}>${ic(i)}<span>${l}</span>${n ? `<b aria-label="${n} perlu revisi">${n}</b>` : ''}</a>`; }).join('');
  $('nav').innerHTML = $('dock').innerHTML = nav; $('sisi').innerHTML = `<section>${nav}</section>`;
}
function lukis(keep) {
  const y = scrollY, el = document.activeElement, f = el?.dataset?.do, c = $('canvas'), ketik = el?.id && c.contains(el) ? { id: el.id, a: el.selectionStart, b: el.selectionEnd } : null, gulir = all('.chips,.scroll', c).map(e => e.scrollLeft);
  $('h1').textContent = halaman().label; document.title = `${halaman().label}, Workspace Mitra AvenirLabs`;
  c.innerHTML = `${V[S.view]().html}<p class="note">Data per ${tgl(T)}, ${esc(D.jam)} WIB. <button type="button" class="link" data-do="refresh">Muat ulang</button></p>`;
  paintNav(); pasang(c);
  if (!keep) return scrollTo(0, 0);
  all('.chips,.scroll', c).forEach((e, i) => { if (gulir[i]) e.scrollLeft = gulir[i]; }); scrollTo(0, y);
  if (ketik && $(ketik.id)) { $(ketik.id).focus({ preventScroll: true }); try { $(ketik.id).setSelectionRange(ketik.a, ketik.b); } catch { /* bukan kolom teks */ } } else if (f && !$('insp').contains(document.activeElement)) all('[data-do]', c).find(e => e.dataset.do === f)?.focus({ preventScroll: true });
}
function render(keep) { lukis(keep); paintInsp(); }
/* Alamat: #bagian, atau #tulisan-artikel dan #tulisan-riset. Yang nggak dikenal jatuh ke Beranda. */
function route() {
  if (!D) return;
  const [v, t] = location.hash.slice(1).split('-');
  S.view = Object.hasOwn(V, v) ? v : 'hari'; S.stack = [];
  if (S.view === 'tulisan' && Object.hasOwn(JENIS_ALAMAT, t || '')) S.l.tulisan = { ...kosongkan(), f: { jenis: JENIS_ALAMAT[t] } };
  unmenu(); tip(); render();
}
function lakukan(s, btn) { if (s[0] === '#') return pergi(s); const [name, x, ...rest] = s.split(':'); return ACT[name](...(x == null ? [btn] : [x, rest.join(':')])); }

document.addEventListener('click', e => {
  const luar = tautanLuar(e); if (luar) { e.preventDefault(); keluarHalaman(luar); return unmenu(); }
  const b = e.target.closest('[data-do]');
  if (!e.target.closest('#menu') && b !== menuBtn && !(b && ['range', 'add', 'me'].includes(b.dataset.do))) unmenu();
  if (b) { tip(); return lakukan(b.dataset.do, b); }
  const tautan = LAPIS.ada && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.target.closest('a[href^="#"]'); if (tautan) { e.preventDefault(); return pergi(tautan.getAttribute('href')); }
  if (e.target.closest('#menu a')) unmenu();
  const tr = !e.target.closest('input,select,label,a') && e.target.closest('tr[data-open]'); if (tr) lakukan(tr.dataset.open, tr);
});
addEventListener('scroll', () => tip(), { passive: true });
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  if (!$('menu').hidden) { const b = menuBtn; unmenu(); b?.focus(); } else if (S.stack.length) closeD();
});
addEventListener('hashchange', route);
/* Balik dari editor lewat tombol kembali: datanya dibaca ulang, supaya draft yang baru disimpan langsung kelihatan */
addEventListener('pageshow', e => { if (!e.persisted) return; try { ikutTema(localStorage.getItem('avenir-theme')); } catch { /* mode privat */ } if (D) segarkan().catch(x => toast(x.message)); });
let lastW = 0, lebar = wide();
const ro = new ResizeObserver(() => { const w = $('canvas').clientWidth; if (wide() !== lebar) { lebar = wide(); lastW = w; return render(true); } if (Math.abs(w - lastW) > 1) { lastW = w; drawAll(); } });

async function mulai() {
  $('canvas').innerHTML = kerangka();
  try { D = await API.load(); } catch (e) { $('canvas').innerHTML = `<div class="top"><div><h2>Workspace belum bisa dibuka</h2><p>${esc(e.message)}</p></div></div><div class="gagal">${B(ic('sync') + 'Coba lagi', 'mulai', 'main')}<a class="btn" href="${esc(RUTE.lama)}">Tampilan lama</a></div>`; return; }
  if (history.state?.lapis) buangLapis();
  route(); ro.observe($('canvas'));
  if (CMS.pesan) { toast(CMS.pesan); CMS.pesan = null; }
  document.fonts?.ready.then(drawAll);
}
ACT.mulai = mulai; tombolTema(); all('.face').forEach(e => { e.textContent = inisial(); }); mulai();
