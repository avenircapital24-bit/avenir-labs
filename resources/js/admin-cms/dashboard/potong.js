/* ---------- Potongan tampilan ---------- */
const top = (h, p, tools = '', label = halaman().label) => `<div class="top"><div><p class="eyebrow">${label}</p><h2>${h}</h2><p>${p}</p></div>${tools ? `<div class="tools">${tools}</div>` : ''}</div>`;
/* Tiga periode yang paling sering dipakai sekali tekan, sisanya lewat kalender */
const rangeBtn = () => { const bebas = ![7, 30, 90].includes(S.range.n); return `<div class="per"><div class="seg" role="group" aria-label="Periode">${[7, 30, 90].map(n => `<button type="button" data-do="preset:${n}" aria-pressed="${S.range.n === n}">${n} hari</button>`).join('')}</div><button type="button" class="btn ${bebas ? 'on' : 'sq'}" id="b-range" data-do="range" aria-haspopup="dialog" aria-expanded="false" aria-label="Periode lain, sekarang ${rng().label}" title="Periode lain">${ic('cal')}${bebas ? `<span>${rng().label}</span>` : ''}</button></div>`; };
const csvBtn = k => `<button type="button" class="btn" data-do="csv:${k}" aria-label="Ekspor CSV" title="Ekspor CSV">${ic('save')}<span>Ekspor</span></button>`;
const sec = (h, p, body, tools = '', cls = '') => `<section class="sec ${cls}"><header><div><h3>${h}</h3>${p ? `<p>${p}</p>` : ''}</div>${tools}</header><div class="isi">${body}</div></section>`;
const polos = (body, cls = '') => `<section class="sec ${cls}"><div class="isi">${body}</div></section>`;
const grid = (...isi) => `<div class="pg">${isi.join('')}</div>`;
/* Isi: [nama, nilai, keterangan, ke]. ke = alamat tanpa #, atau tindakan nama:isi. Yang bisa ditekan diberi panah. */
const figs = (list, cls = '') => `<div class="figs ${cls}">${list.map(([k, v, e, ke]) => { const t = !ke ? 'div' : ke.includes(':') ? 'button' : 'a'; return `<${t}${ke ? ` class="figs-a" ${t === 'a' ? `href="#${ke}"` : `type="button" data-do="${esc(ke)}"`}` : ''}><small>${k}</small><strong>${v}</strong><em>${e}</em>${ke ? ic('fwd') : ''}</${t}>`; }).join('')}</div>`;
/* Pilihan satu dari beberapa. Di HP, kalau nggak muat satu baris, jadi daftar pilih supaya semuanya kebaca. l = [nilai, tulisan, jumlah], ke(nilai) = alamat (#...) atau tindakan */
const muatSebaris = l => wide() || l.reduce((a, [, t, n]) => a + String(t).length * 7 + (n == null ? 0 : 12 + String(n).length * 8) + 30, 0) <= 288;
const pilihan = (id, cur, l, ke, o = {}) => muatSebaris(l) && !o.daftar
  ? `<div class="chips" role="group" ${o.l ? `aria-label="${esc(o.l)}"` : ''}>${l.map(([v, t, n]) => { const k = ke(v), isi = `${esc(t)}${n == null ? '' : ` <b>${nf(n)}</b>`}`; return k[0] === '#' ? `<a href="${esc(k)}" ${v === cur ? 'aria-current="page"' : ''}>${isi}</a>` : `<button type="button" data-do="${esc(k)}" aria-pressed="${v === cur}">${isi}</button>`; }).join('')}</div>`
  : `<select class="in pilihan" id="pl-${id}" data-ke aria-label="${esc(o.l || 'Pilih tampilan')}">${l.some(x => x[0] === cur) ? '' : `<option value="" selected disabled>${esc(o.kosong || 'Pilih')}</option>`}${l.map(([v, t, n]) => `<option value="${esc(ke(v))}" ${v === cur ? 'selected' : ''}>${esc(t)}${n == null ? '' : ` (${nf(n)})`}</option>`).join('')}</select>`;
const chips = (key, cur, list, o) => pilihan(key.replace('.', '-'), cur, list, v => `set:${key}:${v}`, o);
/* Satu-satunya baris pilihan di atas isi halaman. Yang kedua cuma buat hal yang menyaring seluruh halaman, misalnya portofolio. */
const barisPilih = (a, b = '') => `<div class="alat luar${b ? ' berdua' : ''}">${b}${a}</div>`;
const seg = (key, cur, list, l = '') => `<div class="seg" role="group" ${l ? `aria-label="${esc(l)}"` : ''}>${list.map(([v, l]) => `<button type="button" data-do="set:${key}:${esc(v)}" aria-pressed="${v === cur}">${esc(l)}</button>`).join('')}</div>`;
const tblBtn = k => `<button type="button" class="link" data-do="table:${k}" aria-pressed="${S.tbl.has(k)}">${ic(S.tbl.has(k) ? 'chart' : 'table')}${S.tbl.has(k) ? 'Grafik' : 'Tabel'}</button>`;
const table = (head, rows, cls = '') => `<table class="${cls}"><thead><tr>${head.map(([l, r, o = '']) => `<th class="${r ? 'r' : ''}" ${o}>${l}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
const td = (v, o = '') => `<td ${o}>${v}</td>`, num = (v, l) => `<td class="r" ${l ? `data-l="${l}"` : ''}>${v}</td>`;
/* Semua teks dari data di-escape di sini, jadi pemanggil cukup mengirim teks biasa. sub, end, dan val boleh berisi HTML buatan sendiri. */
const bar = (name, val, w, o = {}) => `<${o.do ? 'button type="button"' : 'div'} class="bar" ${o.do ? `data-do="${esc(o.do)}"` : ''}><b>${esc(name)}</b><span class="n">${val}${o.extra ? `<small>${o.extra}</small>` : ''}</span><span class="track${o.full ? '' : ' free'}"><i style="width:${Math.max(.5, Math.min(100, (Number.isFinite(w) ? w : 0) * 100)).toFixed(1)}%${o.c ? `;background:${o.c}` : ''}"></i></span></${o.do ? 'button' : 'div'}>`;
const empty = (h, p, act = '') => `<div class="empty"><b>${h}</b><span>${p}</span>${act}</div>`;
const row = (o, extra = '') => `<button type="button" class="row ${o.icon ? '' : 'is-flat'} ${o.hot || ''}" data-do="${esc(o.do)}" ${extra}>${o.icon ? `<span class="tile ${o.hot || ''}">${ic(o.icon)}</span>` : ''}<span><b>${esc(o.title)}</b><small>${o.sub}</small></span><span class="end n">${o.end || ''}</span></button>`;
