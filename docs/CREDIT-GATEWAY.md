# درگاه خرید قسطی (اعتباری) — راهنمای کامل

این سند مخصوص درگاه `installments` است؛ همان درگاهی که در پنل تنظیمات با نام
**«خرید اقساطی»** اضافه شده. بعد از خواندن این راهنما باید بدانید:

- این درگاه چه کاری می‌کند و چه کاری نمی‌کند،
- هر فیلد تنظیماتش چه معنایی دارد،
- مبلغ سبد چطور و کجا عوض می‌شود،
- چطور آن را به یک سرویس واقعی (اسنپ‌پی، دیجی‌پی، تارا یا سرویس داخلی خودتان) وصل کنید،
- و اگر چیزی کار نکرد، از کجا عیب‌یابی کنید.

---

## ۱. این درگاه چیست؟

`installments` یک **آداپتور عمومی خرید اعتباری/اقساطی** است، نه یک درگاه بانکی.
یعنی خودش پول جابه‌جا نمی‌کند؛ یک «قالب اتصال» است برای سرویس‌هایی که پرداخت را
به چند قسط تقسیم می‌کنند (BNPL) یا برای سرویس اعتباری داخلی خود فروشگاه.

سه کار انجام می‌دهد:

1. **قیمت‌گذاری:** با انتخاب این درگاه، مبلغی که از مشتری گرفته می‌شود بر اساس
   درصد یا مبلغ ثابتی که شما تعیین می‌کنید تغییر می‌کند (کارمزد یا تخفیف).
2. **ایجاد پرداخت:** مبلغ، شمارهٔ سفارش، آدرس بازگشت و تعداد اقساط را به سرویس
   شما می‌فرستد و لینک پرداخت می‌گیرد.
3. **تأیید پرداخت:** وقتی مشتری برگشت، نتیجه را از سرویس شما می‌پرسد و تراکنش را
   نهایی می‌کند.

> اگر فقط می‌خواهید «مبلغ با انتخاب درگاه عوض شود» و درگاه واقعی‌تان هنوز آماده
> نیست، همین درگاه با `enabled => true` و بدون هیچ آدرسی هم برای تست UI کار
> می‌کند؛ ولی برای پرداخت واقعی باید حداقل `create_url` و `verify_url` را
> پر کنید.

---

## ۲. مدل ذهنی: دو مبلغ، نه یکی

مهم‌ترین نکتهٔ این درگاه همین است:

| اصطلاح | یعنی چه | کجا ذخیره می‌شود |
|---|---|---|
| **مبلغ نقدی سبد** (`base_amount`) | قیمت واقعی کالا/خدمت؛ همان چیزی که در فروشگاه می‌فروشید | `meta.base_amount` در تراکنش |
| **مبلغ قابل پرداخت** (`payable_amount`) | مبلغی که مشتری با این درگاه می‌پردازد | ستون `amount` تراکنش |
| **کارمزد / تخفیف** (`fee`) | تفاضل این دو (می‌تواند منفی باشد) | `meta.price_adjustment` |

فرمول:

```
payable = base + adjustment        (adjustment = درصد یا مبلغ ثابت، با علامت)
```

و اگر گرد کردن تنظیم شده باشد، نتیجه به مضربی از `round_to` گرد می‌شود.

### مثال عددی

سبد ۱٬۰۰۰٬۰۰۰ تومانی، درگاه اقساطی با پلن‌های ۴ و ۱۲ ماهه:

| انتخاب مشتری | محاسبه | مبلغی که می‌پردازد |
|---|---|---|
| پرداخت نقدی (زرین‌پال) | — | ۱٬۰۰۰٬۰۰۰ تومان |
| خرید اقساطی، ۴ ماه | ۸٪ کارمزد | ۱٬۰۸۰٬۰۰۰ تومان |
| خرید اقساطی، ۱۲ ماه | ۲۲٪ کارمزد | ۱٬۲۲۰٬۰۰۰ تومان |

