<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\AdminGridAcl;

class AdminGridAclTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['adminGridWithoutAcl', 'medium', 'view/adminhtml/ui_component/shop_order_listing.xml', '<dataSource'],
            ['adminGridWithoutAcl', 'medium', 'view/adminhtml/ui_component/shop_legacy_listing.xml', '<dataSource'],
        ], new AdminGridAcl(), 'AdminGridAcl/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new AdminGridAcl(), 'AdminGridAcl/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('xml', (new AdminGridAcl())->getFileType());
    }
}
