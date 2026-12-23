<?php

namespace Good\Input\Controller\Order;

class Back
{
    public function execute()
    {
        $back = $this->getRequest()->getParam('back_url');
        if (!$this->urlValidator->isInternal($back)) {
            $back = $this->home();
        }
        return $this->redirectFactory->create()->setUrl($back);
    }
}