هر درگاه عدد خودش را دارد؛ پس اگر دو درگاه اعتباری داشته باشید، ممکن است یکی
۱٬۱۰۰٬۰۰۰ و دیگری ۱٬۲۰۰٬۰۰۰ تومان شود — دقیقاً همان چیزی که می‌خواستید.

### چه چیزی به مشتری نشان داده می‌شود؟

- روی کارت هر درگاه: **فقط مبلغ نهایی همان درگاه**.
- در سربرگ فرم: مبلغی که با انتخاب درگاه فعال، بلافاصله عوض می‌شود.
- **کارمزد، درصد و مبلغ نقدی سبد هیچ‌جا نمایش داده نمی‌شود** (نه در HTML، نه در
  متن صفحه). اگر بعداً خواستید نمایش بدهید، `Quote::fee()` و `label()` آماده‌اند.

---

## ۳. مرجع تنظیمات (config)

بلاک `installments` در `config/iran-payment.php`:

```php
'installments' => [
    'driver'       => \Taha20\IranPayment\Gateways\InstallmentGateway::class,
    'type'         => 'credit',        // برای اعتباری همیشه credit
    'enabled'      => true,
    'title'        => 'خرید اقساطی',
    'description'  => 'پرداخت اعتباری با اقساط ۴ تا ۱۲ ماهه',
    'color'        => '#0EA5A4',       // رنگ نشان پیش‌فرض در کامپوننت

    // --- قیمت‌گذاری ---
    'pricing'      => '12%',           // کارمزد پایه
    'plans'        => '4:8%, 12:22%',  // کارمزد هر پلن
    'default_plan' => 4,               // پلن پیش‌فرض

    'limits' => [
        'min'  => 500000,              // حداقل مبلغ سبد
        'max'  => 200000000,           // حداکثر مبلغ سبد
        'unit' => 'toman',             // واحد این دو عدد
    ],

    // --- اتصال به سرویس ---
    'amount_unit' => 'toman',          // واحد مبلغی که به API می‌رود
    'api_key'     => env('INSTALLMENTS_API_KEY'),
    'create_url'  => env('INSTALLMENTS_CREATE_URL'),
    'verify_url'  => env('INSTALLMENTS_VERIFY_URL'),
    'payment_url' => env('INSTALLMENTS_PAYMENT_URL'),
],
```

### جدول کامل کلیدها

| کلید | اجباری | پیش‌فرض | توضیح |
|---|---|---|---|
| `driver` | ✅ | — | کلاس درایور. برای آداپتور عمومی: `InstallmentGateway::class` |
| `type` | — | `cash` | `credit` یعنی اعتباری (برچسب و رفتار اقساط) |
| `enabled` | — | `false` | نمایش در کامپوننت و اجازهٔ پرداخت |
| `title` / `description` / `color` / `logo` | — | — | ظاهر کارت در کامپوننت |
| `pricing` | — | — | کارمزد پایه: `12%`، `-5%`، `+150000`، یا آرایهٔ کامل |
| `plans` | — | — | پلن‌های اقساط: `'4:8%, 12:22%'` یا `[4 => '8%', 12 => '22%']` |
| `default_plan` | — | اولین پلن | ماه پیش‌فرض وقتی مشتری انتخاب نکرده |
| `limits.min` / `limits.max` / `limits.unit` | — | — | بازهٔ مجاز مبلغ سبد |
| `amount_unit` | — | `rial` | واحد مبلغ ارسالی به API (`rial` یا `toman`) |
| `api_key` | — | — | در هدرهای `Authorization: Bearer` و `X-Api-Key` فرستاده می‌شود |
| `auth_mode` | — | `auto` | `auto` / `bearer` / `api_key` / `none` |
| `create_url` | ✅ | — | ایجاد سفارش (POST JSON) |
| `verify_url` | ✅ | — | تأیید پرداخت (POST JSON) |
| `payment_url` | — | — | ساخت لینک پرداخت وقتی پاسخ درگاه آدرس کامل نمی‌دهد |
| `token_field` | — | `token` | مسیر توکن در پاسخ؛ مثلاً `data.token` |
| `redirect_field` | — | `redirect_url` | مسیر لینک پرداخت در پاسخ |
| `status_field` | — | `status` | مسیر وضعیت در پاسخ تأیید |
| `reference_field` | — | `reference_id` | مسیر شناسهٔ تراکنش در پاسخ |
| `success_values` | — | `ok,paid,success,…` | مقادیر status که «موفق» حساب می‌شوند |
| `installments_field` | — | `installments` | نام فیلد تعداد اقساط در درخواست |

