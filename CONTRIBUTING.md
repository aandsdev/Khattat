# Contributing to Khattat (خطاط)

Thank you for your interest in contributing to **Khattat**, an open-source WordPress typography and font management plugin maintained by **A&S Software Development Team**.

---

## Ways to Contribute

- Reporting bugs and reproducible edge cases
- Suggesting practical typography, accessibility, performance, or compatibility improvements
- Submitting pull requests for bug fixes, translations, selector updates, or test coverage

> **Security Issues:** Do **not** report security vulnerabilities in public GitHub issues. Please follow the responsible disclosure process in [SECURITY.md](SECURITY.md).

---

## Development Workflow

### 1. Fork the Repository

1. Visit [https://github.com/aandsdev/khattat](https://github.com/aandsdev/khattat) and click **Fork**.
2. Clone your fork locally into a WordPress `wp-content/plugins/` directory or standalone workspace:

```bash
git clone https://github.com/<your-username>/khattat.git
cd khattat
```

### 2. Create a Feature or Fix Branch

Create a focused branch from `main` using a descriptive prefix:

- `fix/<short-description>` for bug fixes (e.g., `fix/extractor-relative-import-url`)
- `feat/<short-description>` for enhancements (e.g., `feat/woocommerce-block-cart-selectors`)
- `docs/<short-description>` for documentation updates
- `i18n/<short-description>` for translation improvements

```bash
git checkout -b fix/short-description
```

### 3. Follow Coding & Architecture Standards

- **PHP & WordPress Standards:**
  - Maintain PHP `7.4+` compatibility (`7.4` through `8.3`).
  - Use the `AandsDev\Khattat` PSR-4 namespace under `includes/`.
  - Follow [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/) (tabs for indentation, Yoda conditions where appropriate, strict sanitization on input, escaping on output, `$wpdb->prepare()` for SQL queries, capability checks with `current_user_can( 'manage_options' )`, and nonce verification).
  - Run PHPCS with WordPress Coding Standards (`WordPress` standard) locally if `phpcs` is installed.
- **CSS & Frontend Isolation:**
  - Never load user typography styles inside `wp-admin` or `wp-login.php`.
  - Enqueue admin scripts/styles strictly on Khattat's own admin screen (`toplevel_page_khattat`).
  - Preserve the standard CSS specificity hierarchy (`Custom Selectors` > `Components` > `General` > `Theme`) and avoid introducing `!important`.
- **Internationalization (i18n):**
  - Every user-facing string must use WordPress translation functions with text domain `'khattat'`.
  - Keep both Persian (`fa_IR`) and English (`en_US`) translations complete in `languages/`.
- **Zero Bloat & Privacy:**
  - Do not introduce external tracking, telemetry, ads, or unnecessary runtime third-party libraries.

### 4. Run Quality Checks

Before opening a pull request, run syntax and packaging checks:

```bash
# 1. Validate PHP syntax across all plugin PHP files
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l

# 2. Validate JavaScript syntax
node --check assets/js/admin.js

# 3. (Optional) Run WordPress Coding Standards if phpcs + WPCS are installed
phpcs --standard=WordPress-Extra --exclude=WordPress.Files.FileName --extensions=php --ignore=vendor,node_modules .

# 4. Build a clean distributable ZIP with top-level khattat/ directory
git archive --format=zip --prefix=khattat/ -o khattat.zip HEAD
```

### 5. Submit a Pull Request

1. Commit your changes with a clear, concise commit message explaining *what* changed and *why*.
2. Push your branch to your fork and open a Pull Request against `aandsdev/khattat` (`main`).
3. Include in your PR description:
   - The problem solved or improvement introduced
   - Testing steps performed (including PHP & WordPress versions tested)
   - Any RTL/LTR or responsive UI impact

---

## Reporting Bugs

Open an issue at [https://github.com/aandsdev/khattat/issues](https://github.com/aandsdev/khattat/issues) and include:

1. **Environment:** WordPress version, PHP version, active theme, and relevant plugins (e.g., WooCommerce, Elementor).
2. **Steps to Reproduce:** Clear step-by-step instructions.
3. **Expected vs. Actual Behavior:** What should happen versus what occurred, including any browser console or PHP error log messages (with sensitive paths redacted).

---

## Suggesting Improvements

Open a feature discussion or issue explaining the use case, how it fits Khattat's minimalist WordPress Admin design language, and how it maintains Frontend performance and backward compatibility.

---

## License

By contributing to Khattat, you agree that your contributions will be licensed under the project's **GPL-2.0-or-later** license ([LICENSE](LICENSE)).
