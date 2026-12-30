import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Percakapan suara dengan agent, memakai suara bawaan peramban (SpeechRecognition dan speechSynthesis), tanpa layanan berbayar.
 * Sekali tekan mikrofon: mendengar, bertanya ke agent begitu orangnya berhenti bicara, membacakan jawabannya, lalu mendengar lagi.
 * Mikrofon selalu mati selagi mencari dan membacakan jawaban, jadi agent tidak mendengar suaranya sendiri. Server Avenir cuma menerima teksnya.
 */
const BAHASA = 'id-ID';
const JEDA = 1600; // ms diam sesudah kata terakhir, tanda pertanyaannya selesai
const NAPAS = 350; // ms antara bacaan selesai dan mikrofon menyala, supaya ekor suaranya tidak ikut terdengar
const DIAM = 30000, MAKS_KOSONG = 5; // lama atau banyaknya putaran tanpa suara sebelum percakapannya ditutup
const MAKS_TANYA = 10; // pertanyaan per percakapan, supaya suara TV atau obrolan orang tidak terus terkirim
const RAGU = 0.55; // di bawah keyakinan ini kalimatnya ditanyakan balik
// Android menulis bahasa Indonesia sebagai id, in, atau ind
const orangIndonesia = (v) => /^(id|in|ind)([-_]|$)/i.test(v.lang);

const GALAT = {
  'not-allowed': 'Mikrofonnya belum diizinkan. Izinkan di setelan situs peramban, lalu muat ulang halaman ini.',
  'service-not-allowed': 'Peramban ini tidak mengizinkan layanan suaranya. Coba di Chrome.',
  'audio-capture': 'Mikrofonnya tidak ditemukan atau sedang dipakai aplikasi lain.',
  aborted: 'Mikrofonnya diambil aplikasi atau tab lain. Tekan mikrofon untuk mulai lagi.',
  network: 'Layanan suara peramban tidak menjawab. Cek internetmu, atau coba di Chrome.',
  'language-not-supported': 'Peramban ini belum mengenali bahasa Indonesia. Coba di Chrome.',
};
const GAGAL_DENGAR = 'Suaranya gagal dibaca. Coba lagi, atau ketik saja.';

