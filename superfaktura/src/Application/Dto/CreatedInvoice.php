<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;

final class CreatedInvoice
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private InvoiceId $invoiceId;
    private int $companyId;
    private bool $useSandbox;

    public function __construct(InvoiceId $invoiceId, int $companyId, bool $useSandbox)
    {
        $this->invoiceId = $invoiceId;
        $this->companyId = $companyId;
        $this->useSandbox = $useSandbox;
    }

    public function invoiceId(): InvoiceId
    {
        return $this->invoiceId;
    }

    public function companyId(): int
    {
        return $this->companyId;
    }

    public function useSandbox(): bool
    {
        return $this->useSandbox;
    }
}