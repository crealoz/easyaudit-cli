<?php

namespace EasyAudit\Core\Scan\Util;

use EasyAudit\Exception\Scanner\InstantiationNotFoundException;
use EasyAudit\Exception\Scanner\NoChildrenException;

class Classes
{
    private static array $hierarchy = ['children' => [], 'classToFile' => [], 'parents' => []];
    private static array $processedFiles = [];
    /**
     * Basic PHP types
     */
    public const BASIC_TYPES = [
        'string', 'int', 'float', 'bool', 'array', 'mixed',
        'object', 'callable', 'iterable', 'null', 'void', 'never',
        'self', 'static', 'parent', 'true', 'false',
        'DateTime', 'DateTimeImmutable', 'DateTimeInterface',
        'Throwable', 'Exception', 'RuntimeException',
        'Closure', 'stdClass', 'JsonSerializable',
    ];

    /**
     * The parameter list of a constructor (group 1). Parentheses held by a string or a comment do not close it.
     */
    private const CONSTRUCTOR_SIGNATURE = '~function\s+__construct\s*
        (\((?:
            [^()\'"/\#]++
            | \'(?:\\\\.|[^\'\\\\])*+\' | "(?:\\\\.|[^"\\\\])*+"
            | //[^\n]*+ | \#(?!\[)[^\n]*+ | /\*.*?\*/
            | [/\#] | (?1)
        )*+\))~xs';

    public static function parseImportedClasses(string $fileContent): array
    {
        $importedClasses = [];
        if (preg_match_all('/use\s+([^;]+);/', $fileContent, $matches)) {
            foreach ($matches[1] as $import) {
                if (str_contains($import, ' as ')) {
                    $parts = explode(' as ', $import);
                    $importedClasses[trim(end($parts))] = trim($parts[0]);
                    continue;
                }
                $parts = explode('\\', $import);
                $importedClasses[trim(end($parts))] = trim($import);
            }
        }
        return $importedClasses;
    }

    public static function hasImportedClass(string $class, string $fileContent): bool
    {
        $importedClasses = self::parseImportedClasses($fileContent);
        return in_array($class, $importedClasses);
    }

    public static function hasImportedClasses(array $classes, string $fileContent): bool
    {
        foreach ($classes as $class) {
            if (self::hasImportedClass($class, $fileContent)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check whether an imported FQCN is actually referenced in the file body.
     *
     * Returns true iff the FQCN is declared in a `use` statement AND the short
     * name (or alias) it binds to is referenced somewhere outside that statement —
     * type hint, instanceof, static call, extends/implements, docblock, etc.
     *
     * Also matches direct FQCN references (`\Magento\…\Foo`) even when the class
     * is not imported through a use statement.
     *
     * When $ignoreParentPassthrough is true, a reference that appears only as a
     * constructor parameter type hint whose variable is forwarded untouched to
     * parent::__construct() does not count as usage. Useful for detecting
     * sub-classes that keep an import alive solely for the type hint while not
     * actually using the dependency themselves.
     *
     * Known limitations:
     * - Grouped `use Foo\{A, B};` is not understood (same as parseImportedClasses).
     * - Occurrences inside string literals / heredocs count as usage.
     */
    public static function isImportUsed(
        string $fqcn,
        string $fileContent,
        bool $ignoreParentPassthrough = false
    ): bool {
        $normalizedFqcn = ltrim($fqcn, '\\');
        $imports = self::parseImportedClasses($fileContent);

        $shortName = null;
        foreach ($imports as $alias => $imported) {
            if (ltrim($imported, '\\') === $normalizedFqcn) {
                $shortName = $alias;
                break;
            }
        }
        if ($shortName === null) {
            return false;
        }

        $stripped = preg_replace('/^\s*use\s+[^;]+;\s*$/m', '', $fileContent) ?? $fileContent;

        if ($ignoreParentPassthrough) {
            $stripped = self::stripPassthroughConstructorParams($stripped, $shortName, $normalizedFqcn, $fileContent);
        }

        $shortPattern = '/\b' . preg_quote($shortName, '/') . '\b/';
        if (preg_match($shortPattern, $stripped) === 1) {
            return true;
        }

        $fqcnPattern = '/\\\\?\b' . preg_quote($normalizedFqcn, '/') . '\b/';
        return preg_match($fqcnPattern, $stripped) === 1;
    }

    /**
     * Remove from $stripped any constructor parameter occurrences whose variable
     * is forwarded untouched to parent::__construct(). Only parameters whose
     * type token matches $shortName or $fqcn are targeted.
     */
    private static function stripPassthroughConstructorParams(
        string $stripped,
        string $shortName,
        string $fqcn,
        string $fileContent
    ): string {
        $parentParams = self::getParentConstructorParams($fileContent);
        if (empty($parentParams)) {
            return $stripped;
        }

        $constructorParams = self::parseConstructorParameters($fileContent);
        foreach ($constructorParams as $rawParam) {
            if (!preg_match('/\$(\w+)\b/', $rawParam, $nameMatch)) {
                continue;
            }
            $paramName = $nameMatch[1];
            if (!in_array($paramName, $parentParams, true)) {
                continue;
            }
            if (!self::paramTypeMatches($rawParam, $shortName, $fqcn)) {
                continue;
            }
            // Only treat the type hint as a phantom reference when the variable
            // isn't used anywhere else in the body — i.e. it's a pure parent
            // forward. If $paramName shows up again outside the constructor
            // signature and parent::__construct() call, the dependency is
            // genuinely in use.
            if (self::paramUsedOutsideParentCall($paramName, $fileContent)) {
                continue;
            }
            $quoted = preg_quote($rawParam, '/');
            $stripped = preg_replace('/' . $quoted . '/', '', $stripped, 1) ?? $stripped;
        }

        return $stripped;
    }

    private static function paramUsedOutsideParentCall(string $paramName, string $fileContent): bool
    {
        $content = preg_replace('/parent\s*::\s*__construct\s*\([^)]*\)/s', '', $fileContent) ?? $fileContent;
        $content = preg_replace('/function\s+__construct\s*\([^)]*\)/s', '', $content) ?? $content;
        return preg_match('/\$' . preg_quote($paramName, '/') . '\b/', $content) === 1;
    }

    private static function paramTypeMatches(string $rawParam, string $shortName, string $fqcn): bool
    {
        $tokens = preg_split('/\s+/', trim($rawParam)) ?: [];
        foreach ($tokens as $token) {
            $token = ltrim($token, '?\\');
            if ($token === '' || str_starts_with($token, '$')) {
                continue;
            }
            $tokenFqcn = ltrim($token, '\\');
            if ($token === $shortName || $tokenFqcn === $fqcn) {
                return true;
            }
        }
        return false;
    }

    /**
     * Declarations of the constructor parameters, without their comments.
     *
     * @return string[]
     */
    public static function parseConstructorParameters(string $fileContent): array
    {
        if (!preg_match(self::CONSTRUCTOR_SIGNATURE, $fileContent, $signature)) {
            return [];
        }

        $parameters = [''];
        $depth = 0;
        foreach (\PhpToken::tokenize('<?php ' . substr($signature[1], 1, -1)) as $token) {
            if ($token->is([T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT])) {
                continue;
            }
            if ($token->text === ',' && $depth === 0) {
                $parameters[] = '';
                continue;
            }
            if (in_array($token->text, ['(', '[', '#['], true)) {
                $depth++;
            } elseif (in_array($token->text, [')', ']'], true)) {
                $depth--;
            }
            $parameters[array_key_last($parameters)] .= $token->text;
        }

        return array_values(array_filter(array_map('trim', $parameters)));
    }

    /**
     * Extract parameter types from constructor
     *
     * @param string $fileContent
     * @return array List of type names (short and fully qualified)
     */
    public static function getConstructorParameterTypes(string $fileContent): array
    {

        $imports = self::parseImportedClasses($fileContent);
        $constructorParams = self::parseConstructorParameters($fileContent);

        return self::consolidateParameters($constructorParams, $imports);
    }

    /**
     * Checks for the instantiation of the param as promoted or not in constructor to retrieve class property
     * @param string $param
     * @return string
     */
    public static function getInstantiation(array $constructorParams, string $trackedParam, string $fileContent): ?string
    {
        foreach ($constructorParams as $constructorParam) {
            if (str_contains($constructorParam, $trackedParam)) {
                $cleanParam = ltrim($trackedParam, '$');
                // The tracked param is promoted. Therefore, property is the same as param.
                if (preg_match('/\b(private|protected|public)\b/', $constructorParam)) {
                    return '$this->' . $cleanParam;
                }
                $pattern = '/\$this->(\w+)\s*=\s*\$' . preg_quote($cleanParam, '/') . '\s*[;,)]/';
                if (preg_match($pattern, $fileContent, $match)) {
                    return '$this->' . $match[1];
                }
                throw new InstantiationNotFoundException();
            }
        }
        return null;
    }

    public static function consolidateParameters(array $constructorParameters, array $importedClasses): array
    {
        $consolidatedParameters = [];
        foreach ($constructorParameters as $parameter) {
            // [attributes] [modifiers] type [&|...]$name [= default]
            $declaration = '/^(?:#\[.*\]\s*)?(?:(?:public|protected|private|readonly)\s+)*([^\s$&=]+)\s+&?(?:\.{3})?(\$\w+)/s';
            if (!preg_match($declaration, $parameter, $m)) {
                continue;
            }
            [, $paramClass, $paramName] = $m;
            // Skip if it doesn't look like a class name (must start with uppercase or backslash, or be a type)
            if (!preg_match('/^[A-Z?\\\\]/', $paramClass) && !in_array($paramClass, self::BASIC_TYPES, true)) {
                continue;
            }
            // Strip nullable prefix (e.g. ?int → int) for type checking
            $paramClass = ltrim($paramClass, '?');
            if (in_array($paramClass, self::BASIC_TYPES, true)) {
                continue;
            }
            if (isset($importedClasses[$paramClass])) {
                $paramClass = '\\' . $importedClasses[$paramClass];
            }
            $consolidatedParameters[$paramName] = $paramClass;
        }
        return $consolidatedParameters;
    }

    /**
     * Resolve a short class name to its fully qualified class name using file content.
     *
     * Checks use statements for direct imports or aliases.
     * Falls back to assuming the class is in the same namespace.
     *
     * @param string $shortName   The short class name (e.g., "Collection")
     * @param string $fileContent The file content to search for use statements
     * @param string $namespace   The current namespace as fallback
     */
    public static function resolveShortClassName(string $shortName, string $fileContent, string $namespace): string
    {
        if (str_starts_with($shortName, '\\')) {
            return ltrim($shortName, '\\');
        }
        if (str_contains($shortName, '\\')) {
            // "App\Action" after "use Magento\Backend\App;": the first segment is the import
            [$head, $tail] = explode('\\', $shortName, 2);
            $import = self::parseImportedClasses($fileContent)[$head] ?? null;
            return $import === null ? $shortName : ltrim($import, '\\') . '\\' . $tail;
        }

        if (
            preg_match('/use\s+([^;]+\\\\' . preg_quote($shortName, '/') . ')\s*;/', $fileContent, $useMatch) ||
            preg_match('/use\s+([^;]+)\s+as\s+' . preg_quote($shortName, '/') . '\s*;/', $fileContent, $useMatch)
        ) {
            return trim($useMatch[1]);
        }

        return $namespace . '\\' . $shortName;
    }

    /**
     * Build a class hierarchy map from PHP files.
     * Stores the result internally for use by getChildren().
     */
    public static function buildClassHierarchy(array $phpFiles): void
    {
        foreach ($phpFiles as $file) {
            if (isset(self::$processedFiles[$file])) {
                continue;
            }
            self::$processedFiles[$file] = true;

            $content = @file_get_contents($file);
            if (($content === false) || (!preg_match('/namespace\s+([^;]+);/', $content, $nsMatch))) {
                continue;
            }
            $namespace = trim($nsMatch[1]);

            // Register every declared class, so classes without a parent can be resolved too
            if (preg_match('/^\s*(?:abstract\s+|final\s+|readonly\s+)*class\s+(\w+)/m', $content, $declarationMatch)) {
                self::$hierarchy['classToFile'][$namespace . '\\' . $declarationMatch[1]] = $file;
            }

            if (!preg_match('/class\s+(\w+)\s+extends\s+([^\s{]+)/', $content, $classMatch)) {
                continue;
            }

            $className = $namespace . '\\' . $classMatch[1];
            $parentShortName = trim($classMatch[2]);

            self::$hierarchy['classToFile'][$className] = $file;
            $parentFqcn = self::resolveShortClassName($parentShortName, $content, $namespace);

            self::$hierarchy['children'][$parentFqcn][] = $className;
            self::$hierarchy['parents'][$className] = $parentFqcn;
        }
    }

    /**
     * Get the list of children for a class.
     * @throws NoChildrenException
     */
    public static function getChildren(string $className): array
    {
        if (empty(self::$hierarchy['children'][$className])) {
            throw new NoChildrenException();
        }
        return self::$hierarchy['children'][$className] ?? [];
    }

    /**
     * Extract the fully qualified class name from file content
     */
    public static function extractClassName(string $fileContent): string
    {
        if (preg_match('/namespace\s+([^;]+);/', $fileContent, $namespaceMatch)) {
            $namespace = trim($namespaceMatch[1]);
            if (preg_match('/class\s+(\w+)/', $fileContent, $classMatch)) {
                return $namespace . '\\' . $classMatch[1];
            }
        }
        return 'UnknownClass';
    }

    /**
     * Extract parameter names that are passed to parent::__construct()
     */
    public static function getParentConstructorParams(string $fileContent): array
    {
        if (!preg_match('/parent\s*::\s*__construct\s*\(([^)]*)\)/s', $fileContent, $match)) {
            return [];
        }

        $params = [];
        if (preg_match_all('/\$(\w+)/', $match[1], $varMatches)) {
            $params = $varMatches[1];
        }

        return $params;
    }

    /**
     * Check if a constructor parameter is passed through to parent::__construct().
     * Handles both $paramName (with $) and paramName (without $).
     */
    public static function isParentPassthrough(string $fileContent, string $paramName): bool
    {
        $parentParams = self::getParentConstructorParams($fileContent);
        return in_array(ltrim($paramName, '$'), $parentParams, true);
    }

    /**
     * Resolve a fully qualified class name to its file path.
     *
     * Tries two strategies:
     * 1. Full path from scan root (works for full Magento installs)
     * 2. Strip Vendor\Module prefix (works for single module scans)
     *
     * @param  string $className Fully qualified class name (e.g., Vendor\Module\Console\Command)
     * @return string|null The resolved file path, or null if not found
     */
    public static function resolveClassToFile(string $className): ?string
    {
        // Strategy 1: Full path from scan root (full Magento install)
        $classPath = str_replace('\\', DIRECTORY_SEPARATOR, $className) . '.php';
        $fullPath = EA_SCAN_PATH . DIRECTORY_SEPARATOR . $classPath;
        if (file_exists($fullPath)) {
            return $fullPath;
        }

        // Strategy 2: Strip Vendor\Module prefix (single module scan)
        $parts = explode('\\', $className);
        if (count($parts) > 2) {
            $relativeClass = implode(DIRECTORY_SEPARATOR, array_slice($parts, 2)) . '.php';
            $relativePath = EA_SCAN_PATH . DIRECTORY_SEPARATOR . $relativeClass;
            if (file_exists($relativePath)) {
                return $relativePath;
            }
        }

        // Strategy 3: Look up in the classToFile map built by buildClassHierarchy()
        if (isset(self::$hierarchy['classToFile'][$className])) {
            return self::$hierarchy['classToFile'][$className];
        }

        return null;
    }

    /**
     * Get the file declaring a class among the files given to buildClassHierarchy().
     */
    public static function getScannedClassFile(string $className): ?string
    {
        return self::$hierarchy['classToFile'][ltrim($className, '\\')] ?? null;
    }

    /**
     * Follow the parents of a class through the files given to buildClassHierarchy().
     *
     * @param string[] $stopAt Base classes at which to stop even when they are scanned
     * @return array{files: string[], root: ?string} Files of the class then of its scanned ancestors, and the first
     *         ancestor that was not read (null when the last class read has no parent)
     */
    public static function getLineage(string $className, array $stopAt = []): array
    {
        $files = [];
        $class = $className;
        while (
            $class !== null
            && !in_array($class, $stopAt, true)
            && isset(self::$hierarchy['classToFile'][$class])
            && !in_array(self::$hierarchy['classToFile'][$class], $files, true)
        ) {
            $files[] = self::$hierarchy['classToFile'][$class];
            $class = self::$hierarchy['parents'][$class] ?? null;
        }
        return ['files' => $files, 'root' => $files === [] ? null : $class];
    }

    /**
     * Get the fully qualified names of the interfaces a class declares in its "implements" clause.
     */
    public static function getImplementedInterfaces(string $fileContent): array
    {
        if (!preg_match('/\bclass\s+\w+(?:\s+extends\s+[\w\\\\]+)?\s+implements\s+([^{]+)\{/', $fileContent, $match)) {
            return [];
        }
        $namespace = preg_match('/namespace\s+([^;]+);/', $fileContent, $nsMatch) ? trim($nsMatch[1]) : '';

        $interfaces = [];
        foreach (explode(',', $match[1]) as $interface) {
            $interface = trim($interface);
            if ($interface !== '') {
                $interfaces[] = self::resolveShortClassName($interface, $fileContent, $namespace);
            }
        }
        return $interfaces;
    }

    /**
     * Check if a class extends a given fully qualified class name.
     *
     * Handles: `extends \FQCN`, `extends FQCN`, and `use FQCN; extends ShortName`.
     */
    public static function extendsClass(string $content, string $fqcn): bool
    {
        $fqcnWithSlash = '\\' . ltrim($fqcn, '\\');
        $fqcnWithout = ltrim($fqcn, '\\');
        $parts = explode('\\', $fqcnWithout);
        $shortName = end($parts);

        return str_contains($content, 'extends ' . $fqcnWithSlash) ||
               str_contains($content, 'extends ' . $fqcnWithout) ||
               (str_contains($content, 'use ' . $fqcnWithout) &&
                str_contains($content, 'extends ' . $shortName));
    }

    /**
     * Find the line number where a class declaration with a given parent class appears.
     */
    public static function findClassDeclarationLine(string $content, string $parentClassName): int
    {
        $parts = explode('\\', $parentClassName);
        $shortName = end($parts);

        $lines = explode("\n", $content);

        foreach ($lines as $index => $line) {
            if (preg_match('/class\s+\w+\s+extends\s+.*' . preg_quote($shortName, '/') . '/', $line)) {
                return $index + 1;
            }
        }

        return Content::getLineNumber($content, 'extends') ?: 1;
    }

    /**
     * Check if file content defines a Factory class.
     */
    public static function isFactoryClass(string $fileContent): bool
    {
        return preg_match('/class\s+\w*Factory\b/', $fileContent) === 1;
    }

    /**
     * Check if file content defines a Symfony Console Command class.
     */
    public static function isCommandClass(string $fileContent): bool
    {
        if (!str_contains($fileContent, 'Symfony\Component\Console\Command\Command')) {
            return false;
        }
        $pattern = '/class\s+\w+\s+extends\s+(?:\\\\?Symfony\\\\Component\\\\Console\\\\Command\\\\)?Command\b/';
        return preg_match($pattern, $fileContent) === 1;
    }

    /**
     * Check if file content defines a Magento Controller class.
     */
    public static function isControllerClass(string $fileContent): bool
    {
        return str_contains($fileContent, 'Magento\Framework\App\Action\Action')
            || str_contains($fileContent, 'Magento\Framework\App\Action\HttpGetActionInterface')
            || str_contains($fileContent, 'Magento\Framework\App\Action\HttpPostActionInterface')
            || str_contains($fileContent, 'Magento\Backend\App\Action');
    }

    /**
     * Check if a class is a controller, directly or through a parent found in the scanned files.
     * Requires buildClassHierarchy() to have been called for indirect inheritance.
     */
    public static function isControllerInHierarchy(string $fileContent): bool
    {
        $visited = [];
        while (true) {
            if (self::isControllerClass($fileContent)) {
                return true;
            }
            $parent = self::$hierarchy['parents'][self::extractClassName($fileContent)] ?? null;
            $parentFile = $parent !== null ? (self::$hierarchy['classToFile'][$parent] ?? null) : null;
            if ($parentFile === null || isset($visited[$parentFile])) {
                return false;
            }
            $visited[$parentFile] = true;
            $fileContent = (string)@file_get_contents($parentFile);
        }
    }

    /**
     * Derive a property name from a fully qualified class name.
     *
     * e.g., Magento\Catalog\Model\ProductFactory -> productFactory
     */
    public static function derivePropertyName(string $className): string
    {
        $parts = explode('\\', $className);
        $shortName = end($parts);
        return lcfirst($shortName);
    }
}
