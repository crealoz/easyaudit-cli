<?php

namespace Bad\Csrf\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Cancel extends Action
{
    protected $_publicActions = ['cancel'];

    public function execute()
    {
        $this->service->cancel(1);
    }
}
