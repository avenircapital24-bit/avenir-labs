@php
    $component = $page['component'] ?? '';
    $props = $page['props'] ?? [];
@endphp

<div class="crawler-prerender-wrapper" style="max-width: 1080px; margin: 0 auto; padding: 32px 20px; font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; color: #cbd5e1; line-height: 1.7;">

@if($component === 'Produk/Show' && !empty($props['product']))
    @php $product = $props['product']; @endphp
    <article>
        <header>
            <p>AvenirLabs · {{ $product['name'] }}</p>
            <h1>{{ $product['heading'] }}</h1>
            <p>{{ $product['hero'] }}</p>
        </header>
        <section aria-labelledby="product-function">
            <h2 id="product-function">Fungsi dan metode</h2>
            <p>{{ $product['function'] }}</p>
            <p>{{ $product['method'] }}</p>
        </section>
        <section aria-labelledby="product-limits">
            <h2 id="product-limits">Cakupan dan batas data</h2>
            <p>{{ $product['limitations'] }}</p>
            <p>Informasi fitur per 31 Desember 2026.</p>
        </section>
        <a href="/">Kembali ke beranda AvenirLabs</a>
    </article>
@elseif(str_contains($component, 'ArtikelDetail') && !empty($props['article']))
    @php $article = $props['article']; @endphp
    <article itemscope itemtype="https://schema.org/Article">
        <header style="margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 20px;">
            <p style="font-size: 13px; color: #10b981; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 8px;">
                {{ $article['category'] ?? 'Jurnal & Analisis Ekuitas' }}
            </p>
            <h1 itemprop="headline" style="font-size: 32px; font-weight: 800; color: #f8fafc; line-height: 1.25; margin: 0 0 16px 0;">
                {{ $article['title'] ?? '' }}
            </h1>
            <div style="font-size: 13px; color: #94a3b8;">
                <span itemprop="author">Oleh {{ is_array($article['author'] ?? null) ? ($article['author']['name'] ?? 'Tim Avenir Research') : ($article['author'] ?? 'Tim Avenir Research') }}</span>
                <span> &bull; </span>
                <time itemprop="datePublished">{{ $article['published_at'] ?? date('d M Y') }}</time>
                @if(!empty($article['read_time']))
                    <span> &bull; {{ $article['read_time'] }} menit baca</span>
                @endif
            </div>
            @if(!empty($article['excerpt']))
                <p itemprop="description" style="font-size: 16px; color: #94a3b8; font-style: italic; margin-top: 14px; line-height: 1.6;">
                    {{ $article['excerpt'] }}
                </p>
            @endif
        </header>

        @if(!empty($article['cover_image']))
            <div style="margin-bottom: 28px;">
                <img itemprop="image" src="{{ $article['cover_image'] }}" alt="{{ $article['title'] ?? 'Cover' }}" style="width: 100%; max-height: 520px; object-fit: cover; border-radius: 8px;" />
            </div>
        @endif

        <div itemprop="articleBody" style="font-size: 16px; color: #e2e8f0; line-height: 1.8;">
            {!! $article['content'] ?? '' !!}
        </div>

        @if(!empty($props['relatedArticles']) && count($props['relatedArticles']) > 0)
            <aside style="margin-top: 48px; padding-top: 28px; border-top: 1px solid rgba(255,255,255,0.1);">
                <h3 style="font-size: 18px; color: #f8fafc; font-weight: 700; margin-bottom: 16px;">Artikel Terkait</h3>
                <ul style="list-style: none; padding: 0; margin: 0; display: grid; gap: 12px;">
                    @foreach($props['relatedArticles'] as $related)
                        <li>
                            <a href="/artikel/{{ $related['slug'] }}" style="color: #38bdf8; text-decoration: none; font-weight: 600;">
                                &rarr; {{ $related['title'] }}
                            </a>
                            @if(!empty($related['published_at']))
                                <span style="font-size: 12px; color: #64748b; margin-left: 8px;">({{ $related['published_at'] }})</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </aside>
        @endif
    </article>

