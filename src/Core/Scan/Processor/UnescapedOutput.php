<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Service\CliWriter;

/**
 * Detects values printed in phtml templates without escaping.
 */
class UnescapedOutput extends AbstractProcessor
{
    protected const CONCEPTS = [];

    /**
     * Short echo tags and single-statement "php echo" tags, with the printed expression
     */
    private const OUTPUT_PATTERN = '/<\?(?:=|php\s+echo\s)(.*?);?\s*\?>/s';

    /**
     * Expressions that are safe to print as they are
     */
    private const SAFE_PATTERNS = [
        // Explicit decision of the developer
        '/@noEscape|@escapeNotVerified/',
        // Escaper methods, on $escaper or (deprecated) on $block
        '/->escape(?:Html|HtmlAttr|Url|Js|Css|Quote|XssInUrl|JsQuote)\s*\(/',
        // Methods returning rendered HTML: getChildHtml(), toHtml(), getPriceHtml()...
        '/->\w*Html\w*\s*\(/',
        // Tags built by the secure renderer
        '/\$secureRenderer->/',
        '/->getJsLayout\s*\(/',
        // Numeric casts and counts
        '/^\(\s*(?:int|integer|float|double|bool|boolean)\s*\)/',
        '/^count\s*\(/',
        // Literals: a number, or a string without interpolation
        '/^-?\d+(?:\.\d+)?$/',
        '/^\'(?:[^\'\\\\]|\\\\.)*\'$/',
        '/^"(?:[^"\\\\$]|\\\\.)*"$/',
    ];

    /**
     * Translation of a plain literal, without arguments: the text comes from translation files
     */
    private const LITERAL_TRANSLATION_PATTERN = '/^__\(\s*(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*\)$/';

    public function getIdentifier(): string
    {
        return 'magento.template.unescaped-output';
    }

    public function getFileType(): string
    {
        return 'phtml';
    }

    public function getName(): string
    {
        return 'Unescaped Output in Template';
    }

    public function getMessage(): string
    {
        return 'Detects values printed in phtml templates without escaping.';
    }

    public function getLongDescription(): string
    {
        return 'Detects <?= ... ?> and <?php echo ... ?> output in phtml templates that is neither escaped '
            . 'nor marked as safe.' . "\n"
            . 'Impact: A value printed as is ends up in the page as HTML. If it comes from a customer, '
            . 'an admin user, an import or an API, it can carry markup or script: this is the main '
            . 'source of cross-site scripting in Magento templates.' . "\n"
            . 'Why change: Whether a value is safe today depends on code far from the template. '
            . 'Escaping at output is the only place where the context (HTML, attribute, URL, '
            . 'JavaScript) is known, and it keeps the template safe when the data source changes.' . "\n"
            . 'How to fix: Use $escaper->escapeHtml() for text, escapeHtmlAttr() inside attributes, '
            . 'escapeUrl() for URLs and escapeJs() inside scripts. If the value is already safe HTML, '
            . 'say so with /* @noEscape */ before the expression. Not reported: escaper calls, methods '
            . 'whose name contains "Html", $secureRenderer output, numeric casts, count() and plain '
            . 'literals. The translation of a plain literal, __(\'Text\'), is reported as low: its text '
            . 'comes from translation files, not from user data.';
    }

    public function process(array $files): void
    {
        foreach ($files['phtml'] ?? [] as $file) {
            $content = @file_get_contents($file);
            if ($content !== false) {
                $this->processTemplate($file, $content);
            }
        }

        if (!empty($this->results)) {
            $severity = in_array('high', array_column($this->results, 'severity'), true) ? 'high' : 'low';
            CliWriter::resultLine('Unescaped output in templates', count($this->results), $severity);
        }
    }

    private function processTemplate(string $file, string $content): void
    {
        if (!preg_match_all(self::OUTPUT_PATTERN, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return;
        }

        foreach ($matches[1] as $match) {
            $expression = trim($match[0]);
            if ($expression === '' || $this->isSafe($expression)) {
                continue;
            }

            // A translated literal carries no request or database value: lower risk, still worth escaping
            $isLiteralTranslation = (bool)preg_match(self::LITERAL_TRANSLATION_PATTERN, $expression);

            $this->foundCount++;
            $this->results[] = Formater::formatError(
                $file,
                substr_count(substr($content, 0, $match[1]), "\n") + 1,
                sprintf(
                    $isLiteralTranslation
                        ? 'Unescaped translation: "%s". The text comes from translation files, not from '
                            . 'user data, but a translation can contain markup: wrap it in $escaper->escapeHtml().'
                        : 'Unescaped output: "%s". Escape it for its context ($escaper->escapeHtml(), '
                            . 'escapeHtmlAttr(), escapeUrl(), escapeJs()), or mark it /* @noEscape */ if it is '
                            . 'already safe.',
                    $this->shorten($expression)
                ),
                $isLiteralTranslation ? 'low' : 'high'
            );
        }
    }

    private function isSafe(string $expression): bool
    {
        foreach (self::SAFE_PATTERNS as $pattern) {
            if (preg_match($pattern, $expression)) {
                return true;
            }
        }
        return false;
    }

    private function shorten(string $expression): string
    {
        $expression = (string)preg_replace('/\s+/', ' ', $expression);
        return strlen($expression) > 80 ? substr($expression, 0, 77) . '...' : $expression;
    }
}
