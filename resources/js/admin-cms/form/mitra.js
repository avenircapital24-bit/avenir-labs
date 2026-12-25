/* ================= EDITOR MITRA =================
   Editornya sama dengan admin. Bedanya: mitra cuma bisa menyimpan draft atau mengirim buat direview, dan bagian milik tim nggak ada.
   Yang menentukan tetap server (app/Http/Controllers/Mitra/TulisController.php), di sini cuma tampilannya. */
const jadwalMitra = T => T.jadwal ? `${T.jadwal.slice(8, 10)}/${T.jadwal.slice(5, 7)}/${T.jadwal.slice(0, 4)} ${T.jadwal.slice(11, 16).replace(':', '.')} WIB` : '';
const tayangMitra = p => { const T = dataTerbit(p); return !!T && !!T.id && T.st === 'published'; }; // termasuk yang sudah disetujui tapi masih nunggu jadwal
const posisiMitra = p => { const T = dataTerbit(p); return !T || !T.id ? 'Tulisan baru' : T.st === 'published' ? (T.jadwal ? 'Terjadwal' : 'Tayang') : T.st === 'rejected' ? 'Perlu direvisi' : T.st === 'draft' ? 'Draft' : 'Antre review'; };
function statusMitra(p) { // [tulisan di tombol, keterangannya]
  const T = dataTerbit(p) || {};
  if (tayangMitra(p)) return ['Tarik & kirim review', 'Tim Avenir review lagi, baru perubahannya tayang.'];
  return T.st === 'pending_approval' ? ['Simpan Perubahan', 'Tulisannya tetap di antrean, sekarang dengan isi yang baru. Kalau disimpan sebagai draft, dia keluar dari antrean.'] : ['Kirim buat direview', 'Tim Avenir review dulu, baru tulisannya tayang. Kamu masih bisa mengubahnya sambil nunggu.'];
}
function turunMitra(p) { // peringatan sebelum tulisan yang sudah disetujui diubah
  if (!tayangMitra(p)) return '';
  const j = jadwalMitra(dataTerbit(p));
  return j ? `Tulisan ini sudah disetujui dan dijadwalkan tayang ${j}. Kalau kamu simpan perubahan, jadwalnya batal sampai tim menyetujuinya lagi.`
    : 'Tulisan ini lagi tayang. Kalau kamu simpan perubahan, dia turun dari situs sampai tim menyetujuinya lagi. Alamatnya tetap sama.';
}
const TERKUNCI = 'Tulisan ini sudah dinilai, jadi versinya terkunci. Kalau ada yang perlu dibetulkan, kabari editor.';
function cekMitra(p, draft) {
  if ((dataTerbit(p) || {}).kunci) { $('c-turun').textContent = TERKUNCI; $('c-turun').hidden = false; $('c-ok').disabled = true; $('c-draft').hidden = true; $('c-info').textContent = 'Perubahanmu di sini nggak bisa disimpan.'; return; }
  const t = turunMitra(p);
  $('c-turun').textContent = t; $('c-turun').hidden = !t;
  if (t && draft) $('c-ok').textContent = 'Tarik jadi draft';
  $('c-draft').textContent = t ? 'Tarik jadi draft' : 'Simpan Draft';
  if (draft && !$('c-ok').disabled) $('c-info').textContent = t ? 'Sebagai draft, tulisannya belum masuk antrean review.' : posisiMitra(p) === 'Antre review' ? 'Sebagai draft, tulisannya keluar dari antrean review.' : 'Draft boleh disimpan walau belum lengkap. Tim baru review setelah kamu kirim.';
}
/* Kabar di atas judul: catatan reviewer, atau posisi tulisannya sekarang */
function kabarMitra(p) {
  const T = dataTerbit(p) || {}, box = FORM[p].querySelector('[data-kabar]'), catatan = String(T.catatan || '').trim(), revisi = T.st === 'rejected', turun = turunMitra(p);
  const isi = T.kunci ? ['is-tayang', 'Versinya terkunci', TERKUNCI] : revisi ? ['is-revisi', 'Perlu direvisi', 'Perbaiki dulu, lalu tekan Kirim buat direview.'] : turun ? ['is-tayang', T.jadwal ? 'Sudah dijadwalkan' : 'Lagi tayang', turun]
    : T.st === 'pending_approval' ? ['', 'Antre review', 'Sudah terkirim ke tim Avenir. Kamu masih bisa mengubahnya.'] : catatan ? ['', 'Draft', 'Belum dikirim lagi ke tim.'] : null;
  box.hidden = !isi;
  if (!isi) return;
  box.className = 'kabar ' + isi[0];
  setHTML(box, `<b>${isi[1]}</b>${catatan && !turun && !T.kunci ? `<blockquote><small>${revisi ? 'Catatan reviewer' : 'Catatan reviewer sebelumnya'}</small>${esc(catatan)}</blockquote>` : ''}<p>${esc(isi[2])}</p>`);
}
function segarkanMitra() {
  for (const p in FORM) {
    const T = dataTerbit(p) || {};
    kabarMitra(p);
    (p === 'k' ? ['k-seo5', 'k-slug'] : ['a-seo5']).forEach(i => { $(i).readOnly = !!T.tetap; }); // alamat yang pernah tayang tetap
  }
  const T = dataTerbit('k') || {}, a = FORM.k.querySelector('[data-lihat-pdf]');
  a.hidden = !T.pdf || $('k-file').files.length > 0;
  if (T.pdf) a.href = T.pdf;
}
const faktaMitra = (p, L) => L.filter(f => f[0] !== 'a-emiten').map(f => f[0] === p + '-status' ? [`${p}-p-terbit`, posisiMitra(p), 'Status'] : f);
const barisMitra = d => ({ catatan: d.rejection_reason || '', tetap: !!d.pernah_tayang, kunci: !!d.terkunci });

/* Tulisan baru membawa kunci sampai situs menjawab berhasil. Kalau terkirim dua kali, situs tahu itu tulisan yang sama */
const KUNCI = 'avenir-kunci-v1' + SIMPANAN;
let kunciSini = {};
try { kunciSini = JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { /* rusak atau diblokir */ }
const simpanKunci = () => { try { localStorage.setItem(KUNCI, JSON.stringify(kunciSini)); } catch { /* tetap diingat selama halaman ini terbuka */ } };
function kunciKirim(p) {
  if (!kunciSini[p]) { kunciSini[p] = [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join(''); simpanKunci(); }
  return kunciSini[p];
}
function lepasKunci(p) { if (kunciSini[p]) { delete kunciSini[p]; simpanKunci(); } }
