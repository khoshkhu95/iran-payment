<?php

use Taha20\IranPayment\Gateways\AqayePardakhtGateway;
use Taha20\IranPayment\Gateways\DigiPayGateway;
use Taha20\IranPayment\Gateways\IdPayGateway;
use Taha20\IranPayment\Gateways\InstallmentGateway;
use Taha20\IranPayment\Gateways\MellatGateway;
use Taha20\IranPayment\Gateways\NextPayGateway;
use Taha20\IranPayment\Gateways\ParsianGateway;
use Taha20\IranPayment\Gateways\PasargadGateway;
use Taha20\IranPayment\Gateways\PayIrGateway;
use Taha20\IranPayment\Gateways\PayPingGateway;
use Taha20\IranPayment\Gateways\PayStarGateway;
use Taha20\IranPayment\Gateways\RefahGateway;
use Taha20\IranPayment\Gateways\SadadGateway;
use Taha20\IranPayment\Gateways\SamanGateway;
use Taha20\IranPayment\Gateways\SnappPayGateway;
use Taha20\IranPayment\Gateways\TaraGateway;
use Taha20\IranPayment\Gateways\ZarinpalGateway;
use Taha20\IranPayment\Gateways\ZibalGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | درگاه پیش‌فرض
    |--------------------------------------------------------------------------
    | نام کلیدی که در آرایهٔ gateways پایین‌تر تعریف شده است. هر جا در کد
    | درگاهی مشخص نکنید، از این درگاه استفاده می‌شود.
    */
    'default' => env('IRAN_PAYMENT_GATEWAY', 'zarinpal'),

    /*
    |--------------------------------------------------------------------------
    | همگام‌سازی درگاه‌های جدید بعد از آپدیت پکیج
    |--------------------------------------------------------------------------
    | اگر فایل config را منتشر کرده‌اید، آپدیت پکیج آن را عوض نمی‌کند. با
    | true بودن این گزینه، درگاه‌هایی که در نسخهٔ جدید پکیج اضافه شده‌اند
    | ولی در فایل config شما نیستند، در زمان اجرا اضافه می‌شوند (با همان
    | مقدار پیش‌فرض، معمولاً غیرفعال) تا در پنل تنظیمات دیده شوند.
    |
    | برای نوشتن دائمی آن‌ها داخل فایل config:
    |   php artisan iran-payment:update --write
    */
    'merge_new_gateways' => env('IRAN_PAYMENT_MERGE_GATEWAYS', true),

    /*
    |--------------------------------------------------------------------------
    | واحد پول ورودی
    |--------------------------------------------------------------------------
    | مبالغی که به پکیج می‌دهید با این واحد تفسیر می‌شوند:
    |   IRR => ریال   |   IRT => تومان
    | داخل پکیج همه‌چیز به «ریال» نرمال می‌شود و هر درگاه خودش تبدیل لازم
    | (مثلاً تومان) را انجام می‌دهد. این‌طوری هیچ‌وقت در پروژه‌تان دچار
    | اشتباه صفرهای اضافه نمی‌شوید.
    */
    'currency' => env('IRAN_PAYMENT_CURRENCY', 'IRR'),

    /*
    |--------------------------------------------------------------------------
    | روت‌های آماده
    |--------------------------------------------------------------------------
    | اگر false باشد، هیچ روتی ثبت نمی‌شود و باید خودتان کنترلر و روت
    | اختصاصی پروژه را بسازید (برای پروژه‌هایی که مسیر callback خاص دارند).
    */
    'routes' => [
        'enabled' => true,
        'prefix' => env('IRAN_PAYMENT_ROUTE_PREFIX', 'iran-payment'),
        'domain' => env('IRAN_PAYMENT_ROUTE_DOMAIN'),
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | ذخیره‌سازی تراکنش‌ها
    |--------------------------------------------------------------------------
    | enabled=true  => روی دیتابیس ذخیره می‌شود (پیشنهاد می‌شود)
    | enabled=false => حالت بی‌حالت (stateless)؛ تراکنش‌ها در حافظه‌ی همان
    |                 درخواست نگه داشته می‌شوند. فقط برای تست/سناریوهای خاص.
    */
    'transactions' => [
        'enabled' => env('IRAN_PAYMENT_DB_ENABLED', true),
        'table' => env('IRAN_PAYMENT_DB_TABLE', 'iran_payments'),
        'connection' => env('IRAN_PAYMENT_DB_CONNECTION'),
        // در صورت نیاز به مدل اختصاصی، کلاس خودتان را اینجا معرفی کنید
        'model' => \Taha20\IranPayment\Models\Transaction::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | فرم تنظیمات درگاه‌ها
    |--------------------------------------------------------------------------
    | کامپوننت <x-iran-payment-settings /> یک فرم کامل از همهٔ درگاه‌ها می‌سازد
    | و مقادیر را در محل تعیین‌شدهٔ زیر ذخیره می‌کند.
    |
    | ترتیب اولویت هنگام خواندن تنظیمات:
    |   مقدار ذخیره‌شده از پنل  ←  .env  ←  همین فایل config
    |
    | store:
    |   database => جدول iran_payment_settings (پیشنهادی)
    |   env      => نوشتن مستقیم در فایل .env (بدون جدول؛ نیازمند دسترسی نوشتن)
    |   array    => فقط در حافظه (برای تست)
    */
    'settings' => [
        'store' => env('IRAN_PAYMENT_SETTINGS_STORE', 'database'),
        'table' => env('IRAN_PAYMENT_SETTINGS_TABLE', 'iran_payment_settings'),
        'connection' => env('IRAN_PAYMENT_SETTINGS_CONNECTION'),

        /*
        | روت آمادهٔ ذخیرهٔ فرم.
        | ⚠️ این روت به‌طور پیش‌فرض فقط میدل‌ور web دارد. اگر کامپوننت را در
        | پنل مدیریت قرار می‌دهید، حتماً میدل‌ور احراز هویت و دسترسی را اضافه
        | کنید تا هر بازدیدکننده‌ای نتواند اعتبارنامهٔ درگاه‌ها را عوض کند:
        |   'middleware' => ['web', 'auth', 'can:manage-payments'],
        | اگر روت اختصاصی خودتان را دارید، routes را false کنید و پراپ
        | :action را به کامپوننت بدهید.
        */
        'routes' => env('IRAN_PAYMENT_SETTINGS_ROUTES', true),
        'prefix' => env('IRAN_PAYMENT_SETTINGS_PREFIX', 'iran-payment/settings'),
        'middleware' => ['web'],

        /*
        | درگاه‌هایی که نام متغیر محیطی‌شان از قرارداد GATEWAY_KEY پیروی نمی‌کند.
        | فقط برای درایور env لازم است.
        */
        'env_map' => [
            'fake.enabled' => 'IRAN_PAYMENT_FAKE_ENABLED',
            'fake.outcome' => 'IRAN_PAYMENT_FAKE_OUTCOME',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | تنظیمات رابط کاربری کامپوننت <x-iran-payment />
    |--------------------------------------------------------------------------
    */
    'ui' => [
        // auto | light | dark
        'theme' => env('IRAN_PAYMENT_UI_THEME', 'auto'),

        // grid | list
        'layout' => env('IRAN_PAYMENT_UI_LAYOUT', 'grid'),

        // اگر مقدار داشته باشد فقط همین درگاه‌ها در کامپوننت نمایش داده می‌شوند
        // مثال: ['zarinpal', 'zibal']
        'only' => [],

        // درگاه‌هایی که هرگز در کامپوننت نمایش داده نشوند
        'except' => [],

        // نمایش مبلغ در بالای فرم
        'show_amount' => true,

        // متن دکمهٔ پرداخت
        'button_label' => 'پرداخت',

        // پیام پایین فرم (null = نمایش پیام پیش‌فرض)
        'note' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | امنیت کامپوننت
    |--------------------------------------------------------------------------
    | کامپوننت مبلغ و شناسهٔ سفارش را در قالب یک توکن رمزنگاری‌شده (با APP_KEY)
    | به سرور می‌فرستد تا کاربر نتواند مبلغ را در مرورگر دست‌کاری کند.
    | اگر خودتان کنترلر اختصاصی دارید و مبلغ را سمت سرور تعیین می‌کنید،
    | می‌توانید این را خاموش کنید.
    */
    'security' => [
        'sign_payments' => env('IRAN_PAYMENT_SIGN_PAYMENTS', true),
        'token_ttl' => env('IRAN_PAYMENT_TOKEN_TTL', 3600), // ثانیه
    ],

    /*
    |--------------------------------------------------------------------------
    | قیمت‌گذاری بر اساس درگاه (درگاه‌های اعتباری)
    |--------------------------------------------------------------------------
    | هر درگاه می‌تواند مبلغ نهایی سبد را با یک درصد یا مبلغ ثابت تغییر دهد
    | (کارمزد خرید اعتباری، تخفیف درگاه نقدی، ...). جزئیات هر درگاه در کلید
    | pricing / plans / limits همان درگاه تعریف می‌شود.
    |
    | محاسبه همیشه سمت سرور انجام می‌شود؛ دست‌کاری فرم در مرورگر فقط ظاهر
    | مبلغ را عوض می‌کند، نه مبلغی که از درگاه گرفته می‌شود.
    */
    'pricing' => [
        'enabled' => env('IRAN_PAYMENT_PRICING', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | تنظیمات HTTP
    |--------------------------------------------------------------------------
    | retry را عمداً صفر گذاشته‌ایم؛ تکرار خودکار یک درخواست پرداخت می‌تواند
    | باعث ایجاد تراکنش تکراری در درگاه شود. اگر لازم شد، با احتیاط بالا ببرید.
    */
    'http' => [
        'timeout' => env('IRAN_PAYMENT_HTTP_TIMEOUT', 25),
        'connect_timeout' => env('IRAN_PAYMENT_HTTP_CONNECT_TIMEOUT', 10),
        'retry' => env('IRAN_PAYMENT_HTTP_RETRY', 0),
        'verify' => env('IRAN_PAYMENT_HTTP_VERIFY', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | لاگ
    |--------------------------------------------------------------------------
    | هر درخواست/پاسخ درگاه (بدون داده‌های حساس) در کانال مشخص‌شده ثبت می‌شود.
    */
    'logging' => [
        'enabled' => env('IRAN_PAYMENT_LOG', false),
        'channel' => env('IRAN_PAYMENT_LOG_CHANNEL'), // null => کانال پیش‌فرض
        'level' => env('IRAN_PAYMENT_LOG_LEVEL', 'info'),
    ],

    /*
    |--------------------------------------------------------------------------
    | آدرس بازگشت پس از پرداخت
    |--------------------------------------------------------------------------
    | اگر در خود کامپوننت یا در Payment مقدار return_url تعیین نشود، کاربر
    | به این آدرس‌ها هدایت می‌شود. null یعنی صفحهٔ نتیجهٔ داخلی پکیج.
    */
    'redirect' => [
        'success' => env('IRAN_PAYMENT_REDIRECT_SUCCESS'),
        'failed' => env('IRAN_PAYMENT_REDIRECT_FAILED'),
    ],

    /*
    |--------------------------------------------------------------------------
    | درگاه‌ها
    |--------------------------------------------------------------------------
    | کلید هر آیتم، همان «نام درگاه» است که در کد و در فیلد gateway استفاده
    | می‌شود. برای افزودن درگاه جدید کافی است یک کلاس بنویسید و اینجا یک
    | آیتم اضافه کنید - هیچ تغییری در هستهٔ پکیج لازم نیست.
    |
    | کلیدهای مشترک:
    |   driver      => کلاس درایور (اجباری)
    |   enabled     => فعال/غیرفعال بودن برای نمایش در کامپوننت
    |   title       => نام نمایشی
    |   description => توضیح کوتاه زیر نام در کامپوننت
    |   logo        => آدرس تصویر (اختیاری) - خالی باشد، حرف اول نام نمایش داده می‌شود
    |   color       => رنگ برند برای نشان پیش‌فرض
    |   sandbox     => حالت تست درگاه (در صورت پشتیبانی)
    |
    | کلیدهای قیمت‌گذاری (برای درگاه‌های اعتباری):
    |   type        => cash | credit  (پیش‌فرض: cash)
    |   pricing     => درصد یا مبلغ ثابت. مثال‌ها:
    |                    '12%'            => ۱۲٪ کارمزد
    |                    '+150000'        => ۱۵۰٬۰۰۰ واحد پروژه کارمزد
    |                    '-5%'            => ۵٪ تخفیف
    |                    ['mode' => 'percent', 'value' => 12, 'round_to' => 1000]
    |   plans       => پلن‌های اقساط؛ آرایه [ماه => pricing] یا رشتهٔ '4:8%, 12:22%'
    |   default_plan=> ماه پیش‌فرض وقتی مشتری اقساط انتخاب نکرده باشد
    |   limits      => ['min' => 500000, 'max' => 200000000, 'unit' => 'toman']
    |                  مبالغی که بیرون این بازه باشند، در کامپوننت غیرفعال می‌شوند.
    */
    'gateways' => [

        'zarinpal' => [
            'driver' => ZarinpalGateway::class,
            'enabled' => env('ZARINPAL_ENABLED', true),
            'title' => 'زرین‌پال',
            'description' => 'پرداخت آنی با تمام کارت‌های عضو شتاب',
            'logo' => null,
            'color' => '#FFD400',
            'sandbox' => env('ZARINPAL_SANDBOX', false),
            'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
        ],

        'zibal' => [
            'driver' => ZibalGateway::class,
            'enabled' => env('ZIBAL_ENABLED', true),
            'title' => 'زیبال',
            'description' => 'درگاه واسط با تسویهٔ سریع',
            'logo' => null,
            'color' => '#0055FF',
            'sandbox' => env('ZIBAL_SANDBOX', false),
            'merchant' => env('ZIBAL_MERCHANT', 'zibal'),
        ],

        'idpay' => [
            'driver' => IdPayGateway::class,
            'enabled' => env('IDPAY_ENABLED', true),
            'title' => 'آیدی‌پی',
            'description' => 'پرداخت امن با کارت‌های شتاب',
            'logo' => null,
            'color' => '#00B37E',
            'sandbox' => env('IDPAY_SANDBOX', false),
            'api_key' => env('IDPAY_API_KEY'),
        ],

        'payir' => [
            'driver' => PayIrGateway::class,
            'enabled' => env('PAYIR_ENABLED', true),
            'title' => 'پی‌آی‌آر',
            'description' => 'درگاه پرداخت پی',
            'logo' => null,
            'color' => '#6C3BF4',
            'api_key' => env('PAYIR_API_KEY'),
        ],

        'nextpay' => [
            'driver' => NextPayGateway::class,
            'enabled' => env('NEXTPAY_ENABLED', true),
            'title' => 'نکست‌پی',
            'description' => 'درگاه واسط نکست‌پی',
            'logo' => null,
            'color' => '#00C2A8',
            'api_key' => env('NEXTPAY_API_KEY'),
        ],

        'payping' => [
            'driver' => PayPingGateway::class,
            'enabled' => env('PAYPING_ENABLED', true),
            'title' => 'پی‌پینگ',
            'description' => 'پرداخت سریع با پی‌پینگ',
            'logo' => null,
            'color' => '#1A73E8',
            'api_key' => env('PAYPING_API_KEY'),
        ],

        'aqayepardakht' => [
            'driver' => AqayePardakhtGateway::class,
            'enabled' => env('AQAYEPARDAKHT_ENABLED', true),
            'title' => 'آقای پرداخت',
            'description' => 'درگاه واسط آقای پرداخت',
            'logo' => null,
            'color' => '#F5A623',
            // این درگاه مبلغ را به تومان می‌گیرد؛ پکیج تبدیل را خودکار انجام می‌دهد
            'amount_unit' => 'toman',
            'pin' => env('AQAYEPARDAKHT_PIN'),
        ],

        'paystar' => [
            'driver' => PayStarGateway::class,
            'enabled' => env('PAYSTAR_ENABLED', true),
            'title' => 'پی‌استار',
            'description' => 'درگاه پرداخت پی‌استار',
            'logo' => null,
            'color' => '#00A0E3',
            'api_key' => env('PAYSTAR_API_KEY'),
            'gateway_id' => env('PAYSTAR_GATEWAY_ID'),
            'payment_url' => env('PAYSTAR_PAYMENT_URL', 'https://core.paystar.ir/api/pardakht/payment'),
        ],

        'mellat' => [
            'driver' => MellatGateway::class,
            'enabled' => env('MELLAT_ENABLED', false),
            'title' => 'به‌پرداخت ملت',
            'description' => 'درگاه مستقیم بانک ملت',
            'logo' => null,
            'color' => '#E4002B',
            'terminal_id' => env('MELLAT_TERMINAL_ID'),
            'username' => env('MELLAT_USERNAME'),
            'password' => env('MELLAT_PASSWORD'),
        ],

        'sadad' => [
            'driver' => SadadGateway::class,
            'enabled' => env('SADAD_ENABLED', false),
            'title' => 'سداد (بانک ملی)',
            'description' => 'درگاه مستقیم بانک ملی ایران',
            'logo' => null,
            'color' => '#00539F',
            'terminal_id' => env('SADAD_TERMINAL_ID'),
            'merchant_id' => env('SADAD_MERCHANT_ID'),
            'private_key' => env('SADAD_PRIVATE_KEY'),   // مسیر فایل کلید خصوصی
            'key_password' => env('SADAD_KEY_PASSWORD', ''),
        ],

        'saman' => [
            'driver' => SamanGateway::class,
            'enabled' => env('SAMAN_ENABLED', false),
            'title' => 'سامان (سپ)',
            'description' => 'درگاه مستقیم بانک سامان',
            'logo' => null,
            'color' => '#0A4EA2',
            'terminal_id' => env('SAMAN_TERMINAL_ID'),
            'password' => env('SAMAN_PASSWORD', ''),
            'token_url' => env('SAMAN_TOKEN_URL', 'https://sep.shaparak.ir/onlinepg/onlinepg'),
            'payment_url' => env('SAMAN_PAYMENT_URL', 'https://sep.shaparak.ir/OnlinePG/OnlinePG'),
            'verify_url' => env('SAMAN_VERIFY_URL', 'https://sep.shaparak.ir/payments/referencepayment.asmx'),
        ],

        'parsian' => [
            'driver' => ParsianGateway::class,
            'enabled' => env('PARSIAN_ENABLED', false),
            'title' => 'پارسیان',
            'description' => 'درگاه مستقیم بانک پارسیان',
            'logo' => null,
            'color' => '#B5121B',
            'login_account' => env('PARSIAN_LOGIN_ACCOUNT'),
            'sale_url' => env('PARSIAN_SALE_URL', 'https://pec.shaparak.ir/NewIPGServices/Sale/SaleService.asmx'),
            'confirm_url' => env('PARSIAN_CONFIRM_URL', 'https://pec.shaparak.ir/NewIPGServices/Confirm/ConfirmService.asmx'),
            'payment_url' => env('PARSIAN_PAYMENT_URL', 'https://pec.shaparak.ir/NewIPG/'),
            'namespace' => env('PARSIAN_SOAP_NAMESPACE', 'https://pec.shaparak.ir/'),
        ],

        'pasargad' => [
            'driver' => PasargadGateway::class,
            'enabled' => env('PASARGAD_ENABLED', false),
            'title' => 'پاسارگاد',
            'description' => 'درگاه مستقیم بانک پاسارگاد',
            'logo' => null,
            'color' => '#FFC20E',
            'merchant_code' => env('PASARGAD_MERCHANT_CODE'),
            'terminal_code' => env('PASARGAD_TERMINAL_CODE'),
            'private_key' => env('PASARGAD_PRIVATE_KEY'),  // مسیر فایل کلید خصوصی RSA
            'key_password' => env('PASARGAD_KEY_PASSWORD', ''),
            'payment_url' => env('PASARGAD_PAYMENT_URL', 'https://pep.shaparak.ir/gateway.aspx'),
            'verify_url' => env('PASARGAD_VERIFY_URL', 'https://pep.shaparak.ir/Api/v1/Payment/Verify'),
        ],

        /*
        |--------------------------------------------------------------------------
        | درگاه اعتباری / اقساطی
        |--------------------------------------------------------------------------
        | نمونهٔ کامل یک درگاه اعتباری: مشتری می‌تواند مبلغ را اقساطی بپردازد
        | و کارمزد هر پلن با بقیه فرق دارد. اگر درگاه شما (اسنپ‌پی، دیجی‌پی،
        | سرویس اعتباری داخلی و ...) API متفاوتی دارد، فقط create_url و
        | verify_url را عوض کنید یا از این کلاس ارث‌بری کنید.
        |
        | در این نمونه: سبد یک‌میلیون تومانی با درگاه اعتباری ۴ ماهه
        | ۱٬۰۸۰٬۰۰۰ تومان و با پلن ۱۲ ماهه ۱٬۲۲۰٬۰۰۰ تومان می‌شود.
        */
        'installments' => [
            'driver' => InstallmentGateway::class,
            'type' => 'credit',
            'enabled' => env('INSTALLMENTS_ENABLED', false),
            'title' => 'خرید اقساطی',
            'description' => 'پرداخت اعتباری با اقساط ۴ تا ۱۲ ماهه',
            'logo' => null,
            'color' => '#0EA5A4',

            // کارمزد پایه (فقط اگر plans تعریف نشود استفاده می‌شود)
            'pricing' => '12%',

            // پلن‌های اقساط؛ عدد بدون علامت = درصد
            'plans' => '4:8%, 12:22%',
            'default_plan' => 4,

            // مبالغ بیرون این بازه در کامپوننت غیرفعال می‌شوند
            'limits' => [
                'min' => 500000,
                'max' => 200000000,
                'unit' => 'toman',
            ],

            // واحد مبلغی که به API این درگاه فرستاده می‌شود
            'amount_unit' => env('INSTALLMENTS_AMOUNT_UNIT', 'toman'),

            'api_key' => env('INSTALLMENTS_API_KEY'),
            'create_url' => env('INSTALLMENTS_CREATE_URL'),
            'verify_url' => env('INSTALLMENTS_VERIFY_URL'),
            'payment_url' => env('INSTALLMENTS_PAYMENT_URL'),
        ],

        /*
        |--------------------------------------------------------------------------
        | درگاه‌های اعتباری آماده: اسنپ‌پی، دیجی‌پی، تارا، رفاه (بتا)
        |--------------------------------------------------------------------------
        | هر سه از همان موتور قیمت‌گذاری بالا استفاده می‌کنند: مبلغ نقدی سبد با
        | درصد یا مبلغ ثابتِ هر درگاه عوض می‌شود و مبلغ نهایی سمت سرور محاسبه
        | می‌گردد. راهنمای کامل: docs/CREDIT-GATEWAY.md
        |
        | pricing/plans پیش‌فرض صفر است، چون در این درگاه‌ها معمولاً کارمزد را
        | پذیرنده می‌دهد نه مشتری. اگر می‌خواهید مبلغ سبد با انتخاب این درگاه
        | بیشتر شود (مثل نمونهٔ installments)، همین دو مقدار را تغییر دهید.
        */

        'snapppay' => [
            'driver' => SnappPayGateway::class,
            'type' => 'credit',
            'enabled' => env('SNAPPPAY_ENABLED', false),
            'title' => 'اسنپ‌پی',
            'description' => 'خرید اعتباری اسنپ با بازپرداخت اقساطی',
            'logo' => null,
            'color' => '#00D170',

            'pricing' => env('SNAPPPAY_PRICING', '0%'),
            'plans' => env('SNAPPPAY_PLANS', '4:0%, 12:0%'),
            'default_plan' => 4,
            'limits' => [
                'min' => 100000,
                'max' => 200000000,
                'unit' => 'toman',
            ],

            // اسنپ‌پی مبلغ را به ریال می‌گیرد
            'amount_unit' => env('SNAPPPAY_AMOUNT_UNIT', 'rial'),

            // احراز هویت: Basic base64(client_id:client_secret)
            'token_url' => env('SNAPPPAY_TOKEN_URL', 'https://fms-gateway-strapi.snapp.ir/oauth2/token'),
            'token_auth' => 'basic',
            'client_id' => env('SNAPPPAY_CLIENT_ID'),
            'client_secret' => env('SNAPPPAY_CLIENT_SECRET'),

            'create_url' => env('SNAPPPAY_CREATE_URL', 'https://fms-gateway-strapi.snapp.ir/online-pay/api/payment/request'),
            'verify_url' => env('SNAPPPAY_VERIFY_URL', 'https://fms-gateway-strapi.snapp.ir/online-pay/api/payment/verify'),
            'payment_url' => env('SNAPPPAY_PAYMENT_URL'),
        ],

        'digipay' => [
            'driver' => DigiPayGateway::class,
            'type' => 'credit',
            'enabled' => env('DIGIPAY_ENABLED', false),
            'title' => 'دیجی‌پی',
            'description' => 'خرید اقساطی دیجی‌پی (BNPL)',
            'logo' => null,
            'color' => '#E4002B',

            'pricing' => env('DIGIPAY_PRICING', '0%'),
            'plans' => env('DIGIPAY_PLANS', '4:0%, 9:0%, 12:0%'),
            'default_plan' => 4,
            'limits' => [
                'min' => 100000,
                'max' => 200000000,
                'unit' => 'toman',
            ],

            'amount_unit' => env('DIGIPAY_AMOUNT_UNIT', 'rial'),

            // احراز هویت: client_id/client_secret در بدنهٔ فرم
            'token_url' => env('DIGIPAY_TOKEN_URL', 'https://api.mydigipay.com/digipay/api/oauth/token'),
            'token_auth' => 'body',
            'client_id' => env('DIGIPAY_CLIENT_ID'),
            'client_secret' => env('DIGIPAY_CLIENT_SECRET'),

            // شناسهٔ کسب‌وکار شما در دیجی‌پی
            'provider_id' => env('DIGIPAY_PROVIDER_ID'),

            'create_url' => env('DIGIPAY_CREATE_URL', 'https://api.mydigipay.com/digipay/api/tickets/business'),
            'verify_url' => env('DIGIPAY_VERIFY_URL', 'https://api.mydigipay.com/digipay/api/purchases/verify'),
            'refund_url' => env('DIGIPAY_REFUND_URL', 'https://api.mydigipay.com/digipay/api/refunds'),
            'payment_url' => env('DIGIPAY_PAYMENT_URL'),

            // نوع خرید در مرحلهٔ تأیید؛ ۵ = اعتباری/BNPL
            'verify_type' => env('DIGIPAY_VERIFY_TYPE', 5),
        ],

        'tara' => [
            'driver' => TaraGateway::class,
            'type' => 'credit',
            'enabled' => env('TARA_ENABLED', false),
            'title' => 'تارا',
            'description' => 'خرید قسطی تارا',
            'logo' => null,
            'color' => '#7C3AED',

            'pricing' => env('TARA_PRICING', '0%'),
            'plans' => env('TARA_PLANS', '4:0%, 6:0%, 12:0%'),
            'default_plan' => 4,
            'limits' => [
                'min' => 100000,
                'max' => 200000000,
                'unit' => 'toman',
            ],

            'amount_unit' => env('TARA_AMOUNT_UNIT', 'toman'),

            // مقادیر این چهار خط را از قرارداد/پنل تارا بردارید
            'api_key' => env('TARA_API_KEY'),
            'create_url' => env('TARA_CREATE_URL'),
            'verify_url' => env('TARA_VERIFY_URL'),
            'payment_url' => env('TARA_PAYMENT_URL'),

            // اگر تارا کد عددی برمی‌گرداند (۰ = موفق)
            'success_values' => env('TARA_SUCCESS_VALUES', '0,ok,success,paid'),
        ],

        /*
        | درگاه اعتباری بانک رفاه — ویژهٔ بازنشستگان (بستر تأمین اعتبار «بتا»)
        |
        | این درگاه صفحهٔ پرداخت ندارد و API محور است: پس از استعلام اعتبار،
        | بانک یک رمز یکبارمصرف (OTP) به موبایل مشتری پیامک می‌کند و پکیج
        | صفحهٔ ورود رمز را نشان می‌دهد. کد ملی مشتری باید در meta پرداخت باشد:
        |   Payment::make(...)->withMeta(['national_code' => '0012345678'])
        */
        'refah' => [
            'driver' => RefahGateway::class,
            'type' => 'credit',
            'enabled' => env('REFAH_ENABLED', false),
            'title' => 'رفاه ویژه بازنشستگان',
            'description' => 'خرید اعتباری کالا با بستر تأمین اعتبار بانک رفاه (بتا)',
            'logo' => null,
            'color' => '#0B5FA5',

            'pricing' => env('REFAH_PRICING', '0%'),
            'plans' => env('REFAH_PLANS', '6:0%, 12:0%, 18:0%, 24:0%, 36:0%'),
            'default_plan' => 12,
            'limits' => [
                'min' => 100000,
                'max' => 200000000,
                'unit' => 'toman',
            ],

            // مبلغ در سامانهٔ بتا به ریال است
            'amount_unit' => env('REFAH_AMOUNT_UNIT', 'rial'),

            // احراز هویت: OAuth2 با client_id/client_secret در بدنهٔ فرم
            'token_url' => env('REFAH_TOKEN_URL', 'https://api.rb24.ir/connect/token'),
            'token_auth' => 'body',
            'grant_type' => env('REFAH_GRANT_TYPE', 'client_credentials'),
            'client_id' => env('REFAH_CLIENT_ID'),
            'client_secret' => env('REFAH_CLIENT_SECRET'),
            // API-KEY دریافتی از سامانهٔ بتا (هدر apikey)
            'api_key' => env('REFAH_API_KEY'),

            // آدرس پایهٔ سرویس‌های بتا (مسیرها: /beta/1.0/...)
            'base_url' => env('REFAH_BASE_URL', 'https://api.rb24.ir'),

            // عنوان فروش اقساطی که در سامانهٔ بتا ثبت می‌شود
            'sale_title' => env('REFAH_SALE_TITLE', 'خرید کالا'),

            // ماه شروع اقساط (مثل 1402/01)؛ خالی = اولین ماه مجاز از سرویس بانک
            'start_date_year_month' => env('REFAH_START_DATE_YEAR_MONTH'),
            // تاریخ شروع برداشت اقساط (اختیاری)
            'start_date' => env('REFAH_START_DATE'),

            // قبل از ارسال پیامک، اعتبار مشتری استعلام و با مبلغ مقایسه شود
            'check_credit' => env('REFAH_CHECK_CREDIT', true),
        ],

        /*
        | درگاه آزمایشی - برای تست جریان پرداخت در development و تست‌های خودکار.
        | در محیط production حتماً enabled را false کنید.
        */
        'fake' => [
            'driver' => \Taha20\IranPayment\Gateways\FakeGateway::class,
            'enabled' => env('IRAN_PAYMENT_FAKE_ENABLED', false),
            'title' => 'درگاه آزمایشی',
            'description' => 'فقط برای تست - بدون پرداخت واقعی',
            'logo' => null,
            'color' => '#8B5CF6',
            'outcome' => env('IRAN_PAYMENT_FAKE_OUTCOME', 'success'), // success|failed|cancel
        ],

    ],
];
