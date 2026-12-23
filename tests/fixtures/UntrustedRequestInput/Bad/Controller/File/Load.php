<?php

namespace Bad\Input\Controller\File;

class Load
{
    public function execute()
    {
        $payload = $this->getRequest()->getParam('state');
        $state = unserialize($payload);
        $remote = file_get_contents('https://' . $this->getRequest()->getParam('host') . '/feed');
        include $_GET['page'];
    }
}
