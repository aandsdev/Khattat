# گزارش کنترل کیفیت (QA) و آماده‌سازی انتشار — افزونه خطاط (Khattat)

**نسخه:** `1.0.0`  
**توسعه‌دهنده:** [A&S Software Development Team](https://dev.aandsglobal.com)  
**مخزن رسمی:** [https://github.com/aandsdev/khattat](https://github.com/aandsdev/khattat)  
**وضعیت آماده‌سازی مخزن:** آماده انتشار در GitHub (همراه با فهرست شفاف موارد نیازمند تست در محیط زنده PHP / WordPress)

---

## ۱. بررسی‌ها و تست‌های اجراشده در این آماده‌سازی

تمامی موارد زیر به‌صورت مستقیم روی فایل‌های پروژه بررسی و تأیید شده‌اند:

| ردیف | مورد بررسی | وضعیت | جزئیات مشاهده‌شده |
|---|---|---|---|
| 1 | برندینگ و هویت رسمی محصول | **PASS** | هدر افزونه (`khattat.php`)، فضای نام PSR-4 (`AandsDev\Khattat`)، پنل مدیریت (`AdminManager.php`, `admin-app.php`, `admin.js`)، خروجی REST (`RestController.php`) و فایل‌های ترجمه به‌طور کامل به **A&S Software Development Team**، `https://dev.aandsglobal.com` و `https://github.com/aandsdev/khattat` به‌روزرسانی شدند. جست‌وجوی سراسری برای نام ناشر قبلی صفر نتیجه برگرداند. |
| 2 | بررسی نحوی JavaScript (`node --check`) | **PASS** | فایل `assets/js/admin.js` با دستور `node --check` بدون خطای نحوی تأیید شد (`exit code 0`). |
| 3 | بررسی گاردهای امنیتی فایل‌های PHP | **PASS** | هر ۲۳ فایل PHP پروژه دارای گارد جلوگیری از دسترسی مستقیم (`ABSPATH` در ۲۲ فایل افزونه و `WP_UNINSTALL_PLUGIN` در `uninstall.php`) هستند. |
| 4 | بررسی دسترسی‌ها، Nonce و امنیت SQL/SSRF (بازبینی ایستا) | **PASS** | تمام مسیرهای REST در `RestController.php` دارای `permission_callback` با بررسی `current_user_can( 'manage_options' )` هستند؛ `FontLibrary.php` از `$wpdb->prepare()` برای کوئری‌های پارامتردار استفاده می‌کند؛ `UrlGuard.php` و `FontValidator.php` و `CustomSelectors.php` و `ColorManager.php` پیاده‌سازی امنیتی دارند. |
| 5 | فایل‌های ترجمه (`.pot`, `.po`, `.mo`) | **PASS** | فایل‌های `languages/khattat.pot`، `languages/khattat-fa_IR.po/.mo` و `languages/khattat-en_US.po/.mo` بدون خطا و با هدر باینری معتبر `0x950412de` (۳۶۶ رشته در هر فایل `.mo`) بررسی شدند. |
| 6 | مستندات GitHub و وردپرس | **PASS** | فایل‌های `README.md` (فارسی)، `en-README.md` (انگلیسی)، `readme.txt` (سازگار با دایرکتوری وردپرس)، `LICENSE` (متن کامل `GPL-2.0-or-later`)، `CHANGELOG.md`، `CONTRIBUTING.md`، `SECURITY.md` و `.gitignore` تکمیل و لینک‌های بین آن‌ها هم‌تراز شدند. |
| 7 | اسکن فایل‌های حساس و کلیدهای محرمانه | **PASS** | هیچ کلید API، توکن، فایل `.env`، رمز عبور یا اطلاعات شخصی در مخزن وجود ندارد و موارد توسعه در `.gitignore` مسدود شده‌اند. |
| 8 | مجوز و وابستگی‌ها (`GPL-2.0-or-later`) | **PASS** | افزونه بدون کتابخانه یا کد شخص ثالث با مجوز ناسازگار توسعه یافته و متن کامل `GPL-2.0` در `LICENSE` موجود است. |
| 9 | ساختار بسته انتشار `khattat.zip` | **PASS** | فایل `khattat.zip` با پوشه ریشه `khattat/` (مسیر `khattat/khattat.php`) ساخته و با استخراج مجدد تأیید شد؛ فایل‌های `.git`، `.github` و فایل‌های موقت از بسته نهایی حذف شده‌اند. |
| 10 | ورک‌فلو CI در GitHub Actions | **PASS** | فایل `.github/workflows/ci.yml` برای بررسی نحوی PHP (`php -l`) روی PHP `7.4`–`8.3`، بررسی WordPress Coding Standards، بررسی JS، اعتبارسنجی متادیتای افزونه و `readme.txt`، بررسی فایل‌های الزامی و ساخت/تست ساختار ZIP ایجاد شد. |

---

## ۲. محیط‌ها و تست‌هایی که به‌صورت محلی در دسترس نبودند

مطابق اصل صداقت فنی، موارد زیر به دلیل نبود ابزارهای مربوطه روی محیط محلی اجرا **نشده‌اند** و باید در GitHub Actions CI و محیط زنده WordPress آزمایش شوند:

1. **اجرای `php -l` و `phpcs` (WordPress Coding Standards) به‌صورت محلی:**
   - باینری `php` و `composer` روی این سیستم نصب نبود. بنابراین بررسی نحوی PHP و WPCS به‌صورت خودکار در ورک‌فلو `.github/workflows/ci.yml` تعریف شده تا بلافاصله پس از Push در GitHub Actions اجرا شود.
2. **نصب و فعال‌سازی در محیط زنده WordPress / MySQL:**
   - سرویس‌های WordPress و MySQL در این محیط وجود نداشتند؛ بنابراین فعال‌سازی واقعی، ایجاد جداول دیتابیس، دریافت زنده فونت از `fonts.googleapis.com`، تحلیل زنده صفحه خارجی در Font Extractor و عملکرد با نسخه‌های واقعی WooCommerce و Elementor در محیط زنده تست نشده‌اند. به همین دلیل فیلد `Tested up to` در `readme.txt` تا زمان تأیید روی یک نصب زنده وردپرس درج نشده است.
3. **انتشار مستقیم در GitHub (`aandsdev/khattat`):**
   - دسترسی احرازشده به اکانت GitHub `aandsdev` در این سیستم در دسترس نیست و مخزن `https://github.com/aandsdev/khattat` هنوز به‌صورت عمومی ایجاد نشده است؛ مخزن محلی Git آماده شده و دستورات دقیق انتشار ارائه گردیده است.

---

## ۳. محدودیت‌های فنی طراحی‌شده در کد (شفاف‌سازی)

1. **تحلیل صفحات SPA / Shadow DOM در Font Extractor:** تحلیل بدون مرورگر Headless و با `DOMDocument` / `DOMXPath` در PHP انجام می‌شود؛ فونت‌هایی که صرفاً پس از اجرای JavaScript یا داخل Shadow DOM بسته استفاده می‌شوند در `Defined Fonts` استخراج می‌شوند اما ممکن است شواهد ایستای `Used Fonts` نداشته باشند.
2. **منابع فونت با محدودیت Hotlink یا مجوز تجاری:** سرورهایی که دریافت مستقیم فونت را با `401/403` مسدود می‌کنند گزارش می‌شوند و رعایت مجوز فونت‌های استخراج‌شده بر عهده مدیر سایت است.
3. **بازه محورهای Variable Font در فایل‌های WOFF2:** جداول `fvar` در `TTF` و `WOFF 1.0` در PHP بازگشایی می‌شوند؛ در `WOFF2` (فشرده‌سازی Brotli) حضور جدول `fvar` از فهرست هدر باینری تشخیص داده می‌شود.
