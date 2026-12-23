<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Webapi;

/**
 * Detects "self" webapi.xml routes that do not tie the call to the logged-in customer.
 */
class WebapiSelfScope extends AbstractSecurityProcessor
{
    protected const RULES = [
        'webapiSelfUnbound' => [
            'name' => 'Customer Route Not Bound to the Caller',
            'shortDescription' => 'A "self" webapi.xml route lets the caller choose whose data is read or changed.',
            'longDescription' => 'Detects webapi.xml routes with resource ref="self" that force no parameter from the '
                . 'session, when they change data, handle customer data or take an identifier in the URL.' . "\n"
                . 'Impact: "self" only checks that a customer is logged in. If the service receives the customer or '
                . 'the entity id from the request, any customer can reach the data of the others.' . "\n"
                . 'Why change: The name "self" suggests a protection that is not there. It comes from the forced '
                . 'parameter, which Magento overwrites with the id of the caller.' . "\n"
                . 'How to fix: Add <data><parameter name="customerId" force="true">%customer_id%</parameter></data> '
                . 'to the route, and let the service filter on it. If the service reads the customer from '
                . 'UserContextInterface itself, the route is safe.',
            'score' => '8.1',
            'precision' => 'medium',
        ],
        'webapiSelfUnboundRead' => [
            'name' => 'Customer Route Without Forced Identity',
            'shortDescription' => 'A "self" webapi.xml route forces no parameter from the session.',
            'longDescription' => 'Detects the other webapi.xml routes with resource ref="self" that force no parameter '
                . 'from the session.' . "\n"
                . 'Impact: Usually none: the service handles no customer data by its name and takes no identifier in '
                . 'the URL. Magento still maps query parameters to the arguments of the method.' . "\n"
                . 'Why change: A route tied to the caller stays safe when an argument is added to the service.' . "\n"
                . 'How to fix: Force the parameter that identifies the customer with %customer_id%, or check that the '
                . 'service reads it from UserContextInterface.',
            'score' => '5.0',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'webapiSelfUnbound';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Customer Web API Routes';
    }

    public function getMessage(): string
    {
        return 'Detects "self" webapi.xml routes that are not bound to the logged-in customer.';
    }

    public function process(array $files): void
    {
        foreach ($files['xml'] ?? [] as $file) {
            foreach (Webapi::routes($file) as $route) {
                if (!in_array('self', $route['resources'], true) || $route['bound']) {
                    continue;
                }
                // ponytail: the service is not read, so one using UserContextInterface is reported too;
                // resolve the preference of the interface if this proves noisy
                $target = $route['service'] . '::' . $route['method'];
                $exposed = Webapi::isWrite($route)
                    || str_contains($route['url'], ':')
                    || preg_match(AnonymousApiExposure::CUSTOMER_DATA, $target) === 1;
                $this->addFinding(
                    $exposed ? 'webapiSelfUnbound' : 'webapiSelfUnboundRead',
                    $file,
                    $route['line'],
                    sprintf(
                        'Route %s %s only requires a logged-in customer and forces no %%customer_id%%: check that %s '
                        . 'does not take the customer from the request.',
                        $route['verb'],
                        $route['url'],
                        $target
                    ),
                    ['httpMethod' => $route['verb'], 'url' => $route['url'], 'service' => $target]
                );
            }
        }
        $this->printResults();
    }
}
