<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Enum;

final class ManualPeppolStatusRefreshOutcome
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    /** @var array<string, self> */
    private static array $instances = [];

    private string $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public static function updated(): self
    {
        return self::instance('updated');
    }

    public static function notFound(): self
    {
        return self::instance('not_found');
    }

    public static function busy(): self
    {
        return self::instance('busy');
    }

    public static function failed(): self
    {
        return self::instance('failed');
    }

    public static function tryFrom(string $value): ?self
    {
        if (!in_array($value, ['updated', 'not_found', 'busy', 'failed'], true)) {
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
