/* ================= NEWS =================
   Nama kolom mengikuti tabel news. */
const STATUS_NEWS = { published: ['Simpan & Publish', 'Tayang di situs pada jam terbitnya.'], draft: ['Simpan Draft', 'Disimpan dan belum tayang.'] };
const KHUSUS_NEWS = /^(is_paid|is_featured|sentiment|category)$/;
const tautanOke = v => { try { return /^https?:$/.test(new URL(v).protocol) && /^https?:\/\/[^\s/]+\.[^\s]+$/i.test(v); } catch { return false; } };
const jamKurang = () => $('n-jam').validity && $('n-jam').validity.badInput ? 'Jamnya belum lengkap.' : !val('n-jam') !== !val('n-tanggal') ? (val('n-jam') ? 'Isi tanggalnya juga.' : 'Isi jamnya juga.') : '';
function waktuNews() { // kosong berarti waktu disimpan. Jam selalu WIB, dan jam berita lama tetap persis kalau tidak diubah
  const t = val('n-tanggal'), j = val('n-jam'), T = dataTerbit('n'), lama = T ? waktuDb(T.at) : '';
  if (!t || !j) return val('n-status') === 'draft' || pending === 'draft' ? null : wib(new Date());
  return lama.slice(0, 16) === `${t}T${j.slice(0, 5)}` ? lama : `${t}T${j.slice(0, 5)}:00+07:00`;
}
const terjadwal = () => { const t = val('n-tanggal'), j = val('n-jam'); return !!t && !!j && `${t}T${j.slice(0, 5)}` > wib(new Date()).slice(0, 16); };
const hariNews = () => { const [y, m, d] = val('n-tanggal').split('-'); return `${+d} ${['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][m - 1]} ${y}, ${val('n-jam').slice(0, 5).replace(':', '.')} WIB`; };
function statusNews() {
  const T = dataTerbit('n');
  if (val('n-status') === 'draft') return STATUS_NEWS.draft;
  if (terjadwal()) return ['Jadwalkan', `Tayang otomatis ${hariNews()}.`];
  return T && T.id && !T.naskah ? ['Simpan Perubahan', 'Perubahannya langsung tampil di situs.'] : [STATUS_NEWS.published[0], 'Berita langsung tayang begitu disimpan.'];
}
function cekNews(add) {
  const h = val('n-judul') ? titleHint('n') : [], link = janggal('n-link'), jam = jamKurang();
  if (h.length) add('Panjang judul', false, false, 'n-judul', h.join(' '));
  add('Kategori', val('n-kategori'), true, 'n-kategori', 'Wajib dipilih');
  add('Isi Berita', !ED.n.empty(), true, 'n-editor', 'Wajib diisi');
  if (jam) add('Jam terbit', false, true, val('n-tanggal') ? 'n-jam' : 'n-tanggal', jam);
  if (link) add('Link sumber', false, true, 'n-link', link);
  add('Ringkasan', val('n-ringkas'), false, 'n-ringkas', 'Kosong. Dipakai di kartu berita dan Google');
  if (val('n-ringkas').length > 200) add('Panjang ringkasan', false, false, 'n-ringkas', `${val('n-ringkas').length} karakter, disarankan maksimal 200 buat kartu berita`);
  if (!val('n-sumber')) add('Sumber berita', false, false, 'n-sumber', 'Kosong');
  add('Cover', $('n-cover').files.length || fileLama('n-cover'), false, 'n-cover', 'Belum ada gambar');
}
const factsNews = dot => [
  ['n-kategori', val('n-kategori'), 'Kategori'], ['n-sentimen', $('n-sentimen').value && 'Sentimen ' + $('n-sentimen').selectedOptions[0].text.toLowerCase(), 'Sentimen', dot],
  ['n-status', val('n-status') === 'draft' ? 'Draft' : terjadwal() ? 'Terjadwal ' + hariNews() : 'Terbit', 'Status'], ['n-akses', gratis('n') ? 'Gratis' : 'Premium', 'Akses'],
  ['n-utama', $('n-utama').checked && 'Berita utama', 'Berita utama'], ['n-cover', ($('n-cover').files.length || fileLama('n-cover')) && 'Cover', 'Cover'],
];
function bukaNews(d) { // kolom yang tidak bisa disalin apa adanya dari baris database
  const w = waktuDb(d.published_at), S = $('n-sentimen'), ada = v => v !== undefined && v !== null && !!+v;
  $('n-akses').value = ada(d.is_paid) ? '1' : '0';
  $('n-utama').checked = ada(d.is_featured);
  S.value = [...S.options].some(o => o.value === d.sentiment) ? d.sentiment : ''; // berita lama yang belum diberi sentimen tidak diam-diam jadi netral
  if (d.category) { pastikanPilihan($('n-kategori'), String(d.category)); $('n-kategori').value = String(d.category); }
  if (!d.source) $('n-sumber').value = '';
  $('n-tanggal').value = w.slice(0, 10); $('n-jam').value = w.slice(11, 16);
}
const tulisAlamat = h => { try { history.replaceState(null, '', h); } catch { /* halaman ini tidak boleh mengubah alamatnya */ } };
/* ================= ALAMAT DAN VERSI SITUS =================
   #artikel, #katalog, #news   form kosong, atau draft terakhir di perangkat ini
   #artikel/baru               tulisan baru. Isi form yang lama disimpan dulu dan bisa dikembalikan
   #artikel/ID                 ubah tulisan. Barisnya selalu diambil lagi dari situs, lalu dicocokkan dengan draft di sini */
