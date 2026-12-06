<?php

namespace Taha20\IranPayment\Tests\Feature;

use Taha20\IranPayment\Console\Support\ConfigFileEditor;
use Taha20\IranPayment\Tests\TestCase;

/**
 * دستور `iran-payment:update` — همان چیزی که بعد از آپدیت پکیج اجرا می‌شود.
 */
class UpdateCommandTest extends TestCase
{
    /** @var array<int, string> */
    protected array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
            @unlink($file.'.bak');
        }

        parent::tearDown();
    }

    public function test_it_reports_missing_gateways_without_changing_the_file(): void
    {
        $path = $this->oldPublishedConfig();
        $before = (string) file_get_contents($path);

        $this->artisan('iran-payment:update', ['--path' => $path])
            ->expectsOutputToContain('snapppay')
            ->expectsOutputToContain('--write')
            ->assertExitCode(0);

        $this->assertSame($before, (string) file_get_contents($path));
        $this->assertFileDoesNotExist($path.'.bak');
    }

    public function test_write_appends_the_new_gateways_and_keeps_a_backup(): void
    {
        $path = $this->oldPublishedConfig();

        $this->artisan('iran-payment:update', ['--path' => $path, '--write' => true])
            ->assertExitCode(0);

        $this->assertFileExists($path.'.bak');

        /** @var array<string, mixed> $config */
        $config = include $path;

        $this->assertArrayHasKey('snapppay', $config['gateways']);
        $this->assertArrayHasKey('digipay', $config['gateways']);
        $this->assertArrayHasKey('tara', $config['gateways']);

        // مقادیر قبلی دست‌نخورده می‌مانند
        $this->assertSame('زرین‌پال', $config['gateways']['zarinpal']['title']);
        $this->assertSame('zarinpal', $config['default']);

        // و بلوک‌های تکراری اضافه نمی‌شوند
        $names = (new ConfigFileEditor((string) file_get_contents($path)))->gatewayNames();
        $this->assertSame(count($names), count(array_unique($names)));
    }

    public function test_it_says_everything_is_in_sync_on_the_second_run(): void
    {
        $path = $this->oldPublishedConfig();

        $this->artisan('iran-payment:update', ['--path' => $path, '--write' => true])->assertExitCode(0);

        $this->artisan('iran-payment:update', ['--path' => $path])
            ->expectsOutputToContain('همهٔ درگاه‌های پکیج')
            ->assertExitCode(0);
    }

    public function test_a_project_without_a_published_config_is_fine(): void
    {
        $this->artisan('iran-payment:update', ['--path' => sys_get_temp_dir().'/iran-payment-missing-'.uniqid().'.php'])
            ->expectsOutputToContain('منتشر نشده')
            ->assertExitCode(0);
    }

    /**
     * یک فایل config شبیه نسخهٔ ۱.۲.۱ می‌سازد (بدون سه درگاه جدید).
     */
    protected function oldPublishedConfig(): string
    {
        $text = (string) file_get_contents(dirname(__DIR__, 2).'/config/iran-payment.php');
        $blocks = (new ConfigFileEditor($text))->gatewayBlocks();

        foreach (['snapppay', 'digipay', 'tara'] as $name) {
            $block = $blocks[$name];
            $position = strpos($text, $block);

            $this->assertNotFalse($position, "بلوک {$name} در config پکیج پیدا نشد.");

            // بلوک + کامای بعدش حذف می‌شود
            $text = substr($text, 0, $position).substr($text, $position + strlen($block) + 1);
        }

        $path = tempnam(sys_get_temp_dir(), 'ipst-cfg-');
        file_put_contents($path, $text);

        $this->tempFiles[] = $path;

        return $path;
    }
}
