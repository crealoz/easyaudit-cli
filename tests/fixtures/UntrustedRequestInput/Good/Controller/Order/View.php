<?php

namespace Good\Input\Controller\Order;

class View
{
    public function execute()
    {
        $order = $this->orderRepository->get((int)$this->getRequest()->getParam('order_id'));
        if ((int)$order->getCustomerId() !== (int)$this->customerSession->getCustomerId()) {
            return $this->noRoute();
        }
    }
}
