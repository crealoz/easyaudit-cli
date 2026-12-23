<?php

namespace Bad\Input\Controller\Adminhtml\File;

use Magento\Backend\App\Action;

class Download extends Action
{
    public function execute()
    {
        return readfile($this->dir . $this->getRequest()->getParam('name'));
    }
}
