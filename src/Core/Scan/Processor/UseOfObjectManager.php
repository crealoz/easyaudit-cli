<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Classes;
use EasyAudit\Exception\Scanner\NoChildrenException;
use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Modules;

/**
 * Class UseOfObjectManager
 *
 * Detects direct usage of ObjectManager in code.
 * The ObjectManager should not be used directly except in Factory classes.
 * Use dependency injection instead.
 *
 * Detects two patterns:
 * 1. Direct ObjectManager usage (ERROR) - ObjectManager is imported and used
 * 2. Useless import (WARNING) - ObjectManager is imported but never used
 *
 * @package EasyAudit\Core\Scan\Processor
 */
class UseOfObjectManager extends AbstractProcessor
{
    /**
     * ObjectManager class/interface constants
     */
    private const OM_INTERFACE = 'Magento\Framework\ObjectManagerInterface';
    private const OM_CLASS = 'Magento\Framework\App\ObjectManager';

    /**
     * Results storage
     */
    private array $objectManagerUsages = [];
    private array $uselessImports = [];

    private string $fileContent = '';
    private string $file = '';

    /**
     * Properties assigned via ObjectManager::getInstance()
     */
    private array $assignedProperties = [];

    public function getIdentifier(): string
    {
        return 'replaceObjectManager';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Use of ObjectManager';
    }

    public function getMessage(): string
    {
        return 'Detects direct usage of ObjectManager which violates Magento 2 dependency injection principles.';
    }

    public function getLongDescription(): string
    {
        return 'Detects direct ObjectManager::getInstance() and $objectManager->get()/create() calls '
            . 'outside factory classes.' . "\n"
            . 'Impact: Direct ObjectManager usage hides dependencies from the DI graph. The framework '
            . 'cannot manage their lifecycle, scope, or substitution correctly. Classes using it cannot '
            . 'be unit tested in isolation because their dependencies cannot be injected from outside.' . "\n"
            . 'Why change: It makes it impossible to trace the full dependency graph statically, which '
            . 'is essential for debugging, profiling, and maintaining large codebases. It also bypasses '
            . 'proxy and preference configurations.' . "\n"
            . 'How to fix: Inject dependencies through the constructor. Declare them in di.xml if '
            . 'custom configuration is needed. Factory classes are the only context where direct '
            . 'ObjectManager access is accepted.';
    }

    /**
     * Process PHP files to detect ObjectManager usage
     *
     * @param array $files Array of files grouped by type
     */
    public function process(array $files): void
    {
        if (empty($files['php'])) {
            return;
        }

        // Needed to tell whether a constructor fallback is still used by subclasses
        Classes::buildClassHierarchy($files['php']);

        foreach ($files['php'] as $file) {
            $fileContent = file_get_contents($file);
            if ($fileContent === false) {
                continue;
            }

            $this->analyzeFile($file, $fileContent);
        }

        // Output counts for each rule type
        if (!empty($this->objectManagerUsages)) {
            $count = count($this->objectManagerUsages);
            echo "  \033[31m✗\033[0m ObjectManager usages: \033[1;31m" . $count . "\033[0m\n";
        }
        if (!empty($this->uselessImports)) {
            $count = count($this->uselessImports);
            echo "  \033[33m!\033[0m Useless ObjectManager imports: \033[1;33m" . $count . "\033[0m\n";
        }
    }

