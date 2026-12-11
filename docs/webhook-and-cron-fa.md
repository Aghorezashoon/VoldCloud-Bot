# راهنمای تنظیم Webhook تلگرام و Cron Job

---

## بخش اول: Webhook تلگرام (Telegram Webhook)

در هر دو نسخه **Ubuntu** و **WordPress Hosting**، ربات برای دریافت آنی پیام‌های کاربران از **Telegram Webhook** استفاده می‌کند تا بدون نیاز به اجرای دائمی Polling، پاسخگویی زیر ۱ ثانیه داشته باشد.

### امنیت و جلوگیری از پردازش تکراری
- هر درخواست ورودی به `index.php` با کلید مخفی ۴۸ کاراکتری (`?secret=WEBHOOK_SECRET`) اعتبارسنجی می‌شود.
- تابع `isDuplicateTelegramUpdate()` در `function.php` با قفل اتمیک `flock()` شناسه هر آپدیت (`update_id`) را ثبت می‌کند تا اگر تلگرام به‌دلیل تأخیر شبکه درخواستی را مجدداً ارسال کرد، سفارش یا تمدید دوباره پردازش نشود.

### ثبت دستی Webhook (در صورت نیاز)
در حالت عادی، هم `install.sh` (در اوبونتو) و هم `setup_wizard.php` (در هاست اشتراکی) وب‌هوک را به‌طور خودکار ثبت می‌کنند. اگر بعداً دامنه را تغییر دادید یا SSL را دیرتر فعال کردید، دستور زیر را در مرورگر یا ترمینال اجرا کنید:

```text
https://api.telegram.org/bot<BOT_TOKEN>/setWebhook?url=https://<YOUR_DOMAIN>/index.php?secret=<WEBHOOK_SECRET>&drop_pending_updates=true
```

### بررسی وضعیت Webhook
آدرس زیر را در مرورگر باز کنید:
```text
https://api.telegram.org/bot<BOT_TOKEN>/getWebhookInfo
```
خروجی سالم باید شامل موارد زیر باشد:
- `"ok": true`
- `"url"` برابر با آدرس دامنه شما
- `"pending_update_count": 0`
- نبود فیلد `last_error_message`

---

## بخش دوم: Cron Job و تسک‌های زمان‌بندی‌شده

تسک‌های دوره‌ای ربات شامل هشدار پایان حجم/زمان (`NoticationsService.php`)، بررسی پرداخت‌های معلق، پاکسازی سفارش‌های منقضی‌شده، بکاپ دوره‌ای و آمار روزانه هستند که همگی از طریق یک دیسپچر واحد (`cronbot/run.php`) اجرا می‌شوند.

### محافظت در برابر اجرای هم‌زمان (Double Execution Prevention)
- فایل `cronbot/run.php` از قفل سیستمی `flock(LOCK_EX | LOCK_NB)` روی `cronbot/.run.lock` استفاده می‌کند.
- فایل `cron/run_all.php` در نسخه هاست اشتراکی علاوه بر آن، از قفل مجزای `storage/cron_runner.lock` و محدودیت ایمن زمان اجرا (`55s`) استفاده می‌کند.
- بنابراین حتی اگر Cron Job در لحظه‌ای که اجرای قبلی تمام نشده مجدداً فراخوانی شود، اجرای دوم بلافاصله بدون خطا و بدون پردازش تکراری متوقف می‌شود.

### روش اجرا در نسخه Ubuntu
نصب‌کننده سرویس `voldcloud-bot.service` را فعال می‌کند که هر ۶۰ ثانیه دیسپچر را اجرا می‌کند. برای مشاهده وضعیت:
```bash
systemctl status voldcloud-bot
journalctl -u voldcloud-bot -n 50
```
*(همچنین می‌توانید در صورت تمایل از `ubuntu/systemd/voldcloud-cron.timer` به جای سرویس دائمی استفاده کنید).*

### روش اجرا در نسخه WordPress Hosting (cPanel / DirectAdmin)
فقط کافیست **یک** Cron Job با بازه `* * * * *` (یا `*/5 * * * *`) ثبت کنید:

**حالت ۱ (PHP CLI — سریع‌تر و بدون محدودیت تایم‌اوت وب‌سرور):**
```bash
php /PATH/TO/YOUR/BOT/cronbot/run.php >/dev/null 2>&1
```

**حالت ۲ (HTTP با کلید امنیتی — زمانی که PHP CLI غیرفعال است):**
```bash
curl -fsS "https://YOUR_DOMAIN/cron/run_all.php?key=YOUR_CRON_SECRET_KEY" >/dev/null 2>&1
```
*(در صورتی که هاست حتی Cron داخلی هم نداشت، می‌توانید از سرویس‌های رایگان مثل `cron-job.org` برای فراخوانی آدرس بالا هر ۵ دقیقه استفاده کنید).*
