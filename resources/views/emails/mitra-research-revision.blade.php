<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan Revisi Katalog Riset</title>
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
        .revision-box {
            background-color: rgba(244, 63, 94, 0.08);
            border: 1px solid rgba(244, 63, 94, 0.3);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 28px;
            color: #fecdd3;
            font-size: 14px;
            line-height: 1.6;
        }
        .btn-container {
            text-align: center;
            margin: 32px 0 16px 0;
        }
        .btn {
            display: inline-block;
            background-color: #f43f5e;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 15px;
            padding: 14px 36px;
            border-radius: 10px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(244, 63, 94, 0.35);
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
                <span class="badge-revision">Perlu Revisi</span>
                <h1>Catatan Revisi Katalog Riset</h1>
            </div>

            <p>Halo <strong>{{ $mitraName }}</strong>,</p>
            <p>Tim Internal Research Avenir telah meninjau pengajuan Katalog Riset Anda yang berjudul <strong>"{{ $researchTitle }}"</strong>. Terdapat beberapa poin catatan revisi yang perlu diperbaiki sebelum disetujui:</p>

            <div class="revision-box">
                <strong style="display: block; margin-bottom: 8px; color: #f43f5e;">⚠️ Catatan Revisi dari Tim Internal:</strong>
                {{ $rejectionReason }}
            </div>

            <div class="btn-container">
                <a href="{{ $editUrl }}" class="btn" target="_blank">Edit & Perbaiki Katalog Riset</a>
            </div>

            <p style="text-align: center; font-size: 13px; color: #6b7280; margin-top: 20px;">
                Silakan lakukan perbaikan melalui tombol di atas lalu ajukan kembali untuk approval.
            </p>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} Research Avenir. Notifikasi Sistem Mitra.
        </div>
    </div>
</body>
</html>
