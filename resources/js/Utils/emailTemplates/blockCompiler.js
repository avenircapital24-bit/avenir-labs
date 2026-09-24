import { EMAIL_FONT_FAMILY } from './constants';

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
          text: 'Some title here',
          align: 'left', // 'left' | 'center' | 'right'
          size: '24px',
          color: '#ffffff',
          badge: ''
        }
      };

    case 'text':
      return {
        id,
        type: 'text',
        props: {
          content: 'Dear Customer,\n\nBerikut adalah informasi penting mengenai pembaruan riset pasar modal terkini dari tim analis Avenir.\n\nBest regards,\nYour Company'
        }
      };

    case 'button':
      return {
        id,
        type: 'button',
        props: {
          label: 'Call to action',
          url: 'https://researchavenir.com',
          align: 'center', // 'center' | 'left' | 'right'
          backgroundColor: '#0284c7', // Sky-blue as in Brevo screenshot or Emerald #10b981
          textColor: '#ffffff',
          borderRadius: '4px',
          fullWidth: true
        }
      };

    case 'image':
      return {
        id,
        type: 'image',
        props: {
          url: 'https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=800&q=80',
          alt: 'Image description',
          caption: '',
          linkUrl: 'https://researchavenir.com'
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
          title: 'Catatan Riset & Valuasi:',
          content: 'PBV 1.4x dengan estimasi target harga konsensus Rp 11.500 (+18% upside).',
          variant: 'emerald' // 'emerald' | 'sky' | 'amber' | 'dark'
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
          height: '24px'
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

export function getBlocksForPresetTemplate(templateId = 'research_report') {
  switch (templateId) {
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
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'market_newsletter':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Tinjauan Sentimen Pasar Saham & Arah Arus Modal',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'WEEKLY MARKET OUTLOOK'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nMemasuki pekan perdagangan baru, berikut kami rangkum evaluasi pergerakan indeks acuan, dinamika transaksi investor institusi, serta rilis data makroekonomi domestik.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Indikator Utama Pasar:',
            content: 'Net foreign buy tercatat menguat pada sektor perbankan dan infrastruktur telekomunikasi.',
            variant: 'sky'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Baca Rangkuman Pasar Lengkap',
            url: 'https://researchavenir.com/katalog',
            align: 'center',
            backgroundColor: '#0284c7',
            textColor: '#ffffff',
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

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
          ...createDefaultBlock('button'),
          props: {
            label: 'Baca Berita Lengkap',
            url: 'https://researchavenir.com/news',
            align: 'center',
            backgroundColor: '#0284c7',
            textColor: '#ffffff',
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    case 'education_article':
      return [
        {
          ...createDefaultBlock('title'),
          props: {
            text: 'Panduan Analisis Laporan Keuangan untuk Keputusan Investasi',
            align: 'left',
            size: '24px',
            color: '#ffffff',
            badge: 'EDUKASI & STRATEGI'
          }
        },
        {
          ...createDefaultBlock('text'),
          props: {
            content: 'Halo {{name}},\n\nDalam berinvestasi saham berbasis fundamental, kemampuan membaca laporan arus kas sering kali memberikan sinyal lebih objektif dibandingkan sekadar laba akrual.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Prinsip Dasar:',
            content: 'Pertumbuhan pendapatan yang sehat selalu diiringi oleh konversi kas operasional positif dan rasio utang terkontrol.',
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
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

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
            content: 'Halo {{name}},\n\nDapatkan akses tanpa batas ke seluruh direktori analisis independen dan kalkulator valuasi fundamental melalui Membership Pro Avenir Research.'
          }
        },
        {
          ...createDefaultBlock('dynamic'),
          props: {
            title: 'Penawaran Terbatas:',
            content: 'Gunakan kode promo AVENIRPRO untuk mendapatkan diskon khusus paket tahunan.',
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
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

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
            content: 'Halo {{name}},\n\nKami mengundang Anda menghadiri sesi diskusi daring interaktif bersama tim riset Avenir guna membahas perkembangan pasar terkini secara objektif.'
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
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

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
            content: 'Halo {{name}},\n\nDalam rangka meningkatkan kecepatan pemrosesan data dan stabilitas akses direktori riset, kami menyampaikan informasi pembaruan sistem platform Avenir.'
          }
        },
        {
          ...createDefaultBlock('button'),
          props: {
            label: 'Kunjungi Platform Avenir',
            url: 'https://researchavenir.com',
            align: 'center',
            backgroundColor: '#0284c7',
            textColor: '#ffffff',
            borderRadius: '6px',
            fullWidth: true
          }
        },
        createDefaultBlock('social')
      ];

    default:
      return getDefaultBlocksForCategory('research');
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
 * Compile visual blocks array into HTML email template with Fixed Header & Footer
 */
export function blocksToEmailHtml(blocks = [], options = {}) {
  const preheader = options.preheader || 'Informasi terbaru dari Avenir Research.';
  const subject = options.subject || 'Siaran Avenir Research';
  const compiledBodyHtml = blocks.map(block => compileSingleBlock(block)).join('\n');

  // FIXED HEADER (Permanent Avenir Branding)
  const fixedHeaderHtml = `
    <div style="margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 1px solid #1f2e26;">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%;">
        <tr>
          <td align="left">
            <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 16px; font-weight: 800; letter-spacing: 0.5px; color: #10b981;">
              AVENIR <span style="color: #ffffff;">RESEARCH</span>
            </span>
          </td>
          <td align="right">
            <a href="https://researchavenir.com" target="_blank" style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 600; color: #64748b; text-decoration: none;">
              researchavenir.com &rarr;
            </a>
          </td>
        </tr>
      </table>
    </div>
  `;

  // FIXED FOOTER (Permanent Legal Disclaimer & Unsubscribe)
  const fixedFooterHtml = `
    <div style="margin-top: 32px; padding-top: 20px; border-top: 1px solid #1f2e26; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; color: #64748b; text-align: center;">
      <p style="margin: 0 0 6px 0; color: #475569;">
        PT Avenir Riset Indonesia &bull; Financial Intelligence & Market Insights &bull; Jakarta, Indonesia
      </p>
      <p style="margin: 0 0 10px 0; color: #475569; font-size: 10px;">
        Disclaimer: Informasi yang disajikan bersifat edukasi dan analisis independen, bukan anjuran mutlak transaksi.
      </p>
      <p style="margin: 0;">
        Email ini dikirim ke <span style="color: #94a3b8;">{{email}}</span> &bull; 
        <a href="https://researchavenir.com/profile" target="_blank" style="color: #10b981; text-decoration: underline;">Kelola Preferensi / Unsubscribe</a>
      </p>
    </div>
  `;

  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="x-apple-disable-message-reformatting">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>${subject} - Avenir Research</title>
</head>
<body style="margin: 0; padding: 0; background-color: #0b0f0d; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; font-family: ${EMAIL_FONT_FAMILY}; color: #cbd5e1;">
  <!-- Preheader -->
  <div style="display: none; font-size: 1px; color: #0b0f0d; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">
    ${preheader}
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 0; padding: 0; background-color: #0b0f0d; font-family: ${EMAIL_FONT_FAMILY};">
    <tr>
      <td align="center" style="padding: 32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: #121815; border: 1px solid #1f2e26; border-collapse: collapse; border-radius: 12px; overflow: hidden;">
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

function compileSingleBlock(block) {
  const { type, props = {} } = block;

  switch (type) {
    case 'title':
    case 'header': {
      const align = props.align || 'left';
      const size = props.size || '24px';
      const color = props.color || '#ffffff';
      const badge = props.badge ? `<p style="margin: 0 0 6px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 700; color: #10b981; letter-spacing: 1px; text-transform: uppercase;">${props.badge}</p>` : '';
      return `
        <div style="margin: 16px 0; text-align: ${align};">
          ${badge}
          <h2 style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: ${size}; font-weight: 700; color: ${color}; line-height: 1.3;">
            ${props.text || 'Some title here'}
          </h2>
        </div>`;
    }

    case 'text': {
      const formatted = (props.content || '')
        .replace(/\n\n/g, '</p><p style="margin: 0 0 14px 0; font-family: ' + EMAIL_FONT_FAMILY + '; font-size: 14px; line-height: 1.65; color: #cbd5e1;">')
        .replace(/\n/g, '<br/>');
      return `
        <div style="margin: 14px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.65; color: #cbd5e1;">
          <p style="margin: 0 0 14px 0;">${formatted}</p>
        </div>`;
    }

    case 'button': {
      const align = props.align || 'center';
      const label = props.label || 'Call to action';
      const url = props.url || 'https://researchavenir.com';
      const bg = props.backgroundColor || '#0284c7';
      const textCol = props.textColor || '#ffffff';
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
      const alt = props.alt || 'Image';
      const caption = props.caption ? `<p style="margin: 6px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: #64748b; text-align: center;">${props.caption}</p>` : '';
      const imgTag = `<img src="${url}" alt="${alt}" border="0" style="width: 100%; max-width: 100%; height: auto; border-radius: 6px; display: block; border: 1px solid #1f2e26;" />`;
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
            <img src="${thumb}" alt="${vTitle}" border="0" style="width: 100%; max-width: 100%; height: auto; border-radius: 8px; display: block; border: 1px solid #1f2e26;" />
            <div style="margin-top: 8px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 600; color: #38bdf8;">
              &#9658; Putar: ${vTitle}
            </div>
          </a>
        </div>`;
    }

    case 'dynamic':
    case 'callout': {
      const variantStyles = {
        emerald: 'background-color: rgba(16, 185, 129, 0.08); border-left: 4px solid #10b981; color: #a7f3d0;',
        sky: 'background-color: rgba(14, 165, 233, 0.08); border-left: 4px solid #38bdf8; color: #bae6fd;',
        amber: 'background-color: rgba(245, 158, 11, 0.08); border-left: 4px solid #f59e0b; color: #fde68a;',
        dark: 'background-color: #0c120f; border-left: 4px solid #334155; color: #cbd5e1;'
      };
      const style = variantStyles[props.variant] || variantStyles.emerald;

      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; border-collapse: collapse;">
          <tr>
            <td style="padding: 14px 18px; border-radius: 6px; ${style}">
              ${props.title ? `<p style="margin: 0 0 4px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 700; color: #ffffff;">${props.title}</p>` : ''}
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; line-height: 1.6;">${props.content || ''}</p>
            </td>
          </tr>
        </table>`;
    }

    case 'logo': {
      return `
        <div style="margin: 0 0 20px 0; padding-bottom: 14px; border-bottom: 1px solid #1f2e26;">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%;">
            <tr>
              <td align="left">
                <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 16px; font-weight: 800; letter-spacing: 0.5px; color: #10b981;">
                  AVENIR <span style="color: #ffffff;">RESEARCH</span>
                </span>
              </td>
              <td align="right">
                <a href="${props.url || 'https://researchavenir.com'}" target="_blank" style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 600; color: #64748b; text-decoration: none;">
                  researchavenir.com &rarr;
                </a>
              </td>
            </tr>
          </table>
        </div>`;
    }

    case 'social': {
      return `
        <div style="margin: 20px 0; text-align: center; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; color: #64748b;">
          <a href="${props.website || 'https://researchavenir.com'}" style="color: #10b981; text-decoration: none; margin: 0 8px;">Website</a> &bull;
          <a href="${props.linkedin || 'https://linkedin.com'}" style="color: #38bdf8; text-decoration: none; margin: 0 8px;">LinkedIn</a> &bull;
          <a href="${props.twitter || 'https://twitter.com'}" style="color: #94a3b8; text-decoration: none; margin: 0 8px;">Twitter/X</a> &bull;
          <a href="${props.telegram || 'https://telegram.org'}" style="color: #2dd4bf; text-decoration: none; margin: 0 8px;">Telegram</a>
        </div>`;
    }

    case 'product': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; background-color: #0c120f; border: 1px solid #1f2e26; border-radius: 8px; border-collapse: collapse;">
          <tr>
            <td style="padding: 16px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td>
                    <span style="display: inline-block; padding: 2px 8px; background-color: rgba(16, 185, 129, 0.15); color: #10b981; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 700; border-radius: 4px; font-mono;">
                      ${props.ticker || 'EMITEN'}
                    </span>
                    <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 600; color: #ffffff; margin-left: 6px;">
                      ${props.companyName || ''}
                    </span>
                  </td>
                  <td align="right">
                    <span style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; font-weight: 800; color: #10b981;">
                      TP: ${props.targetPrice || 'Rp 0'}
                    </span>
                  </td>
                </tr>
              </table>
              <p style="margin: 10px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; line-height: 1.5; color: #94a3b8;">
                ${props.description || ''}
              </p>
            </td>
          </tr>
        </table>`;
    }

    case 'navigation': {
      const linksHtml = (props.links || []).map(l => `
        <a href="${l.url}" target="_blank" style="color: #94a3b8; text-decoration: none; font-weight: 600; margin: 0 10px; font-size: 12px;">
          ${l.label}
        </a>
      `).join('');

      return `
        <div style="margin: 12px 0 18px 0; text-align: center; font-family: ${EMAIL_FONT_FAMILY}; border-bottom: 1px solid #1f2e26; padding-bottom: 10px;">
          ${linksHtml}
        </div>`;
    }

    case 'divider': {
      return `
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 18px 0; border-collapse: collapse;">
          <tr>
            <td style="border-top: 1px solid ${props.color || '#1f2e26'}; font-size: 1px; line-height: 1px;">&nbsp;</td>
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
