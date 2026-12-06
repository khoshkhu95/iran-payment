<?php

namespace Taha20\IranPayment\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Taha20\IranPayment\Console\Support\ConfigFileEditor;

class ConfigFileEditorTest extends TestCase
{
    protected function fixture(): string
    {
        return <<<'PHP'
<?php

return [
    'default' => 'zarinpal',

    'gateways' => [
        'zarinpal' => [
            'driver' => 'ZarinpalGateway',
            'enabled' => true,
            'limits' => ['min' => 1000, 'max' => 2000],
        ],

        // درگاه آزمایشی — کامنت فارسی با نیم‌فاصله: می‌گیرد
        'fake' => [
            'driver' => 'FakeGateway',
            'enabled' => false,
            // فقط برای تست — بدون پرداخت واقعی
            'outcome' => env('FAKE_OUTCOME', 'success'),
        ],
    ],
];
PHP;
    }

    public function test_it_lists_gateway_names_in_file_order(): void
    {
        $editor = new ConfigFileEditor($this->fixture());

        $this->assertSame(['zarinpal', 'fake'], $editor->gatewayNames());
    }

    public function test_it_extracts_each_block_with_its_comments(): void
    {
        $blocks = (new ConfigFileEditor($this->fixture()))->gatewayBlocks();

        $this->assertArrayHasKey('zarinpal', $blocks);
        $this->assertStringContainsString("'limits' => ['min' => 1000, 'max' => 2000]", $blocks['zarinpal']);

        // کامنت‌های داخل بلوک باید با بلوک بیایند
        $this->assertStringContainsString('بدون پرداخت واقعی', $blocks['fake']);

        // اما کامنت‌های قبل از کلید جزو بلوک نیستند (وگرنه با کپی بلوک تکرار می‌شدند)
        $this->assertStringNotContainsString('کامنت فارسی', $blocks['fake']);
        $this->assertStringNotContainsString('zarinpal', $blocks['fake']);
    }

    public function test_appending_keeps_the_file_valid_and_preserves_existing_values(): void
    {
        $editor = new ConfigFileEditor($this->fixture());

        $blocks = ConfigFileEditor::fromFile($this->packageConfig())->gatewayBlocks();
        $missing = array_intersect_key($blocks, array_flip(['snapppay', 'tara']));

        $this->assertCount(2, $missing);

        $updated = $editor->appendGatewayBlocks($missing);

        // فایل باید همچنان PHP معتبر باشد
        token_get_all($updated, TOKEN_PARSE);

        $this->assertStringContainsString("'zarinpal' =>", $updated);
        $this->assertStringContainsString("'snapppay' =>", $updated);
        $this->assertStringContainsString("'tara' =>", $updated);

        // کامنت فارسی نباید نصف شود
        $this->assertStringContainsString('می‌گیرد', $updated);
        $this->assertStringContainsString('// درگاه آزمایشی', $updated);
    }

    public function test_appended_blocks_parse_into_a_usable_array(): void
    {
        $editor = new ConfigFileEditor($this->fixture());
        $blocks = ConfigFileEditor::fromFile($this->packageConfig())->gatewayBlocks();

        $updated = $editor->appendGatewayBlocks(array_intersect_key($blocks, array_flip(['digipay'])));

        $path = tempnam(sys_get_temp_dir(), 'ipcfg-');
        file_put_contents($path, $updated);

        /** @var array<string, mixed> $config */
        $config = include $path;

        @unlink($path);

        $this->assertSame('zarinpal', $config['default']);
        $this->assertArrayHasKey('zarinpal', $config['gateways']);
        $this->assertArrayHasKey('fake', $config['gateways']);
        $this->assertArrayHasKey('digipay', $config['gateways']);
        $this->assertSame('5', (string) $config['gateways']['digipay']['verify_type']);
    }

    public function test_append_is_a_noop_when_the_gateways_array_is_missing(): void
    {
        $editor = new ConfigFileEditor("<?php\n\nreturn ['default' => 'x'];\n");

        $this->assertSame($editor->text(), $editor->appendGatewayBlocks(['x' => "'x' => [];"]));
    }

    protected function packageConfig(): string
    {
        return dirname(__DIR__, 2).'/config/iran-payment.php';
    }
}
