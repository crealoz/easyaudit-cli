<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\AdminActionAcl;

class AdminActionAclTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['adminActionDefaultAcl', 'high', 'Controller/Adminhtml/Item/Save.php', 'class Save extends'],
            ['adminActionDefaultAcl', 'high', 'Controller/Adminhtml/Item/MarkAsPaid.php', 'class MarkAsPaid extends'],
            ['adminActionDefaultAcl', 'high', 'Controller/Adminhtml/Item/Delete.php', 'class Delete extends'],
            ['adminActionDefaultAclRead', 'medium', 'Controller/Adminhtml/Item/Index.php', 'class Index extends'],
            ['adminActionAlwaysAllowed', 'high', 'Controller/Adminhtml/Item/Refund.php', 'function _isAllowed'],
        ], new AdminActionAcl(), 'AdminActionAcl/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new AdminActionAcl(), 'AdminActionAcl/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('php', (new AdminActionAcl())->getFileType());
    }
}