    /**
     * Analyze a single file for ObjectManager usage
     * Follows the exact logic from the original Magento module
     *
     * @param string $file File path
     * @param string $fileContent File contents
     */
    private function analyzeFile(string $file, string $fileContent): void
    {
        // Skip Setup/Patch, Console/Command, and Test paths (legitimate OM usage)
        if (Modules::isSetupDirectory($file) || $this->isConsolePath($file) || $this->isTestPath($file)) {
            return;
        }

        // Check if ObjectManager is mentioned in the file
        if (
            Classes::isFactoryClass($fileContent) ||
            (!str_contains($fileContent, self::OM_INTERFACE) &&
            !str_contains($fileContent, self::OM_CLASS))
        ) {
            return;
        }

        $hasImport = Classes::hasImportedClasses([self::OM_INTERFACE, self::OM_CLASS], $fileContent);

        $constructorParameters = Classes::parseConstructorParameters($fileContent);
        $imports = Classes::parseImportedClasses($fileContent);

        $paramTypes = Classes::consolidateParameters($constructorParameters, $imports);

        $directUsage = false;
        $omProperty = null;
        $localProperty = false;

        if (preg_match('/(\$\w+)\s*=\s*\\\\?(?:Magento\\\\Framework\\\\App\\\\)?ObjectManager::getInstance/', $fileContent)) {
            $localProperty = true;
        }

        // Check for property assignment: $this->property = ObjectManager::getInstance()
        $this->assignedProperties = [];
        if (preg_match_all('/\$this->(\w+)\s*=\s*\\\\?(?:Magento\\\\Framework\\\\App\\\\)?ObjectManager::getInstance/', $fileContent, $propMatches)) {
            $this->assignedProperties = $propMatches[1];
        }

        if (empty($paramTypes)) {
            $directUsage = true;
        } else {
            $omParam = array_filter($paramTypes, function ($paramType) {
                return str_contains($paramType, self::OM_INTERFACE) || str_contains($paramType, self::OM_CLASS);
            });
            if (empty($omParam)) {
                $directUsage = true;
            } else {
                $omParam = array_key_first($omParam);
                try {
                    $omProperty = Classes::getInstantiation($constructorParameters, $omParam, $fileContent);
                } catch (\Exception $e) {
                    $directUsage = true;
                }
            }
        }

        $this->fileContent = $fileContent;
        $this->file = $file;

        // Config classes use OM to instantiate from config — reduced severity
        $isConfigContext = str_contains($fileContent, 'extends')
            && (str_contains($fileContent, 'Magento\Framework\Config\Data')
                || str_contains($fileContent, 'Config\Data'));

        $this->trackUsage($directUsage, $omProperty, $localProperty, $isConfigContext);

        $importActuallyReferenced = Classes::isImportUsed(self::OM_INTERFACE, $fileContent, true)
            || Classes::isImportUsed(self::OM_CLASS, $fileContent, true);

        // Imported but not referenced anywhere in the body — useless import.
        // Parent-passthrough constructor params are treated as non-usage: a
        // sub-class that only forwards the dependency to parent::__construct()
        // doesn't need the import for its own sake.
        if ($hasImport && !$importActuallyReferenced) {
            $line = Content::getLineNumber($fileContent, 'use ' . self::OM_INTERFACE);
            if ($line < 1) {
                $line = Content::getLineNumber($fileContent, 'use ' . self::OM_CLASS);
            }
            $this->addUselessImport($file, $line);
        }
    }

