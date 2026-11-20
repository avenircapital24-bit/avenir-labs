import { EMAIL_FONT_FAMILY, getThemeConfig, getStandardEmailHeader, getStandardEmailFooter } from './constants';

export const BLOCK_TYPES = [
  {
    type: 'title',
    label: 'Title',
    description: 'Judul utama atau sub-judul email.',
    icon: 'Heading'
  },
  {
    type: 'text',
    label: 'Text',
    description: 'Paragraf teks biasa dengan format tebal, miring, link, atau {{name}}.',
    icon: 'AlignLeft'
  },
  {
    type: 'image',
    label: 'Image',
    description: 'Gambar visual, infografis, chart saham, atau banner.',
    icon: 'Image'
  },
  {
    type: 'video',
    label: 'Video',
    description: 'Thumbnail video YouTube / webinar dengan tombol play interaktif.',
    icon: 'PlayCircle'
  },
  {
    type: 'button',
    label: 'Button',
    description: 'Tombol Call-to-Action utama menuju website atau platform riset.',
    icon: 'MousePointerClick'
  },
  {
    type: 'dynamic',
    label: 'Dynamic content',
    description: 'Kotak sorotan data dinamis, key insights, atau ringkasan valuasi.',
    icon: 'Code2'
  },
  {
    type: 'product',
    label: 'Product / Emiten',
    description: 'Kartu ringkasan saham emiten (Kode, Target Harga, Valuasi).',
    icon: 'TrendingUp'
  },
  {
    type: 'social',
    label: 'Social',
    description: 'Ikon tautan media sosial (Website, LinkedIn, Twitter/X, Telegram).',
    icon: 'Share2'
  },
  {
    type: 'navigation',
    label: 'Navigation',
    description: 'Menu tautan navigasi header (Katalog, Riset, Edukasi, Pricing).',
    icon: 'Compass'
  },
  {
    type: 'divider',
    label: 'Divider',
    description: 'Garis pemisah horizontal antar section.',
    icon: 'Minus'
  },
  {
    type: 'spacer',
    label: 'Spacer',
    description: 'Ruang kosong vertikal untuk memberi jeda antar bagian.',
    icon: 'Maximize2'
  },
  {
    type: 'html',
    label: 'HTML',
    description: 'Sisipkan kode kustom HTML atau snippet tabel manual.',
    icon: 'Code'
  }
];

export function createDefaultBlock(type) {
  const id = 'blk_' + Math.random().toString(36).substring(2, 9);
  
  switch (type) {
    case 'title':
    case 'header':
      return {
        id,
        type: 'title',
        props: {
          text: 'Judul Publikasi Riset',
          align: 'left',
          size: '22px',
          color: '#ffffff',
          badge: ''
        }
      };

    case 'text':
      return {
        id,
        type: 'text',
        props: {
          content: 'Halo {{name}},\n\nBerikut adalah informasi penting mengenai pembaruan riset pasar modal terkini dari tim analis Avenir.\n\nSalam,\nTim Avenir Research'
        }
      };

    case 'button':
      return {
        id,
        type: 'button',
        props: {
          label: 'Baca Riset di Platform',
          url: 'https://researchavenir.com',
          align: 'center',
          backgroundColor: '#10b981',
          textColor: '#06120d',
          borderRadius: '4px',
          fullWidth: true
        }
      };

    case 'image':
      return {
        id,
        type: 'image',
        props: {
          url: '',
          storagePath: '',
          mime: '',
          alt: '',
          caption: '',
          linkUrl: ''
        }
      };

    case 'video':
      return {
        id,
        type: 'video',
        props: {
          videoUrl: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
          thumbnailUrl: 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?auto=format&fit=crop&w=800&q=80',
          title: 'Sesi Diskusi Prospek Pasar Saham 2026'
        }
      };

    case 'dynamic':
    case 'callout':
      return {
        id,
        type: 'dynamic',
        props: {
          title: 'Catatan Analis:',
          content: 'PBV 1.4x dengan estimasi target harga konsensus Rp 11.500 (+18% potensi pertumbuhan).',
          variant: 'emerald'
        }
      };

    case 'logo':
      return {
        id,
        type: 'logo',
        props: {
          text: 'AVENIR RESEARCH',
          subtext: 'Financial Intelligence',
          url: 'https://researchavenir.com',
          align: 'left'
        }
      };

    case 'social':
      return {
        id,
        type: 'social',
        props: {
          website: 'https://researchavenir.com',
          linkedin: 'https://linkedin.com/company/avenir-research',
          twitter: 'https://twitter.com/avenirresearch',
          telegram: 'https://t.me/avenirresearch'
        }
      };

    case 'product':
      return {
        id,
        type: 'product',
        props: {
          ticker: 'BBCA',
          companyName: 'PT Bank Central Asia Tbk',
          targetPrice: 'Rp 11.500',
          recommendation: 'BUY',
          description: 'Solid balance sheet dengan ROE di atas 20% dan pertumbuhan kredit korporasi stabil.'
        }
      };

    case 'navigation':
      return {
        id,
        type: 'navigation',
        props: {
          links: [
            { label: 'Riset', url: 'https://researchavenir.com/katalog' },
            { label: 'Berita', url: 'https://researchavenir.com/news' },
            { label: 'Edukasi', url: 'https://researchavenir.com/artikel' },
            { label: 'Langganan', url: 'https://researchavenir.com/pricing' }
          ]
        }
      };

    case 'divider':
      return {
        id,
        type: 'divider',
        props: {
          color: '#1f2e26',
          style: 'solid'
        }
      };

    case 'spacer':
      return {
        id,
        type: 'spacer',
        props: {
          height: '20px'
        }
      };

    case 'html':
      return {
        id,
        type: 'html',
        props: {
          code: '<div style="padding: 12px; border: 1px dashed #10b981; border-radius: 6px; text-align: center; color: #10b981; font-size: 13px;">Custom HTML Snippet</div>'
        }
      };

    default:
      return {
        id,
        type: 'text',
        props: {
          content: 'Tulis pesan Anda di sini...'
        }
      };
  }
}

