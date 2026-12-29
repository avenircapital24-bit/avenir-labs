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
function lapisLatar(g, urai) {
  const gambar = g.backgroundImage || 'none';
  if (gambar.includes('url(') || gambar.includes('image-set(')) return null;
  if (gambar.includes('gradient(')) {
    const warna = (gambar.match(WARNA) || []).map(urai);
    return warna.length && warna.every(w => w && w[3] >= 0.99) ? warna : null;
  }
  const teks = g.backgroundColor;
  if (!teks || teks === 'transparent') return [];
  const w = urai(teks);
  if (!w) return null;
  return w[3] > 0 ? [w] : [];
}

const TANDA = 'data-kontras';
const KELOMPOK = 50; // elemen per langkah
const PITA = 64; // tinggi pita pencarian lapisan, dalam px

/** Jumlah simpul di daftar (urut halaman) dengan nomor dari a sampai sebelum b. */
function jumlah(daftar, a, b) {
  const posisi = n => {
    let [kiri, kanan] = [0, daftar.length];
    while (kiri < kanan) {
      const tengah = (kiri + kanan) >> 1;
      if (daftar[tengah].i < n) kiri = tengah + 1;
      else kanan = tengah;
    }
    return kiri;
  };
  return Math.max(0, posisi(b) - posisi(a));
}

const adaTulisan = el => {
  for (let n = el.firstChild; n; n = n.nextSibling) if (n.nodeType === 3 && /\S/.test(n.data)) return true;
  return false;
};

/** Mematikan transisi elemen selama warnanya diganti. Kembaliannya memasang transisinya lagi. */
function tanpaTransisi(daftar, wadah, kerja) {
  const lama = daftar.map(el => [el, el.style.getPropertyValue('transition'), el.style.getPropertyPriority('transition')]);
  lama.forEach(([el]) => el.style.setProperty('transition', 'none', 'important'));
  daftar.forEach(kerja);
  return () => {
    void wadah.offsetHeight; // warna barunya berlaku dulu, sekali untuk semua
    lama.forEach(([el, nilai, penting]) => {
      el.style.removeProperty('transition');
      if (nilai) el.style.setProperty('transition', nilai, penting);
      if (!el.getAttribute('style')) el.removeAttribute('style');
    });
  };
}

const warnaAwal = el => {
  const [, awal, penting] = JSON.parse(el.getAttribute(TANDA));
  el.style.removeProperty('color');
  if (awal) el.style.setProperty('color', awal, penting);
};

/** Masih memakai warna pengganti. Kalau skrip di isi riset sudah mengubah warnanya, tandanya dilepas. */
function masihDiganti(el) {
  if (!el.hasAttribute(TANDA)) return false;
  if (el.style.getPropertyValue('color') === JSON.parse(el.getAttribute(TANDA))[0]) return true;
  el.removeAttribute(TANDA);
  return false;
}

/** Selama satu kelompok dibaca, warna pengganti di jalurnya dilepas dulu, lalu dipasang lagi sebelum layar digambar. */
function angkat(kelompok, wadah) {
  const kena = kelompok.filter(masihDiganti);
  for (let e = kelompok[0].parentElement; e && e !== wadah; e = e.parentElement) if (masihDiganti(e)) kena.push(e);
  if (!kena.length) return () => {};
  const pulihkan = tanpaTransisi(kena, wadah, warnaAwal);
  return () => {
    kena.forEach(el => el.style.setProperty('color', JSON.parse(el.getAttribute(TANDA))[0], 'important'));
    pulihkan();
  };
}

