<?php

namespace EasyAudit\Tests\Core\Scan\Util;

use EasyAudit\Core\Scan\Util\Classes;
use PHPUnit\Framework\TestCase;

class ClassesTest extends TestCase
{
    protected function setUp(): void
    {
        // Reset static state between tests
        $ref = new \ReflectionClass(Classes::class);

        $hierarchy = $ref->getProperty('hierarchy');
        $hierarchy->setAccessible(true);
        $hierarchy->setValue(null, ['children' => [], 'classToFile' => []]);

        $processedFiles = $ref->getProperty('processedFiles');
        $processedFiles->setAccessible(true);
        $processedFiles->setValue(null, []);
    }

    // --- parseImportedClasses() ---

    public function testParseImportedClassesWithUseStatements(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Catalog\Model\Product;
PHP;
        $result = Classes::parseImportedClasses($content);

        $this->assertArrayHasKey('ScopeConfigInterface', $result);
        $this->assertEquals('Magento\Framework\App\Config\ScopeConfigInterface', $result['ScopeConfigInterface']);
        $this->assertArrayHasKey('Product', $result);
        $this->assertEquals('Magento\Catalog\Model\Product', $result['Product']);
    }

    public function testParseImportedClassesWithAlias(): void
    {
        $content = <<<'PHP'
<?php
use Magento\Framework\Registry as CoreRegistry;
PHP;
        $result = Classes::parseImportedClasses($content);

        $this->assertArrayHasKey('CoreRegistry', $result);
        $this->assertEquals('Magento\Framework\Registry', $result['CoreRegistry']);
    }

    public function testParseImportedClassesNoImports(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

class MyClass {}
PHP;
        $result = Classes::parseImportedClasses($content);
        $this->assertEmpty($result);
    }

    // --- hasImportedClass() / hasImportedClasses() ---

    public function testHasImportedClassTrue(): void
    {
        $content = "<?php\nuse Magento\\Framework\\Registry;";
        $this->assertTrue(Classes::hasImportedClass('Magento\Framework\Registry', $content));
    }

    public function testHasImportedClassFalse(): void
    {
        $content = "<?php\nuse Magento\\Catalog\\Model\\Product;";
        $this->assertFalse(Classes::hasImportedClass('Magento\Framework\Registry', $content));
    }

    public function testHasImportedClassesReturnsTrue(): void
    {
        $content = "<?php\nuse Magento\\Framework\\Registry;";
        $this->assertTrue(Classes::hasImportedClasses([
            'Magento\Framework\Registry',
            'Magento\Framework\Other',
        ], $content));
    }

    public function testHasImportedClassesReturnsFalse(): void
    {
        $content = "<?php\nuse Magento\\Catalog\\Model\\Product;";
        $this->assertFalse(Classes::hasImportedClasses([
            'Magento\Framework\Registry',
            'Magento\Framework\Other',
        ], $content));
    }

    // --- isImportUsed() ---

    public function testIsImportUsedReturnsFalseWhenImportMissing(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Catalog\Model\Product;

class Foo
{
    public function run(): void
    {
        $p = new Product();
    }
}
PHP;
        $this->assertFalse(Classes::isImportUsed('Magento\Framework\Registry', $content));
    }

    public function testIsImportUsedReturnsFalseWhenShortNameOnlyOnUseLine(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\Registry;

class Foo
{
    public function run(): void
    {
    }
}
PHP;
        $this->assertFalse(Classes::isImportUsed('Magento\Framework\Registry', $content));
    }

    public function testIsImportUsedDetectsTypeHint(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\ObjectManagerInterface;

class Foo
{
    public function run(ObjectManagerInterface $om): void
    {
    }
}
PHP;
        $this->assertTrue(Classes::isImportUsed('Magento\Framework\ObjectManagerInterface', $content));
    }

