[فارسی](README.md) | [English](en-README.md)

# Khattat (خطاط)

**Free and Open-Source WordPress Plugin for Typography, Fonts, Colors, and Smart Font Extraction**

---

## Introduction

**Khattat (خطاط)** is a 100% free, open-source WordPress plugin developed by **A&S Software Development Team**. It enables site owners and web designers to manage website web fonts, element typography, text colors, responsive font rules, and external font extraction in a unified, bilingual (Persian RTL and English LTR), standards-compliant admin interface without writing code.

Khattat contains no paid tiers, no advertisements, no feature locks, no account requirements, and zero telemetry. Styles and fonts configured in Khattat are applied **strictly on the public Frontend**, leaving the WordPress Admin dashboard (`wp-admin`) and authentication screens (`wp-login.php` / `wp-register.php`) completely untouched.

---

## Key Features

- **Three Independent Font Acquisition Methods:** Full support for **Google Fonts**, **Custom Font Upload** (`WOFF2`, `WOFF`, `TTF`), and **Font Extractor** (extracting fonts from a Page URL or CSS URL).
- **Central Font Library:** Stores and groups font families and variants in dedicated database tables with live previews, multi-criteria filtering, active usage location tracking, and Smart Deletion.
- **Variable Fonts Support:** Pure-PHP binary inspection of OpenType `fvar` tables in `TTF` and `WOFF` files and WOFF2 table directory headers, exposing interactive `wght`, `wdth`, and `opsz` variation axis sliders.
- **Granular Typography Management Across 3 Groups:** 16 General HTML elements, 9 **WooCommerce** store elements, and 14 **Gutenberg**, **Elementor**, and WordPress Widget targets.
- **Independent Color Management System:** Configure body text, headings, paragraphs, links, buttons across Normal/`Hover`/`Focus` states, backgrounds, and borders using `HEX`, `RGB`, `RGBA`, `HSL`, or standard CSS color keywords.
- **4-Tier Responsive Settings:** Configure `Default`, `Desktop`, `Tablet`, and `Mobile` rules with customizable, gapless pixel breakpoints.
- **Structured Custom CSS Selectors:** Target arbitrary selectors with responsive typography plus `Normal`, `:hover`, and `:focus` color rules and deterministic specificity without using `!important`.
- **Dual Live Preview:** Instant **Inline Preview** inside the admin panel paired with a **Separate Frontend Preview** powered by an isolated user Draft State.
- **Cache Management & Performance Optimization:** Compiles and minifies static CSS into `khattat-frontend.css`, skips unused library fonts on the frontend, emits `<link rel="preload">` tags, and triggers cache purge hooks for popular WordPress caching plugins.
- **Complete Bilingual Interface (Persian RTL & English LTR):** Defaults to Persian (RTL) with one-click switching to English (LTR) inside General Settings, bundled with `.pot`, `.po`, and `.mo` translation files.
- **Additional Documentation:** [Installation Guide](docs/INSTALLATION.md) · [User Guide](docs/USER-GUIDE.md) · [QA Report & Limitations](docs/QA-REPORT.md) · [Changelog](CHANGELOG.md)

---

## Font Management

Under **Font Library**, all fonts added through any of the three sources (`Google Fonts`, `Upload`, and `Extracted`) are managed in one unified workspace:

- **Automatic Family Grouping:** Different weights and styles (`100`–`900`, `normal`, and `italic`) are organized under unified font family records (`{prefix}_khattat_families` and `{prefix}_khattat_variants`).
- **Search & Multi-Filter Controls:** Filter fonts by source, family name, weight, style, and format (`WOFF2`, `WOFF`, `TTF`, `CSS2`).
- **Live Preview & Metadata Editing:** Preview custom Persian and English sample text, rename font families (automatically updating all referencing typography and custom selector settings), update fallback stacks (`Fallback Stack`), and toggle `Preload` per variant.
- **Usage Location Tracking:** Inspect the exact general elements, WooCommerce components, builder targets, and custom selectors currently referencing each font family.
- **Smart Font Deletion:** Before deleting a family or individual variant, Khattat checks active usage across all settings and displays a warning listing exact usage locations if the font is in use. Deletion removes only Khattat-owned local files inside `wp-content/uploads/khattat/fonts/`.

---

## Google Fonts

