<?php

namespace Taha20\IranPayment\Pricing;

use Taha20\IranPayment\Support\Amount;
use Taha20\IranPayment\Support\Persian;

/**
 * «تغییر مبلغ» بر اساس درگاه انتخاب‌شده.
 *
 * ایدهٔ اصلی: قیمت نقدی سبد ثابت است، اما هر درگاه می‌تواند مبلغ نهایی را
 * با یک درصد یا یک مبلغ ثابت جابه‌جا کند (کارمزد خرید اعتباری، تخفیف درگاه
 * نقدی، ...). همین کلاس این محاسبه را انجام می‌دهد.
 *
 * فرمت‌های قابل قبول در config:
 *
 *   'pricing' => '12%'                                  // ۱۲٪ کارمزد
 *   'pricing' => '۱۲٪'                                  // همان، با ارقام فارسی
 *   'pricing' => '+150000'                              // ۱۵۰٬۰۰۰ واحد پروژه کارمزد
 *   'pricing' => '-5%'                                  // ۵٪ تخفیف
 *   'pricing' => 12                                     // عدد خالص = درصد
 *   'pricing' => ['mode' => 'percent', 'value' => 12, 'round_to' => 1000]
 *   'pricing' => ['mode' => 'fixed', 'value' => 150000, 'unit' => 'toman']
 *
 * همهٔ مبالغ درون این کلاس به «ریال» محاسبه می‌شوند؛ واحد ورودی فقط برای
 * تفسیر مبلغ ثابت استفاده می‌شود (مثل بقیهٔ پکیج).
 */
final class Adjustment
{
    public const MODE_NONE = 'none';

    public const MODE_PERCENT = 'percent';

    public const MODE_FIXED = 'fixed';

    public const ROUND_NEAREST = 'nearest';

    public const ROUND_UP = 'up';

    public const ROUND_DOWN = 'down';

    /**
     * @param  float  $value  درصد (مثلاً 12) یا مبلغ ثابت (به واحد $unit)
     * @param  int  $roundTo  گام گرد کردن مبلغ نهایی به ریال (۰ = بدون گرد کردن)
     */
    public function __construct(
        public readonly string $mode = self::MODE_NONE,
        public readonly float $value = 0.0,
        public readonly string $unit = Amount::RIAL,
        public readonly int $roundTo = 0,
        public readonly string $rounding = self::ROUND_NEAREST,
    ) {}

    public static function none(?string $unit = null): self
    {
        return new self(self::MODE_NONE, 0.0, Amount::normalizeUnit($unit));
    }

    /**
     * @param  array{unit?: string, round_to?: int, rounding?: string}  $options
     */
    public static function percent(float $value, array $options = []): self
    {
        return new self(
            self::MODE_PERCENT,
            $value,
            Amount::normalizeUnit($options['unit'] ?? null),
            max(0, (int) ($options['round_to'] ?? 0)),
            self::normalizeRounding($options['rounding'] ?? null),
        );
    }

    /**
     * @param  array{round_to?: int, rounding?: string}  $options
     */
    public static function fixed(int|float $value, ?string $unit = null, array $options = []): self
    {
        return new self(
            self::MODE_FIXED,
            (float) $value,
            Amount::normalizeUnit($unit),
            max(0, (int) ($options['round_to'] ?? 0)),
            self::normalizeRounding($options['rounding'] ?? null),
        );
    }

    /**
     * ساخت Adjustment از هر شکلی که در config یا فرم تنظیمات نوشته شده باشد.
     */
    public static function fromConfig(mixed $config, ?string $defaultUnit = null): self
    {
        $unit = Amount::normalizeUnit($defaultUnit);

        if ($config === null || $config === false || $config === '' || $config === []) {
            return new self(self::MODE_NONE, 0.0, $unit);
        }

        if (is_int($config) || is_float($config)) {
            return new self(self::MODE_PERCENT, (float) $config, $unit);
        }

        if (is_string($config)) {
            return self::fromString($config, $unit);
        }

        if (! is_array($config)) {
            return new self(self::MODE_NONE, 0.0, $unit);
        }

        $roundTo = max(0, (int) ($config['round_to'] ?? $config['roundTo'] ?? 0));
        $rounding = self::normalizeRounding($config['rounding'] ?? $config['round'] ?? null);
        $unit = Amount::normalizeUnit($config['unit'] ?? $unit);

        $mode = strtolower(trim((string) ($config['mode'] ?? '')));

        // اگر mode ننوشته باشند، از روی کلیدها حدس می‌زنیم
        if ($mode === '') {
            if (array_key_exists('percent', $config)) {
                return new self(self::MODE_PERCENT, self::number($config['percent']), $unit, $roundTo, $rounding);
            }

            if (array_key_exists('fixed', $config)) {
                return new self(self::MODE_FIXED, self::number($config['fixed']), $unit, $roundTo, $rounding);
            }

            if (! array_key_exists('value', $config) && ! array_key_exists('amount', $config)) {
                return new self(self::MODE_NONE, 0.0, $unit, $roundTo, $rounding);
            }

            $inner = self::fromConfig($config['value'] ?? $config['amount'], $unit);

            return new self(
                $inner->mode,
                $inner->value,
                $inner->unit,
                $roundTo ?: $inner->roundTo,
                $rounding,
            );
        }

        $mode = match ($mode) {
            'percent', 'percentage', '%', 'درصد', 'درصدی' => self::MODE_PERCENT,
            'fixed', 'amount', 'rial', 'toman', 'مبلغ', 'ثابت' => self::MODE_FIXED,
            default => self::MODE_NONE,
        };

        if ($mode === self::MODE_NONE) {
            return new self(self::MODE_NONE, 0.0, $unit, $roundTo, $rounding);
        }

        $raw = $config['value'] ?? $config['amount'] ?? 0;

        // اگر مقدار رشته باشد و علامت درصد داشته باشد، حالت هم درصد است
        if (is_string($raw) && (str_contains($raw, '%') || str_contains($raw, '٪'))) {
            $mode = self::MODE_PERCENT;
        }

        return new self($mode, self::number($raw), $unit, $roundTo, $rounding);
    }

