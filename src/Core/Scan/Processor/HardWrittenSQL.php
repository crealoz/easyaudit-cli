<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Modules;
use EasyAudit\Service\CliWriter;

/**
 * Class HardWrittenSQL
 *
 * Detects raw SQL queries written directly in PHP code.
 * This is considered bad practice in Magento 2 as it bypasses the framework's
 * database abstraction layer, event system, and can lead to security vulnerabilities.
 *
 * Detects 5 types of SQL operations:
 * - SELECT (error): Should use repositories with getList() or getById()
 * - DELETE (error): Should use repository delete() or deleteById()
 * - INSERT (warning): Should use repository save() method
 * - UPDATE (warning): Should use repository save() method
 * - JOIN (note): Should use collection methods
 *
 * @package EasyAudit\Core\Scan\Processor
 */
class HardWrittenSQL extends AbstractProcessor
{
    /**
     * SQL patterns to detect with their corresponding severity levels.
     * They run on the output of keepStrings(), where "\0" ends a statement.
     */
    private const SQL_PATTERNS = [
        'SELECT' => [
            'pattern' => '/\bSELECT\s+[^\0]*?\bFROM\b/i',
            'severity' => 'high',
            'ruleId' => 'magento.code.hard-written-sql-select',
            'name' => 'Hard Written SQL SELECT',
            'shortDescription' => 'SELECT queries must be avoided',
            'longDescription' => 'Detects raw SELECT ... FROM queries in PHP code.
Impact: Raw SELECT queries bypass the data abstraction layer and make schema dependencies implicit. When a value is concatenated into the query instead of being bound, they are also an SQL injection vector. A query built only from constants and getTableName() results is not injectable, but can still be a performance problem (e.g. a subquery over a whole table).
Why change: Schema changes will silently break these queries. They are also invisible to Magento\'s query profiling and read/write splitting.
How to fix: Use a repository with getList()/getById(), or a collection with addFieldToFilter().',
            'recommendation' => 'Use a repository with getList() or getById() methods, or a collection with addFieldToFilter().',
        ],
        'DELETE' => [
            'pattern' => '/\bDELETE\s+[^\0]*?\bFROM\b/i',
            'severity' => 'high',
            'ruleId' => 'magento.code.hard-written-sql-delete',
            'name' => 'Hard Written SQL DELETE',
            'shortDescription' => 'DELETE queries must be avoided',
            'longDescription' => 'Detects raw DELETE ... FROM queries in PHP code.
Impact: Raw DELETE queries bypass Magento\'s event system and referential integrity checks, risking orphaned data and silent data loss.
Why change: The framework cannot trigger after-delete observers, reindexing, or cache invalidation for rows deleted outside its control.
How to fix: Use a repository with delete()/deleteById() methods.',
            'recommendation' => 'Use a repository with delete() or deleteById() methods.',
        ],
        'INSERT' => [
            'pattern' => '/\bINSERT\s+[^\0]*?\bINTO\b/i',
            'severity' => 'medium',
            'ruleId' => 'magento.code.hard-written-sql-insert',
            'name' => 'Hard Written SQL INSERT',
            'shortDescription' => 'INSERT queries should be avoided',
            'longDescription' => 'Detects raw INSERT ... INTO queries in PHP code.
Impact: Raw INSERT queries bypass Magento\'s validation, event dispatch, and indexing triggers. Data inserted this way is invisible to the framework.
Why change: While faster for bulk operations, the framework cannot guarantee data integrity or trigger dependent processes for these rows.
How to fix: Use a repository with save(), or the resource model\'s save() method for single entities.',
            'recommendation' => 'Use a repository with save() method or the resource model\'s save() method.',
        ],
        'UPDATE' => [
            'pattern' => '/(?<!\bON )\bUPDATE\s+[^\0]*?\bSET\b/i',
            'severity' => 'medium',
            'ruleId' => 'magento.code.hard-written-sql-update',
            'name' => 'Hard Written SQL UPDATE',
            'shortDescription' => 'UPDATE queries should be avoided',
            'longDescription' => 'Detects raw UPDATE ... SET queries in PHP code.
Impact: Raw UPDATE queries bypass the event system and can silently overwrite data without triggering reindexing or cache invalidation.
Why change: Partial updates on error are not rolled back by the framework, and dependent data (indexes, caches) becomes stale.
How to fix: Use a repository with save(), or the resource model\'s save() method.',
            'recommendation' => 'Use a repository with save() method or the resource model\'s save() method.',
        ],
        'JOIN' => [
            'pattern' => '/(?<=\s)JOIN\s+[^\0]*?\bON\b/i',
            'severity' => 'low',
            'ruleId' => 'magento.code.hard-written-sql-join',
            'name' => 'Hard Written SQL JOIN',
            'shortDescription' => 'JOIN queries should be avoided',
            'longDescription' => 'Detects raw JOIN ... ON queries in PHP code.
Impact: Raw JOIN queries hardcode table relationships and are fragile across schema changes. They bypass the collection layer\'s query optimization and database abstraction.
Why change: Table names and column names can change between Magento versions. The collection layer handles table prefixes and EAV structure automatically.
How to fix: Use collection join() methods or addFieldToFilter() with proper table relations.',
            'recommendation' => 'Use collection join() methods or addFieldToFilter() with proper table relations.',
        ],
    ];

