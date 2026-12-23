<?php

namespace Good\Csrf\Controller\Item;

class AddressList
{
    public function execute()
    {
        $this->logger->update();
        return $this->page();
    }
}
