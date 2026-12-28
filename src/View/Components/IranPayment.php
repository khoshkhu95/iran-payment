<?php

namespace Taha20\IranPayment\View\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use Illuminate\View\View;
use Taha20\IranPayment\PaymentManager;
use Taha20\IranPayment\Pricing\Quote;
use Taha20\IranPayment\Pricing\Quoter;
use Taha20\IranPayment\Support\Amount;
use Taha20\IranPayment\Support\PaymentToken;

/**
 * کامپوننت <x-iran-payment />
 *
 * استفادهٔ ساده:
 *   <x-iran-payment :amount="150000" order-id="ORD-1042" description="خرید اشتراک" />
 *
 * استفاده با مدل دامنه (برای اینکه بعداً بدانید پرداخت مربوط به کدام سفارش است):
 *   <x-iran-payment :amount="$order->total" :payable="$order" order-id="{{ $order->code }}" />
 *
 * درگاه اعتباری با انتخاب اقساط:
 *   <x-iran-payment :amount="$cart->total" :installments="12" />
 *
 * نکتهٔ مهم دربارهٔ مبلغ: مقدار `amount` همیشه «مبلغ نقدی سبد» است. اگر
 * درگاهی کارمزد داشته باشد، مبلغ نهایی همان درگاه روی کارت آن نمایش داده
 * می‌شود و هنگام ارسال فرم، سرور دوباره آن را از config حساب می‌کند.
 *
 * این کامپوننت کاملاً مستقل است: نه به Tailwind وابسته است، نه به بیلد فرانت‌اند.
 * تمام CSS آن inline و scoped است تا در هر پروژه‌ای با هر استکی همان‌طور
 * که هست کار کند.
 */
class IranPayment extends Component
{
    /** مبلغ نقدی سبد، نرمال‌شده به ریال */
    public int $amountInRial;

    /** مبلغ قابل پرداخت با درگاه انتخاب‌شده (ریال) */
    public int $payableInRial;

    public string $orderId;

    /** @var array<string, array<string, mixed>> */
    public array $gateways;

    /** @var array<string, Quote> */
    public array $quotes = [];

    public ?Quote $selectedQuote = null;

    /** توکن امضاشدهٔ پرداخت (اگر امضا فعال باشد) */
    public string $token = '';

    public string $layout;

    public string $theme;

    public string $buttonLabel;

    public ?string $note;

    public bool $showAmount;

    public ?string $selectedGateway;

    /** آدرس مقصد فرم */
    public string $actionUrl;

    /** مبلغ آمادهٔ نمایش (ارقام فارسی) */
    public string $amountText;

    /**
     * @param  PaymentManager  $manager  تزریق خودکار از کانتینر
     * @param  Quoter  $quoter  موتور قیمت‌گذاری درگاه‌ها
     * @param  int|float|string  $amount  مبلغ نقدی سبد به واحد پیش‌فرض پروژه (یا unit)
     * @param  int|null  $installments  تعداد اقساط پیش‌فرض (برای درگاه‌های اعتباری)
     * @param  array<int, string>|null  $only  محدود کردن لیست درگاه‌ها
     * @param  array<int, string>|null  $exclude  حذف درگاه‌های خاص از لیست
     * @param  array<string, mixed>|null  $meta  دادهٔ اضافی برای درگاه (مثل national_code برای رفاه)
     */
    public function __construct(
        PaymentManager $manager,
        Quoter $quoter,
        int|float|string $amount,
        ?string $orderId = null,
        public ?string $description = null,
        public ?string $returnUrl = null,
        public ?string $gateway = null,
        public ?string $mobile = null,
        public ?string $email = null,
        public ?Model $payable = null,
        public ?string $unit = null,
        public ?array $only = null,
        public ?array $exclude = null,
        ?string $layout = null,
        ?string $theme = null,
        ?string $buttonLabel = null,
        ?bool $showAmount = null,
        ?string $note = null,
        public ?int $installments = null,
        public ?array $meta = null,
    ) {
        $this->amountInRial = Amount::toRial($amount, $unit);

        $this->orderId = $orderId
            ?: ($payable?->getKey() !== null ? (string) $payable->getKey() : 'ORD-'.Str::upper(Str::random(8)));

        $this->gateways = $this->decorateGateways(
            $this->filterGateways($manager->availableGateways()),
            $quoter
        );

        $this->selectedGateway = $this->resolveSelectedGateway($gateway);
        $this->selectedQuote = $this->selectedGateway !== null
            ? ($this->quotes[$this->selectedGateway] ?? null)
            : null;

        $this->payableInRial = $this->selectedQuote?->payableAmount ?? $this->amountInRial;

        $this->layout = $layout ?: (string) config('iran-payment.ui.layout', 'grid');
        $this->theme = $theme ?: (string) config('iran-payment.ui.theme', 'auto');
        $this->buttonLabel = $buttonLabel ?: (string) config('iran-payment.ui.button_label', 'پرداخت');
        $this->showAmount = $showAmount ?? (bool) config('iran-payment.ui.show_amount', true);
        $this->note = $note ?? config('iran-payment.ui.note');

        $this->token = $this->makeToken();

        $this->actionUrl = $this->resolveActionUrl();
        $this->amountText = Amount::format($this->payableInRial, true, false);
    }

