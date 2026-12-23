<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\UntrustedRequestInput;

class UntrustedRequestInputTest extends SecurityProcessorTestCase
{
    public function testFindings(): void
    {
        $this->assertFindings([
            ['requestDangerousSink', 'high', 'Controller/File/Load.php', 'unserialize($payload)'],
            ['requestDangerousSinkAdmin', 'high', 'Controller/Adminhtml/File/Download.php', 'readfile('],
            ['requestIdorCandidate', 'high', 'Controller/Order/View.php', 'orderRepository->get($orderId)'],
            ['requestOpenRedirect', 'medium', 'Controller/Order/Back.php', 'setUrl($back)'],
        ], new UntrustedRequestInput(), 'UntrustedRequestInput/Bad');
    }

    public function testIgnoresSafeCode(): void
    {
        $this->assertFindings([], new UntrustedRequestInput(), 'UntrustedRequestInput/Good');
    }

    public function testFileType(): void
    {
        $this->assertSame('php', (new UntrustedRequestInput())->getFileType());
    }

    /**
     * Detections on consecutive lines are merged into one entry: each of them must still be there.
     */
    public function testEverySinkIsNamed(): void
    {
        $file = __DIR__ . '/../../../../fixtures/UntrustedRequestInput/Bad/Controller/File/Load.php';
        $processor = new UntrustedRequestInput();

        ob_start();
        $processor->process(['php' => [$file]]);
        ob_end_clean();

        $this->assertSame(3, $processor->getFoundCount());
        $message = $processor->getReport()[0]['files'][0]['message'];
        foreach (['unserialize()', 'file_get_contents()', 'include'] as $sink) {
            $this->assertStringContainsString($sink, $message);
        }
    }
}
