import { 
  EMAIL_FONT_FAMILY,
  getThemeConfig,
  getStandardEmailHeader, 
  getStandardEmailFooter, 
  getStandardEmailDisclaimer, 
  getStandardEmailDivider 
} from './constants';

/**
 * Builds a standardized, corporate Avenir HTML email matching deliverability requirements.
 * Supports dark, light (terang), and formal themes.
 */
export function buildStandardEmailHtml({
  theme = 'dark',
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
  const themeConfig = getThemeConfig(theme);

  const ctaSection = showCta && ctaText && ctaUrl ? `
          <!-- CTA Button & Fallback -->
          <tr>
            <td style="padding: 10px 32px 32px 32px;" align="center">
              <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse; margin-bottom: 14px;">
                <tr>
                  <td align="center" bgcolor="${themeConfig.buttonBg}" style="background-color: ${themeConfig.buttonBg}; border-radius: 4px;">
                    <a href="${ctaUrl}" target="_blank" style="display: inline-block; padding: 14px 28px; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.2; font-weight: 700; color: ${themeConfig.buttonText}; text-decoration: none; border: 1px solid ${themeConfig.buttonBg}; border-radius: 4px;">
                      ${ctaText}
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.6; color: ${themeConfig.subtleColor}; text-align: center;">
                Jika tombol tidak dapat diakses, salin tautan berikut:<br>
                <a href="${ctaUrl}" target="_blank" style="color: ${themeConfig.accentColor}; text-decoration: underline; word-break: break-all;">
                  ${ctaUrl}
                </a>
              </p>
            </td>
          </tr>` : '';

  const dividerSection = showDivider ? getStandardEmailDivider(theme) : '';
  const disclaimerSection = showDisclaimer ? getStandardEmailDisclaimer(theme) : '';
  const footerSection = customFooter || getStandardEmailFooter(theme);
  const headerSection = getStandardEmailHeader(theme);

  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="x-apple-disable-message-reformatting">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>${title} - Avenir Research</title>
</head>
<body style="margin: 0; padding: 0; background-color: ${themeConfig.bodyBg}; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; font-family: ${EMAIL_FONT_FAMILY};">
  <!-- Preheader -->
  <div style="display: none; font-size: 1px; color: ${themeConfig.bodyBg}; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">
    ${preheader}
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; margin: 0; padding: 0; background-color: ${themeConfig.bodyBg}; font-family: ${EMAIL_FONT_FAMILY};">
    <tr>
      <td align="center" style="padding: 32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; max-width: 600px; margin: 0 auto; background-color: ${themeConfig.cardBg}; border: 1px solid ${themeConfig.border}; border-collapse: collapse;">
          ${headerSection}

          <!-- Hero & Title -->
          <tr>
            <td style="padding: 32px 32px 20px 32px;">
              ${categoryBadge ? `<p style="margin: 0 0 10px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.4; font-weight: 700; color: ${themeConfig.accentColor}; letter-spacing: 1.2px; text-transform: uppercase;">
                ${categoryBadge}
              </p>` : ''}
              <h1 style="margin: 0 0 12px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 26px; line-height: 1.25; font-weight: 800; color: ${themeConfig.titleColor}; letter-spacing: -0.3px;">
                ${title}
              </h1>
              ${excerpt ? `<p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 14px; line-height: 1.6; color: ${themeConfig.mutedColor};">
                ${excerpt}
              </p>` : ''}
            </td>
          </tr>

          <!-- Greeting & Main Body -->
          <tr>
            <td style="padding: 0 32px 24px 32px;">
              ${greeting ? `<p style="margin: 0 0 16px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 15px; line-height: 1.65; color: ${themeConfig.textColor};">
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
