<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses Langganan Anda Telah Aktif - Research Avenir</title>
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
        .badge-tier {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
        .badge-basic {
            background-color: rgba(16, 185, 129, 0.15);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.35);
        }
        .badge-pro {
            background-color: rgba(6, 182, 212, 0.15);
            color: #22d3ee;
            border: 1px solid rgba(6, 182, 212, 0.35);
        }
        .badge-platinum {
            background-color: rgba(245, 158, 11, 0.15);
            color: #fbbf24;
            border: 1px solid rgba(245, 158, 11, 0.35);
        }
        .details-table {
            width: 100%;
            background-color: #18201b;
            border: 1px solid #27382e;
            border-radius: 12px;
            margin-bottom: 24px;
            overflow: hidden;
        }
        .details-table td {
            padding: 12px 16px;
            font-size: 13px;
            border-bottom: 1px solid #222f27;
        }
        .details-table tr:last-child td {
            border-bottom: none;
        }
        .features-card {
            background-color: #151b17;
            border: 1px solid #222f27;
            border-radius: 12px;
            padding: 18px 20px;
            margin-bottom: 24px;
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
                                        @if($tier === 'platinum')
                                            <span class="badge-tier badge-platinum">✓ PAKET {{ $tierBadge }} AKTIF</span>
                                        @elseif($tier === 'pro')
                                            <span class="badge-tier badge-pro">✓ PAKET {{ $tierBadge }} AKTIF</span>
                                        @else
                                            <span class="badge-tier badge-basic">✓ PAKET {{ $tierBadge }} AKTIF</span>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <!-- Greeting & Title -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-bottom: 12px;">
                                        <h1 class="header-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff; line-height: 32px;">
                                            Paket Langganan Telah Aktif
                                        </h1>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-bottom: 20px;">
                                        <p style="margin: 0; font-size: 14px; line-height: 22px; color: #94a3b8;">
                                            Halo <strong style="color: #f1f5f9;">{{ $userNama }}</strong>, terima kasih telah berlangganan di Research Avenir. Akses penuh ke layanan pilihan Anda telah diaktifkan.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <!-- Highlight Box -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 24px;">
                                <tr>
                                    @if($tier === 'platinum')
                                        <td style="background-color: #221c13; border: 1px solid #45341c; border-radius: 12px; padding: 16px 18px;">
                                            <p style="margin: 0; font-size: 13px; line-height: 20px; color: #fef3c7;">
                                                ✨ {{ $highlightText }}
                                            </p>
                                        </td>
                                    @elseif($tier === 'pro')
                                        <td style="background-color: #131f24; border: 1px solid #1e3a47; border-radius: 12px; padding: 16px 18px;">
                                            <p style="margin: 0; font-size: 13px; line-height: 20px; color: #cffafe;">
                                                ✨ {{ $highlightText }}
                                            </p>
                                        </td>
                                    @else
                                        <td style="background-color: #18201b; border: 1px solid #27382e; border-radius: 12px; padding: 16px 18px;">
                                            <p style="margin: 0; font-size: 13px; line-height: 20px; color: #d1fae5;">
                                                ✨ {{ $highlightText }}
                                            </p>
                                        </td>
                                    @endif
                                </tr>
                            </table>

                            <!-- Details Table -->
                            <table role="presentation" class="details-table" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color: #94a3b8; width: 40%;">Paket</td>
                                    <td style="color: #ffffff; font-weight: 700; text-align: right;">{{ $packageName }}</td>
                                </tr>
                                <tr>
                                    <td style="color: #94a3b8;">Masa Berlaku</td>
                                    <td style="color: #f1f5f9; font-weight: 600; text-align: right;">{{ $startDate }} &mdash; {{ $endDate }}</td>
                                </tr>
                                <tr>
                                    <td style="color: #94a3b8;">Total Pembayaran</td>
                                    <td style="color: #10b981; font-weight: 700; text-align: right;">{{ $nominalFormatted }}</td>
                                </tr>
                                <tr>
                                    <td style="color: #94a3b8;">Status</td>
                                    <td style="color: #34d399; font-weight: 700; text-align: right;">Aktif</td>
                                </tr>
                            </table>

                            <!-- Features Card -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 24px;">
                                <tr>
                                    <td class="features-card" style="background-color: #151b17; border: 1px solid #222f27; border-radius: 12px; padding: 18px 20px;">
                                        <div style="font-size: 12px; font-weight: 700; color: #34d399; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px;">
                                            Fitur Paket Anda:
                                        </div>
                                        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                            @foreach($features as $fTitle => $fDesc)
                                                <tr>
                                                    <td style="padding: 5px 0; font-size: 13px; color: #cbd5e1; line-height: 19px;">
                                                        <span style="color: #10b981; font-weight: bold; margin-right: 6px;">✓</span>
                                                        <strong style="color: #ffffff;">{{ $fTitle }}:</strong> {{ $fDesc }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- CTA Button -->
                            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding-top: 8px; padding-bottom: 12px;">
                                        <a href="{{ $dashboardUrl }}" target="_blank" class="btn-cta">
                                            {{ $ctaLabel }} →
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