/**
 * Mendapatkan susunan visual blocks untuk setiap template preset (18 variasi)
 */
export function getBlocksForPresetTemplate(templateId = 'research_report') {
  switch (templateId) {
    // -------------------------------------------------------------
    // RISET EMITEN (research)
    // -------------------------------------------------------------
    case 'research_report':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Analisis Valuasi & Potensi Kinerja Saham Unggulan',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'RISET EMITEN & VALUASI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nTim analis Avenir Research telah merilis dokumen riset terbaru yang membahas prospek fundamental dan valuasi terkini dari sektor unggulan pasar modal Indonesia.'
          }
        },
        {
          ...createDefaultBlock('product'),
          props: {
            ticker: 'BBCA',
            companyName: 'PT Bank Central Asia Tbk',
            targetPrice: 'Rp 11.500',
            recommendation: 'BUY',
            description: 'Kinerja laba bersih solid, valuasi DCF wajar dengan asumsi pertumbuhan kredit korporasi sehat.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Catatan Analis:',
            content: 'Fokus utama terletak pada ketahanan margin laba di tengah dinamika makroekonomi dan suku bunga acuan.',
            variant: 'emerald'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Buka Riset Lengkap di Platform',
            url: 'https://researchavenir.com/katalog',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'research_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Tinjauan Fundamental & Estimasi Nilai Wajar Saham',
            align: 'left',
            size: '24px',
            color: '#0f172a',
            badge: 'LAPORAN RISET SAHAM'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nBerikut rangkuman riset fundamental emiten pilihan yang telah diperbarui oleh tim analis Avenir Research untuk memandu pertimbangan investasi Anda.'
          }
        },
        {
          ...createDefaultBlock('product'),
          props: {
            ticker: 'BMRI',
            companyName: 'PT Bank Mandiri (Persero) Tbk',
            targetPrice: 'Rp 7.400',
            recommendation: 'BUY ON WEAKNESS',
            description: 'Pertumbuhan kredit korporasi dua digit dengan kualitas aset terjaga kuat.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Sorotan Valuasi:',
            content: 'P/E Band berada pada rentang -1 standar deviasi historis 5 tahun, memberikan margin of safety menarik.',
            variant: 'sky'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Pelajari Laporan Riset Saham',
            url: 'https://researchavenir.com/katalog',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'research_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Tinjauan Komparasi Sektoral & Analisis Sensitivitas Valuasi',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'EXECUTIVE RESEARCH NOTE'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Kepada Yth. {{name}},\n\nBersama ini kami sampaikan ringkasan eksekutif publikasi riset pasar modal berkala dari divisi Research Intelligence Avenir Fortuna Corporindo mengenai implikasi makro terhadap valuasi emiten berkapitalisasi besar.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Metodologi Institusional:',
            content: 'Model valuasi memperhitungkan perubahan asumsi WACC dan estimasi pertumbuhan arus kas bebas jangka panjang.',
            variant: 'dark'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Akses Dokumen Riset Eksekutif',
            url: 'https://researchavenir.com/desk-brief',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    // -------------------------------------------------------------
    // BERITA PASAR (news)
    // -------------------------------------------------------------
    case 'news_update':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Update Terkini Sentimen Pasar & Keterbukaan Informasi',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'BERITA & AKSI KORPORASI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nBerikut rangkuman berita dan keterbukaan informasi emiten yang patut dicermati pada sesi perdagangan hari ini.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Kilas Aksi Korporasi:',
            content: 'Emiten perbankan dan energi mengumumkan agenda RUPS dan jadwal pembagian dividen interim.',
            variant: 'sky'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Baca Berita Lengkap',
            url: 'https://researchavenir.com/news',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'news_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Rangkuman Sentimen Global & Agenda Perdagangan Hari Ini',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'MORNING MARKET BRIEF'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Selamat Pagi {{name}},\n\nSebelum memulai aktivitas perdagangan hari ini, simak rangkuman sentimen bursa global, pergerakan harga komoditas utama, serta agenda aksi korporasi emiten domestik.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Katalis Perdagangan:',
            content: 'Penguatan harga komoditas energi dan stabilitas nilai tukar Rupiah berpotensi menopang sentimen IHSG.',
            variant: 'emerald'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Lihat Update Berita Real-Time',
            url: 'https://researchavenir.com/news',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'news_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Pemberitahuan Keterbukaan Informasi Emiten & Dinamika Regulasi',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'WARTA RESMI PASAR MODAL'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Yth. Rekan Investor {{name}},\n\nDivisi Pemberitaan Avenir menyampaikan rekapitulasi keterbukaan informasi resmi emiten dan pengumuman bursa sebagai referensi tata kelola portofolio Anda.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Buka Arsip Berita Resmi',
            url: 'https://researchavenir.com/news',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    // -------------------------------------------------------------
    // ARTIKEL EDUKASI (article)
    // -------------------------------------------------------------
    case 'education_article':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Panduan Analisis Laporan Keuangan untuk Keputusan Investasi',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'EDUKASI & STRATEGI INVESTASI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nDalam berinvestasi saham berbasis fundamental, kemampuan membaca laporan arus kas sering kali memberikan sinyal lebih objektif dibandingkan sekadar melihat laba bersih akrual.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Prinsip Kunci:',
            content: 'Pertumbuhan laba yang sehat selalu diiringi konversi piutang yang lancar dan kas operasional positif.',
            variant: 'emerald'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Pelajari Artikel Lengkap',
            url: 'https://researchavenir.com/artikel',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'article_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Membangun Alokasi Aset Defensif di Tengah Volatilitas Pasar',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'STRATEGI & MANAJEMEN RISIKO'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nMenghadapi dinamika siklus ekonomi, strategi alokasi aset yang terdisiplin menjadi kunci utama dalam melindungi nilai modal dan menjaga imbal hasil jangka panjang.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Tips Strategis:',
            content: 'Kombinasikan emiten dengan dividend yield konsisten dan posisi neraca kas bersih (net cash).',
            variant: 'sky'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Baca Panduan Portofolio',
            url: 'https://researchavenir.com/artikel',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'article_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Evaluasi Tata Kelola Perusahaan (GCG) & Integritas Kualitas Laba',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'KAJIAN TATA KELOLA & ANALISIS'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Kepada Rekan Member {{name}},\n\nKami mempersembahkan modul kajian mendalam mengenai kerangka evaluasi tata kelola perusahaan publik dan kehati-hatian dalam menganalisis laba akrual.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Buka Modul Kajian Lengkap',
            url: 'https://researchavenir.com/artikel',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    // -------------------------------------------------------------
    // PENAWARAN (promo)
    // -------------------------------------------------------------
    case 'special_offer':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Tingkatkan Akurasi Keputusan Investasi Anda',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'PENAWARAN KEANGGOTAAN PRO'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nDapatkan akses tanpa batas ke seluruh direktori analisis independen dan alat bantu evaluasi fundamental pasar modal melalui program Keanggotaan Pro Avenir Research.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Keuntungan Akses Pro:',
            content: 'Laporan riset emiten mendalam, kalkulator valuasi terintegrasi, dan direktori data historis 10 tahun.',
            variant: 'amber'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Lihat Paket Keanggotaan Pro',
            url: 'https://researchavenir.com/subscription',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'promo_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Solusi Lengkap Analisis Saham Fundamental untuk Keputusan Investasi',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'UPGRADE KEANGGOTAAN'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nMaksimalkan proses analisa fundamental saham Anda dengan alat riset terpadu yang dirancang khusus untuk mempermudah identifikasi emiten berkualitas.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Aktivasi Akses Pro Sekarang',
            url: 'https://researchavenir.com/subscription',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'promo_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Layanan Terminal Riset & Integrasi Data Keuangan Institusional',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'SOLUSI INSTITUSI & ENTERPRISE'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Kepada Yth. Manajemen & Tim Pengelola Dana,\n\nAvenir Fortuna Corporindo menyediakan paket layanan enterprise yang dirancang khusus untuk memenuhi kebutuhan data riset dan model valuasi bagi pelaku industri pasar modal.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Jadwalkan Konsultasi Institusi',
            url: 'https://researchavenir.com/subscription',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    // -------------------------------------------------------------
    // WEBINAR (webinar)
    // -------------------------------------------------------------
    case 'webinar_invitation':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Sesi Diskusi Eksklusif: Analisis Arah Pasar Modal',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'UNDANGAN EKSKLUSIF'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nKami mengundang Anda untuk menghadiri sesi diskusi daring interaktif bersama tim riset Avenir guna membahas perkembangan pasar terkini secara objektif.'
          }
        },
        {
          ...createDefaultBlock('video'),
          props: {
            title: 'Sesi Diskusi Prospek Saham 2026',
            videoUrl: 'https://researchavenir.com',
            thumbnailUrl: 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?auto=format&fit=crop&w=800&q=80'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Daftar Sesi Webinar Sekarang',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'webinar_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Workshop Praktis: Membedah Laporan Keuangan Saham',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'WORKSHOP EDUKASI ONLINE'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nTingkatkan literasi analisis fundamental Anda melalui sesi workshop daring terstruktur bersama tim analis riset Avenir.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Jadwal Acara:',
            content: 'Sabtu, 10.00 - 12.00 WIB (Live via Zoom). Termasuk lembar kerja spreadsheet dan rekaman sesi.',
            variant: 'sky'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Amankan Kursi Workshop',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'webinar_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Undangan Menghadiri Forum Tahunan Prospek Pasar Modal',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'SURAT UNDANGAN RESMI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Kepada Yth. Rekan Investor & Profesional {{name}},\n\nDengan hormat, kami mengundang Bapak/Ibu untuk hadir sebagai peserta dalam forum diskusi berkala yang diselenggarakan oleh Avenir Research.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Konfirmasi Kehadiran Peserta',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    // -------------------------------------------------------------
    // PENGUMUMAN (announcement)
    // -------------------------------------------------------------
    case 'formal_letter':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Pemberitahuan Pembaruan Sistem & Fitur Layanan',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'PENGUMUMAN RESMI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nDalam rangka meningkatkan kecepatan pemrosesan data dan stabilitas akses direktori riset, kami menyampaikan informasi pembaruan sistem pada platform Avenir Research.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Kunjungi Platform Avenir',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#10b981',
            textColor: '#06120d',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'announcement_light':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Informasi Pemeliharaan Rutin & Optimalisasi Server',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'PEMELIHARAAN SISTEM'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nKami menginformasikan bahwa tim teknis akan melakukan pemeliharaan server terjadwal guna memperkuat ketahanan infrastruktur platform.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Cek Status Layanan',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#059669',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'announcement_formal':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Surat Edaran Penyesuaian Ketentuan Layanan & Tata Kelola Data',
            align: 'left',
            size: '22px',
            color: '#0f172a',
            badge: 'SURAT EDARAN RESMI MANAJEMEN'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Kepada Seluruh Pengguna Layanan Avenir {{name}},\n\nMelalui surat edaran resmi ini, manajemen PT Avenir Fortuna Corporindo menyampaikan penyesuaian pada dokumen Ketentuan Layanan dan Kebijakan Privasi Platform.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Pelajari Dokumen Ketentuan Resmi',
            url: 'https://researchavenir.com/privacy-policy',
            align: 'center',
            backgroundColor: '#0f172a',
            textColor: '#ffffff',
            borderRadius: '4px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    default:
      return getBlocksForPresetTemplate('research_report');
  }
}

