<?php

namespace EasyAudit\Core\Scan\Util;

use EasyAudit\Service\Paths;

class Formater
{
    /**
     * SARIF level names some processors use, mapped to the internal levels every reporter understands.
     */
    private const SEVERITY_ALIASES = ['error' => 'high', 'warning' => 'medium', 'note' => 'low'];

    public static function formatError(
        string $file,
        int $startLine,
        string $message = '',
        string $severity = 'medium',
        int $endLine = 0,
        array $metadata = []
    ): array {
        $result = [
            'file' => Paths::getAbsolutePath($file),
            'startLine' => $startLine,
            'endLine' => $endLine === 0 ? $startLine : $endLine,
            'message' => $message,
            'severity' => self::SEVERITY_ALIASES[$severity] ?? $severity,
        ];

        if (!empty($metadata)) {
            $result['metadata'] = $metadata;
        }

        return $result;
    }
}
