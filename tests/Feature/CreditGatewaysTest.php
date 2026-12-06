<?php

namespace Taha20\IranPayment\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Taha20\IranPayment\Contracts\TransactionStore;
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Support\Payment;
use Taha20\IranPayment\Tests\TestCase;

/**
 * درایورهای اعتباری آماده: اسنپ‌پی، دیجی‌پی، تارا.
 *
 * هر سه با Http::fake تست می‌شوند تا جریان کامل (توکن → ایجاد → تأیید)
 * بدون تماس واقعی با سرویس‌دهنده بررسی شود.
 */
class CreditGatewaysTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | اسنپ‌پی
    |--------------------------------------------------------------------------
    */

    public function test_snapppay_creates_a_payment_with_a_bearer_token(): void
    {
        $this->configureSnappPay();

        Http::fake([
            'snapp.test/token' => Http::response(['access_token' => 'AT-1', 'expires_in' => 3600]),
            'snapp.test/create' => Http::response([
                'paymentToken' => 'PT-1',
                'paymentPageUrl' => 'https://snapp.test/pay/PT-1',
            ]),
        ]);

        $response = IranPayment::pay(
            Payment::make(10_000_000, 'ORD-SNAPP', 'IRR'),
            'snapppay'
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame('https://snapp.test/pay/PT-1', $response->url);
        $this->assertSame('PT-1', $response->reference);

        // کارمزد ۵٪ باید سمت سرور اعمال شده باشد
        Http::assertSent(function ($request) {
            return $request->url() === 'https://snapp.test/create'
                && $request['amount'] === 10_500_000
                && $request['transactionId'] === 'ORD-SNAPP'
                && $request->hasHeader('Authorization', 'Bearer AT-1');
        });

        // توکن نباید برای هر پرداخت دوباره گرفته شود
        Http::assertSentCount(2);
    }

    public function test_snapppay_verifies_the_callback(): void
    {
        $this->configureSnappPay();

        Http::fake([
            'snapp.test/token' => Http::response(['access_token' => 'AT-1', 'expires_in' => 3600]),
            'snapp.test/create' => Http::response([
                'paymentToken' => 'PT-2',
                'paymentPageUrl' => 'https://snapp.test/pay/PT-2',
            ]),
            'snapp.test/verify*' => Http::response([
                'status' => 'SUCCESS',
                'transactionId' => 'TRX-77',
                'amount' => 10_500_000,
            ]),
        ]);

        IranPayment::pay(Payment::make(10_000_000, 'ORD-SNAPP-2', 'IRR'), 'snapppay');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-SNAPP-2');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'snapppay',
            'uuid' => $transaction->uuid,
        ]).'?paymentToken=PT-2');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-SNAPP-2');

        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame('TRX-77', $transaction->reference);
    }

    public function test_snapppay_fails_when_the_status_is_not_successful(): void
    {
        $this->configureSnappPay();

        Http::fake([
            'snapp.test/token' => Http::response(['access_token' => 'AT-1']),
            'snapp.test/create' => Http::response([
                'paymentToken' => 'PT-3',
                'paymentPageUrl' => 'https://snapp.test/pay/PT-3',
            ]),
            'snapp.test/verify*' => Http::response([
                'status' => 'FAILED',
                'message' => 'اعتبار کافی نیست',
            ]),
        ]);

        IranPayment::pay(Payment::make(10_000_000, 'ORD-SNAPP-3', 'IRR'), 'snapppay');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-SNAPP-3');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'snapppay',
            'uuid' => $transaction->uuid,
        ]).'?paymentToken=PT-3');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-SNAPP-3');

        $this->assertFalse($transaction->isSuccessful());
        $this->assertStringContainsString('اعتبار کافی نیست', (string) $transaction->message);
    }

    /*
    |--------------------------------------------------------------------------
    | دیجی‌پی
    |--------------------------------------------------------------------------
    */

    public function test_digipay_creates_and_verifies_a_payment(): void
    {
        $this->configureDigiPay();

        Http::fake([
            'digi.test/token' => Http::response(['access_token' => 'AT-2', 'expires_in' => 3600]),
            'digi.test/tickets' => Http::response([
                'ticket' => 'TKT-1',
                'redirectUrl' => 'https://digi.test/pay/TKT-1',
            ]),
            'digi.test/verify' => Http::response([
                'result' => ['status' => 0, 'message' => 'ok'],
                'trackingCode' => 'TRK-9',
                'amount' => 10_000_000,
            ]),
        ]);

        $response = IranPayment::pay(
            Payment::make(10_000_000, 'ORD-DIGI', 'IRR'),
            'digipay'
        );

        $this->assertSame('https://digi.test/pay/TKT-1', $response->url);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://digi.test/tickets'
                && $request['providerId'] === 'PRV-1'
                && $request['amount'] === 10_000_000
                && $request->hasHeader('Authorization', 'Bearer AT-2');
        });

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-DIGI');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'digipay',
            'uuid' => $transaction->uuid,
        ]).'?ticket=TKT-1');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-DIGI');

        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame('TRK-9', $transaction->reference);

        // درخواست تأیید باید نوع خرید و شناسهٔ کسب‌وکار را بفرستد
        Http::assertSent(function ($request) {
            return $request->url() === 'https://digi.test/verify'
                && $request['ticket'] === 'TKT-1'
                && $request['type'] === 5
                && $request['providerId'] === 'PRV-1';
        });
    }

    public function test_digipay_refund_is_sent_to_the_refund_endpoint(): void
    {
        $this->configureDigiPay();

        Http::fake([
            'digi.test/token' => Http::response(['access_token' => 'AT-2']),
            'digi.test/tickets' => Http::response([
                'ticket' => 'TKT-2',
                'redirectUrl' => 'https://digi.test/pay/TKT-2',
            ]),
            'digi.test/verify' => Http::response([
                'result' => ['status' => 0],
                'trackingCode' => 'TRK-10',
                'amount' => 10_000_000,
            ]),
            'digi.test/refunds' => Http::response(['result' => ['status' => 0], 'trackingCode' => 'RF-1']),
        ]);

        IranPayment::pay(Payment::make(10_000_000, 'ORD-DIGI-2', 'IRR'), 'digipay');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-DIGI-2');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'digipay',
            'uuid' => $transaction->uuid,
        ]).'?ticket=TKT-2');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-DIGI-2');

        $result = IranPayment::refund($transaction);

        $this->assertTrue($result->success);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://digi.test/refunds'
                && $request['ticket'] === 'TKT-2'
                && $request['providerId'] === 'PRV-1';
        });
    }

    /*
    |--------------------------------------------------------------------------
    | تارا (آداپتور عمومی با کد وضعیت عددی)
    |--------------------------------------------------------------------------
    */

    public function test_tara_accepts_a_numeric_success_status(): void
    {
        config()->set('iran-payment.gateways.tara', [
            'driver' => \Taha20\IranPayment\Gateways\TaraGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'تارا',
            'pricing' => '0%',
            'amount_unit' => 'toman',
            'api_key' => 'tara-key',
            'create_url' => 'https://tara.test/create',
            'verify_url' => 'https://tara.test/verify',
            'success_values' => '0,ok',
        ]);

        Http::fake([
            'tara.test/create' => Http::response([
                'token' => 'TT-1',
                'payment_url' => 'https://tara.test/pay/TT-1',
            ]),
            'tara.test/verify' => Http::response([
                'status' => 0,
                'reference_id' => 'REF-TARA',
                'amount' => 500_000, // تومان
            ]),
        ]);

        $response = IranPayment::pay(
            Payment::make(5_000_000, 'ORD-TARA', 'IRR'),
            'tara'
        );

        $this->assertSame('https://tara.test/pay/TT-1', $response->url);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://tara.test/create'
                && $request['amount'] === 500_000 // تومان
                && $request->hasHeader('X-Api-Key', 'tara-key');
        });

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-TARA');

        $this->get(route('iran-payment.callback', [
            'gateway' => 'tara',
            'uuid' => $transaction->uuid,
        ]).'?token=TT-1');

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-TARA');

        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame('REF-TARA', $transaction->reference);
    }

    /*
    |--------------------------------------------------------------------------
    | تنظیمات تست
    |--------------------------------------------------------------------------
    */

    protected function configureSnappPay(): void
    {
        config()->set('iran-payment.gateways.snapppay', [
            'driver' => \Taha20\IranPayment\Gateways\SnappPayGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'اسنپ‌پی',
            'pricing' => '5%',
            'amount_unit' => 'rial',
            'token_url' => 'https://snapp.test/token',
            'token_auth' => 'basic',
            'client_id' => 'client-1',
            'client_secret' => 'secret-1',
            'create_url' => 'https://snapp.test/create',
            'verify_url' => 'https://snapp.test/verify',
        ]);
    }

    protected function configureDigiPay(): void
    {
        config()->set('iran-payment.gateways.digipay', [
            'driver' => \Taha20\IranPayment\Gateways\DigiPayGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'دیجی‌پی',
            'pricing' => '0%',
            'amount_unit' => 'rial',
            'token_url' => 'https://digi.test/token',
            'client_id' => 'client-2',
            'client_secret' => 'secret-2',
            'provider_id' => 'PRV-1',
            'create_url' => 'https://digi.test/tickets',
            'verify_url' => 'https://digi.test/verify',
            'refund_url' => 'https://digi.test/refunds',
            'verify_type' => 5,
        ]);
    }
}
