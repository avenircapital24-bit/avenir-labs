import { onBeforeUnmount } from 'vue';

/*
 * Isi riset ditulis dengan warna dan latarnya sendiri, jadi aturan CSS tidak bisa tahu kotak mana yang gelap.
 * Di sini latar kotak yang benar-benar tampil dibaca, lalu hanya teks yang sulit dibaca yang diganti warnanya.
 * Kalau latarnya tidak pasti (foto, lapisan tembus pandang, warna yang tidak dikenali), teksnya dibiarkan.
 */
const TEKS_GELAP = 'rgb(23, 33, 26)';
const TEKS_TERANG = 'rgb(244, 248, 245)';
const BATAS = 3;
const BISA_DIKLIK = 'a, button, summary, label, input, select, textarea, [onclick], [role="tab"], [role="button"], [tabindex]';
const MEDIA = 'img, video, picture, canvas, svg, iframe, object, embed';
const WARNA = /(?:rgba?|oklch|oklab|color)\([^()]+\)/g;

const batasi = v => Math.min(255, Math.max(0, v));
const angka = (t, persen = 1) => (t === 'none' ? 0 : t.endsWith('%') ? (parseFloat(t) / 100) * persen : parseFloat(t));

function dariOklab(L, a, b) {
  const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
  const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
  const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
  return [
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
    -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
  ].map(v => batasi(255 * (v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055)));
}

