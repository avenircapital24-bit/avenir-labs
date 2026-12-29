import { onBeforeUnmount, onMounted } from 'vue';

/*
 * Isi riset ditulis dengan warna dan latarnya sendiri, jadi aturan CSS tidak bisa tahu kotak mana yang gelap.
 * Di sini latar yang benar-benar tampil dibaca, lalu hanya teks yang sulit dibaca yang diganti warnanya.
 */
const TEKS_GELAP = '#17211a';
const TEKS_TERANG = '#f4f8f5';
const BATAS = 3;

/** "rgb(1, 2, 3)" atau "rgba(1, 2, 3, .5)" menjadi [r, g, b, a]. */
export function uraiWarna(teks) {
  const m = /rgba?\(([^)]+)\)/.exec(teks || '');
  if (!m) return null;
  const [r, g, b, a = 1] = m[1].split(/[\s,/]+/).filter(Boolean).map(Number);
  return [r, g, b, a].some(Number.isNaN) ? null : [r, g, b, a];
}

const timpa = (atas, bawah) => [0, 1, 2].map(i => atas[i] * atas[3] + bawah[i] * (1 - atas[3])).concat(1);

const cahaya = warna => {
  const [r, g, b] = warna.slice(0, 3).map(v => v / 255).map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

export function kontras(a, b) {
  const [x, y] = [cahaya(a), cahaya(b)].sort((p, q) => q - p);
  return (x + 0.05) / (y + 0.05);
}

/** Warna pengganti bila teks sulit dibaca di latarnya, null bila sudah cukup jelas. */
export function warnaPengganti(teks, latar) {
  if (kontras(timpa(teks, latar), latar) >= BATAS) return null;
  return kontras(uraiWarna('rgb(244, 248, 245)'), latar) >= kontras(uraiWarna('rgb(23, 33, 26)'), latar) ? TEKS_TERANG : TEKS_GELAP;
}

/** Latar yang tampil di belakang elemen. Null bila ada gambar, karena warnanya tidak bisa ditebak. */
export function latarTampil(el, gaya = e => getComputedStyle(e)) {
  const lapis = [];
  for (let e = el; e; e = e.parentElement) {
    const g = gaya(e);
    const gambar = g.backgroundImage || 'none';
    if (gambar.includes('url(')) return null;
    if (gambar.includes('gradient(')) {
      const warna = (gambar.match(/rgba?\([^)]+\)/g) || []).map(uraiWarna).filter(Boolean);
      if (!warna.length) return null;
      lapis.push([0, 1, 2, 3].map(i => warna.reduce((n, w) => n + w[i], 0) / warna.length));
      if (lapis.at(-1)[3] >= 0.99) break;
    }
    const w = uraiWarna(g.backgroundColor);
    if (w && w[3] > 0) lapis.push(w);
    if (w && w[3] >= 0.99) break;
  }
  return lapis.reduceRight((bawah, atas) => timpa(atas, bawah), [255, 255, 255, 1]);
}

export function rapikanKontras(wadah, gaya = e => getComputedStyle(e)) {
  wadah.querySelectorAll('[data-kontras]').forEach(el => {
    el.style.removeProperty('color');
    if (el.dataset.kontras) el.style.setProperty('color', el.dataset.kontras, el.dataset.kontrasPenting || '');
    delete el.dataset.kontras;
    delete el.dataset.kontrasPenting;
  });
  // baca semua dulu, baru tulis, supaya hasil satu elemen tidak memengaruhi yang lain
  const ganti = [];
  wadah.querySelectorAll('*').forEach(el => {
    if (el.closest('svg, canvas, script, style')) return;
    if (![...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())) return;
    const teks = uraiWarna(gaya(el).color);
    const latar = teks && latarTampil(el, gaya);
    const baru = latar && warnaPengganti(teks, latar);
    if (baru) ganti.push([el, baru]);
  });
  ganti.forEach(([el, baru]) => {
    el.dataset.kontras = el.style.getPropertyValue('color');
    el.dataset.kontrasPenting = el.style.getPropertyPriority('color');
    el.style.setProperty('color', baru, 'important');
  });
  return ganti.length;
}

/** Jalankan ulang saat tema ditukar. Kembaliannya dipanggil sesudah isi selesai dipasang. */
export function useKontrasIsi(wadahRef) {
  let pengamat;
  let tunggu;
  const rapikan = () => { if (wadahRef.value) rapikanKontras(wadahRef.value); };
  onMounted(() => {
    pengamat = new MutationObserver(() => {
      clearTimeout(tunggu);
      tunggu = setTimeout(rapikan, 350); // sesudah transisi warna tema selesai
    });
    pengamat.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  });
  onBeforeUnmount(() => { clearTimeout(tunggu); pengamat?.disconnect(); });
  return rapikan;
}
