# DESIGN.md: HPK Maintenance (PT Hydraxle Perkasa)

## Identity & Purpose
- **Product:** Aplikasi PWA & Web Pemeliharaan Harian Mesin serta Permohonan Perbaikan (PPM) Karoseri HPK (PT Hydraxle Perkasa).
- **Audience:** Operator produksi (HP Android di lantai pabrik), Kepala Regu, Teknisi & Kepala Maintenance, serta Administrator (PC & tablet).
- **Style Direction:** Industrial Navy + Safety Amber (Android-First Factory PWA).
- **Dial:** `ENERGY 2 / RHYTHM 2 / MOTION 2`
- **Identity Motif:** High-Contrast Industrial Command Shell. App bar dan sidebar Deep Industrial Navy (`#0F2544`) berpadu aksen Safety Amber (`#F59E0B`) di atas kanvas terang bersih (`#F4F6F8`), kartu putih tegas dengan aksen batas atas semantik, angka `tabular-nums`, dan navigasi bawah bergaya Android dengan tombol Scan QR menonjol.

## Color System (Verified WCAG AA)

```css
:root {
    /* Core 1: Deep Industrial Navy Shell */
    --navy: #0F2544;           /* Sidebar, Mobile App Bar, Priority Hero (15.35:1 with white) */
    --navy-elevated: #19365E;  /* Active/hover nav item on Navy (12.13:1 with white) */
    --navy-border: #23436E;    /* Hairline divider inside Navy shell */
    --navy-text: #FFFFFF;
    --navy-muted: #CBD5E1;     /* Secondary text on Navy (10.34:1) */

    /* Core 2: Cobalt Primary Action */
    --accent: #1D4ED8;         /* Primary CTA & active tabs (6.70:1 with white) */
    --accent-hover: #1E40AF;   /* Hover/pressed CTA (8.72:1 with white) */
    --accent-soft: #EFF6FF;    /* Soft highlight pill (6.16:1 with accent text) */
    --accent-border: #BFDBFE;

    /* Deliberate Accent: Safety Amber */
    --amber: #F59E0B;          /* Active shell stripe (7.15:1 on Navy), Android Scan CTA (8.26:1 with #111827) */
    --amber-hover: #D97706;
    --amber-soft: #FEF3C7;     /* Warm highlight tint */
    --amber-ink: #111827;

    /* Neutral Workspace Canvas */
    --ground: #F4F6F8;
    --surface: #FFFFFF;
    --surface-subtle: #EAEFF5;
    --ink: #111827;            /* Primary text (16.37:1 on ground, 17.74:1 on white) */
    --muted: #4B5563;          /* Secondary text (6.98:1 on ground, 7.56:1 on white) */
    --line: #DCE2EA;
    --border-control: #7C8594; /* Input border (3.72:1 on white) */

    /* Functional Semantic States Only */
    --ok: #166534;
    --ok-soft: #DCFCE7;        /* 6.49:1 */
    --ok-border: #86EFAC;
    --ng: #B91C1C;
    --ng-soft: #FEE2E2;        /* 5.30:1 */
    --ng-border: #FCA5A5;
    --warn: #92400E;
    --warn-soft: #FEF3C7;      /* 6.37:1 */
    --warn-border: #FCD34D;
    --neutral-badge: #374151;
    --neutral-soft: #E5E7EB;
}
```

## Typography
- **Font Family:** `"Segoe UI", system-ui, -apple-system, BlinkMacSystemFont, sans-serif` (zero CDN agar tetap instan offline/LAN pabrik).
- **Scale:** Fluid `clamp()` headings, body `15px` (`1.55`), `tabular-nums` pada seluruh angka KPI, tanggal, dan kode mesin.

## Radius, Elevation & Motion (`MOTION 2`)
- **Radius hierarchy:** `4px` badge, `8px` input & tombol, `12px` kartu & panel, `18px 18px 0 0` Android bottom sheet.
- **Elevation:** Kartu bersih dengan border tipis + bayangan sangat ringan pada kartu interaktif saat hover; bayangan tegas khusus pada Android Bottom Sheet & tombol aksi melayang.
- **Motion (`MOTION 2`):** Transisi responsif `140ms-200ms` pada tombol tekan (`scale(0.98)`), hover kartu, slide-up bottom sheet Android, dan top navigation progress bar `#F59E0B`. Seluruh gerak berhenti total pada `prefers-reduced-motion: reduce`.

## PWA & Android App Shell
- Installable via `manifest.webmanifest` (`display: standalone`, `display_override: ["fullscreen", "standalone", "minimal-ui"]`, `theme_color: #0F2544`).
- Auth-safe Service Worker (`sw.js`): cache-first aset statis, network-first navigasi HTML dengan fallback `/offline.html`.
- Monogram `"H"` industri (Navy `#0F2544` + putih + aksen Safety Amber `#F59E0B`) untuk ikon `192`, `512`, `maskable`, `apple-touch-icon`, dan `SVG`.
