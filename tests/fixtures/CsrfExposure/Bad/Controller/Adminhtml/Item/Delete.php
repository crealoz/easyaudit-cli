<?php

namespace Bad\Csrf\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Delete extends Action
{
    public function execute()
    {
        $this->repository->deleteById(1);
    }
}
