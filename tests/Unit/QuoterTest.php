<?php

namespace Taha20\IranPayment\Tests\Unit;

use Taha20\IranPayment\Gateways\FakeGateway;
use Taha20\IranPayment\Pricing\Quoter;
use Taha20\IranPayment\Tests\TestCase;

class QuoterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('iran-payment.gateways.credit_10', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری ۱۰٪',
            'pricing' => '10%',
        ]);

        config()->set('iran-payment.gateways.credit_20', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری ۲۰٪',
            'pricing' => '20%',
        ]);

        config()->set('iran-payment.gateways.credit_plans', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اقساطی',
            'pricing' => '12%',
            'plans' => '4:8%, 12:22%',
            'default_plan' => 4,
        ]);

        config()->set('iran-payment.gateways.credit_limited', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'محدود',
            'pricing' => '10%',
            'limits' => ['min' => 500_000, 'max' => 200_000_000, 'unit' => 'toman'],
        ]);

        config()->set('iran-payment.gateways.cash_plain', [
            'driver' => FakeGateway::class,
            'enabled' => true,
            'title' => 'نقدی',
        ]);
    }

    public function test_each_gateway_has_its_own_price(): void
    {
        $quoter = $this->app->make(Quoter::class);

        $this->assertSame(11_000_000, $quoter->quote('credit_10', 10_000_000)->payableAmount);
        $this->assertSame(12_000_000, $quoter->quote('credit_20', 10_000_000)->payableAmount);
        $this->assertSame(10_000_000, $quoter->quote('cash_plain', 10_000_000)->payableAmount);
    }

    public function test_quote_exposes_fee_and_type(): void
    {
        $quote = $this->app->make(Quoter::class)->quote('credit_20', 10_000_000);

        $this->assertTrue($quote->isCredit());
        $this->assertSame(2_000_000, $quote->fee());
        $this->assertSame('۲۰٪ کارمزد', $quote->label());
        $this->assertSame('+ ۲۰۰,۰۰۰ تومان', str_replace('٬', ',', $quote->feeText()));
    }

    public function test_plans_are_parsed_from_string(): void
    {
        $quoter = $this->app->make(Quoter::class);

        $this->assertSame([4 => '8%', 12 => '22%'], Quoter::parsePlans('4:8%, 12:22%'));

        $this->assertSame(10_800_000, $quoter->quote('credit_plans', 10_000_000, 4)->payableAmount);
        $this->assertSame(12_200_000, $quoter->quote('credit_plans', 10_000_000, 12)->payableAmount);
    }

    public function test_default_plan_is_used_when_no_months_requested(): void
    {
        $quote = $this->app->make(Quoter::class)->quote('credit_plans', 10_000_000);

        $this->assertSame(4, $quote->months);
        $this->assertSame(10_800_000, $quote->payableAmount);
    }

    public function test_invalid_months_fall_back_to_default_plan(): void
    {
        $quote = $this->app->make(Quoter::class)->quote('credit_plans', 10_000_000, 99);

        $this->assertSame(4, $quote->months);
        $this->assertSame(10_800_000, $quote->payableAmount);
    }

    public function test_limits_mark_gateway_unavailable(): void
    {
        $quoter = $this->app->make(Quoter::class);

        $tooSmall = $quoter->quote('credit_limited', 1_000_000);   // ۱۰۰٬۰۰۰ تومان
        $allowed = $quoter->quote('credit_limited', 10_000_000);   // ۱٬۰۰۰٬۰۰۰ تومان

        $this->assertFalse($tooSmall->available);
        $this->assertStringContainsString('حداقل مبلغ', (string) $tooSmall->unavailableReason);
        $this->assertTrue($allowed->available);
    }

    public function test_quote_meta_records_base_amount_and_adjustment(): void
    {
        $meta = $this->app->make(Quoter::class)->quote('credit_plans', 10_000_000, 12)->toMeta();

        $this->assertSame(10_000_000, $meta['base_amount']);
        $this->assertSame(12_200_000, $meta['payable_amount']);
        $this->assertSame(12, $meta['installments']);
        $this->assertSame('credit', $meta['gateway_type']);
        $this->assertSame('percent', $meta['price_adjustment']['mode']);
    }

    public function test_months_are_ignored_for_gateways_without_plans(): void
    {
        $quote = $this->app->make(Quoter::class)->quote('credit_20', 10_000_000, 12);

        $this->assertNull($quote->months);
        $this->assertSame(12_000_000, $quote->payableAmount);
    }
}
