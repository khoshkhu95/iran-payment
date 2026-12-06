# به‌روزرسانی نصب موجود

این سند برای پروژه‌هایی است که **قبلاً** پکیج را نصب کرده‌اند و حالا نسخهٔ جدید
را با `composer update` گرفته‌اند، ولی تغییرات را نمی‌بینند — مشخصاً درگاه‌های
جدید در بخش تنظیمات نمایش داده نمی‌شوند.

---

## ۱. مشکل چیست؟

لاراول دو چیز را «منتشر» (publish) می‌کند و از آن لحظه مال پروژهٔ شماست:

| چه چیزی | مسیر در پروژه | از کجا می‌آید |
|---|---|---|
| فایل تنظیمات | `config/iran-payment.php` | `php artisan vendor:publish --tag=iran-payment-config` |
| ویوها | `resources/views/vendor/iran-payment/` | `php artisan vendor:publish --tag=iran-payment-views` |

`composer update` **هیچ‌وقت** این‌ها را دست نمی‌زند (و نباید بزند؛ وگرنه
تنظیمات و شخصی‌سازی‌های شما پاک می‌شد). نتیجه:

- فایل `config/iran-payment.php` شما همان نسخهٔ روز نصب است و کلید `snapppay`،
  `digipay` و `tara` را ندارد.
- ویو `resources/views/vendor/iran-payment/components/iran-payment-settings.blade.php`
  هم همان فرم قدیمی است و تب‌های جدید را رندر نمی‌کند.

### چرا `mergeConfigFrom` نجاتم نمی‌دهد؟

در سرویس‌پروایدر این کد اجرا می‌شود:

```php
$this->mergeConfigFrom(__DIR__.'/../config/iran-payment.php', 'iran-payment');
```

این ادغام **سطحی** است (`array_merge` روی کلیدهای سطح اول). یعنی اگر فایل شما
کلید `gateways` را داشته باشد، **کل** آرایهٔ `gateways` پکیج با آرایهٔ شما
جایگزین می‌شود. درگاه‌هایی که فقط در پکیج هستند (و در فایل شما نیستند) کامل
ناپدید می‌شوند.

> ⚠️ نکتهٔ مهم: پیش از نسخهٔ ۱.۴.۰ همین رفتار باعث می‌شد درگاه‌های جدید حتی
> با `composer update` در پنل تنظیمات دیده نشوند.

---

## ۲. راه‌حل: دستور `iran-payment:update`

```bash
php artisan iran-payment:update --write --views
```

این دستور سه کار می‌کند و هر مرحله را جدا گزارش می‌دهد.

### مرحلهٔ ۱ — بررسی config

اگر درگاه‌هایی در پکیج باشد که در فایل شما نیست:

```
! این درگاه‌ها در فایل config شما نیستند: snapppay، digipay، tara
```

- بدون سوییچ `--write`: فقط گزارش می‌دهد و **هیچ فایلی را تغییر نمی‌دهد**.
- با `--write`: بلوک همان درگاه‌ها را **با کامنت‌های فارسی خودشان** به انتهای
  آرایهٔ `gateways` اضافه می‌کند.

نکات مهم دربارهٔ نحوهٔ نوشتن:

- کامنت‌ها، `env()` ها، ترتیب کلیدها و قالب‌بندی خودتان حفظ می‌شود؛ فایل
  دوباره از صفر ساخته نمی‌شود.
- فقط **بلوک درگاه‌های غایب** اضافه می‌شود. اگر درگاهی را عمداً حذف کرده‌اید و
  دوباره اضافه‌اش کرده‌اید، دوباره به فایل برمی‌گردد.
- پیش از نوشتن، فایل فعلی در `config/iran-payment.php.bak` کپی می‌شود.
- بعد از نوشتن، خروجی با `token_get_all(..., TOKEN_PARSE)` و `include` اعتبارسنجی
  می‌شود و وجود همهٔ کلیدهای جدید بررسی می‌شود. اگر اعتبارسنجی رد شود، نسخهٔ
  قبلی **خودکار بازگردانده می‌شود**.

درگاه‌های اضافه‌شده به‌صورت `active => false` می‌آیند تا خودتان فعالشان کنید.

### مرحلهٔ ۲ — بررسی ویوها

برای هر ویو منتشرشده، هش `sha256` با نسخهٔ پکیج مقایسه می‌شود:

```
! ویوهای منتشرشده قدیمی‌اند و نسخهٔ پکیج را می‌پوشانند (مثلاً تب‌های فرم تنظیمات).
```

- بدون `--views`: فقط هشدار می‌دهد.
- با `--views`: پوشهٔ `resources/views/vendor/iran-payment` را به
  `resources/views/vendor/iran-payment.bak-YYYYmmddHHMMSS` تغییرنام می‌دهد و
  سپس `vendor:publish --tag=iran-payment-views --force` را اجرا می‌کند.

> اگر روی ویوهای منتشرشده شخصی‌سازی کرده‌اید، اول بکاپ را ببینید و تغییراتتان
> را دوباره اعمال کنید — یا از کامپوننت‌های پکیج مستقیم استفاده کنید.

