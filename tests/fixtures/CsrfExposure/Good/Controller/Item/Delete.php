<?php

namespace Good\Csrf\Controller\Item;

class Delete extends \Magento\Framework\App\Action\Action
{
    public function execute()
    {
        if (!$this->formKeyValidator->validate($this->getRequest())) {
            return $this->back();
        }
        $this->repository->deleteById(1);
    }
}
