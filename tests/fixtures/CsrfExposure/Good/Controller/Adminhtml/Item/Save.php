<?php

namespace Good\Csrf\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Save extends Action implements HttpPostActionInterface
{
    public function execute()
    {
        $this->repository->save($this->item);
    }
}
