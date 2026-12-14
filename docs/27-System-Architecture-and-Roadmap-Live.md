# 27. System Architecture & Development Roadmap (Branch `live`)

> Dokumen ini merangkum arsitektur aktual sistem **Avenir Research** pada branch `live`, alur pemrosesan data EOD/fundamental/AI, serta peta posisi pengembangan saat ini menuju target berikutnya agar pengembangan tetap terarah.

---

## 1. Arsitektur Utama Sistem (Branch `live`)

![Arsitektur Utama Sistem Branch live](images/01-arsitektur-sistem-live.png)

```mermaid
flowchart TD
    subgraph Client["Frontend Portal (Inertia + Vue 3)"]
        Pub["Publik & Konten: Berita, Artikel, Riset, Emiten Hub"]
        Intel["Market Intelligence: Desk Brief, Watchlist, Ownership, Terminal"]
        Sub["Langganan & Komunitas: Subscription, Order Desk, WA Group Modal"]
        Mitra["Portal Mitra: Artikel & Riset Kontributor"]
        Admin["Admin CMS: Konten, AI Generator, Upload EOD/XBRL, Users, Email Blast"]
    end

    subgraph Backend["Laravel Backend (API & Services)"]
        WebCtrl["Web & Admin Controllers"]
        IntelSvc["Services: MarketIntelligence, IdxFinancialReport, R2 Backup"]
        Queue["Queue Jobs & Artisan Commands"]
        MCP["MCP Server (/api/mcp + OAuth): 16 Read Tools + 4 Write Tools (Artikel & Riset)"]
    end

    subgraph Engine["Data Engine & Storage"]
        DB[("MySQL db_avenir_live")]
        Py["Python Engines: XBRL Parser, PE Series, Breadth, Confluence, Regime"]
        Datasets["Built Assets: avenir-terminal-data.js, Ownership/LBRE JSON"]
        R2["Cloudflare R2 & Local Storage"]
    end

    Pub & Intel & Sub & Mitra & Admin --> WebCtrl
    WebCtrl --> IntelSvc
    WebCtrl --> Queue
    Queue --> Py
    IntelSvc --> DB
    Py --> DB
    Py --> Datasets
    Queue --> Datasets
    Datasets --> Intel
    WebCtrl --> R2
    MCP <-->|"Read Data / Write Draft Artikel & Riset"| DB
    MCP -->|"Read Sankey & XLSX"| Datasets
```

---

## 2. Alur Pipeline Data EOD, Fundamental & AI (Branch `live`)

![Alur Pipeline Data EOD Fundamental dan AI](images/02-pipeline-data-live.png)

```mermaid
flowchart LR
    subgraph Input["Sumber Data"]
        AdmUp["Upload Admin: Ringkasan Saham, Foreign Flow, IHSG, Masterlist, KSEI"]
        XBRL["Laporan Keuangan XBRL & PDF IDX (Upload / GDrive)"]
        Ext["Eksternal: Yahoo Finance, Kurs JISDOR, Invezgo, RSS"]
    end

    subgraph Process["Pemrosesan Otomatis"]
        Cmd1["BuildTerminalDataCommand & parse_idx_xbrl.py"]
        Cmd2["BreadthService, ConfluenceService, sector_confluence.py"]
        Cmd3["BuildOwnershipDataCommand"]
        Cmd4["CalculateWatchlistCommand"]
    end

    subgraph Output["Output ke User & AI"]
        Term["Avenir Terminal (Fundamental, Sankey, Technical + IHSG, Flow)"]
        DBrief["Desk Brief (Panel 1-9, Cross-Asset, Signal Confluence)"]
        Own["Ownership Intelligence (Graph, LBRE History, EOD Portfolio)"]
        WL["Watchlist & AI Screener"]
        AICon["Claude / ChatGPT via MCP"]
    end

    AdmUp & XBRL & Ext --> Cmd1 & Cmd2 & Cmd3 & Cmd4
    Cmd1 --> Term
    Cmd2 --> DBrief
    Cmd3 --> Own
    Cmd4 --> WL
    Term & DBrief & Own --> AICon
```

---

## 3. Peta Posisi Sekarang vs Tujuan Pengembangan (Roadmap Control)

![Peta Posisi Sekarang vs Tujuan Pengembangan](images/03-roadmap-pengembangan-live.png)

```mermaid
flowchart LR
    subgraph Done["Sudah Jalan di Branch live"]
        D1["Portal Berita, Artikel, Riset & Mitra"]
        D2["Terminal: Sankey TTM + IHSG Technical & Risk"]
        D3["Desk Brief Panel 1-9 & Auto Draft AI"]
        D4["Ownership Intelligence & LBRE History Matrix"]
        D5["Subscription, WA Group Modal & Admin Tracking"]
        D6["MCP Read (16 Tools) + Write Artikel/Riset (4 Tools)"]
    end

    subgraph Next["Fokus Penyelarasan Terdekat"]
        N1["Update LQ45 & IDX30 via Upload Ringkasan Indeks BEI"]
        N2["Integrasi P/E Sektor Terminal (PE_DAILY) ke Panel 5 Desk Brief"]
        N3["Sinkronisasi Menu Watchlist & Dashboard Makro dari Demo ke Live"]
    end

    subgraph Goal["Target Lanjutan"]
        G1["Dashboard Makro Domestik & Global dengan Data Real DB"]
        G2["Integrasi Telegram Bot & Otomasi Notifikasi"]
        G3["Batch Audit 900+ Emiten via MCP & Stabilitas Data XBRL"]
    end

    Done --> Next --> Goal
```
