<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Classes;
use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Modules;
use EasyAudit\Core\Scan\Util\Types;
use EasyAudit\Core\Scan\Util\Xml;
use EasyAudit\Service\ClassToProxy;

/**
 * Class ProxyForHeavyClasses
 *
 * This processor checks if heavy classes (like Session) are injected without proxies.
 * Heavy classes should use proxies to avoid instantiation overhead when they're not used.
 *
 * @package EasyAudit\Core\Scan\Processor
 */
class ProxyForHeavyClasses extends AbstractProcessor
{
    protected const CONCEPTS = ['proxy', 'di_preference'];

    /**
     * Classes that are considered "heavy" and should use proxies (pattern matching)
     */
    private array $heavyClassPatterns = [
        'Session',
    ];

    private ClassToProxy $classToProxy;

    /**
     * Classes declared as a job instance in a crontab.xml (class name => true)
     */
    private array $cronJobClasses = [];

    /**
     * Block and ViewModel classes referenced from a default.xml layout: built on every page (class name => true)
     */
    private array $everyPageClasses = [];

    public function __construct()
    {
        $this->classToProxy = new ClassToProxy();
    }

    public function getIdentifier(): string
    {
        return 'noProxyUsedForHeavyClasses';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getReport(): array
    {
        $report = [];

        if (!empty($this->results)) {
            $cnt = count($this->results);
            echo "  \033[33m!\033[0m Classes without proxy for heavy dependencies: ";
            echo "\033[1;33m" . $cnt . "\033[0m\n";
            $report[] = [
                'ruleId' => 'noProxyUsedForHeavyClasses',
                'name' => 'No Proxy for Heavy Classes',
                'shortDescription' => 'Heavy classes injected without proxy configuration.',
                'longDescription' => 'Detects heavy classes (Session, Collection, ResourceModel) '
                    . 'injected without proxy configuration.' . "\n"
                    . 'Impact: These classes trigger database connections, configuration reads, or '
                    . 'session initialization at construction time. Without a proxy, this cost is '
                    . 'paid even when the dependency is never used.' . "\n"
                    . 'Why change: On widely instantiated parent classes, the cascading effect on '
                    . 'memory and initialization time is substantial and entirely avoidable.' . "\n"
                    . 'How to fix: Add proxy configuration in di.xml: <argument name="paramName" '
                    . 'xsi:type="object">Heavy\Class\Proxy</argument>.',
                'concepts' => self::CONCEPTS,
                'files' => $this->consolidateResults($this->results),
            ];
        }

        return $report;
    }

    public function getMessage(): string
    {
        return 'Checks if heavy classes (Session, Collection, ResourceModel) are injected without proxies.';
    }

    public function process(array $files): void
    {
        if (empty($files['php']) || empty($files['di'])) {
            return;
        }

        // First, index all di.xml files for quick lookup
        $diXmlFiles = $files['di'];
        $this->cronJobClasses = $this->collectCronJobClasses($files['xml'] ?? []);
        $this->everyPageClasses = $this->collectDefaultHandleClasses($files['xml'] ?? []);
        // Needed to recognise controllers that extend an intermediate class of the module
        Classes::buildClassHierarchy($files['php']);

        // Process each PHP file
        foreach ($files['php'] as $file) {
            $this->processPhpFile($file, $diXmlFiles);
        }
    }

    /**
     * Process a PHP file to check for heavy class injections
     */
    private function processPhpFile(string $file, array $diXmlFiles): void
    {
        // Skip test files
        if (str_contains($file, '/Test/') || str_contains($file, '/tests/')) {
            return;
        }

        $fileContent = file_get_contents($file);
        if ($fileContent === false) {
            return;
        }

        // Skip controller classes (non-shared, always execute dependencies)
        if (Classes::isControllerInHierarchy($fileContent)) {
            return;
        }

        // Get class name from file
        $className = Classes::extractClassName($fileContent);
        if ($className === 'UnknownClass') {
            return;
        }

        // Skip cron job classes: only instantiated to run their job, and no session starts under CLI
        if (isset($this->cronJobClasses[$className])) {
            return;
        }

        // Parse constructor parameters
        $constructorParameters = Classes::parseConstructorParameters($fileContent);
        if (empty($constructorParameters)) {
            return;
        }

        // Parse imported classes
        $importedClasses = Classes::parseImportedClasses($fileContent);

        // Consolidate to get full class names
        $consolidatedParameters = Classes::consolidateParameters($constructorParameters, $importedClasses);

        // Check each parameter for heavy classes
        foreach ($consolidatedParameters as $paramName => $paramClassName) {
            if ($this->isHeavyClass($paramClassName)) {
                // Check if proxy is configured in di.xml
                if (!$this->hasProxyInDiXml($className, $paramName, $paramClassName, $diXmlFiles)) {
                    $this->foundCount++;
                    $lineNumber = Content::getLineNumber($fileContent, $paramName);
                    $diFile = Modules::findDiXmlForFile($file);

                    $msg = "Class '$className' injects heavy class '$paramClassName' "
                        . "(parameter $paramName) without a proxy. Consider configuring a "
                        . "proxy in di.xml to improve performance.";
                    $everyPage = isset($this->everyPageClasses[$className]);
                    if ($everyPage) {
                        $msg .= " The class is referenced from the default layout handle, so it is "
                            . "instantiated on every page: handle this one first.";
                    }
                    $this->results[] = Formater::formatError(
                        $file,
                        $lineNumber,
                        $msg,
                        'high',
                        0,
                        [
                            'diFile' => $diFile,
                            'type' => $className,
                            'argument' => ltrim($paramName, '$'),
                            'proxy' => $paramClassName . '\Proxy',
                            'everyPage' => $everyPage,
                        ]
                    );
                }
            }
        }
    }

    /**
     * Collect the block classes and object arguments (ViewModels) declared in default.xml layout files
     */
    private function collectDefaultHandleClasses(array $xmlFiles): array
    {
        $classes = [];
        foreach ($xmlFiles as $xmlFile) {
            if (basename($xmlFile) !== 'default.xml') {
                continue;
            }
            $xml = Xml::loadFile($xmlFile);
            if ($xml === false) {
                continue;
            }
            $nodes = array_merge(
                $xml->xpath('//block/@class') ?: [],
                $xml->xpath('//argument[@*[local-name()="type"]="object"]') ?: []
            );
            foreach ($nodes as $node) {
                $class = ltrim(trim((string)$node), '\\');
                if ($class !== '') {
                    $classes[$class] = true;
                }
            }
        }
        return $classes;
    }

    /**
     * Collect the classes declared as job instance in crontab.xml files
     */
    private function collectCronJobClasses(array $xmlFiles): array
    {
        $classes = [];
        foreach ($xmlFiles as $xmlFile) {
            if (basename($xmlFile) !== 'crontab.xml') {
                continue;
            }
            $xml = Xml::loadFile($xmlFile);
            if ($xml === false) {
                continue;
            }
            foreach ($xml->xpath('//job') as $job) {
                $instance = ltrim((string)$job['instance'], '\\');
                if ($instance !== '') {
                    $classes[$instance] = true;
                }
            }
        }
        return $classes;
    }

    /**
     * Check if a class is considered "heavy"
     */
    private function isHeavyClass(string $className): bool
    {
        // Skip factories, interfaces, and collections (collections should use Factory, not Proxy)
        if (str_ends_with($className, 'Factory') || str_ends_with($className, 'Interface')) {
            return false;
        }
        if (Types::isCollectionType($className)) {
            return false;
        }

        // Check against heavy class patterns
        foreach ($this->heavyClassPatterns as $pattern) {
            if (str_contains($className, $pattern)) {
                return true;
            }
        }

        // Check against specific heavy classes (exact match)
        if ($this->classToProxy::isRequired($className)) {
            return true;
        }

        return false;
    }

    /**
     * Check if proxy is configured in di.xml for this class
     */
    private function hasProxyInDiXml(string $className, string $paramName, string $paramClassName, array $diXmlFiles): bool
    {
        // Look for proxy configuration in di.xml files
        foreach ($diXmlFiles as $diXmlFile) {
            $xml = Xml::loadFile($diXmlFile);
            if ($xml === false) {
                continue;
            }

            // Check for: <type name="ClassName"><arguments><argument name="paramName">ParamClassName\Proxy</argument>
            // di.xml argument names carry no "$", unlike the parsed constructor parameter
            $xpath = "//type[@name='$className']//argument[@name='" . ltrim($paramName, '$') . "']";
            $arguments = $xml->xpath($xpath);

            if (!empty($arguments)) {
                foreach ($arguments as $argument) {
                    $argumentValue = (string)$argument;
                    // Check if the argument value ends with \Proxy
                    if (str_ends_with($argumentValue, '\Proxy')) {
                        return true;
                    }
                    // Also check if it's the same class with \Proxy appended
                    if ($argumentValue === $paramClassName . '\Proxy') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function getName(): string
    {
        return 'Proxy for Heavy Classes';
    }

    public function getLongDescription(): string
    {
        return 'Checks whether Session, Collection, and ResourceModel classes are injected without '
            . 'proxy configuration.' . "\n"
            . 'Impact: These classes frequently trigger database connections, configuration reads, or '
            . 'session initialization at construction time. When injected directly, that cost is paid on '
            . 'every request that instantiates the parent class, even if the dependency is never '
            . 'accessed.' . "\n"
            . 'Why change: On classes that are themselves widely instantiated, the cascading effect on '
            . 'memory and initialization time can be substantial. The overhead is entirely avoidable '
            . 'with proxies.' . "\n"
            . 'How to fix: Add proxy configuration in di.xml: <argument name="paramName" '
            . 'xsi:type="object">Heavy\Class\Proxy</argument>. The proxy delays instantiation until the '
            . 'first method call, with zero behavioral difference to the consuming class.';
    }
}