/** @param  denyut  dipanggil tiap ada kata yang terdengar atau diucapkan, untuk gerak bola agent */
export function useSuara(denyut = () => {}) {
  const bisaBicara = ref(false), bisaBaca = ref(false), tanpaSuaraId = ref(false);
  const takBisaBaca = ref(''); // 'peramban': tidak didukung, 'perangkat': tidak ada suara yang terpasang
  const sesi = ref(''); // '' tidak bercakap, 'dengar', 'cari', atau 'jawab'
  const terdengar = ref(''), membaca = ref(null), galat = ref('');
  let hidup = true, dukung = false, tunggu = 0, suara = null, antrean = []; // antrean dipegang, karena Chrome bisa membuang ucapan yang belum selesai
  let langkah = 0; // naik tiap ganti keadaan. Balasan peramban atau server untuk langkah lama diabaikan.
  let giliran = 0, kenal = null, jam = [], tanya = null, ragu = '', pilihan = [], kosong = 0, sejak = 0, gagal = 0, jumlah = 0;
  const nanti = (f, ms) => jam.push(setTimeout(f, ms));
  const batalJam = () => { jam.forEach(clearTimeout); jam = []; };

  /** Cuma suara yang terpasang di perangkat, karena suara daring mengirim teks jawabannya ke layanan peramban */
  const cariSuara = () => {
    const semua = window.speechSynthesis.getVoices(), lokal = semua.filter((v) => v.localService);
    suara = lokal.find(orangIndonesia) ?? lokal.find((v) => v.default) ?? lokal[0] ?? null;
    bisaBaca.value = !!suara;
    tanpaSuaraId.value = !!suara && !orangIndonesia(suara);
    takBisaBaca.value = !suara && (semua.length || !tunggu) ? 'perangkat' : '';
  };

  /* ---------- Percakapan ---------- */

  /** @param penanya  (teks) => { ok, lisan, id, pilihan } atau null kalau halamannya sudah tidak terlihat */
  function mulai(penanya) {
    if (sesi.value || !bisaBicara.value) return;
    diam();
    galat.value = '';
    [tanya, ragu, pilihan, kosong, gagal, jumlah, sejak] = [penanya, '', [], 0, 0, 0, Date.now()];
    // Safari baru boleh bersuara kalau dimulai dari tekanan tombol, jadi dibuka dulu di sini
    if (bisaBaca.value) window.speechSynthesis.speak(new window.SpeechSynthesisUtterance(''));
    dengar();
  }

  function selesai(sebab = '') {
    if (!sesi.value) return;
    langkah++;
    batalJam();
    const k = kenal;
    kenal = null;
    sesi.value = terdengar.value = '';
    if (sebab) galat.value = sebab;
    try { k?.abort(); } catch { /* sudah berhenti sendiri */ }
    diam();
  }

  function dengar() {
    if (!hidup) return;
    if (document.hidden) return selesai('Percakapannya berhenti karena halamannya ditinggal.');
    if (jumlah >= MAKS_TANYA) return selesai(`Sudah ${MAKS_TANYA} pertanyaan, jadi mikrofonnya kumatikan dulu. Tekan lagi untuk lanjut.`);
    batalJam();
    const ini = ++langkah;
    let teks = '', yakin = 1, salah = '', usai = false, henti = 0;
    sesi.value = 'dengar';
    terdengar.value = '';
    const k = new (window.SpeechRecognition ?? window.webkitSpeechRecognition)();
    kenal = k;
    Object.assign(k, { lang: BAHASA, interimResults: true, continuous: false, maxAlternatives: 1 });
    const tamat = () => {
      if (usai || ini !== langkah) return;
      usai = true;
      kenal = null;
      batalJam();
      const putus = salah && salah !== 'no-speech';
      if (teks && !putus) return dapat(teks, yakin);
      // Kalimatnya mungkin terpotong, jadi tidak langsung dikirim
      if (teks && ['network', 'aborted', 'audio-capture'].includes(salah)) return tanyaBalik(teks, 'Suaranya sempat putus.');
      if (putus) return selesai(jumlah && salah === 'not-allowed' ? 'Peramban ini minta mikrofonnya ditekan lagi. Tekan mikrofon untuk lanjut.' : GALAT[salah] ?? GAGAL_DENGAR);
      if (++kosong >= MAKS_KOSONG || Date.now() - sejak >= DIAM) return selesai('Percakapannya berhenti karena lama tidak ada suara. Tekan mikrofon untuk mulai lagi.');
      nanti(dengar, NAPAS);
    };
    const cukup = () => { try { k.stop(); } catch { /* sudah berhenti sendiri */ } nanti(() => { tamat(); try { k.abort(); } catch { /* sama */ } }, 1500); };
    k.onresult = (e) => {
      if (ini !== langkah || usai) return;
      const g = gabung([...e.results].map((x) => [x[0].transcript, x[0].confidence]));
      [teks, yakin] = [rapikan(g.teks).slice(0, 1000), g.yakin];
      terdengar.value = teks;
      denyut(0.9);
      clearTimeout(henti);
      jam.push(henti = setTimeout(cukup, JEDA));
    };
    // Peramban mengabari waktu mulai ada suara, jadi tidak perlu membuka mikrofon kedua untuk mengukurnya
    k.onsoundstart = k.onspeechstart = () => { if (ini === langkah) denyut(0.6); };
    k.onerror = (e) => { salah = e.error; };
    k.onend = tamat;
    nanti(cukup, DIAM); // peramban yang tidak pernah menutup sendiri
    try { k.start(); } catch { salah = 'mulai'; tamat(); }
  }

  /** Satu kalimat sudah terdengar. Yang tidak jelas ditanyakan balik, yang jelas langsung ke agent. */
  function dapat(teks, yakin) {
    [kosong, sejak] = [0, Date.now()];
    const t = teks.toLowerCase().replace(/[.,!?]/g, '').trim();
    if (/^(oke |ok |sudah |udah )?(selesai|stop|berhenti|cukup|udahan|tutup)( dulu| aja| saja| ya| dong| makasih| terima kasih)*$/.test(t)) return selesai();
    if (ragu || pilihan.length) {
      const ya = /^(ya|iya|yap|yoi|betul|benar|bener|he eh|oke|ok|lanjut)( betul| benar| bener| itu| dong)?$/.test(t);
      const [, bukan, sisa] = t.match(/^(bukan|tidak|nggak|enggak|gak|ga|jangan|salah)\b ?(?:itu|yang itu)?(.*)$/) ?? [];
      if (bukan) return tolak(sisa.trim(), teks);
      const p = dipilih(t, pilihan);
      if (ya && ragu) return cari(ragu);
      if (p) return cari(p);
      if (ya && pilihan.length === 1) return cari(pilihan[0]);
      if (ya) return ucap('Yang mana? Sebutkan nomornya.');
      ragu = ''; pilihan = [];
    }
    if (yakin < RAGU) return tanyaBalik(teks, 'Aku kurang yakin.');
    return cari(teks);
  }

  function tanyaBalik(teks, awal) {
    ragu = teks; pilihan = [];
    ucap(`${awal} Tadi kamu bilang, ${teks}? Jawab ya, atau ulangi.`);
  }

  /** "bukan", "bukan SIDO", "bukan yang pertama", atau "bukan, harga KLBF" */
  function tolak(sisa, teks) {
    const p = dipilih(sisa, pilihan), lain = pilihan.filter((x) => x !== p);
    ragu = ''; pilihan = [];
    if (p && lain.length === 1) { ragu = lain[0]; return ucap(`Berarti, ${lain[0]}? Jawab ya kalau benar.`); }
    if (p && lain.length) { pilihan = lain; return ucap(`Oke. ${bacaPilihan(lain)}`); }
    if (!p && sisa.split(' ').length > 1) return cari(teks.replace(/^\S+\s*/, ''));
    ucap('Oke. Ulangi pertanyaannya, ya.');
  }

  async function cari(teks) {
    const ini = ++langkah;
    jumlah++;
    batalJam();
    ragu = ''; pilihan = [];
    terdengar.value = teks;
    sesi.value = 'cari';
    const r = await tanya(teks);
    if (ini !== langkah || !hidup) return;
    if (!r) return selesai();
    if (!r.ok && ++gagal > 1) return selesai('Agent belum bisa menjawab. Coba lagi sebentar lagi.');
    if (r.ok) gagal = 0;
    pilihan = r.pilihan ?? [];
    ucap(r.lisan, r.id);
  }

  /** Pertanyaan yang ditekan di layar selagi bercakap ikut dijawab dengan suara */
  function ajukan(teks) {
    if (!sesi.value || sesi.value === 'cari') return;
    const k = kenal;
    kenal = null;
    cari(teks);
    try { k?.abort(); } catch { /* sudah berhenti sendiri */ }
    diam();
  }

  /** Membacakan jawaban, lalu mendengar lagi. Tanpa suara di perangkat, jawabannya dibaca sendiri di layar. */
  function ucap(teks, id = 0) {
    const ini = ++langkah;
    batalJam();
    const lanjut = () => { if (ini === langkah) { batalJam(); sejak = Date.now(); nanti(dengar, NAPAS); } };
    sesi.value = 'jawab';
    terdengar.value = id ? '' : teks; // yang tidak masuk percakapan ditulis di bilah suaranya
    if (!bisaBaca.value) return nanti(lanjut, id ? 1200 : 2500);
    baca(id, teks, lanjut);
    // Sebagian peramban lupa mengabari bahwa bacaannya selesai
    nanti(() => { if (ini === langkah) { diam(); lanjut(); } }, 6000 + teks.length * 130);
  }

  /** Memotong bacaan dan langsung mendengar lagi */
  function potongJawaban() { if (sesi.value === 'jawab') { diam(); sejak = Date.now(); dengar(); } }

  /* ---------- Membacakan ---------- */

  function baca(id, teks, usai) {
    diam();
    const ini = ++giliran, antre = potong(teks);
    if (!antre.length) return usai();
    membaca.value = id;
    antrean = antre.map((x, i) => {
      const u = new window.SpeechSynthesisUtterance(x);
      u.voice = suara;
      u.lang = suara.lang;
      u.onboundary = (e) => { if (ini === giliran && e.name !== 'sentence') denyut(0.55 + 0.45 * Math.min(1, (e.charLength || 6) / 9)); };
      if (i === antre.length - 1) u.onend = () => { if (ini === giliran) { membaca.value = null; usai(); } };
      u.onerror = (e) => { if (ini === giliran && !['canceled', 'interrupted'].includes(e.error)) { galat.value = 'Jawabannya gagal dibacakan di peramban ini.'; diam(); usai(); } };
      window.speechSynthesis.speak(u);
      return u;
    });
  }
  /** Tombol Bacakan di satu pesan, di luar percakapan suara */
  function bacakan(id, teks) {
    if (!hidup || !bisaBaca.value || sesi.value) return;
    if (membaca.value === id) return diam();
    baca(id, teks, () => {});
  }
  function diam() { giliran++; antrean = []; membaca.value = null; if (dukung) window.speechSynthesis.cancel(); }

  const pergi = () => { selesai(); diam(); };
  const sembunyi = () => { if (document.hidden) { selesai('Percakapannya berhenti karena halamannya ditinggal.'); diam(); } };
  onMounted(() => {
    bisaBicara.value = !!(window.SpeechRecognition ?? window.webkitSpeechRecognition);
    dukung = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    if (!dukung) takBisaBaca.value = 'peramban';
    if (dukung) { // daftar suaranya sering baru terisi sesudah halaman dibuka
      tunggu = setTimeout(() => { tunggu = 0; cariSuara(); }, 2000);
      cariSuara();
      window.speechSynthesis.addEventListener?.('voiceschanged', cariSuara);
    }
    window.addEventListener('pagehide', pergi);
    document.addEventListener('visibilitychange', sembunyi);
  });
  onBeforeUnmount(() => {
    hidup = false;
    clearTimeout(tunggu);
    pergi();
    if (dukung) window.speechSynthesis.removeEventListener?.('voiceschanged', cariSuara);
    window.removeEventListener('pagehide', pergi);
    document.removeEventListener('visibilitychange', sembunyi);
  });

  return { bisaBicara, bisaBaca, takBisaBaca, tanpaSuaraId, sesi, terdengar, membaca, galat, mulai, selesai, ajukan, potongJawaban, bacakan, diam };
}