---

## ۴. فرم تنظیمات پنل: هر فیلد چه معنایی دارد؟

در صفحهٔ تنظیمات، تب «خرید اقساطی» این فیلدها را نشان می‌دهد:

| فیلد پنل | همان کلید config | راهنما |
|---|---|---|
| آدرس ایجاد سفارش | `create_url` | آدرسی که با POST مبلغ و شمارهٔ سفارش را می‌گیرد و توکن/لینک برمی‌گرداند |
| آدرس تأیید پرداخت | `verify_url` | هنگام بازگشت مشتری، توکن و مبلغ به اینجا می‌رود |
| آدرس صفحهٔ پرداخت | `payment_url` | فقط اگر پاسخ درگاه لینک کامل ندهد؛ پکیج `?token=` را خودش اضافه می‌کند |
| کلید API | `api_key` | اگر سرویس شما کلید نمی‌خواهد، خالی بگذارید |
| کارمزد / تخفیف | `pricing` | `12%` یا `12` یا `150000` یا `-5%` |
| واحد مبلغ ثابت | `pricing_unit` | واحد تفسیر مبلغ ثابت (`IRT`/`IRR`) |
| پلن‌های اقساط | `plans` | `4:8%, 12:22%` — خالی یعنی فقط «کارمزد» اعمال شود |
| واحد مبلغ ارسالی به درگاه | `amount_unit` | `toman` یا `rial`؛ اشتباه در این فیلد رایج‌ترین خطاست |

> مقادیر حساس (کلید API) رمزنگاری‌شده ذخیره می‌شوند و کامل نمایش داده نمی‌شوند.
> خالی گذاشتن آن یعنی «مقدار قبلی را نگه دار».

---

## ۵. جریان فنی (چه اتفاقی می‌افتد؟)

```
مشتری درگاه را انتخاب می‌کند
        │
        ▼
[x-iran-payment]  مبلغ نهایی هر درگاه را از Quoter می‌گیرد و نشان می‌دهد
        │  (فقط ظاهر؛ قابل دست‌کاری در مرورگر)
        ▼
POST /iran-payment/pay  +  توکن امضاشده (فقط مبلغ نقدی)
        │
        ▼
PaymentProcessor::start()
        │  ۱) مبلغ را دوباره از config همان درگاه حساب می‌کند  ← مرجع نهایی
        │  ۲) تراکنش را با مبلغ نهایی ذخیره می‌کند
        │  ۳) purchase() درایور را صدا می‌زند
        ▼
POST {create_url}   →   { token, redirect_url }
        │
        ▼
هدایت مشتری به صفحهٔ سرویس اعتباری (انتخاب اقساط، احراز هویت)
        │
        ▼
بازگشت به  /iran-payment/callback/{gateway}/{uuid}
        │
        ▼
POST {verify_url}   →   وضعیت + شناسهٔ تراکنش
        │
        ▼
تراکنش Paid/Failed  +  رویداد PaymentSucceeded/PaymentFailed
```

دو نکتهٔ مهم:

- **مبلغ در توکن فرم نیست.** توکن فقط «مبلغ نقدی» را دارد؛ پس اگر کاربر در
  DevTools درگاه ارزان را به گران تغییر دهد، مبلغ دوباره از config همان درگاه
  حساب می‌شود و هیچ تخفیفی نمی‌گیرد.
- **تأیید مبلغ:** اگر پاسخ `verify` فیلد `amount` داشته باشد، باید با مبلغ
  تراکنش (پس از تبدیل واحد) برابر باشد؛ وگرنه پرداخت رد می‌شود.

---

## ۶. اتصال به سرویس واقعی

### ۶-۱. اگر سرویس شما REST ساده است

