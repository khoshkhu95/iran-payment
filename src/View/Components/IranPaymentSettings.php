<?php

namespace Taha20\IranPayment\View\Components;

use Illuminate\Support\ViewErrorBag;
use Illuminate\View\Component;
use Illuminate\View\View;
use Taha20\IranPayment\PaymentManager;
use Taha20\IranPayment\Settings\GatewaySettings;

/**
 * کامپوننت <x-iran-payment-settings />
 *
 * یک فرم کامل تنظیمات درگاه‌ها که در هر صفحهٔ تنظیماتی قابل قرار گرفتن است:
 *
 *   <x-iran-payment-settings />
 *
 * با محدودکردن به چند درگاه:
 *   <x-iran-payment-settings :only="['zarinpal', 'zibal']" />
 *
 * با ارسال به روت اختصاصی پروژه (اگر نمی‌خواهید از روت آمادهٔ پکیج استفاده کنید):
 *   <x-iran-payment-settings :action="route('admin.payments.settings')" />
 *
 * تمام CSS و JS درون خود کامپوننت است؛ نه Tailwind لازم دارد، نه بیلد.
 */
class IranPaymentSettings extends Component
{
    /** @var array<string, array<string, mixed>> */
    public array $gateways = [];

    /** @var array<string, string> نام => عنوان، برای لیست «درگاه پیش‌فرض» */
    public array $defaultOptions = [];

    public ?string $defaultGateway;

    public string $actionUrl;

    public string $theme;

    public string $title;

    /** آیا محل ذخیره‌سازی آماده است؟ (مثلاً جدول ساخته شده) */
    public bool $storeAvailable;

    /** نام درایور ذخیره‌سازی، برای پیام راهنما */
    public string $storeDriver;

    public bool $showAdvanced;

    /** درگاهی که هنگام باز شدن فرم انتخاب می‌شود (تب فعال) */
    public ?string $initialGateway = null;

    /**
     * نام‌هایی که در only خواسته شده‌اند ولی در config وجود ندارند.
     * برای اینکه وقتی لینک یک درگاه اشتباه است، صفحه خالی نماند.
     *
     * @var array<int, string>
     */
    public array $unknownGateways = [];

    /** نام همهٔ درگاه‌های تعریف‌شده در config (برای پیام راهنما) */
    public array $knownGateways = [];

