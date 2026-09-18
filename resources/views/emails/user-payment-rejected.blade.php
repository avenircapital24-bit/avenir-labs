<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemberitahuan Pembayaran - Research Avenir</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #0b0f19;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #e2e8f0;
            -webkit-font-smoothing: antialiased;
        }
        table {
            border-collapse: collapse;
        }
        .container {
            width: 100%;
            max-width: 540px;
            margin: 0 auto;
            padding: 32px 16px;
            box-sizing: border-box;
        }
        .card {
            background-color: #111827;
            border: 1px solid #1f2937;
            border-radius: 14px;
            padding: 32px 28px;
            box-sizing: border-box;
        }
        .logo-container {
            text-align: center;
            margin-bottom: 24px;
        }
        .logo-img {
            height: 34px;
            max-width: 150px;
            width: auto;
            display: inline-block;
            vertical-align: middle;
        }
        .header-title {
            text-align: center;
            margin-bottom: 20px;
        }
        .badge-rejected {
            display: inline-block;
            background-color: rgba(244, 63, 94, 0.15);
            color: #fb7185;
            font-size: 11px;
            font-weight: 800;
            padding: 5px 12px;
            border-radius: 20px;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            border: 1px solid rgba(244, 63, 94, 0.35);
            margin-bottom: 10px;
        }
        h1 {
            font-size: 20px;
            font-weight: 700;
            color: #ffffff;
            margin: 0;
            line-height: 1.35;
        }
        p {
            font-size: 14px;
            line-height: 1.6;
            color: #9ca3af;
            margin: 0 0 16px 0;
        }
        .info-box {
            background-color: rgba(244, 63, 94, 0.08);
            border: 1px solid rgba(244, 63, 94, 0.25);
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 20px;
        }
        .info-box p {
            margin: 0;
            color: #fecdd3;
            font-size: 13px;
            line-height: 1.55;
        }
        .details-table {
            width: 100%;
            table-layout: fixed;
            background-color: #1a2234;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid #283548;
            margin-bottom: 20px;
        }
        .details-table td {
            padding: 10px 14px;
            font-size: 13px;
            border-bottom: 1px solid #283548;
            word-wrap: break-word;
        }
        .details-table tr:last-child td {
            border-bottom: none;
        }
        .details-label {
            color: #9ca3af;
            font-weight: 500;
            width: 38%;
        }
        .details-val {
            color: #f3f4f6;
            font-weight: 600;
            width: 62%;
            text-align: right;
        }
        .steps-box {
            background-color: #0d131f;
            border: 1px solid #1f2937;
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 24px;
        }
        .steps-title {
            font-size: 12px;
            font-weight: 700;
            color: #cbd5e1;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        .steps-box ol {
            margin: 0;
            padding-left: 18px;
            color: #94a3b8;
            font-size: 12px;
            line-height: 1.6;
        }
        .steps-box li {
            margin-bottom: 4px;
        }
        .btn-container {
            text-align: center;
            margin: 24px 0 16px 0;
        }
        .btn {
            display: inline-block;
            background-color: #2563eb;
            color: #ffffff !important;
            font-weight: 700;
            font-size: 14px;
            padding: 12px 28px;
            border-radius: 8px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35);
            letter-spacing: 0.2px;
            box-sizing: border-box;
        }
        .footer {
            text-align: center;
            margin-top: 24px;
            font-size: 11px;
            color: #4b5563;
            line-height: 1.5;
        }

        /* Mobile Responsive Adjustments */
        @media only screen and (max-width: 480px) {
            .container {
                padding: 16px 10px !important;
            }
            .card {
                padding: 22px 16px !important;
            }
            h1 {
                font-size: 18px !important;
            }
            .btn {
                display: block !important;
                width: 100% !important;
                padding: 12px 16px !important;
                text-align: center !important;
            }
            .details-table td {
                padding: 9px 12px !important;
                font-size: 12px !important;
            }
            .details-label {
                width: 40% !important;
            }
            .details-val {
                width: 60% !important;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="logo-container">
                <a href="{{ config('app.url') }}" target="_blank" style="text-decoration: none; display: inline-block;">
                    <img src="{{ url('images/logo.png') }}" alt="Avenir Research" class="logo-img">
                </a>
            </div>

            <div class="header-title">
                <span class="badge-rejected">✕ VERIFIKASI TIDAK BERHASIL</span>
                <h1>Bukti Pembayaran Belum Terverifikasi</h1>
            </div>

            <p>Halo <strong>{{ $userNama }}</strong>,</p>

            <div class="info-box">
                <p>⚠️ Mohon maaf, bukti transfer untuk paket <strong>{{ $packageName }}</strong> belum dapat diverifikasi oleh admin kami (kemungkinan gambar buram atau nominal tidak sesuai).</p>
            </div>

            <table class="details-table">
                <tr>
                    <td class="details-label">Paket</td>
                    <td class="details-val">{{ $packageName }}</td>
                </tr>
                <tr>
                    <td class="details-label">Nominal</td>
                    <td class="details-val">{{ $nominalFormatted }}</td>
                </tr>
                <tr>
                    <td class="details-label">Waktu Kirim</td>
                    <td class="details-val">{{ $submittedAt }}</td>
                </tr>
                <tr>
                    <td class="details-label">Status</td>
                    <td class="details-val" style="color: #fb7185; font-weight: 700;">Ditolak</td>
                </tr>
            </table>

            <div class="steps-box">
                <div class="steps-title">Langkah Selanjutnya:</div>
                <ol>
                    <li>Pastikan foto bukti transfer jelas dan mencantumkan nomor referensi bank.</li>
                    <li>Kirimkan kembali bukti transfer melalui halaman Langganan.</li>
                </ol>
            </div>

            <div class="btn-container">
                <a href="{{ $resubmitUrl }}" target="_blank" class="btn">Kirim Ulang Bukti Pembayaran &rarr;</a>
            </div>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} Research Avenir. Platform Equity Research &amp; Market Intelligence.<br>
            Email ini dikirim otomatis oleh sistem. Hubungi <a href="mailto:support@avenirresearch.app" style="color: #6b7280;">support@avenirresearch.app</a> jika butuh bantuan.
        </div>
    </div>
</body>
</html>
