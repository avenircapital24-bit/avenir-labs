<?php

return [
    'picks_mcp' => [
        'allow_write' => env('PICKS_MCP_ALLOW_WRITE', false),
        'watchlist_origin' => env('PICKS_MCP_WATCHLIST_ORIGIN', 'demo'),
        'token' => env('PICKS_MCP_TOKEN'),
        'demo_database' => env('PICKS_MCP_DEMO_DATABASE'),
        'client_id' => env('PICKS_MCP_OAUTH_CLIENT_ID'),
        'client_secret' => env('PICKS_MCP_OAUTH_CLIENT_SECRET'),
        'redirect_uri' => env('PICKS_MCP_OAUTH_REDIRECT_URI'),
        'owner_id' => env('PICKS_MCP_OAUTH_OWNER_ID'),
    ],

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

    'sectors' => [
        'key' => env('SECTOR_API_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URL'),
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

    'fred' => [
        'key' => env('FRED_API_KEY'),
    ],

    'market_sync' => [
        'auto_enabled' => (bool) env('MARKET_SYNC_AUTO_ENABLED', false),
        'source_connection' => env('MARKET_SYNC_SOURCE_CONNECTION', 'mysql'),
        'source_db' => env('MARKET_SYNC_SOURCE_DB', 'db_avenir_live'),
        'source_storage' => env('MARKET_SYNC_SOURCE_STORAGE', '/home/avenir/live_html/storage/app'),
        'target_storage' => env('MARKET_SYNC_TARGET_STORAGE'),
        'backup_dir' => env('MARKET_SYNC_BACKUP_DIR', '/home/avenir/backups/market_sync'),
        'min_tickers' => (int) env('MARKET_SYNC_MIN_TICKERS', 800),
    ],

    'tradingview' => [
        // Tarikan SBN 5Y dan 10Y untuk Dashboard Makro. Tidak diisi: nyala di demo.researchavenir.com, mati di tempat lain.
        // Syarat TradingView melarang pemakaian ini tanpa perjanjian, jadi situs asli menunggu izin atau sumber pengganti.
        'makro' => env('MAKRO_TRADINGVIEW'),
    ],

    'bps' => [
        'key' => env('BPS_API_KEY'),
    ],

    'watchlist' => [
        'tesis_coming_soon' => env('WATCHLIST_TESIS_COMING_SOON'),
        // 2 = halaman sebelumnya, 3 = halaman yang membaca database. Tidak diisi: 3 di demo.researchavenir.com, 2 di tempat lain.
        'versi' => env('WATCHLIST_VERSI'),
        // Aturan simulasi Avenir Picks. Mengubah salah satunya membuat buku trade baru dengan nomor versi berikutnya.
        'picks' => [
            // Harga pertama yang dibaca. Simulasi selalu mulai 3 Jan 2025, riwayat lebih panjang membuka sinyal lebih awal.
            'riwayat_sejak' => env('WATCHLIST_PICKS_RIWAYAT_SEJAK', '2025-01-02'),
            // true: hari suspensi (volume nol) ikut dihitung di ATR dan SL. false: dilewati.
            'hitung_suspensi' => filter_var(env('WATCHLIST_PICKS_HITUNG_SUSPENSI', false), FILTER_VALIDATE_BOOLEAN),
            // Selama false, tab Picks menandai angkanya sebagai angka uji dan bukan tab pertama yang terbuka.
            'aturan_final' => filter_var(env('WATCHLIST_PICKS_ATURAN_FINAL', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    // Menu Finansial Terminal: `fs:isi` mengisi tabelnya dari file xlsx yang sudah ada, tiap lima menit sampai antreannya habis.
    'laporan_keuangan' => [
        'isi_otomatis' => filter_var(env('LAPKEU_ISI_OTOMATIS', true), FILTER_VALIDATE_BOOLEAN),
        'auto_fetch_idx' => filter_var(env('LAPKEU_AUTO_FETCH_IDX', true), FILTER_VALIDATE_BOOLEAN),
        // Pengisian berhenti sendiri kalau sisa disk server di bawah angka ini, atau tabel fs_* sudah sebesar jatahnya.
        'sisa_disk_gb' => (float) env('LAPKEU_SISA_DISK_GB', 5),
        'jatah_gb' => (float) env('LAPKEU_JATAH_GB', 3),
        // Arsip xlsx IDX milik tim di Google Drive (docs/18). Dikosongkan: arsip ini tidak dibaca.
        'folder_drive' => env('LAPKEU_FOLDER_DRIVE', '1TkEk-L7fojL1fObJ6SyT9JptbfLLJqvF'),
    ],

    'order_desk_agent' => [
        'token' => env('ORDER_DESK_AGENT_TOKEN'),
    ],

    'mcp' => [
        'secret' => env('MCP_SECRET_KEY'),
    ],

];
