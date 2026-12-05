<?php

namespace Taha20\IranPayment\Gateways;

use Illuminate\Support\Arr;
use Taha20\IranPayment\Exceptions\ConfigurationException;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Support\VerificationResult;

/**
 * درگاه اعتباری/اقساطی با API سادهٔ REST.
 *
 * این درایور برای وصل‌شدن به سرویس‌های «خرید اعتباری» و «فروش اقساطی»
 * نوشته شده است؛ چه درگاه واسط ایرانی (اسنپ‌پی، دیجی‌پی، ...) که API
 * توکن‌محور دارد، چه سرویس اعتباری داخلی خود فروشگاه.
 *
 * جریان کار:
 *   ۱) POST به create_url با مبلغ، شمارهٔ سفارش، آدرس بازگشت و تعداد اقساط
 *   ۲) خواندن توکن و آدرس پرداخت از پاسخ و هدایت مشتری
 *   ۳) POST به verify_url هنگام بازگشت و تأیید نهایی
 *
 * نام فیلدهای پاسخ قابل تنظیم است (token_field / redirect_field / ...) تا
 * با نام‌گذاری‌های مختلف سازگار باشد:
 *
 *   'token_field'     => 'data.token'
 *   'redirect_field'  => 'data.payment_url'
 *   'status_field'    => 'data.status'
 *   'reference_field' => 'data.reference_id'
 */
class InstallmentGateway extends AbstractCreditGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $payload = array_filter([
            'amount' => $this->amountFor($transaction),
            'order_id' => (string) $transaction->order_id,
            'callback_url' => $this->callbackUrl($transaction),
            'description' => $transaction->description,
            'mobile' => $transaction->mobile,
            'installments' => $this->selectedMonths($transaction),
        ], static fn ($value) => $value !== null && $value !== '');

        $data = $this->postJson($this->require('create_url'), $payload, $this->headers());

        $token = $this->pick($data, [
            (string) $this->config('token_field', 'token'),
            'token', 'payment_token', 'id', 'data.token', 'data.id',
        ]);

        if ($token === null || $token === '') {
            throw GatewayRequestException::invalidResponse($this->name());
        }

        $url = $this->pick($data, [
            (string) $this->config('redirect_field', 'redirect_url'),
            'redirect_url', 'payment_url', 'url', 'data.redirect_url', 'data.payment_url',
        ]);

        if ($url === null || $url === '') {
            $url = $this->buildPaymentUrl((string) $token);
        }

        return PaymentResponse::redirect((string) $url, (string) $token, $data);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        $token = $this->value($callback, ['token', 'payment_token', 'id'], $transaction->reference);

        $data = $this->postJson($this->require('verify_url'), array_filter([
            'token' => $token,
            'amount' => $this->amountFor($transaction),
            'order_id' => (string) $transaction->order_id,
        ], static fn ($value) => $value !== null && $value !== ''), $this->headers());

        $statusField = (string) $this->config('status_field', 'status');
        $status = strtolower((string) $this->pick($data, [$statusField, 'status', 'result', 'data.status'], ''));

        $verified = filter_var(
            $this->pick($data, ['success', 'verified', 'data.success', 'data.verified']),
            FILTER_VALIDATE_BOOLEAN
        ) || in_array($status, ['ok', 'paid', 'success', 'successful', 'verified', 'approved'], true);

        $referenceField = (string) $this->config('reference_field', 'reference_id');
        $reference = $this->pick($data, [
            $referenceField, 'reference_id', 'tracking_code', 'rrn', 'data.reference_id', 'data.tracking_code',
        ]);

        if (! $verified) {
            $message = $this->pick($data, ['message', 'error', 'data.message', 'data.error']);

            return VerificationResult::failure(
                (string) ($message ?: 'پرداخت اعتباری تأیید نشد.'),
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        // اگر درگاه مبلغ را برگرداند، حتماً باید با مبلغ تراکنش یکی باشد
        if (! $this->amountMatches($transaction, $this->pick($data, ['amount', 'data.amount']))) {
            return VerificationResult::failure(
                'مبلغ تأییدشده با مبلغ تراکنش یکسان نیست.',
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        return VerificationResult::success(
            referenceId: $reference !== null ? (string) $reference : (string) $transaction->reference,
            trackingCode: (string) ($this->pick($data, ['tracking_code', 'data.tracking_code']) ?? $reference),
            cardNumber: ($card = $this->pick($data, ['card_number', 'data.card_number'])) !== null ? (string) $card : null,
            amount: (int) $transaction->amount,
            message: 'پرداخت اعتباری با موفقیت تأیید شد.',
            raw: $data
        );
    }

    /**
     * هدرهای احراز هویت؛ اگر api_key تنظیم نشده باشد، هدر فرستاده نمی‌شود.
     *
     * @return array<string, string>
     */
    protected function headers(): array
    {
        $key = (string) $this->config('api_key', '');

        if ($key === '') {
            return [];
        }

        return [
            'Authorization' => 'Bearer '.$key,
            'X-Api-Key' => $key,
        ];
    }

    /**
     * ساخت آدرس پرداخت وقتی درگاه آدرس کامل برنمی‌گرداند.
     */
    protected function buildPaymentUrl(string $token): string
    {
        $base = (string) $this->config('payment_url', '');

        if ($base === '') {
            throw ConfigurationException::missing($this->name(), 'payment_url');
        }

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query(['token' => $token]);
    }

    /**
     * خواندن اولین مقدار موجود از میان چند مسیر (با پشتیبانی نقطه‌ای: data.token).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $paths
     */
    protected function pick(array $data, array $paths, mixed $default = null): mixed
    {
        foreach ($paths as $path) {
            if ($path === '') {
                continue;
            }

            $value = Arr::get($data, $path);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $default;
    }
}
