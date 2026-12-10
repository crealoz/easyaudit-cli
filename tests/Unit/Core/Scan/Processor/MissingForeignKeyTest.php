<?php

namespace EasyAudit\Tests\Core\Scan\Processor;

use EasyAudit\Core\Scan\Processor\MissingForeignKey;
use PHPUnit\Framework\TestCase;

class MissingForeignKeyTest extends TestCase
{
    public function testMetadata(): void
    {
        $processor = new MissingForeignKey();
        $this->assertSame('missingForeignKey', $processor->getIdentifier());
        $this->assertSame('xml', $processor->getFileType());
        $this->assertNotEmpty($processor->getName());
        $this->assertNotEmpty($processor->getMessage());
        $this->assertStringContainsString('foreign', $processor->getLongDescription());
    }

    public function testReportsOnlyReferenceColumnsWithoutForeignKey(): void
    {
        $tempDir = sys_get_temp_dir() . '/easyaudit_schema_' . uniqid();
        mkdir($tempDir, 0777, true);
        $schema = $tempDir . '/db_schema.xml';
        file_put_contents($schema, <<<'XML'
<?xml version="1.0"?>
<schema xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <table name="vendor_note" resource="default">
        <column xsi:type="int" name="note_id" unsigned="true" nullable="false" identity="true"/>
        <column xsi:type="int" name="customer_id" unsigned="true" nullable="false"/>
        <column xsi:type="int" name="order_id" unsigned="true" nullable="true"/>
        <column xsi:type="varchar" name="erp_id" length="64"/>
        <column xsi:type="int" name="increment_id" unsigned="true"/>
        <column xsi:type="int" name="position" unsigned="true"/>
        <constraint xsi:type="primary" referenceId="PRIMARY">
            <column name="note_id"/>
        </constraint>
        <constraint xsi:type="foreign" referenceId="VENDOR_NOTE_CUSTOMER" table="vendor_note" column="customer_id"
                    referenceTable="customer_entity" referenceColumn="entity_id" onDelete="CASCADE"/>
    </table>
    <table name="vendor_note_tag" resource="default">
        <column xsi:type="int" name="note_id" unsigned="true" nullable="false"/>
        <column xsi:type="int" name="tag_id" unsigned="true" nullable="false"/>
        <constraint xsi:type="primary" referenceId="PRIMARY">
            <column name="note_id"/>
            <column name="tag_id"/>
        </constraint>
        <constraint xsi:type="foreign" referenceId="VENDOR_NOTE_TAG_NOTE" table="vendor_note_tag" column="note_id"
                    referenceTable="vendor_note" referenceColumn="note_id" onDelete="CASCADE"/>
    </table>
</schema>
XML);

        $processor = new MissingForeignKey();
        ob_start();
        $processor->process(['xml' => [$schema]]);
        $report = $processor->getReport();
        ob_end_clean();
        unlink($schema);
        rmdir($tempDir);

        $found = [];
        foreach ($report[0]['files'] as $entry) {
            $this->assertSame('low', $entry['severity']);
            $metadata = isset($entry['metadata']['table']) ? [$entry['metadata']] : $entry['metadata'];
            foreach ($metadata as $item) {
                $found[] = $item['table'] . '.' . $item['column'];
            }
        }

        // order_id has no key; tag_id is half of a composite primary key and has no key either
        $this->assertSame(['vendor_note.order_id', 'vendor_note_tag.tag_id'], $found);
        $this->assertSame(6, $report[0]['files'][0]['startLine']);
        $this->assertSame(18, $report[0]['files'][1]['startLine']);
    }

    public function testIgnoresOtherXmlFiles(): void
    {
        $processor = new MissingForeignKey();
        ob_start();
        $processor->process(['xml' => ['/nonexistent/module.xml']]);
        ob_end_clean();
        $this->assertSame(0, $processor->getFoundCount());
    }
}
