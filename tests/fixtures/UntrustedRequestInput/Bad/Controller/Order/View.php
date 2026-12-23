<?php

namespace Bad\Input\Controller\Order;

class View
{
    public function execute()
    {
        if (!$this->customerSession->isLoggedIn()) {
            return $this->login();
        }
        $orderId = (int)$this->getRequest()->getParam('order_id');
        $order = $this->orderRepository->get($orderId);
    }
}
