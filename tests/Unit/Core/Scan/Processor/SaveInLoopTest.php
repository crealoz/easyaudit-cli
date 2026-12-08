<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\CollectionInLoop;
use EasyAudit\Core\Scan\Processor\SaveInLoop;
use PHPUnit\Framework\TestCase;

class SaveInLoopTest extends TestCase
{
    private const SAVE_IN_LOOP = <<<'PHP'
<?php
namespace Vendor\Module\Controller\Cart;

class Update
{
    public function execute()
    {
        foreach ($this->cart->getItems() as $item) {
            $product = $item->getProduct();
            $product->setData('flag', 1);
            $this->productRepository->save($product);
        }
    }
}
PHP;

    public function testMetadata(): void
    {
        $processor = new SaveInLoop();
        $this->assertSame('magento.performance.save-in-loop', $processor->getIdentifier());
        $this->assertSame('php', $processor->getFileType());
        $this->assertNotEmpty($processor->getName());
        $this->assertNotEmpty($processor->getMessage());
        $this->assertStringContainsString('save()', $processor->getLongDescription());
    }

    /**
     * @dataProvider scopeProvider
     */
    public function testReportsSavesInLoopsOfStorefrontControllersOnly(string $directory, string $content, int $expected): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_save_' . uniqid() . '/' . $directory;
        mkdir($tempDir, 0777, true);
        $file = $tempDir . '/Update.php';
        file_put_contents($file, $content);

        $processor = new SaveInLoop();
        ob_start();
        $processor->process(['php' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertSame($expected, $processor->getFoundCount());
        if ($expected > 0) {
            $this->assertSame(11, $report[0]['files'][0]['startLine']);
            $this->assertStringContainsString('storefront controller', $report[0]['files'][0]['message']);
        }
    }

    public static function scopeProvider(): array
    {
        return [
            'storefront controller' => ['Controller/Cart', self::SAVE_IN_LOOP, 1],
            'admin controller' => ['Controller/Adminhtml/Cart', self::SAVE_IN_LOOP, 0],
            'model' => ['Model', self::SAVE_IN_LOOP, 0],
            'save outside the loop' => [
                'Controller/Cart',
                "<?php\nclass Update\n{\n    public function execute()\n    {\n        foreach (\$items as \$item) {\n"
                . "            \$item->setData('flag', 1);\n        }\n        \$this->repository->save(\$entity);\n    }\n}\n",
                0,
            ],
        ];
    }

    public function testCollectionInLoopIsUnchanged(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_save_' . uniqid() . '.php';
        file_put_contents($file, self::SAVE_IN_LOOP);

        $processor = new CollectionInLoop();
        ob_start();
        $processor->process(['php' => [$file]]);
        ob_end_clean();
        unlink($file);

        // A save in a loop is not a load in a loop
        $this->assertSame(0, $processor->getFoundCount());
        $this->assertSame('magento.performance.collection-in-loop', $processor->getIdentifier());
    }
}
