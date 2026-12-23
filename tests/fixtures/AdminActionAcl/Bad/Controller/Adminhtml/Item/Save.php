<?php

namespace Bad\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Save extends Action
{
    public function execute()
    {
        $this->repository->save($this->item);
    }
}
