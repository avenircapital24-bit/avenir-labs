/**
 * Comprehensive Spam & Deliverability Scorer for Email Marketing & Blasts
 * Complies with Google & Yahoo Sender Guidelines (Feb 2024+) & Anti-Spam Best Practices.
 */

// Kamus kata pemicu spam beserta saran pengganti yang formal & aman
export const SPAM_TRIGGER_DICTIONARY = [
  // 1. Klaim Finansial Berlebihan & Janji Palsu (High Risk)
  { word: 'cuan', label: 'cuan', weight: 12, category: 'Finansial & Klaim', suggestion: 'potensi imbal hasil / kinerja' },
  { word: 'garansi untung', label: 'garansi untung', weight: 20, category: 'Finansial & Klaim', suggestion: 'estimasi pertumbuhan fundamental' },
  { word: 'pasti untung', label: 'pasti untung', weight: 20, category: 'Finansial & Klaim', suggestion: 'potensi upside target harga' },
  { word: '100% untung', label: '100% untung', weight: 20, category: 'Finansial & Klaim', suggestion: 'probabilitas analisa terukur' },
  { word: '100% profit', label: '100% profit', weight: 20, category: 'Finansial & Klaim', suggestion: 'prospek apresiasi nilai' },
  { word: 'tanpa resiko', label: 'tanpa resiko', weight: 20, category: 'Finansial & Klaim', suggestion: 'dengan profil risiko terukur' },
  { word: 'tanpa risiko', label: 'tanpa risiko', weight: 20, category: 'Finansial & Klaim', suggestion: 'dengan mitigasi risiko terukur' },
  { word: 'risk free', label: 'risk free', weight: 18, category: 'Finansial & Klaim', suggestion: 'dengan pendekatan konservatif' },
  { word: 'cepat kaya', label: 'cepat kaya', weight: 25, category: 'Finansial & Klaim', suggestion: 'akumulasi aset jangka panjang' },
  { word: 'rahasia bandar', label: 'rahasia bandar', weight: 20, category: 'Finansial & Klaim', suggestion: 'analisis arus transaksi institusi' },
  { word: 'bocoran saham', label: 'bocoran saham', weight: 18, category: 'Finansial & Klaim', suggestion: 'ulasan riset fundamental emiten' },
  { word: 'pom-pom', label: 'pom-pom', weight: 15, category: 'Finansial & Klaim', suggestion: 'tinjauan sentimen pasar' },
  { word: 'pompom', label: 'pompom', weight: 15, category: 'Finansial & Klaim', suggestion: 'tinjauan pergerakan harga' },
  { word: 'passive income instan', label: 'passive income instan', weight: 20, category: 'Finansial & Klaim', suggestion: 'pendapatan dividen berkala' },
  { word: 'fix return', label: 'fix return', weight: 18, category: 'Finansial & Klaim', suggestion: 'estimasi yield historis' },
  { word: 'pinjaman online', label: 'pinjaman online', weight: 25, category: 'Finansial & Klaim', suggestion: 'fasilitas pembiayaan' },
  { word: 'pinjol', label: 'pinjol', weight: 25, category: 'Finansial & Klaim', suggestion: 'layanan finansial' },
  { word: 'dana cair', label: 'dana cair', weight: 20, category: 'Finansial & Klaim', suggestion: 'pencairan dana' },

  // 2. Desakan Berlebihan & Urgensi Palsu (Hype / Urgency)
  { word: 'jangan lewatkan', label: 'jangan lewatkan', weight: 6, category: 'Urgensi & Hype', suggestion: 'kami mengundang Anda mencermati' },
  { word: 'buruan', label: 'buruan', weight: 10, category: 'Urgensi & Hype', suggestion: 'segera konfirmasi kehadiran Anda' },
  { word: 'terbatas hari ini', label: 'terbatas hari ini', weight: 12, category: 'Urgensi & Hype', suggestion: 'tersedia selama periode publikasi' },
  { word: 'kesempatan terakhir', label: 'kesempatan terakhir', weight: 12, category: 'Urgensi & Hype', suggestion: 'kesempatan penutup sesi' },
  { word: 'hanya hari ini', label: 'hanya hari ini', weight: 10, category: 'Urgensi & Hype', suggestion: 'khusus pada sesi ini' },
  { word: 'urgent', label: 'urgent', weight: 10, category: 'Urgensi & Hype', suggestion: 'pemberitahuan penting' },
  { word: 'darurat', label: 'darurat', weight: 12, category: 'Urgensi & Hype', suggestion: 'informasi resmi' },
  { word: 'act now', label: 'act now', weight: 10, category: 'Urgensi & Hype', suggestion: 'kunjungi platform kami' },
  { word: 'limited time', label: 'limited time', weight: 8, category: 'Urgensi & Hype', suggestion: 'periode tertentu' },

  // 3. Promosi Agresif & Umpan Hadiah (Sales & Freebie)
  { word: 'gratis', label: 'gratis', weight: 8, category: 'Promosi & Hadiah', suggestion: 'tanpa biaya / complimentary' },
  { word: 'free', label: 'free', weight: 8, category: 'Promosi & Hadiah', suggestion: 'complimentary access' },
  { word: 'klaim hadiah', label: 'klaim hadiah', weight: 18, category: 'Promosi & Hadiah', suggestion: 'akses fasilitas keanggotaan' },
  { word: 'menang undian', label: 'menang undian', weight: 22, category: 'Promosi & Hadiah', suggestion: 'program apresiasi member' },
  { word: 'diskon gila', label: 'diskon gila', weight: 16, category: 'Promosi & Hadiah', suggestion: 'penawaran keanggotaan khusus' },
  { word: 'diskon 90%', label: 'diskon 90%', weight: 18, category: 'Promosi & Hadiah', suggestion: 'potongan harga promosi' },
  { word: 'bonus melimpah', label: 'bonus melimpah', weight: 15, category: 'Promosi & Hadiah', suggestion: 'benefit tambahan' },
  { word: 'bebas biaya selamanya', label: 'bebas biaya selamanya', weight: 15, category: 'Promosi & Hadiah', suggestion: 'fasilitas keanggotaan basic' },

  // 4. Clickbait & Tautan Memaksa (Clickbait)
  { word: 'klik disini sekarang', label: 'klik disini sekarang', weight: 12, category: 'Clickbait & CTA', suggestion: 'buka riset di platform' },
  { word: 'klik disini', label: 'klik disini', weight: 8, category: 'Clickbait & CTA', suggestion: 'pelajari selengkapnya' },
  { word: 'click here', label: 'click here', weight: 8, category: 'Clickbait & CTA', suggestion: 'view research brief' },
  { word: 'buka sekarang juga', label: 'buka sekarang juga', weight: 10, category: 'Clickbait & CTA', suggestion: 'kunjungi platform Avenir' },
  { word: 'jangan abaikan', label: 'jangan abaikan', weight: 10, category: 'Clickbait & CTA', suggestion: 'kami sampaikan informasi penting' },
];

