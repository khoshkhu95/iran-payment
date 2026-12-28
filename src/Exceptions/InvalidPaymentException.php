<?php

namespace Taha20\IranPayment\Exceptions;

class InvalidPaymentException extends IranPaymentException
{
    protected string $userMessage = 'اطلاعات پرداخت معتبر نیست.';

    public static function nonPositiveAmount(): self
    {
        return new self('مبلغ پرداخت باید بزرگ‌تر از صفر باشد.');
    }

    public static function emptyOrderId(): self
    {
        return new self('شمارهٔ سفارش (order id) نمی‌تواند خالی باشد.');
    }

    public static function invalidToken(): self
    {
        return new self('توکن پرداخت نامعتبر است یا دست‌کاری شده است.');
    }

    public static function expiredToken(): self
    {
        return new self('مدت اعتبار فرم پرداخت به پایان رسیده است. صفحه را دوباره بارگذاری کنید.');
    }

    public static function transactionNotFound(string $identifier): self
    {
        return new self(sprintf('تراکنش [%s] یافت نشد.', $identifier));
    }

    /**
     * مبلغ سبد برای این درگاه مجاز نیست (کمتر از حداقل یا بیشتر از حداکثر).
     */
    public static function amountNotAllowed(?string $reason = null): self
    {
        $exception = new self($reason ?: 'مبلغ سبد برای درگاه انتخاب‌شده مجاز نیست.');
        $exception->userMessage = $reason ?: 'مبلغ سبد برای درگاه انتخاب‌شده مجاز نیست.';

        return $exception;
    }

    /**
     * درگاه به کد ملی مشتری نیاز دارد ولی در meta تراکنش نبوده است.
     */
    public static function nationalCodeMissing(): self
    {
        $exception = new self(
            "کد ملی مشتری مشخص نشده است؛ آن را در meta پرداخت قرار دهید: Payment::make(...)->withMeta(['national_code' => '0012345678'])"
        );
        $exception->userMessage = 'کد ملی مشتری برای این درگاه مشخص نشده است.';

        return $exception;
    }

    public static function invalidNationalCode(): self
    {
        $exception = new self('کد ملی مشتری باید ۱۰ رقم باشد.');
        $exception->userMessage = 'کد ملی مشتری معتبر نیست.';

        return $exception;
    }

    public static function invalidYearMonth(string $value): self
    {
        $exception = new self(sprintf('فرمت سال و ماه نامعتبر است (%s)؛ قالب درست YYYYMM یا YYYY/MM است.', $value));
        $exception->userMessage = 'فرمت سال و ماه نامعتبر است.';

        return $exception;
    }

    public static function invalidIdentifier(string $label = 'شناسه'): self
    {
        $message = sprintf('%s نامعتبر است.', $label);
        $exception = new self($message);
        $exception->userMessage = $message;

        return $exception;
    }

    public static function missingOtp(): self
    {
        $exception = new self('رمز یکبارمصرف (otp) ارسال نشده است.');
        $exception->userMessage = 'رمز یکبارمصرف وارد نشده است.';

        return $exception;
    }
}
