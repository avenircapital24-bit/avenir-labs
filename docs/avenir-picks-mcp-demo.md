# Avenir Picks MCP — demo

Endpoint setelah deploy: `https://demo.researchavenir.com/api/mcp/picks` (Streamable HTTP, JSON response, Bearer dari secret store Baskara). Jangan gunakan URL MCP umum, konfigurasi DB produksi, atau kirim Bearer lewat chat. Endpoint dinonaktifkan tanpa `PICKS_MCP_TOKEN` (minimal 32 karakter, acak) dan `PICKS_MCP_DEMO_DATABASE` (nama database demo yang sudah diverifikasi). Gunakan kredensial database yang tidak memiliki akses ke produksi. Jalankan migrasi kolom `picks_evidence` hanya di demo dan siapkan seed `picks` lewat Order Desk demo.

| Akses | Tool |
|---|---|
| Watchlist Trading | `get_picks_watchlist` (`date`, `section`: `senyap` atau `hit`, `ticker` opsional) |
| Watchlist Investing | `get_investing_watchlist` (`date`, `ticker` opsional), baca-saja |
| Order Desk Picks | `get_picks_portfolio`, `queue_picks_decision`, `confirm_picks_entry` |

Jika runtime Baskara adalah [Hermes Agent](https://hermes-agent.nousresearch.com/docs/user-guide/features/mcp), gunakan terminal resmi setelah endpoint aktif: `hermes mcp add avenir-picks-demo --url https://demo.researchavenir.com/api/mcp/picks`. Masukkan Bearer saat diminta secara lokal, lalu jalankan `hermes mcp test avenir-picks-demo`. Jangan tempel token ke WhatsApp atau argumen command. Pastikan lima tool muncul sebelum uji keputusan.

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