/** Potongan hasil dengar jadi satu kalimat. Chrome Android bisa mengirim potongan yang mengulang dari awal: "ringkas", lalu "ringkas SIDO". */
export function gabung(potongan) {
  const o = [];
  for (const [t, c] of potongan) {
    const x = t.trim(), k = x.toLowerCase();
    if (!x) continue;
    while (o.length && (k === o.at(-1)[1] || k.startsWith(`${o.at(-1)[1]} `))) o.pop();
    const semua = o.map((y) => y[1]).join(' ');
    if (semua && k.startsWith(`${semua} `)) o.length = 0;
    o.push([x, k, c]);
  }
  // Sebagian peramban selalu menulis 0, artinya tidak diukur
  return { teks: o.map((x) => x[0]).join(' '), yakin: Math.min(1, ...o.map((x) => x[2]).filter((x) => x > 0)) };
}

const bacaPilihan = (x) => `Pilihannya: ${x.map((p, i) => `${NOMOR[i][0]}, ${ucapan(p)}`).join('. ')}.`;
const NOMOR = [['satu', 'pertama', '1'], ['dua', 'kedua', '2'], ['tiga', 'ketiga', '3'], ['empat', 'keempat', '4']];
/** Jawaban lisan untuk daftar pilihan: nomornya, atau kode emiten yang cuma ada di satu pilihan */
function dipilih(t, pilihan) {
  const i = NOMOR.findIndex((n) => new RegExp(`^(yang |nomor |pilih |pilihan )*(${n.join('|')})( aja| saja| dong| ya)*$`).test(t));
  if (pilihan[i]) return pilihan[i];
  const cocok = pilihan.filter((p) => (p.match(/\b[A-Z]{4}\b/g) ?? []).some((k) => new RegExp(`\\b${k}\\b`, 'i').test(t)));
  return cocok.length === 1 && t.split(' ').length <= 3 ? cocok[0] : null;
}

