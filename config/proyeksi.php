<?php

/*
|--------------------------------------------------------------------------
| Agent proyeksi harga (Terminal, menu Technical & Risk)
|--------------------------------------------------------------------------
| Nyala atau mati, model, cakupan, dan batas biayanya diatur admin di /admin, menu AI Usage & Logs, bagian Proyeksi harga.
| Mati dari awal, karena tiap proyeksi berbayar dan teks tesisnya dikirim ke penyedia model lewat OpenRouter.
| Kunci API-nya memakai yang sudah ada: setelan openrouter_api_key, atau OPENROUTER_API_KEY di server.
*/
return [
    // Sesi bursa ke depan
    'horizon' => [1, 5, 20],

    // Model yang boleh dipilih. Harga US$ per 1 juta token, dibaca di openrouter.ai 26 Desember 2026.
    // Penyedia yang harganya lebih dari dua kali angka ini ditolak, jadi biaya satu proyeksi selalu ada batas atasnya.
    'model' => [
        'deepseek/deepseek-v4.1-flash-1214' => ['nama' => 'DeepSeek V4.1 Flash', 'masuk' => 0.02, 'keluar' => 0.10],
        'anthropic/claude-haiku-5.5' => ['nama' => 'Claude Haiku 5.5', 'masuk' => 0.10, 'keluar' => 0.50],
        'openai/gpt-6-luna' => ['nama' => 'GPT-6 Luna', 'masuk' => 0.10, 'keluar' => 0.50],
        'google/gemini-3.8-flash' => ['nama' => 'Gemini 3.8 Flash', 'masuk' => 0.75, 'keluar' => 3.75],
        'anthropic/claude-sonnet-5.6' => ['nama' => 'Claude Sonnet 5.6', 'masuk' => 2.00, 'keluar' => 10.00],
    ],
    'harga_dibaca' => '2026-12-26',

    // Isi awal setelan admin
    'bawaan' => ['aktif' => false, 'cakupan' => 'manual', 'model' => 'anthropic/claude-haiku-5.5', 'batas_bulan' => 10, 'batas_hari' => 150, 'teks_premium' => false],

    'maks_token_keluar' => 4000,
    'maks_menit' => 40, // sekali jalan. Sisanya diteruskan putaran berikutnya.

    // Emiten yang terlalu sepi tidak diproyeksikan
    'min_sesi' => 60,
    // Unggahan yang tidak membawa kolom tertinggi dan terendah disimpan sebagai candle tanpa sumbu, yang membuat ATR dan levelnya terlalu sempit.
    // rusak: hari yang hampir semua emitennya begitu, berarti unggahannya. emiten: cuma saham itu yang begitu, berarti memang jarang bergerak dalam sehari.
    // Lewat dari porsi ini, emitennya tidak diproyeksikan.
    'maks_tanpa_rentang' => ['rusak' => 0.4, 'emiten' => 0.7],
    'min_nilai_harian' => 1_000_000_000,
    'min_emiten_aktif' => (int) env('PROYEKSI_MIN_EMITEN_AKTIF', 50),

    // Angka rekam jejak baru disebut cukup sesudah sebanyak ini proyeksi yang dinilai
    'min_dinilai' => 30,

    // Auto rejection papan Utama, Pengembangan, dan Ekonomi Baru. ARB 7% berlaku sampai 30 Juni 2027 (SK Direksi BEI Kep-00186/BEI/12-2026).
    // Sesudah tanggal itu admin diingatkan untuk mencocokkannya lagi.
    // Papan Pemantauan Khusus dan Akselerasi tidak diproyeksikan.
    'arb_persen' => (float) env('PROYEKSI_ARB_PERSEN', 7),
    // Emiten yang papannya tidak tercatat bisa saja ada di papan khusus, jadi batas naiknya dipakai yang lebih ketat
    'ara_papan_tak_diketahui' => 10,
    'aturan_sampai' => env('PROYEKSI_ATURAN_SAMPAI', '2027-06-30'),
];
