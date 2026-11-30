<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Domain\ValueObject;

use LogicException;

trait ImmutableProperties
{
    /** @param mixed $value */
    public function __set(string $name, $value): void
    {
        throw new LogicException('Immutable properties cannot be changed.');
    }
}
