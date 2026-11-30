<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use DateTimeImmutable;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;

final class OrderInvoicePeppolState
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private CreatedInvoice $invoice;
    private ?PeppolStatusJob $job;
    private ?PeppolInvoiceStatus $status;
    private ?DateTimeImmutable $checkedAt;
    private ?DateTimeImmutable $nextPollAt;
    private ?PeppolStatusPollOutcome $pollOutcome;
    private ?string $lastError;

    public function __construct(
        CreatedInvoice $invoice,
        ?PeppolStatusJob $job,
        ?PeppolInvoiceStatus $status,
        ?DateTimeImmutable $checkedAt,
        ?DateTimeImmutable $nextPollAt,
        ?PeppolStatusPollOutcome $pollOutcome,
        ?string $lastError
    ) {
        $this->invoice = $invoice;
        $this->job = $job;
        $this->status = $status;
        $this->checkedAt = $checkedAt;
        $this->nextPollAt = $nextPollAt;
        $this->pollOutcome = $pollOutcome;
        $this->lastError = $lastError;
    }

    public function invoice(): CreatedInvoice
    {
        return $this->invoice;
    }

    public function job(): ?PeppolStatusJob
    {
        return $this->job;
    }

    public function status(): ?PeppolInvoiceStatus
    {
        return $this->status;
    }

    public function checkedAt(): ?DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function nextPollAt(): ?DateTimeImmutable
    {
        return $this->nextPollAt;
    }

    public function pollOutcome(): ?PeppolStatusPollOutcome
    {
        return $this->pollOutcome;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }
}