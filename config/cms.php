<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dashboard dan editor admin yang baru
    |--------------------------------------------------------------------------
    | true  : /admin/dashboard memakai tampilan baru, tombol tambah dan ubah tulisan membuka /admin/tulis.
    | false : semuanya kembali ke tampilan lama tanpa perlu deploy ulang (php artisan config:clear).
    | Halaman admin lama yang sudah punya tampilan baru diarahkan ke sana. ?lama=1 di belakang alamat lamanya membuka yang lama,
    | misalnya /admin/dashboard-lama?lama=1 atau /admin/articles?lama=1.
    */
    'admin_baru' => (bool) env('ADMIN_CMS_BARU', true),

    // true  : honor mitra dihitung per tulisan menurut Pedoman Penilaian dan Honorarium (app/Services/Honor).
    // false : kembali ke pembagian budget bulanan menurut tayangan. Catatan keduanya tidak saling menghapus.
    'honor_pedoman' => (bool) env('ADMIN_CMS_HONOR_PEDOMAN', true),

    // Cara lama. Honor mitra bulan ini dan sesudahnya disetujui lewat dashboard. Bulan sebelumnya dibayar dengan cara lama, jadi tidak dimunculkan.
    'honor_mulai' => env('ADMIN_CMS_HONOR_MULAI', '2026-12'),

    // Data ringkasan yang berat (trafik setahun, kelengkapan emiten) disimpan sebentar supaya halaman cepat dibuka.
    'cache_menit' => (int) env('ADMIN_CMS_CACHE_MENIT', 10),
];
