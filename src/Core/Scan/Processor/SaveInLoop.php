<?php

namespace EasyAudit\Core\Scan\Processor;

/**
 * Detects entity saves inside loops in storefront controllers.
 * Reuses the loop detection of CollectionInLoop with its own patterns and scope.
 */
class SaveInLoop extends CollectionInLoop
{
    protected const LOAD_PATTERNS = [
        '->save(' => 'save() call inside a loop',
    ];

    public function getIdentifier(): string
    {
        return 'magento.performance.save-in-loop';
    }

    public function getName(): string
    {
        return 'Entity Save in Storefront Loop';
    }

    public function getMessage(): string
    {
        return 'Detects save() calls inside loops in storefront controllers.';
    }

    public function getLongDescription(): string
    {
        return 'Detects a repository or model save() inside a loop in a storefront controller.' . "\n"
            . 'Impact: Each iteration writes to the database during a customer request. A save on a '
            . 'catalog entity also triggers indexers, cache invalidation and observers every time. On '
            . 'a cart with many lines or a form with many rows, the request holds locks and slows down '
            . 'for every other visitor.' . "\n"
            . 'Why change: The cost grows with the customer\'s data, not with the code, so it stays '
            . 'invisible in development and appears on the largest carts in production.' . "\n"
            . 'How to fix: Collect the changes in the loop and save once after it, use a bulk or '
            . 'resource-model update for many rows, or move the work to a message queue consumer.';
    }

    /**
     * Storefront controllers only: admin controllers and other classes are out of scope.
     */
    protected function appliesTo(string $file): bool
    {
        // ponytail: scope by path; a save reached through another class needs a call graph
        return str_contains($file, '/Controller/') && !str_contains($file, '/Adminhtml/');
    }

    protected function getResultLabel(): string
    {
        return 'Saves inside loops in storefront controllers';
    }

    protected function buildMessage(string $description): string
    {
        return "$description in a storefront controller. Each iteration writes to the database, and a "
            . "catalog save also triggers indexers and cache invalidation, during a customer request. "
            . "Collect the changes and save once after the loop, or move the work to a queue.";
    }
}
