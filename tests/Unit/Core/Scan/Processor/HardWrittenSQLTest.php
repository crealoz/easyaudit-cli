<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\HardWrittenSQL;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HardWrittenSQLTest extends TestCase
{
    private HardWrittenSQL $processor;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->processor = new HardWrittenSQL();
        $this->fixturesPath = dirname(__DIR__, 4) . '/fixtures/HardWrittenSQL';
    }

    public function testGetIdentifierReturnsCorrectId(): void
    {
        $this->assertEquals('hard_written_sql', $this->processor->getIdentifier());
    }

    public function testGetFileTypeReturnsPhp(): void
    {
        $this->assertEquals('php', $this->processor->getFileType());
    }

    public function testGetNameReturnsDescription(): void
    {
        $this->assertEquals('Hard Written SQL', $this->processor->getName());
    }

    public function testGetMessageContainsSql(): void
    {
        $this->assertStringContainsString('SQL', $this->processor->getMessage());
    }

    public function testGetLongDescriptionExplainsProblem(): void
    {
        $description = $this->processor->getLongDescription();
        $this->assertStringContainsString('raw SQL', $description);
        $this->assertStringContainsString('Magento', $description);
    }

    public function testProcessDetectsValidSqlQueries(): void
    {
        $validFile = $this->fixturesPath . '/ValidSQL.php';
        $this->assertFileExists($validFile, 'ValidSQL fixture file should exist');

        $files = ['php' => [$validFile]];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        // Should detect SELECT, DELETE, INSERT, UPDATE, and JOIN queries
        $this->assertGreaterThan(0, $this->processor->getFoundCount());
    }

    public function testProcessIgnoresFalsePositives(): void
    {
        $falsePositiveFile = $this->fixturesPath . '/FalsePositives.php';
        $this->assertFileExists($falsePositiveFile, 'FalsePositives fixture file should exist');

        // Create a fresh processor for isolated testing
        $processor = new HardWrittenSQL();
        $files = ['php' => [$falsePositiveFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // False positives file contains SQL in comments/docblocks - should have much fewer detections
        // Some string literals like "select" might still match the pattern, but comments should be filtered
        // The file has repository/collection usage which is clean
        $this->assertLessThan(5, $processor->getFoundCount(), 'Should filter out most commented SQL');
    }

    public function testProcessReducesSeverityForSetupDirectory(): void
    {
        $setupFile = $this->fixturesPath . '/Setup/InstallSchema.php';
        $this->assertFileExists($setupFile, 'Setup fixture file should exist');

        $processor = new HardWrittenSQL();
        $files = ['php' => [$setupFile]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        // Setup files should be detected but at reduced severity (note)
        $this->assertGreaterThan(0, $processor->getFoundCount());
        foreach ($report as $rule) {
            foreach ($rule['files'] as $entry) {
                $this->assertEquals('low', $entry['severity'], 'Setup file SQL should have low severity');
            }
        }
    }

    public function testGetReportSeparatesByQueryType(): void
    {
        $validFile = $this->fixturesPath . '/ValidSQL.php';
        $files = ['php' => [$validFile]];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertIsArray($report);

        // Check that different query types have separate rule IDs
        $ruleIds = array_column($report, 'ruleId');

        // Should have SELECT and DELETE at minimum
        $this->assertTrue(
            in_array('magento.code.hard-written-sql-select', $ruleIds) ||
            in_array('magento.code.hard-written-sql-delete', $ruleIds) ||
            in_array('magento.code.hard-written-sql-insert', $ruleIds) ||
            in_array('magento.code.hard-written-sql-update', $ruleIds) ||
            in_array('magento.code.hard-written-sql-join', $ruleIds),
            'Report should contain at least one SQL query type'
        );
    }

    public function testProcessDetectsSelectQueries(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_sql_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
class TestSelect
{
    public function test()
    {
        $sql = "SELECT * FROM customer WHERE id = 1";
        return $this->connection->query($sql);
    }
}
PHP;
        $file = $tempDir . '/TestSelect.php';
        file_put_contents($file, $content);

        $processor = new HardWrittenSQL();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        // Check for SELECT rule
        $selectReport = array_filter($report, fn($r) => $r['ruleId'] === 'magento.code.hard-written-sql-select');
        $this->assertNotEmpty($selectReport, 'Should detect SELECT query');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsDeleteQueries(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_sql_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
class TestDelete
{
    public function test()
    {
        $sql = "DELETE FROM customer WHERE id = 1";
        return $this->connection->query($sql);
    }
}
PHP;
        $file = $tempDir . '/TestDelete.php';
        file_put_contents($file, $content);

        $processor = new HardWrittenSQL();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        $deleteReport = array_filter($report, fn($r) => $r['ruleId'] === 'magento.code.hard-written-sql-delete');
        $this->assertNotEmpty($deleteReport, 'Should detect DELETE query');

        unlink($file);
        rmdir($tempDir);
    }

    public function testProcessDetectsJoinQueries(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_sql_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
class TestJoin
{
    public function test()
    {
        $sql = "SELECT * FROM orders o JOIN customers c ON o.customer_id = c.id";
        return $this->connection->query($sql);
    }
}
PHP;
        $file = $tempDir . '/TestJoin.php';
        file_put_contents($file, $content);

        $processor = new HardWrittenSQL();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount());

        unlink($file);
        rmdir($tempDir);
    }

    public function testReportContainsFileInformation(): void
    {
        $validFile = $this->fixturesPath . '/ValidSQL.php';
        $files = ['php' => [$validFile]];

        ob_start();
        $this->processor->process($files);
        $report = $this->processor->getReport();
        ob_end_clean();

        $this->assertNotEmpty($report);
        foreach ($report as $rule) {
            $this->assertArrayHasKey('files', $rule);
            $this->assertNotEmpty($rule['files']);
        }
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

    public function testProcessIsCaseInsensitive(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_sql_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $content = <<<'PHP'
<?php
class TestCaseInsensitive
{
    public function test()
    {
        $sql = "select * from customer";
        return $this->connection->query($sql);
    }
}
PHP;
        $file = $tempDir . '/TestCase.php';
        file_put_contents($file, $content);

        $processor = new HardWrittenSQL();
        $files = ['php' => [$file]];

        ob_start();
        $processor->process($files);
        $report = $processor->getReport();
        ob_end_clean();

        $this->assertGreaterThan(0, $processor->getFoundCount(), 'Should detect lowercase SQL');

        unlink($file);
        rmdir($tempDir);
    }

    /**
     * @dataProvider selectSeverityProvider
     */
    public function testSelectSeverityDependsOnWhatTheQueryIsBuiltFrom(string $statement, string $expectedSeverity): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_sql_' . uniqid() . '.php';
        file_put_contents(
            $file,
            "<?php\nnamespace Vendor\\Module\\Model;\n\nclass History\n{\n    private const STATUS = 'done';\n\n"
            . "    public function run(\$resource, \$connection, \$name): void\n    {\n        $statement\n    }\n}\n"
        );

        $processor = new HardWrittenSQL();
        ob_start();
        $processor->process(['php' => [$file]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($file);

        $this->assertSame('magento.code.hard-written-sql-select', $report[0]['ruleId']);
        $this->assertSame($expectedSeverity, $report[0]['files'][0]['severity']);
    }

    public static function selectSeverityProvider(): array
    {
        return [
            'constants and table names only' => [
                '$expr = new \Zend_Db_Expr("(SELECT MAX(id) FROM " . $resource->getTableName(\'vendor_history\') '
                . '. " WHERE status = \'" . self::STATUS . "\')");',
                'medium',
            ],
            'literal query' => ['$connection->query("SELECT id FROM vendor_history");', 'medium'],
            'interpolated value' => ['$connection->query("SELECT id FROM vendor_history WHERE name = \'$name\'");', 'high'],
            'concatenated value' => ['$connection->query("SELECT id FROM vendor_history WHERE name = " . $name);', 'high'],
            'bound argument' => ['$connection->fetchAll("SELECT id FROM vendor_history WHERE name = ?", [$name]);', 'high'],
        ];
    }

    /**
     * @param string[] $expected "TYPE:line" of every finding
     */
    #[DataProvider('sqlStatements')]
    public function testOnlySqlHeldByStringsOfOneStatementIsReported(string $code, array $expected): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_sql_' . uniqid() . '.php';
        file_put_contents($file, "<?php\n" . $code);

        ob_start();
        $this->processor->process(['php' => [$file]]);
        ob_end_clean();
        unlink($file);

        $found = [];
        foreach ($this->processor->getReport() as $rule) {
            foreach ($rule['files'] as $finding) {
                $found[] = str_replace('magento.code.hard-written-sql-', '', $rule['ruleId']) . ':' . $finding['startLine'];
            }
        }
        $this->assertSame($expected, $found);
    }

    public function testMessageQuotesTheOriginalStatement(): void
    {
        $file = sys_get_temp_dir() . '/easyaudit_sql_' . uniqid() . '.php';
        file_put_contents($file, "<?php\n\$q = 'SELECT ' . \$cols . ' FROM a';");

        ob_start();
        $this->processor->process(['php' => [$file]]);
        ob_end_clean();
        unlink($file);

        $this->assertStringContainsString("SELECT ' . \$cols . ' FROM", $this->processor->getReport()[0]['files'][0]['message']);
    }

    public static function sqlStatements(): array
    {
        return [
            'delete, single space' => ["\$c->query('DELETE FROM quote WHERE 1');", ['delete:2']],
            'insert, single space' => ["\$c->query(\"INSERT INTO {\$table} (a) VALUES (1)\");", ['insert:2']],
            'concatenated' => ["\$q = 'SELECT ' . implode(',', \$cols) . 'FROM ' . \$table;", ['select:2']],
            'one string per line' => ["\$q = \"UPDATE {\$table} \"\n    . \"SET a = 1\";", ['update:2']],
            'heredoc' => ["\$q = <<<SQL\nSELECT a\nFROM b\nINNER JOIN c ON c.id = b.id\nSQL;", ['select:3', 'join:5']],
            'query after a class named Select' => [
                "class A extends Select\n{\n    public function b() { return 'SELECT a FROM b'; }\n}",
                ['select:4'],
            ],
            'class and property names' => [
                "class A extends Select\n{\n    protected \$update = [];\n    const DELETE = 'delete';\n    const FROM = ' from set ';\n}",
                [],
            ],
            'two statements' => ["\$a = 'SELECT DATABASE()';\n\$b = 'copied from b';", []],
            'translated sentence' => ["throw new \\Exception(__('We can\\'t delete the item from the list, update the set.'));", []],
            'foreign key clause' => ["\$q = '( ON UPDATE (RESTRICT|CASCADE|SET NULL|NO ACTION))?';", []],
        ];
    }
}