@elseif(str_contains($component, 'NewsDetail') && !empty($props['news']))
    @php $news = $props['news']; @endphp
    <article itemscope itemtype="https://schema.org/NewsArticle">
        <header style="margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 20px;">
            <p style="font-size: 13px; color: #10b981; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 8px;">
                {{ $news['category'] ?? 'Berita Pasar' }}
            </p>
            <h1 itemprop="headline" style="font-size: 32px; font-weight: 800; color: #f8fafc; line-height: 1.25; margin: 0 0 16px 0;">
                {{ $news['title'] ?? '' }}
            </h1>
            <div style="font-size: 13px; color: #94a3b8;">
                <span itemprop="publisher">{{ $news['source'] ?? 'Avenir News Desk' }}</span>
                <span> &bull; </span>
                <time itemprop="datePublished">{{ $news['published_at'] ?? date('d M Y') }}</time>
                @if(!empty($news['author']))
                    <span> &bull; Oleh {{ is_array($news['author']) ? ($news['author']['name'] ?? 'Redaksi') : $news['author'] }}</span>
                @endif
            </div>
            @if(!empty($news['excerpt']))
                <p itemprop="description" style="font-size: 16px; color: #94a3b8; font-style: italic; margin-top: 14px; line-height: 1.6;">
                    {{ $news['excerpt'] }}
                </p>
            @endif
        </header>

        @if(!empty($news['cover_image']))
            <div style="margin-bottom: 28px;">
                <img itemprop="image" src="{{ $news['cover_image'] }}" alt="{{ $news['title'] ?? 'News Cover' }}" style="width: 100%; max-height: 520px; object-fit: cover; border-radius: 8px;" />
            </div>
        @endif

        <div itemprop="articleBody" style="font-size: 16px; color: #e2e8f0; line-height: 1.8;">
            {!! $news['content'] ?? '' !!}
        </div>

        @if(!empty($news['source']) && !empty($news['source_url']))
            <div style="margin-top: 24px; padding: 14px 18px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 6px; font-size: 13px; color: #94a3b8;">
                <span>Sumber Berita: <strong>{{ $news['source'] }}</strong>.</span>
                <span style="margin-left: 8px;">
                    <a href="{{ $news['source_url'] }}" target="_blank" rel="nofollow noopener noreferrer" style="color: #10b981; text-decoration: underline;">
                        Baca artikel lengkap di portal sumber &rarr;
                    </a>
                </span>
            </div>
        @endif
    </article>

@elseif(str_contains($component, 'KatalogDetail') && !empty($props['research']))
    @php $research = $props['research']; @endphp
    <article itemscope itemtype="https://schema.org/Report">
        <header style="margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 20px;">
            <p style="font-size: 13px; color: #10b981; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 8px;">
                Riset Ekuitas &bull; {{ $research['ticker'] ?? '' }} &bull; {{ $research['sector'] ?? 'Sektor' }}
            </p>
            <h1 itemprop="headline" style="font-size: 32px; font-weight: 800; color: #f8fafc; line-height: 1.25; margin: 0 0 16px 0;">
                {{ $research['title'] ?? '' }}
            </h1>
            <div style="font-size: 13px; color: #94a3b8; display: flex; flex-wrap: wrap; gap: 12px; align-items: center;">
                <span>Rekomendasi: <strong style="color: #10b981;">{{ strtoupper($research['recommendation'] ?? 'BUY') }}</strong></span>
                @if(!empty($research['target_price']))
                    <span>Target Harga: <strong style="color: #f8fafc;">{{ \App\Http\Controllers\HomeController::formatTargetPriceDisplay($research['target_price']) }}</strong></span>
                @endif
                <time itemprop="datePublished">{{ $research['date'] ?? date('d M Y') }}</time>
            </div>
            @if(!empty($research['subtitle']))
                <p itemprop="description" style="font-size: 16px; color: #94a3b8; font-style: italic; margin-top: 14px; line-height: 1.6;">
                    {{ $research['subtitle'] }}
                </p>
            @endif
        </header>

        <div itemprop="text" style="font-size: 16px; color: #e2e8f0; line-height: 1.8;">
            {!! $research['content'] ?? '' !!}
        </div>
    </article>

