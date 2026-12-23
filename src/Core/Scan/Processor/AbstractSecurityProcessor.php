<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Severity;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Service\CliWriter;

/**
 * Base of the security processors: one rule per potential severity.
 *
 * The score of a rule crosses who can reach the code and what it lets them do. Static analysis cannot prove a flaw:
 * the score says how bad the finding would be if the review confirms it.
 *
 *                              changes data     customer data    anything else
 *   anonymous caller           critical (9.x)   high (7.5)       medium (5.x)
 *   any logged-in customer     high (8.x)       high (8.x)       medium (5.x)
 *   any admin account          high (7.x)       medium (5.x)     low
 *   needs a victim's click     medium (5-6)     -                low (3.x)
 *
 * SARIF carries this score on the rule, not on each result: a different score needs a different rule id.
 */
abstract class AbstractSecurityProcessor extends AbstractProcessor
{
    /**
     * Rule id => rule. "score" is the SARIF security-severity (0.1 to 10.0), "precision" the SARIF precision.
     *
     * @var array<string, array{name: string, shortDescription: string, longDescription: string, score: string,
     *      precision: string}>
     */
    protected const RULES = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $resultsByRule = [];

    public function getLongDescription(): string
    {
        return implode("\n\n", array_column(static::RULES, 'longDescription'));
    }

    public function getReport(): array
    {
        $report = [];
        foreach (static::RULES as $ruleId => $rule) {
            if (empty($this->resultsByRule[$ruleId])) {
                continue;
            }
            $report[] = [
                'ruleId' => $ruleId,
                'name' => $rule['name'],
                'shortDescription' => $rule['shortDescription'],
                'longDescription' => $rule['longDescription'],
                'concepts' => static::CONCEPTS,
                'securitySeverity' => $rule['score'],
                'precision' => $rule['precision'],
                'files' => $this->consolidateResults($this->resultsByRule[$ruleId]),
            ];
        }
        return $report;
    }

    protected function addFinding(string $ruleId, string $file, int $line, string $message, array $metadata = []): void
    {
        $this->foundCount++;
        $this->resultsByRule[$ruleId][] = Formater::formatError($file, $line, $message, $this->level($ruleId), 0, $metadata);
    }

    protected function printResults(): void
    {
        foreach (array_intersect_key(static::RULES, $this->resultsByRule) as $ruleId => $rule) {
            CliWriter::resultLine($rule['name'], count($this->resultsByRule[$ruleId]), $this->level($ruleId));
        }
    }

    /**
     * Internal severity of a rule: the three levels have no "critical".
     */
    private function level(string $ruleId): string
    {
        $label = Severity::securityLabel(static::RULES[$ruleId]['score']);
        return $label === 'critical' ? 'high' : $label;
    }
}
