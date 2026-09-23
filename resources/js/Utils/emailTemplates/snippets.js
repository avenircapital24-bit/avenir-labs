import { 
  EMAIL_FONT_FAMILY, 
  STANDARD_EMAIL_DIVIDER, 
  STANDARD_EMAIL_DISCLAIMER, 
  STANDARD_EMAIL_FOOTER 
} from './constants';

/**
 * Visual Snippet Generators for Manual Email Builder & Rich Text Injections
 */

export function generateBenefitListSnippet({
  title = 'Poin Utama & Sorotan:',
  points = [
    'Akses riset dan analisis emiten independen.',
    'Direktori data keuangan terstruktur untuk analisis portofolio.',
    'Kalkulasi estimasi valuasi wajar berbasis model diskonto arus kas.'
  ]
} = {}) {
  const rows = points.map((p, idx) => {
    const num = String(idx + 1).padStart(2, '0');
    const isLast = idx === points.length - 1;
    return `<tr>
      <td width="16" valign="top" style="padding: 2px 0 ${isLast ? '0' : '13px'} 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.6; font-weight: 700; color: #10b981;">
        ${num}
      </td>
      <td valign="top" style="padding: 0 0 ${isLast ? '0' : '13px'} 14px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.65; font-weight: 400; color: #e2e8f0;">
        ${p}
      </td>
    </tr>`;
  }).join('\n');

  return `\n<!-- Benefit Card -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 20px 0; background-color: #0e1411; border: 1px solid #1f2e26; border-collapse: collapse;">
  <tr>
    <td style="padding: 24px;">
      <p style="margin: 0 0 18px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 16px; line-height: 1.5; font-weight: 700; color: #ffffff;">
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
  text = 'Informasi ini disajikan sebagai referensi analitis independen untuk mendukung evaluasi portofolio secara terstruktur.'
} = {}) {
  return `\n<!-- Insight Box -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 20px 0; border-collapse: collapse;">
  <tr>
    <td style="padding: 0 0 0 16px; border-left: 3px solid #10b981;">
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.7; font-weight: 400; color: #94a3b8;">
        ${text}
      </p>
    </td>
  </tr>
</table>\n`;
}

export function generateCtaWithFallbackSnippet({
  text = 'Baca Riset Lengkap di Platform',
  url = 'https://researchavenir.com/desk-brief'
} = {}) {
  return `\n<!-- CTA Button & Fallback Link -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 26px 0 16px 0; border-collapse: collapse;">
  <tr>
    <td align="center" style="padding-bottom: 14px;">
      <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse;">
        <tr>
          <td align="center" bgcolor="#10b981" style="background-color: #10b981;">
            <a href="${url}" target="_blank" style="display: inline-block; padding: 14px 26px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.2; font-weight: 700; color: #06120d; text-decoration: none; border: 1px solid #10b981;">
              ${text}
            </a>
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td align="center">
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; font-weight: 400; color: #64748b;">
        Jika tombol tidak dapat dibuka, akses langsung melalui:<br>
        <a href="${url}" target="_blank" style="color: #10b981; text-decoration: underline; word-break: break-all;">
          ${url}
        </a>
      </p>
    </td>
  </tr>
</table>\n`;
}

export function generateImageSnippet({ url = '', alt = 'Gambar Email', caption = '', linkUrl = '' }) {
  const imgTag = `<img src="${url}" alt="${alt}" style="max-width: 100%; height: auto; display: block; border: 1px solid #1f2e26; margin: 0 auto;" />`;
  const wrappedImg = linkUrl ? `<a href="${linkUrl}" target="_blank" style="text-decoration: none; display: block;">${imgTag}</a>` : imgTag;
  const captionTag = caption ? `<p style="margin: 6px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: #64748b; text-align: center; font-style: italic;">${caption}</p>` : '';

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

export function generateButtonSnippet({ text = 'Baca Riset Lengkap', url = 'https://researchavenir.com' }) {
  return generateCtaWithFallbackSnippet({ text, url });
}

export function generateHighlightBoxSnippet({ title = 'Catatan Penting', content = 'Tuliskan informasi sorotan di sini.' }) {
  return `\n<!-- Kotak Sorotan -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 20px 0; background-color: #0e1411; border: 1px solid #1f2e26; border-collapse: collapse;">
  <tr>
    <td style="padding: 20px;">
      <h3 style="margin: 0 0 8px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; font-weight: 700; color: #10b981;">${title}</h3>
      <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; color: #cbd5e1; line-height: 1.6;">${content}</p>
    </td>
  </tr>
</table>\n`;
}

export function generateDataTableSnippet({ headers = ['Saham', 'Sinyal', 'Target'], rows = [['BBCA', 'Akumulasi', '10.500'], ['BMRI', 'Buy on Weakness', '7.200']] }) {
  const headerHtml = headers.map(h => `<th style="padding: 10px; text-align: left; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; font-weight: 700; color: #94a3b8; border-bottom: 1px solid #1f2e26;">${h}</th>`).join('');
  const rowsHtml = rows.map(r => `<tr>${r.map(col => `<td style="padding: 10px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 12px; color: #f1f5f9; border-bottom: 1px solid #141f19;">${col}</td>`).join('')}</tr>`).join('');

  return `\n<!-- Tabel Ringkasan Data -->
<table width="100%" cellspacing="0" cellpadding="0" style="background-color: #090d0b; border: 1px solid #1f2e26; margin: 20px 0; border-collapse: collapse;">
  <thead>
    <tr style="background-color: #121815;">
      ${headerHtml}
    </tr>
  </thead>
  <tbody>
    ${rowsHtml}
  </tbody>
</table>\n`;
}

export function generateDividerSnippet() {
  return `\n${STANDARD_EMAIL_DIVIDER}\n`;
}

export function generateDisclaimerSnippet() {
  return `\n${STANDARD_EMAIL_DISCLAIMER}\n`;
}

export function generateStandardFooterSnippet() {
  return `\n${STANDARD_EMAIL_FOOTER}\n`;
}
