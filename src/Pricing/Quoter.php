<?php

namespace Taha20\IranPayment\Pricing;

use Taha20\IranPayment\Exceptions\GatewayNotFoundException;
use Taha20\IranPayment\PaymentManager;
use Taha20\IranPayment\Support\Amount;

/**
 * موتور قیمت‌گذاری: «با این درگاه چقدر از مشتری گرفته می‌شود؟»
 *
 * ورودی: مبلغ نقدی سبد + نام درگاه (+ تعداد اقساط)
 * خروجی: شیء Quote با مبلغ قابل پرداخت، کارمزد و وضعیت دسترسی.
 *
 * همهٔ محاسبات از config خوانده می‌شوند، نه از درخواست کاربر؛ بنابراین
 * دست‌کاری فرم در مرورگر هیچ اثری روی مبلغ نهایی ندارد.
 */
class Quoter
{
    public function __construct(protected PaymentManager $manager) {}

    /**
     * قیمت یک درگاه مشخص.
     *
     * @param  int  $baseRial  مبلغ نقدی سبد به ریال
     * @param  int|null  $months  تعداد اقساط درخواستی (اگر درگاه پلن داشته باشد)
     */
    public function quote(string $gateway, int $baseRial, ?int $months = null): Quote
    {
        $config = $this->manager->configFor($gateway);

        if ($config === []) {
            throw GatewayNotFoundException::make($gateway);
        }

        $adjustment = $this->adjustmentFor($config, $months);

        [$available, $reason] = $this->checkLimits($baseRial, $config);

        return new Quote(
            gateway: $gateway,
            baseAmount: $baseRial,
            payableAmount: $adjustment->apply($baseRial),
            adjustment: $adjustment,
            months: $this->resolveMonths($config, $months),
            type: $this->typeOf($config),
            available: $available,
            unavailableReason: $reason,
        );
    }

    /**
     * قیمت همهٔ درگاه‌های فعال (همان لیستی که در کامپوننت نمایش داده می‌شود).
     *
     * @return array<string, Quote>
     */
    public function quotes(int $baseRial, ?int $months = null): array
    {
        $quotes = [];

        foreach (array_keys($this->manager->availableGateways()) as $name) {
            $quotes[$name] = $this->quote($name, $baseRial, $months);
        }

        return $quotes;
    }

    /**
     * فقط مبلغ قابل پرداخت (میان‌بر برای محاسبه در کنترلر/سرویس پروژه).
     */
    public function payable(string $gateway, int $baseRial, ?int $months = null): int
    {
        return $this->quote($gateway, $baseRial, $months)->payableAmount;
    }

    /**
     * کارمزد یک درگاه به ریال.
     */
    public function fee(string $gateway, int $baseRial, ?int $months = null): int
    {
        return $this->quote($gateway, $baseRial, $months)->fee();
    }

    /**
     * آیا این درگاه برای این مبلغ قابل استفاده است؟ (حداقل/حداکثر مبلغ)
     */
    public function allows(string $gateway, int $baseRial): bool
    {
        return $this->quote($gateway, $baseRial)->available;
    }

    /*
    |--------------------------------------------------------------------------
    | محاسبهٔ Adjustment
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $config
     */
    protected function adjustmentFor(array $config, ?int $months): Adjustment
    {
        $plans = self::plansFor($config);
        $resolved = $this->resolveMonths($config, $months);

        if ($resolved !== null && isset($plans[$resolved])) {
            return Adjustment::fromConfig($plans[$resolved], $this->unitOf($config));
        }

        return $this->baseAdjustment($config);
    }

    /**
     * کارمزد پایهٔ درگاه (وقتی اقساطی انتخاب نشده یا درگاه پلن ندارد).
     *
     * @param  array<string, mixed>  $config
     */
    protected function baseAdjustment(array $config): Adjustment
    {
        // فرم تنظیمات پنل، mode و value را جدا ذخیره می‌کند
        $mode = $config['pricing_mode'] ?? null;

        if (is_string($mode) && $mode !== '') {
            return Adjustment::fromConfig([
                'mode' => $mode,
                'value' => $config['pricing_value'] ?? 0,
                'unit' => $config['pricing_unit'] ?? null,
            ], $this->unitOf($config));
        }

        return Adjustment::fromConfig($config['pricing'] ?? null, $this->unitOf($config));
    }

