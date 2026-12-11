# راهنمای کامل نصب VoldCloud Bot روی سرور اوبونتو (Ubuntu 22.04 / 24.04 LTS)

این راهنما به‌صورت مرحله‌به‌مرحله برای کاربران مبتدی تا حرفه‌ای نوشته شده است و تمام دستورات آن آماده کپی و اجرا هستند.

---

## پیش‌نیازها
- یک سرور مجازی (VPS) با سیستم‌عامل **Ubuntu 22.04 LTS** یا **Ubuntu 24.04 LTS** (حداقل ۱ گیگابایت رم، پیشنهاد ۲ گیگابایت)
- یک دامنه یا ساب‌دامنه (مثلاً `bot.yourdomain.com`) که رکورد **A** آن در DNS به آی‌پی سرور شما متصل شده باشد
- توکن ربات تلگرام (دریافت‌شده از [@BotFather](https://t.me/BotFather))
- آیدی عددی تلگرام ادمین اصلی (دریافت‌شده از [@userinfobot](https://t.me/userinfobot))

---

## مرحله ۱: اتصال به سرور با SSH

در ویندوز (PowerShell یا CMD) یا مک/لینوکس دستور زیر را اجرا کنید (به جای `SERVER_IP` آی‌پی سرور خود را بگذارید):

```bash
ssh root@SERVER_IP
```

---

## مرحله ۲: به‌روزرسانی سرور و نصب پیش‌نیاز اولیه

```bash
apt update && apt upgrade -y
apt install -y git curl unzip
```

---

## مرحله ۳: دریافت پروژه از GitHub

**روش اول (با Git — پیشنهادی):**
```bash
cd /root
git clone https://github.com/Aghorezashoon/VoldCloud-Bot.git
cd VoldCloud-Bot
```

**روش دوم (دانلود مستقیم فایل ZIP نسخه اوبونتو):**
```bash
cd /root
curl -L -o VoldCloud-Bot-Ubuntu.zip https://github.com/Aghorezashoon/VoldCloud-Bot/releases/latest/download/VoldCloud-Bot-Ubuntu.zip
unzip VoldCloud-Bot-Ubuntu.zip -d VoldCloud-Bot
cd VoldCloud-Bot
```

---

## مرحله ۴: اجرای نصب‌کننده خودکار

```bash
sudo bash ubuntu/installer/install.sh
```

نصب‌کننده به‌صورت خودکار موارد زیر را انجام می‌دهد:
1. نصب **Nginx**، **PHP 8.2/8.3-FPM** با تمام افزونه‌های موردنیاز، **MariaDB** و **Certbot**
2. پرسیدن و اعتبارسنجی آنلاین **توکن ربات تلگرام** از API تلگرام
3. دریافت **آیدی عددی ادمین اصلی** و **نام دامنه**
4. ساخت خودکار دیتابیس MySQL و کاربر اختصاصی (یا اتصال به دیتابیس موجود شما)
5. ساخت فایل امن `.env` (دسترسی `600`) و `config.php`
6. اجرای خودکار ساخت جداول و Migrationهای دیتابیس (`db/bootstrap.php`)
7. پیکربندی Nginx همراه با مسدودسازی کامل فایل‌های حساس (`.env`، `config.php`، `storage/`، `db/`)
8. دریافت خودکار گواهی **SSL رایگان Let's Encrypt**
9. ثبت خودکار **Webhook امن تلگرام** با کلید تصادفی ۴۸ کاراکتری
10. نصب و فعال‌سازی سرویس Systemd به نام **`voldcloud-bot`** جهت اجرای خودکار پس از ری‌استارت سرور

---

## مرحله ۵: اتصال به پنل‌های VPN و درگاه‌های پرداخت

پس از پایان نصب:
1. در تلگرام ربات خود را استارت کنید (`/start`).
2. وارد منوی **پنل مدیریت** شوید (یا از مرورگر آدرس `https://bot.yourdomain.com/panel/` را باز کنید).
3. از بخش **مدیریت پنل‌ها**، پنل خارجی خود (Marzban، SolidLayer، 3x-ui، Hiddify، WireGuard و...) را اضافه کنید.
4. از بخش **تنظیمات پرداخت**، کارت‌به‌کارت، زرین‌پال، کریپتو یا استارز را فعال کنید.

---

## مرحله ۶: دستورات مدیریت سرویس (Systemd)

```bash
# شروع سرویس
systemctl start voldcloud-bot

# توقف سرویس
systemctl stop voldcloud-bot

# ری‌استارت سرویس
systemctl restart voldcloud-bot

# مشاهده وضعیت سرویس
systemctl status voldcloud-bot

# مشاهده زنده لاگ‌ها
journalctl -u voldcloud-bot -f
```

---

## مرحله ۷: بررسی سلامت کامل سیستم

```bash
sudo bash /opt/voldcloud-bot/scripts/healthcheck.sh
```

این اسکریپت وضعیت Nginx، MariaDB، سرویس `voldcloud-bot`، پاسخ HTTP مینی‌اپ (`/app/`)، API و وضعیت زنده Webhook تلگرام را نمایش می‌دهد.

---

## مرحله ۸: آپدیت، بکاپ و بازیابی

### تهیه بکاپ دستی (دیتابیس + `.env` + `config.php`)
```bash
sudo bash /opt/voldcloud-bot/scripts/backup.sh
```
فایل‌های بکاپ با دسترسی امن `600` در مسیر `/var/backups/voldcloud-bot/` ذخیره می‌شوند و ۱۴ بکاپ آخر به‌صورت خودکار نگهداری می‌شوند.

### بازیابی بکاپ
```bash
sudo bash /opt/voldcloud-bot/scripts/restore.sh /var/backups/voldcloud-bot/voldcloud-backup-YYYYMMDD_HHMMSS.tar.gz
```

### آپدیت نسخه بدون حذف اطلاعات کاربران
```bash
sudo bash /opt/voldcloud-bot/scripts/update.sh
```
اسکریپت آپدیت قبل از هر تغییری یک بکاپ خودکار می‌گیرد، فایل‌های `.env` و `config.php` و دیتابیس را حفظ می‌کند، آخرین نسخه سورس را جایگزین کرده، Migrationهای جدید را اجرا می‌کند و سرویس‌ها را ری‌استارت می‌نماید.
