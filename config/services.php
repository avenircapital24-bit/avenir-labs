<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'default_model' => env('OPENROUTER_DEFAULT_MODEL', 'anthropic/claude-3.5-sonnet-20241022'),
        'fallback_model' => env('OPENROUTER_FALLBACK_MODEL', 'openai/gpt-4o'),
    ],

    'chatgpt' => [
        'api_key'       => env('CHATGPT_API_KEY'),
        'default_model' => env('CHATGPT_DEFAULT_MODEL', 'gpt-4o'),
    ],

    'sectors' => [
        'key' => env('SECTOR_API_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URL'),
    ],

    'google_analytics' => [
        'ga4_property_id' => env('GA4_PROPERTY_ID', '538070303'),
        'gsc_site_url' => env('GSC_SITE_URL', 'https://researchavenir.com/'),
        'oauth_client_path' => storage_path('app/google/oauth-client.json'),
        'oauth_token_path' => storage_path('app/google/oauth-token.json'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL'),
        'sender_name' => env('BREVO_SENDER_NAME'),
        'daily_send_limit' => (int) env('BREVO_DAILY_SEND_LIMIT', 250),
        'max_recipients_per_campaign' => (int) env('BREVO_MAX_RECIPIENTS_PER_CAMPAIGN', 250),
        'transactional_reserve' => (int) env('BREVO_TRANSACTIONAL_RESERVE', 50),
        'send_delay_ms' => (int) env('BREVO_SEND_DELAY_MS', 200),
    ],

    'mcp' => [
        'secret' => env('MCP_SECRET_KEY'),
        'news_secret' => env('MCP_NEWS_SECRET_KEY'),
        'articles_secret' => env('MCP_ARTICLES_SECRET_KEY'),
        'marketing_secret' => env('MCP_MARKETING_SECRET_KEY'),
    ],

    'invezgo' => [
        'api_key' => env('INVEZGO_API_KEY'),
        'base_url' => env('INVEZGO_BASE_URL', 'https://api.invezgo.com'),
        'monthly_limit' => (int) env('INVEZGO_MONTHLY_LIMIT', 30000),
        'admin_alert_email' => env('INVEZGO_ALERT_EMAIL', 'avenircapital24@gmail.com'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_MONITORING_BOT_TOKEN', '8576860546:AAFUnFYRs9bttwsxgKBMyYvh5LJ4B9LCads'),
        'chat_id' => env('TELEGRAM_MONITORING_CHAT_ID', '-1004413785531'),
    ],

    'mcp' => [
        'secret' => env('MCP_SECRET_KEY'),
        'news_secret' => env('MCP_NEWS_SECRET_KEY'),
        'articles_secret' => env('MCP_ARTICLES_SECRET_KEY'),
        'marketing_secret' => env('MCP_MARKETING_SECRET_KEY'),
    ],

    'gemini' => [
        'api_key'       => env('GEMINI_API_KEY'),
        'default_model' => env('GEMINI_DEFAULT_MODEL', 'gemini-3.8-flash'),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-3.1-flash-lite,gemini-flash-latest'),
        'daily_limit'   => (int) env('GEMINI_ASSIST_DAILY_LIMIT', 20),
    ],

    'datadunia' => [
        'api_host'        => rtrim((string) env('DATADUNIA_API_HOST', 'https://h-ai-n.datadunia.com/api/v1'), '/'),
        'api_key'         => env('DATADUNIA_API_KEY'),
        'default_model'   => env('DATADUNIA_DEFAULT_MODEL', 'deepseek-v4.1-flash-combo'),
        'fallback_models' => env('DATADUNIA_FALLBACK_MODELS', 'gemini-3.8-flash-combo,qwen-3.8-combo,glm-5.3-flash-combo'),
        'daily_limit'     => (int) env('DATADUNIA_ASSIST_DAILY_LIMIT', 20),
    ],

    'fred' => [
        'key' => env('FRED_API_KEY'),
    ],

    'news' => [
        'rss_enabled' => (bool) env('NEWS_RSS_ENABLED', false),
    ],

    'bps' => [
        'key' => env('BPS_API_KEY'),
    ],

    // Penutupan indeks saham dunia untuk Data Makro.
    'fmp' => [
        'key' => env('FMP_API_KEY'),
    ],

    // KOSPI dari portal data pemerintah Korea.
    'data_go_kr' => [
        'key' => env('DATA_GO_KR_KEY'),
    ],

    // Cadangan kalau pilihan sumber di Admin, Data Makro belum pernah disimpan.
    // Sumber makro yang pemiliknya sudah memberi izin tayang, dipisah koma: fmp, djppr, phei, csi, spdji, nasdaq, nikkei, cboe.
    'makro' => [
        'izin' => env('MAKRO_IZIN', ''),
        // Saklar simpan dan batal Data Makro lewat MCP. Dibaca dari sini supaya tetap berlaku sesudah config:cache.
        'mcp_tulis' => filter_var(env('MCP_ALLOW_WRITE', true), FILTER_VALIDATE_BOOLEAN),
    ],

    // Menu Finansial Terminal: `fs:isi` mengisi tabelnya dari file xlsx yang sudah ada, tiap lima menit sampai antreannya habis.
    'laporan_keuangan' => [
        // Matikan dengan mengubah true di bawah ini menjadi false, atau di server dengan LAPKEU_ISI_MATI=true lalu `php artisan config:cache`.
        'isi_otomatis' => true && !filter_var(env('LAPKEU_ISI_MATI', false), FILTER_VALIDATE_BOOLEAN),
        'auto_fetch_idx' => filter_var(env('LAPKEU_AUTO_FETCH_IDX', true), FILTER_VALIDATE_BOOLEAN),
        // Pengisian berhenti sendiri kalau sisa disk server di bawah angka ini, atau tabel fs_* sudah sebesar jatahnya.
        'sisa_disk_gb' => (float) env('LAPKEU_SISA_DISK_GB', 5),
        'jatah_gb' => (float) env('LAPKEU_JATAH_GB', 3),
        // Berhenti juga selama situs dibangun, atau kalau memori yang tersisa di bawah angka ini.
        'sisa_ram_mb' => (float) env('LAPKEU_SISA_RAM_MB', 500),
        // Arsip xlsx IDX milik tim di Google Drive (docs/18). Dikosongkan: arsip ini tidak dibaca.
        'folder_drive' => env('LAPKEU_FOLDER_DRIVE', '1TkEk-L7fojL1fObJ6SyT9JptbfLLJqvF'),
    ],

    // Halaman Technical Labs (alamatnya tetap /desk-brief/watchlist)
    'watchlist' => [
        // 3 = halaman yang membaca database. 2 = kembali ke halaman lama, tanpa memasang ulang kode.
        'versi' => (int) env('WATCHLIST_VERSI', 3),
        // true: tab Tesis & Forecast hanya menampilkan "segera".
        'tesis_coming_soon' => filter_var(env('WATCHLIST_TESIS_COMING_SOON', false), FILTER_VALIDATE_BOOLEAN),
        // Analis AI di tab AI Screener. Tiap pertanyaan memakai kunci DATADUNIA_API_KEY atau GEMINI_API_KEY yang berbayar.
        'analis_ai' => filter_var(env('WATCHLIST_ANALIS_AI', false), FILTER_VALIDATE_BOOLEAN),
        // Aturan simulasi Avenir Picks. Mengubah salah satunya membuat buku trade baru dengan nomor versi berikutnya.
        'picks' => [
            // Harga pertama yang dibaca. Simulasi selalu mulai 3 Jan 2025.
            'riwayat_sejak' => env('WATCHLIST_PICKS_RIWAYAT_SEJAK', '2025-01-02'),
            // false: hari suspensi (volume nol) dilewati. true: ikut dihitung di ATR dan SL.
            'hitung_suspensi' => filter_var(env('WATCHLIST_PICKS_HITUNG_SUSPENSI', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

];
