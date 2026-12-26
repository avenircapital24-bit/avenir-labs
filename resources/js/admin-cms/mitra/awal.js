/* ---------- Keadaan awal workspace mitra ----------
   Bentuk datanya dibuat di app/Services/Mitra/RuangMitra.php. Isinya cuma tulisan dan profil milik akun yang masuk. */
const S = { view: 'hari', tab: '', range: periodeAman(load('range')), cmp: load('cmp', true) !== false, stack: [], tbl: new Set(), kirim: false, antre: false, lawan: '', jenis: '', l: {}, bag: {}, muat: {}, naskah: {} };
/* Panel detail, diisi menu.js dan halaman.js. V = isi tiap halaman */
const DET = {}, V = {};
function siapkan(d) {
  for (const c of d.tulisan) { c.daily = new Array(N).fill(0); for (const i in c.hari) c.daily[i] = c.hari[i]; delete c.hari; let s = 0; c.sum = [0, ...c.daily.map(v => s += v)]; }
  return { ...d, kel: {}, views: (c, a, b) => c.sum[Math.min(N, b + 1)] - c.sum[Math.max(0, a)] };
}
