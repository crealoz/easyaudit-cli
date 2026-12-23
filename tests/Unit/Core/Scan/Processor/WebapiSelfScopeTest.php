<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\WebapiSelfScope;

class WebapiSelfScopeTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['webapiSelfUnbound', 'high', 'etc/webapi.xml', 'url="/V1/shop/mine/orders/:customerId"'],
            ['webapiSelfUnbound', 'high', 'etc/webapi.xml', 'url="/V1/shop/mine/wishes"'],
            ['webapiSelfUnbound', 'high', 'etc/webapi.xml', 'url="/V1/shop/mine/invoices"'],
            ['webapiSelfUnboundRead', 'medium', 'etc/webapi.xml', 'url="/V1/shop/mine/labels"'],
        ], new WebapiSelfScope(), 'WebapiSelfScope/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new WebapiSelfScope(), 'WebapiSelfScope/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('xml', (new WebapiSelfScope())->getFileType());
    }
}
