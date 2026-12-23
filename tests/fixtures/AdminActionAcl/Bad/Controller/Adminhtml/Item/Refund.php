<?php

namespace Bad\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Refund extends Action
{
    public function execute()
    {
        $this->service->refund(1);
    }

    protected function _isAllowed(): bool
    {
        return true;
    }
}
