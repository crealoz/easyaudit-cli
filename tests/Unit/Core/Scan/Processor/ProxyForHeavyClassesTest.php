<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\ProxyForHeavyClasses;
use PHPUnit\Framework\TestCase;

class ProxyForHeavyClassesTest extends TestCase
{
    private ProxyForHeavyClasses $processor;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->processor = new ProxyForHeavyClasses();
        $this->fixturesPath = dirname(__DIR__, 4) . '/fixtures/ProxyForHeavyClasses';
    }

    public function testGetIdentifierReturnsCorrectId(): void
    {
        $this->assertEquals('noProxyUsedForHeavyClasses', $this->processor->getIdentifier());
    }

    public function testGetFileTypeReturnsPhp(): void
    {
        $this->assertEquals('php', $this->processor->getFileType());
    }

    public function testGetNameReturnsDescription(): void
    {
        $this->assertEquals('Proxy for Heavy Classes', $this->processor->getName());
    }

    public function testGetMessageContainsProxy(): void
    {
        $this->assertStringContainsString('prox', strtolower($this->processor->getMessage()));
    }

    public function testGetLongDescriptionExplainsProblem(): void
    {
        $description = $this->processor->getLongDescription();
        $this->assertStringContainsString('heavy', strtolower($description));
        $this->assertStringContainsString('proxy', strtolower($description));
    }

    public function testProcessDetectsMissingProxyForSession(): void
    {
        // Use temp files because processor skips /tests/ directory
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Vendor\Module\Model;

use Magento\Customer\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;

class Customer
{
    public function __construct(
        private Session $customerSession,
        private ScopeConfigInterface $scopeConfig
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/Customer.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        // Should detect Session without proxy
        $this->assertGreaterThan(0, $this->processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessIgnoresGoodProxyConfiguration(): void
    {
        // Use temp files because processor skips /tests/ directory
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Vendor\Module\Model;

use Magento\Customer\Model\Session;

class Customer
{
    public function __construct(
        private Session $customerSession
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/Customer.php';
        file_put_contents($phpFile, $phpContent);

        // di.xml with proxy configuration, argument name without "$" as Magento expects
        $diContent = <<<'XML'
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <type name="Vendor\Module\Model\Customer">
        <arguments>
            <argument name="customerSession" xsi:type="object">Magento\Customer\Model\Session\Proxy</argument>
        </arguments>
    </type>
</config>
XML;
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Good configuration has proxy configured
        $this->assertEquals(0, $processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessDetectsSessionClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Customer\Model\Session;

class TestClass
{
    public function __construct(
        private Session $customerSession
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/TestClass.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect Session without proxy');

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessDetectsCollectionClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class TestClass
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/TestClass.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Collections should NOT be flagged here — they need Factory, not Proxy (handled by SpecificClassInjection)
        $this->assertEquals(0, $processor->getFoundCount(), 'Collections should not be flagged for proxy');

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessIgnoresFactory(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        // Factory suffix should be ignored
        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

class TestClass
{
    public function __construct(
        private CollectionFactory $productCollectionFactory
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/TestClass.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Factories should not be flagged
        $this->assertEquals(0, $processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testGetReportReturnsCorrectFormat(): void
    {
        // Use temp files because processor skips /tests/ directory
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Vendor\Module\Model;

use Magento\Customer\Model\Session;

class Customer
{
    public function __construct(
        private Session $customerSession
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/Customer.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertIsArray($report);
        if (!empty($report)) {
            $firstRule = $report[0];
            $this->assertArrayHasKey('ruleId', $firstRule);
            $this->assertArrayHasKey('name', $firstRule);
            $this->assertArrayHasKey('shortDescription', $firstRule);
            $this->assertArrayHasKey('longDescription', $firstRule);
            $this->assertArrayHasKey('files', $firstRule);
            $this->assertEquals('noProxyUsedForHeavyClasses', $firstRule['ruleId']);
        }

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessSkipsTestFiles(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/Test/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Test;

use Magento\Customer\Model\Session;

class TestHelper
{
    public function __construct(private Session $session) {}
}
PHP;
        $phpFile = $tempDir . '/Test/TestHelper.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/Test/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/Test/etc');
        rmdir($tempDir . '/Test');
        rmdir($tempDir);
    }

    public function testProcessWithNoDiFiles(): void
    {
        $files = ['php' => ['/some/file.php']];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        // Should gracefully handle missing di files
        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessWithEmptyFilesArray(): void
    {
        $files = ['php' => [], 'di' => []];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessIgnoresInterfaceSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        // Interface suffix should be ignored even if it contains "Session"
        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Customer\Model\SessionInterface;

class TestClass
{
    public function __construct(
        private SessionInterface $customerSession
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/TestClass.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Interface should not be flagged');

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessDetectsMultipleHeavyDependencies(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        // Class with two heavy dependencies (both Session types)
        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Customer\Model\Session;
use Magento\Checkout\Model\Session as CheckoutSession;

class TestClass
{
    public function __construct(
        private Session $customerSession,
        private CheckoutSession $checkoutSession
    ) {
    }
}
PHP;
        $phpFile = $tempDir . '/TestClass.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        // Both Session classes should be detected
        $this->assertGreaterThanOrEqual(2, $processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public function testProcessSkipsControllerFiles(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Test\Module\Controller\Index;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Customer\Model\Session;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private Session $customerSession
    ) {
    }

    public function execute()
    {
        return $this->customerSession->getCustomerId();
    }
}
PHP;
        $phpFile = $tempDir . '/Index.php';
        file_put_contents($phpFile, $phpContent);

        $diContent = '<?xml version="1.0"?><config></config>';
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, $diContent);

        $processor = new ProxyForHeavyClasses();
        $files = [
            'php' => [$phpFile],
            'di' => [$diFile],
        ];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Controllers should not be flagged for missing proxy');

        unlink($phpFile);
        unlink($diFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    /**
     * @dataProvider cronJobProvider
     */
    public function testProcessCronJobClasses(string $crontabInstance, int $expectedCount): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpContent = <<<'PHP'
<?php
namespace Vendor\Module\Cron;

use Magento\Customer\Model\Session;

class Cleanup
{
    public function __construct(
        private Session $customerSession
    ) {
    }

    public function execute(): void
    {
    }
}
PHP;
        $phpFile = $tempDir . '/Cleanup.php';
        file_put_contents($phpFile, $phpContent);

        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, '<?xml version="1.0"?><config></config>');

        $crontabFile = $tempDir . '/etc/crontab.xml';
        file_put_contents(
            $crontabFile,
            '<?xml version="1.0"?><config><group id="default">'
            . '<job name="vendor_cleanup" instance="' . $crontabInstance . '" method="execute">'
            . '<schedule>0 * * * *</schedule></job></group></config>'
        );

        $processor = new ProxyForHeavyClasses();

        ob_start();
        $processor->process(['php' => [$phpFile], 'di' => [$diFile], 'xml' => [$crontabFile]]);
        ob_end_clean();

        $this->assertEquals($expectedCount, $processor->getFoundCount());

        unlink($phpFile);
        unlink($diFile);
        unlink($crontabFile);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    public static function cronJobProvider(): array
    {
        return [
            'declared as cron job' => ['Vendor\Module\Cron\Cleanup', 0],
            'declared with leading backslash' => ['\\Vendor\Module\Cron\Cleanup', 0],
            'another class is the cron job' => ['Vendor\Module\Cron\Other', 1],
        ];
    }

    public function testProcessSkipsControllerExtendingIntermediateClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $abstractFile = $tempDir . '/AbstractController.php';
        file_put_contents($abstractFile, <<<'PHP'
<?php
namespace Vendor\Indirect\Controller\Item;

abstract class AbstractController extends \Magento\Framework\App\Action\Action
{
}
PHP);

        $controllerFile = $tempDir . '/Download.php';
        file_put_contents($controllerFile, <<<'PHP'
<?php
namespace Vendor\Indirect\Controller\Item;

class Download extends AbstractController
{
    public function __construct(
        \Magento\Framework\App\Action\Context $context,
        private \Magento\Customer\Model\Session $customerSession
    ) {
        parent::__construct($context);
    }
}
PHP);

        // Same shape, but the parent is not a controller: still reported
        $serviceParentFile = $tempDir . '/AbstractService.php';
        file_put_contents($serviceParentFile, <<<'PHP'
<?php
namespace Vendor\Indirect\Model;

abstract class AbstractService extends \Magento\Framework\DataObject
{
}
PHP);
        $serviceFile = $tempDir . '/Service.php';
        file_put_contents($serviceFile, <<<'PHP'
<?php
namespace Vendor\Indirect\Model;

class Service extends AbstractService
{
    public function __construct(
        private \Magento\Customer\Model\Session $customerSession
    ) {
    }
}
PHP);

        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, '<?xml version="1.0"?><config></config>');

        $processor = new ProxyForHeavyClasses();

        ob_start();
        $processor->process([
            'php' => [$abstractFile, $controllerFile, $serviceParentFile, $serviceFile],
            'di' => [$diFile],
        ]);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(1, $processor->getFoundCount());
        $this->assertStringContainsString('Service.php', $report[0]['files'][0]['file']);

        array_map('unlink', [$abstractFile, $controllerFile, $serviceParentFile, $serviceFile, $diFile]);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);
    }

    /**
     * @dataProvider defaultHandleProvider
     */
    public function testClassReferencedFromDefaultHandleIsFlaggedAsEveryPage(string $layoutBody, bool $expected): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_proxy_test_' . uniqid();
        mkdir($tempDir . '/etc', 0777, true);

        $phpFile = $tempDir . '/Header.php';
        file_put_contents($phpFile, <<<'PHP'
<?php
namespace Vendor\EveryPage\ViewModel;

use Magento\Customer\Model\Session;

class Header
{
    public function __construct(
        private Session $customerSession
    ) {
    }
}
PHP);
        $diFile = $tempDir . '/etc/di.xml';
        file_put_contents($diFile, '<?xml version="1.0"?><config></config>');
        $layoutFile = $tempDir . '/default.xml';
        file_put_contents(
            $layoutFile,
            '<?xml version="1.0"?><page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><body>'
            . $layoutBody . '</body></page>'
        );

        $processor = new ProxyForHeavyClasses();
        ob_start();
        $processor->process(['php' => [$phpFile], 'di' => [$diFile], 'xml' => [$layoutFile]]);
        $report = $processor->getReport();
        ob_end_clean();
        array_map('unlink', [$phpFile, $diFile, $layoutFile]);
        rmdir($tempDir . '/etc');
        rmdir($tempDir);

        $entry = $report[0]['files'][0];
        $this->assertSame($expected, $entry['metadata']['everyPage']);
        $this->assertSame($expected, str_contains($entry['message'], 'every page'));
    }

    public static function defaultHandleProvider(): array
    {
        $viewModel = 'Vendor\EveryPage\ViewModel\Header';
        return [
            'ViewModel argument of a block' => [
                '<block name="h" class="Magento\Framework\View\Element\Template"><arguments>'
                . '<argument name="view_model" xsi:type="object">' . $viewModel . '</argument></arguments></block>',
                true,
            ],
            'block class' => ['<block name="h" class="' . $viewModel . '"/>', true],
            'not referenced' => ['<block name="h" class="Vendor\EveryPage\Block\Other"/>', false],
        ];
    }

    public function testGetReportEmptyWhenNoIssues(): void
    {
        $processor = new ProxyForHeavyClasses();
        $report = $processor->getReport();
        $this->assertIsArray($report);
        $this->assertEmpty($report);
    }
}
