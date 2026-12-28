# تغییرات

همهٔ تغییرات مهم این پکیج در این فایل ثبت می‌شود.
قالب بر اساس [Keep a Changelog](https://keepachangelog.com/fa/1.1.0/) و
نسخه‌گذاری بر اساس [Semantic Versioning](https://semver.org/lang/fa/).

## [1.5.0] - 2026-12-28

### افزوده شد

- درایور اعتباری **بانک رفاه — ویژهٔ بازنشستگان** (`refah`) بر پایهٔ مستندات
  بستر تأمین اعتبار «بتا» (`BetaApiDoc`، بازنگری ۳.۱):
  - احراز هویت OAuth2 (`/connect/token`) با `client_id`/`client_secret` در بدنهٔ
    فرم و هدرهای `Authorization: Bearer`، `apikey` و `TerminalName`.
  - جریان کامل: استعلام اعتبار (`inquiry`) → ارسال رمز یکبارمصرف (`request`) →
    صفحهٔ ورود رمز داخل پکیج (`resources/views/otp.blade.php`) → مصرف اعتبار
    (`consume`) و ثبت فروش با شناسهٔ فروش به‌عنوان `reference`.
  - کد ملی مشتری از `meta` تراکنش (`national_code`) خوانده می‌شود؛ پراپ `meta`
    به کامپوننت `<x-iran-payment />` اضافه شد.
  - بررسی اعتبار مشتری قبل از ارسال پیامک (`check_credit`)، انتخاب خودکار ماه
    شروع اقساط از سرویس `date/validate` (با کش) یا مقدار `start_date_year_month`.
  - ترجمهٔ کدهای خطای بتا (۴۴xx/۴۷xx) به پیام فارسی.
  - بازگشت وجه با حذف کامل فروش (`DELETE /order/{id}/delete`)؛ بازگشت جزئی
    پشتیبانی نمی‌شود.
  - متدهای عمومی سرویس‌های تکمیلی: `inquiry`، `validStartMonths`، `orders`،
    `installments`، `orderByRequestId`، `deleteOrder`، `deleteInstallment`،
    `requestEditSale` و `editSale`.
  - پشتیبانی `PUT`/`DELETE` در `AbstractGateway` (`putJson`/`deleteJson`).
  - فیلدها و نکته‌های راهنمای `refah` در فرم تنظیمات (`GatewaySchema`).
  - ۱۱ تست جدید (مجموع: ۹۸ تست / ۳۲۳ اِسِرشن).

## [1.4.0] - 2026-12-06

### افزوده شد

- درایورهای اعتباری آمادهٔ **اسنپ‌پی** (`snapppay`)، **دیجی‌پی** (`digipay`) و
  **تارا** (`tara`). پایهٔ مشترک `Gateways\OAuthCreditGateway` توکن
  `client_credentials` را می‌گیرد و تا انقضا کش می‌کند؛ دیجی‌پی بازگشت وجه هم
  دارد.
- راهنمای کامل فارسی درگاه خرید قسطی: `docs/CREDIT-GATEWAY.md` (مفهوم مبلغ
  نقدی/نهایی، همهٔ کلیدهای تنظیمات، جریان فنی، اتصال هر سه درگاه، عیب‌یابی،
  چک‌لیست راه‌اندازی).
- نکته‌های راهنما بالای فرم درگاه‌های اعتباری در پنل تنظیمات (`GatewaySchema::notesFor`).
- دستور `php artisan iran-payment:update` برای همگام‌سازی پروژه‌هایی که قبلاً
  فایل config و ویوها را منتشر کرده‌اند. سه سوییچ دارد: بدون سوییچ فقط گزارش
  می‌دهد، `--write` بلوک درگاه‌های جدید را با کامنت‌هایشان به
  `config/iran-payment.php` اضافه می‌کند (بکاپ `iran-payment.php.bak`)، و
  `--views` ویوهای منتشرشده را با نسخهٔ جدید جایگزین می‌کند.
- کلید `merge_new_gateways` (env: `IRAN_PAYMENT_MERGE_GATEWAYS`، پیش‌فرض
  `true`) که هنگام بوت، درگاه‌های جدید پکیج را با تنظیمات فعلی پروژه ادغام
  می‌کند؛ مقادیر پروژه دست‌نخورده می‌مانند.
- `Console\Support\ConfigFileEditor`: ویرایشگر متنی فایل config بر پایهٔ
  توکن‌های PHP. کامنت‌ها، `env()` و ترتیب کلیدها حفظ می‌شود و فقط بلوک
  درگاه‌های غایب اضافه می‌شود.

### رفع شد

- **بعد از `composer update` درگاه‌های جدید در بخش تنظیمات دیده نمی‌شدند.**
  دلیل: وقتی پروژه یک بار `config/iran-payment.php` و
  `resources/views/vendor/iran-payment` را منتشر کرده باشد، همان نسخهٔ قدیمی
  اجرا می‌شود و آپدیت کامپوزر به آن دست نمی‌زند. `mergeConfigFrom` هم سطحی
  است، یعنی کل آرایهٔ `gateways` منتشرشده آرایهٔ پکیج را کامل می‌پوشاند. حالا
  هم ادغام زمان اجرا انجام می‌شود و هم دستور `iran-payment:update` فایل
  منتشرشده را اصلاح می‌کند.
- **کلیک روی نام درگاه در فرم تنظیمات هیچ چیزی نشان نمی‌داد.** تب‌ها حالا لینک
  واقعی به `#ipst-panel-{gateway}` هستند و با CSS `:target` کار می‌کنند؛ پس
  حتی وقتی جاوااسکریپت اجرا نمی‌شود (ناوبری SPA در Livewire/Inertia) هم پنل
  عوض می‌شود.
- لینک مستقیم به هر درگاه: `?gateway=snapppay` یا پراپ `active`.
- تب فعال در فیلد `active_gateway` ذخیره می‌شود تا بعد از خطای اعتبارسنجی
  همان درگاه باز بماند.
- اگر `:only` نامی بدهد که در config نیست، به‌جای صفحهٔ خالی پیام و لیست
  نام‌های معتبر نمایش داده می‌شود.
- دادهٔ مرحلهٔ خرید در `gateway_response` هنگام تأیید حفظ می‌شود (برای بازگشت
  وجه دیجی‌پی که به `ticket` نیاز دارد).

## [1.2.1] - 2026-12-05

### رفع شد

- تست‌های HTTP کلاینت (`InstallmentGatewayTest`) به `guzzlehttp/psr7` نیاز
  داشتند و در جاب‌های لاراول ۱۰ روی CI نصب نمی‌شد. `guzzlehttp/guzzle` به
  `require-dev` اضافه شد. هیچ تغییری در کد اجرایی یا وابستگی‌های نصب‌شدهٔ
  کاربران نیست.

## [1.2.0] - 2026-12-05

### افزوده شد

- **درگاه‌های اعتباری و تغییر مبلغ بر اساس درگاه**: با انتخاب هر درگاه،
  مبلغ نهایی سبد بر اساس درصد یا مبلغ ثابت همان درگاه عوض می‌شود
  (مثلاً ۱٬۰۰۰٬۰۰۰ تومان نقدی → ۱٬۱۰۰٬۰۰۰ با درگاه اول و ۱٬۲۰۰٬۰۰۰ با درگاه دوم).
- موتور قیمت‌گذاری: `Pricing\Adjustment` (درصد/مبلغ ثابت، تخفیف، گرد کردن)،
  `Pricing\Quote` (مبلغ نقدی، مبلغ نهایی، کارمزد، وضعیت دسترسی) و
  `Pricing\Quoter` (محاسبه برای هر درگاه + پلن‌های اقساط + حداقل/حداکثر مبلغ).
- قرارداد `Contracts\CreditGateway`، پایهٔ `Gateways\AbstractCreditGateway` و
  درایور آمادهٔ `Gateways\InstallmentGateway` (آداپتور REST با آدرس و نام
  فیلدهای قابل تنظیم) برای اتصال به سرویس‌های اعتباری/اقساطی.
- کامپوننت `<x-iran-payment />`: نمایش مبلغ نهایی هر درگاه روی کارت آن،
  به‌روزرسانی زندهٔ مبلغ با انتخاب درگاه، برچسب «اعتباری»، نمایش ماه‌های
  اقساط و غیرفعال‌شدن درگاه‌هایی که سبد در بازهٔ مجازشان نیست. کارمزد و
  مبلغ نقدی به کاربر نمایش داده نمی‌شود. پراپ جدید `installments`.
- `IranPayment::quote()`، `IranPayment::quotes()` و `IranPayment::quoter()`.
- `Payment::withInstallments()`، `Payment::withoutPriceAdjustment()` و
  `Payment::withAmount()`.
- `Transaction::baseAmount()`، `adjustmentAmount()`، `installments()` و
  `isCredit()` برای به‌روزرسانی سفارش با مبلغ واقعی.
- فیلدهای تنظیمات درگاه اعتباری (کارمزد، پلن‌ها، محدودیت مبلغ، آدرس‌ها) در
  `<x-iran-payment-settings />`.
- ۲۸ تست جدید (مجموع: ۶۴ تست).

### تغییر کرد

- مبلغ ذخیره‌شده در تراکنش، مبلغ نهایی (با کارمزد) است و مبلغ نقدی سبد در
  `meta.base_amount` نگه داشته می‌شود؛ برای درگاه‌های بدون کارمزد هیچ تغییری
  در رفتار قبلی وجود ندارد.
- `PaymentProcessor` پیش از ساخت تراکنش، قیمت‌گذاری درگاه را اعمال می‌کند
  (با `iran-payment.pricing.enabled` یا `withoutPriceAdjustment()` قابل خاموش‌کردن).
- `PaymentManager::availableGateways()` کلید `type` (cash/credit) را هم برمی‌گرداند.

## [1.1.0] - 2026-11-11

### افزوده شد

- کامپوننت `<x-iran-payment-settings />`: فرم کامل تنظیمات همهٔ درگاه‌ها با
  تب‌بندی، سوییچ فعال/غیرفعال، حالت تست، انتخاب درگاه پیش‌فرض و هشدار
  فیلدهای ناقص. استایل مستقل از فریم‌ورک، RTL و دارک‌مود.
- لایهٔ تنظیمات (`Settings\GatewaySettings`) با سه درایور ذخیره‌سازی:
  `database`، `env` و `array`. اولویت خواندن: مقدار ذخیره‌شده ← `.env` ← config.
- شناسنامهٔ فیلدهای همهٔ ۱۴ درگاه (`Settings\GatewaySchema`) با برچسب و
  راهنمای فارسی؛ درگاه‌های سفارشی بدون تعریف هم فرم می‌گیرند (حدس از config).
- `Settings\EnvWriter` برای نوشتن اتمیک و ایمن در فایل `.env`.
- روت‌های `iran-payment.settings.update` و `iran-payment.settings.reset`.
- متد `IranPayment::settings()` و `PaymentManager::configFor()`.
- مایگریشن جدول `iran_payment_settings` (مقادیر حساس رمزنگاری‌شده).
- ۲۰ تست جدید (مجموع: ۳۳ تست).
- پوشش لاراول ۱۳ در ماتریس تست CI (testbench `^11.0`).
  سازگاری با لاراول ۱۳.۴۲ و PHP 8.3/8.4 به‌صورت واقعی اجرا و تأیید شد.

### تغییر کرد

- `PaymentManager` تنظیمات ذخیره‌شده از پنل را روی config اعمال می‌کند
  (هم در ساخت درایور و هم در لیست درگاه‌های فعال).
- `php artisan iran-payment:install` هر دو مایگریشن را منتشر می‌کند.
- `routes.enabled` و `settings.routes` اکنون مستقل از هم‌اند.

## [1.0.0] - 2026-11-11

### افزوده شد

- هستهٔ پرداخت بر پایهٔ `PaymentManager` (الگوی Manager لاراول) با قابلیت
  سوئیچ بین درگاه‌ها از طریق config.
- قرارداد `Contracts\Gateway` و کلاس پایهٔ `AbstractGateway`.
- `PaymentProcessor` مستقل از HTTP برای استفاده در کنترلر، Job و Command.
- کامپوننت `<x-iran-payment />` با استایل مستقل (بدون Tailwind/Vite)،
  پشتیبانی از تم روشن/تاریک و RTL.
- توکن امضاشدهٔ پرداخت برای جلوگیری از دست‌کاری مبلغ در سمت کلاینت.
- مدل و مایگریشن تراکنش‌ها با پشتیبانی از اتصال morph به مدل دامنه.
- لایهٔ ذخیره‌سازی قابل تعویض (`DatabaseTransactionStore` / `ArrayTransactionStore`).
- رویدادهای `PaymentInitiated`، `PaymentSucceeded`، `PaymentFailed` و `PaymentRefunded`.
- دستور `php artisan iran-payment:install`.
- درگاه‌ها: زرین‌پال، زیبال، آیدی‌پی، پی‌آی‌آر، نکست‌پی، پی‌پینگ،
  آقای‌پرداخت، پی‌استار، ملت، سداد، سامان، پارسیان، پاسارگاد و درگاه آزمایشی.
- پشتیبانی از بازگشت وجه در درگاه‌های ملت و درگاه آزمایشی.
- مستندات معماری در `docs/ARCHITECTURE.md`.

[1.5.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.5.0
[1.4.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.4.0
[1.3.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.3.0
[1.2.1]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.2.1
[1.2.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.2.0
[1.1.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.1.0
[1.0.0]: https://github.com/khoshkhu95/iran-payment/releases/tag/v1.0.0
