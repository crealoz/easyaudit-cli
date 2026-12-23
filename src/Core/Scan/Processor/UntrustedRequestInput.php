<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Controllers;

/**
 * Follows request parameters in controllers to the calls where they are dangerous.
 *
 * ponytail: a parameter is followed when it is used in place or through one variable of the same file, not across
 * methods or services. A real data flow analysis (Psalm taint, for instance) is the next step if this misses too much.
 */
class UntrustedRequestInput extends AbstractSecurityProcessor
{
    /** Reading a request value: ->getParam(, $_GET, $request->getContent( */
    private const SOURCE = '(?:->\s*(?:getParams?|getPost|getPostValue|getQuery|getQueryValue|getCookie)\s*\('
        . '|(?:\$|->\s*)?(?:getRequest\(\)|request)\s*->\s*getContent\s*\(|\$_(?:GET|POST|REQUEST|COOKIE)\b)';

    /** Calls that hand their argument over unchanged, then the object chain leading to the source */
    private const UNCHANGED = '(?:(?:trim|urldecode|rawurldecode|base64_decode|json_decode|strip_tags'
        . '|\$this->\w+->\w*[dD]ecode\w*)\s*\(\s*)*(?:\$\w+(?:\s*->\s*\w+(?:\(\s*\))?)*?)?';

    private const TEXT_CAST = '(?:\(\s*(?:string|array)\s*\)\s*)?';
    private const ANY_CAST = '(?:\(\s*\w+\s*\)\s*)?';

    private const SINK = '/(?<![\w>:$])(?:(unserialize|eval|assert|file_get_contents|file_put_contents|fopen|readfile|unlink'
        . '|simplexml_load_file|curl_init|exec|shell_exec|system|passthru|proc_open|popen|call_user_func)\s*\('
        . '|((?:include|require)(?:_once)?)\b)/';

    private const HARMLESS = '/\(\s*(?:int|integer|float)\s*\)|\bintval\s*\(|\bbasename\s*\(/';

    private const ENTITY_LOAD = '/\$(?:this\s*->\s*)?_?(?:order|address|customer|quote|cart|invoice|shipment|creditmemo)\w*'
        . '(?:\s*->\s*create\s*\(\s*\))?\s*->\s*(?:get|getById|load|loadByIncrementId)\s*\(/i';

    /** The entity is compared with the session, or identified by something that cannot be guessed */
    private const OWNERSHIP = '/getCustomerId\s*\(|canView|orderLoader|getProtectCode|hash_equals|getLastRealOrder'
        . '|getLastOrderId|->\s*getQuote\s*\(/i';

    private const URL_CHECK = '/isInternal|isUrlInternal|isOwnOrigin|parse_url|str_starts_with|strpos|validat\w*Url|isValidUrl/i';

