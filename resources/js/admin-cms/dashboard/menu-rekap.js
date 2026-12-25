/* ================= Rekap Sinyal Konsensus =================
   Riwayat sinyal konsensus dari Watchlist dan hasilnya. Semua saringan dihitung di layar, aturannya sama dengan file CSV dari server. */
const REKAP_STATUS = { 'TP 1': ['TP 1', 'up'], 'TP 2': ['TP 2', 'up'], 'Stop Loss': ['Stop loss', 'down'], 'Time-Out': ['Time-out', 'warn'], Active: ['Masih jalan', ''], 'Pending Entry': ['Nunggu masuk', 'mati'] };
const rekapTag = x => tag(...(REKAP_STATUS[x.status] || [x.status || 'Tanpa status', 'mati']));
const REKAP_PRESET = [['utama', 'Kelompok utama'], ['kedua', 'Kelompok kedua'], ['all', 'Semua']], REKAP_KET = { utama: 'Skor minimal 4 dan paling banyak 2 peringatan.', kedua: 'Skor tepat 3.', all: 'Semua konsensus, skor minimal 3.' };
const rekapHari = () => S.rekap ||= { dari: '', sampai: '' };
const rekapRows = () => { const { dari, sampai } = rekapHari(), a = dari ? idx(dari) : -Infinity, b = sampai ? idx(sampai) : Infinity; return K('rekap').rows.filter(x => (!dari || x.day >= a) && (!sampai || (x.day ?? -Infinity) <= b)); };
const rekapPersen = n => n == null ? '-' : `<span class="${n >= 0 ? 'up' : 'down'}">${sg(n, v => nf(v, 2))}%</span>`;
/* Jarak target atau stop loss dari harga masuk */
const rekapJarak = (x, h) => x.masuk && h ? `<small class="mt">${sg((h / x.masuk - 1) * 100, v => nf(v, 1))}%</small>` : '';
const rekapRp = n => n == null ? '-' : rpx(n);
/* Rata-rata return dibagi semua sinyal yang tampil, termasuk yang belum selesai, sama dengan hitungan di halaman lama */
function rekapAngka() {
  const l = saringan('rekap'), n = s => l.filter(x => x.status === s).length, w = l.filter(x => x.hasil > 0).length, k = l.filter(x => x.hasil < 0).length, r = l.length ? sum(l, x => x.hasil ?? 0) / l.length : 0, jalan_ = n('Active') + n('Pending Entry');
  return figs([['Win rate', w + k ? `${nf(w / (w + k) * 100, 1)}%` : '-', `${nf(w)} menang, ${nf(k)} kalah`], ['Rata-rata return', l.length ? rekapPersen(Math.round(r * 100) / 100) : '-', `per sinyal, dari ${nf(l.length)} sinyal`], ['Kena target', nf(n('TP 1') + n('TP 2')), `TP 1 ${nf(n('TP 1'))}, TP 2 ${nf(n('TP 2'))}`], ['Stop loss', nf(n('Stop Loss')), `${nf(n('Time-Out'))} time-out, ${nf(jalan_)} belum selesai`]]);
}
KEL.rekap = {
  label: 'Rekap Sinyal Konsensus', ket: 'Riwayat sinyal konsensus Watchlist: masuk di harga berapa, kena target atau stop loss, dan hasilnya.',
  judul(d) { const i = d.rows.reduce((a, x) => Math.max(a, x.day ?? -1e9), -1e9); return !d.ada ? 'Rekapnya belum dihitung' : i < -1e8 ? 'Belum ada sinyal' : T - i > 4 ? `Rekapnya baru sampai ${tgl(i)}, ${T - i} hari lalu` : `Sinyal terakhir ${tgl(i)}`; },
  alat: d => d.rows.length ? B(ic('save') + 'Ekspor CSV', 'rekap.csv') : '',
  isi(d) {
    if (!d.ada) return grid(polos(empty('Rekapnya belum ada', 'Dihitung dari riwayat Watchlist di server. Bisa sampai satu atau dua menit.', B(ic('sync') + 'Hitung rekap', 'kel:rekap.buat:x', 'main'))));
    const r = rekapHari(), t = isiDaftar('rekap');
    return grid(`<div id="rk-angka" class="rapat-">${rekapAngka()}</div>`, polos(daftar('rekap', `<p class="bantu" style="margin:-4px 0 12px">${REKAP_KET[t]}${d.dibuat == null ? '' : ` Dihitung terakhir ${thn(d.dibuat)}.`}</p><div class="rentang"><label>Dari<input class="in" type="date" id="rk-dari" data-rekap="dari" value="${esc(r.dari)}"></label><label>Sampai<input class="in" type="date" id="rk-sampai" data-rekap="sampai" value="${esc(r.sampai)}"></label><button type="button" class="link" data-do="rekap.bersih">Hapus semua saringan</button></div>`)));
  },
};
L.rekap = {
  satuan: 'sinyal', hint: 'Cari kode atau nama emiten', data: rekapRows, cari: x => `${x.kode} ${x.nama}`,
  tab: { l: 'Kelompok sinyal', opsi: () => REKAP_PRESET, cocok: (x, v) => v === 'all' || (v === 'kedua' ? x.skor === 3 : x.skor >= 4 && x.awas <= 2) },
  saring: [{ k: 'st', l: 'Semua status', o: () => Object.entries(REKAP_STATUS).map(([k, v]) => [k, v[0]]), cocok: (x, v) => x.status.toLowerCase() === v.toLowerCase() }],
  kolom: [{ l: 'Emiten', v: x => x.kode, sub: x => esc(x.nama), s: x => x.kode }, { l: 'Sinyal', v: x => x.day == null ? '-' : tgl(x.day), s: x => x.day }, { l: 'Skor', num: 1, v: x => `+${x.skor}${x.awas ? `<small class="warn">${x.awas} peringatan</small>` : ''}`, s: x => x.skor, c: x => x.skor }, { l: 'Masuk', num: 1, v: x => x.masuk == null ? '-' : `${rekapRp(x.masuk)}<small class="mt">${x.masukHari == null ? '' : tgl(x.masukHari)}</small>`, s: x => x.masuk }, ...[['tp1', 'Target 1'], ['tp2', 'Target 2'], ['sl', 'Stop loss']].map(([k, l]) => ({ l, num: 1, drop: 1, v: x => x[k] == null ? '-' : rekapRp(x[k]) + rekapJarak(x, x[k]), s: x => x[k] })), { l: 'Keluar', num: 1, v: x => x.keluar == null ? '-' : `${rekapRp(x.keluar)}<small class="mt">${x.keluarHari == null ? '' : `${tgl(x.keluarHari)}, ${x.sesi} sesi`}</small>`, s: x => x.keluar }, { l: 'Status', hp: '', pos: 'status', v: rekapTag, s: x => x.status, c: x => x.status }, { l: 'Return', hp: '', num: 1, pos: 'kanan', v: x => `<b>${rekapPersen(x.hasil)}</b>`, s: x => x.hasil }],
  grup: { kol: 'Sinyal', f: x => x.day == null ? ['-', 'Tanpa tanggal'] : perHari(y => y.day)(x) },
  detail: x => ({ title: `${esc(x.kode)}, ${esc(x.nama)}`, body: `<div><p class="big">${x.hasil == null ? 'Belum ada hasil' : rekapPersen(x.hasil)}</p><p>sinyal ${x.day == null ? 'tanpa tanggal' : tglx(x.day)}</p></div>${facts([['Status', rekapTag(x)], ['Skor bersih', `+${x.skor}`], ['Screener positif', nf(x.positif)], ['Peringatan', nf(x.awas)], ['Harga masuk', `${rekapRp(x.masuk)}${x.masukHari == null ? '' : `, ${tgl(x.masukHari)}`}`], ['Target 1', rekapRp(x.tp1) + rekapJarak(x, x.tp1)], ['Target 2', rekapRp(x.tp2) + rekapJarak(x, x.tp2)], ['Stop loss', rekapRp(x.sl) + rekapJarak(x, x.sl)], ['Harga keluar', `${rekapRp(x.keluar)}${x.keluarHari == null ? '' : `, ${tgl(x.keluarHari)}`}`], ['Ditahan', x.sesi ? `${x.sesi} sesi` : '-']])}`, foot: B(`Lihat semua sinyal ${esc(x.kode)}`, 'rekap.saja:' + x.kode) }),
  kosong: ['Nggak ada sinyal', 'Longgarkan tanggal atau ganti kelompoknya.', B('Hapus semua saringan', 'rekap.bersih')],
};
const rekapSegar = () => { const e = $('rk-angka'); if (e && K('rekap')) e.innerHTML = rekapAngka(); };
ACT['rekap.bersih'] = () => { S.l.rekap = kosongkan(); S.rekap = null; render(true); };
ACT['rekap.saja'] = k => { S.l.rekap = { ...kosongkan(), q: k, tab: 'all' }; S.rekap = null; closeD(); render(true); };
AKSI['rekap.buat'] = () => { toast('Rekapnya sedang dihitung', null, null, true); change('rekap.buat', {}, 'Rekap sinyal selesai dihitung', 'Data', () => {}); };
/* CSV dibuat server, isinya sama dengan yang diunduh dari halaman lama dan mengikuti saringan yang sedang dipakai */
ACT['rekap.csv'] = () => { const s = lst('rekap'), r = rekapHari(), a = document.createElement('a'); a.href = '/admin/watchlist-recap/export?' + new URLSearchParams({ preset: isiDaftar('rekap'), status: s.f.st || 'all', search: s.q.trim(), date_from: r.dari, date_to: r.sampai }); a.download = ''; a.click(); toast(`${nf(saringan('rekap').length)} sinyal diekspor`); };
/* Angka di atas ikut saringan. Pendengar ini terdaftar sesudah yang di menu.js, jadi saringannya sudah berubah. */
document.addEventListener('input', e => { if (e.target.dataset?.cari === 'rekap') rekapSegar(); });
document.addEventListener('change', e => { const d = e.target.dataset || {}; if (d.rekap) { rekapHari()[d.rekap] = e.target.value; Object.assign(lst('rekap'), { n: 12 }); hitungTab('rekap'); gambarTabel('rekap'); rekapSegar(); } else if (d.saring?.startsWith('rekap:')) rekapSegar(); });
