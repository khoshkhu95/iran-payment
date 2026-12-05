<?php

namespace Taha20\IranPayment\Support;

/**
 * تبدیل ارقام لاتین به ارقام فارسی برای نمایش در رابط کاربری.
 */
final class Persian
{
    private const MAP = [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
    ];

    public static function digits(?string $value): string
    {
        return strtr((string) $value, self::MAP);
    }

    /**
     * برعکس digits(): تبدیل ارقام فارسی/عربی به لاتین.
     *
     * برای خواندن مقادیری که کاربر در فرم تنظیمات تایپ می‌کند لازم است؛
     * مثلاً «۱۲٪» باید به «12%» تبدیل شود تا بتوان آن را پردازش کرد.
     */
    public static function latin(?string $value): string
    {
        return strtr((string) $value, array_flip(self::MAP) + [
            '٠' => '0',
            '١' => '1',
            '٢' => '2',
            '٣' => '3',
            '٤' => '4',
            '٥' => '5',
            '٦' => '6',
            '٧' => '7',
            '٨' => '8',
            '٩' => '9',
            '٫' => '.',
            '٬' => ',',
        ]);
    }
}
