<?php

namespace Good\Csrf\Controller\Item;

/** The parent class is outside the scan: it may check the form key itself. */
class Remove extends \Other\Module\Controller\AbstractRemove
{
    public function execute()
    {
        $this->repository->deleteById(1);
    }
}
