import { EMAIL_FONT_FAMILY } from './constants';
import { buildStandardEmailHtml } from './builder';
import { generateInsightBoxSnippet, generateBenefitListSnippet } from './snippets';

/**
 * Generate full HTML email body from a selected published content (Article, News, Research)
 */
export function generatePublicationEmailHtml(item) {
  const categoryName = item.category || item.typeBadge || 'PUBLIKASI RISET';
  const title = item.title || 'Publikasi Riset Terbaru';
  const excerpt = item.excerpt || 'Simak ulasan lengkap dan analisis mendalam dari tim riset independen Avenir melalui tautan di bawah ini.';
  const url = item.url || 'https://researchavenir.com';
  const dateStr = item.date || item.created_at || 'Terbit Terbaru';

  let customBadge = categoryName.toUpperCase();
  if (item.typeBadge) {
    customBadge = `PUBLIKASI ${item.typeBadge.toUpperCase()}`;
  }

  return buildStandardEmailHtml({
    preheader: `${title} - Informasi publikasi terbaru dari Avenir Research.`,
    categoryBadge: customBadge,
    title: title,
    excerpt: excerpt,
    greeting: 'Halo {{name}},',
    bodyHtml: `
              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Kami menginformasikan bahwa materi publikasi analitis terbaru telah resmi dirilis di platform Avenir Research pada tanggal <strong>${dateStr}</strong>.
              </p>

              ${generateBenefitListSnippet({
                title: 'Ringkasan Materi Publikasi:',
                points: [
                  'Ulasan Data Terstruktur: Ringkasan indikator dan data terverifikasi.',
                  'Kontekstual Sektoral: Dampak perkembangan terhadap industri dan ekosistem terkait.',
                  'Akses Lengkap: Pembahasan mendalam tersedia langsung di tautan publikasi.'
                ]
              })}

              <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #cbd5e1;">
                Silakan akses publikasi lengkap melalui tautan di bawah ini:
              </p>

              ${generateInsightBoxSnippet({
                text: 'Akses publikasi ini secara langsung untuk melihat grafik, visualisasi data, dan tabel rasio komprehensif.'
              })}
    `,
    ctaText: `Buka ${categoryName} Lengkap`,
    ctaUrl: url
  });
}

/**
 * Wrap raw rich-text editor HTML inside the official standardized Avenir Research table envelope
 */
export function wrapRichTextInEmailShell(contentHtml, title = 'Siaran Baru - Avenir Research', categoryName = 'Siaran Baru') {
  // If the content is already a full HTML document, return as is
  if (contentHtml.includes('<html') || contentHtml.includes('<!DOCTYPE') || contentHtml.includes('<table role="presentation"')) {
    return contentHtml;
  }

  const plainExcerpt = contentHtml.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
  const excerptText = plainExcerpt ? (plainExcerpt.length >= 140 ? plainExcerpt + '...' : plainExcerpt) : 'Informasi dan publikasi terbaru dari tim Avenir Research.';
  const categoryBadge = (categoryName || 'SIARAN TERBARU').toUpperCase();

  return buildStandardEmailHtml({
    preheader: excerptText,
    categoryBadge: categoryBadge,
    title: title,
    excerpt: excerptText,
    greeting: '',
    bodyHtml: contentHtml,
    showCta: false,
    showDivider: true,
    showDisclaimer: true
  });
}
