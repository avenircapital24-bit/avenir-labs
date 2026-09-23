import { 
  EMAIL_FONT_FAMILY,
  STANDARD_EMAIL_HEADER, 
  STANDARD_EMAIL_FOOTER, 
  STANDARD_EMAIL_DISCLAIMER, 
  STANDARD_EMAIL_DIVIDER 
} from './constants';

/**
 * Builds a standardized, corporate Avenir HTML email matching deliverability requirements.
 */
export function buildStandardEmailHtml({
  preheader = 'Informasi terbaru dari Avenir Research.',
  categoryBadge = 'RISET TERKINI',
  title = 'Judul Siaran Email',
  excerpt = 'Ringkasan singkat ulasan materi dan data independen Avenir Research.',
  greeting = 'Halo {{name}},',
  bodyHtml = '',
  ctaText = 'Baca Riset Lengkap di Platform',
  ctaUrl = 'https://researchavenir.com',
  showCta = true,
  showDivider = true,
  showDisclaimer = true,
  customFooter = null,
} = {}) {
  const ctaSection = showCta && ctaText && ctaUrl ? `
          <!-- CTA Button & Fallback -->
          <tr>
            <td style="padding: 10px 32px 32px 32px;" align="center">
              <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse; margin-bottom: 14px;">
                <tr>
                  <td align="center" bgcolor="#10b981" style="background-color: #10b981;">
                    <a href="${ctaUrl}" target="_blank" style="display: inline-block; padding: 14px 28px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.2; font-weight: 700; color: #06120d; text-decoration: none; border: 1px solid #10b981;">
                      ${ctaText}
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; color: #64748b; text-align: center;">
                Jika tombol tidak dapat diakses, salin tautan berikut:<br>
                <a href="${ctaUrl}" target="_blank" style="color: #10b981; text-decoration: underline; word-break: break-all;">
                  ${ctaUrl}
                </a>
              </p>
            </td>
          </tr>` : '';

  const dividerSection = showDivider ? STANDARD_EMAIL_DIVIDER : '';
  const disclaimerSection = showDisclaimer ? STANDARD_EMAIL_DISCLAIMER : '';
  const footerSection = customFooter || STANDARD_EMAIL_FOOTER;

  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="x-apple-disable-message-reformatting">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>${title} - Avenir Research</title>
</head>
<body style="margin: 0; padding: 0; background-color: #0b0f0d; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; font-family: ${EMAIL_FONT_FAMILY};">
  <!-- Preheader -->
  <div style="display: none; font-size: 1px; color: #0b0f0d; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">
    ${preheader}
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 0; padding: 0; background-color: #0b0f0d; font-family: ${EMAIL_FONT_FAMILY};">
    <tr>
      <td align="center" style="padding: 32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: #121815; border: 1px solid #1f2e26; border-collapse: collapse;">
          ${STANDARD_EMAIL_HEADER}

          <!-- Hero & Title -->
          <tr>
            <td style="padding: 32px 32px 20px 32px;">
              ${categoryBadge ? `<p style="margin: 0 0 10px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.4; font-weight: 700; color: #10b981; letter-spacing: 1.2px; text-transform: uppercase;">
                ${categoryBadge}
              </p>` : ''}
              <h1 style="margin: 0 0 12px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 28px; line-height: 1.25; font-weight: 800; color: #ffffff; letter-spacing: -0.3px;">
                ${title}
              </h1>
              ${excerpt ? `<p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.6; color: #94a3b8;">
                ${excerpt}
              </p>` : ''}
            </td>
          </tr>

          <!-- Greeting & Main Body -->
          <tr>
            <td style="padding: 0 32px 24px 32px;">
              ${greeting ? `<p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: #e2e8f0;">
                ${greeting}
              </p>` : ''}
              ${bodyHtml}
            </td>
          </tr>

          ${ctaSection}
          ${dividerSection}
          ${disclaimerSection}
          ${footerSection}
        </table>
      </td>
    </tr>
  </table>
</body>
</html>`;
}
