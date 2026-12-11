# Changelog

All notable changes to **Khattat (خطاط)** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-11

### Added

- **Core Architecture & Data Policy:**
  - Modular PSR-4 object-oriented PHP architecture under `AandsDev\Khattat`.
  - Custom database tables (`{prefix}_khattat_families` and `{prefix}_khattat_variants`) and protected `wp-content/uploads/khattat/` storage with `.htaccess` script-execution blocking.
  - Non-destructive deactivation and opt-in-only uninstall cleanup (`delete_data_on_uninstall`).
- **Font Acquisition Pipelines:**
  - **Google Fonts Integration:** Searchable built-in Persian/Arabic & Latin catalog plus live Google Fonts CSS2 API discovery, supporting both **Local Hosting** (downloading only selected weights and styles) and **Remote Loading**.
  - **Custom Font Uploader:** Upload support for `WOFF2`, `WOFF`, and `TTF` formats with binary magic-byte validation (`FontValidator`), MIME verification, multi-weight family grouping, and client-side `FontFace` preview.
  - **Smart Font Extractor:** External **Page URL** and **CSS URL** analyzer with anti-SSRF and DNS-rebinding protection (`UrlGuard`), separating **Used Fonts** (via HTML `DOMXPath` selector matching and CSS custom property resolution) from **Defined Fonts**, with user-selected local or remote import.
- **Central Font Library & Variable Fonts:**
  - Unified library filtering by source, family, weight, style, and format.
  - Pure-PHP binary `fvar` table inspection for `TTF` and `WOFF` files and table directory detection for `WOFF2` files, supporting `wght`, `wdth`, and `opsz` variable font axes.
  - Usage location tracking across all settings and **Smart Font Deletion** with active-usage warnings and Khattat-jailed file removal.
- **Typography, Colors, Custom Selectors & Responsive Tiers:**
  - Dedicated typography rules for 16 General HTML elements, 9 WooCommerce store elements, and 14 Gutenberg, Elementor, and WordPress Widget targets.
  - Independent Color System supporting `HEX`, `RGB`, `RGBA`, `HSL`, and standard CSS color keywords across body text, headings (`H1`–`H6`), paragraphs, links, buttons (`Normal`, `Hover`, `Focus`), backgrounds, and borders.
  - Structured Custom CSS Selectors manager with responsive typography and `Normal`, `:hover`, and `:focus` color properties.
  - 4-level responsive system (`Default`, `Desktop`, `Tablet`, `Mobile`) with configurable gapless breakpoints.
- **Live Preview, Performance & Localization:**
  - Scoped **Inline Live Preview** inside the admin panel and **Separate Frontend Live Preview** using an isolated user Draft State and `BroadcastChannel` synchronization.
  - Static CSS compiler (`uploads/khattat/css/khattat-frontend.css`) with zero `!important` declarations, used-only font loading, `<link rel="preload">` generation, third-party cache purge hooks, and strict Frontend-only isolation.
  - Complete bilingual interface in Persian (`fa_IR`, default RTL) and English (`en_US`, LTR) with compiled `.pot`, `.po`, and `.mo` translation files.
