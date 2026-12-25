/* ------------------------------------------------------------------ *
 * DATA DARI SERVER
 * API.load() dipanggil sekali waktu dashboard dibuka, API.menu(id) waktu halamannya pertama kali dibuka, API.act(nama, isi) tiap ada tindakan.
 * Hari ditulis sebagai nomor: T = hari ini (WIB, dari server), T - 1 = kemarin. Bentuk datanya dibuat di app/Services/Cms.
 * ------------------------------------------------------------------ */
const CMS = window.AVENIR_CMS, RUTE = CMS.rute, ADMIN = !!CMS.saya.admin;
/*@admin*/
const AWAS_DEMO = CMS.demo ? 'Ini situs Demo. Emailnya tetap bisa sampai ke alamat asli yang ada di database Demo' : ''; // dipakai Email Marketing dan Notifikasi
/*@umum*/
const DAY = 864e5, N = 365, T = N - 1;
const TODAY = Date.parse(CMS.hari + 'T00:00:00Z');
/* Akses tanpa batas waktu dikirim server sebagai T + puluhan ribu hari */
const TANPA_BATAS = 9e4;
const at = i => new Date(TODAY + (i - T) * DAY);

async function minta(url, o = {}) {
  let r; try { r = await fetch(url, { credentials: 'same-origin', ...o, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(o.headers || {}) } }); } catch (e) { if (e?.name === 'AbortError') throw e; throw new Error('Koneksinya terputus. Belum ada yang berubah di layar ini.'); }
  if (r.redirected && /\/login\b/.test(r.url)) r = { status: 401 };
  if (r.status === 401 || r.status === 419) throw new Error('Sesi kamu habis. Muat ulang halaman, lalu masuk lagi.');
  if (r.status === 403) throw new Error('Akunmu nggak punya akses buat ini.');
  if (r.status === 413) throw new Error('Filenya terlalu besar buat server.');
  const d = await r.json().catch(() => null);
  if (!r.ok || !d) throw new Error(d?.pesan || 'Gagal, server belum bisa memprosesnya. Belum ada yang berubah.' + (d?.kode ? ` Kode: ${d.kode}.` : ''));
  return d;
}
const adaFile = v => v instanceof File || (Array.isArray(v) && v[0] instanceof File);

const API = {
  load: () => minta(RUTE.data).then(siapkan),
  menu: (id, cari) => minta(`${RUTE.menu}/${id}${cari ? '?' + new URLSearchParams(cari) : ''}`),
  isi: (jenis, id) => minta(`${RUTE.isi}/${jenis}/${id}`),
  /* Server menjawab { ref, urung }. ref dipakai waktu membatalkan. payload.kunci sama kalau tindakannya diulang, jadi nggak pernah diproses dua kali. */
  act(name, payload, sinyal) {
    const o = { method: 'POST', signal: sinyal, headers: { 'X-CSRF-TOKEN': CMS.csrf } }, isi = Object.entries(payload).filter(([, v]) => v !== undefined);
    if (isi.some(([, v]) => adaFile(v))) {
      o.body = new FormData();
      for (const [k, v] of isi) if (adaFile(v)) { if (Array.isArray(v) && v.length > 1) v.forEach(f => o.body.append(k + '[]', f)); else o.body.append(k, Array.isArray(v) ? v[0] : v); } else if (Array.isArray(v)) v.forEach(x => o.body.append(k + '[]', x)); else o.body.append(k, v == null ? '' : v === true ? '1' : v === false ? '0' : v);
    } else { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(Object.fromEntries(isi)); }
    return minta(`${RUTE.tindakan}/${name}`, o);
  },
};

/*@admin*/
/* Melengkapi data mentah: deret tayangan per tulisan dibuka jadi 365 hari, dan bagian yang nggak dikirim (khusus admin) diisi kosong */
function siapkan(d) {
  const nol = () => new Array(N).fill(0);
  for (const c of d.contents) { c.daily = nol(); for (const i in c.hari) if (i >= 0 && i < N) c.daily[i] = c.hari[i]; delete c.hari; let s = 0; c.sum = [0, ...c.daily.map(v => s += v)]; }
  const views = (c, a, b) => c.sum[Math.min(N, b + 1)] - c.sum[Math.max(0, a)];
  const kosong = { members: [], akunLain: [], akunJauh: null, peranAda: [], pendings: [], ditolak: [], bukti: {}, packages: [], sources: [], log: [], budget: [], halaman: [], jamRamai: Array.from({ length: 7 }, () => new Array(24).fill(0)), pool: { id: '', ok: false, set: false, total: 0, rows: [] }, poolLalu: [], target: 0, promoOk: '' };
  d = { ...kosong, ...d, views }; for (const k of ['web', 'unik', 'daftar', 'trial', 'r', 'a']) d.series[k] ||= nol();
  /* Diskon tanpa tanggal akhir nggak dihitung situs, jadi di sini juga dianggap harga normal */
  for (const k of d.packages) if (!k.off || k.promo == null) { k.off = 0; k.promo = null; }
  d.payments = d.members.flatMap(m => m.pays.map(p => Object.assign(p, { m: m.id }))).sort((a, b) => a.day - b.day);
  d.kel = {}; d.lapkeuBaca = {};
  return d;
}
