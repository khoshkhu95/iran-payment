<?php

namespace Taha20\IranPayment\Console\Support;

/**
 * خواندن و ویرایش «متنی» فایل config پروژه.
 *
 * چرا متنی و نه آرایه‌ای؟ چون فایل config پروژه پر از کامنت و env() است؛
 * اگر آن را به آرایه تبدیل و دوباره بنویسیم، همهٔ توضیح‌ها و env()ها از بین
 * می‌روند. این کلاس فقط با توکن‌های PHP کار می‌کند و بلوک هر درگاه را
 * عیناً (با کامنت‌هایش) از فایل پکیج برمی‌دارد و به فایل پروژه اضافه می‌کند.
 */
final class ConfigFileEditor
{
    private string $text;

    /** @var array<int, array{0: int, 1: string, 2: int}|string> */
    private array $tokens = [];

    /** @var array<int, int> اندیس توکن => آفست بایت در متن اصلی */
    private array $offsets = [];

    private int $prefix = 0;

    public function __construct(string $text)
    {
        $this->text = $text;

        $prefix = "<?php\n";
        $this->prefix = strlen($prefix);

        $this->tokens = token_get_all($prefix.$text);

        $offset = 0;

        foreach ($this->tokens as $index => $token) {
            $this->offsets[$index] = $offset;
            $offset += is_array($token) ? strlen($token[1]) : strlen($token);
        }
    }

    public static function fromFile(string $path): self
    {
        return new self((string) file_get_contents($path));
    }

    public function text(): string
    {
        return $this->text;
    }

    /**
     * نام درگاه‌های موجود در آرایهٔ gateways، به همان ترتیبی که در فایل‌اند.
     *
     * @return array<int, string>
     */
    public function gatewayNames(): array
    {
        return array_keys($this->gatewayBlocks());
    }

    /**
     * متن خام بلوک هر درگاه (از ابتدای خط تا انتهای مقدارش).
     *
     * @return array<string, string>
     */
    public function gatewayBlocks(): array
    {
        $range = $this->gatewaysRange();

        if ($range === null) {
            return [];
        }

        [$open, $close] = $range;
        $blocks = [];

        for ($i = $open + 1; $i < $close; $i++) {
            $token = $this->tokens[$i];

            if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $arrow = $this->nextMeaningful($i + 1);

            if ($arrow === null || ! is_array($this->tokens[$arrow]) || $this->tokens[$arrow][0] !== T_DOUBLE_ARROW) {
                continue;
            }

            $valueStart = $this->nextMeaningful($arrow + 1);

            if ($valueStart === null) {
                continue;
            }

            $valueEnd = $this->tokens[$valueStart] === '['
                ? $this->matchingBracket($valueStart)
                : $this->valueEnd($valueStart);

            if ($valueEnd === null) {
                continue;
            }

            $name = trim($token[1], "'\"");
            $start = $this->lineStart($this->offsetOf($i));
            $end = $this->offsetOf($valueEnd) + 1;

            $blocks[$name] = substr($this->text, $start, $end - $start);
            $i = $valueEnd;
        }

        return $blocks;
    }

    /**
     * افزودن بلوک‌های جدید به انتهای آرایهٔ gateways.
     *
     * @param  array<string, string>  $blocks  نام => متن بلوک (خروجی gatewayBlocks)
     */
    public function appendGatewayBlocks(array $blocks): string
    {
        $range = $this->gatewaysRange();

        if ($range === null || $blocks === []) {
            return $this->text;
        }

        [, $close] = $range;

        $closeOffset = $this->offsetOf($close);
        $closeLineStart = $this->lineStart($closeOffset);
        $indent = $this->detectIndent();

        $head = substr($this->text, 0, $closeLineStart);
        $trimmedHead = rtrim($head);

        // اگر آخرین عضو آرایه کاما نداشت، اضافه‌اش می‌کنیم
        if ($trimmedHead !== '' && ! str_ends_with($trimmedHead, ',') && ! str_ends_with($trimmedHead, '[')) {
            $trimmedHead .= ',';
        }

        $insert = '';

        foreach ($blocks as $name => $block) {
            $block = rtrim($this->reindent($block, $indent));

            if (! str_ends_with($block, ',')) {
                $block .= ',';
            }

            $insert .= $block."\n";
        }

        return $trimmedHead."\n".$insert.substr($this->text, $closeLineStart);
    }