Under the **Google Fonts** tab, you can browse the built-in Persian/Arabic and Latin catalog or search any valid Google Font name to query the **Google Fonts CSS2 API** live:

- **Granular Weight & Style Selection:** Select only the exact weights (`100`–`900`) and styles (`normal` / `italic`) your site needs before adding the font to the library.
- **Two Flexible Loading Modes:**
  - **Local Hosting (Recommended):** Khattat fetches only the selected weights and styles via the CSS2 API, verifies their binary font signatures, and stores them locally under `wp-content/uploads/khattat/fonts/google/`. Site visitors make zero runtime requests to Google servers.
  - **Remote Loading:** Registers the Google Fonts CSS2 stylesheet URL and loads it on the frontend only when the font is actively assigned to an enabled typography rule or custom selector.

---

## Custom Font Upload

Under the **Upload Font** tab, you can host custom font files directly on your WordPress server:

- **Supported Formats:** Accepts `.woff2`, `.woff`, and `.ttf` files up to 15 MB per file.
- **Multi-Layer Security Validation (`FontValidator`):** Verifies file extensions, MIME types, minimum/maximum file sizes, true binary magic-byte signatures (`wOF2`, `wOFF`, `\x00\x01\x00\x00`, or `true`), and blocks mismatched extensions or embedded executable payloads (`<?php`, `<script`).
- **Automatic Multi-Weight Grouping:** Uploading multiple weights (such as `400` and `700`) with the exact same family name automatically attaches them as variants of the same family.
- **Automatic Variable Font Detection:** Inspects binary `fvar` tables in `TTF` and `WOFF` files and table directories in `WOFF2` files to detect variable axes and weight ranges automatically.
- **Client-Side Pre-Upload Preview:** Renders a live browser preview of the selected font file before uploading it to the server.

---

## Font Extractor

The **Font Extractor** tab inspects external web pages or stylesheets in two distinct input modes:

- **Page URL Mode:** Fetches the target HTML page, discovers `<link rel="stylesheet">` files, follows `@import` rules (up to depth 2 within a 15-stylesheet cap), parses inline `<style>` blocks, resolves CSS custom properties (`var(--...)`), and matches CSS selectors against the HTML DOM (`DOMXPath`).
- **CSS URL Mode:** Fetches an external stylesheet directly along with nested `@import` rules to extract all `@font-face` declarations.
- **Clear Separation of Used Fonts vs. Defined Fonts:**
  - **Used Fonts:** Fonts that have an `@font-face` declaration **and** concrete DOM evidence where matching CSS selectors (or inline `style="..."` attributes) apply them to elements present in the static HTML DOM, displaying matched selectors and element counts.
  - **Defined Fonts:** All `@font-face` definitions discovered across inspected stylesheets, including defined-only fonts with no static DOM matches.
  - **Transparent Technical Scope:** Because extraction runs safely on the server in PHP without a headless browser, elements injected exclusively at runtime by client-side JavaScript or inside closed Shadow DOM trees may lack static DOM evidence; Khattat discloses these boundaries clearly in every extraction report.
- **Anti-SSRF Protection (`UrlGuard`):** Enforces `http`/`https` schemes and standard ports `80`/`443`, blocks `localhost`, internal hostnames, private/reserved IPv4 & IPv6 ranges and cloud metadata endpoints, pins resolved IPs at the cURL layer (`CURLOPT_RESOLVE`) against DNS rebinding, validates every HTTP redirect hop manually, and enforces strict timeout and response-byte limits.
- **User-Controlled Library Import:** No external font files are downloaded automatically during analysis. Users choose which fonts to import and select per item between **Download & Host Locally** (saved into `uploads/khattat/fonts/extracted/` after binary validation) or **Use Original Source**.

---

## Typography Management

Under **Typography**, element rules are organized into three dedicated groups (`ElementsRegistry`):