let ruteTerakhir = '';
async function ambilBaris(p, id) { // [baris atau null, gagal]
  try { const d = await API.ambil(p, id); return [d && typeof d === 'object' ? d : null, false]; } catch { return [null, true]; }
}
async function ruteTulisan() {
  const p = page, m = new RegExp(`^#${JENIS[p]}/([\\w-]+)$`).exec(location.hash), punyaId = idTerbit(p), id = m ? m[1] : punyaId, ke = id && `${p}/${id}`, nama = NAMA_FORM[p].toLowerCase(); // tanpa ID: tulisan yang sedang diubah tetap dicocokkan dengan situs
  if (id === 'baru') {
    tulisAlamat('#' + JENIS[p]); ruteTerakhir = '';
    if (punyaId) kosongkanAman(p, `Sebelum ${nama} baru`, `Form dikosongkan buat ${nama} baru.`);
    return;
  }
  if (!id) { ruteTerakhir = ''; return; }
  if (ke === ruteTerakhir) { if (beda[p]) tanyaSitus(p); return; }
  ruteTerakhir = ke;
  if (m) toast(`Membuka ${nama}…`);
  const [d, gagal] = await ambilBaris(p, id);
  if (ruteTerakhir !== ke || page !== p) { if (ruteTerakhir === ke) ruteTerakhir = ''; return; } // sudah pindah ke tempat lain
  if (d) { if (m || idTerbit(p) === id) { if (m) bukaTulisan(p, d); else if (samakan(p, d) === 'baru') toast('Versi terbaru dari situs sudah dibuka.'); alamatTulisan(p); } return; }
  ruteTerakhir = '';
  const draft = idTerbit(p) === id;
  toast(draft ? (gagal ? 'Versi terbaru dari situs gagal diambil. Yang tampil draft di perangkat ini.' : `${NAMA_FORM[p]} ini nggak ketemu di situs. Yang tampil draft di perangkat ini.`)
    : gagal ? `${NAMA_FORM[p]}nya gagal dibuka. Isian di sini nggak berubah.` : `${NAMA_FORM[p]} itu nggak ketemu. Isian di sini nggak berubah.`, { lama: 8000, aksi: [['Coba lagi', ruteTulisan]] });
}
async function cekSebelumKirim(p) { // situs bisa berubah selama form ini terbuka. false: jangan dikirim dulu
  const id = idTerbit(p);
  if (!id) return true;
  const [d, gagal] = await ambilBaris(p, id);
  if (gagal) throw new Error('versi terbaru dari situs gagal dicek');
  if (!d) throw new Error('tulisannya sudah nggak ada di situs');
  if (idTerbit(p) !== id) return true;
  if (!bedaSitus(p, d).length) { setTerbit(p, { ...dataTerbit(p), rev: d.rev }); return true; } // isinya sama: tanda versinya disamakan
  close('d-cek');
  if (samakan(p, d) === 'baru') toast(`${NAMA_FORM[p]} ini sudah berubah di situs, jadi versi terbarunya dibuka. Belum ada yang dikirim.`, { lama: 9000 });
  return false;
}