فقط چهار مقدار را پر کنید و تست کنید:

```dotenv
INSTALLMENTS_ENABLED=true
INSTALLMENTS_CREATE_URL=https://credit.example.com/api/orders
INSTALLMENTS_VERIFY_URL=https://credit.example.com/api/orders/verify
INSTALLMENTS_PAYMENT_URL=https://credit.example.com/pay
INSTALLMENTS_API_KEY=xxxxx
```

درخواست ایجاد سفارش:

```json
{
  "amount": 1200000,
  "order_id": "ORD-1042",
  "callback_url": "https://shop.ir/iran-payment/callback/installments/…",
  "description": "خرید اشتراک",
  "mobile": "0912…",
  "installments": 12
}
```

درخواست تأیید:

```json
{ "token": "…", "amount": 1200000, "order_id": "ORD-1042" }
```

### ۶-۲. اگر نام فیلدهای پاسخ فرق دارد

بدون تغییر کد، با `token_field` / `redirect_field` / `status_field` /
`reference_field` مسیر را بدهید (پشتیبانی از مسیر نقطه‌ای):

```php
'token_field'     => 'data.payment.token',
'redirect_field'  => 'data.payment.url',
'status_field'    => 'data.result.code',
'reference_field' => 'data.result.rrn',
'success_values'  => '0,ok,paid',   // اگر کد عددی برمی‌گرداند
'installments_field' => 'installment_count',
```

### ۶-۳. چهار درگاه آماده

برای این چهار درگاه، درایور اختصاصی داخل پکیج هست و لازم نیست چیزی بنویسید:

| درگاه | کلید config | احراز هویت | نکته |
|---|---|---|---|
| اسنپ‌پی | `snapppay` | OAuth با Basic + client_credentials | مبلغ به **ریال** |
| دیجی‌پی | `digipay` | OAuth با client_id/secret در بدنه | نیاز به `provider_id`؛ بازگشت وجه دارد |
| تارا | `tara` | کلید API (قابل تغییر) | آدرس‌ها را از قرارداد تارا وارد کنید |
| رفاه ویژه بازنشستگان | `refah` | OAuth + هدر `apikey` (بتا) | صفحهٔ OTP داخل پکیج؛ `national_code` در meta |

نمونهٔ اسنپ‌پی:

```dotenv
SNAPPPAY_ENABLED=true
SNAPPPAY_CLIENT_ID=…
SNAPPPAY_CLIENT_SECRET=…
SNAPPPAY_PRICING=0%          # اگر کارمزد را پذیرنده می‌دهد
SNAPPPAY_PLANS="4:0%, 12:0%"
```

نمونهٔ دیجی‌پی:

```dotenv
DIGIPAY_ENABLED=true
DIGIPAY_CLIENT_ID=…
DIGIPAY_CLIENT_SECRET=…
DIGIPAY_PROVIDER_ID=…
DIGIPAY_VERIFY_TYPE=5        # ۵ = خرید اعتباری
```

نمونهٔ تارا:

```dotenv
TARA_ENABLED=true
TARA_API_KEY=…
TARA_CREATE_URL=…            # از قرارداد/پنل تارا
TARA_VERIFY_URL=…
TARA_PAYMENT_URL=…
TARA_SUCCESS_VALUES="0,ok"
```

> آدرس‌های پیش‌فرض اسنپ‌پی و دیجی‌پی بر اساس ساختار عمومی سرویس تنظیم شده‌اند.
> اگر حساب شما روی دامنه یا نسخهٔ دیگری صادر شده، همان را در فیلدهای پیشرفتهٔ
> پنل تنظیمات وارد کنید؛ نیازی به تغییر کد نیست.

### ۶-۴. درگاه رفاه ویژه بازنشستگان (بستر تأمین اعتبار «بتا»)

این درگاه با بقیه فرق دارد: **صفحهٔ پرداخت ندارد**. سرویس بتا بانک رفاه
(`https://api.rb24.ir`) یک API خالص است که فروش اقساطی را با رمز یکبارمصرف
مشتری ثبت می‌کند. درایور `RefahGateway` کل این جریان را داخل پکیج پیاده کرده:

```
Payment + meta.national_code
        │
        ▼
۱) POST /beta/1.0/credit/{nationalCode}/inquiry   ← استعلام اعتبار و موبایل مشتری
        │  (اگر check_credit روشن باشد، اعتبار با مبلغ مقایسه می‌شود)
        ▼
۲) POST /beta/1.0/credit/{nationalCode}/request   ← بانک OTP را پیامک می‌کند
        │
        ▼
صفحهٔ ورود رمز (ویو otp.blade.php) با مبلغ، تعداد اقساط و موبایل ماسک‌شده
        │  فرم به /iran-payment/callback/refah/{uuid} با POST می‌رود
        ▼
۳) POST /beta/1.0/credit/{nationalCode}/consume   ← otp + requestId + همان اطلاعات مرحلهٔ ۲
        │  پاسخ: شناسهٔ فروش (data)
        ▼
تراکنش Paid با reference = شناسهٔ فروش  +  رویداد PaymentSucceeded
```

**تنظیمات لازم:**

```dotenv
REFAH_ENABLED=true
REFAH_CLIENT_ID=…            # client_id صادرشده در سامانهٔ بتا
REFAH_CLIENT_SECRET=…        # client_secret
REFAH_API_KEY=…              # API-KEY سامانهٔ بتا (هدر apikey)
REFAH_PRICING=0%
REFAH_PLANS="6:0%, 12:0%, 24:0%, 36:0%"
```

**کد ملی مشتری:** برای همهٔ مراحل لازم است و باید در `meta` پرداخت قرار بگیرد:

```php
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Support\Payment;

$response = IranPayment::pay(
    Payment::make(10_000_000, 'ORD-1042', 'IRR')
        ->withMeta(['national_code' => '0012345678']),
    'refah'
);

// پاسخ از نوع html است: صفحهٔ ورود رمز یکبارمصرف
return response($response->html);
```

در کامپوننت:

```blade
<x-iran-payment
    :amount="10000000"
    order-id="ORD-1042"
    :meta="['national_code' => $user->national_code]"
/>
```

**نکات مهم جریان:**

- رمز یکبارمصرف **۲ دقیقه** اعتبار دارد و تا وقتی معتبر است امکان ارسال مجدد
  وجود ندارد (خطای `4444`). اگر رمز منقضی یا اشتباه شد (`4446`)، تراکنش ناموفق
  می‌شود و مشتری باید پرداخت را از ابتدا شروع کند.
- رمز به **اطلاعات ورودی حساس** است؛ به همین دلیل در مرحلهٔ `consume` دقیقاً
  همان `title`، `amount`، `numberOfInstallments` و ماه شروع مرحلهٔ `request`
  فرستاده می‌شود (متد `salePayload()`).
- `requestId` یک UUID است که پکیج می‌سازد، در ستون `reference` تراکنش ذخیره
  می‌شود و برای استعلام فروش (`GET /order/{requestId}`) قابل استفاده است.
- **ماه شروع اقساط:** اگر `start_date_year_month` خالی باشد، پکیج اولین ماه مجاز
  را از سرویس `GET /beta/1.0/date/validate` می‌گیرد و ۶ ساعت کش می‌کند. می‌توانید
  مقدار ثابت (مثل `1402/01`) در config بگذارید.
- **واحد مبلغ:** پیش‌فرض `rial` است؛ اگر قرارداد شما تومان است
  `REFAH_AMOUNT_UNIT=toman` بگذارید.
- **بازگشت وجه:** معادل `DELETE /beta/1.0/order/{id}/delete` (حذف کامل فروش) است
  و فقط تا وقتی ممکن است که هیچ قسطی پردازش نشده باشد (خطای `4464`). بازگشت وجه
  جزئی پشتیبانی نمی‌شود.
- خطاهای عددی بتا (مثل `4453` مشتری اعتبار ندارد، `4461` مبلغ بیشتر از اعتبار،
  `4473` پذیرنده غیرفعال) به پیام فارسی ترجمه می‌شوند.

**سرویس‌های تکمیلی بتا:** روی نمونهٔ درایور در دسترس‌اند:

```php
$gateway = IranPayment::gateway('refah');

$credit  = $gateway->inquiry('0012345678');            // credit, cellphone, ...
$months  = $gateway->validStartMonths();               // ['1402/01' => '1402 - فروردین', ...]
$orders  = $gateway->orders('1402/01');                // لیست فروش‌های ماه
$parts   = $gateway->installments(22401);              // جدول اقساط یک فروش
$order   = $gateway->orderByRequestId($requestId);     // استعلام با شناسهٔ یکتا
$gateway->deleteInstallment(22401, 1);                 // حذف یک قسط پردازش‌نشده
$gateway->requestEditSale(22401, [...]);               // درخواست ویرایش (پیامک OTP)
$gateway->editSale(22401, [..., 'otp' => '123456']);   // ویرایش نهایی
```

### ۶-۵. اگر API اصلاً شبیه این نیست

از `AbstractCreditGateway` ارث‌بری کنید و فقط `purchase()` و `verify()` را
بنویسید؛ پلن‌ها، قیمت‌گذاری، متادیتا و انتخاب اقساط آماده‌اند:

```php
class MyCreditGateway extends AbstractCreditGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $data = $this->postJson($this->require('create_url'), [
            'amount'       => $this->amountFor($transaction),
            'orderId'      => $transaction->order_id,
            'callbackUrl'  => $this->callbackUrl($transaction),
            'installmentCount' => $this->selectedMonths($transaction),
        ]);

        return PaymentResponse::redirect($data['paymentUrl'], $data['token'], $data);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        // …
    }
}
```

سپس در config پروژه:

```php
'my_credit' => [
    'driver' => MyCreditGateway::class,
    'type'   => 'credit',
    'pricing'=> '15%',
    'plans'  => '6:12%, 12:25%',
    'create_url' => env('MY_CREDIT_CREATE_URL'),
],
```

---

## ۷. انتخاب تعداد اقساط توسط مشتری

- اگر می‌خواهید فرم با یک پلن مشخص باز شود:

```blade
<x-iran-payment :amount="$cart->cashTotal" :installments="12" />
```

- اگر مشتری خودش انتخاب می‌کند، فیلد `months` را با فرم بفرستید؛ مقدارش با
  `plans` اعتبارسنجی می‌شود و مقدار نامعتبر به `default_plan` برمی‌گردد.
- تعداد اقساط انتخاب‌شده در `meta.installments` و در درخواست به سرویس
  (`installments` یا `installments_field`) می‌رود.

---

## ۸. در کد برنامه

```php
use Taha20\IranPayment\Facades\IranPayment;

// قیمت یک درگاه برای یک سبد
$quote = IranPayment::quote('installments', 1_000_000, 'IRT', 12);

$quote->baseAmount;     // 10_000_000 ریال (مبلغ نقدی)
$quote->payableAmount;  // 12_200_000 ریال
$quote->fee();          //  2_200_000 ریال
$quote->months;         // 12
$quote->available;      // آیا در بازهٔ limits هست؟
$quote->label();        // «۲۲٪ کارمزد»
```

بعد از پرداخت:

```php
$transaction->amount;              // مبلغ پرداخت‌شده (با کارمزد)
$transaction->baseAmount();        // مبلغ نقدی سبد
$transaction->adjustmentAmount();  // کارمزد/تخفیف
$transaction->installments();      // تعداد اقساط
$transaction->isCredit();          // true
```

---

## ۹. امنیت

- محاسبهٔ مبلغ فقط سمت سرور است؛ مبلغ ارسالی مرورگر نادیده گرفته می‌شود.
- توکن فرم با `APP_KEY` امضا می‌شود و فقط مبلغ نقدی/سفارش را دارد.
- مبلغ تأییدشده از درگاه با مبلغ تراکنش مقایسه می‌شود (در صورت وجود).
- کلید API در دیتابیس رمزنگاری می‌شود و در فرم به‌صورت ماسک دیده می‌شود.
- درگاه‌های خارج از بازهٔ `limits` در UI غیرفعال می‌شوند و اگر کسی مستقیم POST
  کند، خطای خوانا می‌گیرد.