export function getDefaultBlocksForCategory(categoryId = 'research') {
  if (categoryId === 'research') return getBlocksForPresetTemplate('research_report');
  if (categoryId === 'news') return getBlocksForPresetTemplate('news_update');
  if (categoryId === 'article') return getBlocksForPresetTemplate('education_article');
  if (categoryId === 'promo') return getBlocksForPresetTemplate('special_offer');
  if (categoryId === 'webinar') return getBlocksForPresetTemplate('webinar_invitation');
  if (categoryId === 'announcement') return getBlocksForPresetTemplate('formal_letter');
  return getBlocksForPresetTemplate('research_report');
}

/**
 * Blok awal sederhana (plain text) untuk email blast.
 * Teks mendominasi, minim gambar, link relevan, dan disertai disclaimer
 * agar aman dari filter spam.
 */
export function getPlainBlocks() {
  return [
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Halo Investor,'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Sejumlah saham yang pernah dibahas Avenir Research telah menunjukkan perkembangan positif setelah analisis dipublikasikan.'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Hal tersebut bukan semata karena menebak pergerakan harga, tetapi melalui pembahasan fundamental, katalis, prospek bisnis, perubahan kepemilikan, serta perkembangan sektor yang relevan.'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Avenir Research menyediakan berbagai kebutuhan riset dalam satu platform, mulai dari Market Intelligence, Avenir Terminal, Ownership Intelligence, hingga Desk Brief.'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Dengan berlangganan Rp70.000, Anda dapat mengakses analisis saham dan pembahasan sektor untuk mendukung proses analisis investasi secara lebih terarah.'
      }
    },
    {
      ...createDefaultBlock('html'),
      props: {
        code: '<p style="margin: 0 0 8px;"><a href="https://researchavenir.com/" style="color: #058743; text-decoration: underline;">Lihat riset Avenir Research</a></p><p style="margin: 0 0 24px;"><a href="https://researchavenir.com/langganan" style="color: #058743; text-decoration: underline;">Informasi berlangganan</a></p>'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Gunakan riset dan data sebagai bagian dari proses analisis sebelum mengambil keputusan investasi.'
      }
    },
    {
      ...createDefaultBlock('html'),
      props: {
        code: '<p style="margin: 0 0 24px; padding-top: 18px; border-top: 1px solid #E5E7EB; font-size: 11px; line-height: 1.7; color: #6B7280;">Disclaimer: Informasi dalam email ini ditujukan sebagai materi informasi dan riset, bukan rekomendasi atau ajakan untuk membeli maupun menjual instrumen keuangan. Setiap keputusan investasi tetap menjadi tanggung jawab masing-masing investor.</p>'
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: 'Salam,\nTim Avenir Research'
      }
    }
  ];
}

