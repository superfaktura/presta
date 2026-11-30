<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Exception;

use Generator;
use RuntimeException;
use SuperFaktura\PrestaShop\Domain\Enum\PeppolSendStatus;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;

final class PeppolApiRejectedRequest extends RuntimeException
{
    private int $httpStatus;
    private ?string $errorCode;
    private ?string $errorMessage;
    private ?string $reason;
    private ?PeppolOperationId $operationId;
    private ?PeppolSendStatus $operationStatus;
    /** @var list<string> */
    private array $issues;

    public function __construct(
        int $httpStatus,
        ?string $errorCode,
        ?string $errorMessage,
        ?string $reason,
        ?PeppolOperationId $operationId,
        ?PeppolSendStatus $operationStatus,
        string ...$issues
    ) {
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
        $this->errorMessage = $errorMessage;
        $this->reason = $reason;
        $this->operationId = $operationId;
        $this->operationStatus = $operationStatus;
        parent::__construct(
            sprintf('SuperFaktura Peppol API returned HTTP %d.', $httpStatus),
        );

        $this->issues = array_values($issues);
    }

    /** @return Generator<int, string> */
    public function issues(): Generator
    {
        yield from $this->issues;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function errorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function operationId(): ?PeppolOperationId
    {
        return $this->operationId;
    }

    public function operationStatus(): ?PeppolSendStatus
    {
        return $this->operationStatus;
    }
}