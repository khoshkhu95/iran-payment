# iran-payment

[![tests](https://github.com/khoshkhu95/iran-payment/actions/workflows/tests.yml/badge.svg)](https://github.com/khoshkhu95/iran-payment/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE.md)

پکیج جامع درگاه‌های پرداخت ایرانی برای لاراول.

- **۱۳ درگاه نقدی** + ۵ درگاه اعتباری/اقساطی + یک درگاه آزمایشی، همه با یک اینترفیس یکسان
- **سوئیچ بین درگاه‌ها فقط با یک خط config** (یا حتی یک متغیر `.env`)
- **مبلغ متفاوت برای هر درگاه**: کارمزد یا تخفیف درصدی/ثابت، مبلغ سبد با انتخاب
  درگاه اعتباری عوض می‌شود (مثلاً ۱٬۰۰۰٬۰۰۰ → ۱٬۱۰۰٬۰۰۰ یا ۱٬۲۰۰٬۰۰۰)
- **کامپوننت آمادهٔ `<x-iran-payment />`** که لیست درگاه‌های فعال را نشان می‌دهد
- **بدون وابستگی به Tailwind، Vite یا بیلد فرانت‌اند**
- سازگار با **لاراول ۱۰، ۱۱، ۱۲ و ۱۳** / PHP 8.2+

![پیش‌نمایش کامپوننت](preview/shot.png)

### سازگاری تست‌شده

| | PHP 8.2 | PHP 8.3 | PHP 8.4 |
|---|:---:|:---:|:---:|
| **لاراول ۱۰** | ✅ | ✅ | — |
| **لاراول ۱۱** | ✅ | ✅ | ✅ |
| **لاراول ۱۲** | ✅ | ✅ | ✅ |
| **لاراول ۱۳** | — | ✅ | ✅ |

این ماتریس در هر push روی GitHub Actions اجرا می‌شود
([workflow](.github/workflows/tests.yml)). «—» یعنی آن ترکیب توسط خود لاراول
پشتیبانی نمی‌شود (لاراول ۱۰ با PHP 8.4 و لاراول ۱۳ با PHP 8.2).

---

## چرا این پکیج

اکثر پروژه‌ها یک درگاه را hard-code می‌کنند و روزی که درگاه قطع شود یا
کارمزدش عوض شود، باید کل کد پرداخت را بازنویسی کنند. این پکیج لایهٔ پرداخت
را از منطق دامنه جدا می‌کند:

```
┌──────────────┐   Payment    ┌──────────────────┐   Driver   ┌──────────┐
│  کد شما      │ ───────────► │  PaymentProcessor │ ─────────► │  درگاه   │
│ (سفارش/اشتراک)│ ◄─────────── │  + Transaction    │ ◄───────── │ (زرین‌پال،│
└──────────────┘   Event      └──────────────────┘   Result   │  زیبال…) │
```

کد شما فقط `Payment` می‌سازد و به رویداد `PaymentSucceeded` گوش می‌دهد.
هیچ‌جا نام درگاه نوشته نمی‌شود.

---

## نصب

### ۱) افزودن پکیج

```bash
composer require taha20/iran-payment
```

یا اگر پکیج را به‌صورت محلی دارید، در `composer.json` پروژه:

```json
"repositories": [
    { "type": "path", "url": "../packages/taha20/iran-payment" }
],
"require": {
    "taha20/iran-payment": "*"
}
```

سپس:

```bash
composer update taha20/iran-payment
```

### ۲) نصب سریع

```bash
php artisan iran-payment:install
```

این دستور فایل config، ویوها و هر دو مایگریشن (تراکنش‌ها و تنظیمات درگاه‌ها)
را منتشر و (با تأیید شما) اجرا می‌کند.

### ۳) تنظیم درگاه

در `.env`:

```dotenv
IRAN_PAYMENT_GATEWAY=zarinpal

ZARINPAL_MERCHANT_ID=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
```

همین. حالا کافی است کامپوننت را در هر ویویی بگذارید:

```blade
<x-iran-payment :amount="1490000" order-id="ORD-1042" />
```

> مبلغ به واحد پیش‌فرض پروژه تفسیر می‌شود (پیش‌فرض: ریال). برای تومان،
> `IRAN_PAYMENT_CURRENCY=IRT` را ست کنید یا `unit="IRT"` را روی کامپوننت بدهید.

---

## به‌روزرسانی پکیج

بعد از هر `composer update taha20/iran-payment` این یک خط را اجرا کنید:

```bash
php artisan iran-payment:update --write --views
```

**چرا لازم است؟** فایل `config/iran-payment.php` و ویوهایی که `iran-payment:install`
منتشر می‌کند، از آن لحظه «مال پروژهٔ شما» هستند و آپدیت کامپوزر آن‌ها را عوض
نمی‌کند. نتیجه‌اش این است که درگاه‌های جدید (مثل `snapppay`، `digipay`، `tara`، `refah`)
در پنل تنظیمات دیده نمی‌شوند و فرم تنظیمات هم نسخهٔ قدیمی می‌ماند.

| دستور | کار |
|---|---|
| `php artisan iran-payment:update` | فقط گزارش می‌دهد چه چیزی قدیمی است (هیچ فایلی را عوض نمی‌کند) |
| `--write` | بلوک درگاه‌های جدید را با کامنت‌هایشان به `config/iran-payment.php` اضافه می‌کند (بکاپ: `iran-payment.php.bak`) |
| `--views` | ویوهای منتشرشده را با نسخهٔ جدید جایگزین می‌کند (بکاپ در `views/vendor/iran-payment.bak-*`) |

در پایان، `config:clear` و `view:clear` هم خودکار اجرا می‌شوند.

> حتی اگر این دستور را اجرا نکنید، از نسخهٔ ۱.۴.۰ به بعد درگاه‌هایی که در فایل
> config شما نیستند در زمان اجرا اضافه می‌شوند (غیرفعال، تا خودتان فعالشان
> کنید) و در پنل تنظیمات دیده می‌شوند. برای غیرفعال‌کردن این رفتار:
> `IRAN_PAYMENT_MERGE_GATEWAYS=false`. ولی ویوهای قدیمی همچنان باید با
> `--views` عوض شوند، وگرنه فرم تنظیمات نسخهٔ قدیمی می‌ماند.

اگر فایل config را منتشر نکرده‌اید (توصیه‌شده برای پروژه‌های تازه)، هیچ‌کدام از
این‌ها لازم نیست؛ تنظیمات مستقیم از پکیج خوانده می‌شود.

توضیح کامل (علت، نحوهٔ کار ادغام، جدول سوییچ‌ها، عیب‌یابی):
[`docs/UPDATING.md`](docs/UPDATING.md).

---

## کامپوننت `<x-iran-payment />`

لیست درگاه‌های فعال را به‌صورت کارت‌های قابل انتخاب نشان می‌دهد و کاربر با
انتخاب هرکدام به صفحهٔ بانک منتقل می‌شود.

```blade
<x-iran-payment
    :amount="1490000"
    order-id="ORD-1042"
    description="خرید اشتراک طلایی"
    :payable="$order"
    return-url="{{ route('orders.show', $order) }}"
    mobile="{{ $order->user->mobile }}"
/>
```

| ویژگی | نوع | توضیح |
|---|---|---|
| `amount` | int | **اجباری** — مبلغ به واحد پیش‌فرض پروژه |
| `order-id` | string | شمارهٔ سفارش؛ اگر ندهید از کلید `payable` یا یک شناسهٔ تصادفی ساخته می‌شود |
| `description` | string | توضیحی که در صفحهٔ بانک و پنل درگاه دیده می‌شود |
| `payable` | Model | اتصال morph به مدل دامنه (سفارش، اشتراک، …) |
| `return-url` | string | آدرس بازگشت پس از پرداخت |
| `gateway` | string | درگاه پیش‌انتخاب‌شده |
| `mobile` / `email` | string | برای پیش‌فرض‌های درگاه (مثل زرین‌پال) |
| `unit` | `IRR` \| `IRT` | واحد مبلغ همین کامپوننت |
| `only` | array | فقط این درگاه‌ها نمایش داده شوند |
| `exclude` | array | این درگاه‌ها نمایش داده نشوند |
| `layout` | `grid` \| `list` | چیدمان کارت‌ها |
| `theme` | `auto` \| `light` \| `dark` | تم |
| `button-label` | string | متن دکمه |
| `show-amount` | bool | نمایش/عدم نمایش مبلغ |
| `installments` | int | تعداد اقساط پیش‌فرض (برای درگاه‌های اعتباری) |
| `meta` | array | دادهٔ اضافی برای درگاه (مثل `national_code` برای درگاه رفاه) |

### امنیت مبلغ

مبلغ و شمارهٔ سفارش **هرگز** به‌صورت خام در HTML قرار نمی‌گیرند. کامپوننت
آن‌ها را با `APP_KEY` پروژه رمزنگاری می‌کند و سرور فقط توکن معتبر را می‌پذیرد.
اگر کاربر مبلغ را در DevTools عوض کند، درخواست رد می‌شود.

---

## درگاه اعتباری و تغییر مبلغ بر اساس درگاه

درگاه‌های اعتباری (خرید اقساطی / BNPL) معمولاً کارمزد دارند و بعضی درگاه‌های
نقدی هم تخفیف می‌دهند. در این پکیج «مبلغ نقدی سبد» ثابت می‌ماند و هر درگاه
مبلغ خودش را می‌سازد؛ کافی است همان `amount` نقدی را به کامپوننت بدهید:

| درگاه | مبلغ نقدی | کارمزد | مبلغی که مشتری می‌پردازد |
|---|---|---|---|
| زرین‌پال | ۱٬۰۰۰٬۰۰۰ تومان | — | ۱٬۰۰۰٬۰۰۰ تومان |
| خرید اقساطی (۴ ماه) | ۱٬۰۰۰٬۰۰۰ تومان | ۱۰٪ | ۱٬۱۰۰٬۰۰۰ تومان |
| خرید اقساطی (۱۲ ماه) | ۱٬۰۰۰٬۰۰۰ تومان | ۲۲٪ | ۱٬۲۲۰٬۰۰۰ تومان |

کاربر با انتخاب هر کارت، مبلغ سربرگ فرم بلافاصله عوض می‌شود. **کارمزد و مبلغ
نقدی به کاربر نمایش داده نمی‌شود**؛ فقط یک عدد — مبلغ همان درگاه — دیده می‌شود.

### تنظیمات در config

```php
'installments' => [
    'driver'  => \Taha20\IranPayment\Gateways\InstallmentGateway::class,
    'type'    => 'credit',              // درگاه اعتباری
    'enabled' => true,
    'title'   => 'خرید اقساطی',

    'pricing' => '10%',                 // کارمزد پایه
    'plans'   => '4:10%, 12:22%',       // کارمزد هر پلن اقساط
    'default_plan' => 4,

    'limits'  => ['min' => 500_000, 'max' => 200_000_000, 'unit' => 'toman'],

    'api_key'    => env('INSTALLMENTS_API_KEY'),
    'create_url' => env('INSTALLMENTS_CREATE_URL'),
    'verify_url' => env('INSTALLMENTS_VERIFY_URL'),
    'payment_url'=> env('INSTALLMENTS_PAYMENT_URL'),
],
```

هر درگاه دیگری هم می‌تواند کارمزد بگیرد؛ فقط `pricing` را به آن اضافه کنید:

```php
'zarinpal' => [
    // ...
    'pricing' => '-2%',   // ۲٪ تخفیف برای پرداخت نقدی
],
```

### فرمت‌های `pricing`

| مقدار | معنی |
|---|---|
| `'12%'` یا `'۱۲٪'` | ۱۲٪ کارمزد |
| `'-5%'` | ۵٪ تخفیف |
| `'+150000'` | ۱۵۰٬۰۰۰ واحد پول پروژه (`iran-payment.currency`) کارمزد |
| `12` (عدد) | ۱۲٪ کارمزد |
| `'150000'` (عدد بزرگ) | مبلغ ثابت (عدد بدون علامت تا ۱۰۰ = درصد، بیشتر = مبلغ) |
| `['mode' => 'percent', 'value' => 12, 'round_to' => 1000, 'rounding' => 'up']` | شکل کامل با گرد کردن |

`round_to` مبلغ نهایی را به مضربی از آن عدد (به ریال) گرد می‌کند؛
`rounding` یکی از `nearest` (پیش‌فرض)، `up` یا `down` است.

### اقساط (`plans`)

`plans` را هم می‌توانید آرایه بدهید (`[4 => '10%', 12 => '22%']`) و هم رشتهٔ
`'4:10%, 12:22%'`. اگر مشتری اقساط انتخاب نکند، `default_plan` (یا اولین پلن)
اعمال می‌شود. تعداد اقساط نامعتبر نادیده گرفته می‌شود و به پلن پیش‌فرض برمی‌گردد.

با `:installments="12"` روی کامپوننت، فرم با همان پلن باز می‌شود؛ یا در
درخواست، فیلد `months` را بفرستید (مقدار آن با `plans` اعتبارسنجی می‌شود).

### محدودیت مبلغ

`limits` باعث می‌شود درگاه در کامپوننت برای سبدهای خارج از بازه غیرفعال شود
(با پیام «حداقل مبلغ … است») و اگر کسی مستقیم فرم را POST کند، پرداخت با
خطای خوانا رد می‌شود.

### امنیت و مبلغ نهایی

مبلغ نهایی **همیشه سمت سرور** و از config همان درگاه حساب می‌شود؛ توکن فرم
فقط مبلغ نقدی را دارد. پس دست‌کاری HTML نه مبلغ را عوض می‌کند و نه کارمزد را.

مبلغی که از درگاه گرفته می‌شود در ستون `amount` تراکنش ذخیره می‌شود و
جزئیات در `meta` می‌آید:

```php
$transaction->amount;              // مبلغی که واقعاً پرداخت شد (با کارمزد)
$transaction->baseAmount();        // مبلغ نقدی سبد
$transaction->adjustmentAmount();  // کارمزد (مثبت) یا تخفیف (منفی)
$transaction->installments();      // تعداد اقساط یا null
$transaction->isCredit();          // آیا از درگاه اعتباری بوده؟
```

`meta` شامل `base_amount`، `payable_amount`، `price_adjustment`،
`installments` و `gateway_type` است؛ در لیسنر `PaymentSucceeded` می‌توانید
سفارش را با مبلغ واقعی به‌روز کنید.

### در کد

```php
use Taha20\IranPayment\Facades\IranPayment;

$quote = IranPayment::quote('installments', 1_000_000, 'IRT', 12);

$quote->payableAmount;   // 12_200_000 ریال = ۱٬۲۲۰٬۰۰۰ تومان
$quote->fee();           // 2_200_000 ریال = ۲۲۰٬۰۰۰ تومان
$quote->label();         // «۲۲٪ کارمزد»
$quote->available;       // آیا مبلغ در بازهٔ مجاز درگاه است؟

// قیمت همهٔ درگاه‌های فعال برای یک سبد
IranPayment::quotes(1_000_000, 'IRT');
```

اگر خودتان مبلغ نهایی را حساب کرده‌اید و نمی‌خواهید پکیج دوباره کارمزد
اضافه کند:

```php
IranPayment::pay(
    Payment::make(1_100_000, 'ORD-1', 'IRT')->withoutPriceAdjustment(),
    'installments'
);
```

یا برای کل پروژه: `IRAN_PAYMENT_PRICING=false`.

### درگاه‌های اعتباری آماده: اسنپ‌پی، دیجی‌پی، تارا، رفاه

چهار درایور آماده داخل پکیج است و فقط با config فعال می‌شوند:

| درگاه | کلید | احراز هویت | نکته |
|---|---|---|---|
| اسنپ‌پی | `snapppay` | OAuth (Basic + client_credentials) | مبلغ به ریال |
| دیجی‌پی | `digipay` | OAuth (client_id/secret در بدنه) | نیاز به `provider_id`، بازگشت وجه دارد |
| تارا | `tara` | کلید API | آدرس‌ها را از قرارداد تارا وارد کنید |
| رفاه ویژه بازنشستگان | `refah` | OAuth + `apikey` (بستر تأمین اعتبار «بتا») | صفحهٔ رمز یکبارمصرف داخل پکیج؛ کد ملی در `meta` |

```dotenv
SNAPPPAY_ENABLED=true
SNAPPPAY_CLIENT_ID=…
SNAPPPAY_CLIENT_SECRET=…

DIGIPAY_ENABLED=true
DIGIPAY_CLIENT_ID=…
DIGIPAY_CLIENT_SECRET=…
DIGIPAY_PROVIDER_ID=…
```

نمونهٔ رفاه (بتا):

```dotenv
REFAH_ENABLED=true
REFAH_CLIENT_ID=…
REFAH_CLIENT_SECRET=…
REFAH_API_KEY=…
REFAH_PRICING=0%
REFAH_PLANS="6:0%, 12:0%, 24:0%"
```

```php
// کد ملی مشتری برای استعلام اعتبار و ثبت فروش اقساطی لازم است
$x = Payment::make(10_000_000, 'ORD-1')->withMeta(['national_code' => '0012345678']);
```

در کامپوننت هم می‌توانید از پراپ `meta` استفاده کنید:

```blade
<x-iran-payment :amount="10000000" order-id="ORD-1" :meta="['national_code' => $user->national_code]" />
```

> درگاه رفاه صفحهٔ پرداخت ندارد: پکیج پس از استعلام اعتبار، رمز یکبارمصرف را
> برای مشتری پیامک می‌کند و صفحهٔ ورود رمز (اعتبار ۲ دقیقه) را نشان می‌دهد؛ فرم
> همان صفحه به آدرس بازگشت تراکنش POST می‌کند و فروش اقساطی ثبت می‌شود.

هر چهار درگاه از همان `pricing` / `plans` / `limits` استفاده می‌کنند؛ پیش‌فرض کارمزدشان
`0%` است (چون معمولاً پذیرنده کارمزد را می‌دهد). اگر می‌خواهید مبلغ سبد با
انتخاب این درگاه بیشتر شود، فقط `pricing` را عوض کنید.

### آداپتور عمومی و سرویس اختصاصی

درایور `installments` یک آداپتور REST است (ایجاد سفارش → هدایت → تأیید) که
با `create_url` / `verify_url` / `api_key` به هر سرویس اعتباری وصل می‌شود.
اگر API درگاه شما نام فیلدهای متفاوتی دارد، `token_field`، `redirect_field`،
`status_field` و `reference_field` را در config همان درگاه ست کنید؛ و اگر
ساختارش کاملاً فرق داشت، از `AbstractCreditGateway` ارث‌بری کنید و فقط
`purchase()` و `verify()` را بنویسید — بقیهٔ کارها (پلن‌ها، متادیتا، انتخاب
اقساط) آماده است.

```php
class MyCreditGateway extends AbstractCreditGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $data = $this->postJson($this->require('create_url'), [
            'amount'       => $this->amountFor($transaction),
            'orderId'      => $transaction->order_id,
            'callbackUrl'  => $this->callbackUrl($transaction),
            'installments' => $this->selectedMonths($transaction),
        ], ['Authorization' => 'Bearer '.$this->require('api_key')]);

        return PaymentResponse::redirect($data['paymentUrl'], $data['token'], $data);
    }
}
```

> **راهنمای کامل:** [docs/CREDIT-GATEWAY.md](docs/CREDIT-GATEWAY.md) — مفهوم
> مبلغ نقدی/نهایی، همهٔ کلیدهای تنظیمات، جریان فنی، اتصال هر سه درگاه،
> عیب‌یابی و چک‌لیست راه‌اندازی.

---

## کامپوننت `<x-iran-payment-settings />`

فرم کامل تنظیمات همهٔ درگاه‌ها. یک خط در صفحهٔ تنظیمات پنل مدیریت می‌گذارید و
برنامه‌نویس لازم نیست برای هر درگاه فیلد، اعتبارسنجی و ذخیره‌سازی بنویسد.

```blade
{{-- همهٔ درگاه‌ها --}}
<x-iran-payment-settings />

{{-- فقط چند درگاه --}}
<x-iran-payment-settings :only="['zarinpal', 'zibal', 'mellat']" />

{{-- ارسال به روت اختصاصی پروژه (اگر روت آمادهٔ پکیج را نمی‌خواهید) --}}
<x-iran-payment-settings :action="route('admin.payments.settings')" />
```

![پیش‌نمایش فرم تنظیمات](preview/settings.png)

چه چیزی می‌سازد:

- لیست کنار صفحه برای همهٔ درگاه‌ها، با نشان **تنظیم‌شده** یا **ناقص**
- سوییچ فعال/غیرفعال، و حالت تست برای درگاه‌هایی که sandbox دارند
- فیلدهای مخصوص هر درگاه با برچسب فارسی و راهنمای کوتاه
  (مرچنت آیدی، کلید API، ترمینال، رمز، کلید خصوصی RSA و…)
- انتخاب **درگاه پیش‌فرض** در بالای فرم
- هشدار «این فیلدها خالی‌اند» برای هر درگاه ناقص
- ماسک‌کردن مقادیر حساس: کلید یا رمزی که ذخیره شده، هرگز در HTML نمی‌آید

| ویژگی | نوع | توضیح |
|---|---|---|
| `only` | array | فقط این درگاه‌ها در فرم باشند |
| `action` | string | آدرس مقصد فرم؛ پیش‌فرض روت آمادهٔ پکیج |
| `values` | array | مقادیر جایگزین برای پیش‌پر کردن (اگر خودتان ذخیره می‌کنید) |
| `active` | string | نام درگاهی که تبش باز شود؛ پیش‌فرض: پارامتر `?gateway=` |
| `theme` | `auto` \| `light` \| `dark` | تم |
| `title` | string | عنوان فرم |
| `show-advanced` | bool | نمایش فیلدهای پیشرفته (آدرس‌های endpoint) — پیش‌فرض `true` |

### تب‌ها و لینک مستقیم به هر درگاه

نام هر درگاه در ستون کناری یک **لینک واقعی** به `#ipst-panel-{name}` است. بنابراین:

- کلیک روی نام درگاه حتی اگر جاوااسکریپت اجرا نشود (ناوبری SPA در
  Livewire/Inertia/Turbo) همان پنل را باز می‌کند.
- می‌توانید از هر جای پنل، لینک مستقیم به تنظیمات یک درگاه بسازید:

```blade
<a href="{{ route('admin.payments.settings') }}?gateway=snapppay">تنظیمات اسنپ‌پی</a>

{{-- یا با پراپ active --}}
<x-iran-payment-settings :active="'digipay'" />
```

- تب فعال در فیلد `active_gateway` ذخیره می‌شود، پس اگر اعتبارسنجی خطا داد و
  صفحه برگشت، همان درگاه باز می‌ماند.
- اگر با `:only` نامی بدهید که در config نیست، به‌جای صفحهٔ خالی پیام
  «درگاهی با نام … تعریف نشده» و لیست نام‌های معتبر نمایش داده می‌شود.

### محل ذخیرهٔ تنظیمات

سه درایور آماده است. اولویت خواندن: **مقدار ذخیره‌شده ← `.env` ← `config`**.

```php
// config/iran-payment.php
'settings' => [
    'store' => 'database', // database | env | array
],
```

| درایور | مناسب برای | نکته |
|---|---|---|
| `database` (پیش‌فرض) | اکثر پروژه‌ها | با `config:cache` سازگار؛ مقادیر رمزنگاری‌شده ذخیره می‌شوند |
| `env` | پروژه‌های بدون جدول اضافه | فایل `.env` را می‌نویسد؛ نیازمند دسترسی نوشتن |
| `array` | تست خودکار | بین درخواست‌ها باقی نمی‌ماند |

برای درایور `env`، نام متغیرها همان قرارداد فعلی است
(`ZARINPAL_MERCHANT_ID`، `MELLAT_PASSWORD` و…)، پس فایل config بدون تغییر
همان مقدارها را می‌خواند.

### ⚠️ امنیت فرم تنظیمات

روت آماده (`POST iran-payment/settings`) به‌طور پیش‌فرض فقط میدل‌ور `web`
دارد. اگر کامپوننت را در پنل مدیریت می‌گذارید، **حتماً** آن را محدود کنید:

```php
'settings' => [
    'middleware' => ['web', 'auth', 'can:manage-payments'],
],
```

یا `settings.routes` را `false` کنید و فرم را به روت اختصاصی خودتان بفرستید.

### استفادهٔ برنامه‌نویسی

```php
use Taha20\IranPayment\Facades\IranPayment;

IranPayment::settings()->for('zarinpal');        // مقادیر ذخیره‌شدهٔ یک درگاه
IranPayment::settings()->isConfigured('mellat'); // آیا همهٔ فیلدهای اجباری پر است؟
IranPayment::settings()->missingFields('mellat');
IranPayment::settings()->forget('zibal');        // بازگشت به مقادیر config و .env
```

اگر فرم را به روت خودتان می‌فرستید، بعد از اعتبارسنجی:

```php
IranPayment::settings()->save('zarinpal', [
    'enabled' => true,
    'merchant_id' => $request->input('merchant_id'),
]);
```

> فقط کلیدهایی ذخیره می‌شوند که در شناسنامهٔ فیلدهای همان درگاه تعریف شده‌اند؛
> حتی اگر کسی در DevTools فیلد `driver` اضافه کند، نادیده گرفته می‌شود.

---

## استفادهٔ برنامه‌نویسی

```php
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Support\Payment;

$payment = Payment::make(1490000, 'ORD-1042')
    ->withDescription('خرید اشتراک طلایی')
    ->withMobile('09120000000')
    ->withReturnUrl(route('orders.show', $order))
    ->for($order);            // اتصال به مدل دامنه

$response = IranPayment::pay($payment, 'zibal');

return match ($response->type) {
    'redirect' => redirect()->away($response->url),
    'form'     => view('iran-payment::redirect', [
        'action' => $response->formAction,
        'data'   => $response->formData,
    ]),
};
```

### تغییر درگاه در زمان اجرا

```php
IranPayment::use('idpay')->pay($payment);   // این درخواست با آیدی‌پی
```

### بازگشت وجه

```php
$result = IranPayment::refund($transaction);

if ($result->success) {
    // ...
}
```

---

## رویدادها

| رویداد | زمان |
|---|---|
| `PaymentInitiated` | تراکنش در درگاه ساخته شد (قبل از رفتن کاربر به بانک) |
| `PaymentSucceeded` | پرداخت تأیید شد |
| `PaymentFailed` | پرداخت ناموفق/لغو/خطای ارتباط |
| `PaymentRefunded` | بازگشت وجه انجام شد |

نمونهٔ Listener:

```php
use Taha20\IranPayment\Events\PaymentSucceeded;

class MarkOrderAsPaid
{
    public function handle(PaymentSucceeded $event): void
    {
        $event->transaction->payable?->markAsPaid();

        // $event->transaction->tracking_code
        // $event->transaction->card_number
    }
}
```

ثبت در `AppServiceProvider`:

```php
Event::listen(PaymentSucceeded::class, MarkOrderAsPaid::class);
```

---

## درگاه‌های پشتیبانی‌شده

| کلید | درگاه | نوع | نوع اتصال |
|---|---|---|---|
| `zarinpal` | زرین‌پال | واسط | REST v4 |
| `zibal` | زیبال | واسط | REST v1 |
| `idpay` | آیدی‌پی | واسط | REST v1.1 |
| `payir` | پی‌آی‌آر | واسط | REST |
| `nextpay` | نکست‌پی | واسط | REST |
| `payping` | پی‌پینگ | واسط | REST v2 |
| `aqayepardakht` | آقای پرداخت | واسط | REST v2 (تومان) |
| `paystar` | پی‌استار | واسط | REST |
| `mellat` | به‌پرداخت ملت | مستقیم | SOAP |
| `sadad` | سداد (بانک ملی) | مستقیم | REST + امضای RSA |
| `saman` | سامان (سپ) | مستقیم | REST + SOAP |
| `parsian` | پارسیان | مستقیم | SOAP |
| `pasargad` | پاسارگاد | مستقیم | RSA |
| `installments` | خرید اقساطی (آداپتور عمومی) | اعتباری | REST (آدرس قابل تنظیم) |
| `snapppay` | اسنپ‌پی | اعتباری | REST + OAuth |
| `digipay` | دیجی‌پی | اعتباری | REST + OAuth |
| `tara` | تارا | اعتباری | REST (آدرس قابل تنظیم) |
| `refah` | رفاه ویژه بازنشستگان (بتا) | اعتباری | REST + OAuth + OTP |
| `fake` | درگاه آزمایشی | — | محلی |

> درگاه‌های بانکی مستقیم به کلید/ترمینال واقعی نیاز دارند. قبل از استفادهٔ
> عملیاتی، یک تراکنش واقعی در محیط تست بانک انجام دهید؛ برخی بانک‌ها
> پارامترهای اضافی (مثل `AdditionalData`) را متفاوت تفسیر می‌کنند و
> می‌توانید آن‌ها را از config همان درگاه تنظیم کنید.

---

## افزودن درگاه سفارشی

فقط یک کلاس و یک آیتم config:

```php
namespace App\Payments;

use Taha20\IranPayment\Gateways\AbstractGateway;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Support\VerificationResult;

class MyGateway extends AbstractGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $response = $this->postJson('https://api.example.com/pay', [
            'amount'      => $transaction->amount,
            'callback'    => $this->callbackUrl($transaction),
            'order_id'    => $transaction->order_id,
            'merchant_id' => $this->require('merchant_id'),
        ]);

        return PaymentResponse::redirect($response['url'], $response['token'], $response);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        $response = $this->postJson('https://api.example.com/verify', [
            'token' => $transaction->reference,
        ]);

        return ($response['ok'] ?? false)
            ? VerificationResult::success(referenceId: $response['ref_id'], raw: $response)
            : VerificationResult::failure($response['message'] ?? null, $response);
    }
}
```

```php
// config/iran-payment.php
'my-gateway' => [
    'driver' => App\Payments\MyGateway::class,
    'enabled' => true,
    'title' => 'درگاه من',
    'description' => 'توضیح کوتاه',
    'color' => '#0ea5e9',
    'merchant_id' => env('MY_GATEWAY_MERCHANT_ID'),
],
```

همین. کامپوننت خودش آن را نشان می‌دهد و `IranPayment::use('my-gateway')` کار می‌کند.

اگر نمی‌خواهید کلاس جدا بسازید:

```php
IranPayment::manager()->extend('dynamic', fn () => new MyGateway([...]));
```

---

## تست

```php
use Taha20\IranPayment\Facades\IranPayment;

IranPayment::fake();          // پرداخت موفق
IranPayment::fake('failed');  // پرداخت ناموفق

$this->post(route('iran-payment.pay'), ['token' => $token, 'gateway' => 'fake']);
```

برای تست‌های بدون دیتابیس:

```dotenv
IRAN_PAYMENT_DB_ENABLED=false
```

---

## تنظیمات مهم

| کلید | پیش‌فرض | توضیح |
|---|---|---|
| `default` | `zarinpal` | درگاه پیش‌فرض |
| `currency` | `IRR` | واحد ورودی مبالغ |
| `routes.enabled` | `true` | اگر `false`، خودتان روت/کنترلر می‌سازید |
| `routes.prefix` | `iran-payment` | پیشوند آدرس‌ها |
| `transactions.enabled` | `true` | ذخیره در دیتابیس؛ `false` = حالت بی‌حالت |
| `security.sign_payments` | `true` | امضای توکن مبلغ |
| `http.retry` | `0` | تکرار خودکار درخواست — برای پرداخت عمداً صفر |
| `ui.only` / `ui.except` | `[]` | محدود کردن لیست نمایشی درگاه‌ها |

---

## ساختار تراکنش

هر پرداخت یک رکورد در جدول `iran_payments` می‌سازد:

```php
$transaction->amount;         // به ریال
$transaction->formattedAmount(); // ۱۴۹,۰۰۰ تومان
$transaction->status;         // TransactionStatus enum
$transaction->tracking_code;  // کد رهگیری
$transaction->card_number;    // شمارهٔ کارت ماسک‌شده
$transaction->payable;        // مدل دامنه
```

برای طراحی کامل و دلایل هر انتخاب، [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) را ببینید.

---

## مجوز

MIT
