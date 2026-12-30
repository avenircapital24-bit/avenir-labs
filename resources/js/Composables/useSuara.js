import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Suara bawaan peramban: bicara jadi teks (SpeechRecognition) dan jawaban dibacakan (speechSynthesis). Tidak ada layanan berbayar,
 * dan tidak ada suara atau hasil rekaman yang dikirim ke server Avenir. Mikrofon baru diminta waktu tombolnya ditekan.
 */
const BAHASA = 'id-ID', KUNCI = 'my_avenir_bacakan';
// Android menulis bahasa Indonesia sebagai id, in, atau ind
const orangIndonesia = (v) => /^(id|in|ind)([-_]|$)/i.test(v.lang);

const GALAT = {
  'not-allowed': 'Mikrofonnya belum diizinkan. Izinkan di setelan situs peramban, lalu muat ulang halaman ini.',
  'service-not-allowed': 'Peramban ini tidak mengizinkan layanan suaranya. Coba di Chrome.',
  'audio-capture': 'Mikrofonnya tidak ditemukan atau sedang dipakai aplikasi lain.',
  'no-speech': 'Tidak ada suara yang terdengar. Tekan mikrofon, lalu bicara lagi.',
  network: 'Layanan suara peramban tidak menjawab. Cek internetmu, atau coba di Chrome.',
  'language-not-supported': 'Peramban ini belum mengenali bahasa Indonesia. Coba di Chrome.',
};

export function useSuara() {
  const bisaBicara = ref(false), bisaBaca = ref(false), tanpaSuaraId = ref(false);
  const mendengar = ref(false), membaca = ref(null), galat = ref('');
  const otomatis = ref(null); // null: belum pernah dipilih, jadi cuma pertanyaan lewat suara yang dijawab dengan suara
  let kenal = null, giliran = 0, suara = null, antrean = []; // antrean dipegang, karena Chrome bisa membuang ucapan yang belum selesai

  const cariSuara = () => {
    const semua = window.speechSynthesis.getVoices();
    suara = semua.find((v) => orangIndonesia(v) && v.localService) ?? semua.find(orangIndonesia) ?? null;
    tanpaSuaraId.value = semua.length > 0 && !suara;
  };

  /** Teks yang terdengar diserahkan ke `terima` selagi bicara. Tidak pernah dikirim sendiri. */
  function bicara(terima) {
    if (mendengar.value) return berhentiBicara();
    diam();
    galat.value = '';
    const Kenal = window.SpeechRecognition ?? window.webkitSpeechRecognition;
    const k = new Kenal();
    kenal = k;
    Object.assign(k, { lang: BAHASA, interimResults: true, continuous: false, maxAlternatives: 1 });
    k.onresult = (e) => { if (kenal === k) terima(rapikan([...e.results].map((r) => r[0].transcript).join(' '))); };
    k.onerror = (e) => { if (kenal === k && e.error !== 'aborted') galat.value = GALAT[e.error] ?? 'Suaranya gagal dibaca. Coba lagi, atau ketik saja.'; };
    k.onend = () => { if (kenal === k) { kenal = null; mendengar.value = false; } };
    mendengar.value = true;
    try { k.start(); } catch { kenal = null; mendengar.value = false; galat.value = 'Suaranya gagal dibaca. Coba lagi, atau ketik saja.'; }
  }
  /** Kalimat yang sudah terdengar tetap diselesaikan */
  const berhentiBicara = () => kenal?.stop();
  function lepas() { const k = kenal; kenal = null; mendengar.value = false; k?.abort(); }

  function bacakan(id, teks) {
    if (!bisaBaca.value) return;
    if (membaca.value === id) return diam();
    diam();
    lepas();
    const ini = ++giliran, antre = potong(teks);
    if (!antre.length) return;
    membaca.value = id;
    const selesai = () => { if (ini === giliran) membaca.value = null; };
    antrean = antre.map((x, i) => {
      const u = new window.SpeechSynthesisUtterance(x);
      u.lang = suara?.lang ?? BAHASA;
      if (suara) u.voice = suara;
      if (i === antre.length - 1) u.onend = selesai;
      u.onerror = (e) => { if (ini === giliran && !['canceled', 'interrupted'].includes(e.error)) { galat.value = 'Jawabannya gagal dibacakan di peramban ini.'; diam(); } };
      window.speechSynthesis.speak(u);
      return u;
    });
  }
  /** Safari baru boleh bersuara kalau dimulai dari tekanan tombol, jadi dibuka dulu sebelum menunggu jawaban server */
  const siapkan = () => { if (bisaBaca.value) window.speechSynthesis.speak(new window.SpeechSynthesisUtterance('')); };
  function diam() { giliran++; antrean = []; membaca.value = null; if (bisaBaca.value) window.speechSynthesis.cancel(); }

  function aturOtomatis(x) {
    otomatis.value = x;
    if (!x) diam();
    try { localStorage.setItem(KUNCI, x ? '1' : '0'); } catch { /* penyimpanan peramban dimatikan */ }
  }

  const pergi = () => { lepas(); diam(); };
  onMounted(() => {
    bisaBicara.value = !!(window.SpeechRecognition ?? window.webkitSpeechRecognition);
    bisaBaca.value = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    try { const x = localStorage.getItem(KUNCI); otomatis.value = x === null ? null : x === '1'; } catch { /* sama */ }
    if (bisaBaca.value) { cariSuara(); window.speechSynthesis.addEventListener?.('voiceschanged', cariSuara); }
    window.addEventListener('pagehide', pergi);
  });
  onBeforeUnmount(() => {
    pergi();
    if (bisaBaca.value) window.speechSynthesis.removeEventListener?.('voiceschanged', cariSuara);
    window.removeEventListener('pagehide', pergi);
  });

  return { bisaBicara, bisaBaca, tanpaSuaraId, mendengar, membaca, galat, otomatis, bicara, lepas, bacakan, siapkan, diam, aturOtomatis };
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
