<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Domain\Enum;

final class PeppolSendStatus
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    /** @var array<string, self> */
    private static array $instances = [];

    private string $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public static function queued(): self
    {
        return self::instance('queued');
    }

    public static function processing(): self
    {
        return self::instance('processing');
    }

    public static function pending(): self
    {
        return self::instance('pending');
    }

    public static function accepted(): self
    {
        return self::instance('accepted');
    }

    public static function failed(): self
    {
        return self::instance('failed');
    }

    public static function tryFrom(string $value): ?self
    {
        if (!in_array($value, ['queued', 'processing', 'pending', 'accepted', 'failed'], true)) {
            return null;
        }

        return self::instance($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function name(): string
    {
        return strtoupper($this->value);
    }

    private static function instance(string $value): self
    {
        if (!isset(self::$instances[$value])) {
            self::$instances[$value] = new self($value);
        }

        return self::$instances[$value];
    }

    private function __clone()
    {
    }
}
