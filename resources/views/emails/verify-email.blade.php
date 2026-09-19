<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Akun Research Avenir</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #090b0a;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #e2e8f0;
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }
        table {
            border-collapse: collapse;
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }
        td {
            padding: 0;
        }
        img {
            border: 0;
            outline: none;
            text-decoration: none;
            display: block;
        }
        .main-card {
            background-color: #121614;
            border: 1px solid #1e2922;
            border-radius: 16px;
        }
        .btn-cta {
            display: inline-block;
            background-color: #10b981;
            color: #090b0a !important;
            font-weight: 700;
            font-size: 15px;
            padding: 14px 28px;
            border-radius: 10px;
            text-decoration: none;
            text-align: center;
        }
        .badge-verify {
            display: inline-block;
            background-color: rgba(16, 185, 129, 0.15);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.3);
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
        @media only screen and (max-width: 600px) {
            .wrapper-table {
                width: 100% !important;
                padding: 12px !important;
            }
            .content-padding {
                padding: 24px 16px !important;
            }
            .btn-cta {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                padding: 14px 16px !important;
            }
            .header-title {
                font-size: 20px !important;
                line-height: 28px !important;
            }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #090b0a;">
    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #090b0a;">
        <tr>
            <td align="center" style="padding: 36px 12px;" class="wrapper-table">
                <!-- Wrapper 600px -->
                <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 600px; width: 100%; table-layout: fixed;">
                    
                    <!-- Header Logo -->
                    <tr>
                        <td align="center" style="padding-bottom: 24px;">
                            <a href="{{ config('app.url') }}" target="_blank" style="text-decoration: none; display: inline-block;">
                                <img src="{{ isset($message) ? $message->embed(public_path('images/logo.png')) : url('images/logo.png') }}" alt="Research Avenir" width="160" style="height: 36px; max-width: 180px; object-fit: contain; display: block; margin: 0 auto; border: 0;" />
                            </a>
                        </td>
                    </tr>

                    <!-- Main Container Card -->
                    <tr>
                        <td class="main-card content-padding" style="padding: 32px 28px; background-color: #121614; border: 1px solid #1e2922; border-radius: 16px;">
                            
                            <!-- Badge Status -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-bottom: 16px;">
                                        <span class="badge-verify">KONFIRMASI EMAIL</span>
                                    </td>
                                </tr>
                            </table>

                            <!-- Greeting & Title -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-bottom: 12px;">
                                        <h1 class="header-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff; line-height: 32px;">
                                            Aktivasi Akun Anda
                                        </h1>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-bottom: 24px;">
                                        <p style="margin: 0; font-size: 14px; line-height: 22px; color: #94a3b8;">
                                            Halo <strong style="color: #f1f5f9;">{{ $user->name }}</strong>, terima kasih telah mendaftar di <strong>Research Avenir</strong>. Untuk menyelesaikan pendaftaran dan mulai mengakses platform riset serta intelijen saham kami, silakan konfirmasi alamat email Anda dengan menekan tombol di bawah ini:
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-top: 8px; padding-bottom: 24px;">
                                        <a href="{{ $url }}" target="_blank" class="btn-cta">
                                            Aktifkan Akun Saya →
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Tips Box -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 20px;">
                                <tr>
                                    <td style="background-color: #18201b; border: 1px solid #27382e; border-radius: 12px; padding: 14px 18px; font-size: 12px; line-height: 18px; color: #94a3b8;">
                                        <strong style="color: #34d399;">💡 Tips:</strong> Jika email ini masuk ke folder <em>Spam</em> atau <em>Promosi</em>, silakan tandai sebagai <strong>"Bukan Spam" (Report Not Spam)</strong> atau pindahkan ke Inbox Utama agar seluruh riset dan update berikutnya selalu diterima langsung di Inbox Anda.
                                    </td>
                                </tr>
                            </table>

                            <!-- Fallback URL -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="border-top: 1px solid #1e2922; padding-top: 16px; font-size: 11px; line-height: 16px; color: #64748b; word-break: break-all;">
                                        Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
                                        <a href="{{ $url }}" target="_blank" style="color: #10b981; text-decoration: underline;">{{ $url }}</a>
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center" style="padding-top: 24px; font-size: 12px; color: #64748b; line-height: 18px;">
                            <p style="margin: 0 0 6px 0;">&copy; {{ date('Y') }} Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.</p>
                            <p style="margin: 0;">Email ini dikirim otomatis ke {{ $user->email }}.</p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
