<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Classes;
use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Modules;
use EasyAudit\Core\Scan\Util\Types;
use EasyAudit\Service\ClassToProxy;
use EasyAudit\Service\CliWriter;

/**
 * Class SpecificClassInjection
 *
 * Detects problematic class injections in constructors.
 * In Magento 2, certain classes should never be injected directly:
 * - Collections must use Factory
 * - Repositories must use Interface
 * - Models implementing API interfaces should inject the interface instead
 * - Resource Models should be replaced with Repository pattern
 *
 * This helps maintain proper abstraction, allows preferences to work correctly,
 * and follows Magento 2 coding standards.
 *
 * @package EasyAudit\Core\Scan\Processor
 */
class SpecificClassInjection extends AbstractProcessor
{
    /**
     * Rule configurations for each violation type
     */
    private const RULE_CONFIGS = [
        'collection' => [
            'ruleId' => 'collectionMustUseFactory',
            'name' => 'Collection Must Use Factory',
            'shortDescription' => 'Collections must not be injected directly',
            'longDescription' => 'Detects direct collection class injection in constructors.
Impact: The collection is instantiated at construction time, loading its state eagerly. This wastes resources when the collection is not always needed and prevents fresh queries on subsequent calls.
Why change: The factory pattern exists specifically to control collection instantiation and ensure each usage gets a clean query builder.
How to fix: Inject the CollectionFactory instead and call create() when the collection is actually needed.',
            'label' => 'Collections without factory',
            'severity' => 'high',
            'concepts' => ['factory_pattern'],
        ],
        'repository' => [
            'ruleId' => 'repositoryMustUseInterface',
            'name' => 'Repository Must Use Interface',
            'shortDescription' => 'Repositories must use interface injection',
            'longDescription' => 'Detects concrete repository class injection instead of its interface.
Impact: DI preferences on the repository interface are ignored. Other modules cannot substitute the implementation, and unit tests cannot mock it via interface.
Why change: Repositories are designed to be consumed through their interface. Concrete injection breaks this contract and prevents the DI system from working as intended.
How to fix: Type the constructor parameter to the repository interface (e.g., ProductRepositoryInterface).',
            'label' => 'Repositories without interface',
            'severity' => 'high',
            'concepts' => ['repository_pattern', 'di_preference'],
        ],
        'modelWithInterface' => [
            'ruleId' => 'modelUseApiInterface',
            'name' => 'Model Should Use API Interface',
            'shortDescription' => 'Models with API interfaces should inject the interface',
            'longDescription' => 'Detects concrete model injection when an API data interface is available.
Impact: Preferences on the API interface are ignored, and test doubles cannot be substituted. The consumer is coupled to the persistence layer instead of the data contract.
Why change: API interfaces define the public data contract. Injecting the concrete model bypasses this abstraction and tightens coupling unnecessarily.
How to fix: Inject the API data interface instead of the concrete model class.',
            'label' => 'Models should use API interface',
            'severity' => 'high',
            'concepts' => ['di_preference'],
        ],
        'resourceModel' => [
            'ruleId' => 'noResourceModelInjection',
            'name' => 'Resource Model Should Not Be Injected',
            'shortDescription' => 'Resource models should use repository pattern',
            'longDescription' => 'Detects direct resource model injection in constructors.
Impact: Resource models represent the raw database layer. Injecting them directly couples business logic to the persistence implementation, bypassing the repository\'s validation and event dispatch.
Why change: The repository pattern provides a clean separation between business logic and persistence. Direct resource model access breaks this boundary.
How to fix: Use the repository pattern instead of direct resource model injection.',
            'label' => 'Resource models injected',
            'severity' => 'medium',
            'concepts' => ['resource_model', 'repository_pattern'],
        ],
        'statefulModel' => [
            'ruleId' => 'statefulModelInjection',
            'name' => 'Stateful Model Injected Directly',
            'shortDescription' => 'Model extending AbstractModel is stateful and should use a Factory.',
            'longDescription' => 'Detects direct injection of classes extending AbstractModel.
Impact: AbstractModel instances hold mutable state (loaded database rows). When injected directly, the same instance is shared across all callers, causing stale data and side effects.
Why change: Shared mutable state across a request leads to subtle bugs that are hard to trace and impossible to reproduce reliably in tests.
How to fix: Inject a Factory and call create() to get fresh instances when needed.',
            'label' => 'Stateful models without factory',
            'severity' => 'medium',
            'concepts' => ['stateful', 'di_preference', 'abstract_model'],
        ],
        'statefulBuilder' => [
            'ruleId' => 'statefulBuilderInjection',
            'name' => 'Stateful Builder Injection',
            'shortDescription' => 'Stateful builders should be injected via their factory',
            'longDescription' => 'Detects direct injection of stateful Magento builders (FilterBuilder, '
                . 'FilterGroupBuilder, SortOrderBuilder) instead of their factory.' . "\n"
                . 'Impact: the builder instance is shared by every method of the host service. While '
                . 'Magento\'s Builder base class resets its internal data on create(), the shared instance '
                . 'still couples unrelated operations through a mutable object. This makes the data flow '
                . 'harder to trace, complicates reuse in long-running or concurrent contexts, and goes '
                . 'against the framework convention.' . "\n"
                . 'Why change: the factory is the API recommended by Magento for these classes. Using it '
                . 'aligns the code with framework conventions and guarantees that no consumer depends on '
                . 'a state shared with another caller.' . "\n"
                . 'How to fix: replace the FooBuilder injection with FooBuilderFactory and call '
                . '$this->fooBuilderFactory->create() at the start of each method that builds a filter, '
                . 'a filter group, or a sort order.',
            'label' => 'Stateful builders without factory',
            'severity' => 'low',
            'concepts' => ['stateful', 'factory_pattern', 'search_criteria'],
        ],
        'block' => [
            'ruleId' => 'blockInjection',
            'name' => 'Block Injected as a Dependency',
            'shortDescription' => 'Blocks should not be injected into other classes',
            'longDescription' => 'Detects Block classes injected into constructors.' . "\n"
                . 'Impact: a Block belongs to the layout and carries rendering state (template, layout, '
                . 'data set by layout XML). Injected through DI it is created outside the layout, without '
                . 'that context, and used as a helper. The consumer becomes coupled to the presentation '
                . 'layer and to the heavy Block context.' . "\n"
                . 'Why change: logic shared between a Block and other classes is not presentation logic. '
                . 'Keeping it in a Block makes it hard to test and to reuse outside a page render.' . "\n"
                . 'How to fix: move the shared logic to a ViewModel or a service class and inject that '
                . 'instead. To render a block from PHP, create it through the layout '
                . '(LayoutInterface::createBlock()).',
            'label' => 'Blocks injected as dependencies',
            'severity' => 'medium',
            'concepts' => ['view_model'],
        ],
        'genericClass' => [
            'ruleId' => 'specificClassInjection',
            'name' => 'Specific Class Injection',
            'shortDescription' => 'Consider using factory, builder, or interface',
            'longDescription' => 'Detects concrete class injection where an interface or factory would be more appropriate.
Impact: Tight coupling to a specific implementation reduces substitutability and makes unit testing harder. This pattern accumulates across a codebase and increases the cost of refactoring.
Why change: Proper abstraction through interfaces and factories is a core Magento 2 design principle that enables DI preferences, testing, and extensibility.
How to fix: Use a factory, builder, or interface instead. This automatic scan may have false positives — verify manually.',
            'label' => 'Generic specific class injections',
            'severity' => 'medium',
        ],
    ];

