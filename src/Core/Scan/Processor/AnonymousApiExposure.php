<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Webapi;

/**
 * Grades the webapi.xml routes open to anonymous callers, over REST and SOAP alike.
 */
class AnonymousApiExposure extends AbstractSecurityProcessor
{
    /** Services handling customer data. "SortOrder" is not an order. */
    public const CUSTOMER_DATA = '/(?<!Sort)(?:Customer|Order|Quote|Cart|Invoice|Address(?:es)?|Credit[mM]emo|Shipment'
        . '|Token|User)s?(?![a-z])/';

    protected const RULES = [
        'anonymousApiWrite' => [
            'name' => 'Anonymous Web API Route That Changes Data',
            'shortDescription' => 'A webapi.xml route open to anonymous callers creates, changes or deletes data.',
            'longDescription' => 'Detects webapi.xml routes with resource ref="anonymous" whose service method or HTTP '
                . 'verb changes data.' . "\n"
                . 'Impact: Anyone on the internet can call the route, over REST and over SOAP, without an account. '
                . 'Unless the service checks something itself, data can be created, changed or deleted at will.' . "\n"
                . 'Why change: The ACL resource is the only check Magento does for the service. With "anonymous", '
                . 'the whole protection rests on code that this declaration does not show.' . "\n"
                . 'How to fix: Reference an ACL resource, or "self" with a forced %customer_id%. If the route must '
                . 'stay anonymous (guest checkout, login), identify the target with an unguessable value such as a '
                . 'masked cart id, and explain it in an XML comment above the route.',
            'score' => '9.1',
            'precision' => 'high',
        ],
        'anonymousApiSensitiveRead' => [
            'name' => 'Anonymous Web API Route That Reads Customer Data',
            'shortDescription' => 'A webapi.xml route open to anonymous callers reads orders, carts or customer data.',
            'longDescription' => 'Detects webapi.xml routes with resource ref="anonymous" whose service handles '
                . 'customers, orders, carts, invoices, addresses, shipments, tokens or users.' . "\n"
                . 'Impact: If the target is a sequential id, all the records can be read by counting.' . "\n"
                . 'Why change: This is personal data: reading it without an account is a data breach, even when '
                . 'nothing is changed.' . "\n"
                . 'How to fix: Reference an ACL resource, or "self" with a forced %customer_id%. If the route must '
                . 'stay anonymous, take an unguessable identifier (masked id, protect code), and explain it in an '
                . 'XML comment above the route.',
            'score' => '7.5',
            'precision' => 'high',
        ],
        'anonymousApiExposure' => [
            'name' => 'Undocumented Anonymous Web API Route',
            'shortDescription' => 'A webapi.xml route is open to anonymous callers without a justifying XML comment.',
            'longDescription' => 'Detects the other webapi.xml routes with resource ref="anonymous" that have no XML '
                . 'comment within three lines above the <route> tag.' . "\n"
                . 'Impact: The route answers without authentication. It is occasionally right (storefront catalog), '
                . 'but easy to forget after a prototype.' . "\n"
                . 'Why change: An undocumented anonymous endpoint cannot be told from a forgotten debugging route or '
                . 'a copy and paste mistake.' . "\n"
                . 'How to fix: If anonymous access is intended, say why in an XML comment directly above the route. '
                . 'Otherwise reference the right ACL resource, or "self".',
            'score' => '5.3',
            'precision' => 'high',
        ],
        'anonymousApiDocumented' => [
            'name' => 'Documented Anonymous Route on Sensitive Data',
            'shortDescription' => 'An anonymous webapi.xml route changes data or reads customer data, with a comment above it.',
            'longDescription' => 'Lists the anonymous webapi.xml routes that change data or read customer data and '
                . 'have an XML comment within three lines above.' . "\n"
                . 'Impact: None if the comment is right. A comment protects nothing, though: it can be outdated, or '
                . 'belong to something else.' . "\n"
                . 'Why change: These routes are the most exposed part of a module. They deserve to be read again at '
                . 'each audit, not to disappear from it.' . "\n"
                . 'How to fix: Check that the service identifies its target with an unguessable value. Nothing else '
                . 'to do if it does.',
            'score' => '3.1',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'anonymousApiExposure';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Anonymous Web API Routes';
    }

    public function getMessage(): string
    {
        return 'Grades the webapi.xml routes open to anonymous callers by what they give access to.';
    }

    public function process(array $files): void
    {
        foreach ($files['xml'] ?? [] as $file) {
            foreach (Webapi::routes($file) as $route) {
                if (in_array('anonymous', $route['resources'], true)) {
                    $this->grade($file, $route);
                }
            }
        }
        $this->printResults();
    }

    private function grade(string $file, array $route): void
    {
        $target = $route['service'] . '::' . $route['method'];
        $write = Webapi::isWrite($route);
        $sensitive = $write || preg_match(self::CUSTOMER_DATA, $target) === 1;
        if ($route['commented'] && !$sensitive) {
            return;
        }

        $does = $write ? 'changes data' : ($sensitive ? 'reads customer data' : 'answers');
        $ruleId = match (true) {
            $route['commented'] => 'anonymousApiDocumented',
            $write => 'anonymousApiWrite',
            $sensitive => 'anonymousApiSensitiveRead',
            default => 'anonymousApiExposure',
        };
        $this->addFinding(
            $ruleId,
            $file,
            $route['line'],
            sprintf('Route %s %s %s without authentication (%s). ', $route['verb'], $route['url'], $does, $target)
            . ($route['commented']
                ? 'A comment justifies it: check that it still holds and that the target cannot be guessed.'
                : 'Restrict the resource, or explain in an XML comment directly above why anonymous access is intentional.'),
            ['httpMethod' => $route['verb'], 'url' => $route['url'], 'service' => $target]
        );
    }
}
