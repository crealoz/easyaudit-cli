<?php

namespace Bad\Csrf\Controller\Item;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;

class Save implements HttpGetActionInterface, HttpPostActionInterface
{
    public function execute()
    {
        $this->repository->save($this->item);
    }
}
