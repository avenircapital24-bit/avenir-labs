import { 
  EMAIL_FONT_FAMILY, 
  getThemeConfig,
  getStandardEmailDivider, 
  getStandardEmailDisclaimer, 
  getStandardEmailFooter 
} from './constants';

/**
 * Visual Snippet Generators for Manual Email Builder & Rich Text Injections
 * Supports 'dark', 'light', and 'formal' themes.
 */

export function generateBenefitListSnippet({
  title = 'Poin Utama & Sorotan:',
  points = [
    'Akses riset dan analisis emiten independen.',
    'Direktori data keuangan terstruktur untuk analisis portofolio.',
    'Kalkulasi estimasi valuasi wajar berbasis model diskonto arus kas.'
  ],
  theme = 'dark'
} = {}) {
  const t = getThemeConfig(theme);

  const rows = points.map((p, idx) => {
    const num = String(idx + 1).padStart(2, '0');
    const isLast = idx === points.length - 1;
    return `<tr>
      <td width="20" valign="top" style="padding: 2px 0 ${isLast ? '0' : '12px'} 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; line-height: 1.6; font-weight: 700; color: ${t.accentColor};">
        ${num}
      </td>
      <td valign="top" style="padding: 0 0 ${isLast ? '0' : '12px'} 12px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.65; font-weight: 400; color: ${t.textColor};">
        ${p}
      </td>
    </tr>`;
  }).join('\n');

  return `\n<!-- Benefit Card -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 20px 0; background-color: ${t.cardInnerBg}; border: 1px solid ${t.cardInnerBorder}; border-collapse: collapse; border-radius: 6px;">
  <tr>
    <td style="padding: 20px 24px;">
      <p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.5; font-weight: 700; color: ${t.titleColor};">
        ${title}
      </p>
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; border-collapse: collapse;">
        ${rows}
      </table>
    </td>
  </tr>
</table>\n`;
}

export function generateInsightBoxSnippet({
  text = 'Informasi ini disajikan sebagai referensi analitis independen untuk mendukung evaluasi portofolio secara terstruktur.',
  theme = 'dark'
} = {}) {
  const t = getThemeConfig(theme);

  return `\n<!-- Insight Box -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 20px 0; border-collapse: collapse;">
  <tr>
    <td style="padding: 0 0 0 16px; border-left: 3px solid ${t.accentColor};">
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; font-weight: 400; color: ${t.mutedColor};">
        ${text}
      </p>
    </td>
  </tr>
</table>\n`;
}

export function generateCtaWithFallbackSnippet({
  text = 'Baca Riset Lengkap di Platform',
  url = 'https://researchavenir.com/desk-brief',
  theme = 'dark'
} = {}) {
  const t = getThemeConfig(theme);

  return `\n<!-- CTA Button & Fallback Link -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 26px 0 16px 0; border-collapse: collapse;">
  <tr>
    <td align="center" style="padding-bottom: 12px;">
      <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse;">
        <tr>
          <td align="center" bgcolor="${t.buttonBg}" style="background-color: ${t.buttonBg}; border-radius: 4px;">
            <a href="${url}" target="_blank" style="display: inline-block; padding: 14px 26px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.2; font-weight: 700; color: ${t.buttonText}; text-decoration: none; border: 1px solid ${t.buttonBg}; border-radius: 4px;">
              ${text}
            </a>
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td align="center">
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; font-weight: 400; color: ${t.subtleColor};">
        Jika tombol tidak dapat dibuka, akses langsung melalui:<br>
        <a href="${url}" target="_blank" style="color: ${t.accentColor}; text-decoration: underline; word-break: break-all;">
          ${url}
        </a>
      </p>
    </td>
  </tr>
</table>\n`;
}

export function generateImageSnippet({ url = '', alt = 'Gambar Email', caption = '', linkUrl = '', theme = 'dark' }) {
  const t = getThemeConfig(theme);
  const imgTag = `<img src="${url}" alt="${alt}" style="max-width: 100%; height: auto; display: block; border: 1px solid ${t.border}; border-radius: 6px; margin: 0 auto;" />`;
  const wrappedImg = linkUrl ? `<a href="${linkUrl}" target="_blank" style="text-decoration: none; display: block;">${imgTag}</a>` : imgTag;
  const captionTag = caption ? `<p style="margin: 6px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: ${t.subtleColor}; text-align: center; font-style: italic;">${caption}</p>` : '';

  return `\n<!-- Section Gambar -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 20px 0;">
  <tr>
    <td align="center">
      ${wrappedImg}
      ${captionTag}
    </td>
  </tr>
</table>\n`;
}

export function generateButtonSnippet({ text = 'Baca Riset Lengkap', url = 'https://researchavenir.com', theme = 'dark' }) {
  return generateCtaWithFallbackSnippet({ text, url, theme });
}

export function generateHighlightBoxSnippet({ title = 'Catatan Penting', content = 'Tuliskan informasi sorotan di sini.', theme = 'dark' }) {
  const t = getThemeConfig(theme);

  return `\n<!-- Kotak Sorotan -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 20px 0; background-color: ${t.cardInnerBg}; border: 1px solid ${t.cardInnerBorder}; border-collapse: collapse; border-radius: 6px;">
  <tr>
    <td style="padding: 18px 20px;">
      <h3 style="margin: 0 0 8px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; font-weight: 700; color: ${t.titleColor};">${title}</h3>
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; color: ${t.textColor}; line-height: 1.6;">${content}</p>
    </td>
  </tr>
</table>\n`;
}

export function generateDataTableSnippet({ headers = ['Saham', 'Sinyal', 'Target'], rows = [['BBCA', 'Akumulasi', '10.500'], ['BMRI', 'Buy on Weakness', '7.200']], theme = 'dark' }) {
  const t = getThemeConfig(theme);
  const headerHtml = headers.map(h => `<th style="padding: 10px 12px; text-align: left; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; font-weight: 700; color: ${t.titleColor}; border-bottom: 1px solid ${t.border};">${h}</th>`).join('');
  const rowsHtml = rows.map(r => `<tr>${r.map(col => `<td style="padding: 10px 12px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; color: ${t.textColor}; border-bottom: 1px solid ${t.border};">${col}</td>`).join('')}</tr>`).join('');

  return `\n<!-- Tabel Ringkasan Data -->
<table width="100%" cellspacing="0" cellpadding="0" style="background-color: ${t.cardInnerBg}; border: 1px solid ${t.border}; margin: 20px 0; border-collapse: collapse; border-radius: 6px;">
  <thead>
    <tr style="background-color: ${t.cardBg};">
      ${headerHtml}
    </tr>
  </thead>
  <tbody>
    ${rowsHtml}
  </tbody>
</table>\n`;
}

export function generateDividerSnippet(theme = 'dark') {
  return `\n${getStandardEmailDivider(theme)}\n`;
}

export function generateDisclaimerSnippet(theme = 'dark') {
  return `\n${getStandardEmailDisclaimer(theme)}\n`;
}

export function generateStandardFooterSnippet(theme = 'dark') {
  return `\n${getStandardEmailFooter(theme)}\n`;
}
