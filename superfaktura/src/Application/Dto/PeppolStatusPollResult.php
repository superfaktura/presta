<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

use DateTimeImmutable;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;

final class PeppolStatusPollResult
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private PeppolStatusPollOutcome $outcome;
    private ?PeppolInvoiceStatus $status;
    private ?DateTimeImmutable $nextPollAt;

    public function __construct(
        PeppolStatusPollOutcome $outcome,
        ?PeppolInvoiceStatus $status,
        ?DateTimeImmutable $nextPollAt = null
    ) {
        $this->outcome = $outcome;
        $this->status = $status;
        $this->nextPollAt = $nextPollAt;
    }

    public function outcome(): PeppolStatusPollOutcome
    {
        return $this->outcome;
    }

    public function status(): ?PeppolInvoiceStatus
    {
        return $this->status;
    }

    public function nextPollAt(): ?DateTimeImmutable
    {
        return $this->nextPollAt;
    }
}