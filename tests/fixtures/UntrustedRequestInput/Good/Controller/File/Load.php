<?php

namespace Good\Input\Controller\File;

class Load
{
    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $state = $this->serializer->unserialize($this->getRequest()->getParam('state'));
        $file = file_get_contents($this->dir . basename($this->getRequest()->getParam('name')));
        $pdf = file_get_contents($this->dir . $id . '.pdf');
        if (file_get_contents('php://input')) {
            $name = $this->getRequest()->getParam('name');
        }
    }
}
