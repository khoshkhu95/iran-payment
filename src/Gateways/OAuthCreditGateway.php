<?php

namespace Taha20\IranPayment\Gateways;

use Illuminate\Support\Facades\Cache;
use Taha20\IranPayment\Exceptions\GatewayRequestException;

/**
 * پایهٔ درگاه‌های اعتباری توکن‌محور (اسنپ‌پی، دیجی‌پی و مشابه‌ها).
 *
 * این درگاه‌ها به‌جای «کلید ثابت در هر درخواست»، یک توکن کوتاه‌عمر از
 * سرویس احراز هویت می‌گیرند و بقیهٔ درخواست‌ها را با آن توکن می‌فرستند.
 * کارهای تکراری اینجا انجام می‌شود:
 *
 *   - گرفتن توکن با client_credentials (client_id / client_secret)
 *   - کش‌کردن توکن تا انقضا، تا برای هر پرداخت یک درخواست اضافه نزنیم
 *   - تازه‌سازی خودکار وقتی توکن منقضی شده باشد
 *
 * هر درگاه فقط purchase() و verify() را می‌نویسد.
 */
abstract class OAuthCreditGateway extends AbstractCreditGateway
{
    protected ?string $accessToken = null;

    /**
     * توکن معتبر (از config، کش یا سرویس احراز هویت).
     */
    protected function accessToken(): string
    {
        if ($this->accessToken !== null && $this->accessToken !== '') {
            return $this->accessToken;
        }

        // توکن آماده در config (مثلاً برای تست یا وقتی خودتان مدیریت می‌کنید)
        $static = trim((string) $this->config('access_token', ''));

        if ($static !== '') {
            return $this->accessToken = $static;
        }

        $cacheKey = $this->tokenCacheKey();
        $cached = $this->cacheGet($cacheKey);

        if ($cached !== null) {
            return $this->accessToken = $cached;
        }

        $data = $this->requestToken();
        $token = $this->pickToken($data);

        if ($token === '') {
            throw GatewayRequestException::invalidResponse($this->name());
        }

        $this->cachePut($cacheKey, $token, $this->tokenTtl($data));

        return $this->accessToken = $token;
    }

    /**
     * پاک‌کردن توکن کش‌شده (مثلاً وقتی درگاه ۴۰۱ برگرداند).
     */
    public function flushToken(): void
    {
        $this->accessToken = null;

        $this->cacheForget($this->tokenCacheKey());
    }

    /**
     * درخواست توکن از سرویس احراز هویت.
     *
     * حالت ارسال اطلاعات دو شکل رایج دارد و با کلید token_auth انتخاب می‌شود:
     *   basic => هدر Authorization: Basic base64(client_id:client_secret)
     *   body  => client_id و client_secret داخل بدنهٔ فرم
     *
     * @return array<string, mixed>
     */
    protected function requestToken(): array
    {
        $url = $this->require('token_url');
        $clientId = $this->require('client_id');
        $clientSecret = $this->require('client_secret');

        $payload = array_filter([
            'grant_type' => (string) $this->config('grant_type', 'client_credentials'),
            'scope' => $this->config('scope'),
        ], static fn ($value) => $value !== null && $value !== '');

        $client = $this->client();

        if (strtolower((string) $this->config('token_auth', 'body')) === 'basic') {
            $client = $client->withBasicAuth($clientId, $clientSecret);
        } else {
            $payload['client_id'] = $clientId;
            $payload['client_secret'] = $clientSecret;
        }

        $response = $client->asForm()->post($url, $payload);

        if ($response->failed()) {
            throw GatewayRequestException::http($this->name(), $response->status(), $response->body());
        }

        return $this->decode($response);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function pickToken(array $data): string
    {
        $value = $this->pick($data, [
            (string) $this->config('access_token_field', 'access_token'),
            'access_token', 'data.access_token', 'token', 'data.token',
        ], '');

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * مدت اعتبار توکن (کمی کمتر از انقضای واقعی تا درخواست وسط کار نسوزد).
     *
     * @param  array<string, mixed>  $data
     */
    protected function tokenTtl(array $data): int
    {
        $configured = (int) $this->config('token_ttl', 0);

        if ($configured > 0) {
            return $configured;
        }

        $expires = (int) ($this->pick($data, ['expires_in', 'data.expires_in'], 300));

        return max(30, $expires - 30);
    }

    /**
     * هدرهای درخواست‌های بعدی.
     *
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->accessToken()];
    }

    protected function tokenCacheKey(): string
    {
        return 'iran-payment:token:'.$this->name().':'.sha1(
            $this->config('client_id', '').'|'.config('app.key')
        );
    }

    protected function cacheGet(string $key): ?string
    {
        try {
            $value = Cache::get($key);
        } catch (\Throwable) {
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    protected function cachePut(string $key, string $token, int $ttl): void
    {
        try {
            Cache::put($key, $token, now()->addSeconds($ttl));
        } catch (\Throwable) {
            // کش اختیاری است؛ نبودنش نباید پرداخت را متوقف کند
        }
    }

    protected function cacheForget(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (\Throwable) {
            // بی‌اثر
        }
    }
}