    /**
     * Results organized by SQL type
     */
    private array $resultsByType = [];

    public function getIdentifier(): string
    {
        return 'hard_written_sql';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Hard Written SQL';
    }

    public function getMessage(): string
    {
        return 'Detects raw SQL queries in PHP code that should use Magento\'s database abstraction layer instead.';
    }

    public function getLongDescription(): string
    {
        return 'Detects raw SQL query strings (SELECT, INSERT, UPDATE, DELETE, JOIN) written directly '
            . 'in PHP code.' . "\n"
            . 'Impact: Raw SQL bypasses parameter binding, making it a direct SQL injection vector when '
            . 'request input is involved. It is also fragile across schema changes, incompatible with '
            . 'read/write connection splitting, and invisible to Magento\'s query profiling tools.' . "\n"
            . 'Why change: Schema dependencies become implicit rather than expressed through the '
            . 'collection or repository layer, making the code harder to maintain and audit for '
            . 'security.' . "\n"
            . 'How to fix: Use repositories with SearchCriteria for reads, repository save()/delete() '
            . 'for writes, or the connection API ($connection->select(), $connection->quoteInto()) when '
            . 'lower-level access is truly needed. Never concatenate user input into query strings.';
    }

    /**
     * Process PHP files to detect hard-written SQL queries
     */
    public function process(array $files): void
    {
        if (empty($files['php'])) {
            return;
        }

        foreach ($files['php'] as $file) {
            $fileContent = file_get_contents($file);
            if ($fileContent === false) {
                continue;
            }

            $this->detectSQL(Content::removeComments($fileContent), $file, $fileContent);
        }

        $this->reportResults();
    }

    /**
     * Detect SQL patterns in the cleaned content
     */
    private function detectSQL(string $cleanedContent, string $file, string $originalContent): void
    {
        $strings = $this->keepStrings($cleanedContent);
        foreach (self::SQL_PATTERNS as $sqlType => $config) {
            if (preg_match_all($config['pattern'], $strings, $matches, PREG_OFFSET_CAPTURE)) {
                $this->processMatches($matches[0], $sqlType, $config, $cleanedContent, $file, $originalContent);
            }
        }
    }

