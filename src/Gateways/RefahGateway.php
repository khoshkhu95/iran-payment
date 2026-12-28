<?php

namespace Taha20\IranPayment\Gateways;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Exceptions\InvalidPaymentException;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Support\Amount;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Support\Persian;
use Taha20\IranPayment\Support\RefundResult;
use Taha20\IranPayment\Support\VerificationResult;

/**
 * درگاه اعتباری بانک رفاه — ویژهٔ بازنشستگان (بستر تأمین اعتبار «بتا» / BeTA).
 *
 * برخلاف اسنپ‌پی و دیجی‌پی، بتا صفحهٔ پرداخت ندارد و کاملاً API محور است:
 *
 *   ۱) POST beta/1.0/credit/{nationalCode}/inquiry
 *      استعلام اعتبار و توان بازپرداخت مشتری (اعتبار + شمارهٔ موبایل).
 *   ۲) POST beta/1.0/credit/{nationalCode}/request
 *      ثبت درخواست فروش اقساطی؛ بانک یک رمز یکبارمصرف (۲ دقیقه اعتبار) به
 *      موبایل مشتری پیامک می‌کند.
 *   ۳) صفحهٔ ورود رمز (ویو otp.blade.php) به مشتری نشان داده می‌شود؛ فرم به
 *      آدرس بازگشت همین تراکنش POST می‌کند.
 *   ۴) POST beta/1.0/credit/{nationalCode}/consume
 *      با همان اطلاعات مرحلهٔ ۲ + otp + requestId؛ پاسخ، شناسهٔ فروش است.
 *   ۵) بازگشت وجه = DELETE beta/1.0/order/{id}/delete (حذف کامل فروش، فقط
 *      تا وقتی هیچ قسطی پردازش نشده باشد).
 *
 * کد ملی مشتری باید هنگام ساخت پرداخت در meta قرار بگیرد:
 *
 *   Payment::make(10_000_000, 'ORD-1')->withMeta(['national_code' => '0012345678']);
 *
 * احراز هویت:
 *   - توکن OAuth2 از {token_url} با client_id/client_secret (body form)
 *   - هدرهای هر درخواست: Authorization: Bearer {token}، apikey، TerminalName
 *
 * تنظیمات کلیدی (config یا پنل تنظیمات):
 *   client_id, client_secret, api_key, token_url, base_url
 *   sale_title, start_date_year_month, start_date, check_credit
 *   amount_unit (پیش‌فرض rial)، pricing / plans / limits مثل بقیهٔ درگاه‌های اعتباری
 *
 * سرویس‌های تکمیلی بتا (لیست فروش ماه، جدول اقساط، حذف قسط، ویرایش فروش و
 * استعلام با requestId) هم به‌صورت متدهای عمومی همین کلاس در دسترس‌اند.
 */
