<?php

/*
|--------------------------------------------------------------------------
| My Avenir: ruang kerja pribadi dengan satu agent per akun
|--------------------------------------------------------------------------
| Di Live cuma akun admin yang bisa membukanya, yang lain mendapat 404. Dijawab AI lewat OpenRouter kalau kuncinya sudah diisi, selain itu dijawab
| aturan tetap. Semua datanya dari basis data dan penyimpanan situs ini sendiri. Emiten contoh DEMO tidak ada di sini.
*/
return [
    // MY_AVENIR_AKTIF=false menutupnya untuk semua, termasuk admin
    'aktif' => filter_var(env('MY_AVENIR_AKTIF', true), FILTER_VALIDATE_BOOLEAN),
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

    // Training Studio di dashboard admin. Kunci jawaban dan kasus contoh di Live tertutup sampai dibuka, soal dan peran sudah bisa disiapkan.
    'studio_kunci' => filter_var(env('MY_AVENIR_STUDIO_KUNCI', false), FILTER_VALIDATE_BOOLEAN),
    'studio_contoh' => filter_var(env('MY_AVENIR_STUDIO_CONTOH', false), FILTER_VALIDATE_BOOLEAN),
];