    public function testIsImportUsedDetectsStaticCall(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\ObjectManager;

class Foo
{
    public function run(): void
    {
        $x = ObjectManager::getInstance();
    }
}
PHP;
        $this->assertTrue(Classes::isImportUsed('Magento\Framework\App\ObjectManager', $content));
    }

    public function testIsImportUsedRespectsAlias(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\ObjectManager as Om;

class Foo
{
    public function run(): void
    {
        $x = Om::getInstance();
    }
}
PHP;
        $this->assertTrue(Classes::isImportUsed('Magento\Framework\App\ObjectManager', $content));
    }

    public function testIsImportUsedDetectsLeadingBackslashFqcnWhenImported(): void
    {
        // Import is present; the body uses the FQCN form with a leading backslash.
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\ObjectManager;

class Foo
{
    public function run(): void
    {
        $x = \Magento\Framework\App\ObjectManager::getInstance();
    }
}
PHP;
        $this->assertTrue(Classes::isImportUsed('Magento\Framework\App\ObjectManager', $content));
    }

    public function testIsImportUsedIgnoresOccurrencesInStrippedUseBlock(): void
    {
        // Two use lines that both mention the short name 'ObjectManager' — the
        // target is imported, but the only short-name occurrences are on use
        // lines, so the import is not used.
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\ObjectManager;
use Some\Other\Namespace\ObjectManager as AliasedSameName;

class Foo
{
}
PHP;
        $this->assertFalse(Classes::isImportUsed('Magento\Framework\App\ObjectManager', $content));
    }

    public function testIsImportUsedWithPassthroughFlagIgnoresParentForwardedCtorParam(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\ObjectManagerInterface;

class Foo extends ParentClass
{
    public function __construct(ObjectManagerInterface $om)
    {
        parent::__construct($om);
    }
}
PHP;
        // Default: the type hint is a reference → used.
        $this->assertTrue(Classes::isImportUsed('Magento\Framework\ObjectManagerInterface', $content));
        // With passthrough flag: the only usage is a parent-passthrough param → not used.
        $this->assertFalse(
            Classes::isImportUsed('Magento\Framework\ObjectManagerInterface', $content, true)
        );
    }

    public function testIsImportUsedWithPassthroughFlagStillTrueWhenParamUsedInBody(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\ObjectManagerInterface;

class Foo extends ParentClass
{
    private $om;

    public function __construct(ObjectManagerInterface $om)
    {
        parent::__construct($om);
        $this->om = $om;
    }
}
PHP;
        $this->assertTrue(
            Classes::isImportUsed('Magento\Framework\ObjectManagerInterface', $content, true)
        );
    }

    // --- parseConstructorParameters() ---

