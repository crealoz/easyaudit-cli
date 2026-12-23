<?php

namespace Good\Gql\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Order
{
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $order = $this->orderRepository->get($args['id']);
        if ((int)$order->getCustomerId() !== (int)$context->getUserId()) {
            throw new \Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException(__('Denied'));
        }
        return $order->getData();
    }
}
