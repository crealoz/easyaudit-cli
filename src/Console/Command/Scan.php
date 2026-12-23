<?php

namespace EasyAudit\Console\Command;

use EasyAudit\Console\CommandInterface;
use EasyAudit\Console\Util\Args;
use EasyAudit\Core\Scan\ExternalToolMapping;
use EasyAudit\Core\Scan\Scanner;
use EasyAudit\Core\Scan\Severity;
use EasyAudit\Service\CliWriter;
use EasyAudit\Service\Config;
use EasyAudit\Service\ProjectIdentifier;

final class Scan implements CommandInterface
{
    public function __construct(
        private Scanner $scanner,
    ) {
    }

    public function getDescription(): string
    {
        return 'Perform a security scan on Magento 2 codebase';
    }

    public function getSynopsis(): string
    {
        return 'scan [options] <path>';
    }

    public function getHelp(): string
    {
        $config = Config::load();
        $formats = implode(', ', array_keys($config['reporters']));
        $defaultFormat = $config['defaultFormat'];
        return <<<HELP
Usage: easyaudit scan [options] <path>

Scan a Magento 2 codebase for anti-patterns, code quality issues, and security problems.

Arguments:
  <path>                       Path to scan (default: current directory)

Options:
  --format=<format>            Output format: {$formats} (default: {$defaultFormat})
  --exclude=<patterns>         Comma-separated list of glob patterns to exclude
  --exclude-ext=<exts>         Comma-separated list of file extensions to exclude (e.g. .log,.tmp)
  --output=<file>              Output file path. Default: report/easyaudit-report.<format>
  --project-name=<name>        Explicit project identifier (slug)
  -h, --help                   Show this help message

Examples:
  easyaudit scan /path/to/magento
  easyaudit scan --format=sarif --output=report.sarif .
  easyaudit scan --exclude="vendor,generated" /path/to/magento
HELP;
    }

    public function run(array $argv): int
    {
        [$opts, $rest] = Args::parse($argv);

        if (Args::optBool($opts, 'help')) {
            fwrite(STDOUT, $this->getHelp() . "\n");
            return 0;
        }

        if (count($rest) > 1) {
            CliWriter::errorToStderr("Error: Only one path argument is supported.");
            return 1;
        }

        $config = Config::load();
        $reporters = $config['reporters'];
        $defaultFormat = $config['defaultFormat'];
        $format = strtolower(Args::optStr($opts, 'format', $defaultFormat)) ?? $defaultFormat;

        $allowedFormats = array_keys($reporters);
        if (!in_array($format, $allowedFormats, true)) {
            CliWriter::errorToStderr("Error: Unknown format '$format'. Allowed formats: " . implode(', ', $allowedFormats));
            return 1;
        }

        $exclude     = Args::optStr($opts, 'exclude', '');
        $output      = Args::optStr($opts, 'output');
        $excludedExt = Args::optArr($opts, 'exclude-ext');
        $projectName = Args::optStr($opts, 'project-name');
        $path        = $rest[0] ?? '.';
        define('EA_SCAN_PATH', $path);

        $result   = $this->scanner->run($exclude, $excludedExt);

        $findings = $result['findings'];
        $toolSuggestions = $result['toolSuggestions'];

        // Scan metadata, available to reporters
        $scanPathResolved = realpath($path) ?: $path;
        $findings['metadata'] = [
            'scan_path' => $scanPathResolved,
        ];
        if ($projectName !== null && $projectName !== '') {
            $findings['metadata']['project_id'] = ProjectIdentifier::resolve($projectName, $scanPathResolved);
        }

        $reporterClass = $reporters[$format];
        $payload = (new $reporterClass())->generate($findings);

        $defaultPath = "report/easyaudit-report.{$format}";

        if ($output) {
            file_put_contents($output, $payload);
        } else {
            @mkdir('report', 0775, true);
            file_put_contents($defaultPath, $payload);
        }
        $reportPath = realpath($output ?: $defaultPath) ?: ($output ?: $defaultPath);
        $fileUrl = 'file://' . $reportPath;
        CliWriter::line("Report was written to " . CliWriter::link($reportPath, $fileUrl));

        // Print tool suggestions for issues that can be fixed by external tools
        if (!empty($toolSuggestions)) {
            CliWriter::section("External tool suggestions:");
            foreach ($toolSuggestions as $ruleId => $count) {
                $description = ExternalToolMapping::getDescription($ruleId) ?? $ruleId;
                $command = ExternalToolMapping::getCommand($ruleId);
                CliWriter::line("  $count $description found - run: " . CliWriter::green($command));
            }
        }

        $this->recapSecurityFindings($findings);

        CliWriter::cta("💜 Like it? Fund it!", "https://github.com/sponsors/crealoz");

        $severities = array_column(array_merge([], ...array_column($findings, 'files')), 'severity');
        return in_array('high', $severities, true) ? 2 : (in_array('medium', $severities, true) ? 1 : 0);
    }

    /**
     * List the security rules that matched, worst potential severity first.
     */
    private function recapSecurityFindings(array $findings): void
    {
        $rules = array_filter($findings, static fn(mixed $finding): bool => isset($finding['securitySeverity']));
        if ($rules === []) {
            return;
        }
        usort($rules, static fn(array $a, array $b): int => (float)$b['securitySeverity'] <=> (float)$a['securitySeverity']);

        CliWriter::section('Security findings by potential severity (to be reviewed, not proven flaws):');
        foreach ($rules as $rule) {
            // An entry merging several detections carries their number in "count"
            $count = array_sum(array_map(static fn(array $file): int => $file['count'] ?? 1, $rule['files']));
            // Aligned columns: severity label, number of detections, rule name
            CliWriter::line(sprintf('  %-8s %4d  %s', Severity::securityLabel($rule['securitySeverity']), $count, $rule['name']));
        }
    }
}
