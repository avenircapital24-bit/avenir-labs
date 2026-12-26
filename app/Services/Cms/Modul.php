<?php

namespace App\Services\Cms;

use App\Http\Controllers\Admin\Cms\PakaiLama;
use Illuminate\Http\Request;

/**
 * Satu menu dashboard dalam satu file: datanya di data(), tindakannya di metode yang disebut di AKSI.
 * Modul baru cukup didaftarkan di config('cms.modul'). Hak akses, pencatatan, pengaman kirim dua kali, dan pembatalan tetap di TindakanController.
 */
abstract class Modul
{
    use PakaiLama;

    /** Alamat menunya: /admin/cms/menu/{MENU} dan #kelola-{MENU} */
    public const MENU = '';

    /** Boleh dibuka tim internal, sama dengan hak akses di menu lama */
    public const TIM = true;

    /**
     * nama tindakan => [metode, boleh dibuka tim internal, bisa dibatalkan, di luar transaksi]
     * Yang mengirim email, memanggil layanan luar, atau memproses file besar memakai true di posisi keempat, dan tidak bisa dibatalkan.
     */
    public const AKSI = [];

    public Rekam $rekam;

    /** Tambahan jawaban buat layar */
    public array $balasan = [];

    /** Ditulis di log setelah pesannya, misalnya nomor barisnya. Jangan isi data pribadi. */
    public array $sasaran = [];

    /** true kalau cache publik perlu dikosongkan */
    public bool $segarkan = false;

    abstract public function data(Request $request): array;

    /** @return class-string<Modul>|null */
    public static function untukMenu(string $id): ?string
    {
        return collect(config('cms.modul'))->first(fn ($k) => $k::MENU === $id);
    }

    /** @return class-string<Modul> */
    public static function untukAksi(string $nama): string
    {
        return collect(config('cms.modul'))->first(fn ($k) => isset($k::AKSI[$nama])) ?? abort(404);
    }
}
