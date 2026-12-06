<?php

namespace Taha20\IranPayment\Gateways;

use Taha20\IranPayment\Exceptions\ConfigurationException;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Support\RefundResult;
use Taha20\IranPayment\Support\VerificationResult;

/**
 * درگاه پرداخت اعتباری دیجی‌پی (DigiPay / BNPL).
 *
 * جریان کار:
 *   ۱) POST {token_url} با client_id/client_secret  ← توکن Bearer
 *   ۲) POST {create_url}  ← مبلغ، شناسهٔ کسب‌وکار (providerId)، موبایل و آدرس بازگشت
 *      پاسخ: ticket + redirectUrl
 *   ۳) هدایت مشتری به redirectUrl (ورود به دیجی‌پی و انتخاب طرح اقساط)
 *   ۴) POST {verify_url}  ← ticket + providerId + amount + type
 *      پاسخ: result.status = 0 یعنی موفق
 *   ۵) (اختیاری) POST {refund_url} برای بازگشت وجه
 *
 * تنظیمات کلیدی:
 *   provider_id  ← شناسهٔ کسب‌وکار شما در دیجی‌پی (اجباری)
 *   verify_type  ← نوع خرید؛ پیش‌فرض ۵ (اعتباری/BNPL)
 *   amount_unit  ← پیش‌فرض rial
 *
 * آدرس‌های پیش‌فرض بر اساس ساختار عمومی API تنظیم شده‌اند؛ اگر پنل شما
 * دامنه یا نسخهٔ دیگری می‌دهد، در پنل تنظیمات همین پکیج عوضشان کنید.
 */
class DigiPayGateway extends OAuthCreditGateway
{
    public function purchase(Transaction $transaction): PaymentResponse
    {
        $payload = array_filter([
            'amount' => $this->amountFor($transaction),
            'providerId' => $this->require('provider_id'),
            'callbackUrl' => $this->callbackUrl($transaction),
            'cellNumber' => $transaction->mobile,
            'description' => $transaction->description,
        ], static fn ($value) => $value !== null && $value !== '');

        $data = $this->postJson($this->require('create_url'), $payload, $this->authHeaders());

        $ticket = $this->pick($data, [
            (string) $this->config('token_field', 'ticket'),
            'ticket', 'data.ticket',
        ]);

        $url = $this->pick($data, [
            (string) $this->config('redirect_field', 'redirectUrl'),
            'redirectUrl', 'paymentUrl', 'data.redirectUrl', 'data.paymentUrl',
        ]);

        if ($ticket === null || $ticket === '') {
            throw GatewayRequestException::invalidResponse($this->name());
        }

        if ($url === null || $url === '') {
            $url = $this->buildPaymentUrl((string) $ticket);
        }

        return PaymentResponse::redirect((string) $url, (string) $ticket, $data);
    }

    public function verify(Transaction $transaction, array $callback): VerificationResult
    {
        $ticket = (string) $this->value($callback, ['ticket', 'ticketId', 'trackingCode'], $transaction->reference);

        $data = $this->postJson($this->require('verify_url'), array_filter([
            'type' => (int) $this->config('verify_type', 5),
            'ticket' => $ticket,
            'providerId' => $this->require('provider_id'),
            'amount' => $this->amountFor($transaction),
        ], static fn ($value) => $value !== null && $value !== ''), $this->authHeaders());

        $verified = $this->isSuccessfulResponse($data);

        $reference = $this->pick($data, [
            (string) $this->config('reference_field', 'trackingCode'),
            'trackingCode', 'result.trackingCode', 'data.trackingCode', 'rrn',
        ]);

        if (! $verified) {
            $message = $this->pick($data, ['result.message', 'message', 'error', 'data.message']);

            return VerificationResult::failure(
                (string) ($message ?: 'پرداخت دیجی‌پی تأیید نشد.'),
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        if (! $this->amountMatches($transaction, $this->pick($data, ['amount', 'result.amount', 'data.amount']))) {
            return VerificationResult::failure(
                'مبلغ تأییدشده با مبلغ تراکنش یکسان نیست.',
                $data,
                $reference !== null ? (string) $reference : null
            );
        }

        return VerificationResult::success(
            referenceId: $reference !== null ? (string) $reference : (string) $transaction->reference,
            trackingCode: (string) ($this->pick($data, ['trackingCode', 'result.trackingCode']) ?? $reference),
            amount: (int) $transaction->amount,
            message: 'پرداخت اعتباری دیجی‌پی با موفقیت تأیید شد.',
            raw: $data
        );
    }

    public function supportsRefund(): bool
    {
        return (string) $this->config('refund_url', '') !== '';
    }

    public function refund(Transaction $transaction, ?int $amount = null): RefundResult
    {
        $url = (string) $this->config('refund_url', '');

        if ($url === '') {
            return RefundResult::failure('آدرس بازگشت وجه دیجی‌پی تنظیم نشده است.');
        }

        $purchase = (array) (($transaction->gateway_response ?? [])['purchase'] ?? []);
        $ticket = (string) (($purchase['reference'] ?? null) ?: $transaction->reference);

        $data = $this->postJson($url, array_filter([
            'providerId' => $this->require('provider_id'),
            // ticket همان شناسه‌ای است که در مرحلهٔ خرید از دیجی‌پی گرفتیم؛
            // reference بعد از تأیید به trackingCode تغییر می‌کند.
            'ticket' => $ticket,
            'amount' => $amount !== null ? $amount : (int) $transaction->amount,
        ], static fn ($value) => $value !== null && $value !== ''), $this->authHeaders());

        if (! $this->isSuccessfulResponse($data)) {
            return RefundResult::failure(
                (string) ($this->pick($data, ['result.message', 'message']) ?: 'بازگشت وجه دیجی‌پی انجام نشد.'),
                $data
            );
        }

        return RefundResult::success(
            (string) ($this->pick($data, ['trackingCode', 'result.trackingCode']) ?? $transaction->reference),
            'بازگشت وجه دیجی‌پی ثبت شد.',
            $data
        );
    }

    /**
     * دیجی‌پی موفقیت را با result.status = 0 (یا status=success) اعلام می‌کند.
     *
     * @param  array<string, mixed>  $data
     */
    protected function isSuccessfulResponse(array $data): bool
    {
        $status = $this->pick($data, ['result.status', 'data.result.status', 'status']);

        if (is_numeric($status)) {
            return (int) $status === 0;
        }

        if (is_string($status) && in_array(strtolower($status), ['success', 'ok', 'paid', 'done'], true)) {
            return true;
        }

        return filter_var($this->pick($data, ['result.success', 'success']), FILTER_VALIDATE_BOOLEAN);
    }

    protected function buildPaymentUrl(string $ticket): string
    {
        $base = (string) $this->config('payment_url', '');

        if ($base === '') {
            throw ConfigurationException::missing($this->name(), 'payment_url');
        }

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query(['ticket' => $ticket]);
    }
}
