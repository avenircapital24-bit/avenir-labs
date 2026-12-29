<?php

/*
|--------------------------------------------------------------------------
| My Avenir: ruang kerja pribadi dengan satu agent per akun
|--------------------------------------------------------------------------
| Jawabannya aturan tetap, dan tidak ada panggilan ke penyedia AI, suara, atau data mana pun. Yang boleh membuka cuma admin dan tim internal.
| Admin membaca data Avenir yang sudah ada di basis data. Tim internal masih memakai emiten contoh DEMO yang angkanya karangan.
*/
return [
    // Kosong: cuma terbuka di Demo. true atau false memaksa. Di Live tetap tertutup selama MY_AVENIR_AKTIF tidak diisi.
    'aktif' => env('MY_AVENIR_AKTIF'),

    // false: admin kembali memakai emiten contoh, tanpa perlu memasang ulang
    'data_asli' => filter_var(env('MY_AVENIR_DATA_ASLI', true), FILTER_VALIDATE_BOOLEAN),
    'emiten_awal' => 'SIDO', // dibuka pertama kalau akunnya belum punya misi atau watchlist

    'maks_misi' => 5,       // misi yang belum selesai, per akun
    'maks_pesan' => 1000,   // huruf per pesan
    'pesan_tampil' => 60,
    'kejadian_tampil' => 40,
];
