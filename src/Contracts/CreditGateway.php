<?php

namespace Taha20\IranPayment\Contracts;

/**
 * قرارداد درگاه‌های «اعتباری / اقساطی» (BNPL).
 *
 * درگاه‌های نقدی فقط مبلغ را می‌گیرند و تمام. درگاه‌های اعتباری یک قدم
 * بیشتر دارند: مشتری می‌تواند پرداخت را به چند قسط تقسیم کند و کارمزد
 * هر پلن متفاوت است. این اینترفیس همان اطلاعات را در اختیار رابط کاربری
 * و موتور قیمت‌گذاری می‌گذارد.
 *
 * برای ساخت درگاه اعتباری جدید، از `Gateways\AbstractCreditGateway`
 * ارث‌بری کنید تا همهٔ این موارد آماده باشند.
 */
interface CreditGateway extends Gateway
{
    /**
     * نوع درگاه؛ برای درگاه‌های اعتباری همیشه 'credit' است.
     */
    public function type(): string;

    /**
     * ماه‌های اقساط قابل انتخاب، مرتب‌شده و صعودی. آرایهٔ خالی یعنی این
     * درگاه انتخاب اقساط ندارد و کارمزدش ثابت است.
     *
     * @return array<int, int>
     */
    public function installmentMonths(): array;

    /**
     * آیا مشتری می‌تواند تعداد اقساط را انتخاب کند؟
     */
    public function supportsInstallments(): bool;
}
