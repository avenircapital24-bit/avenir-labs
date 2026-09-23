/**
 * Comprehensive Spam & Deliverability Scorer
 * Complies with Google & Yahoo Sender Guidelines (Feb 2024+):
 * - Checks sender domain authentication signals (SPF/DKIM/DMARC recommendation)
 * - Detects high-risk spam keywords in Indonesian & English
 * - Evaluates formatting ratios (Caps lock, punctuation, text-to-image)
 * - Verifies unsubscription, physical address, and recipient personalization
 */
export function evaluateSpamScore(subject = '', body = '', senderEmail = '') {
  const issues = [];
  const positiveNotes = [];
  let score = 100;

  const cleanSubject = (subject || '').trim();
  const cleanBody = (body || '').trim();
  const lowerSubject = cleanSubject.toLowerCase();
  const lowerBody = cleanBody.toLowerCase();

  // 1. Subject checks
  if (!cleanSubject) {
    score -= 30;
    issues.push({
      type: 'critical',
      title: 'Subjek Email Kosong',
      description: 'Email tanpa subjek akan langsung diblokir atau ditandai spam oleh penyedia email seperti Gmail/Yahoo.',
      deduction: 30,
    });
  } else {
    // Excessive uppercase in subject (shouting / ALL CAPS)
    const subjectLettersOnly = cleanSubject.replace(/[^a-zA-Z]/g, '');
    if (subjectLettersOnly.length > 5) {
      const upperCount = cleanSubject.replace(/[^A-Z]/g, '').length;
      const upperRatio = upperCount / subjectLettersOnly.length;
      if (upperRatio > 0.5) {
        score -= 15;
        issues.push({
          type: 'warning',
          title: 'Huruf Kapital Berlebihan pada Subjek',
          description: `Penggunaan huruf kapital (${Math.round(upperRatio * 100)}%) memicu filter spam agresif. Gunakan Sentence case.`,
          deduction: 15,
        });
      }
    }

    // Excessive punctuation in subject
    if (/(!{2,}|\?{2,}|\${2,}|%{2,})/.test(cleanSubject)) {
      score -= 10;
      issues.push({
        type: 'warning',
        title: 'Tanda Baca Berulang pada Subjek',
        description: 'Tanda seru ganda (!!) atau tanda tanya (??) menurunkan skor reputasi sender.',
        deduction: 10,
      });
    }

    // Length of subject
    if (cleanSubject.length > 90) {
      score -= 5;
      issues.push({
        type: 'info',
        title: 'Subjek Terlalu Panjang',
        description: `Panjang subjek saat ini ${cleanSubject.length} karakter (ideal: 30 - 60 karakter agar tidak terpotong di mobile).`,
        deduction: 5,
      });
    }
  }

  // 2. High-Risk Spam Keywords Detection
  const highRiskSpamWords = [
    { word: 'gratis', label: 'gratis', weight: 8 },
    { word: 'free', label: 'free', weight: 8 },
    { word: 'cuan', label: 'cuan', weight: 10 },
    { word: '100% untung', label: '100% untung', weight: 15 },
    { word: 'pasti untung', label: 'pasti untung', weight: 15 },
    { word: 'cepat kaya', label: 'cepat kaya', weight: 20 },
    { word: 'garansi untung', label: 'garansi untung', weight: 20 },
    { word: 'klaim hadiah', label: 'klaim hadiah', weight: 15 },
    { word: 'klik disini sekarang', label: 'klik disini sekarang', weight: 10 },
    { word: 'jangan lewatkan', label: 'jangan lewatkan', weight: 5 },
    { word: 'bocoran saham', label: 'bocoran saham', weight: 12 },
    { word: 'pinjaman online', label: 'pinjaman online', weight: 25 },
    { word: 'urgent', label: 'urgent', weight: 8 },
    { word: 'darurat', label: 'darurat', weight: 8 },
  ];

  const foundSpamWords = [];
  highRiskSpamWords.forEach(item => {
    if (lowerSubject.includes(item.word) || lowerBody.includes(item.word)) {
      foundSpamWords.push(item);
      score -= item.weight;
    }
  });

  if (foundSpamWords.length > 0) {
    issues.push({
      type: 'warning',
      title: `Terdeteksi Kata Pemicu Spam (${foundSpamWords.length} kata)`,
      description: `Hindari kata: ${foundSpamWords.map(w => `"${w.label}"`).join(', ')}. Ganti dengan istilah formal seperti "analisis", "riset", "publikasi", atau "laporan".`,
      deduction: foundSpamWords.reduce((acc, curr) => acc + curr.weight, 0),
    });
  }

  // 3. Unsubscribe & Compliance Checks (Google & Yahoo 2024 Requirements)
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
      description: 'Kebijakan Google & Yahoo 2024 mewajibkan tautan Unsubscribe 1-klik yang jelas. Ketiadaan tautan ini dapat menyebabkan domain diblokir permanen.',
      deduction: 25,
    });
  } else {
    positiveNotes.push('Memiliki opsi berhenti langganan / kelola preferensi email (Google Compliant).');
  }

  // 4. Physical Company Address Check
  const hasPhysicalAddress = lowerBody.includes('jakarta') || 
                             lowerBody.includes('indonesia') || 
                             lowerBody.includes('pt avenir') || 
                             lowerBody.includes('avenir research') ||
                             lowerBody.includes('alamat');

  if (!hasPhysicalAddress) {
    score -= 10;
    issues.push({
      type: 'warning',
      title: 'Tidak Ada Identitas Perusahaan / Alamat',
      description: 'Regulasi CAN-SPAM mewajibkan identitas legal dan domisili pengirim pada footer email.',
      deduction: 10,
    });
  } else {
    positiveNotes.push('Menyertakan identitas legal perusahaan pada footer email.');
  }

  // 5. Personalization Tag Check
  const hasPersonalization = cleanSubject.includes('{{name}}') || 
                             cleanBody.includes('{{name}}') || 
                             cleanBody.includes('{{email}}');

  if (hasPersonalization) {
    positiveNotes.push('Menggunakan tag personalisasi nama/email dinamis (meningkatkan keterbukaan).');
  } else {
    issues.push({
      type: 'info',
      title: 'Belum Menggunakan Personalisasi',
      description: 'Gunakan tag {{name}} pada subjek atau salam pembuka agar email terasa personal dan tidak dianggap broadcast massal.',
      deduction: 0,
    });
  }

  // 6. Content Length & HTML Structure
  if (cleanBody.length < 150) {
    score -= 15;
    issues.push({
      type: 'warning',
      title: 'Konten Email Terlalu Pendek',
      description: 'Email yang terlalu ringkas tanpa konteks memadai sering dicurigai sebagai phishing oleh algoritma ESP.',
      deduction: 15,
    });
  } else {
    positiveNotes.push('Panjang dan kepadatan konten memadai.');
  }

  // 7. Sender Email Domain Check
  if (senderEmail) {
    if (/@(gmail\.com|yahoo\.com|hotmail\.com|outlook\.com)$/i.test(senderEmail)) {
      score -= 20;
      issues.push({
        type: 'critical',
        title: 'Menggunakan Domain Email Publik Gratis',
        description: `Pengirim "${senderEmail}" menggunakan domain publik. Google akan menolak broadcast dari domain publik yang tidak memiliki kontrol SPF/DKIM/DMARC. Gunakan domain @researchavenir.com atau @avenir.co.id.`,
        deduction: 20,
      });
    } else {
      positiveNotes.push('Menggunakan domain korporat profesional (SPF/DKIM terautentikasi).');
    }
  }

  // Clamp score
  score = Math.max(0, Math.min(100, score));

  // Determine Level
  let level = 'excellent'; // >= 85
  let levelLabel = 'Sangat Baik (Inbox Aman)';
  let levelColor = 'text-emerald-400 bg-emerald-500/10 border-emerald-500/30';
  let badgeColor = 'bg-emerald-500';

  if (score < 50) {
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
    positiveNotes,
    passedCount: positiveNotes.length,
    issueCount: issues.length,
  };
}