/** Warna hasil getComputedStyle menjadi [r, g, b, a]. Tailwind 4 menulis oklch, color-mix menulis oklab atau color(srgb). */
export function uraiWarna(teks) {
  const m = /^(rgba?|oklch|oklab|color)\(([^()]+)\)$/.exec((teks || '').trim());
  if (!m) return null;
  const isi = m[2].split(/[\s,/]+/).filter(Boolean);
  if (m[1] === 'color' && isi.shift() !== 'srgb') return null;
  const a = isi[3] === undefined ? 1 : angka(isi[3]);
  const [x, y, z] = isi;
  let warna;
  if (m[1] === 'color') warna = [x, y, z].map(v => batasi(255 * angka(v)));
  else if (m[1] === 'oklab') warna = dariOklab(angka(x), angka(y, 0.4), angka(z, 0.4));
  else if (m[1] === 'oklch') {
    const sudut = (angka(z, 360) * Math.PI) / 180;
    warna = dariOklab(angka(x), angka(y, 0.4) * Math.cos(sudut), angka(y, 0.4) * Math.sin(sudut));
  } else warna = [x, y, z].map(v => angka(v, 255));
  return [...warna, a].some(v => !Number.isFinite(v)) ? null : [...warna, a];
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

/** Warna pengganti bila teks sulit dibaca di semua warna latarnya, null bila ada bagian yang sudah terbaca. */
export function warnaPengganti(teks, latar) {
  if (latar.some(l => kontras(timpa(teks, l), l) >= BATAS)) return null;
  const terburuk = warna => Math.min(...latar.map(l => kontras(uraiWarna(warna), l)));
  const pilihan = terburuk(TEKS_TERANG) >= terburuk(TEKS_GELAP) ? TEKS_TERANG : TEKS_GELAP;
  return terburuk(pilihan) >= BATAS ? pilihan : null;
}

const terpasangBebas = g => g.position === 'absolute' || g.position === 'fixed';

/** Satu lapis latar: daftar warna, [] bila tanpa latar, null bila tidak bisa dipastikan. */
function lapisLatar(g) {
  const gambar = g.backgroundImage || 'none';
  if (gambar.includes('url(') || gambar.includes('image-set(')) return null;
  if (gambar.includes('gradient(')) {
    const warna = (gambar.match(WARNA) || []).map(uraiWarna);
    return warna.length && warna.every(w => w && w[3] >= 0.99) ? warna : null;
  }
  const teks = g.backgroundColor;
  if (!teks || teks === 'transparent') return [];
  const w = uraiWarna(teks);
  if (!w) return null;
  return w[3] > 0 ? [w] : [];
}

/** Ada foto atau lapisan lain di dalam kotak yang bisa berada di belakang teks. */
function adaPenutup(el, kotak, gaya) {
  const letak = el.getBoundingClientRect();
  let melayang = false;
  for (let e = el; e !== kotak; e = e.parentElement) melayang = melayang || terpasangBebas(gaya(e));
  return [...kotak.querySelectorAll('*')].some(x => {
    if (x.contains(el) || el.contains(x)) return false;
    const g = gaya(x);
    const media = x.matches(MEDIA);
    const lapis = media ? null : lapisLatar(g);
    if (!media && lapis && !lapis.length) return false;
    const r = x.getBoundingClientRect();
    if (letak.width && r.width) return r.left < letak.right && r.right > letak.left && r.top < letak.bottom && r.bottom > letak.top;
    return melayang || terpasangBebas(g); // belum tampil, jadi dinilai dari cara pasangnya
  });
}

/** Warna-warna latar kotak tempat teks berada. Null bila teks tidak di dalam kotak berwarna atau latarnya tidak pasti. */
export function latarTampil(el, wadah, gaya) {
  const tembus = [];
  for (let e = el; e && e !== wadah; e = e.parentElement) {
    const g = gaya(e);
    if (Number(g.opacity || 1) < 0.9) return null;
    for (const semu of ['::before', '::after']) {
      const p = gaya(e, semu);
      if (p && p.content && !['none', 'normal'].includes(p.content) && (p.position === 'absolute' || p.position === 'fixed') && lapisLatar(p)?.length !== 0) return null;
    }
    const lapis = lapisLatar(g);
    if (lapis === null) return null;
    if (lapis.length && lapis[0][3] < 0.99) tembus.push(lapis[0]);
    else if (lapis.length) {
      if (adaPenutup(el, e, gaya)) return null;
      return lapis.map(dasar => tembus.reduceRight((bawah, atas) => timpa(atas, bawah), dasar));
    }
  }
  return null;
}

const TANDA = 'data-kontras';

function lepas(el) {
  const [ganti, awal, penting] = JSON.parse(el.getAttribute(TANDA));
  el.removeAttribute(TANDA);
  if (el.style.getPropertyValue('color') !== ganti) return; // sudah diubah skrip di isi riset
  el.style.removeProperty('color');
  if (awal) el.style.setProperty('color', awal, penting);
}

export function rapikanKontras(wadah, gaya = (e, semu) => getComputedStyle(e, semu)) {
  // transisi milik elemen yang ditandai dimatikan sebentar, supaya yang terbaca warna akhirnya
  const lama = [...wadah.querySelectorAll(`[${TANDA}]`)];
  const tanpaTransisi = (el, kerja) => {
    const [nilai, penting] = [el.style.getPropertyValue('transition'), el.style.getPropertyPriority('transition')];
    el.style.setProperty('transition', 'none', 'important');
    kerja();
    return () => {
      void gaya(el).color;
      el.style.removeProperty('transition');
      if (nilai) el.style.setProperty('transition', nilai, penting);
      if (!el.getAttribute('style')) el.removeAttribute('style');
    };
  };
  const pulihkan = lama.map(el => tanpaTransisi(el, () => lepas(el)));

  // baca semua dulu, baru tulis, supaya hasil satu elemen tidak memengaruhi yang lain
  const ganti = [];
  wadah.querySelectorAll('*').forEach(el => {
    if (![...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())) return;
    if (el.closest('svg, canvas, script, style, noscript')) return;
    const klik = el.closest(BISA_DIKLIK);
    if (klik && wadah.contains(klik)) return;
    const g = gaya(el);
    if (g.cursor === 'pointer' || `${g.backgroundClip} ${g.webkitBackgroundClip}`.includes('text')) return;
    const teks = uraiWarna(g.color);
    if (!teks || teks[3] < 0.3) return;
    const latar = latarTampil(el, wadah, gaya);
    const baru = latar && warnaPengganti(teks, latar);
    if (baru) ganti.push([el, baru]);
  });
  pulihkan.forEach(f => f());
  ganti.map(([el, baru]) => tanpaTransisi(el, () => {
    const [awal, penting] = [el.style.getPropertyValue('color'), el.style.getPropertyPriority('color')];
    el.style.setProperty('color', baru, 'important');
    el.setAttribute(TANDA, JSON.stringify([el.style.getPropertyValue('color'), awal, penting]));
  })).forEach(f => f());
  return ganti.length;
}

/**
 * Kembaliannya dipanggil sesudah isi dan skripnya terpasang. Sesudah itu dihitung ulang
 * saat tema ditukar atau saat skrip di isi riset mengubah elemen, kelas, atau gayanya.
 */
export function useKontrasIsi(wadahRef) {
  let tema;
  let isi;
  let wadah;
  let tunggu;

  const jalan = () => {
    if (!wadah?.isConnected) return;
    rapikanKontras(wadah);
    isi.takeRecords(); // perubahan dari sini sendiri tidak perlu dihitung ulang
  };
  const nanti = jeda => { clearTimeout(tunggu); tunggu = setTimeout(jalan, jeda); };
  const usai = () => nanti(60);
  const berhenti = () => {
    clearTimeout(tunggu);
    tema?.disconnect();
    isi?.disconnect();
    wadah?.removeEventListener('transitionend', usai);
  };
  onBeforeUnmount(berhenti);

  return () => {
    if (!wadahRef.value) return;
    berhenti();
    wadah = wadahRef.value;
    tema = new MutationObserver(() => nanti(350)); // sesudah transisi warna tema selesai
    tema.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    isi = new MutationObserver(catatan => {
      if (catatan.some(c => !c.target.closest?.('canvas, svg'))) nanti(60);
    });
    isi.observe(wadah, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'aria-selected', 'open'] });
    wadah.addEventListener('transitionend', usai);
    jalan();
  };
}