/**
 * Compile visual blocks array into HTML email template with Fixed Header & Footer
 * Supports theme ('dark' | 'light' | 'formal')
 */
export function blocksToEmailHtml(blocks = [], options = {}) {
  const themeKey = options.theme || 'dark';
  const theme = getThemeConfig(themeKey);
  const preheader = options.preheader || 'Informasi terbaru dari Avenir Research.';
  const subject = options.subject || 'Siaran Avenir Research';
  const compiledBodyHtml = blocks.map(block => compileSingleBlock(block, themeKey)).join('\n');

  // Dynamic Editable Header & Footer
  const headerCfg = options.header || {};
  const footerCfg = options.footer || {};

  const showHeader = headerCfg.showHeader !== false;
  const brandName = headerCfg.brandName || 'AVENIR';
  const brandSuffix = headerCfg.brandSuffix || 'RESEARCH';
  const logoType = headerCfg.logoType || 'text';
  const logoImageUrl = headerCfg.logoImageUrl || '';
  const rightLinkText = headerCfg.rightLinkText !== undefined ? headerCfg.rightLinkText : 'researchavenir.com &rarr;';
  const rightLinkUrl = headerCfg.rightLinkUrl || 'https://researchavenir.com';

  const logoContent = (logoType === 'image' && logoImageUrl)
    ? `<img src="${logoImageUrl}" alt="${brandName}" style="max-height: 28px; height: 28px; width: auto; display: block; border: 0;" />`
    : `<span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 16px; font-weight: 800; letter-spacing: 0.5px; color: ${theme.titleColor};">${brandName} <span style="color: ${theme.accentColor};">${brandSuffix}</span></span>`;

  const fixedHeaderHtml = showHeader ? `
    <div style="margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 1px solid ${theme.border};">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%;">
        <tr>
          <td align="left">
            ${logoContent}
          </td>
          <td align="right">
            ${rightLinkText ? `<a href="${rightLinkUrl}" target="_blank" style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 600; color: ${theme.mutedColor}; text-decoration: none;">${rightLinkText}</a>` : ''}
          </td>
        </tr>
      </table>
    </div>
  ` : '';

  const showFooter = footerCfg.showFooter !== false;
  const companyName = footerCfg.companyName !== undefined ? footerCfg.companyName : 'PT Avenir Fortuna Corporindo';
  const address = footerCfg.address !== undefined ? footerCfg.address : 'Jakarta, Indonesia';
  const unsubscribeText = footerCfg.unsubscribeText !== undefined ? footerCfg.unsubscribeText : 'Email ini dikirim ke {{email}} &bull; Kelola Preferensi / Unsubscribe';
  const unsubscribeUrl = footerCfg.unsubscribeUrl || 'https://researchavenir.com/profile';

  let formattedUnsubscribe = unsubscribeText;
  if (formattedUnsubscribe.includes('Kelola Preferensi / Unsubscribe')) {
    formattedUnsubscribe = formattedUnsubscribe.replace(
      'Kelola Preferensi / Unsubscribe',
      `<a href="${unsubscribeUrl}" target="_blank" style="color: ${theme.accentColor}; text-decoration: underline;">Kelola Preferensi / Unsubscribe</a>`
    );
  } else if (formattedUnsubscribe.includes('Unsubscribe')) {
    formattedUnsubscribe = formattedUnsubscribe.replace(
      'Unsubscribe',
      `<a href="${unsubscribeUrl}" target="_blank" style="color: ${theme.accentColor}; text-decoration: underline;">Unsubscribe</a>`
    );
  }

  const fixedFooterHtml = showFooter ? `
    <div style="margin-top: 32px; padding-top: 20px; border-top: 1px solid ${theme.border}; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; color: ${theme.subtleColor}; text-align: center;">
      ${companyName ? `<p style="margin: 0 0 4px 0; color: ${theme.mutedColor};"><strong>${companyName}</strong></p>` : ''}
      ${address ? `<p style="margin: 0 0 10px 0; color: ${theme.mutedColor};">${address}</p>` : ''}
      ${formattedUnsubscribe ? `<p style="margin: 0 0 6px 0;">${formattedUnsubscribe}</p>` : ''}
      <p style="margin: 0;">&copy; ${new Date().getFullYear()} Avenir Research. All rights reserved.</p>
    </div>
  ` : '';

  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="x-apple-disable-message-reformatting">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>${subject} - Avenir Research</title>
</head>
<body style="margin: 0; padding: 0; background-color: ${theme.bodyBg}; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; font-family: ${EMAIL_FONT_FAMILY}; color: ${theme.textColor};">
  <!-- Preheader -->
  <div style="display: none; font-size: 1px; color: ${theme.bodyBg}; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">
    ${preheader}
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 0; padding: 0; background-color: ${theme.bodyBg}; font-family: ${EMAIL_FONT_FAMILY};">
    <tr>
      <td align="center" style="padding: 32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: ${theme.cardBg}; border: 1px solid ${theme.border}; border-collapse: collapse; border-radius: 8px; overflow: hidden;">
          <tr>
            <td style="padding: 32px;">
              ${fixedHeaderHtml}
              ${compiledBodyHtml}
              ${fixedFooterHtml}
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>`;
}

