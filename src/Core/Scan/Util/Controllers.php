<?php

namespace EasyAudit\Core\Scan\Util;

/**
 * Finds the controller actions among scanned PHP files, with the code they inherit from scanned parents.
 */
class Controllers
{
    private const BACKEND_BASES = [
        'Magento\Backend\App\Action',
        'Magento\Backend\App\AbstractAction',
    ];

    /** Base classes known to bring no HTTP verb restriction and no form key check of their own */
    private const FRONTEND_BASES = [
        'Magento\Framework\App\Action\Action',
        'Magento\Framework\App\Action\AbstractAction',
        'Magento\Customer\Controller\AbstractAccount',
    ];

    private const READ_NAME = '/^(?:Index|View|Show|Grid|List|Edit|New|NewAction|Validate|\w+(?:Grid|List|Check|Log)'
        . '|(?:Download|Export|Search|Suggest|Preview|Get|Load|Fetch)\w*)$/';

    private const WRITE_CALL = '/->\s*(?:save|delete|deleteById|cancel|placeOrder|unlink|(?:remove|insert|update)\w*'
        . '|add\w*Product)\s*\(/';

    /**
     * Concrete classes under a Controller directory that have an execute() method, own or inherited from a scanned class.
     *
     * - code: the file without comments, line numbers unchanged
     * - inherited: the same, followed by the code of the scanned parents
     * - backend: extends the backend action, whose default ACL and secret key apply
     * - complete: every parent was read or is a known Magento base class, so a missing check is really missing
     *
     * @return array<int, array{file: string, name: string, line: int, code: string, inherited: string,
     *         admin: bool, backend: bool, complete: bool}>
     */
    public static function find(array $phpFiles): array
    {
        Classes::buildClassHierarchy($phpFiles);

        $controllers = [];
        foreach ($phpFiles as $file) {
            if (!str_contains(str_replace('\\', '/', $file), '/Controller/')) {
                continue;
            }
            $content = (string)@file_get_contents($file);
            if (
                !preg_match('/^\s*(?:final\s+|readonly\s+)*class\s+(\w+)/m', $content, $class, PREG_OFFSET_CAPTURE)
                || !preg_match('/^\s*namespace\s+([^;]+);/m', $content, $namespace)
            ) {
                continue;
            }

            $lineage = Classes::getLineage(
                trim($namespace[1]) . '\\' . $class[1][0],
                [...self::BACKEND_BASES, ...self::FRONTEND_BASES]
            );
            $inherited = implode("\n", array_map(self::readCode(...), $lineage['files']));
            if (!preg_match('/function\s+execute\s*\(/', $inherited)) {
                continue;
            }

            $backend = in_array($lineage['root'], self::BACKEND_BASES, true);
            $controllers[] = [
                'file' => $file,
                'name' => $class[1][0],
                'line' => self::lineAt($content, $class[1][1]),
                'code' => Content::removeComments($content),
                'inherited' => $inherited,
                'admin' => $backend || str_contains($namespace[1], '\\Controller\\Adminhtml'),
                'backend' => $backend,
                'complete' => $backend || $lineage['root'] === null || in_array($lineage['root'], self::FRONTEND_BASES, true),
            ];
        }
        return $controllers;
    }

    /**
     * Whether an action only displays data: a display name, and no call that saves or deletes.
     * An unknown name counts as a write: "MarkAsPaid" cancels an order without calling save() itself.
     */
    public static function isReadOnly(array $controller): bool
    {
        return preg_match(self::READ_NAME, $controller['name']) === 1 && !self::callsWrite($controller);
    }

    public static function callsWrite(array $controller): bool
    {
        return preg_match(self::WRITE_CALL, $controller['code']) === 1;
    }

    public static function lineAt(string $content, int $offset): int
    {
        return substr_count($content, "\n", 0, $offset) + 1;
    }

    /**
     * Code of a file without its comments.
     */
    public static function readCode(string $file): string
    {
        return Content::removeComments((string)@file_get_contents($file));
    }
}