    /**
     * خواندن از رشته: «12%»، «۱۲٪»، «+150000»، «150,000» و ...
     *
     * قاعدهٔ عدد بدون علامت: تا ۱۰۰ را درصد و بیشتر از آن را مبلغ ثابت
     * در نظر می‌گیریم؛ چون کارمزد ۱۵۰٪ بی‌معنی و مبلغ ثابت ۱۲ ریالی هم
     * عملاً بی‌معنی است. برای رفع هر ابهامی همیشه شکل صریح را بنویسید.
     */
    public static function fromString(string $config, ?string $defaultUnit = null): self
    {
        $unit = Amount::normalizeUnit($defaultUnit);
        $text = trim(Persian::latin($config));

        if ($text === '') {
            return new self(self::MODE_NONE, 0.0, $unit);
        }

        $isPercent = str_contains($text, '%')
            || str_contains($text, '٪')
            || stripos($text, 'percent') !== false;

        $number = self::number($text);

        if (! $isPercent) {
            $isPercent = abs($number) <= 100;
        }

        return new self($isPercent ? self::MODE_PERCENT : self::MODE_FIXED, $number, $unit);
    }

    /**
     * استخراج عدد از هر ورودی (با پشتیبانی ارقام فارسی، جداکنندهٔ هزارگان و علامت).
     */
    public static function number(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return 0.0;
        }

        $text = Persian::latin($value);
        $negative = str_contains($text, '-') || str_contains($text, '−');
        $digits = preg_replace('/[^0-9.]/', '', $text) ?? '';

        if ($digits === '' || ! is_numeric($digits)) {
            return 0.0;
        }

        $number = (float) $digits;

        return $negative ? -$number : $number;
    }

    public function isActive(): bool
    {
        return $this->mode !== self::MODE_NONE && abs($this->value) > 0.00001;
    }

    public function isDiscount(): bool
    {
        return $this->isActive() && $this->value < 0;
    }

    /**
     * مقدار تغییر (می‌تواند منفی باشد) به ریال.
     */
    public function amountFor(int $baseRial): int
    {
        if (! $this->isActive()) {
            return 0;
        }

        if ($this->mode === self::MODE_PERCENT) {
            return (int) round($baseRial * $this->value / 100);
        }

        return Amount::toRial($this->value, $this->unit);
    }

    /**
     * مبلغ نهایی قابل پرداخت با این درگاه (به ریال).
     */
    public function apply(int $baseRial): int
    {
        $payable = $baseRial + $this->amountFor($baseRial);

        if ($this->roundTo > 0) {
            $payable = $this->round($payable);
        }

        return max(0, $payable);
    }

    /**
     * برچسب خوانا برای رابط کاربری: «۱۲٪ کارمزد» یا «۱۵۰٬۰۰۰ تومان تخفیف».
     */
    public function label(): string
    {
        if (! $this->isActive()) {
            return '';
        }

        $value = abs($this->value);

        $formatted = $this->mode === self::MODE_PERCENT
            ? Persian::digits(self::trimNumber($value)).'٪'
            : Amount::format(Amount::toRial($value, $this->unit), true, false).' تومان';

        return $formatted.' '.($this->isDiscount() ? 'تخفیف' : 'کارمزد');
    }

    /**
     * @return array{mode: string, value: float, unit: string, round_to: int, rounding: string}
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'value' => $this->value,
            'unit' => $this->unit,
            'round_to' => $this->roundTo,
            'rounding' => $this->rounding,
        ];
    }

    protected function round(int $amount): int
    {
        $step = max(1, $this->roundTo);
        $quotient = $amount / $step;

        $rounded = match ($this->rounding) {
            self::ROUND_UP => ceil($quotient),
            self::ROUND_DOWN => floor($quotient),
            default => round($quotient),
        };

        return (int) $rounded * $step;
    }

    protected static function normalizeRounding(mixed $rounding): string
    {
        $value = strtolower(trim((string) $rounding));

        return match ($value) {
            self::ROUND_UP, 'ceil' => self::ROUND_UP,
            self::ROUND_DOWN, 'floor' => self::ROUND_DOWN,
            default => self::ROUND_NEAREST,
        };
    }

    protected static function trimNumber(float $value): string
    {
        $text = number_format($value, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.') ?: '0';
    }
}
