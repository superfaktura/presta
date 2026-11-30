<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use DateTimeImmutable;
use SuperFaktura\PrestaShop\Domain\Enum\PeppolSendStatus;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;

final class PeppolInvoiceStatus
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private InvoiceId $invoiceId;
    private ?PeppolOperationId $operationId;
    private PeppolSendStatus $status;
    private ?int $outboundDocumentId;
    private ?string $providerDocumentId;
    private ?string $providerStatus;
    private ?string $failureCode;
    private ?DateTimeImmutable $createdAt;
    private ?DateTimeImmutable $completedAt;

    public function __construct(
        InvoiceId $invoiceId,
        ?PeppolOperationId $operationId,
        PeppolSendStatus $status,
        ?int $outboundDocumentId,
        ?string $providerDocumentId,
        ?string $providerStatus,
        ?string $failureCode,
        ?DateTimeImmutable $createdAt,
        ?DateTimeImmutable $completedAt
    ) {
        $this->invoiceId = $invoiceId;
        $this->operationId = $operationId;
        $this->status = $status;
        $this->outboundDocumentId = $outboundDocumentId;
        $this->providerDocumentId = $providerDocumentId;
        $this->providerStatus = $providerStatus;
        $this->failureCode = $failureCode;
        $this->createdAt = $createdAt;
        $this->completedAt = $completedAt;
    }

    public function isFinal(): bool
    {
        return PeppolSendStatus::failed() === $this->status
               || in_array(
                   $this->providerStatus,
                   ['accepted', 'rejected', 'failed_delivery'],
                   true,
               );
    }

    public function invoiceId(): InvoiceId
    {
        return $this->invoiceId;
    }

    public function operationId(): ?PeppolOperationId
    {
        return $this->operationId;
    }

    public function status(): PeppolSendStatus
    {
        return $this->status;
    }

    public function outboundDocumentId(): ?int
    {
        return $this->outboundDocumentId;
    }

    public function providerDocumentId(): ?string
    {
        return $this->providerDocumentId;
    }

    public function providerStatus(): ?string
    {
        return $this->providerStatus;
    }

    public function failureCode(): ?string
    {
        return $this->failureCode;
    }

    public function createdAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }
}