    public function testParseConstructorParametersWithConstructor(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(ScopeConfigInterface $scopeConfig, LoggerInterface $logger)
    {
    }
}
PHP;
        $result = Classes::parseConstructorParameters($content);
        $this->assertCount(2, $result);
        $this->assertStringContainsString('ScopeConfigInterface', $result[0]);
        $this->assertStringContainsString('LoggerInterface', $result[1]);
    }

    public function testParseConstructorParametersReadsTheWholeSignature(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(
        #[Inject('a, b')] private readonly Foo $foo, # first (of many
        array $map = array('/config/(type|other)' => 'name', 'b' => 1),
        string $file = 'payment_{country}.xml', /* it's ) here */
        ?Bar $bar = null,
        \Closure|Baz $baz = new Baz(1, 2),
    ) {
        $this->map = $map;
    }
}
PHP;
        $this->assertSame([
            "#[Inject('a, b')] private readonly Foo \$foo",
            "array \$map = array('/config/(type|other)' => 'name', 'b' => 1)",
            "string \$file = 'payment_{country}.xml'",
            '?Bar $bar = null',
            '\Closure|Baz $baz = new Baz(1, 2)',
        ], Classes::parseConstructorParameters($content));
        $this->assertSame([], Classes::parseConstructorParameters('<?php class A { public function __construct() {} }'));
    }

    public function testGetConstructorParameterTypesKeepsOptionalParameters(): void
    {
        $content = <<<'PHP'
<?php
use Vendor\Shop\Bar;
class MyClass
{
    public function __construct(
        Foo $foo,
        ?Bar $bar = null,
        #[Lazy] private readonly ?Baz $baz = null,
        Qux $qux = new Qux(),
        ?int $count = null,
        Item ...$items
    ) {
    }
}
PHP;
        $this->assertSame(
            ['$foo' => 'Foo', '$bar' => '\Vendor\Shop\Bar', '$baz' => 'Baz', '$qux' => 'Qux', '$items' => 'Item'],
            Classes::getConstructorParameterTypes($content)
        );
    }

    public function testParseConstructorParametersWithoutConstructor(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function execute(): void {}
}
PHP;
        $result = Classes::parseConstructorParameters($content);
        $this->assertEmpty($result);
    }

    public function testParseConstructorParametersWithPromotedProperties(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(private ScopeConfigInterface $scopeConfig, protected LoggerInterface $logger)
    {
    }
}
PHP;
        $result = Classes::parseConstructorParameters($content);
        $this->assertCount(2, $result);
    }

    // --- extractClassName() ---

    public function testExtractClassNameWithNamespace(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module\Model;

class MyClass
{
}
PHP;
        $result = Classes::extractClassName($content);
        $this->assertEquals('Vendor\Module\Model\MyClass', $result);
    }

    public function testExtractClassNameWithoutNamespace(): void
    {
        $content = '<?php class OrphanClass {}';
        $result = Classes::extractClassName($content);
        $this->assertEquals('UnknownClass', $result);
    }

    // --- consolidateParameters() ---

    public function testConsolidateParametersSkipsBasicTypes(): void
    {
        $params = ['string $name', 'int $age', 'bool $active'];
        $result = Classes::consolidateParameters($params, []);
        $this->assertEmpty($result);
    }

    public function testConsolidateParametersResolvesImported(): void
    {
        $params = ['ScopeConfigInterface $scopeConfig'];
        $imports = ['ScopeConfigInterface' => 'Magento\Framework\App\Config\ScopeConfigInterface'];
        $result = Classes::consolidateParameters($params, $imports);

        $this->assertArrayHasKey('$scopeConfig', $result);
        $this->assertEquals('\Magento\Framework\App\Config\ScopeConfigInterface', $result['$scopeConfig']);
    }

    public function testConsolidateParametersWithPromotedAndVisibility(): void
    {
        $params = ['private ScopeConfigInterface $scopeConfig'];
        $imports = ['ScopeConfigInterface' => 'Magento\Framework\App\Config\ScopeConfigInterface'];
        $result = Classes::consolidateParameters($params, $imports);

        $this->assertArrayHasKey('$scopeConfig', $result);
    }

    public function testConsolidateParametersWithUnknownClass(): void
    {
        $params = ['SomeClass $obj'];
        $result = Classes::consolidateParameters($params, []);

        $this->assertArrayHasKey('$obj', $result);
        $this->assertEquals('SomeClass', $result['$obj']);
    }

    public function testParseConstructorParametersKeepsDefaultValuesHoldingCommentMarkers(): void
    {
        $content = "<?php\nclass A\n{\n    public function __construct(\n        string \$url = 'https://x.y', // the API (v2)\n"
            . "        /* the logger */\n        LoggerInterface \$logger\n    ) {\n    }\n}\n";

        $this->assertSame(
            ["string \$url = 'https://x.y'", 'LoggerInterface $logger'],
            Classes::parseConstructorParameters($content)
        );
    }

    // --- resolveShortClassName() ---

    public function testResolveShortClassNameFqcn(): void
    {
        $result = Classes::resolveShortClassName(
            'Magento\Catalog\Model\Product',
            '',
            'Vendor\Module'
        );
        $this->assertEquals('Magento\Catalog\Model\Product', $result);
    }

    public function testResolveShortClassNameFromUseStatement(): void
    {
        $content = "<?php\nuse Magento\\Catalog\\Model\\Product;";
        $result = Classes::resolveShortClassName('Product', $content, 'Vendor\Module');
        $this->assertEquals('Magento\Catalog\Model\Product', $result);
    }

    public function testResolveShortClassNameFallbackToNamespace(): void
    {
        $content = "<?php\nnamespace Vendor\\Module;";
        $result = Classes::resolveShortClassName('MyHelper', $content, 'Vendor\Module');
        $this->assertEquals('Vendor\Module\MyHelper', $result);
    }

    // --- getParentConstructorParams() ---

    public function testGetParentConstructorParamsFound(): void
    {
        $content = <<<'PHP'
<?php
class Child extends Parent
{
    public function __construct($foo, $bar)
    {
        parent::__construct($foo, $bar);
    }
}
PHP;
        $result = Classes::getParentConstructorParams($content);
        $this->assertEquals(['foo', 'bar'], $result);
    }

    public function testGetParentConstructorParamsNotFound(): void
    {
        $content = <<<'PHP'
<?php
class Child
{
    public function __construct($foo) {}
}
PHP;
        $result = Classes::getParentConstructorParams($content);
        $this->assertEmpty($result);
    }

    // --- getConstructorParameterTypes() ---

    public function testGetConstructorParameterTypes(): void
    {
        $content = <<<'PHP'
<?php
namespace Vendor\Module;

use Magento\Framework\App\Config\ScopeConfigInterface;

class MyClass
{
    public function __construct(ScopeConfigInterface $scopeConfig, string $name)
    {
    }
}
PHP;
        $result = Classes::getConstructorParameterTypes($content);

        $this->assertArrayHasKey('$scopeConfig', $result);
        $this->assertArrayNotHasKey('$name', $result); // basic type skipped
    }

    // --- buildClassHierarchy() and getChildren() ---

    public function testBuildClassHierarchyAndGetChildren(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_classes_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $parentContent = <<<'PHP'
<?php
namespace Test\Module\Model;

class ParentModel
{
}
PHP;
        $childContent = <<<'PHP'
<?php
namespace Test\Module\Model;

class ChildModel extends ParentModel
{
}
PHP;
        file_put_contents($tempDir . '/ParentModel.php', $parentContent);
        file_put_contents($tempDir . '/ChildModel.php', $childContent);

        Classes::buildClassHierarchy([
            $tempDir . '/ParentModel.php',
            $tempDir . '/ChildModel.php',
        ]);

        $children = Classes::getChildren('Test\Module\Model\ParentModel');
        $this->assertContains('Test\Module\Model\ChildModel', $children);

        unlink($tempDir . '/ParentModel.php');
        unlink($tempDir . '/ChildModel.php');
        rmdir($tempDir);
    }

    public function testGetChildrenThrowsWhenNoChildren(): void
    {
        $this->expectException(\EasyAudit\Exception\Scanner\NoChildrenException::class);
        Classes::getChildren('NonExistent\Class\Name');
    }

    public function testBuildClassHierarchySkipsNonExtendingClasses(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_classes_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module;

class StandaloneClass
{
    public function doSomething(): void {}
}
PHP;
        file_put_contents($tempDir . '/StandaloneClass.php', $content);

        Classes::buildClassHierarchy([$tempDir . '/StandaloneClass.php']);

        // Should not throw, standalone class has no parent-child relationship
        $this->expectException(\EasyAudit\Exception\Scanner\NoChildrenException::class);
        Classes::getChildren('Test\Module\StandaloneClass');

        unlink($tempDir . '/StandaloneClass.php');
        rmdir($tempDir);
    }

    public function testBuildClassHierarchySkipsDuplicateFiles(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_classes_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
namespace Test\Module;

class Child extends Parent
{
}
PHP;
        $file = $tempDir . '/Child.php';
        file_put_contents($file, $content);

        // Process the same file twice - should not error
        Classes::buildClassHierarchy([$file, $file]);
        $this->assertTrue(true);

        unlink($file);
        rmdir($tempDir);
    }

    // --- getInstantiation() ---

    public function testGetInstantiationPromotedProperty(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(private SomeClass $service)
    {
    }
}
PHP;
        $params = ['private SomeClass $service'];
        $result = Classes::getInstantiation($params, '$service', $content);
        $this->assertEquals('$this->service', $result);
    }

    public function testGetInstantiationAssignedProperty(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    private $myService;
    public function __construct(SomeClass $service)
    {
        $this->myService = $service;
    }
}
PHP;
        $params = ['SomeClass $service'];
        $result = Classes::getInstantiation($params, '$service', $content);
        $this->assertEquals('$this->myService', $result);
    }

    public function testGetInstantiationReturnsNullWhenNotFound(): void
    {
        $content = '<?php class A { public function __construct(B $b) {} }';
        $params = ['B $b'];
        $result = Classes::getInstantiation($params, '$other', $content);
        $this->assertNull($result);
    }

    public function testGetInstantiationThrowsWhenNotAssigned(): void
    {
        $this->expectException(\EasyAudit\Exception\Scanner\InstantiationNotFoundException::class);

        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(SomeClass $service)
    {
        // $service is not assigned anywhere
    }
}
PHP;
        $params = ['SomeClass $service'];
        Classes::getInstantiation($params, '$service', $content);
    }

    // --- resolveShortClassName() with alias ---

    public function testResolveShortClassNameWithAlias(): void
    {
        $content = "<?php\nuse Some\\Long\\Class as MyAlias;";
        $result = Classes::resolveShortClassName('MyAlias', $content, 'Vendor\Module');
        $this->assertEquals('Some\Long\Class', $result);
    }

    // --- extendsClass() ---

    public function testExtendsClassWithFullyQualifiedName(): void
    {
        $content = '<?php class Child extends \Magento\Framework\Model\AbstractModel {}';
        $this->assertTrue(Classes::extendsClass($content, 'Magento\Framework\Model\AbstractModel'));
    }

    public function testExtendsClassWithImportedShortName(): void
    {
        $content = "<?php\nuse Magento\\Framework\\Model\\AbstractModel;\nclass Child extends AbstractModel {}";
        $this->assertTrue(Classes::extendsClass($content, 'Magento\Framework\Model\AbstractModel'));
    }

    public function testExtendsClassReturnsFalseForUnrelatedClass(): void
    {
        $content = '<?php class Child extends SomeOtherClass {}';
        $this->assertFalse(Classes::extendsClass($content, 'Magento\Framework\Model\AbstractModel'));
    }

    // --- isFactoryClass() ---

    public function testIsFactoryClassTrue(): void
    {
        $content = '<?php class ProductFactory { }';
        $this->assertTrue(Classes::isFactoryClass($content));
    }

    public function testIsFactoryClassFalse(): void
    {
        $content = '<?php class ProductService { }';
        $this->assertFalse(Classes::isFactoryClass($content));
    }

    // --- isCommandClass() ---

    public function testIsCommandClassTrue(): void
    {
        $content = <<<'PHP'
<?php
use Symfony\Component\Console\Command\Command;
class MyCommand extends Command {}
PHP;
        $this->assertTrue(Classes::isCommandClass($content));
    }

    public function testIsCommandClassFalse(): void
    {
        $content = '<?php class SomeService { }';
        $this->assertFalse(Classes::isCommandClass($content));
    }

    // --- derivePropertyName() ---

    public function testDerivePropertyName(): void
    {
        $this->assertEquals('productFactory', Classes::derivePropertyName('Magento\Catalog\Model\ProductFactory'));
        $this->assertEquals('product', Classes::derivePropertyName('Product'));
    }

    // --- findClassDeclarationLine() ---

    // --- isControllerClass() ---

    public function testIsControllerClassWithHttpGetInterface(): void
    {
        $content = <<<'PHP'
<?php
use Magento\Framework\App\Action\HttpGetActionInterface;
class MyController implements HttpGetActionInterface {}
PHP;
        $this->assertTrue(Classes::isControllerClass($content));
    }

    public function testIsControllerClassWithBackendAction(): void
    {
        $content = <<<'PHP'
<?php
use Magento\Backend\App\Action;
class AdminController extends Action {}
PHP;
        $this->assertTrue(Classes::isControllerClass($content));
    }

    public function testIsControllerClassFalse(): void
    {
        $content = '<?php class SomeModel { }';
        $this->assertFalse(Classes::isControllerClass($content));
    }

    // --- parseConstructorParameters with comments ---

    public function testParseConstructorSkipsComments(): void
    {
        $content = <<<'PHP'
<?php
class MyClass
{
    public function __construct(
        SomeClass $service, // $context is not needed
        OtherClass $other
    ) {
    }
}
PHP;
        $result = Classes::parseConstructorParameters($content);
        $this->assertCount(2, $result);
        // Comments should be stripped, not pollute param parsing
        $this->assertStringNotContainsString('//', $result[0]);
    }

    public function testConsolidateSkipsInvalidTokens(): void
    {
        // Simulate tokens that look like comment/variable fragments
        $params = ['$variable', '[] $arr', 'SomeClass $service'];
        $result = Classes::consolidateParameters($params, []);

        // Only SomeClass should survive
        $this->assertCount(1, $result);
        $this->assertArrayHasKey('$service', $result);
    }

    public function testFindClassDeclarationLine(): void
    {
        $content = "<?php\nnamespace Test;\n\nclass MyChild extends AbstractModel\n{\n}";
        $result = Classes::findClassDeclarationLine($content, 'Magento\Framework\Model\AbstractModel');
        $this->assertEquals(4, $result);
    }

    public function testResolveShortClassNameThroughImportedNamespace(): void
    {
        $content = "<?php\nuse Magento\\Backend\\App;\nuse Vendor\\Lib as Tools;";
        $this->assertSame('Magento\Backend\App\Action', Classes::resolveShortClassName('App\Action', $content, 'V\M'));
        $this->assertSame('Vendor\Lib\A\B', Classes::resolveShortClassName('Tools\A\B', $content, 'V\M'));
        // A leading backslash is always absolute, whatever is imported
        $this->assertSame('App\Action', Classes::resolveShortClassName('\App\Action', $content, 'V\M'));
    }

    public function testGetLineageStopsAtTheFirstClassOutsideTheScan(): void
    {
        $dir = sys_get_temp_dir() . '/easyaudit_lineage_' . uniqid();
        mkdir($dir);
        file_put_contents("$dir/A.php", "<?php\nnamespace Lin;\nclass A extends B\n{\n}\n");
        file_put_contents("$dir/B.php", "<?php\nnamespace Lin;\nabstract class B extends \\Outside\\C\n{\n}\n");
        Classes::buildClassHierarchy(["$dir/A.php", "$dir/B.php"]);

        $this->assertSame(['files' => ["$dir/A.php", "$dir/B.php"], 'root' => 'Outside\C'], Classes::getLineage('Lin\A'));
        $this->assertSame(['files' => ["$dir/A.php"], 'root' => 'Lin\B'], Classes::getLineage('Lin\A', ['Lin\B']));
        $this->assertSame(['files' => [], 'root' => null], Classes::getLineage('Lin\Unknown'));

        array_map('unlink', glob("$dir/*.php"));
        rmdir($dir);
    }
}