    /**
     * Classes that are always ignored (legitimate specific class injections)
     */
    private const IGNORED_CLASSES = [
        'Magento\Eav\Model\Validator\Attribute\Backend',
        'Magento\Eav\Model\Config',
        'Magento\Eav\Model\Entity\Attribute\Config',
        'Magento\Cms\Model\Page',
        'Magento\Theme\Block\Html\Header\Logo',
        'Magento\Catalog\Model\Product\Visibility',
        'Magento\Catalog\Model\Product\Attribute\Source\Status',
        'Magento\Catalog\Model\Product\Type',
        'Magento\Catalog\Model\Product\Media\Config',
        'Magento\CatalogInventory\Model\Stock',
        'Magento\Sales\Model\Order\Status',
        'Magento\Sales\Model\Order\Config',
        'Magento\Sales\Model\Order\StatusFactory',
        'Magento\Customer\Model\Group',
        'Magento\Customer\Model\Customer\Attribute\Source\Group',
        'Magento\Store\Model\StoreManager',
        'Magento\Store\Model\Store',
        'Magento\Indexer\Model\Indexer\State',
        'Magento\Tax\Model\Calculation',
        'Magento\Tax\Model\Config',
        'Magento\Directory\Model\Currency',
        'Magento\Directory\Model\Country',
        'Magento\Directory\Model\Region',
        'Magento\Quote\Model\Quote\Address\RateResult\Method',
        'Magento\Quote\Model\Quote\Item\Option',
        'Magento\Config\Model\Config\Structure',
    ];