@elseif(str_contains($component, 'About') || str_contains($component, 'tentang'))
    <section>
        <h1 style="font-size: 36px; font-weight: 800; color: #f8fafc; margin-bottom: 16px;">Tentang Avenir Research</h1>
        <p style="font-size: 18px; color: #10b981; font-weight: 600; margin-bottom: 24px;">
            Bukti sebelum opini. Riset ekuitas independen dengan standar institusi untuk investor cerdas.
        </p>
        <p style="font-size: 16px; line-height: 1.8; color: #cbd5e1; margin-bottom: 20px;">
            Avenir Research adalah divisi riset independen PT Avenir Fortuna Corporindo yang berfokus pada pasar modal Indonesia. Kami membaca laporan keuangan, laporan tahunan, keterbukaan informasi, dan data pasar untuk memahami kualitas bisnis di balik pergerakan harga. Setiap publikasi disusun agar investor dapat melihat sumber, asumsi, dan alur analisis sebelum membentuk keputusan sendiri.
        </p>
        <h2 style="font-size: 24px; font-weight: 700; color: #f8fafc; margin-top: 32px; margin-bottom: 16px;">Prinsip Editorial Kami</h2>
        <ul style="line-height: 1.9; color: #cbd5e1;">
            <li><strong>Dokumen Primer:</strong> Analisis dimulai dari laporan yang diaudit, dokumen BEI, paparan publik, dan sumber resmi lain yang relevan.</li>
            <li><strong>Asumsi Terbuka:</strong> Dasar valuasi dan batas analisis dijelaskan agar pembaca dapat menilai kesimpulannya secara kritis.</li>
            <li><strong>Independen:</strong> Kami tidak menerima bayaran dari emiten yang diteliti. Temuan dan risiko disampaikan murni untuk kepentingan pembaca.</li>
            <li><strong>Bahasa yang Jelas:</strong> Kompleksitas dijelaskan dengan struktur yang rapi tanpa menyederhanakan fakta material.</li>
        </ul>
        <h2 style="font-size: 24px; font-weight: 700; color: #f8fafc; margin-top: 32px; margin-bottom: 16px;">Layanan &amp; Fitur Platform</h2>
        <ul style="line-height: 1.9; color: #cbd5e1;">
            <li><a href="/artikel" style="color: #38bdf8; text-decoration: none;"><strong>Artikel &amp; Analisis Tematik:</strong></a> Ulasan mendalam mengenai kebijakan moneter, fiskal, dan siklus industri.</li>
            <li><a href="/katalog" style="color: #38bdf8; text-decoration: none;"><strong>Katalog Riset Ekuitas:</strong></a> Laporan komprehensif emiten dengan valuasi DCF, pembanding industri, dan proyeksi laba.</li>
            <li><a href="/news" style="color: #38bdf8; text-decoration: none;"><strong>Berita Pasar Terkurasi:</strong></a> Rangkuman aksi korporasi dan keterbukaan informasi harian Bursa Efek Indonesia.</li>
        </ul>
    </section>

