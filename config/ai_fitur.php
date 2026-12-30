<?php

/*
|--------------------------------------------------------------------------
| Fitur yang memakai kunci OpenRouter
|--------------------------------------------------------------------------
| Model dan saklarnya dipilih admin di /admin, Web Settings, bagian Model AI, dan disimpan di setelan ai_fitur.
| syarat: alat = bisa memanggil alat, json = bisa menjawab JSON, data = ada penyedia yang tidak menyimpan isi permintaan.
*/
return [
    'fitur' => [
        'my_avenir' => ['nama' => 'My Avenir', 'ket' => 'Jawaban agent buat admin', 'syarat' => ['alat', 'data'], 'nyala' => true],
        // Mati sampai dinyalakan admin, karena briefnya langsung terbit tanpa ditinjau. Situs yang sudah memakainya dinyalakan migrasinya.
        'desk_brief' => ['nama' => 'Desk Brief', 'ket' => 'Narasi dan saham pilihan di brief harian. Briefnya langsung terbit tanpa ditinjau', 'syarat' => ['json'], 'nyala' => false],
        'profil_emiten' => ['nama' => 'Profil emiten', 'ket' => 'Mengisi form profil dari PDF, dijalankan admin', 'syarat' => ['json'], 'nyala' => true],
        'proyeksi' => ['nama' => 'Proyeksi harga', 'ket' => 'Arah harga di Terminal, menu Technical & Risk', 'syarat' => ['json'], 'nyala' => false],
    ],

    // Ditandai "Disarankan" di daftar model
    'saran' => ['anthropic/claude-haiku-5.5', 'openai/gpt-6-luna', 'google/gemini-3.8-flash', 'anthropic/claude-sonnet-5.6'],

    // Daftar model diambil lagi dari OpenRouter kalau umurnya lewat dari ini
    'daftar_jam' => 24,
];
