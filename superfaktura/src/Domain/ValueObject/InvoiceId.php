<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Domain\ValueObject;

use InvalidArgumentException;

final class InvoiceId
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private int $value;

    public function __construct(int $value)
    {
        $this->value = $value;
        if (0 >= $value) {
            throw new InvalidArgumentException('A positive SuperFaktura invoice ID is required.');
        }
    }

    public function value(): int
    {
        return $this->value;
    }
}