    /**
     * تعداد اقساط مؤثر: اگر درخواست معتبر بود همان، وگرنه پلن پیش‌فرض.
     *
     * @param  array<string, mixed>  $config
     */
    protected function resolveMonths(array $config, ?int $months): ?int
    {
        $plans = self::plansFor($config);

        if ($plans === []) {
            return null;
        }

        if ($months !== null && isset($plans[$months])) {
            return $months;
        }

        $default = (int) ($config['default_plan'] ?? array_key_first($plans));

        if (isset($plans[$default])) {
            return $default;
        }

        return array_key_first($plans);
    }

    /*
    |--------------------------------------------------------------------------
    | خواندن پلن‌ها و محدودیت‌ها
    |--------------------------------------------------------------------------
    */

    /**
     * پلن‌های اقساط یک درگاه: [تعداد ماه => تعریف کارمزد].
     *
     * @param  array<string, mixed>  $config
     * @return array<int, mixed>
     */
    public static function plansFor(array $config): array
    {
        $plans = $config['plans'] ?? null;

        if (is_string($plans)) {
            $plans = self::parsePlans($plans);
        }

        if (! is_array($plans)) {
            return [];
        }

        $normalized = [];

        foreach ($plans as $months => $pricing) {
            if (! is_numeric($months)) {
                continue;
            }

            $months = (int) $months;

            if ($months < 1) {
                continue;
            }

            $normalized[$months] = $pricing;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * تبدیل رشتهٔ پلن‌ها به آرایه: «4:8%, 12:22%» => [4 => '8%', 12 => '22%'].
     *
     * @return array<int, string>
     */
    public static function parsePlans(string $plans): array
    {
        $result = [];

        foreach (preg_split('/[,،;\n]+/u', $plans) ?: [] as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '' || (! str_contains($chunk, ':') && ! str_contains($chunk, '='))) {
                continue;
            }

            [$months, $pricing] = preg_split('/[:=]/', $chunk, 2);

            $months = (int) Adjustment::number($months);

            if ($months < 1) {
                continue;
            }

            $result[$months] = trim((string) $pricing);
        }

        ksort($result);

        return $result;
    }

    /**
     * حداقل/حداکثر مبلغ مجاز درگاه (به ریال).
     *
     * @param  array<string, mixed>  $config
     * @return array{0: bool, 1: string|null}
     */
    protected function checkLimits(int $baseRial, array $config): array
    {
        $limits = $config['limits'] ?? null;

        if (! is_array($limits)) {
            return [true, null];
        }

        $unit = $limits['unit'] ?? null;
        $min = isset($limits['min']) ? Amount::toRial(Adjustment::number($limits['min']), $unit) : null;
        $max = isset($limits['max']) ? Amount::toRial(Adjustment::number($limits['max']), $unit) : null;

        if ($min !== null && $min > 0 && $baseRial < $min) {
            return [false, sprintf('حداقل مبلغ برای این درگاه %s است.', Amount::format($min))];
        }

        if ($max !== null && $max > 0 && $baseRial > $max) {
            return [false, sprintf('حداکثر مبلغ برای این درگاه %s است.', Amount::format($max))];
        }

        return [true, null];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function typeOf(array $config): string
    {
        return strtolower(trim((string) ($config['type'] ?? 'cash'))) === 'credit' ? 'credit' : 'cash';
    }

    /**
     * واحد مبلغ ثابت درگاه؛ اگر تعیین نشده باشد واحد پیش‌فرض پروژه.
     *
     * @param  array<string, mixed>  $config
     */
    protected function unitOf(array $config): string
    {
        return Amount::normalizeUnit($config['pricing_unit'] ?? null);
    }
}