class RefahGateway extends OAuthCreditGateway
{
    /**
     * کدهای خطای سامانهٔ بتا (طبق مستندات BetaApiDoc، بازنگری ۳.۱).
     *
     * @var array<int, string>
     */
    protected const STATUS_MESSAGES = [
        400 => 'خطای اعتبارسنجی رخ داده است.',
        403 => 'شما مجوز دسترسی به این بخش را ندارید.',
        500 => 'خطای سیستمی از سمت سامانهٔ بتا رخ داد.',
        4403 => 'کلید API (apikey) به درستی وارد نشده است.',
        4404 => 'دسترسی محدود است.',
        4406 => 'درخواست تکراری است.',
        4440 => 'اطلاعات ورودی معتبر نیست.',
        4441 => 'مبلغ یا تعداد اقساط اشتباه است.',
        4442 => 'عنوان فروش اشتباه است.',
        4443 => 'کد ملی اشتباه است.',
        4444 => 'رمز یکبارمصرف قبلاً برای مشتری ارسال شده است؛ لطفاً کمی صبر کنید.',
        4445 => 'تاریخ برداشت اقساط معتبر نیست.',
        4446 => 'رمز یکبارمصرف اشتباه است.',
        4447 => 'سال و ماه ارسالی برای دریافت گزارش معتبر نیست.',
        4450 => 'مشتری اجازه‌نامهٔ استعلام و کسر اقساط را امضا نکرده است.',
        4451 => 'مشتری پروفایل خود را تکمیل نکرده است.',
        4452 => 'مشتری اعتبارسنجی نشده یا نیاز به اعتبارسنجی مجدد دارد.',
        4453 => 'مشتری اعتبار ندارد.',
        4455 => 'مشتری در طرح دیگری ثبت‌نام کرده و تا پایان آن امکان شرکت در طرح‌های دیگر را ندارد.',
        4460 => 'شناسهٔ فروش نامعتبر است.',
        4461 => 'مبلغ درخواستی بیشتر از اعتبار مشتری است.',
        4462 => 'امکان ایجاد اقساط بیشتر از ۶۳ ماه وجود ندارد.',
        4463 => 'امکان ثبت بیش از ۸ خرید در ماه برای یک مشتری از طرف یک پذیرنده وجود ندارد.',
        4464 => 'به دلیل پردازش رکوردهای اقساط، امکان حذف این فروش وجود ندارد.',
        4466 => 'به دلیل پردازش رکورد اقساط، امکان ویرایش فروش وجود ندارد.',
        4468 => 'شناسهٔ قسط نامعتبر است.',
        4470 => 'امکان استفاده از سرویس‌های API برای این پذیرنده وجود ندارد.',
        4471 => 'پذیرنده با این مشخصات یافت نشد.',
        4473 => 'پذیرنده غیرفعال است.',
        4474 => 'پذیرنده مجاز به این عملیات نیست.',
        4475 => 'پذیرنده تفاهم‌نامهٔ فعالی ندارد.',
        4476 => 'کارمزد شما به درستی تعریف نشده است؛ با مدیریت امور شعب استان خود تماس بگیرید.',
        4775 => 'پذیرنده تفاهم‌نامهٔ فعالی ندارد.',
    ];

    /*
    |--------------------------------------------------------------------------
    | جریان پرداخت (قرارداد Gateway)
    |--------------------------------------------------------------------------
    */