---

## ۱۰. تست بدون پول واقعی

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'credit.test/create' => Http::response([
        'token' => 'TK-1',
        'redirect_url' => 'https://credit.test/pay/TK-1',
    ]),
    'credit.test/verify' => Http::response([
        'success' => true,
        'reference_id' => 'REF-9',
        'amount' => 11_000_000,
    ]),
]);
```

برای تست کل UI هم می‌توانید درگاه `fake` را فعال کنید:

```dotenv
IRAN_PAYMENT_FAKE_ENABLED=true
IRAN_PAYMENT_FAKE_OUTCOME=success   # success | failed | cancel
```

---

## ۱۱. عیب‌یابی

| نشانه | علت رایج | راه‌حل |
|---|---|---|
| «درگاه [installments] تنظیم نشده: create_url» | آدرس ایجاد سفارش خالی است | `create_url` را پر کنید |
| «پاسخ درگاه قابل خواندن نبود» | پاسخ HTML یا خالی برگشته (معمولاً ۴۰۴/۵۰۰) | آدرس‌ها و `Content-Type` را بررسی کنید؛ لاگ HTTP را روشن کنید |
| مبلغ ۱۰ برابر یا یک‌دهم است | `amount_unit` اشتباه است | `toman` یا `rial` را درست کنید |
| «مبلغ تأییدشده با مبلغ تراکنش یکسان نیست» | واحد مبلغ در پاسخ درگاه با `amount_unit` نمی‌خواند | واحد پاسخ را با درگاه هماهنگ کنید |
| کارت درگاه غیرفعال است با پیام حداقل/حداکثر | سبد بیرون `limits` است | بازه را در config اصلاح کنید |
| مبلغ با انتخاب درگاه عوض نمی‌شود | `pricing`/`plans` صفر است یا `IRAN_PAYMENT_PRICING=false` | کارمزد را تنظیم کنید |
| «کاربر به صفحهٔ درگاه نمی‌رود» | پاسخ نه توکن دارد نه لینک | `token_field`/`redirect_field` یا `payment_url` را تنظیم کنید |

برای دیدن درخواست و پاسخ‌ها:

```dotenv
IRAN_PAYMENT_LOG=true
```

---

## ۱۲. پرسش‌های متداول

**این درگاه خودش اعتبار می‌دهد؟**
نه. اعتبارسنجی و پرداخت اقساط کار سرویس مقابل است؛ این درگاه فقط وصل می‌شود.

**می‌شود چند درگاه اعتباری همزمان داشت؟**
بله. هر تعداد بلاک در `gateways` بسازید (مثل `snapppay`، `digipay`، `tara`، `refah`) و
برای هرکدام `pricing`/`plans` جدا بگذارید. کامپوننت همه را نشان می‌دهد و مبلغ
هرکدام مستقل است.

**کارمزد را می‌شود به مشتری نشان داد؟**
بله، ولی پیش‌فرض پکیج عمداً نشان نمی‌دهد. اگر خواستید، `Quote::fee()` و
`label()` را در ویو خودتان استفاده کنید.

**اگر خودم مبلغ نهایی را حساب کرده‌ام؟**
`Payment::make(...)->withoutPriceAdjustment()` یا `IRAN_PAYMENT_PRICING=false`.

---

## ۱۳. چک‌لیست راه‌اندازی

- [ ] `enabled => true` برای درگاه
- [ ] `create_url` و `verify_url` پر شده و با curl/Postman تست شده
- [ ] `amount_unit` با انتظار سرویس مقابل یکی است
- [ ] `api_key` (یا client_id/secret) درست است
- [ ] `pricing` / `plans` مطابق قرارداد مالی شماست
- [ ] `limits` با حداقل/حداکثر سرویس مقابل هماهنگ است
- [ ] آدرس بازگشت (`/iran-payment/callback/installments/{uuid}`) از اینترنت
      در دسترس است (نه `localhost`)
- [ ] یک پرداخت واقعی کوچک انجام و در `iran_payments` بررسی شده
