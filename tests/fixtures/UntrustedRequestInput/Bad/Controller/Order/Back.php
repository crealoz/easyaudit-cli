<?php

namespace Bad\Input\Controller\Order;

class Back
{
    public function execute()
    {
        $back = $this->urlDecoder->decode($this->getRequest()->getParam('uenc'));
        return $this->redirectFactory->create()->setUrl($back);
    }
}