    /**
     * Substrings that indicate an argument should be ignored
     */
    private const IGNORED_SUBSTRINGS = [
        'Magento\Framework', 'Context', 'Session', 'Helper', 'Stdlib', 'Serializer', 'Generator',
        'AbstractModel', 'AbstractExtensibleModel',
    ];

    /**
     * Suffixes that indicate a legitimate injection pattern
     */
    private const LEGITIMATE_SUFFIXES = ['Interface', 'Factory', 'Provider', 'Resolver', 'Pool', 'Logger', 'Config', 'Builder', 'Emulation', 'Reader', 'Service', 'Settings'];

    /**
     * Marker or generic interfaces: implementing only these gives nothing more specific to inject.
     */
    private const MARKER_INTERFACES = [
        'Magento\Framework\View\Element\Block\ArgumentInterface',
        'Magento\Framework\Data\OptionSourceInterface',
        'Magento\Framework\Option\ArrayInterface',
    ];

    /**
     * Namespace segments of classes that are injected as concrete classes by convention
     * (ViewModels, option source models). Used when the class is outside the scanned code.
     */
    private const CONCRETE_BY_CONVENTION = ['\\ViewModel\\', '\\Source\\'];

    /**
     * Stateful framework builders that must be injected via their factory.
     * Closed list — SearchCriteriaBuilder is intentionally excluded as the canonical public API.
     */
    private const STATEFUL_BUILDERS = [
        'Magento\Framework\Api\FilterBuilder',
        'Magento\Framework\Api\Search\FilterGroupBuilder',
        'Magento\Framework\Api\SortOrderBuilder',
    ];


    /**
     * Results organized by violation type
     */
    private array $resultsByCategory = [];

    private array $classContentCache = [];

    public function getIdentifier(): string
    {
        return 'specificClassInjection';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Specific Class Injection';
    }

    public function getMessage(): string
    {
        return 'Detects problematic direct class injections that should use factories, interfaces, or repositories instead.';
    }

    public function getLongDescription(): string
    {
        return 'Flags concrete class injections where interfaces or factories should be used.' . "\n"
            . 'Impact: Concrete injection tightly couples the dependent class to a specific '
            . 'implementation, reducing substitutability and making unit testing significantly harder. '
            . 'When concrete classes accumulate across a codebase, the cost of any refactoring '
            . 'increases.' . "\n"
            . 'Why change: Collections injected directly bypass the factory pattern designed to control '
            . 'instantiation. Repositories typed to concrete classes prevent preference-based '
            . 'substitution. Direct model injection ignores API interfaces meant for decoupling.' . "\n"
            . 'How to fix: Inject CollectionFactory instead of Collection. Type repositories to their '
            . 'interface (e.g., ProductRepositoryInterface). Inject API data interfaces instead of '
            . 'concrete models. Replace direct ResourceModel injection with the repository pattern.';
    }

    /**
     * Process PHP files to detect specific class injection issues
     */
    public function process(array $files): void
    {
        if (empty($files['php'])) {
            return;
        }

        // Build class hierarchy for resolveClassToFile() used by statefulModel detection
        Classes::buildClassHierarchy($files['php']);

        foreach ($files['php'] as $file) {
            $fileContent = file_get_contents($file);
            if ($fileContent === false || !str_contains($fileContent, '__construct')) {
                continue;
            }
            $this->analyzeFile($file, $fileContent);
        }

        foreach (self::RULE_CONFIGS as $category => $config) {
            if (!empty($this->resultsByCategory[$category])) {
                CliWriter::resultLine(
                    $config['label'],
                    count($this->resultsByCategory[$category]),
                    $config['severity']
                );
            }
        }
    }

