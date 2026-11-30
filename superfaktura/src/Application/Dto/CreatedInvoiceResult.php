<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

final class CreatedInvoiceResult
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private CreatedInvoice $invoice;
    private ?string $recipientEmail;

    public function __construct(CreatedInvoice $invoice, ?string $recipientEmail)
    {
        $this->invoice = $invoice;
        $this->recipientEmail = $recipientEmail;
    }

    public function invoice(): CreatedInvoice
    {
        return $this->invoice;
    }

    public function recipientEmail(): ?string
    {
        return $this->recipientEmail;
    }
}