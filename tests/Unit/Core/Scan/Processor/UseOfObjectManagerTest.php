<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\UseOfObjectManager;
use PHPUnit\Framework\TestCase;

class UseOfObjectManagerTest extends TestCase
{
    private UseOfObjectManager $processor;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->processor = new UseOfObjectManager();
        $this->fixturesPath = dirname(__DIR__, 4) . '/fixtures/UseOfObjectManager';
    }

    public function testGetIdentifierReturnsCorrectId(): void
    {
        $this->assertEquals('replaceObjectManager', $this->processor->getIdentifier());
    }

    public function testGetFileTypeReturnsPhp(): void
    {
        $this->assertEquals('php', $this->processor->getFileType());
    }

    public function testGetNameReturnsDescription(): void
    {
        $this->assertEquals('Use of ObjectManager', $this->processor->getName());
    }

    public function testGetMessageReturnsDescription(): void
    {
        $this->assertStringContainsString('ObjectManager', $this->processor->getMessage());
    }

    public function testGetLongDescriptionExplainsProblem(): void
    {
        $description = $this->processor->getLongDescription();
        $this->assertStringContainsString('constructor', strtolower($description));
        $this->assertStringContainsString('DI graph', $description);
    }

    public function testProcessDetectsViolation(): void
    {
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $this->assertFileExists($badFile, 'Bad fixture file should exist');

        $files = ['php' => [$badFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $this->processor->getFoundCount());
    }

    public function testProcessIgnoresCleanCode(): void
    {
        $goodFile = $this->fixturesPath . '/GoodDependencyInjection.php';
        $this->assertFileExists($goodFile, 'Good fixture file should exist');

        $files = ['php' => [$goodFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessIgnoresFactoryClasses(): void
    {
        $factoryFile = $this->fixturesPath . '/ProductFactory.php';
        $this->assertFileExists($factoryFile, 'Factory fixture file should exist');

        $files = ['php' => [$factoryFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        // Factories are allowed to use ObjectManager
        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessDetectsUselessImport(): void
    {
        $uselessImportFile = $this->fixturesPath . '/UselessImport.php';
        $this->assertFileExists($uselessImportFile, 'Useless import fixture file should exist');

        $files = ['php' => [$uselessImportFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $this->processor->getFoundCount());
    }

    public function testGetReportReturnsCorrectFormat(): void
    {
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $files = ['php' => [$badFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();

        $this->assertIsArray($report);
        $this->assertNotEmpty($report);

        $firstRule = $report[0];
        $this->assertArrayHasKey('ruleId', $firstRule);
        $this->assertArrayHasKey('name', $firstRule);
        $this->assertArrayHasKey('shortDescription', $firstRule);
        $this->assertArrayHasKey('files', $firstRule);
    }

    public function testGetReportReturnsSeparateRulesForUsageAndImport(): void
    {
        // Process both bad usage file AND useless import file
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $uselessImportFile = $this->fixturesPath . '/UselessImport.php';
        $files = ['php' => [$badFile, $uselessImportFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();

        // Should have 2 separate rule entries
        $this->assertCount(2, $report, 'Report should contain 2 separate rules (usage error + useless import warning)');

        // Collect rule IDs
        $ruleIds = array_column($report, 'ruleId');

        // Should have both rule types
        $this->assertContains('replaceObjectManager', $ruleIds, 'Should have replaceObjectManager rule for usage errors');
        $this->assertContains('magento.code.useless-object-manager-import', $ruleIds, 'Should have useless import rule');
    }

    public function testUselessImportRuleIdIsCorrect(): void
    {
        $uselessImportFile = $this->fixturesPath . '/UselessImport.php';
        $files = ['php' => [$uselessImportFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();

        $this->assertCount(1, $report, 'Should have exactly 1 rule for useless import');
        $this->assertEquals('magento.code.useless-object-manager-import', $report[0]['ruleId']);
        $this->assertEquals('Useless ObjectManager Import', $report[0]['name']);

        // Check that files have medium severity
        $this->assertNotEmpty($report[0]['files']);
        $this->assertEquals('medium', $report[0]['files'][0]['severity']);
    }

    public function testBadUsageOnlyReturnsErrorRule(): void
    {
        // When only processing the bad usage file (has import + usage)
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $files = ['php' => [$badFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();

        // Should only have the error rule (usage), not warning (useless import)
        // because the import IS used in the bad file
        $this->assertCount(1, $report, 'Should have exactly 1 rule for bad usage');
        $this->assertEquals('replaceObjectManager', $report[0]['ruleId']);

        // Check that files have high severity
        $this->assertNotEmpty($report[0]['files']);
        $this->assertEquals('high', $report[0]['files'][0]['severity']);
    }

    public function testProcessWithEmptyFilesArray(): void
    {
        $files = ['php' => []];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testProcessWithNoPhpFiles(): void
    {
        $files = [];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $this->processor->getFoundCount());
    }

    public function testReportContainsFileInformation(): void
    {
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $files = ['php' => [$badFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();

        // Should have report entries
        $this->assertNotEmpty($report);

        // Each rule should have file information
        foreach ($report as $rule) {
            $this->assertArrayHasKey('files', $rule);
            $this->assertNotEmpty($rule['files']);
        }
    }

    public function testProcessDetectsGetInstanceUsage(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // ObjectManager::getInstance() pattern (direct, no constructor injection)
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\App\ObjectManager;

class DirectUsage
{
    public function doStuff(): void
    {
        $logger = ObjectManager::getInstance()->get('Psr\Log\LoggerInterface');
        $logger->info('test');
    }
}
PHP;
        $file = $tempDir . '/DirectUsage.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsPropertyAssignedFromGetInstance(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // $this->property = ObjectManager::getInstance() then $this->property->get(...)
        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\App\ObjectManager;

class PropertyUsage
{
    private $om;

    public function initOm(): void
    {
        $this->om = ObjectManager::getInstance();
    }

    public function doStuff(): void
    {
        $logger = $this->om->get('Psr\Log\LoggerInterface');
        $logger->info('test');
    }
}
PHP;
        $file = $tempDir . '/PropertyUsage.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testMetadataDistinguishesGetAndCreate(): void
    {
        $badFile = $this->fixturesPath . '/BadObjectManagerUsage.php';
        $files = ['php' => [$badFile]];

        ob_start();
        $this->processor->process($files);
        ob_end_clean();

        $report = $this->processor->getReport();
        $this->assertNotEmpty($report);

        // Collect all injections from error entries
        $injections = [];
        foreach ($report[0]['files'] as $entry) {
            // Handle both consolidated (array of metadata) and single metadata formats
            $metadataEntries = isset($entry['metadata'][0]) ? $entry['metadata'] : [$entry['metadata']];
            foreach ($metadataEntries as $metadata) {
                foreach ($metadata['injections'] as $className => $info) {
                    $injections[$className] = $info;
                }
            }
        }

        // BadObjectManagerUsage.php uses ->create(ProductRepositoryInterface::class) (short name via import)
        $this->assertArrayHasKey('ProductRepositoryInterface', $injections);
        $this->assertEquals('create', $injections['ProductRepositoryInterface']['method']);
        $this->assertArrayHasKey('property', $injections['ProductRepositoryInterface']);

        // BadObjectManagerUsage.php uses ->get(\Psr\Log\LoggerInterface::class) (FQCN inline)
        $this->assertArrayHasKey('Psr\Log\LoggerInterface', $injections);
        $this->assertEquals('get', $injections['Psr\Log\LoggerInterface']['method']);
        $this->assertArrayHasKey('property', $injections['Psr\Log\LoggerInterface']);
    }

    public function testMetadataForGetInstanceDirectUsage(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\App\ObjectManager;

class DirectGetCreate
{
    public function doStuff(): void
    {
        $repo = ObjectManager::getInstance()->create('Magento\Catalog\Model\Product');
        $logger = ObjectManager::getInstance()->get('Psr\Log\LoggerInterface');
    }
}
PHP;
        $file = $tempDir . '/DirectGetCreate.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $report = $processor->getReport();
        $this->assertNotEmpty($report);

        $injections = [];
        foreach ($report[0]['files'] as $entry) {
            // Handle both consolidated (array of metadata) and single metadata formats
            $metadataEntries = isset($entry['metadata'][0]) ? $entry['metadata'] : [$entry['metadata']];
            foreach ($metadataEntries as $metadata) {
                foreach ($metadata['injections'] as $className => $info) {
                    $injections[$className] = $info;
                }
            }
        }

        $this->assertEquals('create', $injections['Magento\Catalog\Model\Product']['method']);
        $this->assertEquals('get', $injections['Psr\Log\LoggerInterface']['method']);

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsSetupPath(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir . '/Setup/Patch/Data', 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Setup\Patch\Data;

use Magento\Framework\App\ObjectManager;

class AddData
{
    public function apply(): void
    {
        $logger = ObjectManager::getInstance()->get('Psr\Log\LoggerInterface');
        $logger->info('patch applied');
    }
}
PHP;
        $file = $tempDir . '/Setup/Patch/Data/AddData.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Setup patches should not be flagged');

        unlink($file);
        rmdir($tempDir . '/Setup/Patch/Data');
        rmdir($tempDir . '/Setup/Patch');
        rmdir($tempDir . '/Setup');
        rmdir($tempDir);
    }

    public function testProcessSkipsConsolePath(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir . '/Console/Command', 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Console\Command;

use Magento\Framework\App\ObjectManager;

class ImportCommand
{
    public function execute(): void
    {
        $logger = ObjectManager::getInstance()->get('Psr\Log\LoggerInterface');
        $logger->info('running');
    }
}
PHP;
        $file = $tempDir . '/Console/Command/ImportCommand.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Console commands should not be flagged');

        unlink($file);
        rmdir($tempDir . '/Console/Command');
        rmdir($tempDir . '/Console');
        rmdir($tempDir);
    }

    public function testGetReportEmptyWhenNoIssues(): void
    {
        $processor = new UseOfObjectManager();
        $report = $processor->getReport();
        $this->assertIsArray($report);
        $this->assertEmpty($report);
    }

    public function testProcessDetectsVariableArgumentUsage(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\ObjectManagerInterface;

class VariableUsage
{
    public function __construct(
        private ObjectManagerInterface $objectManager
    ) {
    }

    public function getService(string $className): object
    {
        return $this->objectManager->get($className);
    }
}
PHP;
        $file = $tempDir . '/VariableUsage.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Variable-argument OM usage should be detected');

        unlink($file);
        rmdir($tempDir);
    }

    public function testConfigClassVariableUsageHasNoteSeverity(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Vendor\Module\Model\Config;

use Magento\Framework\Config\Data;
use Magento\Framework\ObjectManagerInterface;

class TypePool extends Data
{
    private ObjectManagerInterface $objectManager;

    public function __construct(
        ObjectManagerInterface $objectManager
    ) {
        $this->objectManager = $objectManager;
    }

    public function getInstanceByType(string $type): object
    {
        $className = $this->get($type);
        return $this->objectManager->create($className);
    }
}
PHP;
        $file = $tempDir . '/TypePool.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Config class OM usage should still be detected');

        $report = $processor->getReport();
        $this->assertNotEmpty($report);

        // Should have 'low' severity, not 'high'
        $found = false;
        foreach ($report[0]['files'] as $entry) {
            if ($entry['severity'] === 'low') {
                $found = true;
                $this->assertStringContainsString('configuration', $entry['message']);
                $this->assertStringContainsString('Factory', $entry['message']);
            }
        }
        $this->assertTrue($found, 'Config class variable OM usage should have low severity');

        unlink($file);
        rmdir($tempDir);
    }

    public function testNonConfigClassVariableUsageHasErrorSeverity(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Model;

use Magento\Framework\ObjectManagerInterface;

class ServiceLocator
{
    public function __construct(
        private ObjectManagerInterface $objectManager
    ) {
    }

    public function resolve(string $className): object
    {
        return $this->objectManager->get($className);
    }
}
PHP;
        $file = $tempDir . '/ServiceLocator.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $report = $processor->getReport();
        $this->assertNotEmpty($report);

        // Should have 'high' severity for non-config class
        foreach ($report[0]['files'] as $entry) {
            $this->assertEquals('high', $entry['severity'], 'Non-config variable OM usage should be high severity');
        }

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessSkipsTestPath(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_test_' . uniqid();
        mkdir($tempDir . '/Test/Unit', 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module\Test\Unit;

use Magento\Framework\App\ObjectManager;

class SomeTest
{
    public function testSomething(): void
    {
        $logger = ObjectManager::getInstance()->get('Psr\Log\LoggerInterface');
    }
}
PHP;
        $file = $tempDir . '/Test/Unit/SomeTest.php';
        file_put_contents($file, $content);

        $processor = new UseOfObjectManager();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $this->assertEquals(0, $processor->getFoundCount(), 'Test files should not be flagged');

        unlink($file);
        rmdir($tempDir . '/Test/Unit');
        rmdir($tempDir . '/Test');
        rmdir($tempDir);
    }

    /**
     * @dataProvider fallbackProvider
     */
    public function testConstructorFallbackIsReportedAsLiveOrDead(array $children, int $notPassing, string $expectedInMessage): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_om_' . uniqid();
        mkdir($tempDir, 0777, true);
        $ns = 'Fallback' . uniqid();

        $files = [$parent = "$tempDir/Base.php"];
        file_put_contents($parent, "<?php\nnamespace $ns\\Model;\n\nuse Magento\\Framework\\App\\ObjectManager;\n\n"
            . "class Base\n{\n    public function __construct(\n        private \\Vendor\\A \$a,\n        ?\\Vendor\\Clock \$clock = null\n    ) {\n"
            . "        \$this->clock = \$clock ?? ObjectManager::getInstance()->get(\\Vendor\\Clock::class);\n    }\n}\n");
        foreach ($children as $name => $constructor) {
            $files[] = $path = "$tempDir/$name.php";
            file_put_contents($path, "<?php\nnamespace $ns\\Model;\n\nclass $name extends Base\n{\n$constructor}\n");
        }

        $processor = new UseOfObjectManager();
        ob_start();
        $processor->process(['php' => $files]);
        $report = $processor->getReport();
        ob_end_clean();
        array_map('unlink', $files);
        rmdir($tempDir);

        $entry = $report[0]['files'][0];
        $this->assertSame('replaceObjectManager', $report[0]['ruleId']);
        $this->assertStringContainsString($expectedInMessage, $entry['message']);
        $this->assertSame(
            ['parameter' => 'clock', 'subclasses' => count($children), 'notPassing' => $notPassing],
            $entry['metadata']['fallback']
        );
    }

    public static function fallbackProvider(): array
    {
        $passing = "    public function __construct(\\Vendor\\A \$a, \\Vendor\\Clock \$clock)\n    {\n"
            . "        parent::__construct(\$a, \$clock);\n    }\n";
        $notPassing = "    public function __construct(\\Vendor\\A \$a)\n    {\n        parent::__construct(\$a);\n    }\n";
        $nested = "    public function __construct(\\Vendor\\A \$a)\n    {\n        parent::__construct(\$this->wrap(\$a, 1));\n    }\n";

        return [
            'no subclass' => [[], 0, 'dead code'],
            'subclasses pass it or have no constructor' => [['Passing' => $passing, 'Inheriting' => ''], 0, 'dead code'],
            'some subclasses do not pass it' => [
                ['Passing' => $passing, 'Short' => $notPassing, 'Nested' => $nested],
                2,
                'live: 2 of 3 subclass(es)',
            ],
        ];
    }

    public function testPlainUsageHasNoFallbackNote(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_om_' . uniqid() . '.php';
        file_put_contents($file, "<?php\nnamespace Vendor\\Module\\Model;\n\nuse Magento\\Framework\\App\\ObjectManager;\n\n"
            . "class Plain\n{\n    public function run()\n    {\n        return ObjectManager::getInstance()->get(\\Vendor\\Clock::class);\n    }\n}\n");

        $processor = new UseOfObjectManager();
        ob_start();
        $processor->process(['php' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $entry = $report[0]['files'][0];
        $this->assertStringNotContainsString('fallback', $entry['message']);
        $this->assertArrayNotHasKey('fallback', $entry['metadata']);
    }

    public function testCallSpanningTwoLinesIsReportedOnItsFirstLine(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_om_' . uniqid() . '.php';
        file_put_contents($file, <<<'PHP'
<?php
declare(strict_types=1);

namespace Acme\Demo\Model;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Serialize\Serializer\FormData;

class Example
{
    private FormData $formDataSerializer;

    public function __construct(
        ?FormData $formDataSerializer = null
    ) {
        $this->formDataSerializer = $formDataSerializer ?: ObjectManager::getInstance()
            ->get(FormData::class);
    }
}
PHP);

        ob_start();
        $this->processor->process(['php' => [$file]]);
        $report = $this->processor->getReport();
        ob_end_clean();
        unlink($file);

        $lines = [];
        foreach ($report as $rule) {
            foreach ($rule['files'] as $entry) {
                $lines[] = $entry['startLine'];
            }
        }
        $this->assertContains(16, $lines);
        $this->assertNotContains(1, $lines);
    }
}