@elseif(str_contains($component, 'Contact') || str_contains($component, 'kontak'))
    <section>
        <h1 style="font-size: 36px; font-weight: 800; color: #f8fafc; margin-bottom: 16px;">Kontak Kami</h1>
        <p style="font-size: 16px; color: #94a3b8; margin-bottom: 24px;">
            Hubungi tim riset dan redaksi Avenir Research untuk pertanyaan riset, kerja sama, dan bantuan langganan.
        </p>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 24px; margin-bottom: 24px;">
            <h2 style="font-size: 20px; font-weight: 700; color: #f8fafc; margin-top: 0;">Saluran Komunikasi Resmi</h2>
            <p><strong>Perusahaan:</strong> PT Avenir Fortuna Corporindo</p>
            <p><strong>Email Redaksi:</strong> <a href="mailto:editorial@researchavenir.com" style="color: #10b981;">editorial@researchavenir.com</a></p>
            <p><strong>Email Administrasi &amp; Kemitraan:</strong> <a href="mailto:admin@researchavenir.com" style="color: #10b981;">admin@researchavenir.com</a></p>
            <p><strong>Lokasi:</strong> Jakarta, Indonesia</p>
            <p><strong>Jam Kerja:</strong> Senin &ndash; Jumat, 08.30 &ndash; 17.30 WIB</p>
        </div>
    </section>

@elseif(str_contains($component, 'Artikel') && !empty($props['articles']))
    <section>
        <h1 style="font-size: 32px; font-weight: 800; color: #f8fafc; margin-bottom: 12px;">Artikel &amp; Analisis Riset Pasar Modal</h1>
        <p style="font-size: 16px; color: #94a3b8; margin-bottom: 32px;">Publikasi analisis mendalam dari tim analis Avenir Research mengenai makroekonomi, kebijakan fiskal, dan strategi investasi ekuitas Indonesia.</p>
        <div style="display: grid; gap: 24px;">
            @foreach($props['articles'] as $art)
                <article style="border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 20px;">
                    <span style="font-size: 12px; color: #10b981; font-weight: 700; text-transform: uppercase;">{{ $art['category'] ?? 'Analisis' }}</span>
                    <h2 style="font-size: 22px; font-weight: 700; margin: 6px 0 10px 0;">
                        <a href="/artikel/{{ $art['slug'] }}" style="color: #f8fafc; text-decoration: none;">{{ $art['title'] }}</a>
                    </h2>
                    @if(!empty($art['excerpt']))
                        <p style="font-size: 14px; color: #94a3b8; line-height: 1.6; margin-bottom: 8px;">{{ $art['excerpt'] }}</p>
                    @endif
                    <div style="font-size: 12px; color: #64748b;">
                        <span>{{ $art['published_at'] ?? '' }}</span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

@elseif(str_contains($component, 'News') && !empty($props['newsList']))
    <section>
        <h1 style="font-size: 32px; font-weight: 800; color: #f8fafc; margin-bottom: 12px;">Berita Pasar Modal Indonesia</h1>
        <p style="font-size: 16px; color: #94a3b8; margin-bottom: 32px;">Informasi aktual pergerakan bursa, keterbukaan informasi emiten, dan ringkasan aksi korporasi BEI.</p>
        <div style="display: grid; gap: 20px;">
            @foreach($props['newsList'] as $item)
                <article style="border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 18px;">
                    <span style="font-size: 12px; color: #10b981; font-weight: 700;">{{ $item['category'] ?? 'Market' }}</span>
                    <h2 style="font-size: 20px; font-weight: 700; margin: 6px 0 8px 0;">
                        <a href="/news/{{ $item['slug'] }}" style="color: #f8fafc; text-decoration: none;">{{ $item['title'] }}</a>
                    </h2>
                    @if(!empty($item['excerpt']))
                        <p style="font-size: 14px; color: #94a3b8; line-height: 1.5; margin-bottom: 6px;">{{ $item['excerpt'] }}</p>
                    @endif
                    <div style="font-size: 12px; color: #64748b;">
                        <span>{{ $item['source'] ?? 'Avenir News Desk' }} &bull; {{ $item['published_at'] ?? '' }}</span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

