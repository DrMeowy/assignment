# ENEB — Digital Game Keys Marketplace

Full-stack Eneba-style digital game marketplace built with **React + TypeScript (Vite)**, a zero-dependency **PHP 8.3 REST API**, and **SQLite 3.54 (WAL + FTS5 + Trigram)**.

## Key Features
- **100% DB-backed homepage**: `GET /api/home/layout` returns ordered block descriptors; each block independently fetches its own endpoint (`/api/home/blocks/hero`, `/flash-deals`, `/trending`, `/categories`, `/promo-banners`, `/best-sellers`, `/under-10`, `/gift-cards`, `/coming-soon`, `/trust-badges`). Navigation, announcement bar, and footer are served from SQLite `site_config`.
- **Catalog with filters & sorting**: Multi-select platform, genre, region, product type, price range, instant delivery, minimum discount, in-stock filter, dynamic facet counts, and pagination.
- **Hybrid Fuzzy Search**: SQLite FTS5 BM25 + FTS5 trigram substring + PHP Levenshtein typo fallback with acronym aliases (`BG3`, `RDR2`, `GTAV`, `eldn rign` → `Elden Ring`, `forz 5` → `Forza Horizon 5`) and DB-backed trending queries.
- **Multi-seller Product Pages**: Compare competing offers by seller rating, platform, region, edition, delivery type, and live key stock.
- **Eneba-style UI**: Fixed-height product cards with sliding hover actions (**Add to cart** / **View offers**) and bookmark wishlist ribbon, left slide-out Categories drawer, wide hero spotlight, minimal white platform icon row, and anchored desktop cart pop-out (navigates directly to `/cart` on mobile `<= 860px`).
- **Guest Cart → Auth Merge → Checkout → Simulated Payment → Key Vault**:
  - Guests can browse and add offers to cart via an HttpOnly `eneb_guest` cookie.
  - Checkout requires authentication; logging in or registering merges the guest cart automatically.
  - Orders reserve AES-256-GCM encrypted keys atomically inside `BEGIN IMMEDIATE` SQLite transactions.
  - Simulated payment gateway supports **Approve**, **3D Secure Challenge**, **Decline** (releases keys), and **Timeout** (releases keys).
  - Fulfilled keys stay masked until explicitly revealed and audited in `key_reveal_logs`.

## Prerequisites
- **PHP 8.3+** with `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `json`, `ctype` (no Composer required)
- **Node.js 20+** and `npm`

---

## Setup & Run Commands

### Windows (PowerShell)

**One-command launcher:**
```powershell
.\scripts\dev.ps1
```

**Or run manually:**
```powershell
# Use WinGet PHP 8.3 if php is not on PATH
$php = if (Get-Command php -ErrorAction SilentlyContinue) { "php" } else { "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }

# 1. Initialize & seed SQLite DB
& $php backend/bin/init-db.php --fresh

# 2. Install frontend dependencies (first time only)
cd frontend
npm.cmd install
cd ..

# 3. Terminal 1 — Start PHP 8.3 REST API
& $php -S 127.0.0.1:8080 -t backend/public backend/public/router.php

# 4. Terminal 2 — Start React frontend
cd frontend
npm.cmd run dev
```

### macOS

```bash
# Install prerequisites (if needed)
brew install php@8.3 node

# 1. Initialize & seed SQLite DB
php backend/bin/init-db.php --fresh

# 2. Install frontend dependencies (first time only)
npm --prefix frontend install

# 3. Terminal 1 — Start PHP 8.3 REST API
php -S 127.0.0.1:8080 -t backend/public backend/public/router.php

# 4. Terminal 2 — Start React frontend
npm --prefix frontend run dev
```

### Linux (Ubuntu / Debian)

```bash
# Install prerequisites (if needed)
sudo apt update && sudo apt install -y php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-xml nodejs npm

# 1. Initialize & seed SQLite DB
php backend/bin/init-db.php --fresh

# 2. Install frontend dependencies (first time only)
npm --prefix frontend install

# 3. Terminal 1 — Start PHP 8.3 REST API
php -S 127.0.0.1:8080 -t backend/public backend/public/router.php

# 4. Terminal 2 — Start React frontend
npm --prefix frontend run dev
```

Open **http://localhost:5173** (Vite proxies `/api` and `/assets` to `http://127.0.0.1:8080`).

---

## Running Tests

### Backend Test Suite (`tests/run.php`)
Runs **40 automated checks** covering fuzzy search, catalog filters (`price_min`, `price_max`, `discount_min`, sorting, cross-platform isolation, facets), cart/coupons/guest-to-user merge, checkout/simulated payment/3DS/expiry/key reveal/cross-user auth guards, homepage blocks, and Steam CDN + local SVG fallback integrity.

It uses an **isolated temporary SQLite database** that is automatically deleted when the script finishes — your working `backend/database/marketplace.sqlite` is never touched or reset.

**macOS / Linux:**
```bash
php tests/run.php
```

**Windows (PowerShell):**
```powershell
$php = if (Get-Command php -ErrorAction SilentlyContinue) { "php" } else { "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }
& $php tests/run.php
```

### Frontend Typecheck & Production Build
```bash
# macOS / Linux
npm --prefix frontend run typecheck && npm --prefix frontend run build
```
```powershell
# Windows (PowerShell)
npm.cmd --prefix frontend run typecheck; if ($LASTEXITCODE -eq 0) { npm.cmd --prefix frontend run build }
```

---

## Seeded Test Data
- **Demo Buyer**: `demo@eneb.local` / `DemoPass123!` (includes 1 pre-fulfilled historical order in Key Vault)
- **Promo Codes**: `SAVE10` (10% off €15+), `WELCOME5` (€5 off €20+), `ENEB20` (20% off €30+)
- **Artwork**: 20 Steam products use verified Steam CDN art URLs with automatic `onError` fallback to locally generated SVGs under `backend/public/assets/`. The 4 gift cards/subscriptions use local SVGs directly.
