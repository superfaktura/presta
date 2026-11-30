<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Domain\ValueObject;

use InvalidArgumentException;

final class OrderReference
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private int $shopId;
    private int $orderId;

    public function __construct(
        int $shopId,
        int $orderId
    ) {
        $this->shopId = $shopId;
        $this->orderId = $orderId;
        if (0 >= $shopId || 0 >= $orderId) {
            throw new InvalidArgumentException('Positive shop and order IDs are required.');
        }
    }

    public function shopId(): int
    {
        return $this->shopId;
    }

    public function orderId(): int
    {
        return $this->orderId;
    }
}