    /**
     * آدرس فرم؛ اگر روت‌های پکیج خاموش باشند، به مسیر پیش‌فرض برمی‌گردیم.
     */
    protected function resolveActionUrl(): string
    {
        if (config('iran-payment.routes.enabled', true)) {
            try {
                return route('iran-payment.pay');
            } catch (\Throwable) {
                // روت ثبت نشده است؛ از مسیر پیش‌فرض استفاده می‌کنیم
            }
        }

        $prefix = trim((string) config('iran-payment.routes.prefix', 'iran-payment'), '/');

        return url($prefix.'/pay');
    }

    /**
     * @param  array<string, array<string, mixed>>  $gateways
     * @return array<string, array<string, mixed>>
     */
    protected function filterGateways(array $gateways): array
    {
        if (! empty($this->only)) {
            $gateways = array_intersect_key($gateways, array_flip($this->only));
        }

        if (! empty($this->exclude)) {
            $gateways = array_diff_key($gateways, array_flip($this->exclude));
        }

        return $gateways;
    }

    /**
     * افزودن مبلغ نهایی و کارمزد هر درگاه به داده‌های کارت.
     *
     * @param  array<string, array<string, mixed>>  $gateways
     * @return array<string, array<string, mixed>>
     */
    protected function decorateGateways(array $gateways, Quoter $quoter): array
    {
        $quotes = [];

        foreach ($gateways as $name => $item) {
            $quote = $quoter->quote((string) $name, $this->amountInRial, $this->installments);

            $quotes[$name] = $quote;

            $gateways[$name] = array_merge($item, [
                'type' => $quote->type,
                'payable' => $quote->payableAmount,
                'fee' => $quote->fee(),
                'fee_label' => $quote->label(),
                'fee_text' => $quote->feeText(),
                'payable_text' => Amount::format($quote->payableAmount, true, false),
                'months' => $quote->months,
                'available' => $quote->available,
                'unavailable_reason' => $quote->unavailableReason,
            ]);
        }

        $this->quotes = $quotes;

        return $gateways;
    }

    /**
     * درگاه انتخاب‌شده: اگر درخواست‌شده مجاز باشد همان، وگرنه اولین درگاه مجاز.
     */
    protected function resolveSelectedGateway(?string $requested): ?string
    {
        if ($requested !== null && isset($this->gateways[$requested]) && ($this->gateways[$requested]['available'] ?? true)) {
            return $requested;
        }

        foreach ($this->gateways as $name => $item) {
            if ($item['available'] ?? true) {
                return (string) $name;
            }
        }

        $first = array_key_first($this->gateways);

        return $first !== null ? (string) $first : null;
    }

    /**
     * ساخت توکن امضاشده تا کاربر نتواند مبلغ یا شمارهٔ سفارش را دست‌کاری کند.
     *
     * مبلغ درون توکن «مبلغ نقدی» است؛ کارمزد درگاه سمت سرور و بر اساس
     * config همان درگاه اضافه می‌شود.
     */
    protected function makeToken(): string
    {
        if (! config('iran-payment.security.sign_payments', true)) {
            return '';
        }

        return PaymentToken::make([
            'amount' => $this->amountInRial,
            'order_id' => $this->orderId,
            'description' => $this->description,
            'return_url' => $this->returnUrl,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'payable_type' => $this->payable?->getMorphClass(),
            'payable_id' => $this->payable?->getKey(),
            'gateway' => $this->gateway,
            'months' => $this->installments,
            'meta' => $this->meta,
        ]);
    }

    public function render(): View
    {
        return view('iran-payment::components.iran-payment');
    }
}
