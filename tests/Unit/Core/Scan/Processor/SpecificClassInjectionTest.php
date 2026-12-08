<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\SpecificClassInjection;
use PHPUnit\Framework\TestCase;

class SpecificClassInjectionTest extends TestCase
{
    private SpecificClassInjection $processor;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->processor = new SpecificClassInjection();
        $this->fixturesPath = dirname(__DIR__, 4) . '/fixtures/SpecificClassInjection';
    }

    public function testGetIdentifierReturnsCorrectId(): void
    {
        $this->assertEquals('specificClassInjection', $this->processor->getIdentifier());
    }

    public function testGetFileTypeReturnsPhp(): void
    {
        $this->assertEquals('php', $this->processor->getFileType());
    }

    public function testGetNameReturnsDescription(): void
    {
        $this->assertEquals('Specific Class Injection', $this->processor->getName());
    }

    public function testGetMessageContainsInjection(): void
    {
        $this->assertStringContainsString('injection', strtolower($this->processor->getMessage()));
    }

    public function testGetLongDescriptionExplainsProblem(): void
    {
        $description = $this->processor->getLongDescription();
        $this->assertStringContainsString('interface', strtolower($description));
        $this->assertStringContainsString('factori', strtolower($description)); // factories
    }

    public function testProcessDetectsCollectionWithoutFactory(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class ProductLoader
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductLoader.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect Collection without Factory');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsRepositoryWithoutInterface(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ProductRepository;

class ProductService
{
    public function __construct(
        private ProductRepository $productRepository
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect Repository without Interface');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresInterface(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Api\ProductRepositoryInterface;

class ProductService
{
    public function __construct(
        private ProductRepositoryInterface $productRepository
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should not flag Interface injection');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresFactory(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

class ProductLoader
{
    public function __construct(
        private CollectionFactory $productCollectionFactory
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductLoader.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should not flag Factory injection');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsFactoryClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Factory classes are designed to instantiate concrete classes
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\ObjectManagerInterface;

class ProductFactory
{
    public function __construct(
        private Product $product
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductFactory.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Factory classes are exempt from this rule
        $this->assertEquals(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsResourceModelInjection(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ResourceModel\Product;

class ProductService
{
    public function __construct(
        private Product $productResource
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Should detect ResourceModel injection
        $this->assertGreaterThan(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testGetReportReturnsCorrectFormat(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class ProductLoader
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductLoader.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertIsArray($report);
        if (!empty($report)) {
            $firstRule = $report[0];
            $this->assertArrayHasKey('ruleId', $firstRule);
            $this->assertArrayHasKey('name', $firstRule);
            $this->assertArrayHasKey('shortDescription', $firstRule);
            $this->assertArrayHasKey('longDescription', $firstRule);
            $this->assertArrayHasKey('files', $firstRule);
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresFilesWithoutConstructor(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

class SimpleClass
{
    public function doSomething(): void
    {
        // No constructor
    }
}
PHP;
        $file = $tempDir . '/SimpleClass.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessWithEmptyFilesArray(): void
    {
        $files = ['php' => []];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessWithNoPhpFiles(): void
    {
        $files = [];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testReportSeparatesByViolationType(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Create file with multiple violation types
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Vendor\Module\Model\ProductRepository;

class BadService
{
    public function __construct(
        private Collection $productCollection,
        private ProductRepository $productRepository
    ) {
    }
}
PHP;
        $file = $tempDir . '/BadService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Should have multiple violations
        $this->assertGreaterThanOrEqual(2, $processor->getFoundCount());

        // Check for different rule IDs from RULE_CONFIGS
        $ruleIds = array_column($report, 'ruleId');
        $this->assertGreaterThanOrEqual(1, count($ruleIds), 'Should have at least one rule type');

        // Valid rule IDs from RULE_CONFIGS
        $validRuleIds = [
            'collectionMustUseFactory',
            'repositoryMustUseInterface',
            'modelUseApiInterface',
            'noResourceModelInjection',
            'statefulModelInjection',
            'statefulBuilderInjection',
            'specificClassInjection',
        ];

        foreach ($ruleIds as $ruleId) {
            $this->assertContains($ruleId, $validRuleIds, "Rule ID '$ruleId' should be from RULE_CONFIGS");
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresNonMagentoLibraries(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Non-Magento library classes should NOT be flagged by generic rule
        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use GuzzleHttp\Client;
use Monolog\Logger;
use Symfony\Component\Console\Application;

class ExternalApiService
{
    public function __construct(
        private Client $httpClient,
        private Logger $logger,
        private Application $consoleApp
    ) {
    }
}
PHP;
        $file = $tempDir . '/ExternalApiService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Non-Magento libraries should NOT be flagged
        $this->assertEquals(0, $processor->getFoundCount(), 'Should not flag non-Magento library injections');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresAllKnownNonMagentoVendors(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Test various non-Magento vendors
        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use GuzzleHttp\Client;
use Monolog\Handler\StreamHandler;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Laminas\Db\Adapter\Adapter;
use League\Flysystem\Filesystem;
use Composer\Autoload\ClassLoader;
use Doctrine\ORM\EntityManager;
use Aws\S3\S3Client;
use Google\Cloud\Storage\StorageClient;
use Carbon\Carbon;
use Ramsey\Uuid\Uuid;
use Zend\Http\Client as ZendClient;

class MultiVendorService
{
    public function __construct(
        private Client $guzzle,
        private StreamHandler $monolog,
        private ContainerInterface $psrContainer,
        private EventDispatcher $symfony,
        private Adapter $laminas,
        private Filesystem $league,
        private ClassLoader $composer,
        private EntityManager $doctrine,
        private S3Client $aws,
        private StorageClient $google,
        private Carbon $carbon,
        private Uuid $ramsey,
        private ZendClient $zend
    ) {
    }
}
PHP;
        $file = $tempDir . '/MultiVendorService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // All known non-Magento vendors should be ignored
        $this->assertEquals(0, $processor->getFoundCount(), 'Should not flag any known non-Magento library');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessStillFlagsMagentoClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Mix of non-Magento (ignored) and Magento (should be flagged) classes
        // Use a simple Model class name (no Collection) to test that GuzzleHttp is ignored
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use GuzzleHttp\Client;
use Magento\Catalog\Model\ResourceModel\Product\Collection;

class ProductModel
{
    public function __construct(
        private Client $httpClient,
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // GuzzleHttp\Client should be ignored (non-Magento library)
        // Collection should be flagged
        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should flag at least the Collection');

        // Verify GuzzleHttp is not in any rule's files
        $allMessages = [];
        foreach ($report as $rule) {
            foreach ($rule['files'] as $fileEntry) {
                $allMessages[] = $fileEntry['message'];
            }
        }
        $hasGuzzle = false;
        foreach ($allMessages as $msg) {
            if (str_contains($msg, 'GuzzleHttp')) {
                $hasGuzzle = true;
                break;
            }
        }
        $this->assertFalse($hasGuzzle, 'GuzzleHttp should not be flagged');

        unlink($tempDir . '/ProductModel.php');
        rmdir($tempDir);
    }

    public function testProcessStillFlagsCustomMagentoModules(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Custom Magento module classes should still be flagged
        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Vendor\CustomModule\Model\ResourceModel\Order\Collection;

class CustomModuleService
{
    public function __construct(
        private Collection $orderCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/CustomModuleService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Custom Magento module Collection should be flagged
        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should flag custom Magento module Collection');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresHeavyClassesFromClassToProxy(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Classes from ClassToProxy list should be ignored (not flagged)
        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class HeavyDependencyService
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private CustomerRepositoryInterface $customerRepository,
        private ResourceConnection $resourceConnection,
        private StoreManagerInterface $storeManager
    ) {
    }
}
PHP;
        $file = $tempDir . '/HeavyDependencyService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        // All these classes are in ClassToProxy, so should be ignored
        $this->assertEquals(0, $processor->getFoundCount(), 'Heavy classes from ClassToProxy should be ignored');
    }

    public function testProcessIgnoresHeavyClassButFlagsOthers(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Mix: heavy class (ignored) + collection (should be flagged)
        // Use simple Model name (no "Collection" in the name) to avoid triggering collection
        // detection for ResourceConnection
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Catalog\Model\ResourceModel\Product\Collection;

class MixedModel
{
    public function __construct(
        private ResourceConnection $resourceConnection,
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/MixedModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // ResourceConnection is in ClassToProxy (ignored)
        // Collection may be flagged as resource model or generic class
        $this->assertNotEmpty($report, 'Should have at least one violation');

        // Verify ResourceConnection is not flagged
        $allMessages = [];
        foreach ($report as $rule) {
            foreach ($rule['files'] as $fileEntry) {
                $allMessages[] = $fileEntry['message'];
            }
        }
        $hasResourceConnection = false;
        foreach ($allMessages as $msg) {
            if (str_contains($msg, 'ResourceConnection')) {
                $hasResourceConnection = true;
                break;
            }
        }
        $this->assertFalse($hasResourceConnection, 'ResourceConnection should be ignored');

        unlink($tempDir . '/MixedModel.php');
        rmdir($tempDir);
    }

    public function testRuleConfigsConsistency(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Create file with collection violation
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class ProductLoader
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductLoader.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertNotEmpty($report);

        // Each report entry should have the standard structure from RULE_CONFIGS
        foreach ($report as $entry) {
            $this->assertArrayHasKey('ruleId', $entry);
            $this->assertArrayHasKey('name', $entry);
            $this->assertArrayHasKey('shortDescription', $entry);
            $this->assertArrayHasKey('longDescription', $entry);
            $this->assertArrayHasKey('files', $entry);

            // Rule ID should follow the pattern from RULE_CONFIGS
            $this->assertMatchesRegularExpression(
                '/^(collectionMustUseFactory|repositoryMustUseInterface|modelUseApiInterface|noResourceModelInjection|statefulModelInjection|statefulBuilderInjection|specificClassInjection)$/',
                $entry['ruleId'],
                "Rule ID should be from RULE_CONFIGS"
            );
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsSymfonyCommands(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Console\Command;

use Symfony\Component\Console\Command\Command;
use Vendor\Module\Model\SomeService;

class MyCommand extends Command
{
    public function __construct(
        private SomeService $service
    ) {
        parent::__construct();
    }
}
PHP;
        $file = $tempDir . '/MyCommand.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should skip Symfony console commands');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsGenericClassInjection(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\SomeConcreteClass;

class ServiceModel
{
    public function __construct(
        private SomeConcreteClass $concrete
    ) {
    }
}
PHP;
        $file = $tempDir . '/ServiceModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('specificClassInjection', $ruleIds);

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresFrameworkClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Magento\Framework classes should be ignored (via IGNORED_SUBSTRINGS containing 'Magento\Framework')
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\Event\ManagerInterface;

class SomeModel
{
    public function __construct(
        private ManagerInterface $eventManager
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Magento Framework classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresHelperClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Helper\Data;

class SomeModel
{
    public function __construct(
        private Data $helper
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Helper classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresProviderSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\DataProvider;

class SomeModel
{
    public function __construct(
        private DataProvider $provider
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Provider suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresResolverSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\StockResolver;

class SomeModel
{
    public function __construct(
        private StockResolver $resolver
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Resolver suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessResourceModelNotFlaggedInsideResourceModel(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // A ResourceModel class injecting another ResourceModel is a common pattern
        $content = <<<'PHP'
<?php
namespace Test\Module\Model\ResourceModel;

use Vendor\Module\Model\ResourceModel\Related;

class ProductResourceModel
{
    public function __construct(
        private Related $relatedResource
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductResourceModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        // ResourceModel injecting ResourceModel should not be flagged
        $report = $processor->getReport();
        $hasResourceModelRule = false;
        foreach ($report as $entry) {
            if ($entry['ruleId'] === 'noResourceModelInjection') {
                $hasResourceModelRule = true;
            }
        }
        $this->assertFalse($hasResourceModelRule, 'ResourceModel injecting ResourceModel should be allowed');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresBasicTypes(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

class SimpleModel
{
    public function __construct(
        private string $name,
        private int $count,
        private array $data,
        private bool $active
    ) {
    }
}
PHP;
        $file = $tempDir . '/SimpleModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore basic PHP types');

        unlink($file);
        rmdir($tempDir);
    }

    public function testChildrenDetectionAffectsSeverity(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $parentContent = <<<'PHP'
<?php
namespace Test\Module\Model\ResourceModel\Product;

class Collection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
}
PHP;
        $parentFile = $tempDir . '/Collection.php';
        file_put_contents($parentFile, $parentContent);

        $childContent = <<<'PHP'
<?php
namespace Test\Module\Model\ResourceModel\Product;

class ChildCollection extends Collection
{
}
PHP;
        $childFile = $tempDir . '/ChildCollection.php';
        file_put_contents($childFile, $childContent);

        $serviceContent = <<<'PHP'
<?php
namespace Test\Module\Model\Collection;

use Test\Module\Model\ResourceModel\Product\Collection;

class ProductCollectionModel
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $serviceFile = $tempDir . '/ProductCollectionModel.php';
        file_put_contents($serviceFile, $serviceContent);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$parentFile, $childFile, $serviceFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertNotEmpty($report, 'Should have at least one report entry');
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('collectionMustUseFactory', $ruleIds, 'Should have the collection rule');

        unlink($parentFile);
        unlink($childFile);
        unlink($serviceFile);
        rmdir($tempDir);
    }

    public function testProcessDetectsResourceModelInNonResourceModelClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // A regular Model (not ResourceModel, not Repository) injecting a ResourceModel
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ResourceModel\Product;

class ProductModel
{
    public function __construct(
        private Product $productResource
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('noResourceModelInjection', $ruleIds);

        unlink($file);
        rmdir($tempDir);
    }

    public function testRepositoryInResourceModelNamespaceSuggestsApiInterface(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_injection_' . uniqid() . '.php';
        file_put_contents($file, <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Customer\Model\ResourceModel\CustomerRepository;

class CustomerService
{
    public function __construct(
        private CustomerRepository $customerRepository
    ) {
    }
}
PHP);

        ob_start();
        $this->processor->process(['php' => [$file]]);
        $report = json_encode($this->processor->getReport());
        ob_end_clean();
        unlink($file);

        $this->assertStringContainsString('Magento\\\\Customer\\\\Api\\\\CustomerRepositoryInterface', $report);
        $this->assertStringNotContainsString('Api\\\\ResourceModel', $report);
    }

    /**
     * @dataProvider genericInjectionProvider
     */
    public function testGenericInjectionIsGradedByTheInterfacesOfTheInjectedClass(
        string $injectedType,
        ?string $expectedSeverity,
        ?string $expectedInMessage
    ): void {
        $tempDir = sys_get_temp_dir() . '/easyaudit_generic_' . uniqid();
        mkdir($tempDir, 0777, true);
        $ns = 'Graded' . uniqid();

        $classes = [
            'Plain' => "class Plain\n{\n}",
            'Mapper' => "use Vendor\\Api\\MapperInterface;\n\nclass Mapper implements MapperInterface\n{\n}",
            'Details' => "use Magento\\Framework\\View\\Element\\Block\\ArgumentInterface;\n\n"
                . "class Details implements ArgumentInterface\n{\n}",
            'Status' => "class Status implements \\Magento\\Framework\\Data\\OptionSourceInterface\n{\n}",
        ];
        $files = [];
        foreach ($classes as $name => $body) {
            $files[] = $path = "$tempDir/$name.php";
            file_put_contents($path, "<?php\nnamespace $ns\\Model;\n\n$body\n");
        }
        $files[] = $consumer = "$tempDir/Consumer.php";
        file_put_contents(
            $consumer,
            "<?php\nnamespace $ns\\Model;\n\nclass Consumer\n{\n    public function __construct(\n"
            . "        private $injectedType \$dependency\n    ) {\n    }\n}\n"
        );

        ob_start();
        $this->processor->process(['php' => $files]);
        $report = $this->processor->getReport();
        ob_end_clean();
        array_map('unlink', $files);
        rmdir($tempDir);

        if ($expectedSeverity === null) {
            $this->assertEquals(0, $this->processor->getFoundCount());
            return;
        }
        $this->assertEquals(1, $this->processor->getFoundCount());
        $this->assertSame('specificClassInjection', $report[0]['ruleId']);
        $this->assertSame($expectedSeverity, $report[0]['files'][0]['severity']);
        $this->assertStringContainsString($expectedInMessage, $report[0]['files'][0]['message']);
    }

    public static function genericInjectionProvider(): array
    {
        return [
            'scanned class without interface, same namespace, no import' => ['Plain', 'low', 'declares no interface'],
            'scanned class with a service interface' => ['Mapper', 'medium', 'Vendor\\Api\\MapperInterface'],
            'scanned ViewModel (marker interface only)' => ['Details', null, null],
            'scanned option source (generic interface only)' => ['Status', null, null],
            'unknown ViewModel, by namespace convention' => ['\\Other\\Module\\ViewModel\\Summary', null, null],
            'unknown option source, by namespace convention' => ['\\Other\\Module\\Model\\Config\\Source\\Mode', null, null],
            'unknown class outside the scanned code' => ['\\Other\\Module\\Model\\Calculator', 'medium', 'manual verification'],
        ];
    }

    public function testBlockInjectionHasItsOwnRule(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_injection_' . uniqid() . '.php';
        file_put_contents($file, <<<'PHP'
<?php
namespace Test\Module\Controller\Index;

use Vendor\Module\Block\Summary;

class Export
{
    public function __construct(
        private Summary $summaryBlock
    ) {
    }
}
PHP);

        ob_start();
        $this->processor->process(['php' => [$file]]);
        $report = $this->processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertCount(1, $report);
        $this->assertSame('blockInjection', $report[0]['ruleId']);
        $this->assertSame('medium', $report[0]['files'][0]['severity']);
    }

    public function testProcessDetectsRepositoryWithoutInterfaceInModel(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Class name contains "Model" and injects a Repository class
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ProductRepository;

class ProductModel
{
    public function __construct(
        private ProductRepository $productRepository
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('repositoryMustUseInterface', $ruleIds);

        // Verify message contains the interface suggestion
        foreach ($report as $entry) {
            if ($entry['ruleId'] === 'repositoryMustUseInterface') {
                $this->assertStringContainsString('Interface', $entry['files'][0]['message']);
            }
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsRepositoryEvenWithChildClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $parentContent = <<<'PHP'
<?php
namespace Test\Module\Model;

class ProductRepository
{
}
PHP;
        $parentFile = $tempDir . '/ProductRepository.php';
        file_put_contents($parentFile, $parentContent);

        $childContent = <<<'PHP'
<?php
namespace Test\Module\Model;

class SpecialProductRepository extends ProductRepository
{
}
PHP;
        $childFile = $tempDir . '/SpecialProductRepository.php';
        file_put_contents($childFile, $childContent);

        $serviceContent = <<<'PHP'
<?php
namespace Test\Module\Model;

class ProductServiceModel
{
    public function __construct(
        private ProductRepository $productRepository
    ) {
    }
}
PHP;
        $serviceFile = $tempDir . '/ProductServiceModel.php';
        file_put_contents($serviceFile, $serviceContent);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$parentFile, $childFile, $serviceFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('repositoryMustUseInterface', $ruleIds, 'Should have the repository rule');

        unlink($parentFile);
        unlink($childFile);
        unlink($serviceFile);
        rmdir($tempDir);
    }

    public function testProcessIgnoresContextClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\SomeContext;

class SomeModel
{
    public function __construct(
        private SomeContext $context
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Context classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresSessionClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\CustomerSession;

class SomeModel
{
    public function __construct(
        private CustomerSession $session
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Session classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresSerializerClass(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\JsonSerializer;

class SomeModel
{
    public function __construct(
        private JsonSerializer $serializer
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Serializer classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresGeneratorSubstring(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // "Generator" is in IGNORED_SUBSTRINGS
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ReportGenerator;

class SomeModel
{
    public function __construct(
        private ReportGenerator $generator
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Generator classes');

        unlink($file);
        rmdir($tempDir);
    }

    public function testGetReportReturnsEmptyForNoIssues(): void
    {
        $processor = new SpecificClassInjection();
        $report = $processor->getReport();

        $this->assertIsArray($report);
        $this->assertEmpty($report);
    }

    public function testProcessRepositoryInNonModelClassTriggersRepositoryRule(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Repository injected in a non-Model class should still trigger repositoryMustUseInterface
        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Vendor\Module\Model\ProductRepository;

class ProductService
{
    public function __construct(
        private ProductRepository $productRepository
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('repositoryMustUseInterface', $ruleIds);

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsModelWithApiInterface(): void
    {
        // Create actual classes so Types::hasApiInterface works (needs class_exists)
        $suffix = str_replace('.', '', uniqid('', true));
        $ns = "EasyAuditTestApi{$suffix}";

        if (!interface_exists("{$ns}\\Api\\ProductInterface")) {
            eval("namespace {$ns}\\Api; interface ProductInterface {}");
        }
        if (!class_exists("{$ns}\\Model\\Product")) {
            eval("namespace {$ns}\\Model; class Product implements \\{$ns}\\Api\\ProductInterface {}");
        }

        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Write file with use statement referencing the eval'd class
        $useStmt = str_replace('\\', '\\', "{$ns}\\Model\\Product");
        $content = <<<PHP
<?php
namespace {$ns}\Model;

use {$useStmt};

class ServiceModel
{
    public function __construct(
        private Product \$product
    ) {
    }
}
PHP;
        $file = $tempDir . '/ServiceModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('modelUseApiInterface', $ruleIds, 'Should detect model with API interface');

        unlink($file);
        rmdir($tempDir);
    }

    public function testResourceModelInRepositoryClassIsNotFlagged(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // A Repository class injecting a ResourceModel is acceptable
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ResourceModel\Product;

class ProductRepository
{
    public function __construct(
        private Product $productResource
    ) {
    }
}
PHP;
        $file = $tempDir . '/ProductRepository.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $ruleIds = array_column($report, 'ruleId');
        $this->assertNotContains('noResourceModelInjection', $ruleIds,
            'Repository injecting ResourceModel should not be flagged');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresPoolSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\PaymentMethodPool;

class PaymentService
{
    public function __construct(
        private PaymentMethodPool $paymentPool
    ) {
    }
}
PHP;
        $file = $tempDir . '/PaymentService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Pool suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresLoggerSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Service\AuditLogger;

class AuditService
{
    public function __construct(
        private AuditLogger $logger
    ) {
    }
}
PHP;
        $file = $tempDir . '/AuditService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Logger suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresConfigSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Gdpr\Model\GdprConfig;

class GdprService
{
    public function __construct(
        private GdprConfig $config
    ) {
    }
}
PHP;
        $file = $tempDir . '/GdprService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Config suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresPhpStandardClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use DateTime;
use DateTimeImmutable;
use Closure;
use Throwable;

class ServiceWithStandardTypes
{
    public function __construct(
        private DateTime $createdAt,
        private ?DateTimeImmutable $updatedAt,
        private Closure $callback,
        private ?int $count,
        private ?string $label
    ) {
    }
}
PHP;
        $file = $tempDir . '/ServiceWithStandardTypes.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore PHP standard classes and nullable basic types');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsSetupPath(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir . '/Setup/Patch/Data', 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Setup\Patch\Data;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class AddData
{
    public function __construct(
        private Collection $productCollection
    ) {
    }
}
PHP;
        $file = $tempDir . '/Setup/Patch/Data/AddData.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Setup patches should be excluded');

        unlink($file);
        rmdir($tempDir . '/Setup/Patch/Data');
        rmdir($tempDir . '/Setup/Patch');
        rmdir($tempDir . '/Setup');
        rmdir($tempDir);
    }

    public function testProcessIgnoresReaderSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ConfigReader;

class SomeModel
{
    public function __construct(
        private ConfigReader $reader
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Reader suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresServiceSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\PaymentService;

class SomeModel
{
    public function __construct(
        private PaymentService $paymentService
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Service suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresSettingsSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\SearchSettings;

class SomeModel
{
    public function __construct(
        private SearchSettings $settings
    ) {
    }
}
PHP;
        $file = $tempDir . '/SomeModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Should ignore Settings suffix');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsParentConstructorPassthroughParams(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Class that passes $context to parent::__construct — should not be flagged
        $content = <<<'PHP'
<?php
namespace Test\Module\Block;

use Vendor\Module\Model\SomeConcreteClass;

class MyBlock
{
    public function __construct(
        private SomeConcreteClass $concrete,
        $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }
}
PHP;
        $file = $tempDir . '/MyBlock.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // $concrete should be flagged, but $context should NOT (parent passthrough)
        $this->assertGreaterThan(0, $processor->getFoundCount());
        // Verify only 1 issue (for $concrete), not 2
        $totalFiles = 0;
        foreach ($report as $entry) {
            $totalFiles += count($entry['files']);
        }
        $this->assertEquals(1, $totalFiles, 'Only $concrete should be flagged, not parent passthrough $context');

        unlink($file);
        rmdir($tempDir);
    }

    public function testLineNumberReportsConstructorArgNotProperty(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Property $productRepository appears on line 9, constructor arg on line 15
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Vendor\Module\Model\ProductRepository;

class ProductModel
{
    /**
     * @var ProductRepository
     */
    private $productRepository;

    public function __construct(
        ProductRepository $productRepository
    ) {
        $this->productRepository = $productRepository;
    }
}
PHP;
        $file = $tempDir . '/ProductModel.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        // The reported line should be in the constructor range (after __construct), not at the property
        $constructorLine = 13; // line where __construct appears
        foreach ($report as $entry) {
            foreach ($entry['files'] as $fileEntry) {
                $this->assertGreaterThan(
                    $constructorLine,
                    $fileEntry['startLine'],
                    'Line number should be in constructor, not at property declaration'
                );
            }
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessIgnoresBuilderSuffix(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Catalog\Model\Product\SearchCriteria\Builder;

class Service
{
    public function __construct(
        private Builder $searchCriteriaBuilder
    ) {
    }
}
PHP;
        $file = $tempDir . '/Service.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Builder suffix should be ignored');

        unlink($file);
        rmdir($tempDir);
    }

    public function testSingleLineConstructorReportsCorrectLineNumber(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_sci_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // Single-line constructor: __construct and parameter on same line
        $content = <<<'PHP'
<?php
namespace Vendor\Module\Block;

use Magento\Framework\View\Element\Template\Context;
use Vendor\Module\Model\ItemList;

class Dashboard extends \Magento\Framework\View\Element\Template
{
    public function __construct(Context $context, ItemList $itemList, array $data = [])
    {
        $this->itemList = $itemList;
        parent::__construct($context, $data);
    }
}
PHP;
        $file = $tempDir . '/Dashboard.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect specific class injection');

        $report = $processor->getReport();
        $lineNumber = $report[0]['files'][0]['startLine'];
        // Line 9 is the constructor line where the parameter is declared
        $this->assertEquals(9, $lineNumber, 'Should report line of constructor parameter, not assignment');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsStatefulModelInjection(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        if (!defined('EA_SCAN_PATH')) {
            define('EA_SCAN_PATH', $tempDir);
        }

        // File A: a model that extends AbstractModel
        $modelContent = <<<'PHP'
<?php
namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;

class CustomProduct extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(\Vendor\Module\Model\ResourceModel\CustomProduct::class);
    }
}
PHP;
        // Place file at the path resolveClassToFile expects (Strategy 1: EA_SCAN_PATH + FQCN path)
        $modelDir = $tempDir . '/Vendor/Module/Model';
        mkdir($modelDir, 0777, true);
        $modelFile = $modelDir . '/CustomProduct.php';
        file_put_contents($modelFile, $modelContent);

        // File B: a service that injects the model directly
        $serviceContent = <<<'PHP'
<?php
namespace Vendor\Module\Service;

use Vendor\Module\Model\CustomProduct;

class ProductService
{
    public function __construct(
        private CustomProduct $product
    ) {
    }
}
PHP;
        $serviceDir = $tempDir . '/Vendor/Module/Service';
        mkdir($serviceDir, 0777, true);
        $serviceFile = $serviceDir . '/ProductService.php';
        file_put_contents($serviceFile, $serviceContent);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$modelFile, $serviceFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect stateful model injection');
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('statefulModelInjection', $ruleIds, 'Should use statefulModelInjection rule');

        // Verify the message suggests using a Factory
        foreach ($report as $entry) {
            if ($entry['ruleId'] === 'statefulModelInjection') {
                $this->assertStringContainsString('Factory', $entry['files'][0]['message']);
                $this->assertStringContainsString('AbstractModel', $entry['files'][0]['message']);
            }
        }

        unlink($serviceFile);
        rmdir($serviceDir);
        unlink($modelFile);
        rmdir($modelDir);
        rmdir($tempDir . '/Vendor/Module');
        rmdir($tempDir . '/Vendor');
    }

    public function testProcessDetectsStatefulModelExtendingAbstractExtensibleModel(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        if (!defined('EA_SCAN_PATH')) {
            define('EA_SCAN_PATH', $tempDir);
        }

        // Model extending AbstractExtensibleModel
        $modelContent = <<<'PHP'
<?php
namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractExtensibleModel;

class CustomOrder extends AbstractExtensibleModel
{
}
PHP;
        $modelDir = $tempDir . '/Vendor/Module/Model';
        mkdir($modelDir, 0777, true);
        $modelFile = $modelDir . '/CustomOrder.php';
        file_put_contents($modelFile, $modelContent);

        // Service that injects the model
        $serviceContent = <<<'PHP'
<?php
namespace Vendor\Module\Service;

use Vendor\Module\Model\CustomOrder;

class OrderService
{
    public function __construct(
        private CustomOrder $order
    ) {
    }
}
PHP;
        $serviceDir = $tempDir . '/Vendor/Module/Service';
        mkdir($serviceDir, 0777, true);
        $serviceFile = $serviceDir . '/OrderService.php';
        file_put_contents($serviceFile, $serviceContent);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$modelFile, $serviceFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('statefulModelInjection', $ruleIds,
            'Should detect AbstractExtensibleModel as stateful');

        unlink($serviceFile);
        rmdir($serviceDir);
        unlink($modelFile);
        rmdir($modelDir);
        rmdir($tempDir . '/Vendor/Module');
        rmdir($tempDir . '/Vendor');
    }

    public function testStatefulModelNotDetectedWhenFileUnresolvable(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        if (!defined('EA_SCAN_PATH')) {
            define('EA_SCAN_PATH', $tempDir);
        }

        // Service injects a class that doesn't exist on disk — should fall through to genericClass
        $serviceContent = <<<'PHP'
<?php
namespace Vendor\Module\Service;

use Vendor\Nonexistent\Model\GhostModel;

class GhostService
{
    public function __construct(
        private GhostModel $ghost
    ) {
    }
}
PHP;
        $serviceFile = $tempDir . '/GhostService.php';
        file_put_contents($serviceFile, $serviceContent);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$serviceFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());
        $ruleIds = array_column($report, 'ruleId');
        // Should NOT be statefulModelInjection (file not found), should be genericClass
        $this->assertNotContains('statefulModelInjection', $ruleIds);
        $this->assertContains('specificClassInjection', $ruleIds);

        unlink($serviceFile);
        rmdir($tempDir);
    }

    public function testProcessDetectsStatefulBuilderInjection(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Framework\Api\FilterBuilder;

class FilterService
{
    public function __construct(
        private FilterBuilder $filterBuilder
    ) {
    }
}
PHP;
        $file = $tempDir . '/FilterService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect FilterBuilder injection');
        $ruleIds = array_column($report, 'ruleId');
        $this->assertContains('statefulBuilderInjection', $ruleIds);
        $this->assertNotContains('specificClassInjection', $ruleIds, 'Should not also fire generic rule');

        foreach ($report as $entry) {
            if ($entry['ruleId'] === 'statefulBuilderInjection') {
                $this->assertStringContainsString('FilterBuilderFactory', $entry['files'][0]['message']);
            }
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDoesNotFlagBuilderFactory(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Framework\Api\FilterBuilderFactory;

class FilterService
{
    public function __construct(
        private FilterBuilderFactory $filterBuilderFactory
    ) {
    }
}
PHP;
        $file = $tempDir . '/FilterService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $ruleIds = array_column($report, 'ruleId');
        $this->assertNotContains('statefulBuilderInjection', $ruleIds, 'BuilderFactory must not be flagged');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDoesNotFlagSearchCriteriaBuilder(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Framework\Api\SearchCriteriaBuilder;

class SearchService
{
    public function __construct(
        private SearchCriteriaBuilder $searchCriteriaBuilder
    ) {
    }
}
PHP;
        $file = $tempDir . '/SearchService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $ruleIds = array_column($report, 'ruleId');
        $this->assertNotContains('statefulBuilderInjection', $ruleIds,
            'SearchCriteriaBuilder is intentionally excluded from the closed list');

        unlink($file);
        rmdir($tempDir);
    }

    public function testMergedEntryCarriesTheNumberOfDetections(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_injection_' . uniqid() . '.php';
        file_put_contents($file, <<<'PHP'
<?php
namespace Test\Module\Service;

class Exporter
{
    public function __construct(
        private \Vendor\Module\Model\ProductRepository $productRepository,
        private \Vendor\Module\Model\OrderRepository $orderRepository,
        private \Psr\Log\LoggerInterface $logger,
        private \Vendor\Module\Model\InvoiceRepository $invoiceRepository
    ) {
    }
}
PHP);

        ob_start();
        $this->processor->process(['php' => [$file]]);
        $report = $this->processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertEquals(3, $this->processor->getFoundCount());
        $entries = $report[0]['files'];
        $this->assertCount(2, $entries);
        // Two detections on consecutive lines are merged; the lone one has no count
        $this->assertSame(2, $entries[0]['count']);
        $this->assertArrayNotHasKey('count', $entries[1]);
    }

    public function testProcessConsolidatesConsecutiveStatefulBuilders(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_injection_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Service;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\SortOrderBuilder;

class SearchService
{
    public function __construct(
        private FilterBuilder $filterBuilder,
        private SortOrderBuilder $sortOrderBuilder
    ) {
    }
}
PHP;
        $file = $tempDir . '/SearchService.php';
        file_put_contents($file, $content);

        $processor = new SpecificClassInjection();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertEquals(2, $processor->getFoundCount(), 'Should record two violations');

        $statefulEntry = null;
        foreach ($report as $entry) {
            if ($entry['ruleId'] === 'statefulBuilderInjection') {
                $statefulEntry = $entry;
                break;
            }
        }

        $this->assertNotNull($statefulEntry, 'statefulBuilderInjection rule must appear');
        $this->assertCount(1, $statefulEntry['files'],
            'Two consecutive-line violations must consolidate into one file entry');

        $metadata = $statefulEntry['files'][0]['metadata'];
        $this->assertIsArray($metadata, 'Consolidated metadata is an array of payloads');
        $this->assertCount(2, $metadata, 'Both builder payloads must be present');

        unlink($file);
        rmdir($tempDir);
    }
}
