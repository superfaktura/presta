<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

final class OrderPaymentDetails
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    /** @var int|float|string */
    private $amount;
    private string $currency;

    /** @param int|float|string $amount */
    public function __construct($amount, string $currency)
    {
        if (!(is_int($amount) || is_float($amount) || is_string($amount))) {
            throw new \TypeError('Invalid type for $amount.');
        }
        $this->amount = $amount;
        $this->currency = $currency;
    }

    /** @return int|float|string */
    public function amount()
    {
        return $this->amount;
    }

    public function currency(): string
    {
        return $this->currency;
    }
}