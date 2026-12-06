<?php

namespace Taha20\IranPayment\Console;

use Illuminate\Console\Command;
use Throwable;
use Taha20\IranPayment\Console\Support\ConfigFileEditor;

/**
 * به‌روزرسانی نصب موجود بعد از آپدیت پکیج.
 *
 *   php artisan iran-payment:update
 *
 * چرا لازم است؟ فایل `config/iran-payment.php` و ویوهایی که با
 * `iran-payment:install` منتشر می‌شوند، از آن لحظه «مال پروژهٔ شما» هستند و
 * آپدیت پکیج آن‌ها را عوض نمی‌کند. نتیجه: درگاه‌های جدید (مثل اسنپ‌پی،
 * دیجی‌پی و تارا) در پنل تنظیمات دیده نمی‌شوند و فرم قدیمی می‌ماند.
 *
 * این دستور:
 *   - درگاه‌های جدید پکیج را (با کامنت‌های خودشان) به فایل config اضافه می‌کند
 *   - ویوهای منتشرشده را با نسخهٔ جدید جایگزین می‌کند (با بکاپ)
 *   - کش config و ویو را پاک می‌کند
 */
class UpdateCommand extends Command
{
    protected $signature = 'iran-payment:update
                            {--write : درگاه‌های جدید را به فایل config منتشرشده اضافه کن}
                            {--views : ویوهای منتشرشده را با نسخهٔ جدید پکیج جایگزین کن}
                            {--path= : مسیر فایل config (پیش‌فرض: config_path)}';

    protected $description = 'همگام‌سازی config و ویوهای منتشرشده با نسخهٔ جدید پکیج';

    public function handle(): int
    {
        $this->components->info('بررسی به‌روزرسانی درگاه‌های پرداخت');

        $path = (string) ($this->option('path') ?: config_path('iran-payment.php'));

        $this->syncConfig($path);
        $this->syncViews();

        $this->newLine();
        $this->clearCaches();

        return self::SUCCESS;
    }

    /**
     * افزودن درگاه‌های جدید پکیج به فایل config پروژه.
     */
    protected function syncConfig(string $path): void
    {
        if (! is_file($path)) {
            $this->components->info(
                'فایل config منتشر نشده است؛ تنظیمات مستقیم از پکیج خوانده می‌شود و درگاه‌های جدید خودکار نمایش داده می‌شوند.'
            );

            return;
        }

        try {
            $project = ConfigFileEditor::fromFile($path);
            $package = ConfigFileEditor::fromFile($this->packageConfigPath());
        } catch (Throwable $e) {
            $this->components->error('خواندن فایل config ممکن نشد: '.$e->getMessage());

            return;
        }

        $missing = array_diff_key($package->gatewayBlocks(), $project->gatewayBlocks());

        if ($missing === []) {
            $this->components->info('همهٔ درگاه‌های پکیج در فایل config شما هست.');

            return;
        }

        $names = implode('، ', array_keys($missing));

        $this->components->warn('این درگاه‌ها در فایل config شما نیستند: '.$names);
        $this->line('  <fg=gray>تا نسخهٔ جدید پکیج آن‌ها را در زمان اجرا اضافه می‌کند (غیرفعال، تا خودتان فعالشان کنید).</>');

        if (! $this->option('write')) {
            $this->line('  <fg=gray>برای اضافه‌کردن دائمی به فایل config:</> <fg=yellow>php artisan iran-payment:update --write</>');

            return;
        }

        $backup = $path.'.bak';

        if (! @copy($path, $backup)) {
            $this->components->error('ساخت نسخهٔ پشتیبان ممکن نشد؛ فایل دست‌نخورده ماند.');

            return;
        }

        $updated = $project->appendGatewayBlocks($missing);

        if (! $this->writeAndValidate($path, $updated, array_keys($missing))) {
            @copy($backup, $path);
            $this->components->error('نوشتن فایل config ناموفق بود؛ نسخهٔ قبلی بازگردانده شد.');

            return;
        }

        $this->components->info(sprintf('درگاه‌های %s به config اضافه شدند. پشتیبان: %s', $names, $backup));
    }

    /**
     * نوشتن فایل و اطمینان از اینکه نتیجه هم معتبر است و هم درگاه‌ها را دارد.
     *
     * @param  array<int, string>  $expected
     */
    protected function writeAndValidate(string $path, string $contents, array $expected): bool
    {
        if (@file_put_contents($path, $contents) === false) {
            return false;
        }

        clearstatcache(true, $path);

        try {
            token_get_all($contents, TOKEN_PARSE);
            $data = include $path;
        } catch (Throwable) {
            return false;
        }

        if (! is_array($data) || ! is_array($data['gateways'] ?? null)) {
            return false;
        }

        foreach ($expected as $name) {
            if (! array_key_exists($name, $data['gateways'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * جایگزینی ویوهای منتشرشدهٔ قدیمی با نسخهٔ پکیج.
     */
    protected function syncViews(): void
    {
        $published = resource_path('views/vendor/iran-payment');

        if (! is_dir($published)) {
            return;
        }

        $stale = $this->publishedViewsAreStale($published);

        if (! $stale) {
            $this->components->info('ویوهای منتشرشده به‌روز هستند.');

            return;
        }

        $this->components->warn('ویوهای منتشرشده قدیمی‌اند و نسخهٔ پکیج را می‌پوشانند (مثلاً تب‌های فرم تنظیمات).');

        if (! $this->option('views')) {
            $this->line('  <fg=gray>برای جایگزینی با نسخهٔ جدید (همراه با بکاپ):</> <fg=yellow>php artisan iran-payment:update --views</>');

            return;
        }

        $backup = $published.'.bak-'.date('YmdHis');

        if (! @rename($published, $backup)) {
            $this->components->error('ساخت بکاپ ویوها ممکن نشد؛ چیزی تغییر نکرد.');

            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'iran-payment-views',
            '--force' => true,
        ]);

        $this->components->info('ویوها به‌روز شدند. نسخهٔ قبلی: '.$backup);
    }

    /**
     * آیا دست‌کم یکی از ویوهای منتشرشده با نسخهٔ پکیج فرق دارد؟
     */
    protected function publishedViewsAreStale(string $published): bool
    {
        $files = [
            'components/iran-payment-settings.blade.php',
            'components/iran-payment.blade.php',
            'result.blade.php',
            'redirect.blade.php',
        ];

        foreach ($files as $file) {
            $projectFile = $published.'/'.$file;
            $packageFile = $this->packagePath('resources/views/'.$file);

            if (! is_file($projectFile)) {
                continue;
            }

            if (! is_file($packageFile) || hash_file('sha256', $projectFile) !== hash_file('sha256', $packageFile)) {
                return true;
            }
        }

        return false;
    }

    protected function clearCaches(): void
    {
        try {
            $this->callSilently('config:clear');
            $this->callSilently('view:clear');
        } catch (Throwable) {
            // در محیط‌هایی که پوشهٔ کش وجود ندارد، مهم نیست
        }

        $this->components->info('کش config و ویو پاک شد.');
    }

    protected function packageConfigPath(): string
    {
        return $this->packagePath('config/iran-payment.php');
    }

    protected function packagePath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }
}
