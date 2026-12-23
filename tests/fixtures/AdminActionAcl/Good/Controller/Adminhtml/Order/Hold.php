<?php

namespace Good\Acl\Controller\Adminhtml\Order;

/** The parent class, which carries the ACL, is not part of the scan: nothing can be concluded. */
class Hold extends \Magento\Sales\Controller\Adminhtml\Order
{
    public function execute()
    {
        $this->orderManagement->hold(1);
    }
}
