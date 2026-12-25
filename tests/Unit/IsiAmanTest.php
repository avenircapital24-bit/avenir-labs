<?php

namespace Tests\Unit;

use App\Services\Mitra\IsiAman;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsiAmanTest extends TestCase
{
    public static function utuh(): array
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20"><defs><linearGradient id="g1" x1="0" y1="0"><stop offset="0" stop-color="#fff"></stop></linearGradient></defs><g transform="translate(1 2)"><path d="M0 0L5 5" fill="url(#g1)" stroke-width="2"/><text x="1" y="2" text-anchor="middle" font-size="10">Q3 &amp; Q4</text><use href="#g1"></use></g></svg>';

        return array_map(fn ($h) => [$h], [
            'teks' => '<h2>Laba 3Q26</h2><p>Margin naik &lt;5% &amp; <strong>stabil</strong>,&nbsp;<em>ROE</em> 18,5%<br>baris dua</p><hr>',
            'tanda lebih besar' => '<p>a > b, 5 &gt; 3, R&D, AT&T</p>',
            'tabel' => '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse" class="t"><thead><tr><th scope="col" colspan="2">A</th></tr></thead><tbody><tr><td style="text-align:right">1</td><td rowspan="2">2</td></tr></tbody></table></div>',
            'gambar' => '<figure style="margin:20px 0;text-align:center"><img src="/storage/editor-images/a.webp" alt="Grafik &quot;laba&quot;" width="800" loading="lazy"><figcaption style="margin-top:6px">Sumber: IDX</figcaption></figure>',
            'gambar di dalam isi' => '<img src="data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3C%2Fsvg%3E" alt="x"><img src="data:image/png;base64,iVBORw0KGgo=" alt="">',
            'svg' => $svg,
            'link' => '<p><a href="https://idx.co.id/a?b=1&amp;c=2" target="_blank" rel="noopener">IDX</a> <a href="/katalog/a">a</a> <a href="#bagian">b</a> <a href="mailto:a@b.co">c</a></p>',
            'catatan kaki' => '<p>x<sup data-cat="k1" id="rujuk-1"><a href="#catatan-1">1</a></sup></p><section data-catatan="" style="margin-top:32px;font-size:calc(1em - 2px)"><hr><ol style="padding-left:20px"><li data-cat="k1" id="catatan-1">Sumber</li></ol></section>',
            'editor lama' => '<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>Satu</li></ol><p class="ql-align-justify"><span style="color: rgb(0, 0, 0); background-color: transparent;">x</span></p>',
            'gaya bergambar' => '<div style="background:url(&quot;/storage/a.webp&quot;) no-repeat;color:#fff">x</div>',
            'tanpa penutup' => '<ul><li>satu<li>dua</ul><p>tiga',
            'kosong' => '',
        ]);
    }

    #[DataProvider('utuh')]
    public function test_isi_dari_editor_tidak_berubah(string $h): void
    {
        $a = new IsiAman;
        $this->assertSame($h, $a->bersihkan($h));
        $this->assertFalse($a->berubah);
    }

    public static function dilepas(): array
    {
        return [
            ['<p>a</p><script>alert(1)</script><p>b</p>', '<p>a</p><p>b</p>'],
            ['<p>a</p><script>alert(1)', '<p>a</p>'],
            ['<style>p{color:red}</style><p>a</p>', '<p>a</p>'],
            ['<p>a</p><iframe src="https://contoh.test"></iframe>', '<p>a</p>'],
            ['<img src="x" onerror="alert(1)">', '<img src="x">'],
            ['<img src=x onerror=alert(1)//>', '<img src="x">'],
            ['<img/src="x"/onerror=alert(1)>', '<img src="x">'],
            ['<p ONCLICK="a()" class="b">c</p>', '<p class="b">c</p>'],
            ['<a href="javascript:alert(1)">a</a>', '<a>a</a>'],
            ['<a href=" JaVa&#x09;Script&colon;alert(1)">a</a>', '<a>a</a>'],
            ['<a href="&#106&#97vascript:alert(1)">a</a>', '<a>a</a>'],
            ['<a href="data:text/html,x">a</a>', '<a>a</a>'],
            ['<img src="data:text/html,x"><p>a</p>', '<p>a</p>'],
            ['<img src="javascript:x">', ''],
            ['<form action="/x"><input name="a"><button>b</button></form>', 'b'],
            ['<p>a<!-- b --><!-- c --!><img src="x"> d</p>', '<p>a<img src="x"> d</p>'],
            ['<!--><img src="x" onerror="a()">-->', '<img src="x">-->'],
            ['<svg><script>alert(1)</script><path d="M0 0"/></svg>', '<svg><path d="M0 0"/></svg>'],
            ['<svg><foreignObject><p>a</p></foreignObject><animate attributeName="href"/></svg>', '<svg>a</svg>'],
            ['<svg><use href="https://x.test/a.svg#b"></use><a xlink:href="javascript:a()"><text>t</text></a></svg>', '<svg><use></use><a><text>t</text></a></svg>'],
            ['<math><mtext><table><mglyph><style><img src=x onerror=a()></style></table></mtext></math>', '<table></table>'],
            ['<noscript><p title="</noscript><img src=x onerror=a()>"></noscript>b', '<img src="x">">b'],
            ['<p style="position:fixed;top:0;color:red">a</p>', '<p style="top:0;color:red">a</p>'],
            ['<p style="&#112;osition:fixed">a</p>', '<p>a</p>'],
            ['<p style="background:url(javascript:a())">a</p>', '<p>a</p>'],
            ['<p style="color:re\\64">a</p>', '<p>a</p>'],
            ['<p title="a>b<c">d</p>', '<p title="a&gt;b&lt;c">d</p>'],
            ["<p title='a\"onclick=\"b'>c</p>", '<p title="a&quot;onclick=&quot;b">c</p>'],
            ['<p data-do="tulisan.delete" data-sumber="1">a</p>', '<p data-sumber="1">a</p>'],
            ['<p>1 < 2</p><', '<p>1 &lt; 2</p>&lt;'],
            ['</div></div><p>a', '<p>a'],
            ['<div><p>a</div>', '<div><p>a</div>'],
            ["<scr\0ipt>a</scr\0ipt>b", 'b'],
            ['<a href="javascript&#00000000000058;alert(1)">a</a>', '<a>a</a>'],
            ['<a href="javascript&#x000000000003a;alert(1)">a</a>', '<a>a</a>'],
            ['<a href="&#0000000000000000106;avascript:alert(1)">a</a>', '<a>a</a>'],
            ['<svg><a xlink:href="javascript&#x00000000000000003A;a()"><text>t</text></a></svg>', '<svg><a><text>t</text></a></svg>'],
            ['<p style="posi&#0000000000116;ion:fixed">a</p>', '<p>a</p>'],
            ['<svg><rect fill="&#00000000117;rl(https://x.test/a)"/></svg>', '<svg><rect/></svg>'],
            ['<a class="fixed inset-0 z-50 md:sticky biru" href="/a">a</a>', '<a class="inset-0 z-50 biru" href="/a">a</a>'],
            ['<a class="&#102;ixed !fixed fixed-kolom">a</a>', '<a class="fixed-kolom">a</a>'],
        ];
    }

    #[DataProvider('dilepas')]
    public function test_yang_di_luar_daftar_dilepas(string $h, string $hasil): void
    {
        $a = new IsiAman;
        $this->assertSame($hasil, $a->bersihkan($h));
        $this->assertSame($hasil, $a->bersihkan($hasil), 'Diperiksa dua kali hasilnya sama');
    }

    /** Potongan acak digabung sembarang, lalu hasilnya dibaca lagi oleh parser lain: tidak boleh ada tag atau atribut di luar daftar */
    public function test_gabungan_acak_tidak_pernah_meninggalkan_yang_berjalan(): void
    {
        mt_srand(7);
        $bahan = ['<', '>', '/', '"', "'", '=', ' ', '<svg>', '</svg>', '<math>', '<style>', '</style>', '<script>', '</script>', '<!--', '-->', '--!>', '<![CDATA[', ']]>', '<p ', '<img ', '<a ', 'src=x', 'onerror=alert(1)', ' onload="a()"', 'href="javascript:a()"', '&lt;', '&quot;', '&#60;', 'title="', '<noscript>', '</noscript>', '<textarea>', '</textarea>', '<title>', '</title>', '<template>', '<table>', '<td>', "\0", "\n", "\t", 'teks', '<iframe srcdoc="', '<xmp>', '</p>', '<foreignObject>', '<desc>', '`', '<?', '</'];
        $a = new IsiAman;
        for ($i = 0; $i < 6000; $i++) {
            $h = '';
            for ($j = mt_rand(2, 14); $j > 0; $j--) {
                $h .= $bahan[mt_rand(0, count($bahan) - 1)];
            }
            $b = $a->bersihkan($h);
            $this->assertSame($b, $a->bersihkan($b), $h);
            $this->assertDoesNotMatchRegularExpression('~<(?!/?[a-z])|<[^>]*\son\w+\s*=(?=[^"]*(?:"[^"]*"[^"]*)*>)~i', $b, $h);
            if (trim($b) === '') {
                continue;
            }
            $d = new DOMDocument;
            @$d->loadHTML('<?xml encoding="utf-8"?><div>'.$b.'</div>');
            foreach ($d->getElementsByTagName('*') as $e) {
                $this->assertNotContains(strtolower($e->nodeName), ['script', 'style', 'iframe', 'noscript', 'textarea', 'title', 'template', 'math', 'foreignobject', 'xmp'], $h);
                foreach ($e->attributes as $x) {
                    $this->assertStringStartsNotWith('on', strtolower($x->nodeName), $h.' => '.$b);
                    $this->assertStringNotContainsStringIgnoringCase('javascript:', $x->nodeValue === 'x' ? '' : ($x->nodeName === 'title' ? '' : $x->nodeValue), $h);
                }
            }
        }
    }

    public static function ringkasan(): array
    {
        return [
            ['Saham <Rp100 yang masih murah', 'Saham < Rp100 yang masih murah'],
            ['PER <rata-rata sektor, layak beli?', 'PER < rata-rata sektor, layak beli?'],
            ['PBV <1x, ROE >15%, DER <= 0,5', 'PBV <1x, ROE >15%, DER <= 0,5'],
            ['Laba <b>naik</b> 12%<br>di 3Q26', 'Laba naik 12%di 3Q26'],
            ['<<b>img src=x onerror=alert(1)>', ''],
            ['<<script></script>img src=x onerror=alert(1)>', ''],
            ['<<x>svg/onload=alert(1)//', '<< x>svg/onload=alert(1)//'],
            ['<x onclick=alert(1)>a', '< x onclick=alert(1)>a'],
            ['<img src=x onerror=alert(1) ', '< img src=x onerror=alert(1) '],
            ['a<!-- b -->c<!--', 'ac< !--'],
        ];
    }

    #[DataProvider('ringkasan')]
    public function test_ringkasan_tidak_terpotong_dan_tidak_menyisakan_tag(string $s, string $hasil): void
    {
        $a = new IsiAman;
        $this->assertSame($hasil, $a->teks($s));
        $this->assertSame($hasil, $a->teks($hasil));
        $dalam = 'img src=x onerror=a()>';
        for ($i = 0; $i < 30; $i++) {
            $dalam = '<<b>'.$dalam;
        }
        $this->assertDoesNotMatchRegularExpression('~<[a-z/!?]~i', $a->teks($dalam));
    }

    public function test_tag_yang_sangat_banyak_tetap_cepat(): void
    {
        $a = new IsiAman;
        $mulai = microtime(true);
        $this->assertSame(str_repeat('<b>', 60000).str_repeat('</b>', 60000), $a->bersihkan(str_repeat('<b>', 60000)));
        $a->bersihkan(str_repeat('<b></i>', 60000));
        $a->bersihkan(str_repeat('<svg><g>', 30000));
        foreach (['<<b>', '<script>', '<style></script>', '<b ', '<!--', '<script '] as $x) {
            $a->teks(str_repeat($x, 60000));
        }
        $this->assertLessThan(5, microtime(true) - $mulai);
    }

    public function test_judul_dan_ringkasan_jadi_teks_biasa(): void
    {
        $d = (new IsiAman)->tulisan(['title' => 'P/E < 10x & PBV > 1', 'excerpt' => 'a<b>b</b><script>c</script> 5 < 6', 'subtitle' => null, 'content' => null]);
        $this->assertSame(['title' => 'P/E < 10x & PBV > 1', 'excerpt' => 'ab 5 < 6', 'subtitle' => null, 'content' => null], $d);
    }
}