    /**
     * Analyze a single file for specific class injection issues
     */
    private function analyzeFile(string $file, string $fileContent): void
    {
        if (Classes::isFactoryClass($fileContent) || Classes::isCommandClass($fileContent)) {
            return;
        }

        if (Modules::isSetupDirectory($file)) {
            return;
        }

        $constructorParameters = Classes::parseConstructorParameters($fileContent);
        if (empty($constructorParameters)) {
            return;
        }

        $importedClasses = Classes::parseImportedClasses($fileContent);
        $consolidatedParameters = Classes::consolidateParameters($constructorParameters, $importedClasses);

        if (empty($consolidatedParameters)) {
            return;
        }

        $className = Classes::extractClassName($fileContent);
        $namespace = preg_match('/namespace\s+([^;]+);/', $fileContent, $nsMatch) ? trim($nsMatch[1]) : '';
        $constructorLine = Content::getLineNumber($fileContent, '__construct');
        // Use constructorLine - 1 so single-line constructors include the parameter on the same line
        $searchAfterLine = max(0, $constructorLine - 1);

        foreach ($consolidatedParameters as $paramName => $paramClass) {
            if (Classes::isParentPassthrough($fileContent, $paramName)) {
                continue;
            }
            // A short name without import belongs to the namespace of the file
            if ($namespace !== '' && !str_contains($paramClass, '\\')) {
                $paramClass = '\\' . $namespace . '\\' . $paramClass;
            }
            $this->analyzeParameter($file, $fileContent, $className, $paramName, $paramClass, $searchAfterLine);
        }
    }

    /**
     * Analyze a single constructor parameter
     */
    private function analyzeParameter(
        string $file,
        string $fileContent,
        string $className,
        string $paramName,
        string $paramClass,
        int $constructorLine = 0
    ): void {
        if (in_array($paramClass, self::IGNORED_CLASSES, true)) {
            return;
        }

        if (in_array(ltrim($paramClass, '\\'), self::STATEFUL_BUILDERS, true)) {
            $lineNumber = Content::getLineNumber($fileContent, $paramName, $constructorLine);
            $this->addStatefulBuilderError($file, $lineNumber, $paramName, $paramClass);
            return;
        }

        if ($this->isArgumentIgnored($paramClass)) {
            return;
        }

        $lineNumber = Content::getLineNumber($fileContent, $paramName, $constructorLine);

        if ($this->handleModelViolation($file, $lineNumber, $paramName, $paramClass, $className, $fileContent)) {
            return;
        }

        if (str_contains($paramClass, '\\Block\\')) {
            $message = sprintf(
                'Block "%s" injected in %s. A Block belongs to the layout: move the logic needed here '
                . 'to a ViewModel or a service and inject that instead.',
                $paramClass,
                $paramName
            );
            $this->addViolation('block', $file, $lineNumber, $message, 'medium');
            return;
        }
        if (!Types::isNonMagentoLibrary($paramClass)) {
            $this->addGenericClassViolation($file, $lineNumber, $paramName, $paramClass);
        }
    }

