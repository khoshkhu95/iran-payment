<?php

namespace Taha20\IranPayment\Gateways;

use Taha20\IranPayment\Contracts\CreditGateway;
use Taha20\IranPayment\Models\Transaction;
use Taha20\IranPayment\Pricing\Quoter;

/**
 * پایهٔ مشترک درگاه‌های اعتباری.
 *
 * چیزی که اینجا حل شده است:
 *   - خواندن پلن‌های اقساط از config (چه آرایه، چه رشتهٔ «4:8%, 12:22%»)
 *   - انتخاب پلن مؤثر برای هر تراکنش (از meta ذخیره‌شده در تراکنش)
 *   - غنی‌کردن متادیتای نمایشی برای کامپوننت (نوع درگاه + ماه‌های اقساط)
 *
 * هر درگاه اعتباری جدید فقط باید purchase() و verify() را بنویسد.
 */
abstract class AbstractCreditGateway extends AbstractGateway implements CreditGateway
{
    public function type(): string
    {
        return 'credit';
    }

    /**
     * @return array<int, int>
     */
    public function installmentMonths(): array
    {
        return array_keys(Quoter::plansFor($this->config));
    }

    public function supportsInstallments(): bool
    {
        return $this->installmentMonths() !== [];
    }

    /**
     * بیشترین تعداد اقساط (۰ = بدون پلن).
     */
    public function maxInstallments(): int
    {
        $months = $this->installmentMonths();

        return $months === [] ? 0 : (int) max($months);
    }

    /**
     * تعداد اقساط انتخاب‌شده برای این تراکنش.
     */
    protected function selectedMonths(Transaction $transaction): ?int
    {
        $months = ($transaction->meta ?? [])['installments'] ?? null;

        if (! is_numeric($months) || (int) $months < 1) {
            return null;
        }

        return (int) $months;
    }

    public function metadata(): array
    {
        return array_merge(parent::metadata(), [
            'type' => $this->type(),
            'installments' => $this->installmentMonths(),
        ]);
    }
}
