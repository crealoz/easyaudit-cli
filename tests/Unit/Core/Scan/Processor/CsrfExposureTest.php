<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\CsrfExposure;

class CsrfExposureTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['csrfValidationDisabled', 'medium', 'Controller/Item/Notify.php', 'function validateForCsrf'],
            ['csrfStateChangeOverGet', 'medium', 'Controller/Item/Delete.php', 'class Delete extends'],
            ['csrfStateChangeOverGet', 'medium', 'Controller/Item/Save.php', 'class Save implements'],
            ['csrfAdminStateChangeOverGet', 'low', 'Controller/Adminhtml/Item/Delete.php', 'class Delete extends'],
            ['csrfPublicAdminAction', 'medium', 'Controller/Adminhtml/Item/Cancel.php', '$_publicActions'],
        ], new CsrfExposure(), 'CsrfExposure/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new CsrfExposure(), 'CsrfExposure/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('php', (new CsrfExposure())->getFileType());
    }
}