// Domain shortener yang sering dicurigai spammer
const SUSPICIOUS_SHORTENERS = [
  'bit.ly', 'tinyurl.com', 'is.gd', 'buff.ly', 'ow.ly', 't.co', 
  'rebrand.ly', 'cutt.ly', 'shorturl.at', 'linktr.ee'
];

/**
 * Mengevaluasi skor keterkiriman email (Spam Score) secara real-time
 */
export function evaluateSpamScore(subject = '', body = '', senderEmail = '') {
  const issues = [];
  const positiveNotes = [];
  const suggestions = [];
  let score = 100;

  const cleanSubject = (subject || '').trim();
  const cleanBody = (body || '').trim();
  const lowerSubject = cleanSubject.toLowerCase();
  const lowerBody = cleanBody.toLowerCase();

  // -------------------------------------------------------------
  // 1. Evaluasi Subjek Email
  // -------------------------------------------------------------
  if (!cleanSubject) {
    score -= 30;
    issues.push({
      type: 'critical',
      title: 'Subjek Email Kosong',
      description: 'Email tanpa subjek akan langsung diblokir atau masuk folder spam oleh Gmail & Yahoo.',
      deduction: 30,
    });
  } else {
    // Evaluasi ALL CAPS pada subjek
    const subjectLettersOnly = cleanSubject.replace(/[^a-zA-Z]/g, '');
    if (subjectLettersOnly.length > 5) {
      const upperCount = cleanSubject.replace(/[^A-Z]/g, '').length;
      const upperRatio = upperCount / subjectLettersOnly.length;
      if (upperRatio > 0.4) {
        score -= 15;
        issues.push({
          type: 'warning',
          title: 'Huruf Kapital Berlebihan pada Subjek',
          description: `Penggunaan huruf kapital (${Math.round(upperRatio * 100)}%) memicu filter spam agresif. Gunakan Sentence case atau Title Case.`,
          deduction: 15,
        });
      }
    }

    // Tanda baca berulang pada subjek (!!, ???, $$$, %%%)
    if (/(!{2,}|\?{2,}|\${2,}|%{2,})/.test(cleanSubject)) {
      score -= 10;
      issues.push({
        type: 'warning',
        title: 'Tanda Baca Berulang pada Subjek',
        description: 'Tanda seru ganda (!!) atau tanda tanya (??) menurunkan reputasi pengirim.',
        deduction: 10,
      });
    }

    // Emoji berlebihan pada subjek (> 2 emoji)
    const emojiRegex = /[\u{1F300}-\u{1F6FF}\u{1F900}-\u{1F9FF}\u{2600}-\u{26FF}\u{2700}-\u{27BF}]/gu;
    const emojiMatches = cleanSubject.match(emojiRegex);
    if (emojiMatches && emojiMatches.length > 2) {
      score -= 8;
      issues.push({
        type: 'warning',
        title: 'Emoji Terlalu Banyak pada Subjek',
        description: `Ditemukan ${emojiMatches.length} emoji pada subjek. Batasi maksimal 1-2 emoji agar tidak terdeteksi promosi spam.`,
        deduction: 8,
      });
    }

    // Panjang subjek
    if (cleanSubject.length > 85) {
      score -= 5;
      issues.push({
        type: 'info',
        title: 'Subjek Terlalu Panjang',
        description: `Panjang subjek saat ini ${cleanSubject.length} karakter (ideal: 30 - 65 karakter agar tidak terpotong di layar smartphone).`,
        deduction: 5,
      });
    } else if (cleanSubject.length >= 25 && cleanSubject.length <= 70) {
      positiveNotes.push('Panjang subjek optimal untuk tampilan desktop & mobile.');
    }
  }

  // -------------------------------------------------------------
  // 2. Deteksi Kata Pemicu Spam & Rekomendasi Kata Pengganti
  // -------------------------------------------------------------
  const foundSpamWords = [];
  SPAM_TRIGGER_DICTIONARY.forEach(item => {
    const inSubject = lowerSubject.includes(item.word);
    const inBody = lowerBody.includes(item.word);

    if (inSubject || inBody) {
      foundSpamWords.push({
        ...item,
        location: inSubject && inBody ? 'Subjek & Isi Email' : inSubject ? 'Subjek' : 'Isi Email'
      });

      // Tambahkan ke saran pengganti
      suggestions.push({
        word: item.label,
        category: item.category,
        location: inSubject && inBody ? 'Subjek & Isi' : inSubject ? 'Subjek' : 'Isi',
        replacement: item.suggestion,
        reason: `Kata "${item.label}" sering memicu filter spam finansial.`
      });

      score -= item.weight;
    }
  });

  if (foundSpamWords.length > 0) {
    const totalDeduction = foundSpamWords.reduce((acc, curr) => acc + curr.weight, 0);
    issues.push({
      type: totalDeduction > 20 ? 'critical' : 'warning',
      title: `Terdeteksi ${foundSpamWords.length} Kata Pemicu Spam`,
      description: `Hindari istilah: ${foundSpamWords.map(w => `"${w.label}" (${w.location})`).join(', ')}. Lihat daftar saran kata pengganti di bawah.`,
      deduction: totalDeduction,
      items: foundSpamWords
    });
  } else {
    positiveNotes.push('Bersih dari kata-kata pemicu spam finansial & promosi agresif.');
  }

  // -------------------------------------------------------------
  // 3. Deteksi URL Shortener & Link Mencurigakan
  // -------------------------------------------------------------
  const foundShorteners = SUSPICIOUS_SHORTENERS.filter(s => lowerBody.includes(s));
  if (foundShorteners.length > 0) {
    score -= 15;
    issues.push({
      type: 'warning',
      title: 'Menggunakan Pemendek Tautan (URL Shortener)',
      description: `Ditemukan tautan singkat: ${foundShorteners.join(', ')}. Filter spam modern (Gmail/Yahoo) menandai URL shortener sebagai potensi phishing. Gunakan URL langsung dari domain utama.`,
      deduction: 15,
    });
  } else {
    positiveNotes.push('Tidak menggunakan URL shortener berisiko.');
  }

  // -------------------------------------------------------------
  // 4. Kepatuhan Unsubscribe & Legal Footer (Google & Yahoo 2024+)
  // -------------------------------------------------------------
  const hasUnsubscribe = lowerBody.includes('unsubscribe') || 
                         lowerBody.includes('berhenti langganan') || 
                         lowerBody.includes('preferensi email') ||
                         lowerBody.includes('/profile') ||
                         lowerBody.includes('opt-out');

  if (!hasUnsubscribe) {
    score -= 25;
    issues.push({
      type: 'critical',
      title: 'Tidak Ada Tautan Berhenti Langganan (Unsubscribe)',
      description: 'Kebijakan Google & Yahoo 2024 mewajibkan tautan Unsubscribe yang jelas. Ketiadaan tautan ini dapat menyebabkan domain diblokir permanen.',
      deduction: 25,
    });
  } else {
    positiveNotes.push('Memiliki tautan berhenti langganan / kelola preferensi email (Google & Yahoo Compliant).');
  }

  // Cek Alamat Fisik / Legal Perusahaan
  const hasPhysicalAddress = lowerBody.includes('jakarta') || 
                             lowerBody.includes('indonesia') || 
                             lowerBody.includes('pt avenir') || 
                             lowerBody.includes('avenir research') ||
                             lowerBody.includes('alamat');

  if (!hasPhysicalAddress) {
    score -= 10;
    issues.push({
      type: 'warning',
      title: 'Ketiadaan Alamat Legal Perusahaan',
      description: 'Regulasi CAN-SPAM mewajibkan identitas legal pengirim pada bagian footer email.',
      deduction: 10,
    });
  } else {
    positiveNotes.push('Menyertakan identitas legal perusahaan di footer.');
  }

  // -------------------------------------------------------------
  // 5. Personalisasi Penerima (Tag {{name}} / {{email}})
  // -------------------------------------------------------------
  const hasPersonalization = cleanSubject.includes('{{name}}') || 
                             cleanBody.includes('{{name}}') || 
                             cleanBody.includes('{{email}}');

  if (hasPersonalization) {
    positiveNotes.push('Menggunakan tag personalisasi nama/email dinamis (meningkatkan reputasi inbox).');
  } else {
    issues.push({
      type: 'info',
      title: 'Belum Menggunakan Tag Personalisasi',
      description: 'Gunakan tag {{name}} pada subjek atau salam pembuka agar email terasa personal dan interaktif.',
      deduction: 0,
    });
  }

  // -------------------------------------------------------------
  // 6. Kepadatan Konten & Struktur Teks
  // -------------------------------------------------------------
  if (cleanBody.length < 120) {
    score -= 15;
    issues.push({
      type: 'warning',
      title: 'Konten Email Terlalu Ringkas',
      description: 'Email yang terlalu pendek tanpa konteks deskriptif sering dicurigai sebagai phishing.',
      deduction: 15,
    });
  } else {
    positiveNotes.push('Struktur dan panjang konten email memadai.');
  }

  // -------------------------------------------------------------
  // 7. Domain Pengirim (Sender Domain Authentication Signal)
  // -------------------------------------------------------------
  if (senderEmail) {
    if (/@(gmail\.com|yahoo\.com|hotmail\.com|outlook\.com)$/i.test(senderEmail)) {
      score -= 20;
      issues.push({
        type: 'critical',
        title: 'Menggunakan Domain Email Publik Gratis',
        description: `Pengirim "${senderEmail}" menggunakan domain gratisan. Google & Yahoo akan memblokir pengiriman massal dari domain publik karena tidak memiliki SPF/DKIM kustom. Gunakan domain @avenirresearch.web.id atau domain korporat Anda.`,
        deduction: 20,
      });
    } else {
      positiveNotes.push('Menggunakan domain korporat terotentikasi.');
    }
  }

  // Clamp score antara 0 - 100
  score = Math.max(0, Math.min(100, score));

  // Tentukan Kategori Tingkat Keterkiriman
  let level = 'excellent'; // >= 85
  let levelLabel = 'Sangat Baik (Inbox Aman)';
  let levelColor = 'text-emerald-400 bg-emerald-500/10 border-emerald-500/30';
  let badgeColor = 'bg-emerald-500';

  if (score < 55) {
    level = 'danger';
    levelLabel = 'Beresiko Tinggi Masuk Spam';
    levelColor = 'text-rose-400 bg-rose-500/10 border-rose-500/30';
    badgeColor = 'bg-rose-500';
  } else if (score < 80) {
    level = 'warning';
    levelLabel = 'Cukup Baik (Perlu Optimasi)';
    levelColor = 'text-amber-400 bg-amber-500/10 border-amber-500/30';
    badgeColor = 'bg-amber-500';
  }

  return {
    score,
    level,
    levelLabel,
    levelColor,
    badgeColor,
    issues,
    suggestions,
    positiveNotes,
    passedCount: positiveNotes.length,
    issueCount: issues.length,
    suggestionCount: suggestions.length,
  };
}
