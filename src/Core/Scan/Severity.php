<?php

namespace EasyAudit\Core\Scan;

enum Severity: string
{
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';

    /**
     * Map internal severity to SARIF spec-compliant level.
     */
    public function toSarif(): string
    {
        return match ($this) {
            self::HIGH => 'error',
            self::MEDIUM => 'warning',
            self::LOW => 'note',
        };
    }

    /**
     * Human-readable label for display.
     */
    public function label(): string
    {
        return match ($this) {
            self::HIGH => 'High',
            self::MEDIUM => 'Medium',
            self::LOW => 'Low',
        };
    }

    /**
     * Label of a SARIF "security-severity" score, on the ranges GitHub Code Scanning uses.
     */
    public static function securityLabel(string $score): string
    {
        return match (true) {
            (float)$score > 9.0 => 'critical',
            (float)$score >= 7.0 => 'high',
            (float)$score >= 4.0 => 'medium',
            default => 'low',
        };
    }

    public static function default(): self
    {
        return self::MEDIUM;
    }
}
