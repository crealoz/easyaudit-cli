<?php

namespace Good\Acl\Controller\Adminhtml\Item;

use Good\Acl\Controller\Adminhtml\AbstractItem;

class Save extends AbstractItem
{
    public function execute()
    {
        $this->repository->save($this->item);
    }
}
