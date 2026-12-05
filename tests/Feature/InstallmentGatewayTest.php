<?php

namespace Taha20\IranPayment\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Taha20\IranPayment\Contracts\TransactionStore;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Gateways\InstallmentGateway;
use Taha20\IranPayment\Support\Payment;
use Taha20\IranPayment\Support\PaymentToken;
use Taha20\IranPayment\Tests\TestCase;

class InstallmentGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('iran-payment.ui.only', ['credit_http']);

        config()->set('iran-payment.gateways.credit_http', [
            'driver' => InstallmentGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اعتباری HTTP',
            'color' => '#0EA5A4',
            'pricing' => '10%',
            'amount_unit' => 'rial',
            'api_key' => 'secret-key',
            'create_url' => 'https://credit.test/create',
            'verify_url' => 'https://credit.test/verify',
            'payment_url' => 'https://credit.test/pay',
        ]);
    }

    public function test_it_creates_and_verifies_a_credit_payment(): void
    {
        Http::fake([
            'credit.test/create' => Http::response([
                'token' => 'TK-1',
                'redirect_url' => 'https://credit.test/pay/TK-1',
            ]),
            'credit.test/verify' => Http::response([
                'success' => true,
                'reference_id' => 'REF-9',
                'amount' => 11_000_000,
            ]),
        ]);

        $token = PaymentToken::make(['amount' => 10_000_000, 'order_id' => 'ORD-HTTP']);

        $response = $this->post(route('iran-payment.pay'), [
            'token' => $token,
            'gateway' => 'credit_http',
        ]);

        $response->assertRedirect('https://credit.test/pay/TK-1');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://credit.test/create'
                && $request['amount'] === 11_000_000
                && $request['order_id'] === 'ORD-HTTP'
                && $request->hasHeader('Authorization', 'Bearer secret-key');
        });

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-HTTP');

        $this->assertSame(11_000_000, (int) $transaction->amount);
        $this->assertSame(10_000_000, $transaction->baseAmount());

        $callback = $this->get(route('iran-payment.callback', [
            'gateway' => 'credit_http',
            'uuid' => $transaction->uuid,
        ]).'?token=TK-1');

        $callback->assertRedirect();

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-HTTP');

        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame('REF-9', $transaction->reference);
    }

    public function test_it_rejects_a_response_without_a_token(): void
    {
        Http::fake([
            'credit.test/create' => Http::response(['message' => 'bad request'], 422),
        ]);

        $this->expectException(GatewayRequestException::class);

        IranPayment::pay(Payment::make(10_000_000, 'ORD-HTTP-2', 'IRR'), 'credit_http');
    }

    public function test_it_rejects_a_verified_amount_that_does_not_match(): void
    {
        Http::fake([
            'credit.test/create' => Http::response([
                'token' => 'TK-2',
                'redirect_url' => 'https://credit.test/pay/TK-2',
            ]),
            'credit.test/verify' => Http::response([
                'success' => true,
                'reference_id' => 'REF-10',
                'amount' => 5_000_000,
            ]),
        ]);

        $token = PaymentToken::make(['amount' => 10_000_000, 'order_id' => 'ORD-HTTP-3']);

        $this->post(route('iran-payment.pay'), ['token' => $token, 'gateway' => 'credit_http']);

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-HTTP-3');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'credit_http',
            'uuid' => $transaction->uuid,
        ]).'?token=TK-2');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-HTTP-3');

        $this->assertFalse($transaction->isSuccessful());
        $this->assertStringContainsString('مبلغ', (string) $transaction->message);
    }
}
