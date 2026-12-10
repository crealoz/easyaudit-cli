<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Xml;
use EasyAudit\Service\CliWriter;

/**
 * Detects db_schema.xml integer columns named *_id that have no foreign key constraint.
 */
class MissingForeignKey extends AbstractProcessor
{
    protected const CONCEPTS = [];

    private const INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'];

    /**
     * Column names ending with _id that usually hold an identifier from outside the database
     */
    private const NOT_A_REFERENCE = [
        'increment_id', 'external_id', 'transaction_id', 'txn_id', 'request_id', 'session_id',
        'message_id', 'correlation_id', 'tracking_id', 'remote_id',
    ];

    public function getIdentifier(): string
    {
        return 'missingForeignKey';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Missing Foreign Key';
    }

    public function getMessage(): string
    {
        return 'Detects db_schema.xml columns that look like a reference to another table but have no foreign key.';
    }

    public function getLongDescription(): string
    {
        return 'Flags integer columns named *_id in db_schema.xml that are neither the table\'s own '
            . 'identifier nor covered by a foreign key constraint.' . "\n"
            . 'Impact: Without a foreign key, deleting the referenced row leaves orphans behind. The '
            . 'table keeps growing with rows that point at nothing, and code that joins on the column '
            . 'has to handle missing parents forever.' . "\n"
            . 'Why change: A foreign key with onDelete="CASCADE" (or SET NULL) makes the database keep '
            . 'the data consistent, whatever code path removes the parent. It also documents the '
            . 'relation for the next developer.' . "\n"
            . 'How to fix: Add <constraint xsi:type="foreign" referenceId="..." table="..." '
            . 'column="..." referenceTable="..." referenceColumn="..." onDelete="CASCADE"/> to the '
            . 'table. The column and the referenced column must have the same type, signedness and '
            . 'nullability rules. If the column holds an identifier from another system, there is '
            . 'nothing to reference: ignore the note.';
    }

    public function process(array $files): void
    {
        foreach ($files['xml'] ?? [] as $file) {
            if (basename($file) === 'db_schema.xml') {
                $this->processSchema($file);
            }
        }

        if (!empty($this->results)) {
            CliWriter::resultLine('Columns without foreign key', count($this->results), 'low');
        }
    }

    private function processSchema(string $file): void
    {
        $xml = Xml::loadFile($file);
        if ($xml === false) {
            return;
        }

        $fileContent = '';
        $afterLine = 0;
        foreach ($xml->xpath('//table[@name]') as $table) {
            $tableName = (string)$table['name'];
            $primary = [];
            $foreign = [];
            foreach ($table->constraint as $constraint) {
                $type = (string)$constraint->attributes('xsi', true)['type'];
                if ($type === 'foreign') {
                    $foreign[(string)$constraint['column']] = true;
                } elseif ($type === 'primary') {
                    foreach ($constraint->column as $column) {
                        $primary[] = (string)$column['name'];
                    }
                }
            }

            foreach ($table->column as $column) {
                $name = (string)$column['name'];
                if (!$this->looksLikeReference($column, $name) || isset($foreign[$name])) {
                    continue;
                }
                // The table's own identifier: sole column of the primary key
                if ($primary === [$name]) {
                    continue;
                }

                if ($fileContent === '') {
                    $fileContent = (string)file_get_contents($file);
                }
                // Same column names recur across tables: search after the table declaration
                $tableLine = Content::getLineNumber($fileContent, 'name="' . $tableName . '"', $afterLine);
                $line = Content::getLineNumber($fileContent, 'name="' . $name . '"', max(0, $tableLine - 1));
                $afterLine = max($afterLine, $tableLine);

                $this->foundCount++;
                $this->results[] = Formater::formatError(
                    $file,
                    $line === 0 ? 1 : $line,
                    sprintf(
                        'Column "%s" of table "%s" looks like a reference to another table but has no '
                        . 'foreign key constraint. Add one, or ignore this note if the column holds an '
                        . 'identifier from another system.',
                        $name,
                        $tableName
                    ),
                    'low',
                    0,
                    ['table' => $tableName, 'column' => $name]
                );
            }
        }
    }

    private function looksLikeReference(\SimpleXMLElement $column, string $name): bool
    {
        return str_ends_with($name, '_id')
            && !in_array($name, self::NOT_A_REFERENCE, true)
            && in_array((string)$column->attributes('xsi', true)['type'], self::INTEGER_TYPES, true)
            && (string)$column['identity'] !== 'true'
            && (string)$column['disabled'] !== 'true';
    }
}
