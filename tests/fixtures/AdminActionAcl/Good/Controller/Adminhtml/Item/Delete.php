<?php

namespace Good\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Delete extends Action
{
    public function execute()
    {
        $this->repository->deleteById(1);
    }

    protected function _isAllowed()
    {
        return $this->_authorization->isAllowed('Vendor_Shop::delete');
    }
}
