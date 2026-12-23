<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\AnonymousApiExposure;

class AnonymousApiExposureGradingTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['anonymousApiWrite', 'high', 'etc/webapi.xml', 'url="/V1/shop/orders/:id" method="DELETE"'],
            ['anonymousApiWrite', 'high', 'etc/webapi.xml', 'url="/V1/shop/wipe" method="GET"'],
            ['anonymousApiSensitiveRead', 'high', 'etc/webapi.xml', 'url="/V1/shop/orders/:id" method="GET"'],
            ['anonymousApiExposure', 'medium', 'etc/webapi.xml', 'url="/V1/shop/labels" method="GET"'],
            ['anonymousApiExposure', 'medium', 'etc/webapi.xml', 'url="/V1/shop/labels/search" method="POST"'],
            ['anonymousApiExposure', 'medium', 'etc/webapi.xml', 'url="/V1/shop/sort" method="GET"'],
            ['anonymousApiDocumented', 'low', 'etc/webapi.xml', 'url="/V1/shop/customers/:id" method="DELETE"'],
        ], new AnonymousApiExposure(), 'AnonymousApiExposure/Graded');
    }

    public function testFileType(): void
    {
        $this->assertSame('xml', (new AnonymousApiExposure())->getFileType());
    }
}
