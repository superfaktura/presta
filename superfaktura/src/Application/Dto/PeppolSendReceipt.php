<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;

final class PeppolSendReceipt
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private InvoiceId $invoiceId;
    private PeppolOperationId $operationId;

    public function __construct(InvoiceId $invoiceId, PeppolOperationId $operationId)
    {
        $this->invoiceId = $invoiceId;
        $this->operationId = $operationId;
    }

    public function invoiceId(): InvoiceId
    {
        return $this->invoiceId;
    }

    public function operationId(): PeppolOperationId
    {
        return $this->operationId;
    }
}