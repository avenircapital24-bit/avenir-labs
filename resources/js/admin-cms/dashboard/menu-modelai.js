/* ================= Model dan kunci AI (Web Settings, bagian Model AI) =================
   Kunci cuma dikirim, nggak pernah dibaca balik. Kolom password nggak ikut draf, jadi nggak tersimpan di browser.
   Daftar model diambil server dari daftar publik OpenRouter, dan salinan terakhirnya dipakai kalau OpenRouter nggak menjawab. */
const MA = () => K('modelai'), cariModel = id => MA().model.find(m => m.id === id), namaModel = id => cariModel(id)?.nama || id;
const PENYEDIA = { anthropic: 'Anthropic', openai: 'OpenAI', google: 'Google', deepseek: 'DeepSeek', 'x-ai': 'xAI', 'meta-llama': 'Meta', mistralai: 'Mistral', qwen: 'Qwen', moonshotai: 'Moonshot', 'z-ai': 'Z.ai', amazon: 'Amazon', microsoft: 'Microsoft', nvidia: 'NVIDIA', cohere: 'Cohere', perplexity: 'Perplexity', minimax: 'MiniMax' };
const penyediaModel = id => { const p = id.split('/')[0]; return PENYEDIA[p] || p; };
const hargaModel = m => m.masuk || m.keluar ? `${usd(m.masuk)} masuk, ${usd(m.keluar)} keluar per 1 juta token` : 'Gratis';
const konteksModel = n => n >= 1e6 ? `${nf(n / 1e6, n % 1e6 > 5e4 ? 1 : 0)} juta token` : `${nf(Math.round(n / 1e3))} ribu token`;
const SYARATMODEL = { alat: 'bisa memakai alat', data: 'punya penyedia yang nggak menyimpan isi pertanyaan', json: 'bisa menjawab dalam bentuk data' };
const tujuanModel = f => MA().fitur.find(x => x.id === f) || { id: f, nama: f === 'utama' ? 'fitur lain' : 'cadangan', syarat: [], model: MA().bawaan[f] };
/* Model yang sudah ditarik dari OpenRouter selalu gagal, jadi ditandai. Sebelum daftarnya pernah dimuat, belum bisa dipastikan. */
const barisModel = id => { const m = cariModel(id); return `<p class="mdl"><b>${esc(m?.nama || id)}</b> ${m ? `<small>${esc(penyediaModel(id))}, ${hargaModel(m)}</small>` : MA().hari == null ? '<small>Harganya belum terbaca</small>' : tag('Nggak ada lagi di OpenRouter, ganti modelnya', 'down')}</p>`; };
const kunciAi = d => { const c = d.cekKunci; return `<div id="kunci-ai">${facts([['Kunci API', d.kunci ? 'Tersimpan' : '<span class="warn">Belum diisi</span>'], ...(c ? [['Sambungan', c.muat ? '<span class="mt">Mengecek...</span>' : `<span class="${c.ok ? 'up' : 'warn'}">${esc(c.pesan)}</span>`]] : [])])}<div class="alat" style="margin:12px 0 0">${B(d.kunci ? 'Ganti kunci' : 'Isi kunci', 'open:form:kunciai', d.kunci ? '' : 'main')}${d.kunci ? B('Cek sambungan', 'kel:ai.cek:x') : ''}${d.kunciHapus ? B('Hapus', 'open:yakin:ai.hapus:x', 'bad') : ''}</div></div>`; };
function panelAi() {
  const d = MA(); if (d.basi && !d.minta) { d.minta = 1; setTimeout(() => segarModel(true)); }
  const fitur = d.fitur.map(f => `<li><div><b>${esc(f.nama)}</b><small>${esc(f.ket)}.</small>${barisModel(f.model)}</div><div class="atur">${f.id === 'proyeksi' ? `<a class="link" href="#kelola-ai-proyeksi">${f.nyala ? 'Menyala' : 'Mati'}, atur di sini</a>` : `<label class="switch"><span>${f.nyala ? 'Menyala' : 'Mati'}</span><input type="checkbox" role="switch" data-kel="ai.saklar:${f.id}" ${f.nyala ? 'checked' : ''} aria-label="AI ${esc(f.nama)}"></label>`}${B('Ganti model', 'open:pilihmodel:' + f.id)}</div></li>`).join('');
  return grid(sec('Kunci OpenRouter', 'Satu kunci buat semua fitur di bawah. Setelah disimpan nggak pernah ditampilkan lagi.', kunciAi(d), '', 'w6'),
    sec('Model buat fitur lain', 'Riset otomatis, dan fitur di bawah yang modelnya belum dipilih.', `<ul class="fitur-ai">${['utama', 'cadangan'].map(k => `<li><div><small>${k === 'utama' ? 'Utama' : 'Cadangan, dipakai kalau yang utama gagal'}</small>${barisModel(d.bawaan[k])}</div><div class="atur">${B('Ganti model', 'open:pilihmodel:' + k)}</div></li>`).join('')}</ul>`, '', 'w6'),
    sec('Model per fitur', d.kunci ? '' : '<span class="warn">Belum ada yang jalan sebelum kuncinya diisi.</span>', `<ul class="fitur-ai">${fitur}</ul>`));
}
F.kunciai = {
  judul: () => MA().kunci ? 'Ganti kunci OpenRouter' : 'Isi kunci OpenRouter', ambil: () => null, pesan: 'Buat API key di openrouter.ai, menu Keys, lalu tempel di sini.',
  isi: () => [{ k: 'isi', l: 'Kunci API', t: 'password', max: 255, p: MA().kunci ? 'Tersimpan' : 'sk-or-', h: MA().kunci ? 'Kosongkan kalau nggak jadi diganti' : '' }],
  cek: v => v.isi && !/^sk-or-[\w-]{20,200}$/.test(v.isi.replace(/^\W*bearer\s+/i, '').replace(/[\s"']/g, '')) ? ['isi', 'Itu bukan kunci OpenRouter. Kuncinya diawali sk-or-, salin utuh'] : !v.isi && !MA().kunci ? ['isi', 'Kuncinya belum diisi'] : null,
  simpan: v => v.isi ? { nama: 'ai.kunci', data: v, pesan: 'Kunci OpenRouter disimpan', jenis: 'Sistem', fn: () => { Object.assign(MA(), { kunci: true, kunciHapus: true, cekKunci: null }); kunciBerubah(); setTimeout(() => AKSI['ai.cek']()); } } : void (closeD(), toast('Kuncinya nggak berubah')),
};
const kunciBerubah = () => { if (K('setting')) K('setting').kunci = MA().kunci; if (K('ai')?.proyeksi) K('ai').proyeksi.kunci = MA().kunci; };
/* Nggak memanggil model apa pun, jadi nggak ada biayanya */
AKSI['ai.cek'] = () => {
  const d = MA(), pasangCek = c => { d.cekKunci = c; const e = $('kunci-ai'); if (e && MA() === d) e.outerHTML = kunciAi(d); }; if (d.cekKunci?.muat) return;
  pasangCek({ muat: 1 }); API.menu('modelai', { cek: 1 }).then(x => pasangCek(x.cek)).catch(e => pasangCek({ ok: false, pesan: e.message }));
};
YAKIN['ai.hapus'] = () => MA()?.kunciHapus && { judul: 'Hapus kunci OpenRouter?', isi: 'Semua fitur AI langsung berhenti, termasuk jawaban My Avenir, sampai kunci baru diisi. Kunci yang dihapus nggak bisa dikembalikan dari sini.', tombol: 'Hapus kunci', lakukan: () => change('ai.kuncihapus', {}, 'Kunci OpenRouter dihapus', 'Sistem', r => { Object.assign(MA(), { kunci: !!r.kunci, kunciHapus: false, cekKunci: null }); kunciBerubah(); }) };
const saklarAi = (f, v) => change('ai.saklar', { fitur: f, nyala: v }, `AI ${tujuanModel(f).nama} ${v ? 'dinyalakan' : 'dimatikan'}`, 'Sistem', () => { tujuanModel(f).nyala = v; if (f === 'desk_brief' && K('deskbrief')) K('deskbrief').narasiAi = v && MA().kunci; });
AKSI['ai.saklar'] = (f, v) => f === 'desk_brief' && v ? openD('yakin', 'ai.desk:x') : saklarAi(f, v);
YAKIN['ai.desk'] = () => ({ judul: 'Nyalakan AI Desk Brief?', isi: 'Tiap data harian diunggah, AI menulis narasi dan memilih 3 sampai 5 saham, dan <b>briefnya langsung terbit di situs tanpa ditinjau</b>. Yang dikirim ke penyedia AI cuma skor dan data pasar.', fakta: [['Model', esc(namaModel(tujuanModel('desk_brief').model))]], tombol: 'Nyalakan', lakukan: () => saklarAi('desk_brief', true) });

/* ---------- Memilih model ---------- */
const PILIH = { f: '', q: '' };
async function segarModel(diam) {
  const d = MA(); if (!d || d.muatDaftar) return; d.muatDaftar = 1; gambarModel();
  try { const x = await API.menu('modelai', { segar: 1 }); if (MA() === d) Object.assign(d, x, { minta: 1 }); if (x.gagalMuat && !diam) toast('Daftarnya belum bisa diambil, jadi salinan terakhir yang dipakai'); } catch (e) { if (!diam) toast(e.message); }
  d.muatDaftar = 0; gambarModel(); if (S.view === 'kelola' && S.tab === 'setting' && !S.stack.length) render(true);
}
const cocokModel = (m, t) => t.syarat.every(s => m[s]);
function isiModel() {
  const d = MA(), t = tujuanModel(PILIH.f), q = PILIH.q.trim().toLowerCase().split(/\s+/).filter(Boolean), saran = m => d.saran.indexOf(m.id);
  const l = d.model.filter(m => cocokModel(m, t) && q.every(k => `${m.nama} ${m.id} ${penyediaModel(m.id)}`.toLowerCase().includes(k)));
  const baris = (m, g) => { const kini = m.id === t.model; return `<li>${row({ do: `kel:ai.pilih:${d.model.indexOf(m)}`, title: m.nama, sub: `${hargaModel(m)}<br>${[m.konteks ? `konteks ${konteksModel(m.konteks)}` : '', m.alat ? 'bisa memakai alat' : 'nggak bisa memakai alat'].filter(Boolean).join(', ')}`, end: kini ? tag('Dipakai', 'diam') : g !== 'Disarankan' && saran(m) >= 0 ? tag('Disarankan', 'up') : '' }, kini ? 'aria-current="true"' : '')}</li>`; };
  const grup = (h, l) => l.length ? `<h3>${esc(h)}</h3><ul class="queue">${l.map(m => baris(m, h)).join('')}</ul>` : '';
  const per = Map.groupBy ? Map.groupBy(l, m => penyediaModel(m.id)) : l.reduce((a, m) => a.set(penyediaModel(m.id), [...(a.get(penyediaModel(m.id)) || []), m]), new Map());
  const isi = (q.length ? '' : grup('Disarankan', l.filter(m => saran(m) >= 0).sort((a, b) => saran(a) - saran(b)))) + [...per].sort((a, b) => a[0].localeCompare(b[0])).map(([p, x]) => grup(p, x.sort((a, b) => a.nama.localeCompare(b.nama)))).join('');
  return `<p class="say" role="status">${d.muatDaftar ? 'Mengambil daftar dari OpenRouter...' : d.hari == null ? 'Daftarnya belum pernah dimuat.' : `${nf(l.length)} model, daftar per ${thn(d.hari)}, ${esc(d.jam)}.`} ${d.muatDaftar ? '' : `<button type="button" class="link" data-do="kel:ai.segar:x">Muat ulang</button>`}</p>${isi || (d.muatDaftar ? '' : empty('Nggak ada yang cocok', q.length ? 'Coba kata lain, misalnya nama penyedianya.' : 'Muat ulang daftarnya dulu.'))}`;
}
const gambarModel = () => { const e = $('daftar-model'); if (e) e.innerHTML = isiModel(); };
DET.pilihmodel = f => {
  if (!MA()) return; if (PILIH.f !== f) Object.assign(PILIH, { f, q: '' }); const t = tujuanModel(f);
  return { title: `Model buat ${esc(t.nama)}`, lebar: true, body: `<input class="in" type="search" id="d-modelcari" data-modelcari placeholder="Cari model atau penyedia" aria-label="Cari model" value="${esc(PILIH.q)}">${t.syarat.length ? `<p class="bantu">Cuma yang ${t.syarat.map(s => SYARATMODEL[s]).join(' dan ')}.${f === 'my_avenir' ? ' Batas biayanya ikut harga model yang dipilih.' : ''}</p>` : ''}<div class="daftar-model" id="daftar-model">${isiModel()}</div>` };
};
document.addEventListener('input', e => { if (e.target.dataset?.modelcari === undefined) return; PILIH.q = e.target.value; gambarModel(); });
AKSI['ai.segar'] = () => segarModel();
AKSI['ai.pilih'] = i => {
  const m = MA().model[+i], f = PILIH.f, t = tujuanModel(f); if (!m) return; if (m.id === t.model) return toast('Model ini sudah dipakai');
  change('ai.model', { fitur: f, model: m.id }, `Model ${t.nama} diganti ke ${m.nama}`, 'Sistem', () => { if (MA().bawaan[f] !== undefined) { const lama = MA().bawaan[f]; MA().bawaan[f] = m.id; if (f === 'utama') for (const x of MA().fitur) if (x.model === lama && ['desk_brief', 'profil_emiten'].includes(x.id)) x.model = m.id; } else tujuanModel(f).model = m.id; delete D.kel.ai; });
};