    private function trackUsage(
        bool $directUsage,
        ?string $property = null,
        bool $localProperty = false,
        bool $isConfigContext = false
    ): int
    {
        $usageCount = 0;
        $patterns = [];

        if ($directUsage) {
            $patterns[] = '/ObjectManager::getInstance\s*\(\s*\)\s*->(get|create)\s*\(\s*[\'"]?\\\\?([A-Za-z0-9_\\\\]+)(?:::class|[\'"])/';
        }

        if ($localProperty) {
            preg_match_all('/(\$\w+)\s*=\s*\\\\?(?:Magento\\\\Framework\\\\App\\\\)?ObjectManager::getInstance/', $this->fileContent, $varMatches);
            foreach ($varMatches[1] as $varName) {
                $escapedVar = preg_quote($varName, '/');
                $patterns[] = '/' . $escapedVar . '\s*->(get|create)\s*\(\s*[\'"]?\\\\?([A-Za-z0-9_\\\\]+)(?:::class|[\'"])/';
            }
        }

        if ($property) {
            $escapedProp = preg_quote($property, '/');
            $patterns[] = '/' . $escapedProp . '\s*->(get|create)\s*\(\s*[\'"]?\\\\?([A-Za-z0-9_\\\\]+)(?:::class|[\'"])/';
        }

        // Track properties assigned via getInstance()
        foreach ($this->assignedProperties as $propName) {
            $patterns[] = '/\$this->' . preg_quote($propName, '/') . '\s*->(get|create)\s*\(\s*[\'"]?\\\\?([A-Za-z0-9_\\\\]+)(?:::class|[\'"])/';
        }

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $this->fileContent, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $lineNumber = Content::getLineNumber($this->fileContent, $match[0]);
                $method = $match[1];
                $className = $match[2];
                $fallback = $this->describeConstructorFallback($match[0]);
                $message = $fallback === null
                    ? ''
                    : "Direct use of ObjectManager to get '$className' as a constructor fallback. " . $fallback['note'];
                $this->addObjectManagerUsage($this->file, $lineNumber, $className, $method, 'high', $message, $fallback);
                $usageCount++;
            }
        }

        // Fallback: detect variable-argument OM usage like ->get($variable) or ->create($variable, ...)
        $usageCount += $this->trackVariableUsage($directUsage, $property, $localProperty, $isConfigContext);

        return $usageCount;
    }

    /**
     * Detect OM usage with variable arguments (e.g. ->get($variable) or ->create($variable, ...))
     * This catches cases where the class name isn't a literal string or ::class constant.
     */
    private function trackVariableUsage(
        bool $directUsage,
        ?string $property,
        bool $localProperty,
        bool $isConfigContext = false
    ): int
    {
        $usageCount = 0;
        $varPatterns = [];

        if ($directUsage) {
            $varPatterns[] = '/ObjectManager::getInstance\s*\(\s*\)\s*->(get|create)\s*\(\s*\$/';
        }

        if ($localProperty) {
            preg_match_all('/(\$\w+)\s*=\s*\\\\?(?:Magento\\\\Framework\\\\App\\\\)?ObjectManager::getInstance/', $this->fileContent, $varMatches);
            foreach ($varMatches[1] as $varName) {
                $varPatterns[] = '/' . preg_quote($varName, '/') . '\s*->(get|create)\s*\(\s*\$/';
            }
        }

        if ($property) {
            $varPatterns[] = '/' . preg_quote($property, '/') . '\s*->(get|create)\s*\(\s*\$/';
        }

        foreach ($this->assignedProperties as $propName) {
            $varPatterns[] = '/\$this->' . preg_quote($propName, '/') . '\s*->(get|create)\s*\(\s*\$/';
        }

        foreach ($varPatterns as $pattern) {
            preg_match_all($pattern, $this->fileContent, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $lineNumber = Content::getLineNumber($this->fileContent, $match[0]);
                $method = $match[1];
                $severity = $isConfigContext ? 'low' : 'high';
                $message = $isConfigContext
                    ? 'Code uses ObjectManager to instantiate classes from configuration. '
                        . 'Consider using Factory in your configuration instead of plain class names.'
                    : 'Direct use of ObjectManager with variable argument. '
                        . 'Use dependency injection instead.';
                $this->addObjectManagerUsage($this->file, $lineNumber, '(variable)', $method, $severity, $message);
                $usageCount++;
            }
        }

        return $usageCount;
    }

    /**
     * Record direct ObjectManager usage (ERROR)
     *
     * @param string $file File path
     * @param int $lineNumber Line number of the usage
     * @param string $className Class being fetched via ObjectManager
     */
    private function addObjectManagerUsage(
        string $file,
        int $lineNumber,
        string $className,
        string $method,
        string $severity = 'high',
        string $message = '',
        ?array $fallback = null
    ): void {
        $propertyName = Classes::derivePropertyName($className);
        if ($message === '') {
            $message = "Direct use of ObjectManager to get '$className'. Use dependency injection instead.";
        }

        $this->objectManagerUsages[] = Formater::formatError(
            $file,
            $lineNumber,
            $message,
            $severity,
            0,
            array_filter([
                'injections' => [$className => ['property' => $propertyName, 'method' => $method]],
                'fallback' => $fallback === null ? null : array_diff_key($fallback, ['note' => true]),
            ])
        );
        $this->foundCount++;
    }

    /**
     * When the usage is a constructor fallback ($param ?? ObjectManager::getInstance()->get(...)),
     * tell whether subclasses found in the scanned code still rely on it.
     *
     * @return array{parameter: string, subclasses: int, notPassing: int, note: string}|null
     */
    private function describeConstructorFallback(string $usage): ?array
    {
        $pattern = '/\$(\w+)\s*(?:\?\?|\?:)\s*\\\\?(?:Magento\\\\Framework\\\\App\\\\)?' . preg_quote($usage, '/') . '/';
        if (!preg_match($pattern, $this->fileContent, $match)) {
            return null;
        }
        $parameter = $match[1];

        $position = null;
        foreach (Classes::parseConstructorParameters($this->fileContent) as $index => $declaration) {
            if (preg_match('/\$' . preg_quote($parameter, '/') . '\b/', $declaration)) {
                $position = $index;
                break;
            }
        }
        if ($position === null) {
            return null;
        }

        try {
            $children = Classes::getChildren(Classes::extractClassName($this->fileContent));
        } catch (NoChildrenException) {
            $children = [];
        }

        // ponytail: direct subclasses and positional arguments only; follow grandchildren and named arguments if needed
        $notPassing = 0;
        foreach ($children as $child) {
            $childFile = Classes::getScannedClassFile($child);
            $childContent = $childFile === null ? false : @file_get_contents($childFile);
            if ($childContent === false) {
                continue;
            }
            $arguments = $this->countParentConstructorArguments($childContent);
            // No constructor of its own: the parent's is used and DI passes everything
            if ($arguments !== null && $arguments <= $position) {
                $notPassing++;
            }
        }

        $note = $notPassing > 0
            ? sprintf(
                'This fallback is live: %d of %d subclass(es) in the scanned code do not pass $%s to '
                . 'parent::__construct(). Fix those constructors, then remove the fallback.',
                $notPassing,
                count($children),
                $parameter
            )
            : sprintf(
                'No subclass in the scanned code relies on this fallback (%d checked): it is dead code '
                . 'there. Remove it, unless classes outside the scanned code extend this one.',
                count($children)
            );

        return ['parameter' => $parameter, 'subclasses' => count($children), 'notPassing' => $notPassing, 'note' => $note];
    }

    /**
     * Count the arguments a class passes to parent::__construct().
     * Returns null when the class has no constructor calling its parent.
     */
    private function countParentConstructorArguments(string $content): ?int
    {
        if (!preg_match('/parent\s*::\s*__construct\s*\(/', $content, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $depth = 1;
        $count = 0;
        $hasContent = false;
        for ($i = $match[0][1] + strlen($match[0][0]), $length = strlen($content); $i < $length && $depth > 0; $i++) {
            $char = $content[$i];
            if ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')' || $char === ']') {
                $depth--;
            } elseif ($char === ',' && $depth === 1) {
                $count++;
                $hasContent = false;
                continue;
            }
            if ($depth > 0 && !ctype_space($char)) {
                $hasContent = true;
            }
        }

        // A trailing comma leaves an empty last argument
        return $count + ($hasContent ? 1 : 0);
    }

    /**
     * Record useless ObjectManager import (WARNING)
     *
     * @param string $file File path
     * @param int $lineNumber Line number of the import
     */
    private function addUselessImport(string $file, int $lineNumber): void
    {
        $message = 'ObjectManager imported but not used. Remove the unused import.';
        $this->uselessImports[] = Formater::formatError($file, $lineNumber, $message, 'medium');
        $this->foundCount++;
    }

    private function isConsolePath(string $file): bool
    {
        return str_contains($file, '/Console/Command/')
            || str_contains($file, DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Command' . DIRECTORY_SEPARATOR);
    }

    private function isTestPath(string $file): bool
    {
        return (bool) preg_match('#(^|/)(Test|Tests)/#', $file);
    }

    /**
     * Generate report with separate entries for errors and warnings
     *
     * @return array
     */
    public function getReport(): array
    {
        $report = [];

        if (!empty($this->objectManagerUsages)) {
            $report[] = [
                'ruleId' => 'replaceObjectManager',
                'name' => 'Use of ObjectManager',
                'shortDescription' => 'ObjectManager should not be used directly',
                'longDescription' => 'Detects direct ObjectManager::getInstance() or '
                    . '$objectManager->get()/create() calls.' . "\n"
                    . 'Impact: Dependencies are hidden from the DI graph. The framework cannot '
                    . 'manage their lifecycle, scope, or substitution. The class cannot be unit '
                    . 'tested in isolation.' . "\n"
                    . 'Why change: Direct ObjectManager usage bypasses proxy and preference '
                    . 'configurations and makes it impossible to trace the dependency graph '
                    . 'statically.' . "\n"
                    . 'How to fix: Inject dependencies through the constructor. Factory classes are '
                    . 'the only accepted exception.',
                'files' => $this->consolidateResults($this->objectManagerUsages),
            ];
        }

        if (!empty($this->uselessImports)) {
            $report[] = [
                'ruleId' => 'magento.code.useless-object-manager-import',
                'name' => 'Useless ObjectManager Import',
                'shortDescription' => 'ObjectManager imported but not used',
                'longDescription' => 'Detects an ObjectManager import (use statement) that is '
                    . 'never used in the code.' . "\n"
                    . 'Impact: Dead imports add noise and may confuse developers into thinking '
                    . 'ObjectManager is needed or actively used in the class.' . "\n"
                    . 'Why change: Unused imports are a code smell and can mask the fact that a '
                    . 'previous ObjectManager usage was removed but the import was left behind.' . "\n"
                    . 'How to fix: Remove the unused import statement.',
                'files' => $this->consolidateResults($this->uselessImports),
            ];
        }

        return $report;
    }
}
