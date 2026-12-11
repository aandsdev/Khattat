=== Khattat ===
Contributors: aandsdev
Tags: typography, fonts, google-fonts, custom-fonts, rtl
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free WordPress plugin for managing website typography, fonts, colors, and font extraction.

== Description ==

**Khattat (خطاط)** is a 100% free and open-source WordPress typography, web font management, color customization, and smart font extraction plugin developed by **A&S Software Development Team** (https://dev.aandsglobal.com).

Khattat enables site owners and designers to control the visual appearance of text across WordPress themes, WooCommerce stores, Gutenberg blocks, Elementor widgets, and custom CSS selectors without writing code—supporting both RTL (Persian/Arabic) and LTR (English/Latin) websites.

= Key Features =

* **Google Fonts (Remote or Local Hosting):** Search and preview Google Fonts, choose exact weights and styles, and either host the selected `.woff2` files locally on your WordPress server via the Google Fonts CSS2 API or load them remotely.
* **Custom Font Uploader:** Upload `WOFF2`, `WOFF`, and `TTF` font files with binary magic-byte validation and automatic grouping of weights under a single font family.
* **Smart Font Extractor:** Analyze external Page URLs or CSS URLs with built-in anti-SSRF protection, separating **Used Fonts** (verified against the static HTML DOM via CSS selector matching) from **Defined Fonts**, and import chosen fonts locally or from their original source.
* **Central Font Library & Smart Deletion:** Filter fonts by source, family, weight, style, and format; inspect exact usage locations; and receive active-usage warnings before deleting fonts.
* **Variable Fonts Support:** Automatic OpenType `fvar` detection for variable fonts with interactive `wght`, `wdth`, and `opsz` axis controls.
* **Granular Typography & Color System:** Dedicated controls for 16 General HTML elements, 9 WooCommerce elements, 14 Gutenberg/Elementor/Widget targets, and an independent Color System (`HEX`, `RGB`, `RGBA`, `HSL`).
* **Structured Custom CSS Selectors:** Style custom selectors across Normal, `:hover`, and `:focus` states with automatic CSS specificity priority and zero `!important` abuse.
* **4-Tier Responsive Typography:** Configure `Default`, `Desktop`, `Tablet`, and `Mobile` rules with customizable breakpoints.
* **Live Preview:** Instant Inline Preview inside the settings panel plus Separate Frontend Live Preview powered by an isolated draft state.
* **Performance & Frontend-Only Output:** Compiles minified static CSS into `wp-content/uploads/khattat/css/khattat-frontend.css`, skips unused fonts, supports font preloading, purges major WordPress caching plugins on save, and never modifies WordPress Admin styles.
* **Bilingual UI (Persian RTL & English LTR):** Includes complete Persian (`fa_IR`, default) and English (`en_US`) translations switchable directly in General Settings.

= External Services =

Khattat does **not** send any telemetry, analytics, or site data to A&S Software Development Team servers. External network requests occur **only** in the following administrator-initiated scenarios:

1. **Google Fonts (`fonts.googleapis.com` and `fonts.gstatic.com`):**
   * **When used in Admin:** When an administrator previews Google Fonts in the **Khattat > Google Fonts** tab, searches for a custom Google Font family, or clicks **Add Font to Library** with **Local Hosting** selected (to download the selected `.woff2` font files to your server).
   * **When used on Frontend:** Only if an administrator explicitly adds a Google Font with **Remote Loading** selected *and* assigns that font to an active typography rule. When **Local Hosting** (recommended) is used, site visitors make zero requests to Google servers.
   * **Service Provider Policies:** [Google Privacy Policy](https://policies.google.com/privacy) and [Google Terms of Service](https://policies.google.com/terms).
2. **User-Initiated Font Extractor:**
   * **When used:** Only when an administrator manually enters an external Page URL or CSS URL in **Khattat > Font Extractor** and clicks **Analyze**, or explicitly imports a selected font. If **Use Original Source** is chosen by the administrator, the frontend `@font-face` rule will load that font from the external URL specified by the administrator.

= Official Repository =

Source code, issue tracker, and documentation are hosted on GitHub:
https://github.com/aandsdev/khattat

== Installation ==

1. Upload `khattat.zip` via **Plugins > Add New Plugin > Upload Plugin** in WordPress Admin, or extract the `khattat` directory into `/wp-content/plugins/khattat`.
2. Activate **Khattat** through the **Plugins** screen in WordPress.
3. Open **Khattat (خطاط)** from the WordPress admin menu to add fonts and configure typography and colors.

== Frequently Asked Questions ==

= Is Khattat completely free? =
Yes. Khattat is 100% free and open-source software under the `GPL-2.0-or-later` license, with no paid tiers, ads, or account requirements.

= Does Khattat change the fonts inside the WordPress Admin dashboard? =
No. Khattat strictly applies user typography and font files on the public Frontend only.

= How do I switch the Khattat interface between Persian (RTL) and English (LTR)? =
Open **Khattat > General Settings (تنظیمات عمومی)**, choose either **Persian (fa_IR)** or **English (en_US)** under Interface Language, and save settings.

= What happens to my uploaded fonts and settings on deactivation or uninstallation? =
Deactivating Khattat preserves all your settings and uploaded fonts. Uninstalling Khattat also preserves your data by default unless you explicitly check the "Permanently delete all Khattat settings, database tables, and Khattat-owned font files when uninstalling" option in General Settings.

== Changelog ==

= 1.0.0 =
* Initial public open-source release by A&S Software Development Team.
* Added Google Fonts CSS2 integration (Local Hosting and Remote Loading).
* Added Custom Font Uploader (`WOFF2`, `WOFF`, `TTF`) with binary signature verification and Variable Font (`fvar`) detection.
* Added Smart Font Extractor (`Page URL` and `CSS URL`) with anti-SSRF protection and `Used` vs. `Defined` DOM selector separation.
* Added Central Font Library with usage tracking and Smart Font Deletion.
* Added Typography Manager for General HTML, WooCommerce, Elementor, Gutenberg, and WordPress Widgets.
* Added independent Color System, structured Custom CSS Selectors (`Normal`, `Hover`, `Focus`), and 4-tier Responsive Typography.
* Added Inline Live Preview, Separate Frontend Draft Preview, and static CSS caching (`uploads/khattat/css/khattat-frontend.css`).
* Added complete Persian (`fa_IR`) and English (`en_US`) translations.

== Upgrade Notice ==

= 1.0.0 =
Initial public release of Khattat v1.0.0.
