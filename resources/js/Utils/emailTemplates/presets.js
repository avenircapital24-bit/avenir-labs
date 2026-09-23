import { EMAIL_FONT_FAMILY } from './constants';
import { buildStandardEmailHtml } from './builder';
import { generateBenefitListSnippet, generateInsightBoxSnippet } from './snippets';

/**
 * Predefined corporate email templates for Avenir Research
 */
export const EMAIL_PRESET_TEMPLATES = [
  {
    id: 'research_report',
    name: 'Laporan Riset Emiten & Valuasi Saham',
    category: 'research',
    badge: 'Laporan Riset',
    description: 'Format komprehensif analisis emiten per saham dengan target harga, poin katalis, dan tautan platform riset.',
    defaultSubject: '[Riset emiten] Analisis valuasi dan target harga saham terbaru',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Laporan riset fundamental mendalam, valuasi emiten, dan target harga terbaru dari tim analis Avenir Research.',
      categoryBadge: 'RISET EMITEN & VALUASI',
      title: 'Analisis Valuasi & Potensi Kinerja Saham Unggulan',
      excerpt: 'Laporan riset komprehensif mengenai analisis rasio profitabilitas, struktur neraca, dan estimasi target harga konsensus emiten.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Tim analis Avenir Research telah merilis dokumen riset terbaru yang membahas prospek fundamental dan valuasi terkini dari sektor unggulan pasar modal Indonesia.
              </p>

              ${generateBenefitListSnippet({
                title: 'Sorotan Utama Riset:',
                points: [
                  'Kinerja Laba Bersih: Evaluasi pertumbuhan pendapatan dan margin operasional kuartal berjalan.',
                  'Valuasi DCF & P/E Band: Estimasi nilai intrinsik wajar dengan asumsi konservatif.',
                  'Katalis & Risiko Kunci: Pemetaan katalis positif dan faktor risiko sektoral yang wajib dipantau.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Anda dapat mengakses dokumen riset lengkap berupa data keuangan terstruktur, grafik historis, dan ringkasan eksekutif melalui terminal riset Avenir.
              </p>

              ${generateInsightBoxSnippet({
                text: 'Catatan Analis: Fokus utama terletak pada ketahanan margin laba di tengah volatilitas nilai tukar dan kebijakan suku bunga acuan.'
              })}
      `,
      ctaText: 'Buka Riset Lengkap di Platform',
      ctaUrl: 'https://researchavenir.com/desk-brief'
    })
  },
  {
    id: 'market_newsletter',
    name: 'Newsletter Riset & Market Outlook',
    category: 'newsletter',
    badge: 'Newsletter',
    description: 'Format editorial profesional untuk rangkuman mingguan pasar saham, arus modal asing, dan sentimen makroekonomi.',
    defaultSubject: '[Market outlook] Rangkuman sentimen pasar dan arus dana mingguan',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Rangkuman sentimen pasar, arus dana asing, dan strategi alokasi portofolio mingguan.',
      categoryBadge: 'WEEKLY MARKET OUTLOOK',
      title: 'Tinjauan Sentimen Pasar Saham & Arah Arus Modal',
      excerpt: 'Evaluasi mingguan pergerakan indeks acuan, dinamika transaksi investor institusi, serta sorotan rilis data makroekonomi domestik.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Memasuki pekan perdagangan baru, kami menyajikan evaluasi komprehensif mengenai dinamika bursa domestik dan global untuk memandu penyesuaian portofolio Anda.
              </p>

              ${generateBenefitListSnippet({
                title: 'Rangkuman Inti Pasar Pekan Ini:',
                points: [
                  'Arus Modal Investor Institusi: Pemetaan distribusi akumulasi pada saham-saham berkapitalisasi besar.',
                  'Dinamika Makroekonomi: Rilis data inflasi, neraca perdagangan, dan sinyal kebijakan moneter bank sentral.',
                  'Rotasi Sektoral: Peluang alokasi pada sektor defensif dengan valuasi atraktif.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Seluruh visualisasi heatmap transaksi, matriks valuasi sektoral, dan tinjauan teknis tersedia secara interaktif di platform Avenir Research.
              </p>

              ${generateInsightBoxSnippet({
                text: 'Indikator Utama: Indeks acuan bergerak menguji area resistansi penting didukung peningkatan volume transaksi pada sektor perbankan dan energi.'
              })}
      `,
      ctaText: 'Baca Rangkuman Pasar Lengkap',
      ctaUrl: 'https://researchavenir.com/katalog'
    })
  },
  {
    id: 'news_update',
    name: 'Berita Pasar Saham & Breaking News',
    category: 'news',
    badge: 'Kilas Pasar',
    description: 'Format kilas cepat kabar bursa, sentimen ekonomi global, aksi korporasi emiten, dan update regulasi pasar modal.',
    defaultSubject: '[Berita pasar] Update sentimen pasar modal dan aksi korporasi',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Update berita pasar saham dan aksi korporasi emiten terkini dari Avenir Research.',
      categoryBadge: 'BERITA & AKSI KORPORASI',
      title: 'Update Terkini Sentimen Pasar & Keterbukaan Informasi',
      excerpt: 'Ringkasan kabar bursa terkini, keterbukaan informasi emiten terdaftar, dan dampak langsung terhadap pergerakan harga pasar.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Berikut rangkuman berita dan keterbukaan informasi emiten yang patut dicermati pada sesi perdagangan hari ini:
              </p>

              ${generateBenefitListSnippet({
                title: 'Poin Keterbukaan Informasi:',
                points: [
                  'Aksi Korporasi & Dividen: Keputusan RUPS terkait pembagian dividen tunai dan jadwal cum-date.',
                  'Ekspansi & Kontrak Baru: Perolehan kontrak strategis yang berpotensi menopang pendapatan masa depan.',
                  'Restrukturisasi & Efisiensi: Langkah optimasi operasional manajemen untuk memperbaiki arus kas.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Pantau dampak perkembangan berita ini terhadap rasio valuasi saham terkait melalui sistem Avenir Research.
              </p>
      `,
      ctaText: 'Baca Berita Lengkap',
      ctaUrl: 'https://researchavenir.com/news'
    })
  },
  {
    id: 'education_article',
    name: 'Artikel Edukasi & Strategi Investasi',
    category: 'article',
    badge: 'Edukasi Member',
    description: 'Format artikel edukatif berorientasi nilai jangka panjang mengenai metodologi analisis fundamental dan manajemen risiko.',
    defaultSubject: '[Edukasi investasi] Panduan membaca arus kas dan kesehatan neraca emiten',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Panduan edukasi metodologi analisis fundamental dan kerangka manajemen risiko portofolio.',
      categoryBadge: 'EDUKASI & STRATEGI',
      title: 'Panduan Analisis Laporan Keuangan untuk Keputusan Investasi',
      excerpt: 'Kerangka kerja praktis dalam mengevaluasi arus kas operasional, rasio likuiditas, dan struktur utang emiten sebelum mengambil posisi investasi.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Dalam berinvestasi saham berbasis fundamental, kemampuan membaca laporan arus kas sering kali memberikan sinyal lebih objektif dibandingkan sekadar melihat laba bersih akrual.
              </p>

              ${generateBenefitListSnippet({
                title: 'Kerangka Analisis yang Dibahas:',
                points: [
                  'Kualitas Arus Kas Operasional: Memverifikasi apakah laba bersih benar-benar terealisasi menjadi kas nyata.',
                  'Analisis Free Cash Flow (FCF): Mengukur kapasitas emiten dalam membagikan dividen atau ekspansi tanpa beban utang.',
                  'Rasio Cakupan Bunga (Interest Coverage): Menguji ketahanan perusahaan menghadapi era suku bunga tinggi.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Pelajari ulasan lengkap beserta studi kasus emiten di Bursa Efek Indonesia melalui pustaka artikel edukasi Avenir.
              </p>

              ${generateInsightBoxSnippet({
                text: 'Prinsip Dasar: Pertumbuhan pendapatan yang sehat selalu diiringi oleh konversi piutang yang lancar dan kas operasional yang positif.'
              })}
      `,
      ctaText: 'Pelajari Artikel Lengkap',
      ctaUrl: 'https://researchavenir.com/artikel'
    })
  },
  {
    id: 'special_offer',
    name: 'Penawaran Khusus Membership Pro & Fitur Baru',
    category: 'promo',
    badge: 'Penawaran',
    description: 'Format penawaran akses eksklusif ke fitur terminal riset tingkat lanjut dan keanggotaan institusi/retail.',
    defaultSubject: 'Akses penuh seluruh database riset fundamental Avenir Research',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Penawaran khusus untuk mengakses Pro Membership, riset emiten tanpa batas, dan data fundamental historis.',
      categoryBadge: 'PENAWARAN KEANGGOTAAN',
      title: 'Tingkatkan Akurasi Keputusan Investasi Anda',
      excerpt: 'Buka akses penuh ke seluruh direktori analisis emiten, kalkulator estimasi nilai wajar, dan notifikasi riset eksklusif.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Dapatkan akses tanpa batas ke seluruh direktori analisis independen dan alat bantu evaluasi fundamental pasar modal melalui program Keanggotaan Pro Avenir Research.
              </p>

              ${generateBenefitListSnippet({
                title: 'Akses Eksklusif yang Anda Dapatkan:',
                points: [
                  'Laporan Riset Emiten Mendalam: Analisis model bisnis, rasio keuangan, dan target harga konsensus.',
                  'Kalkulator Valuasi Terintegrasi: Simulasi nilai wajar saham berdasarkan asumsi pertumbuhan personal.',
                  'Data Historis Lengkap: Akses 10 tahun data kinerja keuangan emiten terstandarisasi.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Gunakan tautan di bawah ini untuk melihat detail paket keanggotaan dan aktivasi akun Anda.
              </p>
      `,
      ctaText: 'Lihat Paket Keanggotaan Pro',
      ctaUrl: 'https://researchavenir.com/subscription'
    })
  },
  {
    id: 'webinar_invitation',
    name: 'Undangan Webinar Riset & Sesi Diskusi Analis',
    category: 'webinar',
    badge: 'Undangan Sesi',
    description: 'Format undangan acara diskusi langsung dengan tim analis seputar proyeksi pasar dan strategi investasi.',
    defaultSubject: '[Undangan webinar] Diskusi eksklusif arah pasar saham bersama analis',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Undangan mengikuti sesi webinar dan tanya jawab langsung bersama analis Avenir Research.',
      categoryBadge: 'UNDANGAN EKSKLUSIF',
      title: 'Sesi Diskusi Eksklusif: Analisis Arah Pasar Modal',
      excerpt: 'Bergabunglah dalam sesi interaktif bersama analis Avenir Research untuk mendiskusikan peluang saham dan manajemen risiko portofolio.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Kami mengundang Anda untuk menghadiri sesi diskusi daring interaktif bersama tim riset Avenir guna membahas perkembangan pasar terkini secara objektif.
              </p>

              ${generateBenefitListSnippet({
                title: 'Agenda Pembahasan:',
                points: [
                  'Outlook Makroekonomi & Suku Bunga: Implikasi kebijakan moneter terhadap bursa saham domestik.',
                  'Pembedahan Valuasi Emiten Pilihan: Studi kasus valuasi dan analisis neraca sektor unggulan.',
                  'Sesi Tanya Jawab Langsung: Kesempatan mengajukan pertanyaan seputar analisis emiten dan portofolio.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Kapasitas peserta dibatasi untuk menjaga efektivitas sesi diskusi. Silakan daftarkan kehadiran Anda melalui tautan di bawah ini.
              </p>
      `,
      ctaText: 'Daftar Sesi Webinar Sekarang',
      ctaUrl: 'https://researchavenir.com'
    })
  },
  {
    id: 'formal_letter',
    name: 'Pengumuman Resmi & Notifikasi Sistem',
    category: 'announcement',
    badge: 'Pengumuman',
    description: 'Format surat resmi korporat untuk pembaharuan fitur, pemeliharaan sistem, atau perubahan regulasi platform.',
    defaultSubject: 'Pemberitahuan resmi pembaruan layanan platform Avenir Research',
    htmlContent: buildStandardEmailHtml({
      preheader: 'Pemberitahuan resmi mengenai pembaruan sistem dan operasional layanan Avenir Research.',
      categoryBadge: 'PENGUMUMAN RESMI',
      title: 'Pemberitahuan Pembaruan Sistem & Fitur Layanan',
      excerpt: 'Informasi resmi terkait peningkatan infrastruktur data dan penambahan modul analisis pada platform Avenir Research.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Dalam rangka meningkatkan kecepatan pemrosesan data dan stabilitas akses direktori riset, kami menyampaikan informasi pembaruan sistem pada platform Avenir Research.
              </p>

              ${generateBenefitListSnippet({
                title: 'Rincian Peningkatan Layanan:',
                points: [
                  'Peningkatan Kecepatan Data: Akses query laporan keuangan emiten lebih cepat dan responsif.',
                  'Pembaruan Tampilan Visualisasi: Grafik performa historis dan perbandingan valuasi yang lebih komprehensif.',
                  'Jadwal Pemeliharaan: Seluruh fitur tetap beroperasi normal selama proses integrasi berlangsung.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Jika Anda memiliki pertanyaan atau kendala operasional, tim dukungan kami siap membantu melalui saluran komunikasi resmi.
              </p>
      `,
      ctaText: 'Kunjungi Platform Avenir',
      ctaUrl: 'https://researchavenir.com'
    })
  }
];
