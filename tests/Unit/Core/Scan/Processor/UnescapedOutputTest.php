<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\UnescapedOutput;
use PHPUnit\Framework\TestCase;

class UnescapedOutputTest extends TestCase
{
    public function testMetadata(): void
    {
        $processor = new UnescapedOutput();
        $this->assertSame('magento.template.unescaped-output', $processor->getIdentifier());
        $this->assertSame('phtml', $processor->getFileType());
        $this->assertNotEmpty($processor->getName());
        $this->assertNotEmpty($processor->getMessage());
        $this->assertStringContainsString('escapeHtml', $processor->getLongDescription());
    }

    /**
     * @dataProvider outputProvider
     */
    public function testOutput(string $template, int $expected): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_output_' . uniqid() . '.phtml';
        file_put_contents($file, "<?php /** @var \$block \\Magento\\Framework\\View\\Element\\Template */ ?>\n<div>\n$template\n</div>\n");

        $processor = new UnescapedOutput();
        ob_start();
        $processor->process(['phtml' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertSame($expected, $processor->getFoundCount(), $template);
        if ($expected > 0) {
            $this->assertSame('high', $report[0]['files'][0]['severity']);
            $this->assertSame(3, $report[0]['files'][0]['startLine']);
        }
    }

    public static function outputProvider(): array
    {
        return [
            'plain variable' => ['<?= $name ?>', 1],
            'getter on block' => ['<?= $block->getCustomerName() ?>', 1],
            'getter on view model' => ['<?= $viewModel->getUser()->getEmail() ?>', 1],
            'translation without escaping' => ['<?= __("Hello %1", $name) ?>', 1],
            'php echo form' => ['<?php echo $user->getPhone(); ?>', 1],
            'interpolated string' => ['<?= "Hello $name" ?>', 1],
            'escapeHtml' => ['<?= $escaper->escapeHtml($name) ?>', 0],
            'escapeHtmlAttr' => ['<a title="<?= $escaper->escapeHtmlAttr($title) ?>">', 0],
            'escapeUrl' => ['<a href="<?= $escaper->escapeUrl($block->getUrl("x")) ?>">', 0],
            'deprecated block escaper' => ['<?= $block->escapeHtml($name) ?>', 0],
            'escaped translation' => ['<?= $escaper->escapeHtml(__("Hello")) ?>', 0],
            'noEscape annotation' => ['<?= /* @noEscape */ $block->getPrice() ?>', 0],
            'child html' => ['<?= $block->getChildHtml("actions") ?>', 0],
            'html getter' => ['<?= $block->getPriceHtml($product) ?>', 0],
            'secure renderer' => ['<?= $secureRenderer->renderTag("script", [], $js, false) ?>', 0],
            'int cast' => ['<?= (int) $block->getQty() ?>', 0],
            'count' => ['<?= count($items) ?>', 0],
            'string literal' => ["<?= 'static' ?>", 0],
            'number' => ['<?= 42 ?>', 0],
            'php block without echo' => ['<?php $name = $block->getName(); ?>', 0],
        ];
    }

    /**
     * @dataProvider translationProvider
     */
    public function testTranslationOfALiteralIsLowSeverity(string $template, string $expectedSeverity): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_output_' . uniqid() . '.phtml';
        file_put_contents($file, $template . "\n");

        $processor = new UnescapedOutput();
        ob_start();
        $processor->process(['phtml' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertSame($expectedSeverity, $report[0]['files'][0]['severity']);
    }

    public static function translationProvider(): array
    {
        return [
            'literal' => ["<?= __('Save') ?>", 'low'],
            'literal with escaped quote' => ["<?= __('Brevo\\'s options') ?>", 'low'],
            'with an argument' => ['<?= __("Hello %1", $name) ?>', 'high'],
            'interpolated' => ['<?= __("Hello $name") ?>', 'high'],
        ];
    }

    public function testReportsEachOutputWithItsLine(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_output_' . uniqid() . '.phtml';
        file_put_contents($file, "<p><?= \$a ?></p>\n<p><?= \$escaper->escapeHtml(\$b) ?></p>\n\n<p><?= \$c ?></p>\n");

        $processor = new UnescapedOutput();
        ob_start();
        $processor->process(['phtml' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertSame(2, $processor->getFoundCount());
        $this->assertSame([1, 4], array_column($report[0]['files'], 'startLine'));
        $this->assertStringContainsString('"$a"', $report[0]['files'][0]['message']);
    }
}