    /**
     * @param  array<int, string>|null  $only  فقط این درگاه‌ها نمایش داده شوند
     * @param  array<string, array<string, mixed>>|null  $values  مقادیر جایگزین برای پیش‌پر کردن فرم
     * @param  string|null  $active  نام درگاهی که تب آن باز شود (پیش‌فرض: query string با نام gateway)
     */
    public function __construct(
        GatewaySettings $settings,
        PaymentManager $manager,
        ?string $action = null,
        ?array $only = null,
        ?array $values = null,
        ?string $theme = null,
        ?string $title = null,
        bool|string|null $showAdvanced = null,
        ?string $active = null,
    ) {
        $this->storeAvailable = $settings->store()->isAvailable();
        $this->storeDriver = (string) config('iran-payment.settings.store', 'database');
        $this->theme = $theme ?: (string) config('iran-payment.ui.theme', 'auto');
        $this->title = $title ?: 'تنظیمات درگاه‌های پرداخت';
        $this->showAdvanced = $showAdvanced === null
            ? true
            : filter_var($showAdvanced, FILTER_VALIDATE_BOOLEAN);

        $schema = $settings->schema();
        $allGateways = (array) config('iran-payment.gateways', []);
        $this->knownGateways = array_values(array_map('strval', array_keys($allGateways)));

        if ($only !== null && $only !== []) {
            $this->unknownGateways = array_values(array_diff($only, array_keys($allGateways)));
        }

        foreach ($allGateways as $name => $gatewayConfig) {
            if (! is_array($gatewayConfig)) {
                continue;
            }

            if ($only !== null && $only !== [] && ! in_array($name, $only, true)) {
                continue;
            }

            // مقادیر تزریق‌شده از بیرون (برای پروژه‌هایی که خودشان ذخیره می‌کنند)
            $gatewayConfig = array_replace($gatewayConfig, (array) ($values[$name] ?? []));

            $effective = $settings->effective($name, $gatewayConfig);

            $this->gateways[$name] = [
                'name' => (string) $name,
                'title' => (string) ($effective['title'] ?? $name),
                'description' => $effective['description'] ?? null,
                'color' => (string) ($effective['color'] ?? '#6366f1'),
                'enabled' => filter_var($effective['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'supports_sandbox' => $schema->supportsSandbox((string) $name),
                'sandbox' => filter_var($effective['sandbox'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'configured' => $settings->isConfigured((string) $name, $gatewayConfig),
                'missing' => $settings->missingFields((string) $name, $gatewayConfig),
                'notes' => $schema->notesFor((string) $name),
                'fields' => $this->buildFields((string) $name, $schema->fieldsFor((string) $name, $gatewayConfig), $effective),
            ];
        }

        foreach ($this->gateways as $gateway) {
            if ($gateway['enabled']) {
                $this->defaultOptions[$gateway['name']] = $gateway['title'];
            }
        }

        $this->defaultGateway = $settings->for('_global')['default'] ?? $manager->resolveDefault();

        $this->initialGateway = $this->resolveInitialGateway(
            $active ?: $this->requestedGateway() ?: $this->oldGateway()
        );

        $this->actionUrl = $action ?: $this->resolveActionUrl();
    }

    /**
     * نام درگاه درخواستی از query string (مثل ?gateway=snapppay) یا hash.
     * با این کار می‌توان از هر جای پنل، لینک مستقیم به تنظیمات یک درگاه ساخت.
     */
    protected function requestedGateway(): ?string
    {
        try {
            $value = request()->query('gateway');
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * درگاهی که کاربر پیش از ارسال نامعتبر فرم باز کرده بود (بازگشت از
     * خطای اعتبارسنجی نباید تب را به حالت اول برگرداند).
     */
    protected function oldGateway(): ?string
    {
        try {
            $value = old('active_gateway');
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * انتخاب تب اولیه: درگاه درخواستی، وگرنه اولین درگاه فعال، وگرنه اولین درگاه.
     */
    protected function resolveInitialGateway(?string $requested): ?string
    {
        if ($requested !== null && isset($this->gateways[$requested])) {
            return $requested;
        }

        foreach ($this->gateways as $name => $gateway) {
            if ($gateway['enabled']) {
                return (string) $name;
            }
        }

        $first = array_key_first($this->gateways);

        return $first !== null ? (string) $first : null;
    }

    /**
     * ساخت آرایهٔ فیلدها برای ویو.
     *
     * @param  array<int, \Taha20\IranPayment\Settings\Field>  $fields
     * @param  array<string, mixed>  $effective
     * @return array<int, array<string, mixed>>
     */
    protected function buildFields(string $gateway, array $fields, array $effective): array
    {
        $rows = [];

        foreach ($fields as $field) {
            $value = $effective[$field->name] ?? $field->default;
            $hasValue = $value !== null && $value !== '';
            $masked = $field->isMasked();

            $rows[] = [
                'name' => $field->name,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'secret' => $masked,
                'advanced' => $field->advanced,
                'help' => $field->help,
                'options' => $field->options,
                'has_value' => $hasValue,
                'wide' => $field->type === 'textarea',
                'value' => $masked ? '' : $this->stringValue($value),
                'placeholder' => $masked && $hasValue
                    ? '••••••••••••  (ذخیره شده — برای تغییر مقدار جدید وارد کنید)'
                    : ($field->placeholder ?? ''),
                'key' => 'gateways.'.$gateway.'.'.$field->name,
                'input' => 'gateways['.$gateway.']['.$field->name.']',
                'id' => 'ipst-'.$gateway.'-'.$field->name,
            ];
        }

        // اگر درگاه فقط یک فیلد دارد، تمام عرض را بگیرد تا فرم خالی به نظر نرسد
        if (count($rows) === 1) {
            $rows[0]['wide'] = true;
        }

        return $rows;
    }

    /**
     * مقدار فیلد برای نمایش در input؛ آرایه/آبجکت نمایش داده نمی‌شود چون
     * فرم آن‌ها را ویرایش نمی‌کند (مثل pricing پیشرفته در config).
     */
    protected function stringValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * آدرس مقصد فرم.
     */
    protected function resolveActionUrl(): string
    {
        if (config('iran-payment.settings.routes', true)) {
            try {
                return route('iran-payment.settings.update');
            } catch (\Throwable) {
                // روت ثبت نشده است
            }
        }

        return url(trim((string) config('iran-payment.settings.prefix', 'iran-payment/settings'), '/'));
    }

    public function render(): View
    {
        // در رندر مستقیم (بدون میدل‌ور ShareErrorsFromSession) متغیر $errors وجود ندارد
        if (view()->shared('errors') === null) {
            view()->share('errors', new ViewErrorBag);
        }

        return view('iran-payment::components.iran-payment-settings');
    }
}
