<?php

namespace Taha20\IranPayment\Tests\Feature;

use Taha20\IranPayment\Contracts\TransactionStore;
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Gateways\FakeGateway;
use Taha20\IranPayment\Support\Payment;
use Taha20\IranPayment\Support\PaymentToken;
use Taha20\IranPayment\Tests\TestCase;

class CreditPricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('iran-payment.ui.only', ['credit_10', 'credit_20', 'credit_plans', 'credit_limited']);

        config()->set('iran-payment.gateways.credit_10', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری ۱۰٪',
            'description' => 'اقساط ۴ ماهه',
            'color' => '#0EA5A4',
            'pricing' => '10%',
        ]);

        config()->set('iran-payment.gateways.credit_20', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری ۲۰٪',
            'color' => '#F59E0B',
            'pricing' => '20%',
        ]);

        config()->set('iran-payment.gateways.credit_plans', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اقساطی',
            'color' => '#6366F1',
            'pricing' => '12%',
            'plans' => '4:8%, 12:22%',
            'default_plan' => 4,
        ]);

        config()->set('iran-payment.gateways.credit_limited', [
            'driver' => FakeGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری محدود',
            'color' => '#EF4444',
            'pricing' => '10%',
            'limits' => ['min' => 500_000, 'max' => 200_000_000, 'unit' => 'toman'],
        ]);
    }

    public function test_component_shows_a_different_amount_for_each_gateway(): void
    {
        $view = $this->blade('<x-iran-payment :amount="10000000" order-id="ORD-C1" />');

        // ۱۰٬۰۰۰٬۰۰۰ ریال = ۱٬۰۰۰٬۰۰۰ تومان
        $view->assertSee('۱,۱۰۰,۰۰۰', false);
        $view->assertSee('۱,۲۰۰,۰۰۰', false);
        $view->assertSee('data-ipx-payable="11000000"', false);
        $view->assertSee('data-ipx-payable="12000000"', false);
        $view->assertSee('اعتباری', false);

        // کارمزد نباید به کاربر نمایش داده شود؛ فقط مبلغ نهایی
        $view->assertDontSee('کارمزد', false);
        $view->assertDontSee('مبلغ نقدی سبد', false);
        $view->assertDontSee('data-ipx-fee', false);
        $view->assertDontSee('data-ipx-cash', false);
    }

    public function test_component_disables_gateway_below_its_minimum(): void
    {
        // ۱٬۰۰۰٬۰۰۰ ریال = ۱۰۰٬۰۰۰ تومان؛ کمتر از حداقل ۵۰۰٬۰۰۰ تومان
        $view = $this->blade('<x-iran-payment :amount="1000000" order-id="ORD-C2" />');

        $view->assertSee('حداقل مبلغ', false);
        $view->assertSee('is-disabled', false);
        $view->assertSee('disabled', false);
    }

    public function test_payment_charges_the_gateway_price(): void
    {
        $token = PaymentToken::make(['amount' => 10_000_000, 'order_id' => 'ORD-C3']);

        $response = $this->post(route('iran-payment.pay'), [
            'token' => $token,
            'gateway' => 'credit_20',
        ]);

        $response->assertRedirect();
        $this->get($response->headers->get('Location'))->assertRedirect();

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-C3');

        $this->assertNotNull($transaction);
        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame(12_000_000, (int) $transaction->amount);
        $this->assertSame(10_000_000, $transaction->baseAmount());
        $this->assertSame(2_000_000, $transaction->adjustmentAmount());
        $this->assertTrue($transaction->isCredit());
    }

    public function test_selected_installments_change_the_price(): void
    {
        $token = PaymentToken::make(['amount' => 10_000_000, 'order_id' => 'ORD-C4']);

        $response = $this->post(route('iran-payment.pay'), [
            'token' => $token,
            'gateway' => 'credit_plans',
            'months' => 12,
        ]);

        $response->assertRedirect();
        $this->get($response->headers->get('Location'))->assertRedirect();

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-C4');

        $this->assertSame(12_200_000, (int) $transaction->amount);
        $this->assertSame(12, $transaction->installments());
    }

    public function test_gateway_below_minimum_is_rejected_on_pay(): void
    {
        $token = PaymentToken::make(['amount' => 1_000_000, 'order_id' => 'ORD-C5']);

        $response = $this->post(route('iran-payment.pay'), [
            'token' => $token,
            'gateway' => 'credit_limited',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('iran_payment_error');

        $this->assertNull($this->app->make(TransactionStore::class)->findByOrderId('ORD-C5'));
    }

    public function test_pricing_can_be_disabled_globally(): void
    {
        config()->set('iran-payment.pricing.enabled', false);

        $token = PaymentToken::make(['amount' => 10_000_000, 'order_id' => 'ORD-C6']);

        $this->post(route('iran-payment.pay'), ['token' => $token, 'gateway' => 'credit_20']);

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-C6');

        $this->assertSame(10_000_000, (int) $transaction->amount);
    }

    public function test_settings_form_changes_the_gateway_fee(): void
    {
        $this->post(route('iran-payment.settings.update'), [
            'gateways' => [
                'installments' => [
                    'enabled' => '1',
                    'create_url' => 'https://credit.example.com/create',
                    'verify_url' => 'https://credit.example.com/verify',
                    'pricing' => '15%',
                    'plans' => '4:15%',
                    'pricing_unit' => 'IRT',
                    'amount_unit' => 'toman',
                ],
            ],
        ])->assertRedirect();

        $quote = IranPayment::quote('installments', 10_000_000);

        $this->assertSame(11_500_000, $quote->payableAmount);
        $this->assertSame(4, $quote->months);
    }

    public function test_payment_can_opt_out_of_pricing(): void
    {
        IranPayment::pay(
            Payment::make(10_000_000, 'ORD-C7', 'IRR')->withoutPriceAdjustment(),
            'credit_20'
        );

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-C7');

        $this->assertSame(10_000_000, (int) $transaction->amount);
        $this->assertFalse($transaction->isCredit());
    }
}
