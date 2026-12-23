<?php

namespace EasyAudit\Core\Scan\Util;

/**
 * Reads the routes of webapi.xml files. The same declarations drive the REST and the SOAP endpoints.
 */
class Webapi
{
    private const WRITE_METHOD_PREFIXES = 'save|update|delete|create|remove|set|put|post';
    private const READ_METHOD_PREFIXES = 'get|load|fetch|find|list|search|read';

    /** Number of lines above a route in which an XML comment counts as its justification */
    private const JUSTIFICATION_WINDOW_LINES = 3;

    /**
     * @return array<int, array{url: string, verb: string, service: string, method: string, resources: string[],
     *         line: int, commented: bool, bound: bool}>
     */
    public static function routes(string $file): array
    {
        $xml = basename($file) === 'webapi.xml' ? Xml::loadFile($file) : false;
        if ($xml === false) {
            return [];
        }
        $lines = explode("\n", (string)file_get_contents($file));

        $routes = [];
        foreach ($xml->xpath('//route') ?: [] as $route) {
            $line = self::openingLine($route, $lines);
            $routes[] = [
                'url' => (string)$route['url'],
                'verb' => strtoupper((string)$route['method']),
                'service' => (string)($route->service['class'] ?? ''),
                'method' => (string)($route->service['method'] ?? ''),
                'resources' => array_map('strval', $route->xpath('resources/resource/@ref') ?: []),
                'line' => $line,
                'commented' => self::isCommented($lines, $line),
                'bound' => self::isBoundToCaller($route),
            ];
        }
        return $routes;
    }

    /**
     * Whether calling the route changes data, judging by the service method name first, then by the HTTP verb.
     */
    public static function isWrite(array $route): bool
    {
        return self::isWriteMethod($route['method'])
            || ($route['verb'] !== 'GET' && !self::isReadMethod($route['method']));
    }

    public static function isWriteMethod(string $method): bool
    {
        return preg_match('/^(' . self::WRITE_METHOD_PREFIXES . ')[A-Z_]/i', $method) === 1
            || in_array(strtolower($method), ['save', 'update', 'delete', 'create', 'remove'], true);
    }

    public static function isReadMethod(string $method): bool
    {
        return preg_match('/^(' . self::READ_METHOD_PREFIXES . ')[A-Z_]/i', $method) === 1
            || in_array(strtolower($method), ['get', 'load', 'fetch', 'find', 'list', 'search', 'read'], true);
    }

    /**
     * libxml gives the line where an opening tag ends: go back to the line where it starts.
     */
    private static function openingLine(\SimpleXMLElement $route, array $lines): int
    {
        $line = dom_import_simplexml($route)->getLineNo();
        while ($line > 1 && !str_contains($lines[$line - 1] ?? '', '<route')) {
            $line--;
        }
        return max(1, $line);
    }

    private static function isCommented(array $lines, int $line): bool
    {
        $start = max(0, $line - 1 - self::JUSTIFICATION_WINDOW_LINES);
        return str_contains(implode("\n", array_slice($lines, $start, $line - 1 - $start)), '<!--');
    }

    /**
     * Whether a service parameter is forced to a value taken from the session, such as %customer_id%.
     */
    private static function isBoundToCaller(\SimpleXMLElement $route): bool
    {
        foreach ($route->xpath('data/parameter[@force="true" or @force="1"]') ?: [] as $parameter) {
            if (preg_match('/^\s*%\w+%\s*$/', (string)$parameter)) {
                return true;
            }
        }
        return false;
    }
}
