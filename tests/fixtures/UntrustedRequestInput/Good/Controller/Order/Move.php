<?php

namespace Good\Input\Controller\Order;

class Move
{
    public function execute()
    {
        $url = $this->carrier->moveAllToCart($this->wishlist, $this->getRequest()->getParam('qty'));
        return $this->redirectFactory->create()->setUrl($url);
    }
}
