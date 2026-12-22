# Avenir Picks MCP — demo

Endpoint setelah deploy: `https://demo.researchavenir.com/api/mcp/picks` (Streamable HTTP). Gunakan `PICKS_MCP_DEMO_DATABASE` yang sudah diverifikasi dan kredensial database yang tidak memiliki akses ke produksi. Endpoint menolak produksi dan tetap nonaktif sampai OAuth atau Bearer smoke test dikonfigurasi. Migrasi kolom `picks_evidence` hanya di demo; siapkan seed `picks` lewat Order Desk demo. Sebelum mengaktifkan versi OAuth persisten, jalankan `php artisan migrate --path=database/migrations/2026_12_21_210000_create_picks_oauth_tables.php --force` hanya pada database Demo yang sudah diverifikasi.

## Sambungkan ChatGPT

1. Admin workspace atau pemilik akses ChatGPT membuat plugin MCP privat bernama **Avenir Picks Demo** di [ChatGPT Plugins](https://chatgpt.com/plugins). Pilih **OAuth** dengan **Client ID Metadata Documents (CIMD)**, gunakan URL di atas. Mode ini memakai callback stabil resmi ChatGPT dan PKCE S256 tanpa secret manual.
2. Operator demo mengisi `PICKS_MCP_OAUTH_CLIENT_ID=https://chatgpt.com/oauth/client.json`, `PICKS_MCP_OAUTH_REDIRECT_URI=https://chatgpt.com/connector_platform_oauth_redirect`, dan `PICKS_MCP_OAUTH_OWNER_ID` (ID pengguna website demo yang terverifikasi). Kosongkan `PICKS_MCP_TOKEN` dan `PICKS_MCP_OAUTH_CLIENT_SECRET` untuk mode CIMD. Server hanya menerima metadata resmi yang dipatok dan mengembalikan issuer pada callback. Jika memakai konfigurasi OAuth client statis lama, tetap gunakan client ID, secret dan callback persis dari konektor. Tidak ada DCR. Jalankan `php artisan config:cache` dan `php artisan route:cache`. Gunakan cache persisten bersama antarproses PHP, seperti database demo atau Redis yang terisolasi; jangan pakai driver `array` di server.
3. Verifikasi bahwa POST tanpa token ke endpoint mengembalikan `401` dengan `WWW-Authenticate` yang menunjuk ke metadata Picks. Pemilik akun lalu login di website demo, menyetujui akses, memasang plugin, dan menguji tiga tool baca. Access token berlaku maksimal satu jam dan bisa diperbarui melalui `grant_type=refresh_token`. Izin berlaku sampai dicabut, tersimpan di database Demo, dan tidak tergantung cache. Refresh token dirotasi setiap kali dipakai; penggunaan ulang refresh token lama mencabut grant dan semua access token terkait. Setelah deploy versi persisten, lakukan otorisasi ulang sekali karena token cache lama tidak berlaku. Binding owner, client, database dan izin harus sesuai konfigurasi saat consent; cabut grant lama sebelum perubahan konfigurasi dan segarkan cache konfigurasi.
4. Owner dapat membuka `https://demo.researchavenir.com/picks-mcp/connections`, melihat jumlah koneksi aktif, dan mencabut seluruh izin OAuth Picks miliknya. Pencabutan juga membatalkan kode otorisasi yang sudah diterbitkan. Bearer smoke test statis terpisah; hapus `PICKS_MCP_TOKEN` dari konfigurasi jika masih aktif. Audit aplikasi mencatat persetujuan, otorisasi, refresh, pencabutan, replay dan pemanggilan tool (dengan ID grant, tanpa nilai token). Pastikan retensi log Demo sesuai kebutuhan audit. Hash refresh lama dipertahankan untuk deteksi replay.

`PICKS_MCP_ALLOW_WRITE=false` (default): hanya empat tool baca yang diumumkan dan panggilan langsung ke tool tulis ditolak. Aktifkan `true` hanya setelah persetujuan terpisah untuk uji tulis sandbox. Otorisasi baru harus mencakup `picks:demo picks:demo:order-desk:write`; grant baca dan token statis tidak dapat menulis. Jika client meminta hanya `picks:demo`, tetap baca-saja. Perubahan izin memerlukan persetujuan OAuth baru.

`PICKS_MCP_TOKEN` tetap opsional untuk smoke test operator (acak minimal 32 karakter). Jangan masukkan ke ChatGPT atau chat; hapus setelah OAuth terverifikasi bila tidak lagi diperlukan. Jangan pilih **No authentication**.

| Akses | Tool |
|---|---|
| Watchlist Trading | `get_picks_watchlist` (`date`, `section`: `senyap`, `hit` atau `consensus` khusus Avenir, `source` dan `ticker` opsional) |
| Watchlist Investing | `get_investing_watchlist` (`date`, `source` dan `ticker` opsional), baca-saja |
| Order Desk Picks | `get_picks_portfolio`; `queue_picks_decision` dan `confirm_picks_entry` hanya saat izin tulis aktif |

Jika runtime Baskara adalah [Hermes Agent](https://hermes-agent.nousresearch.com/docs/user-guide/features/mcp), gunakan terminal resmi setelah endpoint aktif: `hermes mcp add avenir-picks-demo --url https://demo.researchavenir.com/api/mcp/picks`. Masukkan Bearer saat diminta secara lokal, lalu jalankan `hermes mcp test avenir-picks-demo`. Jangan tempel token ke WhatsApp atau argumen command. Pastikan tiga tool baca muncul pada tahap awal.

`decision_id` harus stabil saat retry, 1–37 karakter ASCII alfanumerik, `_`, `-`. `date` adalah sesi rencana; `signal` adalah sesi EOD. `target_weight` dalam persen; `reference_px`, `entry_low`, `entry_high`, `sl`, dan `tp` dalam Rp per lembar. Buy/Add wajib menyertakan zona dan SL/TP serta kandidat konsensus dengan harga referensi yang cocok, sesi berikutnya dan rencana sebelum pembukaan. Provenance dan grant dicatat pada antrean; `usable_for_sandbox_queue` bukan bukti fill. `verified_for_order` tetap false untuk snapshot internal. Trim/Sell tercatat sebagai antre, tetapi tidak dapat di-fill lewat MCP sampai aturan harga jual disepakati. Admin demo dapat membatalkan antrean. Jangan berikan identitas Baskara akses admin web.

## Histori backtest (MCP 1.2.0)

`get_picks_consensus_history` menerima `from`, `to`, `dataset` (`archive` atau `reconstructed`) dan `offset` (default 0). Respons memuat periode tersedia, maksimal 10 sesi per halaman (termasuk sesi kosong), ticker, close, skor, kelompok, nama screener positif dan peringatan, provenance, serta `next_offset`. Gunakan dataset secara konsisten dan periksa snapshot ID antar halaman. Arsip menyimpan snapshot pertama yang diimpor per tanggal, bukan jaminan publikasi asli pada hari itu. Jalankan ulang exporter saat referensi Live diperbarui; arsip lama tidak ditimpa.

Rekonstruksi offline pada database Demo:

```bash
runuser -u avenir -- php -d memory_limit=768M artisan picks:reconstruct-consensus 2025-01-02 2026-12-21
```

Command hanya membaca harga EOD Demo, memilih hingga 60 sesi warm-up sebelumnya, menolak duplikat, mengecualikan OHLC tidak konsisten, memakai listed shares per tanggal dan membiarkan bid/offer tidak tersedia. Hasil memakai aturan Trading saat ini, bukan skor publikasi historis. Sesi sebelum warm-up minimum 21 tidak dikembalikan. Kekurangan data, revisi harga dan perbedaan metode Bid/Offer tetap dapat memengaruhi hasil; bukan backtest point-in-time bersertifikat. Output `storage/app/picks-watchlist/reconstructed/` memuat index, JSON per sesi dan `consensus.csv`; jangan salin ke web root. Tidak mengganti snapshot Trading operasional atau sumber DA. Distribusi CSV hanya ke pihak berwenang.

## Watchlist internal Avenir

MCP versi `1.1.0` memakai `source: "avenir"` sebagai default, termasuk konektor lama yang belum menampilkan parameter `source`. Gunakan `source: "DA"` secara eksplisit untuk ekspor DA. Tidak ada fallback antar sumber atau ke sesi terbaru. Refresh daftar tool dari pengaturan konektor ChatGPT setelah deploy; reconnect OAuth saja belum tentu memperbarui schema.

### Persiapan snapshot (wajib setelah deploy)

Jalankan di `/home/avenir/public_html` sebagai user `avenir`:

```bash
node scripts/export_picks_watchlist.mjs storage/app/watchlist_latest.json storage/app/picks-watchlist/demo demo "$(git rev-parse HEAD)"
```

`watchlist:calculate` memperbarui snapshot Demo secara otomatis. HTTP hanya membaca indeks dan satu file tanggal (maksimal 4 MiB), tidak membaca JSON histori raksasa. Snapshot tidak cocok dengan indeks menghasilkan `unavailable`. Tidak perlu migration baru.

### Referensi produksi (opsional, hanya Trading)

Operator yang berwenang dapat menjalankan exporter di server yang sama, sebagai user yang berhak membaca snapshot Live dan menulis penyimpanan Demo:

```bash
cd /home/avenir/public_html
node scripts/export_picks_watchlist.mjs /home/avenir/live_html/storage/app/watchlist_latest.json storage/app/picks-watchlist/live_reference live_reference "$(git -C /home/avenir/live_html rev-parse HEAD)"
```

Set `PICKS_MCP_WATCHLIST_ORIGIN=live_reference` dan jalankan `php artisan config:cache` setelah operator menyetujui referensi. Default `demo` tetap tersedia. Ulangi ekspor referensi setelah pembaruan data Live; proses kalkulasi Demo tidak menimpa referensi ini. Tidak ada akses DB Live dari konektor. Investing tetap memakai snapshot Demo. Simpan referensi di luar web root. Snapshot berasal dari data internal Avenir, bukan DA; tidak terverifikasi untuk order. `provenance` menunjukkan origin, SHA-256 file asal, waktu pembuatan, revisi yang dicatat operator, versi engine dan metode Bid/Offer. Hash definisi tersedia untuk snapshot generator baru, bukan bukti retrospektif versi snapshot lama.

Contoh argumen tool baca untuk pemeriksaan histori:

```json
{"date":"2026-12-15","section":"hit","source":"avenir"}
```

Untuk Akumulasi Senyap gunakan `section: "senyap"`; untuk konsensus gunakan `section: "consensus"` (grup `active`, `active4`, `active3`, `removed`). Kandidat screener dapat berulang antar screener. `freqr` dan `volr20` merupakan rasio internal, bukan frequency/volume absolut DA. `available` dengan `candidates: []` berarti tidak ada hasil pada sesi atau filter tersebut; `unavailable` berarti sumber/sesi tidak tersedia atau tidak konsisten.

### Audit konsensus historis

Panggil `get_picks_watchlist` dengan `{"date":"2026-12-17","section":"audit","ticker":"ITMG"}`. Skor diambil dari snapshot, termasuk saham di luar konsensus yang masih muncul di screener. `positive_screeners` dan `warning_screeners` memakai daftar kartu bila tersedia; jika tidak, memakai kemunculan screener sesi tersebut. `contributions_match` menunjukkan apakah jumlah kontribusi cocok dengan skor tersimpan, bukan perhitungan ulang predikat. Jika saham tidak tercatat atau skor tidak konsisten, status `unavailable`. Jika skor memenuhi minimum tetapi kartu tidak tampil, alasan persis filter/ranking belum tersimpan dalam snapshot lama.

Aturan generator `scripts/build_watchlist_trading.mjs` / `resources/js/Composables/Watchlist/avenirScreenerDefinitions.js`:

- Kandidat harus memiliki harga/volume dan high/low, riwayat harga cukup; ambang nilai transaksi dasar Rp1 miliar (sebagian screener lebih ketat). Predikat memakai nilai sebelum pembulatan tampilan.
- Per screener: urutkan nilai transaksi menurun, maksimal 10. Skor = jumlah hit positif (HIT dan wait) dikurangi hit warning (avoid). Senyap dan baru tidak dihitung. Sinyal horizon panjang yang masih ditampilkan dari sesi sebelumnya tidak menambah skor hari ini kecuali lolos lagi.
- Konsensus: skor minimal 3, rentang harga harian dan perubahan harga absolut masing-masing <10%. Kelompok ≥4 maksimal 12, kelompok +3 maksimal 8; urut skor lalu nilai transaksi menurun. Setelah minimal 3 sesi sejak entry, jika harga di bawah harga entry, masuk removed (maksimal 6, urut return terendah). Entry memakai open sesi berikutnya setelah awal skor ≥3 dalam penelusuran historis; generator memakai close jika open tidak tersedia. Ini bukan bukti fill resmi.
- Perbedaan terverifikasi 17/18 Desember 2026: Demo menggunakan baseline atau `null` Bid/Offer yang tidak tersedia; Live menggunakan proxy `((close-low)/(high-low)*2-1)*100`, bukan antrean bid/offer resmi. Definisi screener Demo dan Live juga berbeda revisi. Jangan menyamakan nilai proxy dengan data order book. Semua snapshot tetap `verified_for_order: false`.

Investing: gunakan `get_investing_watchlist` dengan `{"date":"2026-12-21","source":"avenir"}`. Hanya snapshot dengan tanggal sesi dan tanggal baris yang cocok diterima. Snapshot fundamental yang dipertahankan generator Trading bisa memiliki harga yang diperbarui tanpa kalkulasi fundamental baru; `fundamental_calculation_date: null` berarti tanggal kalkulasi belum terbukti. Jika histori 15 Desember tidak memiliki blok Investing sendiri, hasilnya tetap `unavailable`. Data internal berlabel `verified_for_order: false`; tidak menggantikan bukti resmi DA atau mengaktifkan order.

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