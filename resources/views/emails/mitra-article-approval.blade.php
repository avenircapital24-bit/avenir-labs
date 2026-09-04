<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Approval Artikel Mitra</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #0b0f19;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #e2e8f0;
            -webkit-font-smoothing: antialiased;
        }
        .container {
            max-width: 580px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        .card {
            background-color: #111827;
            border: 1px solid #1f2937;
            border-radius: 16px;
            padding: 40px 36px;
            box-shadow: 0 12px 30px -10px rgba(0, 0, 0, 0.5);
        }
        .header-title {
            text-align: center;
            margin-bottom: 24px;
        }
        .badge-pending {
            display: inline-block;
            background-color: rgba(245, 158, 11, 0.15);
            color: #f59e0b;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 20px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            border: 1px solid rgba(245, 158, 11, 0.3);
            margin-bottom: 12px;
        }
        h1 {
            font-size: 22px;
            font-weight: 700;
            color: #ffffff;
            margin: 0;
            letter-spacing: -0.3px;
        }
        p {
            font-size: 15px;
            line-height: 1.65;
            color: #9ca3af;
            margin-bottom: 24px;
        }
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 28px;
            background-color: #1f2937;
            border-radius: 12px;
            overflow: hidden;
        }
        .details-table td {
            padding: 14px 18px;
            font-size: 14px;
            border-bottom: 1px solid #374151;
        }
        .details-table tr:last-child td {
            border-bottom: none;
        }
        .details-label {
            color: #9ca3af;
            font-weight: 500;
            width: 35%;
        }
        .details-val {
            color: #f3f4f6;
            font-weight: 600;
        }
        .details-val-highlight {
            color: #10b981;
            font-weight: 700;
            font-size: 15px;
        }
        .btn-container {
            text-align: center;
            margin: 32px 0 16px 0;
        }
        .btn {
            display: inline-block;
            background-color: #10b981;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 15px;
            padding: 14px 36px;
            border-radius: 10px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
        }
        .footer {
            text-align: center;
            margin-top: 32px;
            font-size: 13px;
            color: #6b7280;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header-title">
                <span class="badge-pending">Butuh Approval</span>
                <h1>Pengajuan Artikel Mitra</h1>
            </div>

            <p>Halo Tim Internal <strong>Research Avenir</strong>,</p>
            <p>Seorang Mitra telah membuat/mengajukan artikel baru yang membutuhkan review dan persetujuan (approval) sebelum dipublikasikan ke platform.</p>

            <table class="details-table">
                <tr>
                    <td class="details-label">Judul Artikel</td>
                    <td class="details-val details-val-highlight">{{ $articleTitle }}</td>
                </tr>
                <tr>
                    <td class="details-label">Penulis / Mitra</td>
                    <td class="details-val">{{ $mitraName }} ({{ $mitraEmail }})</td>
                </tr>
                <tr>
                    <td class="details-label">Kategori</td>
                    <td class="details-val">{{ $category }}</td>
                </tr>
                @if(!empty($excerpt))
                <tr>
                    <td class="details-label">Ringkasan</td>
                    <td class="details-val" style="font-weight: 400; font-style: italic;">"{{ Str::limit($excerpt, 150) }}"</td>
                </tr>
                @endif
                <tr>
                    <td class="details-label">Waktu Pengajuan</td>
                    <td class="details-val">{{ $submittedAt }}</td>
                </tr>
            </table>

            <div class="btn-container">
                <a href="{{ $reviewUrl }}" class="btn" target="_blank">Review & Approve Artikel</a>
            </div>

            <p style="text-align: center; font-size: 13px; color: #6b7280; margin-top: 20px;">
                Klik tombol di atas untuk membuka Panel Admin, melakukan peninjauan konten, dan mempublikasikannya.
            </p>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} Research Avenir. Notifikasi Sistem Internal.
        </div>
    </div>
</body>
</html>
