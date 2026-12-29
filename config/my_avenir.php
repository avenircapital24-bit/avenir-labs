<?php

/*
|--------------------------------------------------------------------------
| My Avenir: ruang kerja pribadi dengan satu agent per akun
|--------------------------------------------------------------------------
| Tahap kerangka. Datanya karangan (emiten DEMO), jawabannya aturan tetap, dan tidak ada panggilan ke penyedia AI, suara, atau data mana pun.
| Yang boleh membuka cuma admin dan tim internal.
*/
return [
    // Kosong: cuma terbuka di Demo. true atau false memaksa. Di Live tetap tertutup selama MY_AVENIR_AKTIF tidak diisi.
    'aktif' => env('MY_AVENIR_AKTIF'),

    'maks_misi' => 5,       // misi yang belum selesai, per akun
    'maks_pesan' => 1000,   // huruf per pesan
    'pesan_tampil' => 60,
    'kejadian_tampil' => 40,
];
