<?php

namespace Taha20\IranPayment\Tests\Feature;

use ReflectionMethod;
use Taha20\IranPayment\IranPaymentServiceProvider;
use Taha20\IranPayment\Tests\TestCase;

/**
 * اگر پروژه فایل config را در نسخهٔ قبل منتشر کرده باشد، درگاه‌های جدید
 * باید در زمان اجرا اضافه شوند تا در پنل تنظیمات دیده شوند.
 */
class ConfigMergeTest extends TestCase
{
    public function test_gateways_missing_from_the_published_config_are_added_at_runtime(): void
    {
        config()->set('iran-payment.gateways', [
            'zarinpal' => ['driver' => 'X', 'enabled' => true, 'title' => 'دست‌کاری‌شده'],
        ]);

        $this->mergeNewGateways();

        $gateways = (array) config('iran-payment.gateways');

        $this->assertArrayHasKey('zarinpal', $gateways);
        $this->assertArrayHasKey('snapppay', $gateways);
        $this->assertArrayHasKey('digipay', $gateways);
        $this->assertArrayHasKey('tara', $gateways);

        // مقدار پروژه نباید بازنویسی شود
        $this->assertSame('دست‌کاری‌شده', $gateways['zarinpal']['title']);
    }

    public function test_it_can_be_disabled(): void
    {
        config()->set('iran-payment.merge_new_gateways', false);
        config()->set('iran-payment.gateways', ['zarinpal' => ['driver' => 'X']]);

        $this->mergeNewGateways();

        $this->assertSame(['zarinpal'], array_keys((array) config('iran-payment.gateways')));
    }

    public function test_it_does_nothing_when_every_gateway_is_already_present(): void
    {
        $before = (array) config('iran-payment.gateways');

        $this->mergeNewGateways();

        $this->assertSame(array_keys($before), array_keys((array) config('iran-payment.gateways')));
    }

    protected function mergeNewGateways(): void
    {
        $provider = new IranPaymentServiceProvider($this->app);

        $method = new ReflectionMethod($provider, 'mergeNewGateways');
        $method->setAccessible(true);

        $method->invoke($provider);
    }
}