1. **General Site Elements (16 elements):** `Body`, `Paragraph`, `H1` through `H6`, `Links`, `Buttons`, `Inputs`, `Textareas`, `Labels`, `Lists`, `Blockquotes`, and `Tables`.
2. **WooCommerce Store Elements (9 elements):** `Product Title`, `Product Price`, `Sale Price`, `Product Description`, `Product Categories`, `Product Buttons`, `Product Meta`, `Cart`, and `Checkout`.
3. **Elementor, Gutenberg & Widgets (14 elements):** Gutenberg core blocks (`Post Title`, `Heading`, `Paragraph`, `Button`, `Quote`, `Navigation`), WordPress widgets (`Widgets`, `Widget Titles`), and Elementor widgets (`Heading`, `Text Editor`, `Button`, `Nav Menu`, `Icon/Image Box`, `Accordion/Tabs`).

Each element supports `Font Family`, `Font Size`, `Font Weight`, `Font Style`, `Line Height`, `Letter Spacing`, `Text Decoration`, `Text Transform`, and interactive `wght`, `wdth`, and `opsz` sliders when a Variable Font is selected.

---

## Color Management

Under **Colors**, Khattat provides a dedicated color subsystem (`ColorManager`) separate from typography rules:

- **Text & Headings:** General body text color, paragraph color, global headings color (`H1`–`H6`), and individual overrides for `H1` through `H6`.
- **Links:** Normal state and `:hover` state colors.
- **Buttons:** Independent text, background, and border colors for **Normal**, **Hover (`:hover`)**, and **Focus (`:focus`)** states.
- **General Surfaces:** Page background color (`Body Background`) and general element/table border color.
- **Validated CSS Color Formats:** Supports `HEX` (`#rgb`, `#rgba`, `#rrggbb`, `#rrggbbaa`), `rgb()`/`rgba()`, `hsl()`/`hsla()`, and standard safe CSS color keywords with strict server-side validation.

---

## Responsive Settings

Across **Responsive Settings**, Typography cards, and Custom Selectors, Khattat supports four responsive tiers:

- **`Default`:** Base rules applied globally without a `@media` query.
- **`Desktop`:** `@media (min-width: 1025px)` by default.
- **`Tablet`:** `@media (min-width: 768px) and (max-width: 1024px)` by default.
- **`Mobile`:** `@media (max-width: 767px)` by default.

Any typography property left unset on `Desktop`, `Tablet`, or `Mobile` automatically inherits the `Default` tier value through the CSS cascade. Breakpoints can be customized while automatically enforcing gapless, non-overlapping ranges (`tablet_min = mobile_max + 1`, `desktop_min = tablet_max + 1`).

---

## Custom CSS Selectors

Under **Custom Selectors**, you can style arbitrary theme or plugin selectors (such as `.product-title` or `#main-content p`)—up to 100 rules—without exposing raw CSS injection vectors:

- **Structured Controls:** Configure responsive typography, variable font axes, and text, background, and border colors across **Normal**, **`:hover`**, and **`:focus`** states.
- **Admin Protection:** Blocks targeting `#wpadminbar` and `.wp-admin` as well as unsafe CSS characters/tokens (`{`, `}`, `;`, `@`, `url(`, `<`).
- **Standard Specificity Hierarchy (Zero `!important` Abuse):** Compiled CSS follows deterministic cascade priority without `!important`:
  1. **Priority 1:** Custom CSS Selectors (`:root body.khattat-active <selector>`)
  2. **Priority 2:** WooCommerce, Elementor, Gutenberg & Widget rules (`html body.khattat-active ...`)
  3. **Priority 3:** General typography & colors (`body.khattat-active ...`)
  4. **Priority 4:** Active theme defaults

---

## Live Preview

Khattat provides two complementary live preview mechanisms before publishing changes:

1. **Inline Live Preview:** Inside the Typography, Colors, and Custom Selectors tabs, sample previews (including interactive Hover and Focus testing for Custom Selectors) update instantaneously as you edit controls.
2. **Separate Frontend Live Preview:** Clicking **Live Preview** in the top bar opens your live site frontend in a new window using a nonce-authenticated URL, an isolated per-user Draft State transient, and real-time `BroadcastChannel` synchronization—without affecting regular site visitors until you click **Save Settings**.

---

## Cache & Optimization

Under **Performance & Cache**, you can control frontend asset generation and optimization:

