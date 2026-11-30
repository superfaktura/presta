<?php

declare(strict_types=1);

class Shop
{
    public const CONTEXT_SHOP = 1;
    public const CONTEXT_ALL = 2;
    public const CONTEXT_GROUP = 3;
    public static bool $featureActive = false;
    public static array $contexts = [];
    public static array $shops = [1 => 1, 2 => 1, 3 => 2];
    public static int $context = self::CONTEXT_ALL;
    public static ?int $shopId = null;
    public static ?int $groupId = null;
    public ?int $id = null;
    public ?int $id_shop_group = null;

    public function __construct(int $id)
    {
        if (isset(self::$shops[$id])) {
            $this->id = $id;
            $this->id_shop_group = self::$shops[$id];
        }
    }

    public static function getContextListShopID(): array
    {
        if (self::CONTEXT_SHOP === self::$context) {
            return [self::$shopId];
        }
        if (self::CONTEXT_GROUP === self::$context) {
            return array_keys(array_filter(self::$shops, static fn (int $group): bool => $group === self::$groupId));
        }
        return array_keys(self::$shops);
    }
    public static function isFeatureActive(): bool { return self::$featureActive; }
    public static function getContext(): int { return self::$context; }
    public static function getContextShopID(bool $withoutMultishop = false): ?int
    {
        return $withoutMultishop && !self::$featureActive ? null : self::$shopId;
    }
    public static function getContextShopGroupID(bool $withoutMultishop = false): ?int
    {
        return $withoutMultishop && !self::$featureActive ? null : self::$groupId;
    }
    public static function setContext(int $context, ?int $id = null): void
    {
        self::$contexts[] = [$context, $id];
        self::$context = $context;
        self::$shopId = self::CONTEXT_SHOP === $context ? $id : null;
        self::$groupId = null;
        if (self::CONTEXT_SHOP === $context) {
            self::$groupId = self::$shops[$id] ?? null;
        } elseif (self::CONTEXT_GROUP === $context) {
            self::$groupId = $id;
        }
    }
}

class Configuration
{
    public static array $globalValues = [];
    public static array $groupValues = [];
    public static array $shopValues = [];
    public static array $reads = [];
    public static array $writes = [];
    public static array $deletes = [];
    public static ?string $failedWrite = null;
    public static ?string $failedDelete = null;
    public static bool $readFailure = false;

    /** @return array|false */
    public static function getMultiple(array $keys, ?int $lang = null, ?int $group = null, ?int $shop = null)
    {
        self::$reads[] = [$keys, $lang, $group, $shop];
        if (self::$readFailure) { return false; }
        $group = !Shop::isFeatureActive() ? null : ($group ?? Shop::getContextShopGroupID(true));
        $shop = !Shop::isFeatureActive() ? null : ($shop ?? Shop::getContextShopID(true));
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = ($shop && array_key_exists($key, self::$shopValues[$shop] ?? []))
                ? self::$shopValues[$shop][$key]
                : (($group && array_key_exists($key, self::$groupValues[$group] ?? []))
                    ? self::$groupValues[$group][$key]
                    : (self::$globalValues[$key] ?? false));
        }
        return $values;
    }

    /** @param string|int|bool $value */
    public static function updateValue(string $key, $value, bool $html = false, ?int $group = null, ?int $shop = null): int
    {
        if (!(is_string($value) || is_int($value) || is_bool($value))) {
            throw new \TypeError('Invalid type for $value.');
        }
        self::$writes[] = [$key, $value, $html, $group, $shop];
        if ($key === self::$failedWrite) { return 0; }
        if (!Shop::isFeatureActive()) { $group = $shop = 0; }
        if ($shop) { self::$shopValues[$shop][$key] = (string) $value; }
        elseif ($group) { self::$groupValues[$group][$key] = (string) $value; }
        else { self::$globalValues[$key] = (string) $value; }
        return 1;
    }

    public static function deleteByName(string $key): bool
    {
        self::$deletes[] = $key;
        if ($key === self::$failedDelete) { return false; }
        unset(self::$globalValues[$key]);
        foreach (self::$shopValues as &$values) { unset($values[$key]); }
        foreach (self::$groupValues as &$values) { unset($values[$key]); }
        return true;
    }
}

class Tools
{
    public static array $redirects = [];
    public static function getAdminTokenLite(string $controller): string
    {
        return hash('sha256', 'test-only-token:' . $controller . ':' . (int) Context::getContext()->employee->id);
    }
    /** @return never */
    public static function redirectAdmin(string $url)
    {
        self::$redirects[] = $url;
        throw new TestRedirect($url);
    }

    /** @param string|int|bool $default
     * @return mixed
     */
    public static function getValue(string $field, $default = false)
    {
        if (!(is_string($default) || is_int($default) || is_bool($default))) {
            throw new \TypeError('Invalid type for $default.');
        }
        return $_POST[$field] ?? $default;
    }
    public static function isSubmit(string $field): bool { return array_key_exists($field, $_POST); }
}
