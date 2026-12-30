<?php

namespace App\Services\MyAvenir;

use App\Http\Controllers\Api\AvenirTerminalContentController;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Riset dan artikel Avenir yang sudah terbit untuk satu emiten, dari pembaca yang sama dengan Terminal. Isi lengkapnya tidak diambil: dibuka di halamannya
 * sendiri, yang memeriksa hak akses lagi. Ringkasan tulisan premium cuma ikut kalau akunnya berhak. Rekomendasi dan harga target penulis tidak diteruskan.
 */
class DataRiset
{
    public const SUMBER = 'Riset dan artikel Avenir';

    /** Banyaknya tulisan per jenis yang paling jauh dikirim pembaca Terminal */
    public const MAKS = 24;

    /** Fitur paket yang membuka tiap jenis tulisan, sama dengan yang diperiksa halamannya */
    private const HAK = ['research' => 'research_desk', 'article' => 'articles'];

    public function __construct(private AvenirTerminalContentController $terminal) {}

    /** @return array{kode: string, isi: list<array>, sumber: ?string, per: ?string, kosong: ?string} yang terbaru di depan */
    public function untuk(User $u, string $kode): array
    {
        try {
            $x = $this->terminal->show($kode)->getData(true);
        } catch (Throwable $e) {
            report($e);

            return ['kode' => $kode, 'isi' => [], 'sumber' => null, 'per' => null, 'kosong' => 'Bagian ini gagal dibaca. Coba lagi sebentar lagi.', 'gagal' => true];
        }
        $berhak = array_map(fn ($fitur) => self::berhak($u, $fitur), self::HAK);
        $isi = collect([...$x['researches'], ...$x['articles']])->sortByDesc('sort_ts')->map(function ($b) use ($berhak) {
            $terkunci = $b['is_premium'] && ! $berhak[$b['type']];
            $terbit = $b['sort_ts'] ? Carbon::createFromTimestamp($b['sort_ts'], config('app.timezone'))->toDateString() : null;

            return ['id' => $b['type'][0].$b['id'], 'jenis' => $b['type'] === 'research' ? 'Riset' : 'Artikel', 'judul' => $b['title'], 'ringkas' => $terkunci ? null : self::polos($b['subtitle']),
                'penulis' => $b['author'], 'terbit' => $terbit, 'tanggal' => $terbit ? DataAvenir::tanggal($terbit) : null,
                'alamat' => parse_url($b['url'], PHP_URL_PATH), 'premium' => $b['is_premium'], 'terkunci' => $terkunci];
        })->values()->all();

        return ['kode' => $kode, 'isi' => $isi, 'sumber' => $isi ? self::SUMBER : null, 'per' => $isi && $isi[0]['tanggal'] ? "terbaru {$isi[0]['tanggal']}" : null, 'kosong' => $isi ? null : 'Belum ada riset atau artikel Avenir yang terbit untuk emiten ini.'];
    }

    /** Masa coba tidak membuka semua tulisan premium di halamannya, jadi di sini dianggap belum berhak */
    private static function berhak(User $u, string $fitur): bool
    {
        return $u->hasAccessTo($fitur) && ($u->hasAnyRole(['admin', 'tim_internal']) || $u->activeSubscriptionPackageId() !== 'trial');
    }

    private static function polos(?string $t): ?string
    {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5)));

        return $t === '' ? null : (mb_strlen($t) > 220 ? rtrim(mb_substr($t, 0, 217)).'...' : $t);
    }
}