/** Ada foto atau lapisan lain di dalam kotak yang bisa berada di belakang teks. */
function pencariPenutup(lapisan) {
  const pita = new Map();
  const tinggi = []; // lapisan yang sangat tinggi tidak dibagi ke pita
  lapisan.forEach(x => {
    if (!x.letak.width) return;
    const [a, b] = [Math.floor(x.letak.top / PITA), Math.floor(x.letak.bottom / PITA)];
    if (b - a > 40) tinggi.push(x);
    else for (let p = a; p <= b; p++) pita.has(p) ? pita.get(p).push(x) : pita.set(p, [x]);
  });
  const bebas = lapisan.filter(x => x.bebas);
  const nol = lapisan.filter(x => !x.letak.width); // belum tampil, jadi dinilai dari cara pasangnya
  const nolBebas = nol.filter(x => x.bebas);

  const adaLain = (daftar, s) => {
    let n = jumlah(daftar, s.kotak.i + 1, s.kotak.akhir) - jumlah(daftar, s.i, s.akhir);
    for (let e = s.induk; e !== s.kotak; e = e.induk) n -= jumlah(daftar, e.i, e.i + 1);
    return n > 0;
  };
  return (s, letak) => {
    if (s === s.kotak) return false; // semua isi kotak ada di dalam teks ini sendiri
    if (!letak.width) return adaLain(s.melayang ? lapisan : bebas, s);
    if (adaLain(s.melayang ? nol : nolBebas, s)) return true;
    const kena = x => x.i > s.kotak.i && x.i < s.kotak.akhir
      && !(x.i <= s.i && s.i < x.akhir) && !(s.i <= x.i && x.i < s.akhir)
      && x.letak.left < letak.right && x.letak.right > letak.left && x.letak.top < letak.bottom && x.letak.bottom > letak.top;
    if (tinggi.some(kena)) return true;
    for (let p = Math.floor(letak.top / PITA); p <= Math.floor(letak.bottom / PITA); p++) if (pita.get(p)?.some(kena)) return true;
    return false;
  };
}

/**
 * Isi riset ditelusuri sekali dari atas ke bawah sambil membawa warna latar induknya, jadi kerjanya
 * sebanding dengan panjang laporan. Foto dan lapisan baru dicari untuk teks yang memang sulit dibaca.
 * Tiap `yield` adalah tempat aman untuk berhenti supaya halaman tetap bisa digeser.
 */
