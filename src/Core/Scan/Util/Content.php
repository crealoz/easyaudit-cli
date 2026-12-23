<?php

namespace EasyAudit\Core\Scan\Util;

class Content
{
    public static function getLineNumber(string $fileContent, string $searchString, int $afterLine = 0): int
    {
        // Search by offset so a search string spanning several lines is found too (#39)
        $start = 0;
        for ($i = 0; $i < $afterLine; $i++) {
            $newline = strpos($fileContent, "\n", $start);
            if ($newline === false) {
                return 0;
            }
            $start = $newline + 1;
        }
        $first = $searchString === '' ? false : strpos($fileContent, $searchString, $start);
        if ($first === false) {
            return 0;
        }

        // Whole names first: $mode must not stop on $modeEnabler, nor Foo\Bar on Foo\BarInterface
        $pos = $first;
        $length = strlen($searchString);
        $isName = preg_match('/\w$/D', $searchString) === 1;
        while ($isName && $pos !== false && preg_match('/\G[\w\\\\]/', $fileContent, $next, 0, $pos + $length)) {
            $pos = strpos($fileContent, $searchString, $pos + 1);
        }
        return substr_count($fileContent, "\n", 0, $pos === false ? $first : $pos) + 1;
    }

    public static function extractContent(string $fileContent, int $startLine, int $endLine): string
    {
        $lines = explode("\n", $fileContent);
        $extractedLines = array_slice($lines, $startLine - 1, $endLine - $startLine + 1);
        return implode("\n", $extractedLines);
    }

    /**
     * Remove PHP comments (block, line, and hash) from a PHP file, a template or a fragment of PHP code.
     * Tokenized, so "//", "#" or "/*" inside a string, a heredoc or the HTML of a template are kept.
     * Line breaks inside block comments are kept, so line numbers match the original file.
     */
    public static function removeComments(string $content): string
    {
        // Without an opening tag, the tokenizer takes a fragment for HTML
        $openingTag = str_contains($content, '<?') ? '' : '<?php ';

        $code = '';
        foreach (\PhpToken::tokenize($openingTag . $content) as $token) {
            $code .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? str_repeat("\n", substr_count($token->text, "\n")) : $token->text;
        }
        return substr($code, strlen($openingTag));
    }

    /**
     * Find the actual line number of a needle near an approximate line.
     *
     * Searches a window around the approximate line in the original content.
     * Optionally normalizes whitespace for matching (useful for multi-line SQL).
     */
    public static function findApproximateLine(
        string $original,
        string $needle,
        int $approxLine,
        bool $normalizeWhitespace = false
    ): int {
        $lines = explode("\n", $original);
        $searchStart = max(0, $approxLine - 10);
        $searchEnd = min(count($lines), $approxLine + 10);
        $normalizedNeedle = preg_replace('/\s+/', ' ', $needle);

        for ($i = $searchStart; $i < $searchEnd; $i++) {
            if ($normalizeWhitespace) {
                $normalizedLine = preg_replace('/\s+/', ' ', $lines[$i]);
                if (str_contains($normalizedLine, trim($normalizedNeedle))) {
                    return $i + 1;
                }
            } else {
                if (str_contains($lines[$i], $needle)) {
                    return $i + 1;
                }
            }
        }

        return $approxLine;
    }
}
