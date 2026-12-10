<?php

namespace EasyAudit\Core\Scan\Processor;

use EasyAudit\Core\Scan\Util\Content;
use EasyAudit\Core\Scan\Util\Formater;
use EasyAudit\Core\Scan\Util\Xml;
use EasyAudit\Service\CliWriter;

/**
 * Lists observers registered on events that Magento dispatches many times per request.
 */
class HighFrequencyObserver extends AbstractProcessor
{
    protected const CONCEPTS = [];

    /**
     * Generic events dispatched on every request or many times per request, with how often.
     */
    private const FREQUENT_EVENTS = [
        'controller_action_predispatch' => 'on every request',
        'controller_action_postdispatch' => 'on every request',
        'controller_front_send_response_before' => 'on every request',
        'layout_load_before' => 'on every page',
        'layout_generate_blocks_before' => 'on every page',
        'layout_generate_blocks_after' => 'on every page',
        'controller_action_layout_render_before' => 'on every page',
        'core_layout_render_element' => 'once per layout element rendered',
        'view_block_abstract_to_html_before' => 'once per block rendered',
        'view_block_abstract_to_html_after' => 'once per block rendered',
        'model_load_before' => 'once per model loaded',
        'model_load_after' => 'once per model loaded',
        'model_save_before' => 'once per model saved',
        'model_save_after' => 'once per model saved',
        'core_collection_abstract_load_before' => 'once per collection loaded',
        'core_collection_abstract_load_after' => 'once per collection loaded',
    ];

    /**
     * Entity-specific load events (catalog_product_load_after, sales_order_collection_load_after, ...)
     */
    private const LOAD_EVENT_PATTERN = '/_load_(?:before|after)$/';

    public function getIdentifier(): string
    {
        return 'highFrequencyObserver';
    }

    public function getFileType(): string
    {
        return 'xml';
    }

    public function getName(): string
    {
        return 'Observers on High-Frequency Events';
    }

    public function getMessage(): string
    {
        return 'Lists observers registered on events dispatched on every request or many times per request.';
    }

    public function getLongDescription(): string
    {
        return 'Lists the observers declared in events.xml on events that Magento dispatches on every '
            . 'request, or once per block rendered, per model loaded or per collection loaded.' . "\n"
            . 'Impact: The observer runs as many times as the event fires. A query, a model load or a '
            . 'heavy dependency in it is multiplied by the number of blocks on the page or of entities '
            . 'in a collection.' . "\n"
            . 'Why change: These observers are often written for one page or one entity type, then '
            . 'run everywhere. Their cost is invisible in the observer itself and shows up as a slow '
            . 'page with many small queries.' . "\n"
            . 'How to fix: This is an inventory to review, not a defect in itself. Check that each '
            . 'observer returns early when it does not apply, does no query per call, and uses the most '
            . 'specific event available (an entity event rather than model_load_after, an area-specific '
            . 'events.xml rather than the global one). A plugin on the one method concerned is often '
            . 'more precise.';
    }

    public function process(array $files): void
    {
        foreach ($files['xml'] ?? [] as $file) {
            if (basename($file) === 'events.xml') {
                $this->processEventsFile($file);
            }
        }

        if (!empty($this->results)) {
            CliWriter::resultLine('Observers on high-frequency events', count($this->results), 'low');
        }
    }

    private function processEventsFile(string $file): void
    {
        $xml = Xml::loadFile($file);
        if ($xml === false) {
            return;
        }

        $fileContent = '';
        foreach ($xml->xpath('//event[@name]') as $event) {
            $eventName = (string)$event['name'];
            $frequency = self::FREQUENT_EVENTS[$eventName]
                ?? (preg_match(self::LOAD_EVENT_PATTERN, $eventName) ? 'once per entity or collection loaded' : null);
            if ($frequency === null) {
                continue;
            }

            foreach ($event->observer as $observer) {
                if ((string)$observer['disabled'] === 'true') {
                    continue;
                }
                if ($fileContent === '') {
                    $fileContent = (string)file_get_contents($file);
                }
                $observerName = (string)$observer['name'];
                $line = Content::getLineNumber($fileContent, 'name="' . $observerName . '"');

                $this->foundCount++;
                $this->results[] = Formater::formatError(
                    $file,
                    $line === 0 ? 1 : $line,
                    sprintf(
                        'Observer "%s" (%s) listens to "%s", dispatched %s. Check that it returns early '
                        . 'when it does not apply and does no query per call.',
                        $observerName,
                        (string)$observer['instance'],
                        $eventName,
                        $frequency
                    ),
                    'low',
                    0,
                    ['event' => $eventName, 'observer' => (string)$observer['instance']]
                );
            }
        }
    }
}