@elseif(str_contains($component, 'Katalog') && !empty($props['researches']))
    <section>
        <h1 style="font-size: 32px; font-weight: 800; color: #f8fafc; margin-bottom: 12px;">Katalog Riset Emiten BEI</h1>
        <p style="font-size: 16px; color: #94a3b8; margin-bottom: 32px;">Koleksi laporan riset ekuitas independen dengan metodologi teruji, valuasi fundamental, dan proyeksi target harga.</p>
        <div style="display: grid; gap: 24px;">
            @foreach($props['researches'] as $res)
                <article style="border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 20px;">
                    <span style="font-size: 12px; color: #10b981; font-weight: 700; text-transform: uppercase;">{{ $res['ticker'] ?? '' }} &bull; {{ $res['sector'] ?? '' }}</span>
                    <h2 style="font-size: 22px; font-weight: 700; margin: 6px 0 10px 0;">
                        <a href="/katalog/{{ $res['slug'] }}" style="color: #f8fafc; text-decoration: none;">{{ $res['title'] }}</a>
                    </h2>
                    @if(!empty($res['subtitle']))
                        <p style="font-size: 14px; color: #94a3b8; line-height: 1.6; margin-bottom: 8px;">{{ $res['subtitle'] }}</p>
                    @endif
                    <div style="font-size: 12px; color: #64748b;">
                        <span>Target: {{ \App\Http\Controllers\HomeController::formatTargetPriceDisplay($res['target_price'] ?? null) }}</span>
                        <span> &bull; </span>
                        <span>Rekomendasi: {{ strtoupper($res['recommendation'] ?? 'BUY') }}</span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

