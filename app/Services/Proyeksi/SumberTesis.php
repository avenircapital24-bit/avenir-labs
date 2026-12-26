<?php

namespace App\Services\Proyeksi;

use App\Models\Article;
use App\Models\Research;
use App\Services\Honor\Samaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tesis Avenir untuk satu emiten: riset dan artikel yang sudah tayang, paling lama setahun.
 * Isi PDF tidak dibaca. Tulisan premium cuma dikirim judul dan ringkasan publiknya, kecuali admin menyalakan pengiriman teks lengkap.
 */
class SumberTesis
{
    private const MAKS_TULISAN = 3;

    private const MAKS_HURUF = 5000;

    private const HARI = 365;

    private function riset(): Builder
    {
        return Research::query()->tayang()->whereRaw('COALESCE(first_published_at, created_at) >= ?', [now()->subDays(self::HARI)->toDateTimeString()])->whereRaw('COALESCE(first_published_at, created_at) <= ?', [now()->toDateTimeString()]);
    }

    private function artikel(): Builder
    {
        return Article::query()->where('status', 'published')->whereBetween('published_at', [now()->subDays(self::HARI), now()]);
    }

    /** Artikel lama belum punya emiten utama. Yang dipakai cuma artikel yang ditandai satu emiten saja. */
    private function satuEmiten()
    {
        return DB::table('article_ticker as x')->join('tickers as t', 't.id', '=', 'x.ticker_id')->groupBy('x.article_id')->havingRaw('COUNT(*) = 1')->selectRaw('x.article_id, MIN(t.symbol) as kode');
    }

    /** @return list<string> */
    public function emiten(): array
    {
        $a = $this->artikel()->leftJoinSub($this->satuEmiten(), 's', 's.article_id', '=', 'articles.id')->selectRaw("COALESCE(NULLIF(articles.primary_ticker, ''), s.kode) as kode")->pluck('kode');

        return $a->merge($this->riset()->pluck('ticker'))->filter()->map(fn ($k) => preg_replace('/\.JK$/', '', strtoupper(trim($k))))->unique()->values()->all();
    }

    /** @return list<array{id: string, judul: string, url: string, tanggal: string, teks: string, lengkap: bool}> terbaru lebih dulu */
    public function untuk(string $kode, bool $premium): array
    {
        $riset = $this->riset()->with('author:id,name')->whereRaw('UPPER(ticker) = ?', [$kode])->orderByRaw('COALESCE(first_published_at, created_at) DESC')->limit(self::MAKS_TULISAN)->get()
            ->map(fn ($r) => $this->tulisan('r', $r, $r->first_published_at ?? $r->created_at, (string) $r->subtitle, ! $r->is_premium || $premium, route('katalog.detail', ['slug' => $r->slug])));
        $artikel = $this->artikel()->with('author:id,name')
            ->where(fn ($q) => $q->whereRaw('UPPER(primary_ticker) = ?', [$kode])->orWhere(fn ($w) => $w->where(fn ($e) => $e->whereNull('primary_ticker')->orWhere('primary_ticker', ''))->whereIn('id', DB::query()->fromSub($this->satuEmiten(), 's')->where('s.kode', $kode)->select('s.article_id'))))
            ->orderByDesc('published_at')->limit(self::MAKS_TULISAN)->get()
            ->map(fn ($a) => $this->tulisan('a', $a, $a->published_at, (string) $a->excerpt, ! $a->is_paid || $premium, route('artikel.detail', ['slug' => $a->slug])));

        // Riset didahulukan, artikel mengisi sisanya
        return collect($riset)->concat($artikel)->filter()->take(self::MAKS_TULISAN)->sortByDesc('tanggal')->values()->all();
    }

    private function tulisan(string $jenis, Article|Research $x, $kapan, string $ringkas, bool $lengkap, string $url): ?array
    {
        $isi = 'Judul: '.$x->title."\n".$this->teks($ringkas);
        if ($lengkap) {
            [$html, $sembunyi] = Samaran::pisahkan((string) $x->content);
            if ($sembunyi !== '' && Samaran::perintah($sembunyi)) {
                return null;
            }
            $isi .= "\n".$this->teks($html);
        }
        [$isi, $aneh] = Samaran::bersihkan($isi);
        // Tulisan yang memuat kalimat pengatur AI tidak dipakai sama sekali
        if ($aneh || Samaran::perintah($isi)) {
            return null;
        }
        $isi = Samaran::samarkan($isi, ['nama' => [$x->getRelationValue('author')?->name, $jenis === 'a' && is_string($x->getAttributes()['author'] ?? null) ? $x->getAttributes()['author'] : null]]);

        return ['id' => $jenis.$x->id, 'judul' => (string) $x->title, 'url' => parse_url($url, PHP_URL_PATH) ?: '/', 'tanggal' => Carbon::parse($kapan)->toDateString(), 'teks' => trim(mb_substr($isi, 0, self::MAKS_HURUF)), 'lengkap' => $lengkap];
    }

    private function teks(string $html): string
    {
        $html = preg_replace(['~</t[dh]>~i', '~<br\s*/?>|</(p|h[1-6]|li|tr|div|blockquote|figcaption)>~i'], [' | ', "\n"], $html) ?? '';

        return trim(preg_replace(['/[ \t\x{00A0}]+/u', '/\n\s*\n+/u'], [' ', "\n"], html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }
}
