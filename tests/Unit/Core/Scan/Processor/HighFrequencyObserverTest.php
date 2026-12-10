<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\HighFrequencyObserver;
use PHPUnit\Framework\TestCase;

class HighFrequencyObserverTest extends TestCase
{
    public function testMetadata(): void
    {
        $processor = new HighFrequencyObserver();
        $this->assertSame('highFrequencyObserver', $processor->getIdentifier());
        $this->assertSame('xml', $processor->getFileType());
        $this->assertNotEmpty($processor->getName());
        $this->assertNotEmpty($processor->getMessage());
        $this->assertStringContainsString('events.xml', $processor->getLongDescription());
    }

    public function testListsObserversOnFrequentEventsOnly(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_events_' . uniqid();
        mkdir($tempDir, 0777, true);
        $eventsFile = $tempDir . '/events.xml';
        file_put_contents($eventsFile, <<<'XML'
<?xml version="1.0"?>
<config>
    <event name="layout_generate_blocks_after">
        <observer name="vendor_layout" instance="Vendor\Module\Observer\Layout"/>
    </event>
    <event name="catalog_product_load_after">
        <observer name="vendor_product" instance="Vendor\Module\Observer\Product"/>
        <observer name="vendor_off" instance="Vendor\Module\Observer\Off" disabled="true"/>
    </event>
    <event name="sales_order_place_after">
        <observer name="vendor_order" instance="Vendor\Module\Observer\Order"/>
    </event>
</config>
XML);
        // Same content in another kind of file: not an events.xml, ignored
        $otherFile = $tempDir . '/di.xml';
        copy($eventsFile, $otherFile);

        $processor = new HighFrequencyObserver();
        ob_start();
        $processor->process(['xml' => [$eventsFile, $otherFile]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($eventsFile);
        unlink($otherFile);
        rmdir($tempDir);

        $this->assertSame(2, $processor->getFoundCount());
        $entries = $report[0]['files'];
        $this->assertSame('low', $entries[0]['severity']);
        $this->assertSame(4, $entries[0]['startLine']);
        $this->assertStringContainsString('on every page', $entries[0]['message']);
        $this->assertSame('catalog_product_load_after', $entries[1]['metadata']['event']);
        $this->assertStringNotContainsString('vendor_order', json_encode($report));
        $this->assertStringNotContainsString('vendor_off', json_encode($report));
    }

    public function testNoFilesNoFindings(): void
    {
        $processor = new HighFrequencyObserver();
        ob_start();
        $processor->process([]);
        ob_end_clean();
        $this->assertSame(0, $processor->getFoundCount());
    }
}
