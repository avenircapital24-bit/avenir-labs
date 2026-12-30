// Tab Trading: konsensus screener, dukungan dengan lonjakan volume, dan 36 screener per tanggal.
import { AMBANG_NILAI, CABUT_HARI, KONS_MIN, KONS_RNG, SECTIONS, levels } from '../aturan.js';
import { esc, hari, num, pct, rp, tgl, tglPanjang, uang } from '../format.js';
import { angka, bertanda, catatan, emiten, kosong, nada, persen, persentase, pilihan, seksi, skor, strip, tabel } from './alat.js';

const kali = v => v == null ? '–' : num(v, 1) + '×', selisih = (a, b) => a && b ? persen(100 * (a / b - 1)) : '–', dariNol = v => v == null ? '–' : persen(v);
/** Kolom tabel mengikuti rumus screener, jadi angka yang tampil sama dengan yang disaring. */
const UKUR = {
  chg: ['Perubahan', r => persen(r.chg)], r3: ['3 hari', r => dariNol(r.r3)], r5: ['5 hari', r => dariNol(r.r5)],
  trend: ['Struktur', r => r.trend === 1 ? '<span class="naik">naik</span>' : r.trend === -1 ? '<span class="turun">turun</span>' : 'datar'],
  ma5p: ['vs MA5', r => dariNol(r.ma5p)], ma20p: ['vs MA20', r => dariNol(r.ma20p)], ma5: ['vs MA5', r => selisih(r.c, r.ma5)], ma10: ['vs MA10', r => selisih(r.c, r.ma10)], ma20: ['vs MA20', r => selisih(r.c, r.ma20)],
  volr: ['Volume', r => kali(r.volr)], volr20: ['Volume', r => kali(r.volr20)], freqr: ['Frekuensi', r => kali(r.freqr)], lotR: ['Lot/transaksi', r => r.lotR == null ? '–' : num(r.lotR, 2) + '×'],
  freqTr: ['Tren frekuensi', r => r.freqTr == null ? '–' : persen(r.freqTr * 100)], volTr10: ['Tren volume 10 hari', r => dariNol(r.volTr10)],
  bidof: ['Antrean', r => dariNol(r.bidof)], boSlope: ['Arah antrean', r => r.boSlope == null ? '–' : num(r.boSlope, 1) + '/hari'], fnet5: ['Asing 5 hari', r => dariNol(r.fnet5)],
  turn: ['Turnover', r => r.turn == null ? '–' : num(r.turn, 2) + '%'], mcapT: ['Kapitalisasi', r => r.mcapT == null ? '–' : 'Rp' + num(r.mcapT, 2) + ' T'],
  clsPos: ['Posisi tutup', r => r.clsPos == null ? '–' : num(r.clsPos, 0) + '%'], atr: ['Volatilitas', r => num(r.atr, 1) + '%'], rng10: ['Rentang 10 hari', r => num(r.rng10, 1) + '%'], rngPct: ['Rentang hari', r => num(r.rngPct, 1) + '%'],
  dLo: ['Dari dasar', r => dariNol(r.dLo)], dHi: ['Ke puncak', r => dariNol(r.dHi)], gap: ['Gap buka', r => dariNol(r.gap)], ext5: ['Ekstensi', r => dariNol(r.ext5)],
  lo: ['Terendah 20 hari', r => rp(r.lo)], o: ['Pembukaan', r => rp(r.o)],
};
export const LENCANA = { menarik: 'Menarik', tunggu: 'Pantau', hindari: 'Hindari' };
const AREA = { ideal: ['Area ideal', 'Harga masih menempel di rata-rata 5 hari.'], wajar: ['Masih wajar', 'Jarak ke rata-rata 5 hari belum ekstrem.'], melar: ['Sudah melar', 'Lebih dari 7% di atas MA5, rawan terlambat masuk.'] };
/** Harga pembukaan yang kosong di berkas bursa tidak ditebak: masuknya dihitung di penutupan hari itu. */
const masukKapan = k => !k.masuk ? 'masuk buka sesi berikutnya' : k.diTutup ? `masuk tutup ${tgl(k.masuk)} (harga buka tidak ada)` : 'masuk buka ' + tgl(k.masuk);
const SEMUA = SECTIONS.flatMap(S => S.items.map(F => ({ F, S })));

