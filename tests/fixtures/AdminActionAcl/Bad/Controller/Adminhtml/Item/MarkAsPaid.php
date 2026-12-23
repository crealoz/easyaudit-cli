<?php

namespace Bad\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App;

/** This class cancels the order and creates a paid one. */
class MarkAsPaid extends App\Action
{
    public function execute()
    {
        $this->reorder->createAndInvoice($this->order);
    }
}