@else
    {{-- Default Platform Overview for Home and General Routes --}}
    <main>
        <header style="margin-bottom: 36px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 28px;">
            <p style="font-size: 13px; color: #10b981; font-weight: 700; text-transform: uppercase; letter-spacing: 0.12em; margin-bottom: 10px;">
                Platform Riset &amp; Inteligensi Pasar Modal Indonesia
            </p>
            @if(request()->routeIs('home'))
            {{-- Beranda saja: positioning AvenirLabs sebagai terminal saham dan riset ekuitas, isi setara dengan beranda untuk pembaca. --}}
            <h1 style="font-size: 38px; font-weight: 900; color: #f8fafc; line-height: 1.2; margin: 0 0 16px 0;">
                AvenirLabs: Terminal Saham &amp; Riset Ekuitas Indonesia
            </h1>
            <p style="font-size: 17px; color: #94a3b8; line-height: 1.7; max-width: 820px;">
                AvenirLabs (researchavenir.com) menyatukan ruang kerja analisis saham dan riset ekuitas Indonesia: Avenir Terminal, Technical Labs, Dashboard Makro, Ownership Intelligence, dan Research Desk yang berpedoman pada dokumen primer.
            </p>
            <ul style="font-size: 15px; color: #cbd5e1; line-height: 1.8; max-width: 820px; padding-left: 20px;">
                <li><strong>Avenir Terminal</strong>: finansial historis, valuasi peers, dan model DCF, PBV, serta PE dalam satu ruang kerja.</li>
                <li><strong>Technical Labs</strong>: screener harian yang menghubungkan momentum harga dengan margin of safety fundamental.</li>
                <li><strong>Dashboard Makro</strong>: regime makro, rotasi sektor, dan arus modal domestik maupun global.</li>
                <li><strong>Ownership Intelligence</strong>: peta pengendali, relasi usaha, dan transaksi kepemilikan emiten.</li>
            </ul>
            @else
            <h1 style="font-size: 38px; font-weight: 900; color: #f8fafc; line-height: 1.2; margin: 0 0 16px 0;">
                {{ request()->routeIs('home') ? 'AvenirLabs' : 'Avenir Research' }}: Riset Ekuitas Standar Institusi untuk Investor Cerdas
            </h1>
            <p style="font-size: 17px; color: #94a3b8; line-height: 1.7; max-width: 820px;">
                {{ request()->routeIs('home') ? 'AvenirLabs' : 'Avenir Research' }} (researchavenir.com) adalah platform inteligensi pasar modal Indonesia yang menyediakan riset fundamental independen, pemantauan kepemilikan institusional, dan analisis makroekonomi berbasis data primer untuk mendukung keputusan investasi yang objektif dan terukur.
            </p>
            @endif
        </header>

        <section style="margin-bottom: 36px;">
            <h2 style="font-size: 24px; font-weight: 700; color: #f8fafc; margin-bottom: 16px;">Navigasi &amp; Layanan Publikasi</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); padding: 20px; border-radius: 8px;">
                    <h3 style="font-size: 18px; color: #10b981; margin-top: 0;"><a href="/artikel" style="color: inherit; text-decoration: none;">Artikel &amp; Analisis Tematik &rarr;</a></h3>
                    <p style="font-size: 14px; color: #94a3b8; line-height: 1.6;">Telaah mendalam siklus komoditas, kebijakan makroekonomi, suku bunga, dan tren industri masa depan.</p>
                </div>
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); padding: 20px; border-radius: 8px;">
                    <h3 style="font-size: 18px; color: #10b981; margin-top: 0;"><a href="/katalog" style="color: inherit; text-decoration: none;">Katalog Riset Ekuitas &rarr;</a></h3>
                    <p style="font-size: 14px; color: #94a3b8; line-height: 1.6;">Laporan komprehensif emiten Bursa Efek Indonesia dengan valuasi DCF teruji dan analisis laporan keuangan 5 tahun.</p>
                </div>
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); padding: 20px; border-radius: 8px;">
                    <h3 style="font-size: 18px; color: #10b981; margin-top: 0;"><a href="/news" style="color: inherit; text-decoration: none;">Berita Pasar Terkini &rarr;</a></h3>
                    <p style="font-size: 14px; color: #94a3b8; line-height: 1.6;">Pemantauan keterbukaan informasi emiten, dividen, aksi korporasi, dan ringkasan perdagangan harian BEI.</p>
                </div>
            </div>
        </section>

        <section style="margin-bottom: 36px; padding: 24px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px;">
            <h2 style="font-size: 22px; font-weight: 700; color: #f8fafc; margin-top: 0;">Tentang Avenir Research Desk</h2>
            <p style="font-size: 15px; color: #cbd5e1; line-height: 1.8;">
                Seluruh konten riset dan analisis disusun oleh tim analis berdedikasi PT Avenir Fortuna Corporindo berpedoman pada bukti dokumen primer (laporan keuangan auditan IDX, prospektus, dan keterbukaan informasi resmi). Kami menerapkan standar independensi editorial ketat tanpa benturan kepentingan komersial dari emiten yang dianalisis.
            </p>
            <div style="margin-top: 16px; font-size: 14px;">
                <a href="/tentang" style="color: #38bdf8; text-decoration: none; margin-right: 18px;">&rarr; Pelajari Visi &amp; Prinsip Kami</a>
                <a href="/kontak" style="color: #38bdf8; text-decoration: none; margin-right: 18px;">&rarr; Hubungi Redaksi</a>
                <a href="/kode-etik-analis" style="color: #38bdf8; text-decoration: none;">&rarr; Kode Etik Analis</a>
            </div>
        </section>
    </main>
@endif

    <footer style="margin-top: 48px; padding-top: 24px; border-top: 1px solid rgba(255,255,255,0.1); font-size: 12px; color: #64748b; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px;">
        <div>
            &copy; {{ date('Y') }} PT Avenir Fortuna Corporindo. Hak Cipta Dilindungi Undang-Undang.
        </div>
        <div>
            <a href="/tentang" style="color: #94a3b8; text-decoration: none; margin-right: 12px;">Tentang</a>
            <a href="/kontak" style="color: #94a3b8; text-decoration: none; margin-right: 12px;">Kontak</a>
            <a href="/privacy-policy" style="color: #94a3b8; text-decoration: none; margin-right: 12px;">Privasi</a>
            <a href="/syarat-penggunaan" style="color: #94a3b8; text-decoration: none; margin-right: 12px;">Syarat &amp; Ketentuan</a>
            <a href="/disclaimer" style="color: #94a3b8; text-decoration: none;">Penafian</a>
        </div>
    </footer>
</div>
