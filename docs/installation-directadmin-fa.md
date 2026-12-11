# راهنمای کامل نصب VoldCloud Bot روی هاست اشتراکی DirectAdmin

اگر هاست وردپرسی شما از کنترل‌پنل **DirectAdmin** (پوسته Evolution یا Enhanced) استفاده می‌کند، مراحل دقیق زیر را دنبال کنید.

---

## مرحله ۱: تنظیم نسخه PHP در DirectAdmin

1. وارد پنل **DirectAdmin** شوید.
2. از منوی **Account Manager → Domain Setup** روی نام دامنه (یا ساب‌دامنه) خود کلیک کنید.
3. از بخش **PHP Version Selector** نسخه PHP را روی **PHP 8.2** یا **PHP 8.3** قرار داده و ذخیره کنید.
4. اگر گزینه **Extra Features → Select PHP Version** (CloudLinux) در هاست شما فعال است، مطمئن شوید افزونه‌های `pdo_mysql`، `curl`، `json`، `mbstring`، `openssl`، `gd` و `zip` تیک خورده باشند.

---

## مرحله ۲: فعال‌سازی گواهی SSL رایگان (Let's Encrypt)

1. وارد مسیر **Account Manager → SSL Certificates** شوید.
2. تب **Get automatic certificate from ACME Provider** (Let's Encrypt) را انتخاب کنید.
3. دامنه یا ساب‌دامنه موردنظر را انتخاب کرده و روی **Save** کلیک کنید.
4. در صفحه **Domain Setup** تیک گزینه **Force SSL with https redirect** را فعال نمایید.

---

## مرحله ۳: ساخت دیتابیس MySQL

1. از منوی **Account Manager → MySQL Management** (یا **Databases**) وارد شوید.
2. روی دکمه **Create new Database** کلیک کنید.
3. نام دیتابیس، نام کاربری و رمز عبور قوی وارد کرده و **Create Database** را بزنید.
4. نام کامل دیتابیس (مثلاً `dauser_botdb`)، نام کامل کاربر (`dauser_botuser`) و رمز عبور را یادداشت کنید.

---

## مرحله ۴: آپلود و استخراج فایل ZIP

1. از منوی **System Info & Files → File Manager** وارد شوید.
2. به مسیر زیر بروید:
   ```text
   domains / yourdomain.com / public_html
   ```
   *(یا اگر ساب‌دامنه ساخته‌اید، وارد پوشه همان ساب‌دامنه در `public_html/sub` شوید).*
3. از دکمه **+ New / Upload files** فایل `VoldCloud-Bot-WordPress-Hosting.zip` را آپلود کنید.
4. روی فایل ZIP کلیک راست (یا منوی سه‌نقطه) زده و گزینه **Extract** را انتخاب کنید.
5. پس از استخراج کامل، فایل ZIP را حذف نمایید.

---

## مرحله ۵: اجرای نصب‌کننده مرورگر (Setup Wizard)

1. آدرس زیر را در مرورگر باز کنید:
   ```text
   https://yourdomain.com/setup_wizard.php
   ```
2. نتیجه بررسی پیش‌نیازهای PHP و دسترسی پوشه‌ها را چک کنید.
3. توکن ربات تلگرام، آیدی عددی ادمین، دامنه و اطلاعات دیتابیس MySQL را وارد کرده و نصب را اجرا کنید.
4. پس از موفقیت، فایل `setup_wizard.php` را از File Manager حذف کنید (هرچند به‌طور خودکار توسط `storage/install.lock` قفل شده است).

---

## مرحله ۶: تنظیم Cron Job در DirectAdmin

1. از منوی **Advanced Features → Cron Jobs** وارد شوید.
2. روی **Create Cron Job** کلیک کنید.
3. فیلدهای زمان را به شکل زیر پر کنید:
   - برای اجرای هر ۱ دقیقه: `*` در هر ۵ فیلد (Minute, Hour, Day of Month, Month, Day of Week)
   - اگر هاست حداقل ۵ دقیقه را مجاز می‌داند: در فیلد Minute مقدار `*/5` و در چهار فیلد دیگر `*` قرار دهید.
4. در فیلد **Command** یکی از دو دستور نمایش‌داده‌شده در پایان نصب را وارد کنید:
   - **روش PHP CLI (پیشنهادی):**
     ```bash
     /usr/local/bin/php /home/YOUR_DA_USER/domains/yourdomain.com/public_html/cronbot/run.php >/dev/null 2>&1
     ```
   - **روش جایگزین HTTP (در صورت محدودیت CLI):**
     ```bash
     curl -fsS "https://yourdomain.com/cron/run_all.php?key=YOUR_CRON_SECRET_KEY" >/dev/null 2>&1
     ```
5. روی **Create** کلیک کنید.

---

## مرحله ۷: تست و بررسی نهایی

- به ربات در تلگرام `/start` بفرستید.
- آدرس `https://yourdomain.com/app/` (مینی‌اپ) و `https://yourdomain.com/panel/` (پنل مدیریت) را باز کنید.
- برای اطمینان از کارکرد Cron Job، پس از ۵ دقیقه فایل `storage/cron_status.json` را در File Manager بررسی کنید؛ باید زمان آخرین اجرا در آن ثبت شده باشد.
