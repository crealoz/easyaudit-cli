<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Controllers;

/**
 * Detects controller actions another site can trigger in the browser of a logged-in user.
 *
 * Magento checks the form key of POST requests only: a GET request that changes data has no protection.
 */
class CsrfExposure extends AbstractSecurityProcessor
{
    private const WRITE_NAME = '/^(?:Mass|Inline)|Save|Delete|Remove|Update|Create|Add(?!ress)|Post(?![a-z])|Submit|Cancel'
        . '|Upload|Import|Reset|Enable|Disable/';

    private const DISABLED = '/function\s+validateForCsrf\s*\([^)]*\)[^{]*\{\s*return\s+true\s*;/';

    /** Words showing that the caller is authenticated some other way, as in a payment webhook */
    private const OTHER_CHECK = '/hash_hmac|hash_equals|openssl_verify|signature|hmac|verif|token/i';

    /** The action checks the form key or the HTTP verb itself */
    private const OWN_CHECK = '/formKeyValidator|FormKey\\\\Validator|->\s*isPost\s*\(|getMethod\s*\(/';

    protected const RULES = [
        'csrfValidationDisabled' => [
            'name' => 'CSRF Validation Disabled',
            'shortDescription' => 'validateForCsrf() always returns true and the class shows no other check of the caller.',
            'longDescription' => 'Detects controllers whose validateForCsrf() only returns true, when nothing in the '
                . 'class looks like a signature or token check.' . "\n"
                . 'Impact: Any site can post to the action with the session of the visitor. If it is a webhook, '
                . 'anyone can forge its calls.' . "\n"
                . 'Why change: Turning the form key off is normal for a webhook, but something must replace it.' . "\n"
                . 'How to fix: Verify the signature of the caller (hash_hmac() then hash_equals()) before any '
                . 'processing. If the form comes from the store itself, remove CsrfAwareActionInterface.',
            'score' => '6.5',
            'precision' => 'medium',
        ],
        'csrfStateChangeOverGet' => [
            'name' => 'Storefront Action Changing Data Over GET',
            'shortDescription' => 'A storefront controller that saves or deletes data accepts GET requests without a form key.',
            'longDescription' => 'Detects storefront controllers that save or delete data, accept GET and check '
                . 'neither the form key nor the HTTP verb.' . "\n"
                . 'Impact: Magento checks the form key of POST requests only. A link or an image on another site is '
                . 'enough to run the action with the session of the visitor.' . "\n"
                . 'Why change: Browsers, crawlers and link previews also send GET requests on their own.' . "\n"
                . 'How to fix: Implement HttpPostActionInterface only. Magento then rejects GET and checks the form '
                . 'key by itself.',
            'score' => '5.4',
            'precision' => 'medium',
        ],
        'csrfPublicAdminAction' => [
            'name' => 'Admin Action Without Secret Key',
            'shortDescription' => 'An admin action that can change data is listed in $_publicActions.',
            'longDescription' => 'Detects admin controllers with a non-empty $_publicActions, unless they only display '
                . 'data.' . "\n"
                . 'Impact: The secret key of admin URLs is not checked for these actions: a link followed by a '
                . 'logged-in admin runs them.' . "\n"
                . 'Why change: The secret key is what protects admin GET requests from other sites.' . "\n"
                . 'How to fix: Remove the action from $_publicActions, or implement HttpPostActionInterface.',
            'score' => '5.4',
            'precision' => 'medium',
        ],
        'csrfAdminStateChangeOverGet' => [
            'name' => 'Admin Action Changing Data Over GET',
            'shortDescription' => 'An admin controller that saves or deletes data accepts GET requests.',
            'longDescription' => 'Detects admin controllers that save or delete data and accept GET.' . "\n"
                . 'Impact: Low with the default configuration: the secret key of the URL protects the action. It no '
                . 'longer does when "Add Secret Key to URLs" is turned off.' . "\n"
                . 'Why change: One setting separates this action from a link that deletes data.' . "\n"
                . 'How to fix: Implement HttpPostActionInterface and call the action with a form or a data-post link.',
            'score' => '3.1',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'csrfValidationDisabled';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Cross-Site Request Forgery';
    }

    public function getMessage(): string
    {
        return 'Detects controller actions another site can trigger with the session of a user.';
    }

    public function process(array $files): void
    {
        foreach (Controllers::find($files['php'] ?? []) as $controller) {
            $this->checkAction($controller);
        }
        $this->printResults();
    }

    /**
     * @param array{file: string, name: string, line: int, code: string, inherited: string, admin: bool,
     *        backend: bool, complete: bool} $controller
     */
    private function checkAction(array $controller): void
    {
        $name = $controller['name'];

        if (preg_match(self::DISABLED, $controller['code'], $match, PREG_OFFSET_CAPTURE)) {
            if (!preg_match(self::OTHER_CHECK, $controller['inherited'])) {
                $this->addFinding(
                    'csrfValidationDisabled',
                    $controller['file'],
                    Controllers::lineAt($controller['code'], $match[0][1]),
                    sprintf('"%s" accepts requests from any site: no form key, and no signature check found.', $name)
                );
            }
            return;
        }

        $public = '/\$_publicActions\s*=\s*(?:array\s*\(|\[)\s*[\'"]/';
        if (
            $controller['admin']
            && preg_match($public, $controller['code'], $match, PREG_OFFSET_CAPTURE)
            && !Controllers::isReadOnly($controller)
        ) {
            $this->addFinding(
                'csrfPublicAdminAction',
                $controller['file'],
                Controllers::lineAt($controller['code'], $match[0][1]),
                sprintf('"%s" is in $_publicActions: the secret key of its URL is not checked.', $name)
            );
            return;
        }

        if (!$controller['complete']) {
            return;
        }
        if (
            preg_match(self::WRITE_NAME, $name)
            && Controllers::callsWrite($controller)
            && $this->acceptsGet($controller['inherited'])
            && !preg_match(self::OWN_CHECK, $controller['inherited'])
        ) {
            $this->addFinding(
                $controller['admin'] ? 'csrfAdminStateChangeOverGet' : 'csrfStateChangeOverGet',
                $controller['file'],
                $controller['line'],
                sprintf('"%s" changes data and accepts GET requests. Implement HttpPostActionInterface only.', $name)
            );
        }
    }

    /**
     * Magento accepts every verb when the action implements none of the Http*ActionInterface.
     */
    private function acceptsGet(string $code): bool
    {
        return str_contains($code, 'HttpGetActionInterface')
            || !preg_match('/Http(?:Post|Put|Delete|Patch)ActionInterface/', $code);
    }
}
