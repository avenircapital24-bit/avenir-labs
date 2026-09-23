/**
 * Standard Email Shell Constants for Avenir Research
 * Compliant with Google Postmaster & RFC deliverability standards.
 */

export const EMAIL_FONT_FAMILY = "Arial, Arimo, Helvetica, sans-serif";

export const STANDARD_EMAIL_FOOTER = `<!-- Footer (Avenir Research & Anti-Spam Compliant) -->
          <tr>
            <td style="padding: 24px 32px; background-color: #090c0a; border-top: 1px solid #1a241e; text-align: center;">
              <p style="margin: 0 0 4px 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 13px; font-weight: 700; color: #ffffff; letter-spacing: 0.5px;">
                Avenir Research
              </p>
              <p style="margin: 0 0 10px 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 11px; color: #94a3b8; line-height: 1.5;">
                PT Avenir Fortuna Corporindo &bull; Jakarta, Indonesia
              </p>
              <p style="margin: 0 0 10px 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 11px; color: #64748b; line-height: 1.5;">
                Anda menerima email ini karena terdaftar dengan alamat <strong>{{email}}</strong>.
              </p>
              <p style="margin: 0 0 10px 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 11px; color: #475569; line-height: 1.6;">
                <a href="https://researchavenir.com/profile" style="color: #10b981; text-decoration: underline;">Kelola Preferensi Email</a> &bull; 
                <a href="https://researchavenir.com/privacy-policy" style="color: #94a3b8; text-decoration: none;">Kebijakan Privasi</a> &bull; 
                <a href="https://researchavenir.com/disclaimer" style="color: #94a3b8; text-decoration: none;">Disclaimer</a> &bull; 
                <a href="https://researchavenir.com" style="color: #94a3b8; text-decoration: none;">researchavenir.com</a>
              </p>
              <p style="margin: 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 10px; color: #334155;">
                &copy; 2026 Avenir Research (PT Avenir Fortuna Corporindo). All rights reserved.
              </p>
            </td>
          </tr>`;

export const STANDARD_EMAIL_DISCLAIMER = `<!-- Disclaimer -->
          <tr>
            <td style="padding: 22px 32px 28px 32px;">
              <p style="margin: 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 11px; line-height: 1.7; font-weight: 400; color: #64748b;">
                Informasi yang disampaikan melalui Avenir Research ditujukan sebagai materi informasi dan riset. Informasi ini bukan merupakan rekomendasi, ajakan, atau penawaran untuk membeli maupun menjual instrumen keuangan tertentu. Setiap keputusan investasi tetap merupakan tanggung jawab masing-masing investor.
              </p>
            </td>
          </tr>`;

export const STANDARD_EMAIL_DIVIDER = `<!-- Divider -->
          <tr>
            <td style="padding: 0 32px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; border-collapse: collapse;">
                <tr>
                  <td style="border-top: 1px solid #1f2e26; font-size: 1px; line-height: 1px;">
                    &nbsp;
                  </td>
                </tr>
              </table>
            </td>
          </tr>`;

export const STANDARD_EMAIL_HEADER = `<!-- Header -->
          <tr>
            <td style="padding: 28px 32px; border-bottom: 1px solid #1f2e26; background-color: #121815;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; border-collapse: collapse;">
                <tr>
                  <td align="left">
                    <p style="margin: 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 18px; line-height: 1.4; font-weight: 800; color: #ffffff; letter-spacing: 0.2px;">
                      Avenir Research
                    </p>
                    <p style="margin: 5px 0 0 0; font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 11px; line-height: 1.5; font-weight: 600; color: #10b981; letter-spacing: 1.4px; text-transform: uppercase;">
                      Research Intelligence
                    </p>
                  </td>
                  <td align="right" valign="middle">
                    <a href="https://researchavenir.com" target="_blank" style="font-family: Arial, Arimo, Helvetica, sans-serif; font-size: 12px; font-weight: 600; color: #94a3b8; text-decoration: none;">
                      researchavenir.com &rarr;
                    </a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>`;
