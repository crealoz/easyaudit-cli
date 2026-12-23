<?php

namespace Good\Csrf\Controller\Adminhtml\Item;

use Magento\Backend\App\Action;

class View extends Action
{
    protected $_publicActions = ['view'];

    public function execute()
    {
        return $this->page();
    }
}
