# Spesifikasi MCP Server & Engine Indeks Sektoral Avenir

Dokumen ini mendefinisikan arsitektur teknis, protokol integrasi **Model Context Protocol (MCP)**, dan tata kelola perhitungan **Indeks Sektoral IDX-IC** berbasis *Capped Free-Float Market Capitalization Weighted (Cap 9%)* pada platform Avenir Research.

---

## 1. Latar Belakang & Domain Knowledge

Indeks Sektoral BEI (IDX-IC) menggunakan metodologi resmi:
1. **Free Float Basis**: Perhitungan bobot menggunakan jumlah saham beredar di publik (diambil dari kolom `Weight For Index` pada file harian Ringkasan Saham BEI).
2. **Capping 9%**: Pembobotan emiten dibatasi maksimal 9,00% pada setiap evaluasi mayor untuk mencegah dominasi saham berkapitalisasi raksasa dengan free float tinggi.
3. **Adjusted Shares ($Adj.S_i$)**:
   $$\text{Adj.S}_i = \text{round}\left( \frac{\text{MC}_{\text{tercap}}}{P_i} \right)$$
   $Adj.S_i$ dikunci pada tanggal evaluasi dan tidak dihitung ulang setiap hari agar pergerakan bobot berjalan dinamis mengikuti fluktuasi harga pasar.
4. **Jadwal Evaluasi Mayor BEI**:
   - Sampai Februari 2024: Efektif Februari & Agustus.
   - Sejak Mei 2024: Efektif Februari, Mei, Agustus, November (Kuartalan).
5. **Perantaian Indeks (Index Chaining)**:
   $$\text{Indeks}_t = \text{Indeks}_{t-1} \times \left[ \frac{\sum (\text{Adj.S}_i \times P_t)}{\sum (\text{Adj.S}_i \times P_{t-1})} \right]$$
   Di mana $P_{t-1}$ diambil langsung dari kolom `Sebelumnya` (Previous) yang sudah disesuaikan oleh BEI terhadap corporate action (stock split, right issue, dividen saham).

---

## 2. Arsitektur Avenir MCP Server

Lokasi script: `scripts/mcp/avenir_mcp_server.py`

### Tools yang Disediakan untuk Claude AI:
1. `list_sectors()`: Menampilkan daftar 11 sektor IDX-IC resmi BEI (A–K) dan IHSG (*).
2. `get_stock_eod(date, ticker, sector_code, limit)`: Menarik data penutupan, prev, volume, listed shares, dan free-float shares dari tabel `stock_prices`.
3. `get_sector_constituents_weights(date, sector_code, cap=0.09)`: Menghitung porsi bobot saham sebelum dan sesudah pangkas 9% pada tanggal evaluasi.
4. `calculate_sector_index(start_date, end_date, sector_code, base_value=100.0, cap=0.09)`: Menjalankan simulasi & kalkulasi deret indeks sektoral lengkap.
5. `query_financials(ticker)`: Menampilkan data rasio fundamental emiten dari `emiten_financials`.
6. `update_terminal_sector_data(sector_code, note)`: Menyimpan hasil kalkulasi formula baru dan memicu `php artisan terminal:build-data` otomatis.
7. `run_safe_select_query(query)`: Query read-only untuk audit skema dan integritas data.

---

## 3. Integrasi Claude Desktop

Konfigurasi pada file `claude_desktop_config.json` milik klien:
```json
{
  "mcpServers": {
    "avenir-terminal": {
      "command": "python3",
      "args": ["/path/to/avenir-new/scripts/mcp/avenir_mcp_server.py"],
      "env": {
        "DB_HOST": "127.0.0.1",
        "DB_PORT": "3306",
        "DB_DATABASE": "db_avenir_live",
        "DB_USERNAME": "user_avenir",
        "DB_PASSWORD": "..."
      }
    }
  }
}
```

---

## 4. Menu Admin Panel: `/admin/mcp-connector`

Admin Panel menyediakan 3 Tab:
1. **Integrasi Claude Desktop**: Salin konfigurasi JSON 1-klik dan daftar status tools.
2. **Kalkulator Indeks Sektoral**: Simulator visual web untuk menguji kalkulasi formula secara interaktif.
3. **Audit Kelengkapan Data**: Monitoring jumlah data EOD yang memiliki nilai `weight_for_index`.

---

## 5. Aturan Tata Kelola Data (Governance)

1. **DILARANG** memangkas (re-capping) bobot emiten setiap hari; capping hanya dilakukan pada periode evaluasi mayor.
2. **DILARANG** mengizinkan query manipulatif (`DROP`, `DELETE`, `UPDATE`, `INSERT`) pada tool `run_safe_select_query`.
3. File Excel Ringkasan Saham yang diupload ke `/admin/eod-uploads` **WAJIB** mengekstrak kolom `Weight For Index` (kolom 22) dan kode sektor (`Remarks[14]`) ke tabel `stock_prices`.
