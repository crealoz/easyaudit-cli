<?php

namespace Bad\Acl\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class Delete extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    public function execute()
    {
        $this->repository->deleteById(1);
    }
}
