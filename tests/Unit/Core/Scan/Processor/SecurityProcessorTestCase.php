<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\AbstractSecurityProcessor;
use PHPUnit\Framework\TestCase;

/**
 * Runs a security processor on a whole fixture directory and compares every finding with the expected list,
 * so a false positive fails the test just as a missed finding does.
 */
abstract class SecurityProcessorTestCase extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../../fixtures/';

    /**
     * @param array<int, array{0: string, 1: string, 2: string, 3: string}> $expected
     *        rule id, level, file relative to the directory, text found on the reported line
     */
    protected function assertFindings(array $expected, AbstractSecurityProcessor $processor, string $directory): void
    {
        $root = (string)realpath(self::FIXTURES . $directory);
        $files = ['php' => [], 'xml' => [], 'graphqls' => []];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[$file->getExtension()][] = $file->getPathname();
        }
        $this->assertNotEmpty(array_filter($files), "No fixture in $directory");

        ob_start();
        $processor->process($files);
        ob_end_clean();

        $actual = [];
        $count = 0;
        foreach ($processor->getReport() as $rule) {
            $this->assertGreaterThan(0.0, (float)$rule['securitySeverity']);
            foreach ($rule['files'] as $entry) {
                $line = file($entry['file'])[$entry['startLine'] - 1] ?? '';
                $actual[] = [$rule['ruleId'], $entry['severity'], substr($entry['file'], strlen($root) + 1), trim($line)];
                $count += $entry['count'] ?? 1;
            }
        }
        sort($actual);
        sort($expected);

        $this->assertSame(
            array_map(fn(array $row): array => array_slice($row, 0, 3), $expected),
            array_map(fn(array $row): array => array_slice($row, 0, 3), $actual)
        );
        foreach ($expected as $index => $row) {
            $this->assertStringContainsString($row[3], $actual[$index][3], "Wrong line for $row[0] in $row[2]");
        }
        $this->assertSame($processor->getFoundCount(), $count);
    }
}
