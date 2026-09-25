/**
 * Standard Email Shell Constants & Theme Palettes for Avenir Research
 * Compliant with Google Postmaster & RFC deliverability standards.
 */

export const EMAIL_FONT_FAMILY = "Arial, Arimo, Helvetica, sans-serif";

export const EMAIL_THEMES = {
  dark: {
    id: 'dark',
    label: 'Dark Modern (Editorial)',
    badgeLabel: 'DARK EDITORIAL',
    badgeClass: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    bodyBg: '#0b0f0d',
    cardBg: '#121815',
    border: '#1f2e26',
    headerBg: '#121815',
    footerBg: '#090c0a',
    titleColor: '#ffffff',
    textColor: '#cbd5e1',
    mutedColor: '#94a3b8',
    subtleColor: '#64748b',
    accentColor: '#10b981',
    buttonBg: '#10b981',
    buttonText: '#06120d',
    cardInnerBg: '#0e1411',
    cardInnerBorder: '#1f2e26',
  },
  light: {
    id: 'light',
    label: 'Terang / Clean Light',
    badgeLabel: 'TERANG / LIGHT',
    badgeClass: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    bodyBg: '#f1f5f9',
    cardBg: '#ffffff',
    border: '#e2e8f0',
    headerBg: '#ffffff',
    footerBg: '#f8fafc',
    titleColor: '#0f172a',
    textColor: '#334155',
    mutedColor: '#64748b',
    subtleColor: '#94a3b8',
    accentColor: '#059669',
    buttonBg: '#059669',
    buttonText: '#ffffff',
    cardInnerBg: '#f8fafc',
    cardInnerBorder: '#e2e8f0',
  },
  formal: {
    id: 'formal',
    label: 'Formal Korporat',
    badgeLabel: 'FORMAL KORPORAT',
    badgeClass: 'bg-slate-500/10 text-slate-300 border-slate-500/30',
    bodyBg: '#f8fafc',
    cardBg: '#ffffff',
    border: '#cbd5e1',
    headerBg: '#ffffff',
    footerBg: '#f1f5f9',
    titleColor: '#0f172a',
    textColor: '#1e293b',
    mutedColor: '#475569',
    subtleColor: '#64748b',
    accentColor: '#1e293b',
    buttonBg: '#0f172a',
    buttonText: '#ffffff',
    cardInnerBg: '#f8fafc',
    cardInnerBorder: '#cbd5e1',
  }
};

export function getThemeConfig(themeKey = 'dark') {
  return EMAIL_THEMES[themeKey] || EMAIL_THEMES.dark;
}

export function getStandardEmailHeader(themeKey = 'dark') {
  const theme = getThemeConfig(themeKey);
  const isLightOrFormal = themeKey === 'light' || themeKey === 'formal';

  return `<!-- Header -->
          <tr>
            <td style="padding: 28px 32px; border-bottom: 1px solid ${theme.border}; background-color: ${theme.headerBg};">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; border-collapse: collapse;">
                <tr>
                  <td align="left">
                    <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 18px; line-height: 1.4; font-weight: 800; color: ${theme.titleColor}; letter-spacing: 0.2px;">
                      AVENIR ${isLightOrFormal ? `<span style="color: ${theme.accentColor};">RESEARCH</span>` : '<span style="color: #ffffff;">RESEARCH</span>'}
                    </p>
                    <p style="margin: 4px 0 0 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 10px; line-height: 1.5; font-weight: 700; color: ${theme.accentColor}; letter-spacing: 1.4px; text-transform: uppercase;">
                      Research Intelligence
                    </p>
                  </td>
                  <td align="right" valign="middle">
                    <a href="https://researchavenir.com" target="_blank" style="font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; font-weight: 600; color: ${theme.mutedColor}; text-decoration: none;">
                      researchavenir.com &rarr;
                    </a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>`;
}

export function getStandardEmailFooter(themeKey = 'dark') {
  const theme = getThemeConfig(themeKey);

  return `<!-- Footer (Avenir Research & Anti-Spam Compliant) -->
          <tr>
            <td style="padding: 24px 32px; background-color: ${theme.footerBg}; border-top: 1px solid ${theme.border}; text-align: center;">
              <p style="margin: 0 0 4px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 13px; font-weight: 700; color: ${theme.titleColor}; letter-spacing: 0.5px;">
                Avenir Research
              </p>
              <p style="margin: 0 0 8px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: ${theme.mutedColor}; line-height: 1.5;">
                PT Avenir Fortuna Corporindo &bull; Jakarta, Indonesia
              </p>
              <p style="margin: 0 0 8px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: ${theme.subtleColor}; line-height: 1.5;">
                Anda menerima email ini karena terdaftar dengan alamat <strong>{{email}}</strong>.
              </p>
              <p style="margin: 0 0 8px 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; color: ${theme.subtleColor}; line-height: 1.6;">
                <a href="https://researchavenir.com/profile" style="color: ${theme.accentColor}; text-decoration: underline;">Kelola Preferensi Email</a> &bull; 
                <a href="https://researchavenir.com/privacy-policy" style="color: ${theme.mutedColor}; text-decoration: none;">Kebijakan Privasi</a> &bull; 
                <a href="https://researchavenir.com/disclaimer" style="color: ${theme.mutedColor}; text-decoration: none;">Disclaimer</a> &bull; 
                <a href="https://researchavenir.com" style="color: ${theme.mutedColor}; text-decoration: none;">researchavenir.com</a>
              </p>
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 10px; color: ${theme.subtleColor};">
                &copy; 2026 Avenir Research (PT Avenir Fortuna Corporindo). All rights reserved.
              </p>
            </td>
          </tr>`;
}

export function getStandardEmailDisclaimer(themeKey = 'dark') {
  const theme = getThemeConfig(themeKey);

  return `<!-- Disclaimer -->
          <tr>
            <td style="padding: 20px 32px 24px 32px;">
              <p style="margin: 0; font-family: ${EMAIL_FONT_FAMILY}; font-size: 11px; line-height: 1.7; font-weight: 400; color: ${theme.subtleColor};">
                Informasi yang disampaikan melalui Avenir Research ditujukan sebagai materi informasi dan riset. Informasi ini bukan merupakan rekomendasi, ajakan, atau penawaran untuk membeli maupun menjual instrumen keuangan tertentu. Setiap keputusan investasi tetap merupakan tanggung jawab masing-masing investor.
              </p>
            </td>
          </tr>`;
}

export function getStandardEmailDivider(themeKey = 'dark') {
  const theme = getThemeConfig(themeKey);

  return `<!-- Divider -->
          <tr>
            <td style="padding: 0 32px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; border-collapse: collapse;">
                <tr>
                  <td style="border-top: 1px solid ${theme.border}; font-size: 1px; line-height: 1px;">
                    &nbsp;
                  </td>
                </tr>
              </table>
            </td>
          </tr>`;
}

// Backward-compatible defaults (Dark)
export const STANDARD_EMAIL_FOOTER = getStandardEmailFooter('dark');
export const STANDARD_EMAIL_DISCLAIMER = getStandardEmailDisclaimer('dark');
export const STANDARD_EMAIL_DIVIDER = getStandardEmailDivider('dark');
export const STANDARD_EMAIL_HEADER = getStandardEmailHeader('dark');