    /**
     * Blank everything but the strings, so a class named Select or a $update variable is not taken for a query.
     * Offsets are unchanged. Translated strings are sentences ("delete the item from..."), they are blanked too.
     */
    private function keepStrings(string $content): string
    {
        $strings = '';
        $beforeLast = $last = '';
        foreach (\PhpToken::tokenize($content) as $token) {
            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && $beforeLast . $last !== '__(') {
                $strings .= $token->text;
            } else {
                $strings .= $token->text === ';' ? "\0" : preg_replace('/\S/', ' ', $token->text);
            }
            if (!$token->is(T_WHITESPACE)) {
                [$beforeLast, $last] = [$last, $token->text];
            }
        }
        return $strings;
    }

    /**
     * Process regex matches for a SQL type
     */
    private function processMatches(
        array $matches,
        string $sqlType,
        array $config,
        string $cleanedContent,
        string $file,
        string $originalContent
    ): void {
        foreach ($matches as $match) {
            $offset = $match[1];
            $matchedText = substr($cleanedContent, $offset, strlen($match[0]));

            $lineNumber = substr_count(substr($cleanedContent, 0, $offset), "\n") + 1;
            $actualLineNumber = Content::findApproximateLine(
                $originalContent,
                $matchedText,
                $lineNumber,
                true
            );

            $message = $this->createMessage($sqlType, $matchedText, $config['recommendation']);
            $severity = $this->adjustSeverity($file, $config['severity']);
            if ($sqlType === 'SELECT' && $severity === 'high' && $this->isBuiltFromConstantsOnly($cleanedContent, $offset)) {
                $severity = 'medium';
                $message .= ' The query is built only from constants and table names: it is not injectable, '
                    . 'but check its cost (subquery or derived table over a whole table).';
            }

            $error = Formater::formatError($file, $actualLineNumber, $message, $severity);
            $this->storeResult($sqlType, $error);
            $this->foundCount++;
        }
    }

    /**
     * Check that no variable takes part in the statement holding the query, table name lookups aside.
     * Anything else (a concatenated or interpolated value, a bound argument) keeps the default severity.
     */
    private function isBuiltFromConstantsOnly(string $cleanedContent, int $offset): bool
    {
        // ponytail: statement = text up to the next ";" (2000 chars at most); use the tokenizer if this misgrades
        $statementEnd = strpos($cleanedContent, ';', $offset);
        $length = $statementEnd === false ? 2000 : min(2000, $statementEnd - $offset);
        $statement = substr($cleanedContent, $offset, $length);

        $withoutTableLookups = preg_replace(
            '/\$\w+(?:->\w+(?:\(\))?)*->(?:getTableName|getTable|getMainTable)\s*\([^)]*\)/',
            '',
            $statement
        );

        return !str_contains((string)$withoutTableLookups, '$');
    }

    /**
     * Adjust severity based on file location (Setup patches get reduced severity)
     */
    private function adjustSeverity(string $file, string $baseSeverity): string
    {
        if (Modules::isSetupDirectory($file)) {
            return 'low';
        }
        return $baseSeverity;
    }

    /**
     * Create a descriptive message for the detected SQL
     */
    private function createMessage(string $sqlType, string $matchedText, string $recommendation): string
    {
        $snippet = $this->truncateSQL($matchedText);

        return sprintf(
            'Hard-written %s query detected: "%s". %s',
            $sqlType,
            $snippet,
            $recommendation
        );
    }

    /**
     * Truncate long SQL for display in messages
     */
    private function truncateSQL(string $sql): string
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));

        if (strlen($sql) > 80) {
            return substr($sql, 0, 77) . '...';
        }

        return $sql;
    }

    /**
     * Store result in the appropriate category
     */
    private function storeResult(string $sqlType, array $error): void
    {
        $this->resultsByType[$sqlType][] = $error;
    }

    /**
     * Output counts for each SQL type found
     */
    private function reportResults(): void
    {
        foreach (self::SQL_PATTERNS as $sqlType => $config) {
            if (!empty($this->resultsByType[$sqlType])) {
                CliWriter::resultLine(
                    'Hard-written ' . $sqlType . ' queries',
                    count($this->resultsByType[$sqlType]),
                    $config['severity']
                );
            }
        }
    }

    /**
     * Generate report with separate entries for each SQL type
     */
    public function getReport(): array
    {
        $report = [];

        foreach (self::SQL_PATTERNS as $sqlType => $config) {
            if (!empty($this->resultsByType[$sqlType])) {
                $report[] = [
                    'ruleId' => $config['ruleId'],
                    'name' => $config['name'],
                    'shortDescription' => $config['shortDescription'],
                    'longDescription' => $config['longDescription'],
                    'files' => $this->consolidateResults($this->resultsByType[$sqlType]),
                ];
            }
        }

        return $report;
    }
}
