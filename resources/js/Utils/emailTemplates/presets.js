import { EMAIL_FONT_FAMILY } from './constants';
import { buildStandardEmailHtml } from './builder';
import { generateBenefitListSnippet, generateInsightBoxSnippet, generateDataTableSnippet } from './snippets';

/**
 * Predefined corporate email templates for Avenir Research
 * 18 variations across 6 categories (Dark Editorial, Terang / Clean Light, Formal Korporat)
 */
export const EMAIL_PRESET_TEMPLATES = [
  // ==========================================
  // 1. KATEGORI: RISET EMITEN & VALUASI (research)
  // ==========================================
  {
    id: 'research_report',
    name: 'Laporan Riset Emiten & Valuasi (Dark)',
    category: 'research',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Riset Terkini',
    description: 'Format komprehensif analisis emiten dengan target harga, poin katalis, dan highlight valuasi dalam balutan Dark Obsidian.',
    defaultSubject: '[Riset emiten] Analisis valuasi dan target harga saham terbaru',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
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
                theme: 'dark',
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
                theme: 'dark',
                text: 'Catatan Analis: Fokus utama terletak pada ketahanan margin laba di tengah volatilitas nilai tukar dan arah suku bunga acuan.'
              })}
      `,
      ctaText: 'Buka Riset Lengkap di Platform',
      ctaUrl: 'https://researchavenir.com/desk-brief'
    })
  },
  {
    id: 'research_light',
    name: 'Laporan Riset & Valuasi Saham (Terang)',
    category: 'research',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Riset Terang',
    description: 'Format bersih berlatar putih dengan keterbacaan tinggi, grafik komparasi, dan tabel ringkasan valuasi emiten.',
    defaultSubject: '[Riset Analis] Tinjauan fundamental dan estimasi nilai wajar saham pilihan',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Analisis fundamental saham, margin profitabilitas, dan target harga konsensus dari Avenir Research.',
      categoryBadge: 'LAPORAN RISET SAHAM',
      title: 'Tinjauan Fundamental & Estimasi Nilai Wajar Saham',
      excerpt: 'Evaluasi independen terhadap kinerja neraca keuangan, ketahanan arus kas, dan proyeksi dividen tahun buku berjalan.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Berikut rangkuman riset fundamental emiten pilihan yang telah diperbarui oleh tim analis Avenir Research untuk memandu pertimbangan investasi Anda:
              </p>

              ${generateDataTableSnippet({
                theme: 'light',
                headers: ['Kode Saham', 'Rekomendasi', 'Target Harga', 'Potensi Upside'],
                rows: [
                  ['BBCA', 'Akumulasi', 'Rp 11.200', '+14.5%'],
                  ['BMRI', 'Buy on Weakness', 'Rp 7.400', '+16.2%'],
                  ['ASII', 'Netral / Hold', 'Rp 5.300', '+6.0%']
                ]
              })}

              ${generateBenefitListSnippet({
                theme: 'light',
                title: 'Ringkasan Faktor Penentu:',
                points: [
                  'Kualitas Aset & NPL: Rasio kredit bermasalah tetap terkendali di bawah rata-rata industri perbankan.',
                  'Pertumbuhan Kredit: Ekspansi segmen korporasi dan komersial tumbuh dua digit secara tahunan.',
                  'Ketahanan Likuiditas: Rasio LDR dan CASA berada pada level optimal menopang NIM.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Unduh file PDF riset lengkap beserta model keuangan interaktif langsung di dashboard Avenir.
              </p>
      `,
      ctaText: 'Pelajari Laporan Riset Saham',
      ctaUrl: 'https://researchavenir.com/katalog'
    })
  },
  {
    id: 'research_formal',
    name: 'Executive Equity Research Memo (Formal)',
    category: 'research',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Formal Memo',
    description: 'Format surat riset resmi eksekutif dengan struktur institusional, metodologi valuasi terstandarisasi, dan disclaimer ketat.',
    defaultSubject: 'Executive Research Note: Tinjauan Kinerja Sektoral & Valuasi Portofolio',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Executive Research Note dari Avenir Research untuk investor institusional dan profesional.',
      categoryBadge: 'EXECUTIVE RESEARCH NOTE',
      title: 'Tinjauan Komparasi Sektoral & Analisis Sensitivitas Valuasi',
      excerpt: 'Dokumen telaah mendalam bagi pengelola portofolio profesional mengenai implikasi makro terhadap valuasi emiten berkapitalisasi besar.',
      greeting: 'Kepada Yth. {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Bersama ini kami sampaikan ringkasan eksekutif publikasi riset pasar modal berkala dari divisi Research Intelligence Avenir Fortuna Corporindo.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Poin Kunci Analisis Institusional:',
                points: [
                  'Sensitivitas Valuasi DCF: Model valuasi memperhitungkan perubahan asumsi WACC dan proyeksi pertumbuhan jangka panjang.',
                  'Evaluasi Kebijakan Deviden: Proyeksi dividen payout ratio emiten berbasis arus kas bebas operasional.',
                  'Risiko Regulasi & Makro: Pemetaan skenario dampak penyesuaian tarif pajak dan regulasi sektoral.'
                ]
              })}

              ${generateInsightBoxSnippet({
                theme: 'formal',
                text: 'Metodologi: Seluruh angka dan rasio diturunkan dari laporan keuangan audited terstandarisasi dengan penyesuaian pos non-operasional.'
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Akses penuh terhadap lembar kerja spreadsheet dan model finansial tersedia pada terminal riset Avenir.
              </p>
      `,
      ctaText: 'Akses Dokumen Riset Eksekutif',
      ctaUrl: 'https://researchavenir.com/desk-brief'
    })
  },

  // ==========================================
  // 2. KATEGORI: BERITA PASAR & BREAKING NEWS (news)
  // ==========================================
  {
    id: 'news_update',
    name: 'Berita Pasar Saham & Breaking Flash (Dark)',
    category: 'news',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Kilas Pasar',
    description: 'Format kilas cepat kabar bursa, sentimen ekonomi global, aksi korporasi emiten, dan update regulasi pasar modal.',
    defaultSubject: '[Berita pasar] Update sentimen pasar modal dan aksi korporasi terkini',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
      preheader: 'Update berita pasar saham dan aksi korporasi emiten terkini dari Avenir Research.',
      categoryBadge: 'BERITA & AKSI KORPORASI',
      title: 'Update Terkini Sentimen Pasar & Keterbukaan Informasi',
      excerpt: 'Ringkasan kabar bursa terkini, keterbukaan informasi emiten terdaftar, dan dampak langsung terhadap dinamika perdagangan.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Berikut rangkuman berita dan keterbukaan informasi emiten yang patut dicermati pada sesi perdagangan hari ini:
              </p>

              ${generateBenefitListSnippet({
                theme: 'dark',
                title: 'Poin Keterbukaan Informasi Kunci:',
                points: [
                  'Aksi Korporasi & Dividen: Keputusan RUPS terkait pembagian dividen interim dan jadwal cum-date.',
                  'Ekspansi & Kontrak Baru: Perolehan kontrak strategis baru yang berpotensi menopang pendapatan masa depan.',
                  'Restrukturisasi Operasional: Langkah optimasi operasional manajemen guna memperkuat arus kas.'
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
    id: 'news_light',
    name: 'Kilas Bursa & Ringkasan Berita Pagi (Terang)',
    category: 'news',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Morning News',
    description: 'Format buletin pagi yang cerah dan ringkas untuk menemani pembukaan sesi perdagangan pasar saham.',
    defaultSubject: '[Morning brief] Rangkuman sentimen global dan agenda bursa hari ini',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Morning market brief: sentimen bursa global, komoditas, dan agenda emiten hari ini.',
      categoryBadge: 'MORNING MARKET BRIEF',
      title: 'Rangkuman Sentimen Global & Agenda Perdagangan Hari Ini',
      excerpt: 'Panduan pembukaan pasar: pergerakan bursa Wall Street, harga komoditas utama, serta sentimen makro domestik.',
      greeting: 'Selamat Pagi {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Sebelum memulai aktivitas perdagangan hari ini, berikut rangkuman katalis global dan agenda bursa yang perlu diantisipasi:
              </p>

              ${generateBenefitListSnippet({
                theme: 'light',
                title: 'Sorotan Pembukaan Pasar:',
                points: [
                  'Bursa Global & Regional: Indeks utama ditutup bervariasi menyusul rilis data ketenagakerjaan AS.',
                  'Pasar Komoditas: Penguatan harga minyak mentah dan nikel membuka peluang sentimen positif sektor energi.',
                  'Agenda RUPS & Publikasi: Agenda keterbukaan informasi sejumlah emiten sektor konsumsi dan industri.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Simak live update berita dan analisis pergerakan saham secara real-time di portal Avenir News.
              </p>
      `,
      ctaText: 'Lihat Update Berita Real-Time',
      ctaUrl: 'https://researchavenir.com/news'
    })
  },
  {
    id: 'news_formal',
    name: 'Buletin Resmi Intelijen Pasar Modal (Formal)',
    category: 'news',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Warta Pasar',
    description: 'Format laporan resmi warta bursa dengan tata letak editorial rapi dan penyajian fakta terverifikasi.',
    defaultSubject: 'Warta Pasar Modal: Rilis Resmi Keterbukaan Informasi & Dinamika Regulasi',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Buletin warta resmi keterbukaan informasi emiten dan regulasi pasar modal.',
      categoryBadge: 'WARTA RESMI PASAR MODAL',
      title: 'Pemberitahuan Keterbukaan Informasi Emiten & Dinamika Regulasi',
      excerpt: 'Dokumen informasi resmi mengenai aksi korporasi signifikan, kepatuhan pelaporan emiten, dan pengumuman regulator bursa.',
      greeting: 'Yth. Rekan Investor & Pembaca {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Divisi Pemberitaan Avenir menyampaikan rekapitulasi keterbukaan informasi resmi emiten dan pengumuman bursa sebagai referensi tata kelola portofolio Anda.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Rincian Keterbukaan Informasi:',
                points: [
                  'Perubahan Kepemilikan Saham Signifikan: Transaksi pemegang saham pengendali dan institusi terdaftar.',
                  'Klarifikasi Manajemen: Tanggapan resmi manajemen emiten terhadap volatilitas transaksi bursa.',
                  'Penyampaian Laporan Keuangan Interim: Update status kepatuhan penyampaian laporan kuartalan.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Seluruh data bersumber dari pengumuman resmi keterbukaan informasi Bursa Efek Indonesia dan regulator terkait.
              </p>
      `,
      ctaText: 'Buka Arsip Berita Resmi',
      ctaUrl: 'https://researchavenir.com/news'
    })
  },

  // ==========================================
  // 3. KATEGORI: ARTIKEL EDUKASI & STRATEGI (article)
  // ==========================================
  {
    id: 'education_article',
    name: 'Editorial Analisis & Deep Dive Saham (Dark)',
    category: 'article',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Edukasi Member',
    description: 'Format esai editorial berorientasi nilai jangka panjang mengenai metodologi analisa fundamental dan manajemen risiko.',
    defaultSubject: '[Edukasi investasi] Panduan membaca arus kas dan kesehatan neraca emiten',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
      preheader: 'Panduan edukasi metodologi analisis fundamental dan kerangka manajemen risiko portofolio.',
      categoryBadge: 'EDUKASI & STRATEGI INVESTASI',
      title: 'Panduan Analisis Laporan Keuangan untuk Keputusan Investasi',
      excerpt: 'Kerangka kerja praktis dalam mengevaluasi arus kas operasional, rasio likuiditas, dan struktur utang emiten sebelum mengambil posisi investasi.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Dalam berinvestasi saham berbasis fundamental, kemampuan membaca laporan arus kas sering kali memberikan sinyal lebih objektif dibandingkan sekadar melihat laba bersih akrual.
              </p>

              ${generateBenefitListSnippet({
                theme: 'dark',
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
                theme: 'dark',
                text: 'Prinsip Dasar: Pertumbuhan pendapatan yang sehat selalu diiringi oleh konversi piutang yang lancar dan kas operasional yang positif.'
              })}
      `,
      ctaText: 'Pelajari Artikel Lengkap',
      ctaUrl: 'https://researchavenir.com/artikel'
    })
  },
  {
    id: 'article_light',
    name: 'Panduan Strategi & Edukasi Cerdas (Terang)',
    category: 'article',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Panduan Investasi',
    description: 'Format artikel edukatif bersih dengan tips praktis, langkah implementasi, dan infografis strategi portofolio.',
    defaultSubject: '[Strategi Portofolio] Cara membangun alokasi aset defensif di tengah volatilitas',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Tips praktis diversifikasi portofolio dan pemilihan saham defensif dari Avenir Research.',
      categoryBadge: 'STRATEGI & MANAJEMEN RISIKO',
      title: 'Membangun Alokasi Aset Defensif di Tengah Volatilitas Pasar',
      excerpt: 'Langkah praktis menyeimbangkan portofolio saham dengan kombinasi emiten dividend yield tinggi dan perusahaan dengan neraca bebas utang.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Menghadapi dinamika siklus ekonomi, strategi alokasi aset yang terdisiplin menjadi kunci utama dalam melindungi nilai modal dan menjaga imbal hasil jangka panjang.
              </p>

              ${generateBenefitListSnippet({
                theme: 'light',
                title: '3 Pilar Portofolio Tangguh:',
                points: [
                  'Karakteristik Saham Defensif: Memilih sektor kebutuhan pokok dan utilitas dengan elastisitas permintaan rendah.',
                  'Disiplin Evaluasi Valuasi: Menghindari emiten dengan kelipatan valuasi berlebih di atas rata-rata historis 5 tahun.',
                  'Manajemen Posisi Kas: Menjaga likuiditas untuk memanfaatkan momentum koreksi harga pada saham berkualitas.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Baca artikel lengkap beserta studi kasus simulasi alokasi modal di kanal Edukasi Avenir.
              </p>
      `,
      ctaText: 'Baca Panduan Portofolio',
      ctaUrl: 'https://researchavenir.com/artikel'
    })
  },
  {
    id: 'article_formal',
    name: 'Modul Edukasi Fundamental & Tata Kelola (Formal)',
    category: 'article',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Kajian Analis',
    description: 'Format kajian akademis terstruktur mengenai prinsip Good Corporate Governance (GCG) dan evaluasi fundamental.',
    defaultSubject: 'Kajian Analisis: Evaluasi Tata Kelola Perusahaan (GCG) & Kualitas Laba Emiten',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Kajian metodologi evaluasi tata kelola emiten dan integritas laporan keuangan.',
      categoryBadge: 'KAJIAN TATA KELOLA & ANALISIS',
      title: 'Evaluasi Tata Kelola Perusahaan (GCG) & Integritas Kualitas Laba',
      excerpt: 'Kerangka metodologis dalam mengidentifikasi sinyal bendera merah (red flags) pada catatan atas laporan keuangan emiten.',
      greeting: 'Kepada Rekan Member {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Kami mempersembahkan modul kajian mendalam mengenai kerangka evaluasi tata kelola perusahaan publik dan kehati-hatian dalam menganalisis laba akrual.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Pokok Bahasan Metodologi:',
                points: [
                  'Transaksi Pihak Berelasi (Related Party Transactions): Menilai kewajaran transaksi afiliasi dalam laporan keuangan.',
                  'Konsistensi Kebijakan Depresiasi & Amortisasi: Memeriksa stabilitas estimasi masa manfaat aset produktif.',
                  'Struktur Kepemilikan & Independensi Dewan: Efektivitas fungsi pengawasan dewan komisaris independen.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Materi kajian lengkap dapat dijadikan acuan kerangka uji tuntas (due diligence) sebelum alokasi investasi.
              </p>
      `,
      ctaText: 'Buka Modul Kajian Lengkap',
      ctaUrl: 'https://researchavenir.com/artikel'
    })
  },

  // ==========================================
  // 4. KATEGORI: PENAWARAN & FITUR BARU (promo)
  // ==========================================
  {
    id: 'special_offer',
    name: 'Peluncuran Fitur Pro & Terminal Riset (Dark)',
    category: 'promo',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Fitur Pro',
    description: 'Format penawaran akses eksklusif ke fitur terminal riset tingkat lanjut dan keanggotaan institusi/retail dengan nuansa Dark Tech premium.',
    defaultSubject: 'Akses penuh seluruh database riset fundamental Avenir Research',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
      preheader: 'Penawaran khusus untuk mengakses Pro Membership, riset emiten tanpa batas, dan data fundamental historis.',
      categoryBadge: 'PENAWARAN KEANGGOTAAN PRO',
      title: 'Tingkatkan Akurasi Keputusan Investasi Anda',
      excerpt: 'Buka akses penuh ke seluruh direktori analisis emiten, kalkulator estimasi nilai wajar, dan notifikasi riset berkala.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Dapatkan akses tanpa batas ke seluruh direktori analisis independen dan alat bantu evaluasi fundamental pasar modal melalui program Keanggotaan Pro Avenir Research.
              </p>

              ${generateBenefitListSnippet({
                theme: 'dark',
                title: 'Akses Eksklusif yang Anda Dapatkan:',
                points: [
                  'Laporan Riset Emiten Mendalam: Analisis model bisnis, rasio keuangan, dan target harga konsensus.',
                  'Kalkulator Valuasi Terintegrasi: Simulasi nilai wajar saham berdasarkan asumsi pertumbuhan personal.',
                  'Data Historis 10 Tahun: Akses data kinerja keuangan emiten terstandarisasi bebas hambatan.'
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
    id: 'promo_light',
    name: 'Penawaran Spesial Keanggotaan Member (Terang)',
    category: 'promo',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Penawaran Spesial',
    description: 'Format penawaran terang berkonversi tinggi dengan penekanan pada manfaat keanggotaan dan komparasi paket.',
    defaultSubject: 'Tingkatkan paket keanggotaan Anda untuk akses analisis saham lengkap',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Akses direktori riset lengkap dan pemodelan valuasi saham dengan Pro Membership.',
      categoryBadge: 'UPGRADE KEANGGOTAAN',
      title: 'Solusi Lengkap Analisis Saham Fundamental untuk Keputusan Investasi',
      excerpt: 'Bergabunglah dengan ratusan investor cerdas yang memanfaatkan riset independen Avenir untuk mengelola portofolio.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Maksimalkan proses analisa fundamental saham Anda dengan alat riset terpadu yang dirancang khusus untuk mempermudah identifikasi emiten berkualitas.
              </p>

              ${generateBenefitListSnippet({
                theme: 'light',
                title: 'Fitur Utama Pro Membership:',
                points: [
                  'Direktori Laporan Emiten Lengkap: Pembahasan komprehensif emiten LQ45 dan mid-cap berfundamental solid.',
                  'Grafik Valuasi Historis: Visualisasi rasio PBV dan P/E Band 10 tahun untuk mengukur posisi harga.',
                  'Pemberitahuan Riset Otomatis: Notifikasi email instan saat analis merilis dokumen riset baru.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Pilih paket langganan yang sesuai dengan kebutuhan Anda dan nikmati akses penuh seketika.
              </p>
      `,
      ctaText: 'Aktivasi Akses Pro Sekarang',
      ctaUrl: 'https://researchavenir.com/subscription'
    })
  },
  {
    id: 'promo_formal',
    name: 'Undangan Kemitraan & Akses Institusi (Formal)',
    category: 'promo',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Akses Institusi',
    description: 'Format penawaran korporat untuk layanan enterprise, langganan multi-kursi, atau API integrasi data riset.',
    defaultSubject: 'Informasi Layanan Enterprise & Terminal Riset Institusional Avenir',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Penawaran solusi intelijen pasar modal dan integrasi data riset institusional.',
      categoryBadge: 'SOLUSI INSTITUSI & ENTERPRISE',
      title: 'Layanan Terminal Riset & Integrasi Data Keuangan Institusional',
      excerpt: 'Solusi riset komprehensif untuk mendukung institusi pengelola dana, sekuritas, dan penasihat keuangan terlisensi.',
      greeting: 'Kepada Yth. Manajemen & Tim Pengelola Dana,',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Avenir Fortuna Corporindo menyediakan paket layanan enterprise yang dirancang khusus untuk memenuhi kebutuhan data riset dan model valuasi bagi pelaku industri pasar modal.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Fasilitas Layanan Korporat:',
                points: [
                  'Multi-User Institutional Seat: Akses terpadu untuk seluruh tim analis dan manajer investasi.',
                  'Data Feeds & API Integration: Kemudahan integrasi database keuangan terstandarisasi ke sistem internal.',
                  'Sesi Konsultasi Analis Khusus: Sesi diskusi berkala dengan tim research intelligence Avenir.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Untuk informasi spesifikasi teknis dan penjadwalan demo sistem institusi, silakan hubungi tim kemitraan kami.
              </p>
      `,
      ctaText: 'Jadwalkan Konsultasi Institusi',
      ctaUrl: 'https://researchavenir.com/subscription'
    })
  },

  // ==========================================
  // 5. KATEGORI: UNDANGAN WEBINAR & DISKUSI (webinar)
  // ==========================================
  {
    id: 'webinar_invitation',
    name: 'VIP Market Briefing & Analyst Session (Dark)',
    category: 'webinar',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Undangan Sesi',
    description: 'Format undangan acara diskusi langsung dengan tim analis seputar proyeksi pasar dan strategi investasi.',
    defaultSubject: '[Undangan webinar] Diskusi eksklusif arah pasar saham bersama analis',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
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
                theme: 'dark',
                title: 'Agenda Pembahasan Utama:',
                points: [
                  'Outlook Makroekonomi & Suku Bunga: Implikasi kebijakan moneter terhadap dinamika pasar saham domestik.',
                  'Pembedahan Valuasi Emiten Pilihan: Studi kasus valuasi dan analisis neraca sektor unggulan.',
                  'Sesi Tanya Jawab Interaktif: Kesempatan berdiskusi langsung seputar evaluasi saham dan portofolio.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Kapasitas peserta dibatasi untuk menjaga efektivitas interaksi diskusi. Silakan daftarkan kehadiran Anda melalui tautan di bawah ini.
              </p>
      `,
      ctaText: 'Daftar Sesi Webinar Sekarang',
      ctaUrl: 'https://researchavenir.com'
    })
  },
  {
    id: 'webinar_light',
    name: 'Undangan Diskusi & Workshop Online (Terang)',
    category: 'webinar',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Workshop Member',
    description: 'Format undangan workshop edukatif yang ramah, jelas dengan jadwal acara, poin modul, dan tombol registrasi cepat.',
    defaultSubject: '[Workshop Online] Belajar membedah laporan keuangan emiten bersama tim analis',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Undangan workshop interaktif: Membaca laporan keuangan dan evaluasi valuasi saham.',
      categoryBadge: 'WORKSHOP EDUKASI ONLINE',
      title: 'Workshop Praktis: Membedah Laporan Keuangan Saham',
      excerpt: 'Sesi pembelajaran langsung langkah demi langkah membaca pos laporan laba rugi, neraca, dan arus kas emiten.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Tingkatkan literasi analisis fundamental Anda melalui sesi workshop daring terstruktur bersama tim analis riset Avenir:
              </p>

              ${generateBenefitListSnippet({
                theme: 'light',
                title: 'Rincian Acara & Jadwal:',
                points: [
                  'Jadwal Acara: Sabtu, 10.00 - 12.00 WIB (Live via Zoom Meeting).',
                  'Materi Praktis: Praktik langsung menghitung rasio profitabilitas dan valuasi wajar saham.',
                  'Rekaman & Lembar Kerja: Seluruh peserta akan menerima modul materi dan spreadsheet simulasi.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Klik tombol di bawah ini untuk mengamankan kursi Anda dalam sesi workshop mendatang.
              </p>
      `,
      ctaText: 'Amankan Kursi Workshop',
      ctaUrl: 'https://researchavenir.com'
    })
  },
  {
    id: 'webinar_formal',
    name: 'Undangan Forum Resmi Diskusi Analis (Formal)',
    category: 'webinar',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Forum Riset',
    description: 'Format surat undangan resmi korporat untuk diskusi panel, symposium riset, atau roundtable investor.',
    defaultSubject: 'Surat Undangan: Forum Diskusi Tahunan Prospek Pasar Modal Indonesia',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Surat undangan resmi menghadiri Forum Diskusi Tahunan Prospek Pasar Modal Indonesia.',
      categoryBadge: 'SURAT UNDANGAN RESMI',
      title: 'Undangan Menghadiri Forum Tahunan Prospek Pasar Modal',
      excerpt: 'Diskusi panel strategis menghadirkan analis pasar modal terkemuka untuk meninjau arah kebijakan makroekonomi dan investasi.',
      greeting: 'Kepada Yth. Rekan Investor & Profesional {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Dengan hormat, kami mengundang Bapak/Ibu untuk hadir sebagai peserta dalam forum diskusi berkala yang diselenggarakan oleh Avenir Research.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Susunan Acara Forum:',
                points: [
                  'Sesi Pleno: Paparan proyeksi pertumbuhan ekonomi nasional dan target IHSG.',
                  'Panel Diskusi Sektoral: Tinjauan mendalam peluang sektor perbankan, energi, dan infrastruktur.',
                  'Sesi Tanya Jawab Eksekutif: Diskusi interaktif langsung bersama panelis analis.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Konfirmasi kehadiran dapat dilakukan melalui tautan pendaftaran terlampir paling lambat H-2 sebelum acara.
              </p>
      `,
      ctaText: 'Konfirmasi Kehadiran Peserta',
      ctaUrl: 'https://researchavenir.com'
    })
  },

  // ==========================================
  // 6. KATEGORI: PENGUMUMAN RESMI & SISTEM (announcement)
  // ==========================================
  {
    id: 'formal_letter',
    name: 'Pemberitahuan Sistem & Fitur Terbaru (Dark)',
    category: 'announcement',
    styleTheme: 'dark',
    styleBadge: 'DARK EDITORIAL',
    styleBadgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    badge: 'Pengumuman',
    description: 'Format surat resmi korporat untuk pembaharuan fitur, pemeliharaan sistem, atau perubahan regulasi platform.',
    defaultSubject: 'Pemberitahuan resmi pembaruan layanan platform Avenir Research',
    htmlContent: buildStandardEmailHtml({
      theme: 'dark',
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
                theme: 'dark',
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
  },
  {
    id: 'announcement_light',
    name: 'Informasi Layanan & Pemeliharaan Platform (Terang)',
    category: 'announcement',
    styleTheme: 'light',
    styleBadge: 'TERANG / LIGHT',
    styleBadgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    badge: 'Update Layanan',
    description: 'Format pengumuman terang yang nyaman dibaca untuk notifikasi jadwal pemeliharaan rutin atau pembaruan syarat & ketentuan.',
    defaultSubject: 'Pemberitahuan: Jadwal pemeliharaan sistem terencana platform Avenir',
    htmlContent: buildStandardEmailHtml({
      theme: 'light',
      preheader: 'Informasi jadwal pemeliharaan rutin sistem platform Avenir Research.',
      categoryBadge: 'PEMELIHARAAN SISTEM',
      title: 'Informasi Pemeliharaan Rutin & Optimalisasi Server',
      excerpt: 'Pemberitahuan mengenai agenda pemeliharaan terjadwal guna meningkatkan keandalan database riset keuangan.',
      greeting: 'Halo {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Kami menginformasikan bahwa tim teknis akan melakukan pemeliharaan server terjadwal guna memperkuat ketahanan infrastruktur platform.
              </p>

              ${generateBenefitListSnippet({
                theme: 'light',
                title: 'Informasi Jadwal & Dampak Layanan:',
                points: [
                  'Waktu Pemeliharaan: Minggu, pukul 01.00 - 04.00 WIB.',
                  'Dampak Operasional: Akses ke fitur download data laporan keuangan mungkin mengalami jeda sesaat.',
                  'Tindakan Member: Tidak ada tindakan khusus yang diperlukan dari sisi akun pengguna.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #334155;">
                Terima kasih atas pengertian dan kerja sama Anda selama proses peningkatan kualitas layanan ini berlangsung.
              </p>
      `,
      ctaText: 'Cek Status Layanan',
      ctaUrl: 'https://researchavenir.com'
    })
  },
  {
    id: 'announcement_formal',
    name: 'Surat Pemberitahuan Resmi Manajemen (Formal)',
    category: 'announcement',
    styleTheme: 'formal',
    styleBadge: 'FORMAL KORPORAT',
    styleBadgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    badge: 'Surat Resmi',
    description: 'Format surat edaran resmi dari direksi / manajemen perusahaan untuk pengumuman tata kelola, legalitas, atau kebijakan baru.',
    defaultSubject: 'Surat Edaran Resmi: Penyesuaian Ketentuan Layanan & Kebijakan Privasi',
    htmlContent: buildStandardEmailHtml({
      theme: 'formal',
      preheader: 'Surat edaran resmi manajemen PT Avenir Fortuna Corporindo mengenai penyesuaian ketentuan layanan.',
      categoryBadge: 'SURAT EDARAN RESMI MANAJEMEN',
      title: 'Surat Edaran Penyesuaian Ketentuan Layanan & Tata Kelola Data',
      excerpt: 'Penyampaian informasi resmi terkait pembaruan ketentuan layanan pengguna dan perlindungan privasi data anggota.',
      greeting: 'Kepada Seluruh Pengguna Layanan Avenir {{name}},',
      bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Melalui surat edaran resmi ini, manajemen PT Avenir Fortuna Corporindo menyampaikan penyesuaian pada dokumen Ketentuan Layanan dan Kebijakan Privasi Platform.
              </p>

              ${generateBenefitListSnippet({
                theme: 'formal',
                title: 'Pokok Pembaruan Ketentuan:',
                points: [
                  'Penguatan Perlindungan Data: Penyempurnaan protokol enkripsi data pribadi dan kepatuhan regulasi PDP.',
                  'Ketentuan Penggunaan Materi Riset: Penegasan hak cipta atas publikasi analisis dan data independen Avenir.',
                  'Masa Berlaku: Ketentuan baru ini efektif berlaku mulai 30 hari kalender sejak tanggal pemberitahuan ini.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; color: #1e293b;">
                Dokumen lengkap ketentuan layanan dapat diakses melalui portal resmi atau melalui tautan terlampir di bawah.
              </p>
      `,
      ctaText: 'Pelajari Dokumen Ketentuan Resmi',
      ctaUrl: 'https://researchavenir.com/privacy-policy'
    })
  }
];
