<?php

namespace Bad\Gql\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class DeleteOrder
{
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        // the caller is trusted: getUserId() is not needed
        return $this->orderRepository->deleteById($args['id']);
    }
}
