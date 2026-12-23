<?php

namespace Good\Input\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;

class View extends Action
{
    public function execute()
    {
        return $this->orderRepository->get($this->getRequest()->getParam('order_id'));
    }
}