/**
 * Konversi publikasi (Riset, Berita, Artikel) menjadi Visual Blocks terstruktur
 */
export function getBlocksForPublication(item) {
  const categoryName = item.category || item.typeBadge || 'RISET';
  const title = item.title || 'Publikasi Terbaru Avenir Research';
  const excerpt = item.excerpt || 'Laporan riset dan tinjauan komprehensif dari tim analis independen Avenir Research.';
  const url = item.url || 'https://researchavenir.com';
  const dateStr = item.date || 'Terbit Terbaru';
  const badge = item.typeBadge ? `PUBLIKASI ${item.typeBadge.toUpperCase()}` : 'PUBLIKASI RESMI';

  return [
    {
      ...createDefaultBlock('title'),
      props: {
        text: title,
        align: 'left',
        size: '24px',
        color: '#ffffff',
        badge: badge
      }
    },
    {
      ...createDefaultBlock('text'),
      props: {
        content: `Halo {{name}},\n\nKami menginformasikan bahwa materi publikasi analitis terbaru telah resmi dirilis di platform Avenir Research pada ${dateStr}.\n\n${excerpt}`
      }
    },
    {
      ...createDefaultBlock('dynamic'),
      props: {
        title: 'Ringkasan & Poin Kunci:',
        content: excerpt,
        variant: 'emerald'
      }
    },
    {
      ...createDefaultBlock('button'),
      props: {
        label: `Buka ${categoryName} di Platform`,
        url: url,
        align: 'center',
        backgroundColor: '#10b981',
        textColor: '#06120d',
        borderRadius: '4px',
        fullWidth: true
      }
    },
    createDefaultBlock('social')
  ];
}