    /*
    |--------------------------------------------------------------------------
    | پیمایش توکن‌ها
    |--------------------------------------------------------------------------
    */

    /**
     * موقعیت توکن‌های `[` و `]` آرایهٔ gateways.
     *
     * @return array{0: int, 1: int}|null
     */
    private function gatewaysRange(): ?array
    {
        $count = count($this->tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $this->tokens[$i];

            if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            if (trim($token[1], "'\"") !== 'gateways') {
                continue;
            }

            $arrow = $this->nextMeaningful($i + 1);

            if ($arrow === null || ! is_array($this->tokens[$arrow]) || $this->tokens[$arrow][0] !== T_DOUBLE_ARROW) {
                continue;
            }

            $open = $this->nextMeaningful($arrow + 1);

            if ($open === null || $this->tokens[$open] !== '[') {
                continue;
            }

            $close = $this->matchingBracket($open);

            return $close === null ? null : [$open, $close];
        }

        return null;
    }

    private function nextMeaningful(int $index): ?int
    {
        $count = count($this->tokens);

        for ($i = $index; $i < $count; $i++) {
            $token = $this->tokens[$i];

            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    private function matchingBracket(int $open): ?int
    {
        $depth = 0;
        $count = count($this->tokens);

        for ($i = $open; $i < $count; $i++) {
            $token = $this->tokens[$i];

            if ($token === '[') {
                $depth++;
            } elseif ($token === ']') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * آخرین توکن مقدار یک کلید (برای مقادیر غیرآرایه‌ای مثل رشته یا env(...)).
     */
    private function valueEnd(int $start): ?int
    {
        $depth = 0;
        $count = count($this->tokens);

        for ($i = $start; $i < $count; $i++) {
            $token = $this->tokens[$i];

            if (in_array($token, ['[', '(', '{'], true)) {
                $depth++;
            } elseif (in_array($token, [']', ')', '}'], true)) {
                if ($depth === 0) {
                    return $i - 1;
                }

                $depth--;
            } elseif ($token === ',' && $depth === 0) {
                return $i - 1;
            }
        }

        return null;
    }

    private function offsetOf(int $index): int
    {
        return max(0, $this->offsets[$index] - $this->prefix);
    }

    private function lineStart(int $offset): int
    {
        $before = substr($this->text, 0, $offset);
        $position = strrpos($before, "\n");

        return $position === false ? 0 : $position + 1;
    }

    /**
     * تودرتوی موجود در فایل پروژه (مثلاً هشت فاصله).
     */
    private function detectIndent(): string
    {
        $range = $this->gatewaysRange();

        if ($range === null) {
            return '        ';
        }

        [$open] = $range;
        $next = $this->nextMeaningful($open + 1);

        if ($next === null) {
            return '        ';
        }

        $lineStart = $this->lineStart($this->offsetOf($next));
        $indent = substr($this->text, $lineStart, $this->offsetOf($next) - $lineStart);

        return $indent === '' ? '        ' : $indent;
    }

    /**
     * جابه‌جایی تودرتوی یک بلوک از فایل پکیج به تودرتوی فایل پروژه.
     */
    private function reindent(string $block, string $indent): string
    {
        // عمداً از \R استفاده نمی‌کنیم: در حالت غیر UTF-8، بایت ۰x85 داخل
        // حروف فارسی را هم «خط جدید» می‌بیند و متن را نصف می‌کند.
        $lines = preg_split('/\r\n|\n|\r/', $block) ?: [];
        $first = $lines[0] ?? '';
        $from = substr($first, 0, strlen($first) - strlen(ltrim($first)));

        if ($from === '') {
            return $block;
        }

        foreach ($lines as $index => $line) {
            if (str_starts_with($line, $from)) {
                $lines[$index] = $indent.substr($line, strlen($from));
            }
        }

        return implode("\n", $lines);
    }
}
