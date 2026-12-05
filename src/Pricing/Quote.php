<?php

namespace Taha20\IranPayment\Pricing;

use Taha20\IranPayment\Support\Amount;

/**
 * نتیجهٔ قیمت‌گذاری یک درگاه برای یک سبد مشخص.
 *
 * سه عدد مهم دارد:
 *   baseAmount     => مبلغ نقدی سبد (همان چیزی که فروشگاه می‌فروشد)
 *   payableAmount  => مبلغی که با این درگاه از مشتری گرفته می‌شود
 *   fee()          => تفاضل این دو (کارمزد یا تخفیف)
 *
 * این شیء «فقط خواندنی» است تا در هیچ‌جای مسیر پرداخت دست‌کاری نشود.
 */
final class Quote
{
    public function __construct(
        public readonly string $gateway,
        public readonly int $baseAmount,
        public readonly int $payableAmount,
        public readonly Adjustment $adjustment,
        public readonly ?int $months = null,
        public readonly string $type = 'cash',
        public readonly bool $available = true,
        public readonly ?string $unavailableReason = null,
    ) {}

    /**
     * کارمزد (مثبت) یا تخفیف (منفی) به ریال.
     */
    public function fee(): int
    {
        return $this->payableAmount - $this->baseAmount;
    }

    public function hasFee(): bool
    {
        return $this->fee() !== 0;
    }

    /**
     * آیا مبلغ نهایی با مبلغ نقدی تفاوت دارد؟
     */
    public function isAdjusted(): bool
    {
        return $this->hasFee();
    }

    public function isCredit(): bool
    {
        return $this->type === 'credit';
    }

    /**
     * برچسب کارمزد/تخفیف: «۱۲٪ کارمزد»
     */
    public function label(): string
    {
        return $this->adjustment->label();
    }

    /**
     * مبلغ قابل پرداخت با علامت: «+ ۱۰۰٬۰۰۰ تومان»
     */
    public function feeText(): string
    {
        $fee = $this->fee();

        if ($fee === 0) {
            return '';
        }

        return ($fee > 0 ? '+ ' : '− ').Amount::format(abs($fee));
    }

    public function payableText(): string
    {
        return Amount::format($this->payableAmount);
    }

    public function baseText(): string
    {
        return Amount::format($this->baseAmount);
    }

    /**
     * داده‌هایی که در ستون meta تراکنش ذخیره می‌شوند.
     *
     * @return array<string, mixed>
     */
    public function toMeta(): array
    {
        return [
            'base_amount' => $this->baseAmount,
            'payable_amount' => $this->payableAmount,
            'price_adjustment' => $this->adjustment->isActive() ? $this->adjustment->toArray() : null,
            'installments' => $this->months,
            'gateway_type' => $this->type,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'gateway' => $this->gateway,
            'type' => $this->type,
            'base_amount' => $this->baseAmount,
            'payable_amount' => $this->payableAmount,
            'fee' => $this->fee(),
            'label' => $this->label(),
            'months' => $this->months,
            'available' => $this->available,
            'unavailable_reason' => $this->unavailableReason,
        ];
    }
}
