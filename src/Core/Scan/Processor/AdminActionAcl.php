<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Controllers;

/**
 * Detects admin controllers that every admin account can call.
 */
class AdminActionAcl extends AbstractSecurityProcessor
{
    protected const RULES = [
        'adminActionAlwaysAllowed' => [
            'name' => 'Admin Action With ACL Disabled',
            'shortDescription' => 'The _isAllowed() method of an admin controller always returns true.',
            'longDescription' => 'Detects admin controllers whose _isAllowed() method only returns true.' . "\n"
                . 'Impact: Every admin account can call the action, even with a role that has no permission.' . "\n"
                . 'Why change: The override cancels the check that Magento does by default.' . "\n"
                . 'How to fix: Remove the method and declare public const ADMIN_RESOURCE = '
                . '\'Vendor_Module::resource\'.',
            'score' => '7.5',
            'precision' => 'high',
        ],
        'adminActionDefaultAcl' => [
            'name' => 'Admin Action Open to Every Admin Account',
            'shortDescription' => 'An admin controller that can change data does not declare its own ACL resource.',
            'longDescription' => 'Detects admin controllers with neither ADMIN_RESOURCE nor _isAllowed(), in the class '
                . 'or its scanned parents, unless they only display data.' . "\n"
                . 'Impact: The default resource is Magento_Backend::admin, which every admin account has. A user '
                . 'limited to the catalog can run the action by its URL. Hiding the menu entry changes nothing.' . "\n"
                . 'Why change: Role restrictions silently do not apply to this action.' . "\n"
                . 'How to fix: Declare public const ADMIN_RESOURCE = \'Vendor_Module::resource\' with a resource of '
                . 'acl.xml.',
            'score' => '7.2',
            'precision' => 'medium',
        ],
        'adminActionDefaultAclRead' => [
            'name' => 'Admin Page Open to Every Admin Account',
            'shortDescription' => 'An admin controller that displays data does not declare its own ACL resource.',
            'longDescription' => 'Detects admin controllers that only display data and have neither ADMIN_RESOURCE nor '
                . '_isAllowed(), in the class or its scanned parents.' . "\n"
                . 'Impact: The default resource is Magento_Backend::admin, which every admin account has: any of them '
                . 'can open the page or download the file by its URL.' . "\n"
                . 'Why change: Role restrictions silently do not apply to this page.' . "\n"
                . 'How to fix: Declare public const ADMIN_RESOURCE = \'Vendor_Module::resource\' with a resource of '
                . 'acl.xml.',
            'score' => '5.0',
            'precision' => 'medium',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'adminActionDefaultAcl';
    }

    public function getFileType(): string
    {
        return 'php';
    }

    public function getName(): string
    {
        return 'Admin Controllers ACL';
    }

    public function getMessage(): string
    {
        return 'Detects admin controllers that every admin account can call, whatever its role.';
    }

    public function process(array $files): void
    {
        foreach (Controllers::find($files['php'] ?? []) as $controller) {
            if ($controller['backend']) {
                $this->checkAction($controller);
            }
        }
        $this->printResults();
    }

    private function checkAction(array $controller): void
    {
        $alwaysTrue = '/function\s+_isAllowed\s*\([^)]*\)[^{]*\{\s*return\s+true\s*;/';
        if (preg_match($alwaysTrue, $controller['inherited'])) {
            $own = preg_match($alwaysTrue, $controller['code'], $match, PREG_OFFSET_CAPTURE) === 1;
            $this->addFinding(
                'adminActionAlwaysAllowed',
                $controller['file'],
                $own ? Controllers::lineAt($controller['code'], $match[0][1]) : $controller['line'],
                sprintf('_isAllowed() of "%s" always returns true: any admin account can call it.', $controller['name'])
            );
            return;
        }
        if (preg_match('/function\s+_isAllowed\s*\(/', $controller['inherited'])) {
            return;
        }

        // The code of the class comes before that of its parents: the first constant found is the one in force
        $declared = preg_match('/\bconst\s+(?:string\s+)?ADMIN_RESOURCE\s*=\s*([^;]+);/', $controller['inherited'], $constant);
        $isDefault = $declared && trim($constant[1], " \n\r\t'\"") === 'Magento_Backend::admin';
        if ($declared && !$isDefault) {
            return;
        }
        $this->addFinding(
            Controllers::isReadOnly($controller) ? 'adminActionDefaultAclRead' : 'adminActionDefaultAcl',
            $controller['file'],
            $controller['line'],
            sprintf(
                $isDefault
                    ? '"%s" uses Magento_Backend::admin, which every admin account has. Use a resource of your acl.xml.'
                    : '"%s" declares no ADMIN_RESOURCE: any admin account can call it. Declare one from your acl.xml.',
                $controller['name']
            )
        );
    }
}
