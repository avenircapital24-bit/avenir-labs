# 28. System Architecture & Merge Plan: Branch `master` (`demo`) → `live`

> Dokumen ini memetakan kondisi arsitektur **branch `master` (`demo.researchavenir.com`)** dibandingkan dengan **branch `live` (`researchavenir.com`)**, sehingga tim tahu **fitur mana yang siap di-merge ke `live`**, **fitur mana yang masih perlu diselesaikan sebelum merge**, dan **fitur `live` mana yang perlu disinkronkan kembali ke `demo`**.

---

## 1. Arsitektur Dashboard Makro & Tab Pasar Saham (Branch `master` / `demo`)

![Arsitektur Dashboard Makro di Branch Demo](images/04-arsitektur-demo-branch.png)

```mermaid
flowchart TD
    Nav["Navbar V2: Dropdown Dashboard Makro"] --> Dom["/dashboard-makro/domestik (DashboardMakroController::domestik)"]
    Nav --> Glob["/dashboard-makro/global (DashboardMakroController::global)"]
    Redir["/desk-brief (Redirect)"] --> Dom

    subgraph ShowVue["DashboardMakro/Show.vue (Native Inertia + Vue)"]
        MacroFrame["Iframe Makro: /dashboard-makro/raw/domestik (6 Tab Makro Statis)"]
        PasarVue["Tab Pasar saham: DeskBriefIndex (:bare='true', Native Vue tanpa iframe)"]
    end

    Dom --> ShowVue
    MacroFrame -->|"postMessage (dm-tab-change: pasar)"| PasarVue
    PasarVue -->|"fetch JSON"| PasarAPI["GET /dashboard-makro/pasar-saham-data (DeskBriefController::data)"]
    PasarAPI --> DBDemo[("MySQL db_avenir (Synced dari db_avenir_live)")]
    Glob --> GlobFrame["Iframe Global: /dashboard-makro/raw/global (global.html Statis)"]
```

---

## 2. Peta Kondisi Merge: `demo` (`master`) vs `live`

![Peta Strategi Merge Demo ke Live](images/05-merge-strategy-demo-vs-live.png)

```mermaid
flowchart LR
    subgraph DemoOnly["Ada di Demo (master) - Belum di Live"]
        M1["Navbar Dropdown: Dashboard Makro (Domestik & Global)"]
        M2["DashboardMakroController & Show.vue (Native Tab Pasar Saham tanpa nested iframe)"]
        M3["domestik.html & global.html (6 Tab Makro masih DATA STATIS)"]
        M4["Rencana: Penyesuaian Menu Watchlist Demo"]
    end

    subgraph Gate["Syarat Sebelum Merge ke Live"]
        G1{"Data Makro Domestik & Global sudah real DB?"}
        G2{"Menu Watchlist Demo sudah final & teruji?"}
    end

    subgraph LiveOnly["Ada di Live - Belum di Demo (master)"]
        L1["MCP Write Tools: create/update Artikel & Riset + UUID fix"]
        L2["Terminal: IHSG di Technical & Risk Search"]
        L3["WA Group Floating Modal & Admin Tracking"]
        L4["Ownership Intelligence v2, LBRE History & Sync GOLD/BRENT"]
    end

    M1 & M2 --> G1
    M3 -->|"Tahap 2: Ganti statis ke DB/API"| G1
    M4 --> G2
    G1 -->|"SIAP (Selective Merge / Cherry-pick)"| LiveTarget["Branch live (Production)"]
    G2 -->|"SIAP (Selective Merge / Cherry-pick)"| LiveTarget
    L1 & L2 & L3 & L4 -->|"Sync balik ke master agar Demo tidak tertinggal"| DemoSync["Branch master (Demo)"]
```

---

## 3. Daftar Checklist Keputusan Merge (`demo` → `live`)

| Fitur / Modul | Status di `master` (`demo`) | Status di `live` | Keputusan Merge |
| :--- | :--- | :--- | :--- |
| **Navbar Dropdown Dashboard Makro** | Aktif (menggantikan link Desk Brief) | Belum ada (masih link Desk Brief) | **Tunggu** sampai Data Makro & Watchlist demo final |
| **Tab `Pasar saham` Native Vue (tanpa nested iframe)** | Aktif (`eb00a012`, `7fb401dc`) | Belum ada (`/desk-brief` masih langsung) | **Siap Merge** bersamaan dengan Dashboard Makro |
| **Konten 6 Tab Makro (`domestik.html`, `global.html`)** | Masih HTML statis | Belum ada | **Jangan merge dulu** sebelum ada backend data real (atau disepakati tampil sebagai fase awal) |
| **Perbaikan Desk Brief (`DeskBriefController`, `BreadthService`, `DeskBrief/*.vue`)** | Sudah disinkronkan dari `live` (`7fb401dc`) | Aktif | Sudah sama |
| **MCP Write (`create/update` Artikel & Riset), Terminal IHSG, WA Modal, Ownership LBRE** | Belum ada | Aktif (`1473c8c2`, `5c8ee341`, dll.) | **Sync dari `live` → `master`** agar `demo` tidak tertinggal |

> **Aturan Aman:** Hindari `git merge master` langsung ke `live` secara mentah karena banyak fitur terbaru di `live` (MCP Write, Terminal IHSG, WA Modal, Ownership v2) belum ada di `master`. Gunakan **selective merge / cherry-pick** per fitur yang sudah teruji, atau merge `live` → `master` lebih dulu untuk uji coba terpadu di server `demo`.
