<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use SuperFaktura\PrestaShop\Domain\ValueObject\OrderReference;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;

final class PeppolStatusJob
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private OrderReference $order;
    private CreatedInvoice $invoice;
    private string $generation;
    private ?PeppolOperationId $operationId;
    private int $attemptCount;

    public function __construct(
        OrderReference $order,
        CreatedInvoice $invoice,
        string $generation,
        ?PeppolOperationId $operationId,
        int $attemptCount
    ) {
        $this->order = $order;
        $this->invoice = $invoice;
        $this->generation = $generation;
        $this->operationId = $operationId;
        $this->attemptCount = $attemptCount;
    }

    public function order(): OrderReference
    {
        return $this->order;
    }

    public function invoice(): CreatedInvoice
    {
        return $this->invoice;
    }

    public function generation(): string
    {
        return $this->generation;
    }

    public function operationId(): ?PeppolOperationId
    {
        return $this->operationId;
    }

    public function attemptCount(): int
    {
        return $this->attemptCount;
    }
}