/** Kode emiten yang dieja, misalnya b b c a, disatukan jadi BBCA */
export const rapikan = (x) => x.replace(/\s+/g, ' ').replace(/\b(?:[a-z] ){3}[a-z]\b/gi, (k) => k.replaceAll(' ', '').toUpperCase()).trim();

/** Kalimat panjang dipotong, karena sebagian peramban berhenti di tengah bacaan yang panjang */
export function potong(teks, maks = 180) {
  const hasil = [];
  for (let k of teks.split(/(?<=[.!?])\s+|\n+/)) {
    k = k.trim();
    while (k.length > maks) {
      const i = Math.max(k.lastIndexOf(', ', maks), k.lastIndexOf(' ', maks));
      hasil.push(k.slice(0, i > 0 ? i + 1 : maks).trim());
      k = k.slice(i > 0 ? i + 1 : maks).trim();
    }
    if (k) hasil.push(k);
  }
  return hasil;
}

const SATUAN = { K: 'ribu', M: 'juta', B: 'miliar', T: 'triliun' };
const arah = (t) => (t === '-' ? 'minus ' : '');

/** Singkatan dan tanda di layar dibaca seperti orang bicara: Rp1,03 T jadi 1,03 triliun rupiah, 3Q26 jadi kuartal 3 2026 */
export function ucapan(teks) {
  return teks
    .replace(/\(([+-])([\d.,]+)%\)/g, (_, t, x) => `, ${t === '-' ? 'turun' : 'naik'} ${x} persen`)
    .replace(/(-?)(Rp|US\$)\s?([\d.,]*\d)(?:\s?([KMBT])\b)?/g, (_, t, m, x, s) => `${arah(t)}${x}${s ? ` ${SATUAN[s]}` : ''} ${m === 'Rp' ? 'rupiah' : 'dolar Amerika'}`)
    .replace(/\b([1-4])Q(\d\d)\b/g, 'kuartal $1 20$2')
    .replace(/(^|[\s(])-(\d)/g, '$1minus $2')
    .replace(/(\d)\s?%/g, '$1 persen')
    .replace(/\bUSD\/IDR\b/g, 'kurs dolar ke rupiah').replace(/\bYoY\b/gi, 'dibanding tahun lalu')
    .replace(/["“”]/g, '').replace(/ ,/g, ',').replace(/[ \t]+/g, ' ').trim();
}

/** Isi satu pesan agent yang dibacakan: kalimatnya, lalu isi kartunya. Sumbernya tetap di layar. */
export function bacaanPesan(p) {
  const l = p.lampiran, x = [p.isi];
  if (l?.jenis === 'kartu') x.push(...l.baris.filter((b) => b[1] !== null).map(([n, v]) => `${n} ${v}.`), l.catatan ?? '');
  if (l?.jenis === 'misi') x.push(...l.pemicu.map((t) => `${t}.`));
  return ucapan(x.filter(Boolean).join('\n'));
}

/** Versi lisan yang pendek. Rinciannya tetap di layar. */
export function lisanPesan(p) {
  const l = p.lampiran, rinci = ' Rinciannya ada di layar.';
  if (l?.sebab) return `AI-nya sedang tidak bisa dipakai, jadi ini jawaban aturan tetap. ${lisanPesan({ ...p, lampiran: { ...l, sebab: null } })}`;
  if (l?.lisan) return ucapan(l.lisan);
  if (l?.jenis === 'kartu') {
    const b = l.baris.filter((x) => x[1] !== null), inti = b.filter((x) => /^(Harga penutupan|Laba bersih)$/.test(x[0]));
    return ucapan([p.isi, ...(inti.length ? inti : b.slice(0, 3)).map(([n, v]) => `${n} ${v}.`)].join(' ')) + rinci;
  }
  if (l?.jenis === 'misi') return `Memantau ${l.kode}. Batasnya: ${ucapan(l.pemicu.join(', '))}. Kalau benar, setujui di layar, baru misinya jalan.`;
  if (l?.jenis === 'saran' && l.isi.length === 1) return `Maksudmu, ${ucapan(l.isi[0]).replace(/[.?!]+$/, '')}? Jawab ya kalau benar.`;
  if (l?.jenis === 'saran' && l.isi.length <= 4) return `${ucapan(ringkas(p.isi, 0))} ${bacaPilihan(l.isi)}`;
  const r = ringkas(p.isi);
  return ucapan(r) + (r.length < p.isi.trim().length ? rinci : '');
}
/** Satu atau dua kalimat pertama */
function ringkas(teks, maks = 230) {
  const k = teks.trim().split(/(?<=[.!?])\s+|\n+/).filter(Boolean);
  let x = k[0] ?? '';
  if (k[1] && x.length + k[1].length < maks) x += ` ${k[1]}`;
  return x;
}
