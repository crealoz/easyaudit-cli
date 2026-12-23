<?php

namespace Good\Csrf\Controller\Item;

use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\InvalidRequestException;

class Webhook implements CsrfAwareActionInterface
{
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function execute()
    {
        $expected = hash_hmac('sha256', $this->request->getContent(), $this->secret);
        if (!hash_equals($expected, (string)$this->request->getHeader('X-Signature'))) {
            return $this->forbidden();
        }
        $this->service->process();
    }
}
