<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Controllers;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Webapi;
use EasyAudit\Core\Scan\Util\Xml;

class BrokenAcl extends AbstractProcessor
{
    /** @var array<string, bool> */
    private array $aclResources = [];

    /** @var array<string, bool> Modules whose acl.xml is part of the scan, if they have one */
    private array $scannedModules = [];

    public function getIdentifier(): string
    {
        return 'brokenAcl';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Broken ACL Binding';
    }

    public function getMessage(): string
    {
        return 'Detects admin menu entries, web API routes and admin controllers that reference an ACL resource not '
            . 'defined in any acl.xml.';
    }

    public function getLongDescription(): string
    {
        return 'Flags the ACL resources used by adminhtml/menu.xml, webapi.xml and the ADMIN_RESOURCE constant of admin '
            . 'controllers that no scanned acl.xml defines. Resources of modules outside the scan (Magento core when '
            . 'vendor is excluded) are not checked.' . "\n"
            . 'Impact: Magento then only lets in the roles that have every permission. Restricted roles are locked out '
            . 'and the permission cannot be granted to them, since it does not appear in the role editor.' . "\n"
            . 'Why change: Nothing fails at startup or in the logs. The usual workaround, giving full access to the '
            . 'users who are locked out, is the real security problem.' . "\n"
            . 'How to fix: Define the missing resource id in acl.xml (commonly under the '
            . '<resource id="Magento_Backend::admin"> hierarchy), or correct the reference to use an existing one.';
    }

    public function process(array $files): void
    {
        if (empty($files['xml'])) {
            return;
        }

        $this->aclResources = [];
        $this->scannedModules = [];
        $this->collectAclResources($files['xml']);
        $this->checkMenuEntries($files['xml']);
        $this->checkRoutes($files['xml']);
        $this->checkControllers($files['php'] ?? []);

        if (!empty($this->results)) {
            echo "  \033[31m✗\033[0m Broken ACL bindings: \033[1;31m"
                . count($this->results) . "\033[0m\n";
        }
    }

    private function collectAclResources(array $xmlFiles): void
    {
        foreach ($xmlFiles as $file) {
            if (!in_array(basename($file), ['acl.xml', 'module.xml'], true)) {
                continue;
            }
            $xml = Xml::loadFile($file);
            if ($xml === false) {
                continue;
            }
            foreach ($xml->xpath('/config/module/@name') ?: [] as $name) {
                $this->scannedModules[(string)$name] = true;
            }
            foreach ($xml->xpath('//resource[@id]') as $resource) {
                $id = (string)$resource['id'];
                if ($id !== '') {
                    $this->aclResources[$id] = true;
                    // Custom modules repeat the core parents of their resources: that does not mean core is scanned
                    if (!str_starts_with($id, 'Magento_')) {
                        $this->scannedModules[explode('::', $id)[0]] = true;
                    }
                }
            }
        }
    }

    private function checkMenuEntries(array $xmlFiles): void
    {
        foreach ($xmlFiles as $file) {
            if (!$this->isAdminMenuFile($file)) {
                continue;
            }
            $xml = Xml::loadFile($file);
            if ($xml === false) {
                continue;
            }

            $fileContent = file_get_contents($file);

            foreach ($xml->xpath('//add[@resource]') as $entry) {
                $resource = (string)$entry['resource'];
                if (!$this->isBroken($resource)) {
                    continue;
                }

                $id = (string)$entry['id'];
                $line = Content::getLineNumber($fileContent, 'resource="' . $resource . '"');
                if ($line === 0 && $id !== '') {
                    $line = Content::getLineNumber($fileContent, 'id="' . $id . '"');
                }
                if ($line === 0) {
                    $line = 1;
                }

                $this->addReference(
                    $file,
                    $line,
                    sprintf('Menu entry "%s"', $id !== '' ? $id : '(unnamed)'),
                    $resource,
                    ['menuId' => $id]
                );
            }
        }
    }

    private function checkRoutes(array $xmlFiles): void
    {
        foreach ($xmlFiles as $file) {
            foreach (Webapi::routes($file) as $route) {
                foreach ($route['resources'] as $resource) {
                    if (!in_array($resource, ['anonymous', 'self'], true) && $this->isBroken($resource)) {
                        $line = Content::getLineNumber((string)file_get_contents($file), $resource, $route['line'] - 1);
                        $this->addReference(
                            $file,
                            $line ?: $route['line'],
                            sprintf('Route %s %s', $route['verb'], $route['url']),
                            $resource
                        );
                    }
                }
            }
        }
    }

    private function checkControllers(array $phpFiles): void
    {
        $constant = '/\bconst\s+(?:string\s+)?ADMIN_RESOURCE\s*=\s*[\'"]([^\'"]+)[\'"]/';
        foreach ($phpFiles as $file) {
            if (!str_contains(str_replace('\\', '/', $file), '/Controller/')) {
                continue;
            }
            $code = Controllers::readCode($file);
            if (preg_match($constant, $code, $match, PREG_OFFSET_CAPTURE) && $this->isBroken($match[1][0])) {
                $this->addReference(
                    $file,
                    Controllers::lineAt($code, $match[1][1]),
                    sprintf('Admin controller "%s"', basename($file, '.php')),
                    $match[1][0]
                );
            }
        }
    }

    /**
     * An undefined resource is only certain when the module that should define it is part of the scan.
     */
    private function isBroken(string $resource): bool
    {
        if ($resource === '' || isset($this->aclResources[$resource])) {
            return false;
        }
        return !str_contains($resource, '::') || isset($this->scannedModules[explode('::', $resource)[0]]);
    }

    private function addReference(string $file, int $line, string $source, string $resource, array $metadata = []): void
    {
        $this->foundCount++;
        $this->results[] = Formater::formatError(
            $file,
            $line,
            sprintf(
                '%s references ACL resource "%s", which is not defined in any acl.xml in the scan. Add the resource or '
                . 'correct the reference.',
                $source,
                $resource
            ),
            'high',
            0,
            $metadata + ['resource' => $resource]
        );
    }

    private function isAdminMenuFile(string $file): bool
    {
        $normalized = str_replace('\\', '/', $file);
        return str_ends_with($normalized, '/adminhtml/menu.xml');
    }
}
