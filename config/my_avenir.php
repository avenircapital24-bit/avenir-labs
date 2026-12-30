<?php

/*
|--------------------------------------------------------------------------
| My Avenir: ruang kerja pribadi dengan satu agent per akun
|--------------------------------------------------------------------------
| Yang boleh membuka cuma admin dan tim internal. Admin dijawab AI lewat OpenRouter kalau kuncinya sudah diisi, selain itu dijawab aturan tetap.
| Admin membaca data Avenir yang sudah ada di basis data. Tim internal masih memakai emiten contoh DEMO yang angkanya karangan.
*/
return [
    // Kosong: cuma terbuka di Demo. true atau false memaksa. Di Live tetap tertutup selama MY_AVENIR_AKTIF tidak diisi.
    'aktif' => env('MY_AVENIR_AKTIF'),

    // false: admin kembali memakai emiten contoh, tanpa perlu memasang ulang
    'data_asli' => filter_var(env('MY_AVENIR_DATA_ASLI', true), FILTER_VALIDATE_BOOLEAN),
    'emiten_awal' => 'SIDO', // dibuka pertama kalau akunnya belum punya misi atau watchlist

    // Otak AI, khusus admin. Kuncinya setelan openrouter_api_key atau OPENROUTER_API_KEY. Mati nyalanya juga ada di halaman My Avenir.
    'ai' => [
        'aktif' => filter_var(env('MY_AVENIR_AI', true), FILTER_VALIDATE_BOOLEAN), // false: mati untuk semua, apa pun pilihan di halamannya
        'model' => 'anthropic/claude-haiku-5.5',
        'harga' => ['masuk' => 0.10, 'keluar' => 0.50], // US$ per 1 juta token, dibaca di openrouter.ai 30 Desember 2026. Penyedia di atas dua kali harga ini ditolak.
        'batas_bulan' => 10,  // US$ sebulan untuk semua admin
        'batas_hari' => 60,   // pertanyaan sehari untuk satu admin
        'maks_token' => 900,  // panjang satu jawaban
        'maks_putaran' => 5,  // panggilan ke model untuk satu pertanyaan
        'maks_detik' => 45,
        'riwayat' => 12,      // pesan terakhir yang ikut dikirim
    ],

    'maks_misi' => 5,       // misi yang belum selesai, per akun
    'maks_pesan' => 1000,   // huruf per pesan
    'pesan_tampil' => 60,
    'kejadian_tampil' => 40,
];
