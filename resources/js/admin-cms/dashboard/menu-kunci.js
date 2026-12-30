/* ================= Kunci API (Web Settings, bagian Kunci API) =================
   Kunci cuma dikirim, nggak pernah dibaca balik. Yang datang dari server cuma terisi atau belum, asalnya, dan empat karakter terakhirnya.
   Kolom password nggak ikut draf, jadi nggak tersimpan di browser. */
const KA = () => K('kunciapi'), cariKunci = id => KA()?.rows.find(x => x.id === id);
const kaStatus = x => x.dari ? `<span>Terisi${x.akhir ? `, berakhiran <b>${esc(x.akhir)}</b>` : ''}</span><br><span class="mt">${x.dari === 'cms' ? `Dari CMS${x.ubah != null ? `, disimpan ${thn(x.ubah)}` : ''}` : 'Dari pengaturan server'}</span>` : '<span class="warn">Belum diisi</span>';
const kotakKunci = x => { const c = x.cek; return `<div id="ka-${esc(x.id)}">${facts([['Kunci', kaStatus(x)], ...(x.rusak ? [['Perhatian', '<span class="warn">Kunci yang disimpan di CMS nggak bisa dibuka lagi. Isi ulang.</span>']] : []), ...(c ? [['Sambungan', c.muat ? '<span class="mt">Mengetes...</span>' : `<span class="${c.ok ? 'up' : 'warn'}">${esc(c.pesan)}</span>`]] : [])])}<div class="alat" style="margin:12px 0 0">${B(x.dari === 'cms' ? 'Ganti kunci' : 'Isi kunci', 'open:form:kunciapi:' + x.id, x.dari ? '' : 'main')}${x.dari ? B('Tes', 'kel:kunci.tes:' + x.id) : ''}${x.dari === 'cms' || x.rusak ? B('Hapus', 'open:yakin:kunci.hapus:' + x.id, 'bad') : ''}</div></div>`; };
function panelKunci() {
  const grup = [...new Set(KA().rows.map(x => x.kelompok))];
  return grid(polos('<p class="bantu" style="margin:0">Yang diisi di sini dipakai lebih dulu daripada kunci di server. Setelah disimpan, kuncinya nggak pernah ditampilkan lagi. Kunci pembayaran, email, login, dan database tetap diatur di server. Kunci OpenRouter ada di <a class="link" href="#kelola-setting-ai">Model AI</a>.</p>'), ...grup.flatMap(g => KA().rows.filter(x => x.kelompok === g).map(x => sec(esc(x.nama), `${esc(g)}. ${esc(x.guna)}.${x.opsional ? ' Boleh dikosongkan.' : ''}${x.jatah ? ' Sekali tes memakai satu jatah panggilan.' : ''}`, kotakKunci(x), '', 'w6'))));
}
const kaGanti = r => { const l = KA()?.rows, i = l?.findIndex(x => x.id === r.id) ?? -1; if (i >= 0) l[i] = r; delete D.kel.makro; };
F.kunciapi = {
  judul: x => `${x.dari === 'cms' ? 'Ganti' : 'Isi'} kunci ${esc(x.nama)}`, ambil: r => cariKunci(r),
  pesan: x => `${x.dari === 'env' ? 'Sekarang memakai kunci dari server. Yang diisi di sini langsung menggantikannya. ' : ''}Salin utuh dari akun ${esc(x.nama)}.`,
  isi: x => [{ k: 'isi', l: 'Kunci API', t: 'password', max: 600, p: x.dari ? 'Tersimpan' : '', h: x.dari ? 'Kosongkan kalau nggak jadi diganti' : '' }],
  cek: (v, x) => v.isi ? v.isi.replace(/[\s"'<>]/g, '').length < 8 ? ['isi', 'Kuncinya terlalu pendek, salin utuh'] : null : x.dari ? null : ['isi', 'Kuncinya belum diisi'],
  simpan: (v, x) => v.isi ? { nama: 'kunciapi.simpan', data: { id: x.id, isi: v.isi }, pesan: `Kunci ${x.nama} disimpan`, jenis: 'Sistem', fn: ref => { kaGanti(ref.baris); setTimeout(() => AKSI['kunci.tes'](x.id)); } } : void (closeD(), toast('Kuncinya nggak berubah')),
};
AKSI['kunci.tes'] = id => {
  const d = KA(), x = cariKunci(id); if (!x || x.cek?.muat) return;
  const pasangCek = c => { const y = cariKunci(id), e = $('ka-' + id); if (!y || KA() !== d) return; y.cek = c; if (e) e.outerHTML = kotakKunci(y); };
  pasangCek({ muat: 1 }); API.menu('kunciapi', { tes: id }).then(r => pasangCek(r.tes)).catch(e => pasangCek({ ok: false, pesan: e.message }));
};
YAKIN['kunci.hapus'] = id => { const x = cariKunci(id); return x && { judul: `Hapus kunci ${esc(x.nama)}?`, isi: 'Yang dihapus cuma kunci di CMS. Kalau di server ada kuncinya, itu yang dipakai lagi. Kalau nggak ada, sumbernya berhenti dan angka yang sudah tersimpan tetap tampil. Kuncinya nggak bisa dikembalikan dari sini.', tombol: 'Hapus kunci', lakukan: () => change('kunciapi.hapus', { id }, `Kunci ${x.nama} dihapus dari CMS`, 'Sistem', ref => kaGanti(ref.baris)) }; };

/* ================= Data Makro: sumber dan penarikan ================= */
const mkNamaSeri = k => mkD().seri?.find(x => x.id === k)?.nama || k;
function mkHalamanSumber(d) {
  if (d.jalan && !mkTunggu) mkPantau();
  const kunci = x => x.kunci === false ? `<small class="warn">Kuncinya belum diisi</small>` : '';
  return grid(sec('Sumber yang butuh izin pemiliknya', 'Nyalakan cuma kalau izin tayangnya sudah ada. Angka yang sudah tersimpan nggak hilang waktu sumbernya dimatikan.', `<ul class="saklar">${d.sumber.map(x => `<li><label class="switch"><span>${esc(x.nama)}<small>${esc(x.isi)}</small>${kunci(x)}</span><input type="checkbox" role="switch" data-kel="mk.sumber:${esc(x.id)}" ${x.nyala ? 'checked' : ''} aria-label="${esc(x.nama)}"></label></li>`).join('')}</ul><p class="bantu">KOSPI dari data.go.kr nggak butuh izin, jadi jalan begitu kuncinya terisi. Kunci FMP dan data.go.kr diisi di <a class="link" href="#kelola-setting-kunci">Web Settings, Kunci API</a>.</p>`, '', 'w6'),
    sec('Penarikan', 'Otomatis tiap pagi 07.30, dan hari kerja 18.00 dan 20.00.', `${d.jalan ? '<p class="say" role="status">Sedang menarik dari semua sumber. Hasilnya muncul di sini, biasanya kurang dari dua menit.</p>' : ''}${mkSumber(d) || '<p class="say">Belum pernah ditarik.</p>'}`, B(ic('sync') + 'Tarik sekarang', 'open:yakin:mk.sync:x', 'main'), 'w6'));
}
AKSI['mk.sumber'] = (id, v) => {
  const x = mkD().sumber.find(y => y.id === id), nyala = mkD().sumber.filter(y => y.id === id ? v : y.nyala).map(y => y.id);
  change('makro.sumber', { nyala }, `Sumber ${x.nama} ${v ? 'dinyalakan' : 'dimatikan'}`, 'Data', ref => { mkD().sumber = ref.sumber; });
};
/* Penarikannya berjalan di server, jadi hasilnya ditanyakan berkala sampai selesai. Kalau halamannya ditinggal, penarikannya tetap jalan. */
let mkTunggu = null;
function mkPantau(sampai = Date.now() + 330000) {
  clearTimeout(mkTunggu);
  mkTunggu = setTimeout(async () => {
    let r; try { r = await API.menu('makro', { tarik: 1 }); } catch { r = null; }
    const d = K('makro'); if (r && d) Object.assign(d, r);
    if (r && !r.jalan) {
      mkTunggu = null;
      const g = mkGagal(r), n = r.tarik.reduce((a, x) => a + (x.hasil === 'berhasil' ? x.baris : x.rinci?.masuk || 0), 0); S.mk = {}; delete D.kel.makro; if (S.tab === 'makro') render(true);
      return toast(`Penarikan selesai, ${nf(n)} angka baru${g.length ? `, ${g.length} sumber gagal` : ''}`);
    }
    if (Date.now() < sampai) mkPantau(sampai); else if (d) { mkTunggu = null; d.jalan = false; toast('Penarikannya belum selesai juga. Muat ulang data sebentar lagi.'); }
  }, 4000);
}
