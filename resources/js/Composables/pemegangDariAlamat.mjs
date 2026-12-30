/* Tautan dari Profil Terminal ke Ownership Intelligence: ?pemegang=NAMA&emiten=KODE.
   Isinya hanya dibandingkan sebagai teks dengan nama di data kepemilikan, tidak pernah ditulis ke halaman. */

/** Nama yang sama walau titik, spasi, dan letak PT atau Tbk-nya berbeda. */
export const namaPolos = (s) => String(s || '').toUpperCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
  .replace(/\(\s*PERSERO\s*\)/g, ' ').replace(/[.,'"`]/g, '').replace(/[^A-Z0-9&]+/g, ' ')
  .split(' ').filter((k) => k && !['PT', 'TBK'].includes(k)).join('');

export function bacaAlamat(cari) {
  const q = new URLSearchParams(cari || '');
  const emiten = (q.get('emiten') || '').trim().toUpperCase();
  return { nama: (q.get('pemegang') || '').trim().slice(0, 200), emiten: /^[A-Z0-9]{2,8}$/.test(emiten) ? emiten : '' };
}

/** Kunci pemegang di data kepemilikan, atau null kalau tidak ketemu atau lebih dari satu yang cocok. Tidak pernah memilih nama yang cuma mirip. */
export function kunciPemegang({ edges = [], entities = {} }, nama, emiten) {
  const cari = namaPolos(nama);
  if (!cari) return null;
  const satu = (daftar) => { const k = new Set(daftar); return k.size === 1 ? [...k][0] : k.size ? null : undefined; };
  const sama = (...n) => n.some((x) => x && namaPolos(x) === cari);
  // Pemegang di emiten itu sendiri dulu, karena di situ namanya ditulis persis seperti di Profil.
  const disini = satu(edges.filter((e) => e.to === `E:${emiten}` && sama(e.investor, e.investor_raw, entities[e.from]?.label)).map((e) => e.from));
  if (disini !== undefined) return disini;
  return satu(Object.keys(entities).filter((k) => sama(entities[k]?.label))) ?? null;
}
