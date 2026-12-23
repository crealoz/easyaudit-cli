<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\GraphQlAuthorization;

class GraphQlAuthorizationTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['graphqlMutationWithoutAuth', 'high', 'Model/Resolver/DeleteOrder.php', 'function resolve'],
            ['graphqlMutationUnverified', 'medium', 'Model/Resolver/Ping.php', 'function resolve'],
            ['graphqlSensitiveQueryWithoutAuth', 'high', 'Model/Resolver/Order.php', 'function resolve'],
            ['graphqlCachedCustomerData', 'high', 'Model/Resolver/Points.php', 'function resolve'],
        ], new GraphQlAuthorization(), 'GraphQlAuthorization/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new GraphQlAuthorization(), 'GraphQlAuthorization/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('graphqls', (new GraphQlAuthorization())->getFileType());
    }
}
