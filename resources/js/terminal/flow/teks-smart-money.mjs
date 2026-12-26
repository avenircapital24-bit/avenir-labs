/**
 * Kalimat dan kotak bacaan kartu Avenir Smart Money, dari hasil smartMoney(). Isinya sama dengan versi v4.4;
 * dipisah dari tampilannya supaya bisa diuji langsung dengan node.
 */
import { arahSeri, FASE } from './smart-money.mjs';
import { persen, persenTanda, rasio, rupiah, tanggal } from './format.mjs';

const HIJAU = '#22c98d', MERAH = '#ff5c72', KUNING = '#e0a940', REDUP = 'var(--text-dim)';
const nol = v => (v == null || !Number.isFinite(v) ? '-' : Math.round(v).toLocaleString('id-ID'));
const adv = v => (v >= 0 ? '+' : '−') + Math.round(Math.abs(v) * 100) + '% ADV';
const hari = v => (v >= 999 ? '>999' : v < 1 ? '<1' : nol(v));
const huruf = x => x.replace(/[*+-]/g, '');
const JUAL = ['distribusi', 'redistribusi', 'markdown'], BELI = ['akumulasi', 'reakumulasi', 'markup'];

/** Skenario tiap fase, dipakai saat bacaan 20 sesi belum menunjuk apa-apa (PRD bab 9). */
function skenario(r) {
  const L = r.dow.L ? nol(r.dow.L.p) : null, H = r.dow.H ? nol(r.dow.H.p) : null, m60 = r.m60 ? nol(r.m60) : null, atas = nol(r.atas30), bawah = nol(r.bawah30);
  switch (r.fase) {
    case 'distribusi': return 'Skenario umum: harga terkoreksi. ' + (L ? `Selama bertahan di atas swing low ${L}${m60 ? ` dan MA60 ${m60}` : ''}, koreksi masih bisa membentuk higher low (teori Dow). Tembus di bawah ${L} berarti struktur naik rusak.` : m60 ? `Pantau MA60 ${m60} sebagai batas koreksi sehat.` : '');
    case 'akumulasi': return `Konfirmasi markup bila harga menembus resistance rentang ${atas}. Skenario batal bila menembus support ${bawah}.`;
    case 'reakumulasi': return `Lanjutan tren naik terkonfirmasi bila menembus ${atas}. Waspada bila menembus ${bawah}${m60 ? ` atau MA60 ${m60}` : ''}.`;
    case 'redistribusi': return `Lanjutan penurunan bila menembus ${bawah}. Tanda berbalik bila menembus ${atas} disertai big money membeli.`;
    case 'markup': return `Tren naik${r.dow.st === 'naik' ? ' dengan struktur HH dan HL' : ''}${L ? `, pantau higher low di atas ${L}` : ''}. Tanda distribusi: intensitas merah tinggi berulang atau LPM berbalik turun.`;
    case 'markdown': return `Tren turun${r.dow.st === 'turun' ? ' dengan struktur LH dan LL' : ''}${H ? `, lower high di bawah ${H}` : ''}. Tunggu tanda akumulasi: LPM naik saat harga mendatar.`;
    default: return `Tunggu konfirmasi: tembus ${atas} atau ${bawah}${r.silang ? ` (${r.silang.t.toLowerCase()} cross MA20 dan MA60 baru terjadi)` : ''}.`;
  }
}

function gabungan(s) {
  const { jenis, net, ubahHarga } = s.baca, t = s.tampung, h = persenTanda(ubahHarga);
  const penyumbang = t.penyumbang.length ? ` (penyumbang ${t.penyumbang.map(x => `${x.kode} ${Math.round(x.porsi * 100)}%`).join(', ')})` : '';
  const pola = `${persen(t.beli, 0)} net beli datang dari pembeli dengan nilai per transaksi di atas kebiasaannya${t.tinggi ? `, serentak di banyak broker (${t.serentak} dari 20 hari)` : ''}${penyumbang}`;
  return {
    pindah: `barang berpindah ke pembeli besar. Big money lama net jual, tetapi ${pola}`,
    pembeli: `pembeli besar masuk. ${pola}`,
    akumulasi: `akumulasi big money (net beli ${adv(net)} dalam 20 sesi)${ubahHarga >= 0.15 ? `, harga sudah naik ${h}` : ''}`,
    antar: `perpindahan antar pemain besar. Pembeli dan penjual sama-sama bertransaksi jauh di atas kebiasaannya${penyumbang}`,
    distribusi: `distribusi terkonfirmasi harga. Big money net jual ${adv(net)}, pembeli bertransaksi biasa, dan tren harga turun (${h})`,
    berkurang: `big money berkurang (net jual ${adv(net)}), belum dikonfirmasi harga, bukan sinyal jual`,
    'naik-tanpa': `kenaikan ${h} tanpa jejak pembeli besar`,
    'turun-tanpa': `penurunan ${h} tanpa jejak penjual besar`,
  }[jenis] ?? null;
}

