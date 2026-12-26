/* ---------- Kode emiten dan sektor ---------- */
const namaEmiten = k => D.kel.master?.rows.find(e => e.kode === k)?.nama || D.kel.emiten?.rows.find(e => e.kode === k)?.nama || k;
/* Akun yang belum pernah bayar: gratis, trial, trial yang sudah selesai (bekas), atau punya akses tanpa pembayaran (akses) */
const akunLain = () => D.akunLain;
/* Kontak satu akun, baik yang pernah bayar maupun belum */
const akun = id => D.members.find(m => m.id === id) || D.akunLain.find(m => m.id === id) || D.akunJauh?.rows.find(m => m.id === id) || { email: '', hp: '', aktif: false };
