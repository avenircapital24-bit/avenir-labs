<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masa Percobaan (Trial 7 Hari) Anda Telah Aktif - Research Avenir</title>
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
        .badge-trial {
            display: inline-block;
            background-color: rgba(56, 189, 248, 0.15);
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.3);
            padding: 4px 12px;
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
            .table-item {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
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
                                        <span class="badge-trial">✨ Masa Percobaan Aktif</span>
                                    </td>
                                </tr>
                            </table>

                            <!-- Greeting & Title -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-bottom: 12px;">
                                        <h1 class="header-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff; line-height: 32px;">
                                            Selamat Menikmati Trial 7 Hari!
                                        </h1>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-bottom: 24px;">
                                        <p style="margin: 0; font-size: 14px; line-height: 22px; color: #94a3b8;">
                                            Halo <strong style="color: #f1f5f9;">{{ $userNama }}</strong>, akses masa percobaan (Trial 7 Hari) Anda telah berhasil diaktifkan. Anda kini dapat mencoba fitur riset pilihan kami.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <!-- Detail Masa Aktif Box -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 24px; background-color: #18201b; border: 1px solid #27382e; border-radius: 12px;">
                                <tr>
                                    <td style="padding: 16px 20px;">
                                        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="padding: 6px 0; font-size: 13px; color: #94a3b8;">Paket:</td>
                                                <td align="right" style="padding: 6px 0; font-size: 13px; font-weight: 700; color: #38bdf8;">Masa Percobaan (Free Trial)</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; font-size: 13px; color: #94a3b8;">Durasi:</td>
                                                <td align="right" style="padding: 6px 0; font-size: 13px; font-weight: 700; color: #ffffff;">{{ $durationDays }} Hari</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; font-size: 13px; color: #94a3b8;">Tanggal Mulai:</td>
                                                <td align="right" style="padding: 6px 0; font-size: 13px; font-weight: 600; color: #ffffff;">{{ $startDate }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; font-size: 13px; color: #94a3b8;">Berakhir Pada:</td>
                                                <td align="right" style="padding: 6px 0; font-size: 13px; font-weight: 700; color: #fbbf24;">{{ $endDate }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Feature Access Info -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 24px;">
                                <tr>
                                    <td style="background-color: #0c100e; border: 1px solid #1a241d; border-radius: 12px; padding: 18px 20px;">
                                        <div style="font-size: 13px; font-weight: 700; color: #34d399; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                                            Fitur yang Terbuka Selama Trial:
                                        </div>
                                        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #cbd5e1;">
                                                    <span style="color: #38bdf8; font-weight: bold; margin-right: 6px;">✓</span> <strong>Katalog Riset Ekuitas:</strong> Akses laporan riset emiten pilihan
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #cbd5e1;">
                                                    <span style="color: #38bdf8; font-weight: bold; margin-right: 6px;">✓</span> <strong>Artikel Analis:</strong> Ulasan eksklusif analisa pasar modal
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 5px 0; font-size: 13px; color: #cbd5e1;">
                                                    <span style="color: #38bdf8; font-weight: bold; margin-right: 6px;">✓</span> <strong>Sentimen & News:</strong> Kurasi sentimen IHSG harian
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-top: 8px; padding-bottom: 12px;">
                                        <a href="{{ $dashboardUrl }}" target="_blank" class="btn-cta">
                                            Mulai Eksplorasi Riset Trial →
                                        </a>
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center" style="padding-top: 24px; font-size: 12px; color: #64748b; line-height: 18px;">
                            <p style="margin: 0 0 6px 0;">&copy; {{ date('Y') }} Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.</p>
                            <p style="margin: 0;">Email ini dikirim otomatis ke {{ $userEmail }}.</p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