    /**
     * Report a concrete class injection, graded by what the class offers to inject instead.
     */
    private function addGenericClassViolation(string $file, int $lineNumber, string $paramName, string $paramClass): void
    {
        $severity = 'medium';
        $message = sprintf(
            'Specific class "%s" injected in %s. Consider using a factory, builder, or '
            . 'interface instead. (Note: This is a suggestion - manual verification recommended)',
            $paramClass,
            $paramName
        );

        $classContent = $this->getScannedClassContent($paramClass);
        if ($classContent === null) {
            // Class outside the scanned code: only naming conventions are available
            if (Types::matchesSubstring($paramClass, self::CONCRETE_BY_CONVENTION)) {
                return;
            }
        } else {
            $interfaces = Classes::getImplementedInterfaces($classContent);
            $serviceInterfaces = array_values(array_diff($interfaces, self::MARKER_INTERFACES));
            if (!empty($interfaces) && empty($serviceInterfaces)) {
                // ViewModels, option sources: only a marker interface, nothing more specific to inject
                return;
            }
            if (empty($interfaces)) {
                $severity = 'low';
                $message = sprintf(
                    'Specific class "%s" injected in %s. The class declares no interface, so there is '
                    . 'nothing else to inject. Extract one only if it needs to be substituted.',
                    $paramClass,
                    $paramName
                );
            } else {
                $message = sprintf(
                    'Specific class "%s" injected in %s although it implements "%s". Inject the interface instead.',
                    $paramClass,
                    $paramName,
                    implode('", "', $serviceInterfaces)
                );
            }
        }

        $this->addViolation(
            'genericClass',
            $file,
            $lineNumber,
            $message,
            $severity,
            ['specificClasses' => [$paramClass => $paramName]]
        );
    }

    /**
     * Get the content of an injected class when it is part of the scanned code.
     */
    private function getScannedClassContent(string $paramClass): ?string
    {
        $classFile = Classes::getScannedClassFile($paramClass);
        if ($classFile === null) {
            return null;
        }
        if (!array_key_exists($classFile, $this->classContentCache)) {
            $read = @file_get_contents($classFile);
            $this->classContentCache[$classFile] = $read === false ? null : $read;
        }
        return $this->classContentCache[$classFile];
    }

    /**
     * Handle model-specific violations (collection, repository, API interface, resource model)
     * Returns true if a violation was recorded
     */
    private function handleModelViolation(
        string $file,
        int $lineNumber,
        string $paramName,
        string $paramClass,
        string $className,
        string $fileContent = ''
    ): bool {
        $handled = false;
        $shouldCheckModel = false;

        if (Types::isCollectionType($paramClass)) {
            if ($fileContent !== '' && !Classes::extendsClass($fileContent, 'Magento\Framework\Model\AbstractModel')) {
                $this->addCollectionError($file, $lineNumber, $paramName, $paramClass);
            }
            $handled = true;
            $shouldCheckModel = true;
        }

        if (Types::isRepository($paramClass)) {
            $this->addRepositoryError($file, $lineNumber, $paramName, $paramClass);
            $handled = true;
            $shouldCheckModel = true;
        }

        if (Types::hasApiInterface($paramClass)) {
            $interfaceName = Types::getApiInterface($paramClass);
            $message = sprintf(
                'Model "%s" implements an API interface but is injected as concrete class in %s. '
                . 'Inject the API interface instead to respect preferences and coding standards.',
                $paramClass,
                $paramName
            );
            $this->addViolation(
                'modelWithInterface',
                $file,
                $lineNumber,
                $message,
                'high',
                ['models' => [$paramClass => ['interface' => $interfaceName]]]
            );
            $handled = true;
        }

        if (!$shouldCheckModel && Types::isResourceModel($paramClass)) {
            if ($this->shouldFlagResourceModel($paramClass, $className)) {
                $message = sprintf(
                    'Resource Model "%s" injected in %s. Resource models should not be directly '
                    . 'injected. Use a repository instead for better separation of concerns. '
                    . '(Manual refactoring required - no auto-fix available)',
                    $paramClass,
                    $paramName
                );
                $this->addViolation('resourceModel', $file, $lineNumber, $message, 'medium');
            }
            // Always handled — legitimate resource model injections shouldn't trigger generic rule
            $handled = true;
        }

        if (!$handled && defined('EA_SCAN_PATH')) {
            $classFile = Classes::resolveClassToFile(ltrim($paramClass, '\\'));
            if ($classFile !== null) {
                if (!array_key_exists($classFile, $this->classContentCache)) {
                    $read = @file_get_contents($classFile);
                    $this->classContentCache[$classFile] = $read === false ? null : $read;
                }
                $classContent = $this->classContentCache[$classFile];
                if ($classContent !== null && (
                    Classes::extendsClass($classContent, 'Magento\Framework\Model\AbstractModel')
                    || Classes::extendsClass($classContent, 'Magento\Framework\Model\AbstractExtensibleModel')
                )) {
                    $message = sprintf(
                        'Stateful model "%s" injected in %s. This class extends AbstractModel '
                        . 'and holds mutable state. Use "%sFactory" to create fresh instances.',
                        $paramClass,
                        $paramName,
                        $paramClass
                    );
                    $this->addViolation('statefulModel', $file, $lineNumber, $message, 'medium',
                        ['specificClasses' => [$paramClass => $paramName]]);
                    $handled = true;
                }
            }
        }

        return $handled;
    }

