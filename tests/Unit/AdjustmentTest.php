<?php

namespace Taha20\IranPayment\Tests\Unit;

use Taha20\IranPayment\Pricing\Adjustment;
use Taha20\IranPayment\Tests\TestCase;

class AdjustmentTest extends TestCase
{
    public function test_percent_adjustment_increases_the_payable_amount(): void
    {
        $adjustment = Adjustment::fromConfig('10%');

        $this->assertSame(1_000_000, $adjustment->amountFor(10_000_000));
        $this->assertSame(11_000_000, $adjustment->apply(10_000_000));
    }

    public function test_negative_percent_works_as_discount(): void
    {
        $adjustment = Adjustment::fromConfig('-5%');

        $this->assertTrue($adjustment->isDiscount());
        $this->assertSame(9_500_000, $adjustment->apply(10_000_000));
        $this->assertSame('۵٪ تخفیف', $adjustment->label());
    }

    public function test_fixed_amount_is_interpreted_in_project_currency(): void
    {
        config()->set('iran-payment.currency', 'IRT');

        $adjustment = Adjustment::fromConfig('+150000');

        $this->assertSame(Adjustment::MODE_FIXED, $adjustment->mode);
        $this->assertSame(1_500_000, $adjustment->amountFor(10_000_000));
        $this->assertSame(11_500_000, $adjustment->apply(10_000_000));
    }

    public function test_persian_digits_and_percent_sign_are_supported(): void
    {
        $adjustment = Adjustment::fromConfig('۱۲٪');

        $this->assertSame(Adjustment::MODE_PERCENT, $adjustment->mode);
        $this->assertSame(12.0, $adjustment->value);
        $this->assertSame('۱۲٪ کارمزد', $adjustment->label());
    }

    public function test_array_config_supports_rounding_step(): void
    {
        $adjustment = Adjustment::fromConfig([
            'mode' => 'percent',
            'value' => 7,
            'round_to' => 1000,
        ]);

        // ۷٪ از ۱٬۰۰۰٬۰۰۳ = ۷۰٬۰۰۰٫۲۱ => گرد شده به نزدیک‌ترین هزار
        $this->assertSame(1_070_000, $adjustment->apply(1_000_003));
    }

    public function test_rounding_can_be_up_or_down(): void
    {
        $up = Adjustment::fromConfig(['mode' => 'fixed', 'value' => 1201, 'unit' => 'IRR', 'round_to' => 1000, 'rounding' => 'up']);
        $down = Adjustment::fromConfig(['mode' => 'fixed', 'value' => 1201, 'unit' => 'IRR', 'round_to' => 1000, 'rounding' => 'down']);

        $this->assertSame(2_000, $up->apply(0));
        $this->assertSame(1_000, $down->apply(0));
    }

    public function test_bare_numbers_are_treated_as_percent_when_small(): void
    {
        $this->assertSame(Adjustment::MODE_PERCENT, Adjustment::fromConfig('12')->mode);
        $this->assertSame(Adjustment::MODE_PERCENT, Adjustment::fromConfig(12)->mode);
        $this->assertSame(Adjustment::MODE_FIXED, Adjustment::fromConfig('150000')->mode);
    }

    public function test_thousand_separators_are_ignored(): void
    {
        $adjustment = Adjustment::fromConfig(['mode' => 'fixed', 'value' => '1,500,000', 'unit' => 'IRR']);

        $this->assertSame(1_500_000.0, $adjustment->value);
    }

    public function test_empty_or_zero_config_means_no_adjustment(): void
    {
        $this->assertFalse(Adjustment::fromConfig(null)->isActive());
        $this->assertFalse(Adjustment::fromConfig('0%')->isActive());
        $this->assertFalse(Adjustment::fromConfig('')->isActive());
        $this->assertSame(10_000_000, Adjustment::fromConfig(null)->apply(10_000_000));
        $this->assertSame('', Adjustment::fromConfig(null)->label());
    }
}
