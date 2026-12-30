<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TerminalAssetController extends Controller
{
    /** Data berbayar: tidak boleh tersimpan di browser. */
    public function data(Request $request): BinaryFileResponse
    {
        return $this->serve($this->padat($request, storage_path('app/terminal/avenir-terminal-data.js')), 'text/javascript');
    }

    /** Kode program, bukan data: boleh tersimpan di browser, tetapi hak aksesnya tetap diperiksa tiap kali dan isinya hanya dikirim kalau berubah. */
    public function engine(Request $request): BinaryFileResponse
    {
        $asal = resource_path('js/terminal/avenir-terminal-engine.js');
        $response = $this->serve($this->padat($request, $asal), 'text/javascript');
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->setEtag(filemtime($asal).'-'.filesize($asal), true);
        $response->isNotModified($request);

        return $response;
    }

    /** Daftar sinyal semua emiten untuk menu Algo dan Pola, hasil terminal:sinyal. */
    public function sinyal(): BinaryFileResponse
    {
        return $this->serve(\App\Console\Commands\SinyalTerminalCommand::hasil(), 'application/json');
    }

    public function ticker(string $code): BinaryFileResponse
    {
        return $this->serve(storage_path('app/terminal/terminal-data/'.$code.'.json'), 'application/json');
    }

    private function serve(string $path, string $type): BinaryFileResponse
    {
        abort_unless(is_file($path) && realpath($path) === $path, 404);

        return response()->file($path, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ] + (str_ends_with($path, '.gz') ? ['Content-Encoding' => 'gzip'] : []) + (str_ends_with($path, '.json') ? [] : ['Vary' => 'Accept-Encoding']));
    }

    /**
     * Salinan gzip di storage privat, dibuat sekali tiap berkas asalnya berubah. Browser yang tidak menerima gzip, atau salinan
     * yang gagal dibuat, mendapat berkas asalnya.
     */
    private function padat(Request $request, string $asal): string
    {
        if (! is_file($asal) || ! in_array('gzip', $request->getEncodings(), true)) {
            return $asal;
        }
        $folder = storage_path('framework/cache/terminal');
        $gz = $folder.'/'.basename($asal).'.gz';
        clearstatcache();
        if (is_file($gz) && filemtime($gz) === filemtime($asal)) {
            return $gz;
        }
        $sementara = $gz.'.'.bin2hex(random_bytes(6));
        $waktu = filemtime($asal);
        $jadi = (is_dir($folder) || @mkdir($folder, 0775, true) || is_dir($folder))
            && @copy($asal, 'compress.zlib://'.$sementara)
            && @touch($sementara, $waktu)
            && @rename($sementara, $gz);
        clearstatcache();
        if (! $jadi) {
            @unlink($sementara);
        }

        return $jadi ? $gz : $asal;
    }
}