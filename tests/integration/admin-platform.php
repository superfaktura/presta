<?php

declare(strict_types=1);

class TestRedirect extends RuntimeException {}
class TestHttpError extends RuntimeException {}

class Employee
{
    public int $id = 7;
    public int $active = 1;
    public int $id_profile = 2;
    public bool $logged = true;
    public bool $super = false;
    public array $shops = [2];
    public function isLoggedBack(): bool { return $this->logged; }
    public function isSuperAdmin(): bool { return $this->super; }
    public function hasAuthOnShop(int $shop): bool { return $this->super || in_array($shop, $this->shops, true); }
}

class Access
{
    public static array $roles = [];
    public static function isGranted(array $roles, int $profile): bool
    {
        foreach ($roles as $role) {
            if (!(self::$roles[$role] ?? false)) { return false; }
        }
        return true;
    }
}

#[AllowDynamicProperties]
class AdminCookie
{
    public int $writes = 0;
    public function write(): void { $this->writes++; }
}

class Link
{
    public array $calls = [];
    public function getAdminLink(string $controller, bool $token = true, array $sf = [], array $params = []): string
    {
        $this->calls[] = [$controller, $token, $sf, $params];
        return 'https://shop.example.test/admin/index.php?' . http_build_query(array_replace([
            'controller' => $controller,
            'token' => 'core-url-token',
        ], $params));
    }
}

class Context
{
    public static ?self $instance = null;
    public Employee $employee;
    public AdminCookie $cookie;
    public Link $link;
    public Language $language;
    public static function getContext(): self { return self::$instance ??= new self(); }
}

class ModuleAdminController
{
    public Module $module;
    public Context $context;
    public function __construct(Module $module)
    {
        $this->module = $module;
        $this->context = Context::getContext();
    }
}

class Language
{
    public int $id = 1;
    public static function getLanguages(bool $active = true): array
    {
        return [['id_lang' => 1], ['id_lang' => 2]];
    }
}

#[AllowDynamicProperties]
class Tab
{
    public static array $rows = [];
    public static bool $saveSuccess = true;
    public static bool $deleteSuccess = true;
    public ?int $id = null;
    public string $module = '';
    public string $class_name = '';
    public int $id_parent = 0;
    public int $active = 0;
    public array $name = [];
    public function __construct(?int $id = null)
    {
        if (null !== $id && isset(self::$rows[$id])) {
            foreach (self::$rows[$id] as $key => $value) { $this->$key = $value; }
        }
    }
    public static function getIdFromClassName(string $class): int
    {
        foreach (self::$rows as $id => $row) { if ($row['class_name'] === $class) { return $id; } }
        return 0;
    }
    public function save(): bool
    {
        if (!self::$saveSuccess) { return false; }
        $this->id ??= count(self::$rows) + 1;
        self::$rows[$this->id] = get_object_vars($this);
        return true;
    }
    public function delete(): bool
    {
        if (!self::$deleteSuccess) { return false; }
        unset(self::$rows[$this->id]);
        return true;
    }
}

class OrderState
{
    public static array $languageIds = [];
    public static function getOrderStates(int $idLang): array
    {
        self::$languageIds[] = $idLang;
        return [['id_order_state' => 8, 'name' => 'Refund']];
    }
}
