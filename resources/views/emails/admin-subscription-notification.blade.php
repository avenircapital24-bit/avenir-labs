<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Pembayaran Langganan Baru - Research Avenir</title>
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
        .badge-pending {
            display: inline-block;
            background-color: rgba(245, 158, 11, 0.15);
            color: #f59e0b;
            font-size: 11px;
            font-weight: 800;
            padding: 5px 12px;
            border-radius: 20px;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            border: 1px solid rgba(245, 158, 11, 0.3);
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
        .details-table {
            width: 100%;
            table-layout: fixed;
            background-color: #1a2234;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid #283548;
            margin-bottom: 24px;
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
        .details-val-highlight {
            color: #10b981;
            font-weight: 700;
        }
        .btn-container {
            text-align: center;
            margin: 24px 0 16px 0;
        }
        .btn {
            display: inline-block;
            background-color: #10b981;
            color: #ffffff !important;
            font-weight: 700;
            font-size: 14px;
            padding: 12px 28px;
            border-radius: 8px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
            letter-spacing: 0.2px;
            box-sizing: border-box;
        }
        .btn-proof {
            display: inline-block;
            color: #60a5fa !important;
            text-decoration: underline;
            font-weight: 600;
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
                <span class="badge-pending">VERIFIKASI DIPERLUKAN</span>
                <h1>Permintaan Langganan Baru</h1>
            </div>

            <p>Halo Admin, terdapat bukti transfer baru yang dikirimkan oleh pengguna di platform <strong>Research Avenir</strong>. Mohon lakukan verifikasi pembayaran berikut:</p>

            <table class="details-table">
                <tr>
                    <td class="details-label">Nama Pengguna</td>
                    <td class="details-val">{{ $userNama }}</td>
                </tr>
                <tr>
                    <td class="details-label">Email</td>
                    <td class="details-val">{{ $userEmail }}</td>
                </tr>
                <tr>
                    <td class="details-label">Paket</td>
                    <td class="details-val">{{ $packageName }}</td>
                </tr>
                <tr>
                    <td class="details-label">Nominal Transfer</td>
                    <td class="details-val details-val-highlight">{{ $nominalFormatted }}</td>
                </tr>
                <tr>
                    <td class="details-label">Waktu Kirim</td>
                    <td class="details-val">{{ $submittedAt }}</td>
                </tr>
                <tr>
                    <td class="details-label">Bukti Transfer</td>
                    <td class="details-val">
                        <a href="{{ $buktiUrl }}" target="_blank" class="btn-proof">Lihat Bukti Transfer &rarr;</a>
                    </td>
                </tr>
            </table>

            <div class="btn-container">
                <a href="{{ $verifyUrl }}" target="_blank" class="btn">Proses Verifikasi di Admin Panel &rarr;</a>
            </div>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} Research Avenir. System Notification Email.
        </div>
    </div>
</body>
</html>
