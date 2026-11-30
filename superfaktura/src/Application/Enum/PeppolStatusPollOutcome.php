<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Enum;

final class PeppolStatusPollOutcome
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    /** @var array<string, self> */
    private static array $instances = [];

    private string $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public static function finished(): self
    {
        return self::instance('finished');
    }

    public static function retry(): self
    {
        return self::instance('retry');
    }

    public static function exhausted(): self
    {
        return self::instance('exhausted');
    }

    public static function tryFrom(string $value): ?self
    {
        if (!in_array($value, ['finished', 'retry', 'exhausted'], true)) {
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
