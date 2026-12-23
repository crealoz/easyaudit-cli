<?php

namespace Good\Csrf\Controller\Item;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Save implements HttpPostActionInterface
{
    public function execute()
    {
        $this->repository->save($this->item);
    }
}
