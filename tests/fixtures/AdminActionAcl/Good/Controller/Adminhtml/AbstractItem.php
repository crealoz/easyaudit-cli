<?php

namespace Good\Acl\Controller\Adminhtml;

use Magento\Backend\App\Action;

abstract class AbstractItem extends Action
{
    public const ADMIN_RESOURCE = 'Vendor_Shop::items';
}