export function buatTrading(ctx) {
  const { meta } = ctx, akhir = meta.as_of, lalu = {};
  let host, D, R, tanggal = akhir, aktif = 'all';

  const rekamF = F => {
    const s = meta.rekam.screener[F.n], b = meta.rekam.dasar5;
    return s && s.n >= 30 ? { n: s.n, w: 100 * s.w / s.n, b: 100 * b.w / b.n } : null;
  };
  const kolomHasil = t => { if (!D.hasil) return []; const h = D.hasil[t] || []; return [persen(h[0] ?? null), persen(h[1] ?? null)]; };

  function kartuScreener(F, S) {
    const lencana = `<span class="wl-label ${S.badge}">${LENCANA[S.badge]}</span>`, judul = `<h3>${esc(F.n)}</h3>${lencana}<button type="button" class="wl-info" data-info="${esc(F.n)}" aria-label="Penjelasan ${esc(F.n)}">i</button>`;
    if (D.kena[F.n] === null) return `<article class="wl-kartu"><header><div>${judul}</div></header>${kosong('Belum tersedia', 'Screener ini memakai volume antrean bid dan offer, dan datanya belum ada di database Avenir.')}</article>`;
    const panjang = F.hold > CABUT_HARI, daftar = panjang ? D.panjang[F.n] || [] : (D.kena[F.n] || []).map(t => R.get(t)).filter(Boolean), rk = rekamF(F);
    const kol = [...new Set(['chg', ...F.cols.filter(k => UKUR[k])])].slice(0, 6);
    const kepala = ['Saham', ...(panjang ? ['Muncul', 'Harga sinyal'] : []), 'Terakhir', ...(panjang ? ['Sejak sinyal'] : []), ...kol.map(k => UKUR[k][0]), 'Nilai', 'Skor', ...(D.hasil ? ['Sesi berikut', 'Sampai kini'] : [])];
    const baris = daftar.map(r => [emiten(r.t, r.n), ...(panjang ? [`${tgl(r.sigDate)}<small>${r.age ? r.age + ' sesi lalu' : 'hari ini'}</small>`, rp(r.sigPx)] : []), `<b>${rp(panjang ? r.nowPx || r.c : r.c)}</b>`, ...(panjang ? [persen(r.since)] : []), ...kol.map(k => UKUR[k][1](r)), num(r.val / 1e9, 1) + ' B', skor(D.skor[r.t] ?? 0, R.has(r.t) ? r.t : null), ...kolomHasil(r.t)]);
    return `<article class="wl-kartu"><header><div>${judul}</div><span>${daftar.length} saham${panjang ? `, ${F.hold} sesi terakhir` : ''}</span></header>
      <p class="wl-rekam">${esc(F.mech)} · ${rk ? `naik dalam 5 sesi <b>${num(rk.w, 0)}%</b>, pasar ${num(rk.b, 0)}% <span class="${nada(Math.round(rk.w - rk.b))}">(${bertanda(Math.round(rk.w - rk.b))} poin)</span>` : 'rekam jejak belum cukup'}</p>
      ${daftar.length ? tabel(kepala, baris, F.n) : kosong('Tidak ada saham yang memenuhi kriteria pada penutupan ini.')}</article>`;
  }

  function kartuKonsensus(k, keluar) {
    const r = R.get(k.t); if (!r) return '';
    const L = levels(r), h = D.hasil?.[k.t];
    return `<button type="button" class="wl-kons${keluar ? ' keluar' : ''}" data-saham="${k.t}">
      <span class="atas"><b>${k.t}</b>${skor(k.net)}</span><span class="wl-nama">${esc(r.n)}</span>
      <span class="harga"><b>${rp(r.c)}</b>${persen(r.chg)}</span>
      <span class="ket">Sinyal ${tgl(k.sinyal)}, ${masukKapan(k)}, hari ke-${k.umur + 1}${k.hold > CABUT_HARI ? ' dari ' + k.hold : ''}${k.ret != null ? `, ${persen(k.ret)} sejak masuk` : ''}${k.sebab ? `, <span class="turun">${esc(k.sebab)}</span>` : ''}${k.peringatan ? `, <span class="turun">${k.peringatan} peringatan</span>` : ''}</span>
      ${L ? `<span class="level"><span>Area entri</span><b>${rp(L.dari)}–${rp(L.sampai)}</b><em class="${L.status}">${AREA[L.status][0]}</em><span>Target 1</span><b class="naik">${rp(L.tp1)}</b><em>${pct(100 * (L.tp1 / r.c - 1))}</em><span>Target 2</span><b class="naik">${rp(L.tp2)}</b><em>${pct(100 * (L.tp2 / r.c - 1))}</em><span>Batas risiko</span><b class="turun">${rp(L.batas)}</b><em>${pct(100 * (L.batas / r.c - 1))}</em></span>${L.resisten ? `<span class="ket">Resisten 20 hari di ${rp(L.resisten)}</span>` : ''}` : ''}
      ${h ? `<span class="ket">Sesi berikut ${persen(h[0] ?? null)}, sampai kini ${persen(h[1] ?? null)}</span>` : ''}
      <span class="ket">${k.positif.slice(0, 3).map(esc).join(', ')}${k.positif.length > 3 ? `, +${k.positif.length - 3} lagi` : ''}</span></button>`;
  }

  function konsensus() {
    const { aktif: a, cabut } = D.konsensus, kuat = a.filter(k => k.net >= KONS_MIN), cukup = a.filter(k => k.net < KONS_MIN), rk = meta.rekam.konsensus, d3 = meta.rekam.dasar3;
    const ukur = k => k?.n >= 30 ? `naik dalam 3 sesi ${persentase(k.w, k.n)} dari ${num(k.n, 0)} kejadian, pasar ${persentase(d3.w, d3.n)}` : 'rekam jejak masih dikumpulkan';
    const grup = (judul, ket, isi) => `<h3 class="wl-grup">${judul} <span>${ket}</span></h3>${isi}`;
    return seksi('Konsensus screener', `Skor bersih = jumlah screener yang menandai saham dikurangi screener peringatan. Hanya saham dengan rentang harian di bawah ${KONS_RNG}%.`) +
      grup(`Skor +${KONS_MIN} ke atas`, ukur(rk.kuat), kuat.length ? `<div class="wl-kisi kecil">${kuat.slice(0, 12).map(k => kartuKonsensus(k)).join('')}</div>` : catatan(`Tidak ada pada penutupan ini. Itu terjadi pada ${meta.rekam.tanpaKuat} dari ${meta.rekam.hari} sesi yang dinilai.`)) +
      (cukup.length ? grup(`Skor +${KONS_MIN - 1}`, ukur(rk.cukup), `<div class="wl-kisi kecil">${cukup.slice(0, 8).map(k => kartuKonsensus(k)).join('')}</div>`) : '') +
      (cabut.length ? grup('Dikeluarkan', 'menembus batas risiko, atau belum bergerak sampai masa pantaunya habis', `<div class="wl-kisi kecil">${cabut.slice(0, 6).map(k => kartuKonsensus(k, true)).join('')}</div>`) : '');
  }

  function dukungan() {
    const d = D.dukungan;
    return seksi('Dukungan dan lonjakan volume', 'Harga maksimal 1,5% dari MA20 atau dari harga terendah riwayat halaman ini, dengan volume lebih dari 1,5× rata-rata 20 hari.') +
      `<article class="wl-kartu"><header><div><h3>${d.penuh} sinyal penuh</h3></div><span>${d.calon} saham dekat dukungan</span></header>${d.daftar.length ? tabel(['Saham', 'Harga', 'Dukungan', 'Nilai dukungan', 'Jarak', 'Volume', 'Nilai transaksi'], d.daftar.map(x => [emiten(x.t, x.n), rp(x.px), x.jenis === 'lo' ? 'Terendah' : 'MA20', rp(x.acuan), pct(x.jarak, 2), kali(x.rasio), uang(x.nilai)]), 'Saham di dekat dukungan') : kosong('Tidak ada saham yang memenuhi kedua syarat pada sesi ini.')}</article>`;
  }

  function daftarScreener() {
    host.querySelector('[data-isi]').innerHTML = SECTIONS.filter(S => aktif === 'all' || S.id === aktif).map(S => seksi(esc(S.n), esc(S.sub)) + `<div class="wl-kisi">${S.items.map(F => kartuScreener(F, S)).join('')}</div>`).join('');
    host.querySelectorAll('[data-seksi]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.seksi === aktif)));
  }

  function lukis() {
    const jumlah = id => SECTIONS.find(S => S.id === id).items.reduce((a, F) => a + (D.kena[F.n]?.length || 0), 0), lebar = D.lolos ? Math.round(100 * D.naik / D.lolos) : 0;
    const kondisi = !D.lolos ? ['Belum bisa dinilai', ''] : lebar >= 60 ? ['Luas menguat', 'naik'] : lebar >= 45 ? ['Terbagi rata', 'sedang'] : ['Tekanan jual', 'turun'];
    let nx = new Date(tanggal + 'T00:00:00Z'); do nx.setUTCDate(nx.getUTCDate() + 1); while ([0, 6].includes(nx.getUTCDay()));
    const pakai = nx.toISOString().slice(0, 10);
    host.innerHTML = `<div class="wl-bar"><label>Penutupan<select data-tanggal>${pilihan(meta.tanggal.slice().reverse().map(d => [d, `${hari(d)}, ${tglPanjang(d)}${d === akhir ? ' (terbaru)' : ''}`]), tanggal)}</select></label><p>${tanggal === akhir ? `Untuk sesi ${hari(pakai)}, ${tglPanjang(pakai)}, bila bursa buka` : 'Daftar lampau'}</p></div>
      ${D.arsip ? catatan(`<b>Anda melihat daftar lampau.</b> Pada sesi berikutnya ${D.arsip.naik} dari ${D.arsip.n} saham tersaring ditutup menguat (${persentase(D.arsip.naik, D.arsip.n)})${D.arsip.nKons ? `, dan dari kelompok konsensus ${D.arsip.naikKons} dari ${D.arsip.nKons} (${persentase(D.arsip.naikKons, D.arsip.nKons)})` : ''}.`, 'sorot') : ''}
      ${D.tanpaVolume ? catatan('Volume dan nilai transaksi sesi ini belum ada di database, jadi screener belum bisa dihitung untuk tanggal ini.', 'sorot') : ''}
      ${strip([angka('Kondisi bursa', kondisi[0], D.lolos ? `${lebar}% saham tersaring menguat` : '', kondisi[1]), angka('Lolos saringan', num(D.lolos, 0), `dari ${num(meta.emiten, 0)} saham, nilai minimal Rp1 B`), angka('Ditutup menguat', num(D.naik, 0), 'dari yang tersaring'), angka('Peluang tertinggi', num(jumlah('hit'), 0), 'tanda dari screener utama'), angka('Pantau dulu', num(jumlah('wait'), 0), 'butuh konfirmasi arah'), angka('Dihindari', num(jumlah('avoid'), 0), 'tanda dari screener peringatan')])}
      ${konsensus()}${dukungan()}
      <nav class="wl-nav" aria-label="Kelompok screener"><button type="button" data-seksi="all">Semua screener</button>${SECTIONS.map(S => `<button type="button" data-seksi="${S.id}">${esc(S.n)}</button>`).join('')}</nav><div data-isi></div>`;
    daftarScreener();
  }

  function info(nama) {
    const { F, S } = SEMUA.find(x => x.F.n === nama), rk = rekamF(F);
    ctx.dialog(`<h2>${esc(F.n)}</h2><p class="wl-sub"><span class="wl-label ${S.badge}">${LENCANA[S.badge]}</span> ${esc(F.mech)}, kelompok ${esc(S.n)}</p><p>${F.d}</p>` + (rk ? `<h3>Rekam jejak 5 sesi</h3>` + strip([angka('Screener ini', num(rk.w, 1) + '%', 'ditutup lebih tinggi'), angka('Semua saham tersaring', num(rk.b, 1) + '%'), angka('Selisih', bertanda(Number((rk.w - rk.b).toFixed(1))).replace('.', ',') + ' poin', '', nada(rk.w - rk.b)), angka('Jumlah sinyal', num(rk.n, 0), `sejak ${tgl(meta.rekam.dari)}`)]) : catatan('Rekam jejak belum cukup, atau screener ini belum bisa dihitung.')) + catatan('Rekam jejak dihitung ulang dari harga di database setiap data bertambah. Kinerja masa lalu tidak menjamin hasil berikutnya.'));
  }

  function rincian(t) {
    const r = R.get(t); if (!r) return;
    const net = D.skor[t] ?? 0, L = net >= KONS_MIN - 1 ? levels(r) : null, k = [...D.konsensus.aktif, ...D.konsensus.cabut].find(x => x.t === t);
    const kena = b => SEMUA.filter(x => x.S.badge === b && D.kena[x.F.n]?.includes(t)), grup = (b, l) => kena(b).length ? `<h3>${l}</h3><ul class="wl-keping">${kena(b).map(x => `<li class="${b}">${esc(x.F.n)}<small>${esc(x.F.mech)}</small></li>`).join('')}</ul>` : '';
    const a = (l, v) => angka(l, v);
    ctx.dialog(`<h2>${t}</h2><p class="wl-sub">${esc(r.n)}</p><p class="wl-harga"><b>${rp(r.c)}</b>${persen(r.chg)} ${skor(net)}</p>${k ? `<p class="wl-sub">Sinyal konsensus ${tgl(k.sinyal)}, ${masukKapan(k)}${k.ret != null ? `, ${pct(k.ret)} sejak masuk` : ''}.</p>` : ''}` +
      strip([a('vs MA5', dariNol(r.ma5p)), a('vs MA20', dariNol(r.ma20p)), a('Volume', kali(r.volr) + ' rata-rata'), a('Nilai transaksi', uang(r.val)), a('Return 5 hari', dariNol(r.r5)), a('Volatilitas 20 hari', num(r.atr, 1) + '%'), ...(r.bidof != null ? [a('Antrean beli vs jual', dariNol(r.bidof))] : []), a('Asing 5 hari', r.fnet5 == null ? '–' : persen(r.fnet5) + ' dari volume'), a('Tren frekuensi', r.freqTr == null ? '–' : persen(r.freqTr * 100)), a('Posisi tutup', r.clsPos == null ? '–' : num(r.clsPos, 0) + '% rentang'), a('Turnover', r.turn == null ? '–' : num(r.turn, 2) + '%'), a('Kapitalisasi', r.mcapT == null ? '–' : 'Rp' + num(r.mcapT, 2) + ' T')]) +
      (L ? `<h3>Area entri dan target</h3>` + strip([a('Area entri', `${rp(L.dari)}–${rp(L.sampai)}`), a('Penilaian area', AREA[L.status][0]), angka('Target 1', rp(L.tp1), pct(100 * (L.tp1 / r.c - 1)) + ', 1,5× volatilitas', 'naik'), angka('Target 2', rp(L.tp2), pct(100 * (L.tp2 / r.c - 1)) + ', 3× volatilitas', 'naik'), angka('Batas risiko', rp(L.batas), pct(100 * (L.batas / r.c - 1)), 'turun')]) + catatan(AREA[L.status][1]) : '') +
      grup('menarik', 'Layak ditelusuri') + grup('tunggu', 'Pantau dulu') + grup('hindari', 'Sebaiknya dihindari') + catatan(`Penutupan ${tglPanjang(tanggal)}. ${SEMUA.length - meta.belumDihitung.length} dari ${SEMUA.length} screener dijalankan.`));
  }

  async function muat() {
    const minta = tanggal, isi = lalu[minta] ||= await ctx.ambil('hari/' + minta);
    if (minta !== tanggal) return;
    D = isi; R = new Map(D.baris.map(b => { const r = Object.fromEntries(D.kolom.map((k, i) => [k, b[i]])); return [r.t, r]; }));
    lukis();
  }
  return {
    async buka(h) {
      if (!host) {
        host = h;
        host.addEventListener('change', e => { if (e.target.matches('[data-tanggal]')) { tanggal = e.target.value; ctx.jaga(host, muat); } });
        host.addEventListener('click', e => {
          const b = e.target.closest('[data-info],[data-saham],[data-seksi]'); if (!b) return;
          if (b.dataset.info) info(b.dataset.info); else if (b.dataset.saham) rincian(b.dataset.saham); else { aktif = b.dataset.seksi; daftarScreener(); }
        });
      }
      if (!D) await muat();
    },
  };
}