function judul(s) {
  const f = s.kini.fase, nama = FASE[f][1], j = s.baca.jenis, jual = JUAL.includes(f), beli = BELI.includes(f);
  if (j === 'pindah') return ['↔', HIJAU, 'Barang berpindah ke pembeli besar'];
  if (j === 'pembeli' && !beli) return ['↑', HIJAU, 'Pembeli besar masuk'];
  if (j === 'akumulasi' && jual) return ['↑', HIJAU, 'Akumulasi big money'];
  if (j === 'antar') return ['↔', KUNING, 'Perpindahan antar pemain besar'];
  if (j === 'distribusi') return ['↓', MERAH, `Distribusi terkonfirmasi harga${beli ? ` (fase dari LPM masih ${nama.toLowerCase()})` : ''}`];
  if (j === 'berkurang' && jual) return ['↓', REDUP, 'Big money berkurang, belum dikonfirmasi harga'];
  if (j === 'berkurang' && beli) return ['—', KUNING, `${nama}, tetapi big money berkurang dalam 20 sesi terakhir`];
  if (j === 'naik-tanpa' && beli) return ['↑', KUNING, `${nama}, tetapi kenaikan 20 sesi terakhir tanpa jejak pembeli besar`];
  return ['—', f === 'netral' ? REDUP : FASE[f][0], nama];
}

/** Versi pendek untuk layar: satu status dan satu kalimat. Bacaan lengkapnya tetap di `judul` dan `kalimat`. */
function pendek(s) {
  const { jenis: j, net, ubahHarga: u } = s.baca, f = s.kini.fase, jual = JUAL.includes(f), beli = BELI.includes(f), nama = FASE[f][1], pct = v => Math.round(Math.abs(v) * 100) + '% ADV';
  const status = j === 'pindah' ? 'Barang berpindah ke pembeli besar' : j === 'pembeli' && !beli ? 'Pembeli besar masuk' : j === 'akumulasi' && jual ? 'Akumulasi big money'
    : j === 'antar' ? 'Perpindahan antar pemain besar' : j === 'distribusi' ? 'Distribusi' : j === 'berkurang' && jual ? 'Big money berkurang' : `Fase ${nama.toLowerCase()}`;
  if (u == null) return { status, inti: skenario(s.kini) };
  const h = Math.abs(u) < 0.0005 ? 'harga tetap' : `harga ${u > 0 ? 'naik' : 'turun'} ${persen(Math.abs(u))}`, arus = Math.abs(net) < 0.05 ? 'Big money hampir seimbang' : `Big money net ${net > 0 ? 'beli' : 'jual'} ${pct(net)}`;
  const inti = {
    pindah: `Big money lama net jual ${pct(net)}, pembeli besar menampung.`, pembeli: `${persen(s.tampung.beli, 0)} net beli dari transaksi besar, ${h}.`,
    antar: `Pembeli dan penjual sama-sama bertransaksi besar, ${h}.`, berkurang: beli ? `Tetapi big money net jual ${pct(net)} dalam 20 sesi.` : `${arus}, belum dikonfirmasi harga.`,
    'naik-tanpa': `${beli ? 'Tetapi harga' : 'Harga'}${h.slice(5)} tanpa jejak pembeli besar.`, 'turun-tanpa': `${h[0].toUpperCase() + h.slice(1)} tanpa jejak penjual besar.`,
  }[j] ?? `${arus}, ${h} dalam 20 sesi.`;
  return { status, inti };
}

