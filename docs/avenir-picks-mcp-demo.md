# Avenir Picks MCP — demo

Endpoint setelah deploy: `https://demo.researchavenir.com/api/mcp/picks` (Streamable HTTP). Gunakan `PICKS_MCP_DEMO_DATABASE` yang sudah diverifikasi dan kredensial database yang tidak memiliki akses ke produksi. Endpoint menolak produksi dan tetap nonaktif sampai OAuth atau Bearer smoke test dikonfigurasi. Migrasi kolom `picks_evidence` hanya di demo; siapkan seed `picks` lewat Order Desk demo. Tidak ada migrasi tambahan untuk OAuth.

## Sambungkan ChatGPT

1. Admin workspace atau pemilik akses ChatGPT membuat plugin MCP privat bernama **Avenir Picks Demo** di [ChatGPT Plugins](https://chatgpt.com/plugins). Pilih **OAuth** dengan **Client ID Metadata Documents (CIMD)**, gunakan URL di atas. Mode ini memakai callback stabil resmi ChatGPT dan PKCE S256 tanpa secret manual.
2. Operator demo mengisi `PICKS_MCP_OAUTH_CLIENT_ID=https://chatgpt.com/oauth/client.json`, `PICKS_MCP_OAUTH_REDIRECT_URI=https://chatgpt.com/connector_platform_oauth_redirect`, dan `PICKS_MCP_OAUTH_OWNER_ID` (ID pengguna website demo yang terverifikasi). Kosongkan `PICKS_MCP_TOKEN` dan `PICKS_MCP_OAUTH_CLIENT_SECRET` untuk mode CIMD. Server hanya menerima metadata resmi yang dipatok dan mengembalikan issuer pada callback. Jika memakai konfigurasi OAuth client statis lama, tetap gunakan client ID, secret dan callback persis dari konektor. Tidak ada DCR. Jalankan `php artisan config:cache` dan `php artisan route:cache`. Gunakan cache persisten bersama antarproses PHP, seperti database demo atau Redis yang terisolasi; jangan pakai driver `array` di server.
3. Verifikasi bahwa POST tanpa token ke endpoint mengembalikan `401` dengan `WWW-Authenticate` yang menunjuk ke metadata Picks. Pemilik akun lalu login di website demo, menyetujui akses, memasang plugin, dan menguji tiga tool baca. Access token berlaku maksimal satu jam dan bisa diperbarui melalui `grant_type=refresh_token`. Refresh token dirotasi setiap kali dipakai, dengan batas persetujuan tujuh hari (tidak diperpanjang saat refresh). Penggunaan ulang refresh token lama mencabut grant dan semua access token terkait. Setelah deploy perubahan refresh token, lakukan otorisasi ulang sekali. Perubahan konfigurasi owner, client, database atau izin membatalkan binding token lama; segarkan cache konfigurasi.

`PICKS_MCP_ALLOW_WRITE=false` (default): hanya tiga tool baca yang diumumkan dan panggilan langsung ke tool tulis ditolak. Aktifkan `true` hanya setelah persetujuan terpisah untuk uji tulis sandbox. Perubahan izin memerlukan persetujuan OAuth baru.

`PICKS_MCP_TOKEN` tetap opsional untuk smoke test operator (acak minimal 32 karakter). Jangan masukkan ke ChatGPT atau chat; hapus setelah OAuth terverifikasi bila tidak lagi diperlukan. Jangan pilih **No authentication**.

| Akses | Tool |
|---|---|
| Watchlist Trading | `get_picks_watchlist` (`date`, `section`: `senyap` atau `hit`, `ticker` opsional) |
| Watchlist Investing | `get_investing_watchlist` (`date`, `ticker` opsional), baca-saja |
| Order Desk Picks | `get_picks_portfolio`; `queue_picks_decision` dan `confirm_picks_entry` hanya saat izin tulis aktif |

Jika runtime Baskara adalah [Hermes Agent](https://hermes-agent.nousresearch.com/docs/user-guide/features/mcp), gunakan terminal resmi setelah endpoint aktif: `hermes mcp add avenir-picks-demo --url https://demo.researchavenir.com/api/mcp/picks`. Masukkan Bearer saat diminta secara lokal, lalu jalankan `hermes mcp test avenir-picks-demo`. Jangan tempel token ke WhatsApp atau argumen command. Pastikan tiga tool baca muncul pada tahap awal.

`decision_id` harus stabil saat retry. `date` adalah sesi rencana; `signal` adalah sesi EOD. `target_weight` dalam persen; `reference_px`, `entry_low`, `entry_high`, `sl`, dan `tp` dalam Rp per lembar. Buy/Add wajib menyertakan zona dan SL/TP. Trim/Sell tercatat sebagai antre, tetapi tidak dapat di-fill lewat MCP sampai aturan harga jual disepakati. Admin demo dapat membatalkan antrean. Jangan berikan identitas Baskara akses admin web.

## Masukan resmi DA

Belum ada kontrak view/API DA terverifikasi. Untuk uji awal, operator memasang ekspor resmi yang sudah dicek, satu file per sesi di `storage/app/picks-da/YYYY-MM-DD.json`, di luar web root. Ganti file secara atomik. Jangan izinkan Baskara menulis ke direktori ini. Jangan isi dengan snapshot lama atau mock.

| Field | Kontrak |
|---|---|
| `date`, `previous_session` | Sesi ekspor dan sesi bursa sebelumnya, `YYYY-MM-DD`. |
| `source`, `source_ref`, `source_timestamp` | `DA`, referensi ekspor/revisi resmi, dan waktu dari sumber dalam ISO 8601 dengan zona waktu. Bukan mtime file atau waktu generate Watchlist. |
| `sections.senyap`, `sections.hit` | Daftar kandidat per kategori. `[]` bila sesi tersedia tanpa kandidat; hilangkan kategori yang belum tersedia. Setiap kandidat memuat `ticker` huruf kapital, `screener`, `frequency`, `volume`, `volume_unit`, dan pembanding 20 sesi sebelumnya bila terverifikasi (`frequency_avg_20`, `volume_avg_20`). |
| `investing` | Blok ekspor Investing dengan `date`, `source`, `source_ref`, dan `source_timestamp` sendiri, serta `candidates` (baris dengan `ticker` huruf kapital, `screener`, dan metrik DA jika tersedia). Isi `[]` bila sesi valid tanpa kandidat. Jangan salin `fundamental_sections` lama atau timestamp Trading ke blok Investing. |
| `ohlc.<TICKER>` | `open`, `high`, `low`, `close` resmi, `final: true` untuk bar EOD final, dan `open_timestamp` dari sumber. Tanpa bukti waktu setelah rencana dibuat, entry tetap antre. |

Harga fill beli dihitung server dari `open` di zona, atau batas atas zona ketika `open` lebih tinggi dan `low` menyentuh zona. Gap di bawah zona, OHLC tidak lengkap, atau bar yang juga menyentuh SL/TP tetap antre. Simulasi tidak memanggil broker atau Telegram.

Sebelum membagikan koneksi: cek satu ekspor DA, cocokkan kandidat dan OHLC, verifikasi antre lalu `Terisi` di ledger demo dan ulangi permintaan dengan `decision_id` yang sama. Posisi, kas, serta NAV tidak boleh bertambah dua kali. Jangan aktifkan konektor sampai isolasi database demo dikonfirmasi.

Gunakan test fixture lokal hanya untuk uji kontrak (`php artisan test --filter=PicksMcpTest`), bukan sebagai contoh resmi untuk owner. Untuk UAT, minta satu tanggal dan ticker terverifikasi per mode. Promosi ke live adalah tahap terpisah setelah demo lulus; konektor ini tetap menolak host produksi.