- **Static Cached CSS File:** Compiles and writes CSS into `wp-content/uploads/khattat/css/khattat-frontend.css` with a content-hash version query (`?ver=<hash>`), preventing dynamic CSS regeneration on visitor page loads.
- **Minification & Used-Only Font Loading:** Toggle CSS minification, configure `font-display` (`swap`, `auto`, `block`, `fallback`, `optional`), and enable **Load Only Used Fonts** so unused library fonts are excluded from frontend `@font-face` output and Google CSS2 links.
- **Font Preloading:** Variants marked for `Preload` emit `<link rel="preload" as="font" ... crossorigin>` early in `wp_head`.
- **Cache Plugin Compatibility:** Saving settings or clicking **Purge Cache & Regenerate CSS** triggers cache flush hooks for **WP Rocket**, **LiteSpeed Cache**, **W3 Total Cache**, **WP Super Cache**, **Autoptimize**, **WP Fastest Cache**, and **SiteGround Optimizer**, plus `wp_cache_flush()`.
- **Strict Frontend-Only Isolation:** Admin scripts and styles load exclusively on Khattat's own admin page (`toplevel_page_khattat`), and user typography styles are never loaded in `wp-admin` or `wp-login.php`.

---

## Installation

### Method 1: Install from Release ZIP (Recommended)

1. Download `khattat.zip` from the [GitHub Releases](https://github.com/aandsdev/khattat/releases) page.
2. In WordPress Admin, navigate to **Plugins > Add New Plugin > Upload Plugin**.
3. Select `khattat.zip` and click **Install Now**.
4. Click **Activate Plugin**.
5. Open **Khattat (خطاط)** from the WordPress admin sidebar.

### Method 2: Clone Directly from GitHub

```bash
cd /path/to/wordpress/wp-content/plugins
git clone https://github.com/aandsdev/khattat.git
```

Then activate **Khattat** from the **Plugins** screen in WordPress Admin.

---

## Usage Guide

1. **Language & General Settings:** After activation, Khattat defaults to **Persian (`fa_IR`, RTL)**. Under **General Settings**, you can switch the plugin interface to **English (`en_US`, LTR)**, export or import full `.json` configuration backups, or reset typography and color settings without deleting uploaded fonts.
2. **Add Fonts:** Use **Google Fonts**, **Upload Font**, or **Font Extractor** to add fonts into the **Font Library**.
3. **Configure Typography & Colors:** Use **Typography**, **Colors**, and **Custom Selectors** to assign fonts, sizes, weights, variable axes, and colors across `Default`, `Desktop`, `Tablet`, and `Mobile`.
4. **Preview & Publish:** Verify changes in **Live Preview**, then click **Save Settings** to rebuild and cache the optimized frontend stylesheet.
5. **Data Retention Policy:** Deactivating Khattat preserves all settings and font files. On plugin deletion (`uninstall.php`), database tables and files under `uploads/khattat/` are removed **only** if the administrator explicitly opted in under General Settings.

---

## Technical Requirements

- **WordPress:** `6.0` or higher
- **PHP:** `7.4` or higher
- **Recommended PHP Extensions:**
  - `dom` and `libxml` (required for HTML DOM analysis in Font Extractor Page URL mode)
  - `curl` and `openssl` (required for HTTPS Google Fonts downloads and Font Extractor requests with IP pinning)
  - `zlib` (optional, enables binary `fvar` decompression for `WOFF 1.0` files)
  - `fileinfo` (optional, provides secondary MIME inspection during uploads)
- **Filesystem Permissions:** Writable `wp-content/uploads/` directory so Khattat can create `wp-content/uploads/khattat/` (protected by `.htaccess` script-execution denial rules and `index.php` guards).

---

## Screenshots

> No screenshots are bundled in the repository yet. Screenshots of the Persian (RTL) and English (LTR) admin screens can be added once captured from a live WordPress installation.

---

## Developer Information

- **Product Name:** Khattat (خطاط)
- **Developer / Publisher:** A&S Software Development Team
- **Official Website:** [https://dev.aandsglobal.com](https://dev.aandsglobal.com)
- **GitHub Account:** [@aandsdev](https://github.com/aandsdev)
- **Official Repository:** [https://github.com/aandsdev/khattat](https://github.com/aandsdev/khattat)

Contributions are welcome via [CONTRIBUTING.md](CONTRIBUTING.md). To report security issues responsibly, please follow [SECURITY.md](SECURITY.md).

---

## License

**Khattat** is 100% free and open-source software licensed under the **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)**. See [LICENSE](LICENSE) for the full license text.
