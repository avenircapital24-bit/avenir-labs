<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dashboard dan editor admin yang baru
    |--------------------------------------------------------------------------
    | true  : /admin/dashboard memakai tampilan baru, tombol tambah dan ubah tulisan membuka /admin/tulis.
    | false : semuanya kembali ke tampilan lama tanpa perlu deploy ulang (php artisan config:clear).
    | Tampilan lama tetap bisa dibuka lewat /admin/dashboard-lama dan ?lama=1 di halaman tambah atau ubah.
    */
    'admin_baru' => (bool) env('ADMIN_CMS_BARU', true),

    // Data ringkasan yang berat (trafik setahun, kelengkapan emiten) disimpan sebentar supaya halaman cepat dibuka.
    'cache_menit' => (int) env('ADMIN_CMS_CACHE_MENIT', 10),
];
