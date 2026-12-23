<?php

namespace Bad\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Index extends Action
{
    // const ADMIN_RESOURCE = 'Vendor_Shop::items';
    public function execute()
    {
        return $this->pageFactory->create();
    }
}