export function* langkahKontras(wadah, gaya = (e, semu) => getComputedStyle(e, semu)) {
  const semua = wadah.querySelectorAll('*');
  const adaTanda = !!wadah.querySelector(`[${TANDA}]`);
  const ingat = new Map();
  const urai = teks => {
    if (!ingat.has(teks)) ingat.set(teks, uraiWarna(teks));
    return ingat.get(teks);
  };
  const putusan = new Map();
  const nilai = (teks, latar) => {
    if (!putusan.has(latar)) putusan.set(latar, new Map());
    const m = putusan.get(latar);
    if (!m.has(teks)) m.set(teks, warnaPengganti(urai(teks), latar));
    return m.get(teks);
  };

  let puncak = { el: wadah, i: -1, induk: null, latar: null, klik: wadah.matches(BISA_DIKLIK) };
  const lapisan = [];
  const calon = [];

  const baca = (el, i) => {
    let induk = puncak;
    while (induk && induk.el !== el.parentElement) induk = induk.induk;
    if (!induk) return; // dipindah skrip di tengah jalan, dinilai di putaran berikutnya
    for (; puncak !== induk; puncak = puncak.induk) puncak.akhir = i;
    const s = { el, i, induk, latar: induk.latar, kotak: induk.kotak, batal: induk.batal, melayang: induk.melayang, klik: induk.klik, lewati: induk.lewati, dalamGambar: induk.dalamGambar };
    puncak = s;
    if (s.dalamGambar) return;
    const g = gaya(el);
    const pudar = Number(g.opacity || 1) < 0.9;
    const lapis = lapisLatar(g, urai);
    s.bebas = terpasangBebas(g);
    s.melayang = s.melayang || s.bebas;
    s.klik = s.klik || el.matches(BISA_DIKLIK);
    s.dalamGambar = el.matches('svg');
    s.lewati = s.lewati || el.matches('svg, canvas, script, style, noscript');
    if (lapis?.length && lapis[0][3] >= 0.99) Object.assign(s, { latar: lapis, kotak: s, batal: pudar, melayang: false });
    else {
      s.batal = s.batal || pudar || !lapis;
      if (lapis?.length && s.latar) s.latar = s.latar.map(bawah => timpa(lapis[0], bawah));
    }
    if (!lapis || lapis.length || el.matches(MEDIA)) lapisan.push(s);

    if (!s.latar || s.batal || s.klik || s.lewati || !adaTulisan(el)) return;
    if (g.cursor === 'pointer' || `${g.backgroundClip} ${g.webkitBackgroundClip}`.includes('text')) return;
    const teks = urai(g.color);
    if (!teks || teks[3] < 0.3) return;
    s.baru = nilai(g.color, s.latar);
    if (s.baru) calon.push(s);
  };

  for (let i = 0; i < semua.length; i += KELOMPOK) {
    const kelompok = Array.prototype.slice.call(semua, i, i + KELOMPOK);
    const pasangLagi = adaTanda ? angkat(kelompok, wadah) : null;
    kelompok.forEach((el, n) => baca(el, i + n));
    pasangLagi?.();
    yield;
  }
  for (; puncak; puncak = puncak.induk) puncak.akhir = semua.length;

  // lapisan ::before dan ::after di jalur teks sampai kotaknya
  const adaSemu = s => {
    if (s.semu === undefined) {
      s.semu = ['::before', '::after'].some(nama => {
        const p = gaya(s.el, nama);
        return p && p.content && !['none', 'normal'].includes(p.content) && terpasangBebas(p) && lapisLatar(p, urai)?.length !== 0;
      }) || (s !== s.kotak && adaSemu(s.induk));
    }
    return s.semu;
  };
  let sisa = [];
  for (let n = 0; n < calon.length; n++) {
    if (!adaSemu(calon[n])) sisa.push(calon[n]);
    if (n % KELOMPOK === KELOMPOK - 1) yield;
  }

  // letak diukur dari wadah, karena halaman bisa digeser di antara dua langkah
  const ukur = (daftar, n) => {
    const w = wadah.getBoundingClientRect();
    daftar.slice(n, n + KELOMPOK).forEach(s => {
      const r = s.el.getBoundingClientRect();
      s.letak = { width: r.width, left: r.left - w.left, right: r.right - w.left, top: r.top - w.top, bottom: r.bottom - w.top };
    });
  };
  if (sisa.length) {
    const tutup = new Int32Array(semua.length + 1); // hanya lapisan di dalam kotak yang teksnya sulit dibaca
    new Set(sisa.map(s => s.kotak)).forEach(k => { tutup[k.i + 1]++; tutup[k.akhir]--; });
    for (let n = 1; n < tutup.length; n++) tutup[n] += tutup[n - 1];
    const perlu = lapisan.filter(s => tutup[s.i] > 0);
    for (let n = 0; n < perlu.length; n += KELOMPOK) { ukur(perlu, n); yield; }
    const adaPenutup = pencariPenutup(perlu);
    const lolos = [];
    for (let n = 0; n < sisa.length; n += KELOMPOK) {
      ukur(sisa, n);
      sisa.slice(n, n + KELOMPOK).forEach(s => { if (!adaPenutup(s, s.letak)) lolos.push(s); });
      yield;
    }
    sisa = lolos;
  }

  // yang hasilnya sama dibiarkan, jadi hanya perubahan yang ditulis
  const hasil = new Map(sisa.filter(s => s.el.isConnected).map(s => [s.el, s.baru]));
  const total = hasil.size;
  const tulis = [];
  if (adaTanda) {
    [...wadah.querySelectorAll(`[${TANDA}]`)].filter(masihDiganti).forEach(el => {
      if (hasil.get(el) === JSON.parse(el.getAttribute(TANDA))[0]) hasil.delete(el);
      else if (!hasil.has(el)) tulis.push([el, null]);
    });
  }
  tulis.push(...hasil);
  for (let n = 0; n < tulis.length; n += KELOMPOK) {
    const bagian = new Map(tulis.slice(n, n + KELOMPOK));
    tanpaTransisi([...bagian.keys()], wadah, el => {
      if (masihDiganti(el)) warnaAwal(el);
      el.removeAttribute(TANDA);
      if (!bagian.get(el)) return;
      const [awal, penting] = [el.style.getPropertyValue('color'), el.style.getPropertyPriority('color')];
      el.style.setProperty('color', bagian.get(el), 'important');
      el.setAttribute(TANDA, JSON.stringify([el.style.getPropertyValue('color'), awal, penting]));
    })();
    yield;
  }
  return total;
}