    /**
     * Check if resource model should be flagged
     */
    private function shouldFlagResourceModel(string $paramClass, string $className): bool
    {
        return !Types::isResourceModel($className)
            && !Types::isRepository($className);
    }

    /**
     * Check if argument should be ignored
     */
    private function isArgumentIgnored(string $className): bool
    {
        if (
            in_array($className, Classes::BASIC_TYPES, true) ||
            Types::matchesSuffix($className, self::LEGITIMATE_SUFFIXES) ||
            Types::matchesSubstring($className, self::IGNORED_SUBSTRINGS)
        ) {
            return true;
        }

        return ClassToProxy::isRequired($className);
    }

    /**
     * Add error methods - unified approach
     */
    private function addViolation(string $category, string $file, int $line, string $message, string $severity, array $extra = []): void
    {
        $this->resultsByCategory[$category][] = Formater::formatError($file, $line, $message, $severity, 0, $extra);
        $this->foundCount++;
    }

    private function addCollectionError(string $file, int $lineNumber, string $paramName, string $paramClass): void
    {
        $message = sprintf(
            'Collection "%s" injected in %s. Collections must use Factory pattern. Inject "%sFactory" instead.',
            $paramClass,
            $paramName,
            $paramClass
        );
        $this->addViolation(
            'collection',
            $file,
            $lineNumber,
            $message,
            'high',
            ['collections' => [$paramClass => $paramName]]
        );
    }

    private function addRepositoryError(string $file, int $lineNumber, string $paramName, string $paramClass): void
    {
        // Repositories under Model\\ResourceModel (e.g. Customer) expose their interface directly under Api\\
        if (preg_match('/^(.+)\\\\Model\\\\(?:ResourceModel\\\\)?(.+)Repository$/', $paramClass, $matches)) {
            $interfaceName = $matches[1] . '\\Api\\' . $matches[2] . 'RepositoryInterface';
        } else {
            $interfaceName = $paramClass . 'Interface';
        }

        $message = sprintf(
            'Repository "%s" injected as concrete class in %s. Use interface "%s" instead.',
            $paramClass,
            $paramName,
            $interfaceName
        );
        $this->addViolation(
            'repository',
            $file,
            $lineNumber,
            $message,
            'high',
            ['repositories' => [$paramClass => ['interface' => $interfaceName]]]
        );
    }

    private function addStatefulBuilderError(
        string $file,
        int $lineNumber,
        string $paramName,
        string $paramClass
    ): void {
        $factoryClass = $paramClass . 'Factory';
        $factoryProperty = Classes::derivePropertyName($paramClass) . 'Factory';

        $message = sprintf(
            'Stateful builder "%s" injected as %s. Inject "%s" and call create() instead.',
            $paramClass,
            $paramName,
            $factoryClass
        );

        $this->addViolation(
            'statefulBuilder',
            $file,
            $lineNumber,
            $message,
            'low',
            ['builders' => [$paramClass => ['factory' => $factoryClass, 'property' => $factoryProperty]]]
        );
    }

    /**
     * Generate report with separate entries for each violation type
     */
    public function getReport(): array
    {
        $report = [];

        foreach (self::RULE_CONFIGS as $category => $config) {
            if (!empty($this->resultsByCategory[$category])) {
                $report[] = [
                    'ruleId' => $config['ruleId'],
                    'name' => $config['name'],
                    'shortDescription' => $config['shortDescription'],
                    'longDescription' => $config['longDescription'],
                    'concepts' => $config['concepts'] ?? [],
                    'files' => $this->consolidateResults($this->resultsByCategory[$category]),
                ];
            }
        }

        return $report;
    }
}
