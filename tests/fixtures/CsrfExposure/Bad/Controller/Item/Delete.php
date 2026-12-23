<?php

namespace Bad\Csrf\Controller\Item;

class Delete extends \Magento\Framework\App\Action\Action
{
    public function execute()
    {
        $this->repository->deleteById(1);
    }
}