/** Semua langkah sekaligus. */
export function rapikanKontras(wadah, gaya) {
  const kerja = langkahKontras(wadah, gaya);
  let langkah = kerja.next();
  while (!langkah.done) langkah = kerja.next();
  return langkah.value;
}

const JATAH = 8; // ms per giliran, sisanya untuk geseran dan ketukan

/**
 * Kembaliannya dipanggil sesudah isi dan skripnya terpasang. Sesudah itu dihitung ulang
 * saat tema ditukar atau saat skrip di isi riset mengubah elemen, kelas, atau gayanya.
 */
export function useKontrasIsi(wadahRef) {
  let tema;
  let isi;
  let wadah;
  let kerja = null; // putaran yang sedang jalan
  let giliran;
  let jadwal = null;
  let perluUlang = false;
  let lama = 0;
  let usaiTerakhir = -Infinity;

  const lanjut = () => {
    if (!wadah?.isConnected) { kerja = null; return; }
    const mulai = performance.now();
    let langkah;
    do langkah = kerja.next(); while (!langkah.done && performance.now() - mulai < JATAH);
    isi.takeRecords(); // perubahan dari sini sendiri tidak perlu dihitung ulang
    lama += performance.now() - mulai;
    if (!langkah.done) { giliran = setTimeout(lanjut, 0); return; }
    kerja = null;
    usaiTerakhir = performance.now();
    if (perluUlang) ulang();
  };
  const jalan = () => {
    clearTimeout(giliran);
    clearTimeout(jadwal);
    jadwal = null;
    perluUlang = false;
    lama = 0;
    kerja = langkahKontras(wadah);
    lanjut();
  };
  // skrip yang terus mengubah gaya, misalnya angka berjalan, tidak membuat hitungan jalan terus
  const ulang = () => {
    if (kerja) { perluUlang = true; return; }
    if (jadwal !== null) return;
    const jeda = Math.min(2000, Math.max(250, lama * 10));
    jadwal = setTimeout(jalan, Math.max(60, usaiTerakhir + jeda - performance.now()));
  };
  const gantiTema = () => {
    clearTimeout(giliran);
    clearTimeout(jadwal);
    kerja = null;
    jadwal = setTimeout(jalan, 350); // sesudah transisi warna tema selesai
  };
  const berhenti = () => {
    clearTimeout(giliran);
    clearTimeout(jadwal);
    kerja = null;
    jadwal = null;
    tema?.disconnect();
    isi?.disconnect();
    wadah?.removeEventListener('transitionend', ulang);
  };
  onBeforeUnmount(berhenti);

  return () => {
    if (!wadahRef.value) return;
    berhenti();
    wadah = wadahRef.value;
    tema = new MutationObserver(gantiTema);
    tema.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    isi = new MutationObserver(catatan => {
      if (catatan.some(c => !c.target.closest?.('canvas, svg'))) ulang();
    });
    isi.observe(wadah, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'aria-selected', 'open'] });
    wadah.addEventListener('transitionend', ulang);
    jalan();
  };
}
