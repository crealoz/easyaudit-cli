<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Classes;
use EasyAudit\Core\Scan\Util\Controllers;
use EasyAudit\Core\Scan\Util\Functions;

/**
 * Detects GraphQL resolvers that never look at who is calling.
 *
 * GraphQL has no ACL declaration: every query and mutation is public, and each resolver does its own check.
 */
class GraphQlAuthorization extends AbstractSecurityProcessor
{
    private const STRINGS = '/"""[\s\S]*?"""|"(?:[^"\\\\\n]|\\\\.)*"/';

    /** Field name, arguments, type, directives */
    private const FIELD = '/(\w+)\s*(?:\((?:[^()]|\([^()]*\))*\))?\s*:\s*[\[\]\w!]+'
        . '((?:\s*@\w+(?:\s*\((?:[^()"]|"[^"]*")*\))?)+)/';

    private const CALLER_CHECK = '/getUserId|getUserType|getIsCustomer|AuthorizationException|AuthenticationException'
        . '|\b[gG]etCustomer\b|isAllowed/';

    private const CUSTOMER_SERVICE = '/(?:customer|(?<!sort)order|quote|cart|invoice|address|creditmemo|shipment)\w*'
        . '(?:Repository|Factory|Collection|Loader|Management)/i';

    protected const RULES = [
        'graphqlMutationWithoutAuth' => [
            'name' => 'GraphQL Mutation Without Caller Check',
            'shortDescription' => 'A mutation saves, deletes or loads customer entities and never looks at the caller.',
            'longDescription' => 'Detects GraphQL mutations whose resolver saves, deletes or loads customer entities '
                . 'without reading the user from the context or passing the context on.' . "\n"
                . 'Impact: Mutations are public. Without a check in the resolver, anyone can run this one.' . "\n"
                . 'Why change: No ACL declaration exists for GraphQL: what the resolver does not check is not '
                . 'checked.' . "\n"
                . 'How to fix: Throw GraphQlAuthorizationException when '
                . '$context->getExtensionAttributes()->getIsCustomer() is false, and compare the owner of the entity '
                . 'with $context->getUserId(). A mutation open to guests must identify its target with an unguessable '
                . 'value, such as a masked cart id.',
            'score' => '9.1',
            'precision' => 'medium',
        ],
        'graphqlSensitiveQueryWithoutAuth' => [
            'name' => 'GraphQL Query Reading Customer Data Without Caller Check',
            'shortDescription' => 'A query loads customer entities from its arguments and never looks at the caller.',
            'longDescription' => 'Detects GraphQL queries whose resolver loads orders, carts, customers or addresses from '
                . '$args without reading the user from the context or passing the context on.' . "\n"
                . 'Impact: Queries are public. With a sequential id in the arguments, all the records can be read by '
                . 'counting.' . "\n"
                . 'Why change: This is personal data, and nothing else than the resolver protects it.' . "\n"
                . 'How to fix: Throw GraphQlAuthorizationException for guests and compare the owner of the entity with '
                . '$context->getUserId(), or take an unguessable identifier.',
            'score' => '7.5',
            'precision' => 'medium',
        ],
        'graphqlCachedCustomerData' => [
            'name' => 'GraphQL Customer Data in the Shared Cache',
            'shortDescription' => 'A query cached with @cache(cacheIdentity) depends on the logged-in customer.',
            'longDescription' => 'Detects GraphQL queries with @cache(cacheIdentity: ...) whose resolver reads the '
                . 'customer from the context.' . "\n"
                . 'Impact: The cache key holds the customer group, not the customer: the answer computed for one customer '
                . 'can be served to another of the same group.' . "\n"
                . 'Why change: The leak only shows with the cache on, so it is rarely seen in development.' . "\n"
                . 'How to fix: Declare the query with @cache(cacheable: false).',
            'score' => '7.5',
            'precision' => 'medium',
        ],
        'graphqlMutationUnverified' => [
            'name' => 'GraphQL Mutation Open to Guests',
            'shortDescription' => 'A mutation never looks at the caller. No customer entity or save was seen in its resolver.',
            'longDescription' => 'Detects the other GraphQL mutations whose resolver neither reads the user from the '
                . 'context nor passes the context on.' . "\n"
                . 'Impact: Depends on the services it calls. Often intended (contact form, login), but anyone can run '
                . 'it, as often as they want.' . "\n"
                . 'Why change: A public mutation that sends mails or calls a third party can be abused.' . "\n"
                . 'How to fix: Check that guests are really meant to use it, and protect it with reCAPTCHA or a rate '
                . 'limit. Otherwise throw GraphQlAuthorizationException for guests.',
            'score' => '5.3',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'graphqlMutationWithoutAuth';
    }

    public function getFileType(): string
    {
        return 'graphqls';
    }

    public function getName(): string
    {
        return 'GraphQL Authorization';
    }

    public function getMessage(): string
    {
        return 'Detects GraphQL resolvers that expose data or changes without looking at the caller.';
    }

    public function process(array $files): void
    {
        Classes::buildClassHierarchy($files['php'] ?? []);
        foreach ($files['graphqls'] ?? [] as $file) {
            foreach ($this->fields((string)@file_get_contents($file)) as $field) {
                $this->checkResolver($field);
            }
        }
        $this->printResults();
    }

    private function checkResolver(array $field): void
    {
        $lineage = Classes::getLineage($field['resolver']);
        if ($lineage['files'] === [] || $lineage['root'] !== null) {
            // Resolver or parent outside the scan: the check may be there
            return;
        }
        $code = implode("\n", array_map(Controllers::readCode(...), $lineage['files']));
        $readsCaller = preg_match(self::CALLER_CHECK, $code) === 1;

        if ($field['cached'] && preg_match('/getUserId|getIsCustomer/', $code)) {
            $this->report('graphqlCachedCustomerData', $field, $lineage['files'][0], 'depends on the customer but is cached');
            return;
        }
        if ($readsCaller || $this->passesContextOn($code)) {
            return;
        }

        $usesCustomerData = preg_match(self::CUSTOMER_SERVICE, $code) === 1;
        if ($field['type'] === 'Mutation') {
            $sensitive = $usesCustomerData || preg_match('/->\s*(?:save|delete)\w*\s*\(/', $code);
            $this->report(
                $sensitive ? 'graphqlMutationWithoutAuth' : 'graphqlMutationUnverified',
                $field,
                $lineage['files'][0],
                'never looks at who is calling'
            );
        } elseif ($usesCustomerData && preg_match('/\$args\s*\[/', $code)) {
            $this->report(
                'graphqlSensitiveQueryWithoutAuth',
                $field,
                $lineage['files'][0],
                'loads customer data from its arguments and never looks at who is calling'
            );
        }
    }

    private function report(string $ruleId, array $field, string $file, string $problem): void
    {
        $content = (string)@file_get_contents($file);
        $line = preg_match('/function\s+resolve\s*\(/', $content, $match, PREG_OFFSET_CAPTURE)
            ? Controllers::lineAt($content, $match[0][1])
            : 1;
        $this->addFinding(
            $ruleId,
            $file,
            $line,
            sprintf('%s "%s" %s.', $field['type'], $field['name'], $problem),
            ['field' => $field['name'], 'resolver' => $field['resolver']]
        );
    }

    /**
     * The whole context given to another class counts as a check: that class can do it.
     */
    private function passesContextOn(string $code): bool
    {
        $body = (string)preg_replace('/function\s+\w+\s*\([^)]*\)/', '', $code);
        return preg_match('/[(,]\s*\$context\s*[,)]/', $body) === 1;
    }

    /**
     * Fields of the Query and Mutation types that have a resolver.
     *
     * @return array<int, array{type: string, name: string, resolver: string, cached: bool}>
     */
    private function fields(string $schema): array
    {
        // Descriptions can hold braces, parentheses and "#": blank them before looking at the structure
        $schema = (string)preg_replace_callback(
            self::STRINGS,
            static fn(array $match): string => strtr($match[0], '{}()#', '     '),
            $schema
        );
        $schema = (string)preg_replace('/#.*$/m', '', $schema);

        $fields = [];
        preg_match_all('/\btype\s+(Query|Mutation)\b[^{]*\{/', $schema, $types, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($types as $type) {
            $block = (string)Functions::extractBraceBlock($schema, $type[0][1]);
            preg_match_all(self::FIELD, $block, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (!preg_match('/@resolver\s*\(\s*class\s*:\s*"([^"]+)"/', $match[2], $resolver)) {
                    continue;
                }
                $fields[] = [
                    'type' => $type[1][0],
                    'name' => $match[1],
                    'resolver' => ltrim(str_replace('\\\\', '\\', $resolver[1]), '\\'),
                    'cached' => preg_match('/@cache\s*\([^)]*cacheIdentity/', $match[2]) === 1
                        && !preg_match('/cacheable\s*:\s*false/', $match[2]),
                ];
            }
        }
        return $fields;
    }
}
