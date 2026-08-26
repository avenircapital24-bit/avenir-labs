<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan Review & Revisi Artikel</title>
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
        .badge-revision {
            display: inline-block;
            background-color: rgba(244, 63, 94, 0.15);
            color: #f43f5e;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 20px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            border: 1px solid rgba(244, 63, 94, 0.3);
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
        .reason-box {
            background-color: rgba(244, 63, 94, 0.1);
            border: 1px solid rgba(244, 63, 94, 0.25);
            border-radius: 12px;
            padding: 20px;
            margin: 24px 0;
        }
        .reason-title {
            font-size: 12px;
            font-weight: 700;
            color: #f43f5e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        .reason-text {
            font-size: 14px;
            color: #f3f4f6;
            line-height: 1.6;
            margin: 0;
            white-space: pre-wrap;
        }
        .btn-action {
            display: block;
            width: 100%;
            text-align: center;
            background-color: #10b981;
            color: #ffffff !important;
            font-weight: 700;
            font-size: 15px;
            padding: 14px 0;
            border-radius: 10px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.3);
            margin-top: 28px;
            margin-bottom: 16px;
        }
        .footer {
            text-align: center;
            margin-top: 32px;
            font-size: 12px;
            color: #4b5563;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header-title">
                <span class="badge-revision">Perlu Revisi</span>
                <h1>Catatan Review Artikel Riset</h1>
            </div>

            <p>Halo <strong>{{ $mitraName }}</strong>,</p>

            <p>Tim Internal Avenir telah melakukan peninjauan (*review*) pada pengajuan artikel Anda:</p>

            <div style="background-color: #0b0f19; border: 1px solid #1f2937; border-radius: 10px; padding: 16px; margin-bottom: 20px;">
                <div style="font-size: 12px; color: #6b7280; text-transform: uppercase; font-weight: 600; margin-bottom: 4px;">Judul Artikel</div>
                <div style="font-size: 16px; font-weight: 700; color: #ffffff;">{{ $articleTitle }}</div>
            </div>

            <div class="reason-box">
                <div class="reason-title">⚠️ Catatan Revisi dari Tim Internal:</div>
                <div class="reason-text">{{ $rejectionReason }}</div>
            </div>

            <p>Silakan klik tombol di bawah ini untuk membuka halaman editor, melakukan perbaikan sesuai catatan di atas, dan mengajukan kembali artikel Anda:</p>

            <a href="{{ $editUrl }}" class="btn-action">Perbaiki & Edit Artikel Sekarang &rarr;</a>

            <div class="footer">
                &copy; {{ date('Y') }} Avenir Research Equity. Email otomatis dari Sistem Avenir.
            </div>
        </div>
    </div>
</body>
</html>