### مرحلهٔ ۳ — پاک‌کردن کش

در پایان `config:clear` و `view:clear` خودکار اجرا می‌شوند.

---

## ۳. جدول سوییچ‌ها

| دستور | کار |
|---|---|
| `php artisan iran-payment:update` | فقط گزارش (read-only) |
| `php artisan iran-payment:update --write` | افزودن درگاه‌های غایب به config |
| `php artisan iran-payment:update --views` | جایگزینی ویوهای قدیمی |
| `php artisan iran-payment:update --write --views` | هر دو (پیشنهادشده) |
| `--path=/مسیر/iran-payment.php` | بررسی فایل config در مسیر دلخواه |

---

## ۴. ادغام زمان اجرا (بدون اجرای دستور)

از نسخهٔ ۱.۴.۰ به بعد، سرویس‌پروایدر پیش از هر کاری درگاه‌های غایب را از
پکیج می‌خواند و **در زمان اجرا** به آرایهٔ `gateways` اضافه می‌کند:

```php
protected function mergeNewGateways(): void
{
    if (! filter_var($this->app['config']->get('iran-payment.merge_new_gateways', true), FILTER_VALIDATE_BOOLEAN)) {
        return;
    }

    $defaults = (array) (require __DIR__.'/../config/iran-payment.php');
    $defaults = (array) ($defaults['gateways'] ?? []);
    $current  = (array) $this->app['config']->get('iran-payment.gateways', []);

    $missing = array_diff_key($defaults, $current);

    if ($missing === []) {
        return;
    }

    $this->app['config']->set('iran-payment.gateways', array_merge($current, $missing));
}
```

یعنی **حتی اگر دستور را اجرا نکنید**، درگاه‌های جدید در پنل تنظیمات دیده
می‌شوند. تفاوت‌ها:

| | ادغام زمان اجرا | `--write` |
|---|---|---|
| درگاه جدید در پنل دیده می‌شود | ✅ | ✅ |
| درگاه جدید در فایل config شما هست | ❌ | ✅ |
| با `config:cache` کار می‌کند | ✅ (کش خودش هم ادغام‌شده ساخته می‌شود) | ✅ |
| قابل خاموش‌کردن | ✅ `IRAN_PAYMENT_MERGE_GATEWAYS=false` | — |
| ویوهای قدیمی را درست می‌کند | ❌ | فقط با `--views` |

برای خاموش‌کردن ادغام زمان اجرا (مثلاً وقتی عمداً درگاهی را حذف کرده‌اید):

```dotenv
IRAN_PAYMENT_MERGE_GATEWAYS=false
```

یا در خود فایل config:

```php
'merge_new_gateways' => false,
```

---

## ۵. چک‌لیست بعد از آپدیت

```bash
composer update taha20/iran-payment
php artisan iran-payment:update --write --views
php artisan config:clear
php artisan view:clear
```

سپس:

1. بخش تنظیمات را باز کنید (`?gateway=snapppay`) و ببینید تب‌های
   اسنپ‌پی / دیجی‌پی / تارا هستند.
2. اگر نیستند، مطمئن شوید مسیر ویو را عوض نکرده‌اید و کش ویو پاک است.
3. مقادیر `IRAN_PAYMENT_*` را در `.env` بررسی کنید.
4. اگر از `config:cache` استفاده می‌کنید، بعد از هر تغییر `.env` دوباره
   `php artisan config:cache` را اجرا کنید.

---

## ۶. عیب‌یابی

| نشانه | علت احتمالی | راه‌حل |
|---|---|---|
| تب‌های جدید نیستند | ویو منتشرشدهٔ قدیمی | `php artisan iran-payment:update --views` |
| درگاه در `config` هست ولی در فرم نیست | فیلد `active => false` | در فرم فعالش کنید یا `active => true` |
| فرم تنظیمات اصلاً باز نمی‌شود | کش ویو | `php artisan view:clear` |
| `--write` می‌گوید «همهٔ درگاه‌ها هستند» ولی تغییری نمی‌بینید | کش config | `php artisan config:clear` |
| فایل config خراب شد | دست‌کاری دستی | از `config/iran-payment.php.bak` بازگردانید |
| بعد از `--write` باز هم چیزی عوض نشد | `merge_new_gateways` خاموش است و فایل نوشته نشده | خروجی دستور را بخوانید؛ خطای نوشتن/اعتبارسنجی گزارش می‌شود |

---

## ۷. اگر فایل config را منتشر نکرده‌اید

هیچ‌کدام از این‌ها لازم نیست. وقتی `config/iran-payment.php` در پروژه نباشد،
تنظیمات مستقیم از `vendor/taha20/iran-payment/config/iran-payment.php` خوانده
می‌شود و هر آپدیت خودکار اعمال می‌شود. برای پروژه‌های تازه همین حالت
توصیه می‌شود؛ فقط اگر لازم شد مقادیری را عوض کنید، آن‌ها را در `.env` بگذارید
(همهٔ کلیدها `env()` دارند).