export function teksSmartMoney(s) {
  const { R, P, kini: k, tampung: t, n } = s, harga = P.c[k.i], [panah, warna, kepala] = judul(s), g = gabungan(s), arah = arahSeri(R.map(r => r.lpm));
  const jml = (a, x) => a.reduce((q, r) => q + (r.g[x] ?? 0), 0), w20 = R.slice(-20), sisi = { as: jml(w20, 'as') / k.adv, ri: jml(w20, 'ri') / k.adv, bm: k.net20 / k.adv };
  const lawan = Math.abs(sisi.as) >= 0.5 && Math.abs(sisi.bm) >= 0.1 && Math.sign(sisi.as) !== Math.sign(sisi.bm)
    ? ` Sisi lawan 20 sesi: institusi asing net ${sisi.as < 0 ? 'jual' : 'beli'} ${Math.round(Math.abs(sisi.as) * 100)}% ADV (${rupiah(jml(w20, 'as'))})${Math.abs(sisi.ri) >= 0.1 ? `, ritel ${sisi.ri > 0 ? 'menampung' : 'melepas'} ${Math.round(Math.abs(sisi.ri) * 100)}% ADV` : ''}, big money ${adv(sisi.bm)}.` : '';

  const DOW = { naik: 'HH dan HL (naik)', turun: 'LH dan LL (turun)', 'patah-naik': 'struktur naik rusak', 'patah-turun': 'struktur turun patah', campur: 'campuran' };
  const struktur = { nama: 'Struktur harga', inti: k.m20 ? `${harga >= k.m20 ? 'Di atas' : 'Di bawah'} MA20 ${nol(k.m20)}` : `Harga ${nol(harga)}`, nilai: { naik: '↑ Tren naik', turun: '↓ Tren turun', transisi: '— Transisi' }[k.trenMA], warna: { naik: HIJAU, turun: MERAH }[k.trenMA], baris: [
    `Harga ${nol(harga)}${k.m20 ? ` ${harga >= k.m20 ? '>' : '<'} MA20 ${nol(k.m20)}` : ''}${k.m60 ? `, MA20 ${k.m20 >= k.m60 ? '>' : '<'} MA60 ${nol(k.m60)}` : ''}`,
    k.silang && `${k.silang.t} cross ${tanggal(k.silang.d)}`,
    `Dow: ${DOW[k.dow.st]}${k.dow.L ? `, swing low ${nol(k.dow.L.p)}` : ''}${k.dow.H ? `, swing high ${nol(k.dow.H.p)}` : ''}` ] };

  const m30 = Math.min(30, n), tipis = s.baca.tipis;
  const tren = { nama: `Tren LPM ${m30} sesi`, inti: arah === 'naik' && k.trenMA === 'turun' ? 'Beda arah dari harga' : `Harga ${k.kondisi === 'sideways' ? 'sideways' : k.kondisi ? persenTanda(k.ubah30) : '-'}`, nilai: `${{ naik: '↑ Naik', turun: '↓ Turun', datar: '— Datar' }[arah]}${tipis ? ' (tipis)' : ''}`, warna: tipis ? null : { naik: HIJAU, turun: MERAH }[arah], baris: [
    `Harga ${m30} sesi ${k.kondisi === 'sideways' ? 'sideways' : k.kondisi ? persenTanda(k.ubah30) : '-'}, net beli ${s.beli20} dari 20 sesi`,
    arah === 'naik' && k.trenMA === 'turun' && { teks: 'Berlawanan dengan arah harga', warna: KUNING } ] };

  const kd = k.g.kd, cari = x => kd.filter(q => q.endsWith(x)).slice(0, 3).map(huruf).join(', '), beli = cari('+'), jual = cari('-'), besar = kd[0];
  const takSelaras = besar && k.g.nb > 1 && k.pindah < 50 && ((k.hari === 'jual' && k.g.np > k.g.nb / 2) || (k.hari === 'beli' && k.g.np < k.g.nb / 2));
  const kini = { nama: 'Intensitas hari ini', inti: `Aktivitas ${rasio(k.intensitas)} biasa`, lengkap: k.hari === 'diam' && 'Tidak ada transaksi big money', nilai: k.hari === 'diam' ? 'Tidak ada' : `${{ beli: 'Net beli', jual: 'Net jual', seimbang: 'Seimbang' }[k.hari]} ${Math.abs(k.bp) < 0.005 ? '0%' : persenTanda(k.bp, 0)} ADV`, warna: { beli: HIJAU, jual: MERAH }[k.hari], broker: kd.slice(0, 6).map(x => ({ kode: huruf(x), beli: x.endsWith('+') })), baris: [
    `Aktivitas ${rasio(k.intensitas)} biasa, ${k.g.np} dari ${k.g.nb} broker net beli`,
    `5 sesi: net ${persenTanda(k.net5, 0)} ADV`,
    beli && jual && (k.pindah >= 50 ? `±${nol(k.pindah)} lot pindah tangan antar big money (${jual} ke ${beli})` : `Penjual: ${jual}. Penampung: ${beli}`),
    takSelaras && `Nilai terbesar dari ${huruf(besar)} (${besar.endsWith('+') ? 'beli' : 'jual'})` ] };

  const pb = t.beli, pj = t.jual;
  const tampung = { nama: 'Penampung 20 sesi', inti: pj == null ? '' : `Sisi jual ${persen(pj, 0)}`, nilai: `Pola besar ${persen(pb, 0)}`, warna: pb >= 0.5 ? HIJAU : null, baris: [
    `Net beli dari broker dengan nilai per transaksi ≥2× kebiasaannya ${persen(pb, 0)}, net jual pola serupa ${persen(pj, 0)}`,
    t.penyumbang.length > 0 && `Penyumbang dari total net beli: ${t.penyumbang.map(x => `${x.kode} ${Math.round(x.porsi * 100)}%`).join(', ')}`,
    t.serentak != null && `Serentak ≥3 broker: ${t.serentak} dari 20 hari (biasanya ±${t.biasa.toLocaleString('id-ID', { maximumFractionDigits: 1 })})`,
    pb != null && { tebal: true, teks: pb - pj >= 0.15 ? 'Barang lebih banyak diserap transaksi bernilai besar' : pj - pb >= 0.15 ? 'Penjual bernilai transaksi besar melepas ke transaksi biasa (indikasi distribusi)' : 'Transaksi bernilai besar di kedua sisi relatif seimbang' } ] };

  const d = k.dte, ada = k.inv > 0, lalu = R[Math.max(0, n - 6)];
  const isi = { naik: 'inventory bertambah', turun: 'inventory berkurang', datar: 'inventory stabil' }[k.trenInv];
  const lama = k.trenDte === 'turun' && k.trenInv !== 'turun' ? ', waktu keluar memendek karena volume naik' : k.trenDte === 'naik' && k.trenInv !== 'naik' ? ', waktu keluar memanjang karena volume turun' : '';
  const beban = { nama: 'Beban inventory (DTE)', inti: ada ? (k.cost > 0 ? `Average cost ${nol(k.cost)}` : `Inventory ±${nol(k.inv)} lot`) : 'Tidak ada inventory', nilai: ada ? `±${hari(d.dasar)} hari` : '-', warna: ada && d.dasar >= 20 ? KUNING : null, baris: [
    ada && `Rentang ${hari(d.cepat)} sampai ${hari(d.lambat)} hari, 5 sesi lalu ±${hari(k.dteLalu ?? 0)}`,
    !ada ? 'Tidak ada inventory estimasi' : arah === 'turun' && d.dasar >= 20 && k.trenInv !== 'naik' ? 'Distribusi saat inventory masih berat, risiko dipantau' : arah === 'turun' && k.trenInv === 'turun' ? 'Pelepasan inventory terserap pasar' : isi[0].toUpperCase() + isi.slice(1) + lama,
    ada && `Inventory ±${nol(k.inv)} lot (${k.inv >= lalu.inv ? '+' : '−'}${nol(Math.abs(k.inv - lalu.inv))} lot dalam 5 sesi)`,
    ada && k.cost > 0 && `Average cost ${nol(k.cost)} (harga ${persenTanda(harga / k.cost - 1)})` ] };

  return { ...pendek(s), panah, warna, judul: kepala, fase: FASE[k.fase][1], per: k.d, kalimat: g ? `Bacaan 20 sesi: ${g}.` : skenario(k) + lawan, tegas: !!g,
    kotak: [struktur, tren, kini, tampung, beban].map(x => ({ ...x, baris: x.baris.filter(Boolean).map(b => (typeof b === 'string' ? { teks: b } : b)) })) };
}
