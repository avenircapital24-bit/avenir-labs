<?php

namespace App\Http\Controllers\Admin\Cms;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Dipakai TindakanController dan modul menu: memanggil alur di controller lama, dan memeriksa isian dengan pesan yang seragam.
 */
trait PakaiLama
{
    /**
     * Memanggil controller lama dengan permintaan tersendiri, lalu membaca pesan berhasil atau gagalnya.
     * Jawaban JSON dikembalikan sebagai array. Kegagalan, lewat sesi maupun JSON, jadi Tolak.
     */
    protected function lama(string $kelas, string $metode, array $data = [], array $param = [], array $files = [], string $http = 'POST'): array
    {
        $asal = request();
        $r = Request::create($asal->getPathInfo(), $http, $data, [], $files, ['REMOTE_ADDR' => $asal->ip(), 'HTTP_ACCEPT' => $asal->header('Accept')]);
        $r->setLaravelSession($asal->session());
        $r->setUserResolver($asal->getUserResolver());
        $r->setRouteResolver($asal->getRouteResolver());
        $jawab = app()->call([app($kelas), $metode], $param + ['request' => $r]);
        $s = $asal->session();
        $galat = $s->pull('error');
        $bag = $s->pull('errors');
        $galat = $galat ?: ($bag ? $bag->first() : null);
        $pesan = $s->pull('success') ?: $s->pull('info');
        $s->forget(['success', 'info', '_flash.new', '_flash.old']);
        $isi = $jawab instanceof JsonResponse ? (array) $jawab->getData(true) : [];
        if (! $galat && $jawab instanceof JsonResponse && ($jawab->getStatusCode() >= 400 || ($isi['success'] ?? null) === false || ($isi['ok'] ?? null) === false || ($isi['status'] ?? null) === 'error')) {
            $galat = $isi['message'] ?? $isi['error'] ?? 'Server belum bisa memprosesnya.';
        }
        if ($galat) {
            throw new Tolak(Str::limit(is_string($galat) ? $galat : json_encode($galat), 200));
        }

        return $isi + ['pesan' => $pesan];
    }

    protected function cek(Request $r, array $aturan, array $nama = []): array
    {
        return Validator::make($r->all(), $aturan, [
            'required' => ':attribute belum diisi.', 'email' => 'Alamat emailnya belum benar.', 'unique' => ':attribute ini sudah dipakai.', 'max' => ':attribute terlalu panjang atau terlalu besar.',
            'min' => ':attribute terlalu kecil atau terlalu pendek.', 'date_format' => 'Tanggalnya belum benar.', 'date' => 'Tanggalnya belum benar.', 'url' => 'Linknya harus diawali https://', 'in' => ':attribute nggak dikenal.', 'numeric' => ':attribute harus angka.', 'integer' => ':attribute harus bilangan bulat.', 'mimes' => 'Jenis filenya nggak didukung.', 'image' => 'Filenya harus gambar.', 'extensions' => 'Jenis filenya nggak didukung.', 'exists' => ':attribute nggak ketemu.',
        ], $nama)->validate();
    }
}