    protected const RULES = [
        'requestDangerousSink' => [
            'name' => 'Request Value in a Dangerous Call',
            'shortDescription' => 'A storefront controller passes a request value to unserialize(), a file or a system call.',
            'longDescription' => 'Detects storefront controllers that pass a request parameter to unserialize(), eval(), '
                . 'include, a file function, curl_init() or a system command.' . "\n"
                . 'Impact: Depending on the call, any visitor can run code on the server, read its files (env.php '
                . 'included) or make it send requests inside the network.' . "\n"
                . 'Why change: These calls give the caller of the URL control over the server.' . "\n"
                . 'How to fix: Do not pass request values to them. Decode data with the JSON serializer, choose files '
                . 'from a fixed list, and use basename() and a fixed directory for a file name.',
            'score' => '9.3',
            'precision' => 'medium',
        ],
        'requestDangerousSinkAdmin' => [
            'name' => 'Request Value in a Dangerous Admin Call',
            'shortDescription' => 'An admin controller passes a request value to unserialize(), a file or a system call.',
            'longDescription' => 'Detects admin controllers that pass a request parameter to unserialize(), eval(), '
                . 'include, a file function, curl_init() or a system command.' . "\n"
                . 'Impact: An admin account, stolen or limited to a few screens, becomes access to the server and to '
                . 'env.php.' . "\n"
                . 'Why change: Admin roles are meant to limit what an account can do. This call goes past them.' . "\n"
                . 'How to fix: Choose files from a fixed list, use basename() and a fixed directory for a file name, '
                . 'and decode data with the JSON serializer.',
            'score' => '7.2',
            'precision' => 'medium',
        ],
        'requestIdorCandidate' => [
            'name' => 'Customer Entity Loaded From a Request Id',
            'shortDescription' => 'A storefront controller loads an order, cart or customer by a request id without an '
                . 'ownership check.',
            'longDescription' => 'Detects storefront controllers that load an order, address, customer, cart, invoice or '
                . 'shipment with an id from the request, when the class never compares it with the session.' . "\n"
                . 'Impact: Ids are sequential: a visitor who changes the number in the URL reaches the data of '
                . 'another customer.' . "\n"
                . 'Why change: Being logged in does not prove that the order is yours.' . "\n"
                . 'How to fix: Compare getCustomerId() of the entity with the customer session before using it, or use '
                . 'Magento\Sales\Controller\AbstractController\OrderViewAuthorizationInterface for orders.',
            'score' => '7.5',
            'precision' => 'medium',
        ],
        'requestOpenRedirect' => [
            'name' => 'Open Redirect',
            'shortDescription' => 'A controller redirects to a URL taken from the request without checking it.',
            'longDescription' => 'Detects setUrl() and setRedirect() called with a URL from the request, when the class '
                . 'shows no check of that URL.' . "\n"
                . 'Impact: A link on your own domain sends the visitor to any site, which makes phishing '
                . 'credible.' . "\n"
                . 'Why change: Customers and mail filters trust the domain they see in the link.' . "\n"
                . 'How to fix: Redirect to a route with setPath(), or check the URL first with '
                . 'Magento\Framework\Url\HostChecker::isOwnOrigin().',
            'score' => '5.4',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'requestDangerousSink';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Untrusted Request Input';
    }

    public function getMessage(): string
    {
        return 'Detects request parameters used without a check in controllers.';
    }

    public function process(array $files): void
    {
        foreach (Controllers::find($files['php'] ?? []) as $controller) {
            $this->checkDangerousCalls($controller);
            $this->checkRedirects($controller);
            // Admin accounts are allowed to open any order: their limits are the ACL's concern
            if (!$controller['admin'] && !preg_match(self::OWNERSHIP, $controller['inherited'])) {
                $this->checkEntityLoads($controller);
            }
        }
        $this->printResults();
    }

    private function checkDangerousCalls(array $controller): void
    {
        $tainted = $this->contains($controller['code'], self::TEXT_CAST);
        foreach ($this->calls(self::SINK, $controller['code']) as [$line, $arguments, $match]) {
            if (!preg_match($tainted, $arguments) || preg_match(self::HARMLESS, $arguments)) {
                continue;
            }
            $sink = ($match[2][0] ?? '') !== '' ? $match[2][0] : $match[1][0] . '()';
            $this->addFinding(
                $controller['admin'] ? 'requestDangerousSinkAdmin' : 'requestDangerousSink',
                $controller['file'],
                $line,
                sprintf('A request value reaches %s in "%s".', $sink, $controller['name']),
                ['sink' => $sink]
            );
        }
    }

    private function checkRedirects(array $controller): void
    {
        if (preg_match(self::URL_CHECK, $controller['inherited'])) {
            return;
        }
        $variables = $this->variables($controller['code'], self::TEXT_CAST);
        $isRequestValue = '/^\s*(?:' . self::TEXT_CAST . self::UNCHANGED . self::SOURCE . ($variables ? "|$variables" : '') . ')/';
        foreach ($this->calls('/->\s*(?:setUrl|setRedirect)\s*\(/', $controller['code']) as [$line, $arguments]) {
            if (preg_match($isRequestValue, $arguments)) {
                $this->addFinding(
                    'requestOpenRedirect',
                    $controller['file'],
                    $line,
                    sprintf('"%s" redirects to a URL taken from the request without checking it.', $controller['name'])
                );
            }
        }
    }

    private function checkEntityLoads(array $controller): void
    {
        // A cast to int does not help here: the id of another customer is an integer too
        $tainted = $this->contains($controller['code'], self::ANY_CAST);
        foreach ($this->calls(self::ENTITY_LOAD, $controller['code']) as [$line, $arguments]) {
            if (preg_match($tainted, $arguments)) {
                $this->addFinding(
                    'requestIdorCandidate',
                    $controller['file'],
                    $line,
                    sprintf(
                        '"%s" loads a customer entity by a request id and never compares its owner with the session.',
                        $controller['name']
                    )
                );
            }
        }
    }

    /**
     * Pattern matching an expression that holds a request value, in place or through a variable.
     */
    private function contains(string $code, string $cast): string
    {
        $variables = $this->variables($code, $cast);
        return '/' . self::SOURCE . ($variables ? "|$variables" : '') . '/';
    }

    /**
     * Alternation of the variables assigned straight from the request. The result of a service that received
     * a request value is not one of them. Empty when there is none.
     */
    private function variables(string $code, string $cast): string
    {
        preg_match_all('/(\$\w+)\s*=(?!=)\s*' . $cast . self::UNCHANGED . self::SOURCE . '/', $code, $matches);
        $variables = array_map(static fn(string $name): string => preg_quote($name, '/') . '\b', array_unique($matches[1]));
        return implode('|', $variables);
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: array}> Line, arguments and match of each call
     */
    private function calls(string $pattern, string $code): array
    {
        preg_match_all($pattern, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        return array_map(fn(array $match): array => [
            Controllers::lineAt($code, $match[0][1]),
            $this->arguments($code, $match[0][1] + strlen($match[0][0])),
            $match,
        ], $matches);
    }

    /**
     * Text from an offset to the parenthesis that closes the call, or to the end of the statement.
     */
    private function arguments(string $code, int $start): string
    {
        $depth = 0;
        for ($i = $start, $length = strlen($code); $i < $length; $i++) {
            if ($code[$i] === '(') {
                $depth++;
            } elseif ($code[$i] === ';' || ($code[$i] === ')' && --$depth < 0)) {
                break;
            }
        }
        return substr($code, $start, $i - $start);
    }
}
