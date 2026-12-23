<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Content;

/**
 * Detects admin UI component listings without an aclResource.
 */
class AdminGridAcl extends AbstractSecurityProcessor
{
    protected const RULES = [
        'adminGridWithoutAcl' => [
            'name' => 'Admin Grid Without ACL Resource',
            'shortDescription' => 'An admin UI component listing has no aclResource: any admin account can read its data.',
            'longDescription' => 'Detects admin UI component listings that declare a data provider and no '
                . '<aclResource>.' . "\n"
                . 'Impact: The rows of a grid are not served by the controller of the page but by the shared '
                . 'mui/index/render action. It only checks the aclResource of the data source: without one, any '
                . 'admin account can read the whole grid, whatever its role.' . "\n"
                . 'Why change: The ACL of the page gives a false sense of safety, since the data does not go '
                . 'through it.' . "\n"
                . 'How to fix: Add <aclResource>Vendor_Module::resource</aclResource> to the <settings> of the '
                . '<dataSource>, with the resource already used by the controller.',
            'score' => '5.4',
            'precision' => 'high',
        ],
    ];

    public function getIdentifier(): string
    {
        return 'adminGridWithoutAcl';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Admin Grids ACL';
    }

    public function getMessage(): string
    {
        return 'Detects admin UI component listings that any admin account can read.';
    }

    public function process(array $files): void
    {
        $listings = [];
        $protected = [];
        foreach ($files['xml'] ?? [] as $file) {
            if (!preg_match('#/view/(?:adminhtml|base)/ui_component/[^/]+\.xml$#', str_replace('\\', '/', $file))) {
                continue;
            }
            $content = (string)@file_get_contents($file);
            if (!str_contains($content, '<listing')) {
                continue;
            }
            // Magento merges the files of the same name: the resource may come from another module
            if (str_contains($content, 'aclResource')) {
                $protected[basename($file)] = true;
            } elseif ($this->declaresDataProvider($content)) {
                $listings[$file] = $content;
            }
        }

        foreach ($listings as $file => $content) {
            if (isset($protected[basename($file)])) {
                continue;
            }
            $this->addFinding(
                'adminGridWithoutAcl',
                $file,
                Content::getLineNumber($content, '<dataSource') ?: 1,
                sprintf(
                    'The grid "%s" has no aclResource: any admin account can read its data through mui/index/render.',
                    basename($file, '.xml')
                )
            );
        }
        $this->printResults();
    }

    /**
     * A file that only adds columns to the grid of another module declares no data provider.
     */
    private function declaresDataProvider(string $content): bool
    {
        return preg_match('/<dataProvider\b[^>]*\bclass\s*=/', $content) === 1
            || preg_match('/<argument\b[^>]*\bname="dataProvider"[^>]*configurableObject/', $content) === 1;
    }
}
