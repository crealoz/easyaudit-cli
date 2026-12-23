<?php

namespace EasyAudit\Tests\Core\Scan\Util;

use EasyAudit\Core\Report\SarifReporter;
use EasyAudit\Core\Scan\Util\Formater;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormaterSeverityTest extends TestCase
{
    /**
     * Processors may use the SARIF names of the levels: the level they asked for must reach the report.
     */
    #[DataProvider('severities')]
    public function testSeverityReachesTheReportUnchanged(string $given, string $stored, string $sarif): void
    {
        $entry = Formater::formatError('/tmp/a.xml', 3, 'message', $given);
        $this->assertSame($stored, $entry['severity']);

        $report = json_decode((new SarifReporter())->generate([['ruleId' => 'r', 'files' => [$entry]]]), true);
        $this->assertSame($sarif, $report['runs'][0]['results'][0]['level']);
    }

    public static function severities(): array
    {
        return [
            'error' => ['error', 'high', 'error'],
            'warning' => ['warning', 'medium', 'warning'],
            'note' => ['note', 'low', 'note'],
            'high' => ['high', 'high', 'error'],
            'medium' => ['medium', 'medium', 'warning'],
            'low' => ['low', 'low', 'note'],
        ];
    }
}