function compileSingleBlock(block, themeKey = 'dark') {
  const theme = getThemeConfig(themeKey);
  const { type, props = {} } = block;

  switch (type) {
    case 'title':
    case 'header': {
      const align = props.align || 'left';
      const size = props.size || '22px';
      const isLightOrFormal = themeKey === 'light' || themeKey === 'formal';
      const color = isLightOrFormal && (!props.color || props.color === '#ffffff')
        ? theme.titleColor
        : (props.color || theme.titleColor);
      const badge = props.badge ? `<p style="margin: 0 0 6px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 700; color: ${theme.accentColor}; letter-spacing: 1px; text-transform: uppercase;">${props.badge}</p>` : '';
      return `
        <div style="margin: 16px 0; text-align: ${align};">
          ${badge}
          <h2 style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: ${size}; font-weight: 700; color: ${color}; line-height: 1.3;">
            ${props.text || 'Judul Publikasi Riset'}
          </h2>
        </div>`;
    }

    case 'text': {
      const formatted = (props.content || '')
        .replace(/\n\n/g, `</p><p style="margin: 0 0 14px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.65; color: ${theme.textColor};">`)
        .replace(/\n/g, '<br/>');
      return `
        <div style="margin: 14px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.65; color: ${theme.textColor};">
          <p style="margin: 0 0 14px 0;">${formatted}</p>
        </div>`;
    }

    case 'button': {
      const align = props.align || 'center';
      const label = props.label || 'Baca Riset di Platform';
      const url = props.url || 'https://researchavenir.com';
      const bg = props.backgroundColor || theme.buttonBg;
      const textCol = props.textColor || theme.buttonText;
      const radius = props.borderRadius || '4px';
      const isFull = props.fullWidth ? 'width: 100%;' : '';

      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 20px 0; border-collapse: collapse;">
          <tr>
            <td align="${align}">
              <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="${isFull} border-collapse: collapse;">
                <tr>
                  <td align="center" bgcolor="${bg}" style="background-color: ${bg}; border-radius: ${radius};">
                    <a href="${url}" target="_blank" style="display: inline-block; ${isFull ? 'display: block; width: 100%; box-sizing: border-box;' : ''} padding: 12px 24px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.2; font-weight: 600; color: ${textCol}; text-decoration: none; border-radius: ${radius}; text-align: center;">
                      ${label}
                    </a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
        </table>`;
    }

    case 'image': {
      const url = props.url || '';
      if (!url) return '';
      const alt = props.alt || 'Gambar';
      const caption = props.caption ? `<p style="margin: 6px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: ${theme.subtleColor}; text-align: center;">${props.caption}</p>` : '';
      const imgTag = `<img src="${url}" alt="${alt}" border="0" style="width: 100%; max-width: 100%; height: auto; border-radius: 6px; display: block; border: 1px solid ${theme.border};" />`;
      const linked = props.linkUrl ? `<a href="${props.linkUrl}" target="_blank" style="text-decoration: none; display: block;">${imgTag}</a>` : imgTag;

      return `
        <div style="margin: 18px 0; text-align: center;">
          ${linked}
          ${caption}
        </div>`;
    }

    case 'video': {
      const thumb = props.thumbnailUrl || 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?auto=format&fit=crop&w=800&q=80';
      const vUrl = props.videoUrl || 'https://researchavenir.com';
      const vTitle = props.title || 'Video Riset';

      return `
        <div style="margin: 20px 0; position: relative; text-align: center;">
          <a href="${vUrl}" target="_blank" style="display: block; text-decoration: none; position: relative;">
            <img src="${thumb}" alt="${vTitle}" border="0" style="width: 100%; max-width: 100%; height: auto; border-radius: 6px; display: block; border: 1px solid ${theme.border};" />
            <div style="margin-top: 8px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 600; color: ${theme.accentColor};">
              &#9658; Putar: ${vTitle}
            </div>
          </a>
        </div>`;
    }

    case 'dynamic':
    case 'callout': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; background-color: ${theme.cardInnerBg}; border-left: 4px solid ${theme.accentColor}; border: 1px solid ${theme.cardInnerBorder}; border-left-width: 4px; border-left-color: ${theme.accentColor}; border-collapse: collapse; border-radius: 4px;">
          <tr>
            <td style="padding: 14px 18px;">
              ${props.title ? `<p style="margin: 0 0 4px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 700; color: ${theme.titleColor};">${props.title}</p>` : ''}
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; line-height: 1.6; color: ${theme.textColor};">${props.content || ''}</p>
            </td>
          </tr>
        </table>`;
    }

    case 'logo': {
      return `
        <div style="margin: 0 0 20px 0; padding-bottom: 14px; border-bottom: 1px solid ${theme.border};">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%;">
            <tr>
              <td align="left">
                <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 16px; font-weight: 800; letter-spacing: 0.5px; color: ${theme.titleColor};">
                  AVENIR <span style="color: ${theme.accentColor};">RESEARCH</span>
                </span>
              </td>
              <td align="right">
                <a href="${props.url || 'https://researchavenir.com'}" target="_blank" style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 600; color: ${theme.mutedColor}; text-decoration: none;">
                  researchavenir.com &rarr;
                </a>
              </td>
            </tr>
          </table>
        </div>`;
    }

    case 'social': {
      return `
        <div style="margin: 20px 0; text-align: center; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; color: ${theme.subtleColor};">
          <a href="${props.website || 'https://researchavenir.com'}" style="color: ${theme.accentColor}; text-decoration: none; margin: 0 8px;">Website</a> &bull;
          <a href="${props.linkedin || 'https://linkedin.com'}" style="color: ${theme.mutedColor}; text-decoration: none; margin: 0 8px;">LinkedIn</a> &bull;
          <a href="${props.twitter || 'https://twitter.com'}" style="color: ${theme.mutedColor}; text-decoration: none; margin: 0 8px;">Twitter/X</a> &bull;
          <a href="${props.telegram || 'https://telegram.org'}" style="color: ${theme.mutedColor}; text-decoration: none; margin: 0 8px;">Telegram</a>
        </div>`;
    }

    case 'product': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; background-color: ${theme.cardInnerBg}; border: 1px solid ${theme.cardInnerBorder}; border-radius: 6px; border-collapse: collapse;">
          <tr>
            <td style="padding: 16px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td>
                    <span style="display: inline-block; padding: 2px 8px; background-color: ${theme.cardBg}; color: ${theme.accentColor}; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 700; border-radius: 4px; border: 1px solid ${theme.border}; font-mono;">
                      ${props.ticker || 'EMITEN'}
                    </span>
                    <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 600; color: ${theme.titleColor}; margin-left: 6px;">
                      ${props.companyName || ''}
                    </span>
                  </td>
                  <td align="right">
                    <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 800; color: ${theme.accentColor};">
                      TP: ${props.targetPrice || 'Rp 0'}
                    </span>
                  </td>
                </tr>
              </table>
              <p style="margin: 8px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; line-height: 1.5; color: ${theme.textColor};">
                ${props.description || ''}
              </p>
            </td>
          </tr>
        </table>`;
    }

    case 'navigation': {
      const linksHtml = (props.links || []).map(l => `
        <a href="${l.url}" target="_blank" style="color: ${theme.mutedColor}; text-decoration: none; font-weight: 600; margin: 0 10px; font-size: 12px;">
          ${l.label}
        </a>
      `).join('');

      return `
        <div style="margin: 12px 0 18px 0; text-align: center; font-family: ${EMAIL_FONT_FAMILY}; border-bottom: 1px solid ${theme.border}; padding-bottom: 10px;">
          ${linksHtml}
        </div>`;
    }

    case 'divider': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; border-collapse: collapse;">
          <tr>
            <td style="border-top: 1px solid ${props.color || theme.border}; font-size: 1px; line-height: 1px;">&nbsp;</td>
          </tr>
        </table>`;
    }

    case 'spacer': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; height: ${props.height || '20px'}; line-height: ${props.height || '20px'}; font-size: 1px;">
          <tr><td height="${props.height || '20px'}">&nbsp;</td></tr>
        </table>`;
    }

    case 'html': {
      return `<div style="margin: 14px 0;">${props.code || ''}</div>`;
    }

    default:
      return '';
  }
}