    public function purchase(Transaction $transaction): PaymentResponse
    {
        $nationalCode = $this->nationalCode($transaction);
        $inquiry = $this->inquiry($nationalCode);
        $amount = $this->amountFor($transaction);

        if ($this->bool('check_credit', true)) {
            if ($inquiry['credit'] <= 0) {
                throw GatewayRequestException::fromResponse(
                    $this->name(),
                    'مشتری اعتبار قابل استفاده ندارد (توان بازپرداخت صفر است).'
                );
            }

            if ($amount > $inquiry['credit']) {
                throw GatewayRequestException::fromResponse(
                    $this->name(),
                    sprintf(
                        'مبلغ درخواستی (%s) بیشتر از اعتبار مشتری (%s) است.',
                        Amount::format($amount, false),
                        Amount::format($inquiry['credit'], false)
                    )
                );
            }
        }

        // مرحلهٔ ۲: ارسال رمز یکبارمصرف به موبایل مشتری
        $this->assertSuccessful(
            $this->call('post', "beta/1.0/credit/{$nationalCode}/request", $this->salePayload($transaction)),
            'ارسال رمز یکبارمصرف'
        );

        // requestId برای استعلام فروش و مرحلهٔ consume؛ در ستون reference ذخیره می‌شود
        $requestId = (string) Str::uuid();

        $html = view('iran-payment::otp', [
            'transaction' => $transaction,
            'action' => $this->callbackUrl($transaction),
            'amount' => Amount::format((int) $transaction->amount),
            'months' => $this->installmentsFor($transaction),
            'maskedPhone' => $this->maskPhone($inquiry['cellphone'] ?: $transaction->mobile),
            'gatewayTitle' => $this->title(),
            'color' => (string) $this->config('color', '#0B5FA5'),
        ])->render();

        return PaymentResponse::html($html, $requestId);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        $otp = preg_replace('/\D+/', '', Persian::latin((string) $this->value($callback, ['otp', 'code', 'OTP'], ''))) ?? '';
        $requestId = trim((string) $transaction->reference);

        if ($otp === '') {
            return VerificationResult::failure('رمز یکبارمصرف وارد نشده است.', $callback, $requestId ?: null);
        }

        if ($requestId === '') {
            return VerificationResult::failure('شناسهٔ درخواست این تراکنش یافت نشد؛ پرداخت را دوباره شروع کنید.', $callback);
        }

        try {
            $nationalCode = $this->nationalCode($transaction);

            // اطلاعات باید دقیقاً همان مرحلهٔ request باشد؛ وگرنه رمز یکبارمصرف باطل می‌شود
            $payload = $this->salePayload($transaction) + [
                'otp' => $otp,
                'requestId' => $requestId,
            ];

            $data = $this->call('post', "beta/1.0/credit/{$nationalCode}/consume", $payload);
        } catch (GatewayRequestException $e) {
            return VerificationResult::failure($e->getMessage(), ['error' => $e->getMessage()], $requestId);
        }

        if (! $this->isSuccess($data)) {
            return VerificationResult::failure($this->errorMessage($data, 'ثبت فروش'), $data, $requestId);
        }

        $saleId = $this->pick($data, ['data']);

        if ($saleId === null || $saleId === '' || ! is_scalar($saleId)) {
            return VerificationResult::failure('شناسهٔ فروش از سمت بانک رفاه دریافت نشد.', $data, $requestId);
        }

        $saleId = (string) $saleId;

        return VerificationResult::success(
            referenceId: $saleId,
            trackingCode: $saleId,
            amount: (int) $transaction->amount,
            message: 'پرداخت اعتباری رفاه با موفقیت ثبت شد.',
            raw: $data
        );
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function refund(Transaction $transaction, ?int $amount = null): RefundResult
    {
        if ($amount !== null && $amount !== (int) $transaction->amount) {
            return RefundResult::failure('حذف فروش در بانک رفاه فقط به‌صورت کامل امکان‌پذیر است و بازگشت وجه جزئی پشتیبانی نمی‌شود.');
        }

        $saleId = trim((string) $transaction->reference);

        if ($saleId === '') {
            return RefundResult::failure('شناسهٔ فروش برای حذف در بانک رفاه یافت نشد.');
        }

        try {
            $data = $this->deleteOrder($saleId);
        } catch (GatewayRequestException $e) {
            return RefundResult::failure($e->getMessage(), $e->response());
        }

        return RefundResult::success($saleId, 'فروش در بانک رفاه حذف شد.', $data);
    }

    public function metadata(): array
    {
        return array_merge(parent::metadata(), [
            'provider' => 'refah',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | سرویس‌های عمومی بتا (برای استفادهٔ مستقیم در کد پروژه)
    |--------------------------------------------------------------------------
    */

    /**
     * استعلام اعتبار و توان بازپرداخت مشتری.
     *
     * @return array{national_code: string, credit: int, cellphone: ?string, raw: array<string, mixed>}
     */
    public function inquiry(string $nationalCode): array
    {
        $code = $this->normalizeNationalCode($nationalCode);

        $data = $this->assertSuccessful(
            $this->call('post', "beta/1.0/credit/{$code}/inquiry"),
            'استعلام اعتبار'
        );

        $payload = (array) ($data['data'] ?? []);

        return [
            'national_code' => (string) ($payload['nationalCode'] ?? $code),
            'credit' => (int) ($payload['credit'] ?? 0),
            'cellphone' => isset($payload['cellphone']) && $payload['cellphone'] !== ''
                ? (string) $payload['cellphone']
                : null,
            'raw' => $data,
        ];
    }

    /**
     * ماه‌های مجاز برای شروع اقساط (خروجی سرویس date/validate).
     *
     * @return array<string, string> مثل ['1402/01' => '1402 - فروردین']
     */
    public function validStartMonths(bool $fresh = false): array
    {
        $cacheKey = $this->monthsCacheKey();

        if (! $fresh) {
            try {
                $cached = Cache::get($cacheKey);
            } catch (\Throwable) {
                $cached = null;
            }

            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        }

        $data = $this->assertSuccessful(
            $this->call('get', 'beta/1.0/date/validate'),
            'استعلام ماه‌های قابل قبول شروع اقساط'
        );

        $raw = $this->pick($data, ['data.data', 'data'], []);
        $months = [];

        if (is_array($raw)) {
            foreach ($raw as $key => $label) {
                if (is_string($key) && is_scalar($label) && trim($key) !== '') {
                    $months[$key] = (string) $label;
                }
            }
        }

        if ($months === []) {
            throw GatewayRequestException::invalidResponse($this->name());
        }

        try {
            Cache::put(
                $cacheKey,
                $months,
                now()->addSeconds(max(60, (int) $this->config('months_cache_ttl', 21600)))
            );
        } catch (\Throwable) {
            // کش اختیاری است
        }

        return $months;
    }

    /**
     * لیست فروش‌های یک ماه شمسی.
     *
     * @return array{total: int, items: array<int, mixed>, raw: array<string, mixed>}
     */
    public function orders(string $yearMonth): array
    {
        $ym = $this->normalizeYearMonth($yearMonth);

        $data = $this->assertSuccessful(
            $this->call('get', "beta/1.0/order/{$ym}/all"),
            'دریافت لیست فروش'
        );

        return [
            'total' => (int) $this->pick($data, ['data.totalRecords'], 0),
            'items' => (array) $this->pick($data, ['data.data'], []),
            'raw' => $data,
        ];
    }

    /**
     * جدول اقساط یک فروش.
     *
     * @return array{total: int, items: array<int, mixed>, raw: array<string, mixed>}
     */
    public function installments(int|string $orderId): array
    {
        $id = $this->normalizeId($orderId, 'شناسهٔ فروش');

        $data = $this->assertSuccessful(
            $this->call('get', "beta/1.0/order/{$id}/installments"),
            'دریافت جدول اقساط'
        );

        return [
            'total' => (int) $this->pick($data, ['data.totalRecords'], 0),
            'items' => (array) $this->pick($data, ['data.data'], []),
            'raw' => $data,
        ];
    }

    /**
     * استعلام فروش بر اساس شناسهٔ یکتا (requestId).
     *
     * @return array<string, mixed>
     */
    public function orderByRequestId(string $requestId): array
    {
        $id = trim($requestId);

        if ($id === '') {
            throw InvalidPaymentException::invalidIdentifier('شناسهٔ درخواست');
        }

        $data = $this->assertSuccessful(
            $this->call('get', 'beta/1.0/order/'.rawurlencode($id)),
            'استعلام فروش'
        );

        return (array) ($data['data'] ?? []);
    }

    /**
     * حذف کامل فروش (فقط تا وقتی هیچ قسطی پردازش نشده باشد).
     *
     * @return array<string, mixed>
     */
    public function deleteOrder(int|string $orderId): array
    {
        $id = $this->normalizeId($orderId, 'شناسهٔ فروش');

        return $this->assertSuccessful(
            $this->call('delete', "beta/1.0/order/{$id}/delete"),
            'حذف فروش'
        );
    }

    /**
     * حذف یک قسط از جدول اقساط (فقط قسط پردازش‌نشده).
     *
     * @return array<string, mixed>
     */
    public function deleteInstallment(int|string $orderId, int|string $installmentId): array
    {
        $id = $this->normalizeId($orderId, 'شناسهٔ فروش');
        $installment = $this->normalizeId($installmentId, 'شناسهٔ قسط');

        return $this->assertSuccessful(
            $this->call('delete', "beta/1.0/order/{$id}/installments/{$installment}/delete"),
            'حذف قسط'
        );
    }

    /**
     * درخواست ویرایش فروش (بانک رمز یکبارمصرف برای مشتری پیامک می‌کند).
     *
     * @param  array<string, mixed>  $payload  title, startDate, amount, numberOfInstallments, startDateYearMonth
     * @return array<string, mixed>
     */
    public function requestEditSale(int|string $orderId, array $payload): array
    {
        $id = $this->normalizeId($orderId, 'شناسهٔ فروش');

        return $this->assertSuccessful(
            $this->call('post', "beta/1.0/order/{$id}/request", $this->editPayload($payload, false)),
            'درخواست ویرایش فروش'
        );
    }

    /**
     * ویرایش نهایی فروش با رمز یکبارمصرف ارسال‌شده به مشتری.
     *
     * @param  array<string, mixed>  $payload  title, startDate, amount, numberOfInstallments, startDateYearMonth, otp
     * @return array<string, mixed>
     */
    public function editSale(int|string $orderId, array $payload): array
    {
        $id = $this->normalizeId($orderId, 'شناسهٔ فروش');

        return $this->assertSuccessful(
            $this->call('put', "beta/1.0/order/{$id}", $this->editPayload($payload, true)),
            'ویرایش فروش'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | احراز هویت و اتصال
    |--------------------------------------------------------------------------
    */

    /**
     * هدرهای درخواست‌های بتا: توکن Bearer + apikey + TerminalName.
     *
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        $terminal = trim((string) $this->config('terminal_name', $this->config('client_id', '')));

        return array_filter([
            'Authorization' => 'Bearer '.$this->accessToken(),
            'apikey' => trim((string) $this->config('api_key', '')),
            'TerminalName' => $terminal,
            'Content-Type' => 'application/json',
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * آدرس کامل یک مسیر روی سرور بتا.
     */
    protected function apiUrl(string $path): string
    {
        $base = rtrim((string) $this->config('base_url', 'https://api.rb24.ir'), '/');

        return $base.'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function call(string $method, string $path, array $payload = []): array
    {
        $url = $this->apiUrl($path);
        $headers = $this->authHeaders();

        return match ($method) {
            'get' => $this->getJson($url, $payload, $headers),
            'put' => $this->putJson($url, $payload, $headers),
            'delete' => $this->deleteJson($url, $payload, $headers),
            default => $this->postJson($url, $payload, $headers),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | ساخت بدنهٔ درخواست
    |--------------------------------------------------------------------------
    */

    /**
     * بدنهٔ یکسان مرحلهٔ request و consume.
     *
     * رمز یکبارمصرف به همین مقادیر حساس است؛ تغییر هر کدام آن را باطل می‌کند،
     * پس هر دو مرحله از همین متد استفاده می‌کنند تا خروجی یکسان باشد.
     *
     * @return array<string, mixed>
     */
    protected function salePayload(Transaction $transaction): array
    {
        $payload = [
            'title' => $this->saleTitle($transaction),
            'amount' => $this->amountFor($transaction),
            'numberOfInstallments' => $this->installmentsFor($transaction),
        ];

        $startDate = trim((string) $this->config('start_date', ''));

        if ($startDate !== '') {
            $payload['startDate'] = $startDate;
        }

        $yearMonth = $this->startDateYearMonth();

        if ($yearMonth !== null && $yearMonth !== '') {
            $payload['startDateYearMonth'] = $yearMonth;
        }

        return $payload;
    }

    protected function saleTitle(Transaction $transaction): string
    {
        $title = trim((string) ($transaction->description ?: $this->config('sale_title', 'خرید کالا')));

        return $title !== '' ? mb_substr($title, 0, 100) : 'خرید کالا';
    }

    /**
     * تعداد اقساط ارسالی به بانک (از پلن انتخاب‌شده؛ وگرنه default_plan).
     */
    protected function installmentsFor(Transaction $transaction): int
    {
        $months = $this->selectedMonths($transaction) ?? (int) $this->config('default_plan', 1);

        return max(1, $months);
    }

    /**
     * ماه شروع اقساط: مقدار config، وگرنه اولین ماه مجاز از سرویس بانک.
     */
    protected function startDateYearMonth(): ?string
    {
        $configured = trim((string) $this->config('start_date_year_month', ''));

        if ($configured !== '') {
            return $configured;
        }

        $months = $this->validStartMonths();
        $first = array_key_first($months);

        return $first !== null ? (string) $first : null;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function editPayload(array $input, bool $withOtp): array
    {
        $payload = array_filter([
            'title' => isset($input['title']) ? (string) $input['title'] : null,
            'startDate' => $input['startDate'] ?? $input['start_date'] ?? null,
            'amount' => isset($input['amount']) ? (int) $input['amount'] : null,
            'numberOfInstallments' => isset($input['numberOfInstallments'])
                ? (int) $input['numberOfInstallments']
                : (isset($input['installments']) ? (int) $input['installments'] : null),
            'startDateYearMonth' => $input['startDateYearMonth'] ?? $input['start_date_year_month'] ?? null,
        ], static fn ($value) => $value !== null && $value !== '');

        if ($withOtp) {
            $otp = preg_replace('/\D+/', '', Persian::latin((string) ($input['otp'] ?? ''))) ?? '';

            if ($otp === '') {
                throw InvalidPaymentException::missingOtp();
            }

            $payload['otp'] = $otp;
        }

        return $payload;
    }

    /*
    |--------------------------------------------------------------------------
    | پاسخ و خطا
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $data
     */
    protected function isSuccess(array $data): bool
    {
        return isset($data['status']) && (int) $data['status'] === 200;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function assertSuccessful(array $data, string $action): array
    {
        if ($this->isSuccess($data)) {
            return $data;
        }

        // بعضی سرویس‌ها (مثل date/validate) فقط data برمی‌گردانند و status ندارند
        if (! array_key_exists('status', $data) && array_key_exists('data', $data)) {
            return $data;
        }

        throw GatewayRequestException::fromResponse($this->name(), $this->errorMessage($data, $action), $data);
    }

    /**
     * پیام خطای خوانا: اول پیام خود بانک، بعد ترجمهٔ کد وضعیت.
     *
     * @param  array<string, mixed>  $data
     */
    protected function errorMessage(array $data, ?string $action = null): string
    {
        $status = isset($data['status']) ? (int) $data['status'] : 0;
        $message = trim((string) ($data['message'] ?? ''));

        if ($message !== '') {
            return $message;
        }

        if (isset(self::STATUS_MESSAGES[$status])) {
            return self::STATUS_MESSAGES[$status];
        }

        return $action !== null
            ? sprintf('%s ناموفق بود (کد وضعیت %d).', $action, $status)
            : sprintf('خطای نامشخص از سمت بانک رفاه (کد وضعیت %d).', $status);
    }

    /*
    |--------------------------------------------------------------------------
    | ابزارهای داده
    |--------------------------------------------------------------------------
    */

    /**
     * کد ملی مشتری از meta تراکنش.
     */
    protected function nationalCode(Transaction $transaction): string
    {
        $meta = $transaction->meta ?? [];
        $raw = $this->pick($meta, [
            'national_code', 'nationalCode', 'national_id', 'nationalId', 'melli_code', 'melliCode',
        ]);

        if ($raw === null || trim((string) $raw) === '') {
            throw InvalidPaymentException::nationalCodeMissing();
        }

        return $this->normalizeNationalCode((string) $raw);
    }

    protected function normalizeNationalCode(string $value): string
    {
        $code = preg_replace('/\D+/', '', Persian::latin($value)) ?? '';

        if (strlen($code) !== 10) {
            throw InvalidPaymentException::invalidNationalCode();
        }

        return $code;
    }

    /**
     * تبدیل «1401/01» یا «1401-1» به قالب ۶ رقمی YYYYMM (مثل 140101).
     */
    protected function normalizeYearMonth(string $value): string
    {
        $digits = preg_replace('/\D+/', '', Persian::latin($value)) ?? '';

        if (strlen($digits) === 5) {
            $digits = substr($digits, 0, 4).'0'.substr($digits, 4);
        }

        if (strlen($digits) !== 6) {
            throw InvalidPaymentException::invalidYearMonth($value);
        }

        return $digits;
    }

    protected function normalizeId(int|string $value, string $label): string
    {
        $id = preg_replace('/\D+/', '', Persian::latin((string) $value)) ?? '';

        if ($id === '') {
            throw InvalidPaymentException::invalidIdentifier($label);
        }

        return $id;
    }

    /**
     * ماسک‌کردن شمارهٔ موبایل برای نمایش در صفحهٔ رمز (۰۹۱۲***۴۵۶۷).
     */
    protected function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', Persian::latin((string) $phone)) ?? '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) < 7) {
            return $digits;
        }

        return substr($digits, 0, 4).'***'.substr($digits, -4);
    }

    protected function monthsCacheKey(): string
    {
        return 'iran-payment:refah:months:'.sha1(
            (string) $this->config('base_url', '').'|'.(string) $this->config('client_id', '')
        );
    }
}
