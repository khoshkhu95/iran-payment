<?php

namespace Taha20\IranPayment\Gateways;

use Taha20\IranPayment\Exceptions\ConfigurationException;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Support\VerificationResult;

/**
 * درگاه پرداخت اعتباری اسنپ‌پی (Snapp Pay).
 *
 * جریان کار:
 *   ۱) POST {create_url}  ← مبلغ، شمارهٔ تراکنش و آدرس بازگشت
 *      پاسخ: paymentToken + paymentPageUrl
 *   ۲) هدایت مشتری به paymentPageUrl (صفحهٔ احراز هویت و انتخاب اقساط اسنپ‌پی)
 *   ۳) بازگشت مشتری به آدرس بازگشت پکیج با paymentToken
 *   ۴) GET {verify_url}?paymentToken=...  ← تأیید نهایی و دریافت شناسهٔ تراکنش
 *
 * تنظیمات (همه از پنل تنظیمات یا config قابل تغییرند):
 *   token_url, client_id, client_secret, token_auth=basic
 *   create_url, verify_url
 *   amount_unit (پیش‌فرض rial)
 *   token_field / redirect_field / status_field / reference_field
 *
 * نکته: آدرس‌های پیش‌فرض بر اساس ساختار عمومی سرویس تنظیم شده‌اند. اگر
 * حساب شما روی محیط دیگری (sandbox یا دامنهٔ اختصاصی) صادر شده است،
 * همان آدرس‌ها را در پنل تنظیمات وارد کنید؛ نیازی به تغییر کد نیست.
 */
class SnappPayGateway extends OAuthCreditGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $payload = array_filter([
            'amount' => $this->amountFor($transaction),
            'transactionId' => (string) ($transaction->order_id ?: $transaction->uuid),
            'returnURL' => $this->callbackUrl($transaction),
            'mobile' => $transaction->mobile,
            'description' => $transaction->description,
        ], static fn ($value) => $value !== null && $value !== '');

        $data = $this->postJson($this->require('create_url'), $payload, $this->authHeaders());

        $token = $this->pick($data, [
            (string) $this->config('token_field', 'paymentToken'),
            'paymentToken', 'payment_token', 'data.paymentToken', 'token', 'data.token',
        ]);

        $url = $this->pick($data, [
            (string) $this->config('redirect_field', 'paymentPageUrl'),
            'paymentPageUrl', 'paymentUrl', 'redirectUrl',
            'data.paymentPageUrl', 'data.paymentUrl', 'data.redirectUrl',
        ]);

        if ($token === null || $token === '') {
            throw GatewayRequestException::invalidResponse($this->name());
        }

        if ($url === null || $url === '') {
            $url = $this->buildPaymentUrl((string) $token);
        }

        return PaymentResponse::redirect((string) $url, (string) $token, $data);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        $token = (string) $this->value(
            $callback,
            ['paymentToken', 'payment_token', 'token'],
            $transaction->reference
        );

        $data = $this->getJson($this->require('verify_url'), [
            'paymentToken' => $token,
        ], $this->authHeaders());

        $status = strtoupper(trim((string) $this->pick($data, [
            (string) $this->config('status_field', 'status'),
            'status', 'data.status', 'result',
        ], '')));

        $verified = in_array($status, ['SUCCESS', 'SUCCEED', 'SUCCEEDED', 'PAID', 'OK', 'VERIFIED'], true)
            || filter_var($this->pick($data, ['success', 'verified', 'data.success']), FILTER_VALIDATE_BOOLEAN);

        $reference = $this->pick($data, [
            (string) $this->config('reference_field', 'transactionId'),
            'transactionId', 'trackingCode', 'rrn',
            'data.transactionId', 'data.trackingCode',
        ]);

        if (! $verified) {
            $message = $this->pick($data, ['message', 'error', 'data.message', 'data.error']);

            return VerificationResult::failure(
                (string) ($message ?: 'پرداخت اسنپ‌پی تأیید نشد.'),
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        if (! $this->amountMatches($transaction, $this->pick($data, ['amount', 'data.amount']))) {
            return VerificationResult::failure(
                'مبلغ تأییدشده با مبلغ تراکنش یکسان نیست.',
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        return VerificationResult::success(
            referenceId: $reference !== null ? (string) $reference : (string) $transaction->reference,
            trackingCode: (string) ($this->pick($data, ['trackingCode', 'data.trackingCode']) ?? $reference),
            amount: (int) $transaction->amount,
            message: 'پرداخت اعتباری اسنپ‌پی با موفقیت تأیید شد.',
            raw: $data
        );
    }

    /**
     * ساخت آدرس پرداخت وقتی پاسخ درگاه آدرس کامل برنمی‌گرداند.
     */
    protected function buildPaymentUrl(string $token): string
    {
        $base = (string) $this->config('payment_url', '');

        if ($base === '') {
            throw ConfigurationException::missing($this->name(), 'payment_url');
        }

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query(['paymentToken' => $token]);
    }
}
