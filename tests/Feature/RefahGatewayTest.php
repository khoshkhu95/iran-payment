<?php

namespace Taha20\IranPayment\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Taha20\IranPayment\Contracts\TransactionStore;
use Taha20\IranPayment\Exceptions\GatewayRequestException;
use Taha20\IranPayment\Exceptions\InvalidPaymentException;
use Taha20\IranPayment\Facades\IranPayment;
use Taha20\IranPayment\Gateways\RefahGateway;
use Taha20\IranPayment\Settings\GatewaySchema;
use Taha20\IranPayment\Support\Payment;
use Taha20\IranPayment\Support\PaymentResponse;
use Taha20\IranPayment\Tests\TestCase;

/**
 * درگاه اعتباری بانک رفاه — ویژهٔ بازنشستگان (بستر تأمین اعتبار «بتا»).
 *
 * جریان کامل: توکن OAuth → استعلام اعتبار → ارسال OTP → صفحهٔ ورود رمز →
 * مصرف اعتبار (ثبت فروش) → بازگشت وجه با حذف فروش.
 */
class RefahGatewayTest extends TestCase
{
    public function test_pay_route_renders_the_otp_page_with_the_national_code_in_meta(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH', 'expires_in' => 3600]),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'data' => ['nationalCode' => '0012345678', 'credit' => '50000000', 'cellphone' => '09121234567'],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
        ]);

        $token = \Taha20\IranPayment\Support\PaymentToken::make([
            'amount' => 10_000_000,
            'order_id' => 'ORD-REFAH-HTTP',
            'meta' => ['national_code' => '0012345678'],
            'months' => 4,
        ]);

        $response = $this->post(route('iran-payment.pay'), [
            'token' => $token,
            'gateway' => 'refah',
        ]);

        $response->assertOk();
        $response->assertSee('رمز یکبارمصرف');
        $response->assertSee('name="otp"', false);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/beta/1.0/credit/0012345678/request'
                && $request['amount'] === 10_500_000;
        });
    }

    public function test_purchase_inquires_credit_and_returns_the_otp_page(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH', 'expires_in' => 3600]),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => [
                    'nationalCode' => '0012345678',
                    'credit' => '50000000',
                    'cellphone' => '09121234567',
                ],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
        ]);

        $response = IranPayment::pay(
            Payment::make(10_000_000, 'ORD-REFAH-1', 'IRR')
                ->withMeta(['national_code' => '۰۰۱۲۳۴۵۶۷۸']),
            'refah'
        );

        $this->assertSame(PaymentResponse::HTML, $response->type);

        $html = (string) $response->html;

        $this->assertStringContainsString('رمز یکبارمصرف', $html);
        $this->assertStringContainsString('۰۹۱۲***۴۵۶۷', $html);
        $this->assertStringContainsString('۴ قسط', $html);
        $this->assertStringContainsString('name="otp"', $html);
        $this->assertStringContainsString('name="_token"', $html);

        // توکن OAuth با client_id/client_secret در بدنهٔ فرم گرفته می‌شود
        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/connect/token'
                && $request['grant_type'] === 'client_credentials'
                && $request['client_id'] === 'refah-client'
                && $request['client_secret'] === 'refah-secret';
        });

        // استعلام اعتبار با کد ملی لاتین‌شده و هدرهای بتا
        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/beta/1.0/credit/0012345678/inquiry'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer AT-REFAH')
                && $request->hasHeader('apikey', 'refah-apikey')
                && $request->hasHeader('TerminalName', 'refah-client');
        });

        // درخواست ثبت فروش با مبلغ نهایی (کارمزد ۵٪) و تعداد اقساط پلن
        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/beta/1.0/credit/0012345678/request'
                && $request['title'] === 'خرید کالا'
                && $request['amount'] === 10_500_000
                && $request['numberOfInstallments'] === 4
                && $request['startDateYearMonth'] === '1402/01';
        });

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-1');

        $this->assertSame(10_500_000, (int) $transaction->amount);
        $this->assertSame(10_000_000, $transaction->baseAmount());
        $this->assertSame(4, $transaction->installments());
        $this->assertNotEmpty($transaction->reference); // requestId برای مرحلهٔ consume
    }

    public function test_verify_consumes_credit_with_the_otp_and_stores_the_sale_id(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH', 'expires_in' => 3600]),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => ['nationalCode' => '0012345678', 'credit' => '50000000', 'cellphone' => '09121234567'],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
            'refah.test/beta/1.0/credit/*/consume' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => 22401,
            ]),
        ]);

        IranPayment::pay(
            Payment::make(10_000_000, 'ORD-REFAH-2', 'IRR')
                ->withMeta(['national_code' => '0012345678']),
            'refah'
        );

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-2');
        $requestId = (string) $transaction->reference;

        $callback = $this->post(route('iran-payment.callback', [
            'gateway' => 'refah',
            'uuid' => $transaction->uuid,
        ]), ['otp' => '۱۲۳۴۵۶']);

        $callback->assertRedirect();

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-2');

        $this->assertTrue($transaction->isSuccessful());
        $this->assertSame('22401', $transaction->reference);

        // درخواست consume باید دقیقاً همان اطلاعات request + رمز + requestId باشد
        Http::assertSent(function ($request) use ($requestId) {
            return $request->url() === 'https://refah.test/beta/1.0/credit/0012345678/consume'
                && $request['title'] === 'خرید کالا'
                && $request['amount'] === 10_500_000
                && $request['numberOfInstallments'] === 4
                && $request['startDateYearMonth'] === '1402/01'
                && $request['otp'] === '123456'
                && $request['requestId'] === $requestId;
        });
    }

    public function test_wrong_otp_fails_the_transaction_with_a_persian_message(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'data' => ['nationalCode' => '0012345678', 'credit' => '50000000', 'cellphone' => '09121234567'],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
            'refah.test/beta/1.0/credit/*/consume' => Http::response(['status' => 4446, 'message' => '']),
        ]);

        IranPayment::pay(
            Payment::make(10_000_000, 'ORD-REFAH-3', 'IRR')
                ->withMeta(['national_code' => '0012345678']),
            'refah'
        );

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-3');

        $this->post(route('iran-payment.callback', [
            'gateway' => 'refah',
            'uuid' => $transaction->uuid,
        ]), ['otp' => '000000']);

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-3');

        $this->assertFalse($transaction->isSuccessful());
        $this->assertStringContainsString('رمز یکبارمصرف اشتباه است', (string) $transaction->message);
    }

    public function test_purchase_stops_when_the_amount_exceeds_the_customer_credit(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'data' => ['nationalCode' => '0012345678', 'credit' => '5000000', 'cellphone' => '09121234567'],
            ]),
        ]);

        try {
            IranPayment::pay(
                Payment::make(10_000_000, 'ORD-REFAH-4', 'IRR')
                    ->withMeta(['national_code' => '0012345678']),
                'refah'
            );

            $this->fail('انتظار خطای اعتبار کافی نبود.');
        } catch (GatewayRequestException $e) {
            $this->assertStringContainsString('بیشتر از اعتبار مشتری', $e->getMessage());
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/request'));
    }

    public function test_purchase_requires_the_national_code_in_meta(): void
    {
        $this->configureRefah();
        Http::fake();

        $this->expectException(InvalidPaymentException::class);

        IranPayment::pay(Payment::make(10_000_000, 'ORD-REFAH-5', 'IRR'), 'refah');
    }

    public function test_start_month_is_read_from_the_bank_when_not_configured(): void
    {
        $this->configureRefah(['start_date_year_month' => null]);

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/date/validate' => Http::response([
                'data' => [
                    'data' => [
                        '1402/01' => '1402 - فروردین',
                        '1402/02' => '1402 - اردیبهشت',
                    ],
                ],
            ]),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'data' => ['nationalCode' => '0012345678', 'credit' => '50000000', 'cellphone' => '09121234567'],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
        ]);

        IranPayment::pay(
            Payment::make(10_000_000, 'ORD-REFAH-6', 'IRR')
                ->withMeta(['national_code' => '0012345678']),
            'refah'
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/beta/1.0/credit/0012345678/request'
                && $request['startDateYearMonth'] === '1402/01';
        });
    }

    public function test_refund_deletes_the_sale_and_rejects_partial_refunds(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/credit/*/inquiry' => Http::response([
                'status' => 200,
                'data' => ['nationalCode' => '0012345678', 'credit' => '50000000', 'cellphone' => '09121234567'],
            ]),
            'refah.test/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'message' => '']),
            'refah.test/beta/1.0/credit/*/consume' => Http::response(['status' => 200, 'message' => '', 'data' => 22401]),
            'refah.test/beta/1.0/order/22401/delete' => Http::response(['status' => 200, 'message' => '']),
        ]);

        IranPayment::pay(
            Payment::make(10_000_000, 'ORD-REFAH-7', 'IRR')
                ->withMeta(['national_code' => '0012345678']),
            'refah'
        );

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-7');

        $this->post(route('iran-payment.callback', [
            'gateway' => 'refah',
            'uuid' => $transaction->uuid,
        ]), ['otp' => '123456']);

        $transaction = $this->app->make(TransactionStore::class)->findByOrderId('ORD-REFAH-7');

        // بازگشت وجه جزئی پشتیبانی نمی‌شود (حذف فروش همیشه کامل است)
        $partial = IranPayment::refund($transaction, 1_000_000);
        $this->assertFalse($partial->success);

        $result = IranPayment::refund($transaction);

        $this->assertTrue($result->success);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://refah.test/beta/1.0/order/22401/delete'
                && $request->method() === 'DELETE';
        });
    }

    public function test_extra_beta_services_are_available_on_the_gateway(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/date/validate' => Http::response([
                'data' => ['data' => ['1402/01' => '1402 - فروردین']],
            ]),
            'refah.test/beta/1.0/order/140101/all' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => [
                    'totalRecords' => 1,
                    'data' => [['id' => 22401, 'title' => 'خرید کالا', 'amount' => 1000000]],
                ],
            ]),
            'refah.test/beta/1.0/order/22401/installments' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => [
                    'totalRecords' => 1,
                    'data' => [['id' => 1, 'amount' => 1000000, 'isSetteled' => false]],
                ],
            ]),
            'refah.test/beta/1.0/order/22401/installments/1/delete' => Http::response(['status' => 200, 'message' => '']),
            'refah.test/beta/1.0/order/req-uuid' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => ['id' => 22401, 'title' => 'خرید کالا'],
            ]),
            'refah.test/beta/1.0/order/22401/request' => Http::response(['status' => 200, 'message' => '']),
            'refah.test/beta/1.0/order/22401' => Http::response(['status' => 200, 'message' => '']),
        ]);

        /** @var RefahGateway $gateway */
        $gateway = IranPayment::gateway('refah');

        $this->assertSame(['1402/01' => '1402 - فروردین'], $gateway->validStartMonths());
        // بار دوم از کش خوانده می‌شود
        $this->assertSame(['1402/01' => '1402 - فروردین'], $gateway->validStartMonths());
        $this->assertCount(
            1,
            Http::recorded(fn ($request) => str_contains($request->url(), 'date/validate'))
        );

        $orders = $gateway->orders('۱۴۰۱/۰۱');
        $this->assertSame(1, $orders['total']);
        $this->assertSame(22401, $orders['items'][0]['id']);

        $installments = $gateway->installments(22401);
        $this->assertSame(1, $installments['total']);
        $this->assertSame(1, $installments['items'][0]['id']);

        $this->assertSame(22401, $gateway->orderByRequestId('req-uuid')['id']);

        $gateway->deleteInstallment(22401, 1);
        $gateway->requestEditSale(22401, [
            'title' => 'خرید کالا',
            'amount' => 1000000,
            'numberOfInstallments' => 4,
        ]);
        $gateway->editSale(22401, [
            'title' => 'خرید کالا',
            'amount' => 1000000,
            'numberOfInstallments' => 4,
            'otp' => '۱۲۳۴۵۶',
        ]);

        Http::assertSent(fn ($request) => $request->url() === 'https://refah.test/beta/1.0/order/22401/installments/1/delete'
            && $request->method() === 'DELETE');
        Http::assertSent(fn ($request) => $request->url() === 'https://refah.test/beta/1.0/order/22401'
            && $request->method() === 'PUT'
            && $request['otp'] === '123456');
    }

    public function test_beta_error_codes_are_translated_to_persian_messages(): void
    {
        $this->configureRefah();

        Http::fake([
            'refah.test/connect/token' => Http::response(['access_token' => 'AT-REFAH']),
            'refah.test/beta/1.0/order/22401/delete' => Http::response(['status' => 4464, 'message' => '']),
        ]);

        try {
            IranPayment::gateway('refah')->deleteOrder(22401);
            $this->fail('انتظار خطای 4464');
        } catch (GatewayRequestException $e) {
            $this->assertStringContainsString('امکان حذف این فروش وجود ندارد', $e->getMessage());
        }
    }

    public function test_settings_schema_and_gateway_list_include_refah(): void
    {
        $schema = $this->app->make(GatewaySchema::class);

        $fieldNames = array_map(static fn ($field) => $field->name, $schema->fieldsFor('refah'));

        $this->assertContains('client_id', $fieldNames);
        $this->assertContains('client_secret', $fieldNames);
        $this->assertContains('api_key', $fieldNames);
        $this->assertNotEmpty($schema->notesFor('refah'));

        $view = $this->blade('<x-iran-payment-settings :only="[\'refah\']" />');

        $view->assertSee('رفاه ویژه بازنشستگان');
        $view->assertSee('name="gateways[refah][client_id]"', false);
        $view->assertSee('name="gateways[refah][api_key]"', false);

        // در لیست درگاه‌های قابل نمایش وقتی فعال باشد دیده می‌شود
        config()->set('iran-payment.ui.only', []);
        config()->set('iran-payment.gateways.refah.enabled', true);

        $this->assertArrayHasKey('refah', IranPayment::gateways());
    }

    protected function configureRefah(array $overrides = []): void
    {
        config()->set('iran-payment.gateways.refah', array_merge([
            'driver' => RefahGateway::class,
            'type' => 'credit',
            'enabled' => true,
            'title' => 'رفاه ویژه بازنشستگان',
            'pricing' => '5%',
            'plans' => '4:5%',
            'default_plan' => 4,
            'amount_unit' => 'rial',
            'base_url' => 'https://refah.test',
            'token_url' => 'https://refah.test/connect/token',
            'grant_type' => 'client_credentials',
            'client_id' => 'refah-client',
            'client_secret' => 'refah-secret',
            'api_key' => 'refah-apikey',
            'sale_title' => 'خرید کالا',
            'start_date_year_month' => '1402/01',
            'check_credit' => true,
        ], $overrides));
    }
}
