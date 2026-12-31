<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

class ProductPageController extends Controller
{
    public const SLUGS = ['terminal', 'technical-labs', 'dashboard-makro', 'ownership-intelligence'];

    public function show(string $slug)
    {
        $products = [
            'terminal' => [
                'name' => 'Terminal',
                'heading' => 'Terminal saham Indonesia untuk membaca data emiten',
                'title' => 'Avenir Terminal | Data Saham, Fundamental dan Valuasi',
                'description' => 'Pelajari laporan keuangan historis, valuasi, grafik, arus transaksi dan data emiten BEI di Avenir Terminal.',
                'hero' => 'Mulai dari laporan keuangan, bandingkan valuasi dan baca arus transaksi dalam satu ruang kerja.',
                'function' => 'Terminal membantu membaca laporan historis emiten BEI, membandingkan indikator valuasi dan menempatkan grafik harga serta arus transaksi dalam konteks periode yang sama.',
                'method' => 'Bandingkan angka laporan keuangan dari periode yang konsisten, periksa satuan dan periode laporan, lalu telaah perubahan valuasi dan arus transaksi. Data historis memerlukan interpretasi, bukan instruksi transaksi.',
                'limitations' => 'Cakupan, kelengkapan dan frekuensi pembaruan berbeda menurut emiten dan sumber laporan. Halaman ini tidak menyajikan data premium atau kutipan harga langsung.',
            ],
            'technical-labs' => [
                'name' => 'Technical Labs',
                'heading' => 'Technical Labs untuk menguji strategi dan membaca pola harga',
                'title' => 'Technical Labs AvenirLabs | Analisis Teknikal dan Backtest Saham',
                'description' => 'Jelajahi indikator, pola grafik, uji historis strategi serta batas risiko pada saham Indonesia.',
                'hero' => 'Lihat bagaimana aturan teknikal bekerja dalam data historis dan kapan sebuah pola dinyatakan gagal.',
                'function' => 'Technical Labs membantu mempelajari indikator, pola harga dan metode pengujian historis pada saham Indonesia.',
                'method' => 'Dalam membaca hasil pengujian, perhatikan periode data, aturan masuk dan keluar, jumlah observasi, biaya transaksi serta batas kegagalan pola. Hasil yang gagal tetap penting untuk menilai metodologi.',
                'limitations' => 'Cakupan bergantung pada ketersediaan data dan pengaturan pengujian. Hasil historis tidak menjamin hasil mendatang; halaman ini tidak menyediakan rekomendasi transaksi.',
            ],
            'dashboard-makro' => [
                'name' => 'Dashboard Makro',
                'heading' => 'Dashboard Makro untuk membaca ekonomi dan pasar',
                'title' => 'Dashboard Makro AvenirLabs | Indikator Ekonomi Indonesia dan Global',
                'description' => 'Pantau inflasi, suku bunga, kurs, obligasi dan indikator makro yang tersedia beserta periode datanya.',
                'hero' => 'Hubungkan pergerakan ekonomi domestik dan global dengan konteks pasar saham Indonesia.',
                'function' => 'Dashboard Makro membantu membaca indikator ekonomi seperti inflasi, suku bunga, kurs dan obligasi domestik maupun global.',
                'method' => 'Gunakan periode observasi, sumber resmi, dan tanggal publikasi masing-masing seri untuk membedakan perubahan ekonomi dari perubahan jadwal rilis. Perbandingan antarnegara memerlukan satuan dan periode yang sesuai.',
                'limitations' => 'Frekuensi dan kelengkapan bergantung pada setiap seri. Data bulanan tidak diperbarui setiap hari dan halaman ini tidak menjanjikan data intraday atau waktu nyata.',
            ],
            'ownership-intelligence' => [
                'name' => 'Ownership Intelligence',
                'heading' => 'Peta kepemilikan saham dan pengendali emiten BEI',
                'title' => 'Ownership Intelligence | Peta Pemegang Saham dan Pengendali Emiten',
                'description' => 'Telusuri pemegang saham, struktur pengendali dan perubahan kepemilikan emiten berbasis dokumen publik yang tersedia.',
                'hero' => 'Pahami siapa yang berada di balik emiten, bagaimana struktur kepemilikannya terbentuk, serta perubahan yang tercatat dari periode ke periode.',
                'function' => 'Ownership Intelligence membantu menelusuri struktur pemegang saham, pengendali dan perubahan kepemilikan berdasarkan dokumen publik yang tersedia.',
                'method' => 'Baca tanggal dokumen, lingkup kepemilikan langsung atau tidak langsung, dan keterbukaan informasi yang menjadi dasar pemetaan. Ambang pelaporan kepemilikan bukan ukuran free float.',
                'limitations' => 'Cakupan mengikuti kelengkapan dokumen publik dan periode yang tersedia. Data yang belum tersedia tidak berarti tidak ada kepemilikan; halaman ini tidak membuka dataset premium.',
            ],
        ];

        abort_unless(isset($products[$slug]), 404);
        $product = $products[$slug];
        $canonical = 'https://researchavenir.com/produk/' . $slug;

        return Inertia::render('Produk/Show', [
            'product' => $product,
            'meta' => [
                'title' => $product['title'],
                'description' => $product['description'],
                'canonical' => $canonical,
                'og_title' => $product['title'],
                'og_description' => $product['description'],
                'type' => 'website',
            ],
        ]);
    }
}
