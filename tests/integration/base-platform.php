<?php
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\ClientInterface;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\InvoiceGateway;
use SuperFaktura\PrestaShop\Infrastructure\Api\HttpResponse;
#[AllowDynamicProperties]
class Module
{
    public string $version = '1.7.6';
    public InvoiceGateway $gatewayForTest;
    public static bool $parentInstall = true;
    public static bool $hooksSucceed = true;
    public static bool $parentUninstall = true;
    public string $warning = '';
    public array $gatewayCalls = [];
    public array $renderedValues = [];

    public function __construct() {}
    public function uninstall() { return self::$parentUninstall; }
    public function l(string $message): string { return $message; }
    public array $hooks = [];

    public function install()
    {
        return self::$parentInstall;
    }

    public function registerHook(string $hook): bool
    {
        $this->hooks[] = $hook;
        return self::$hooksSucceed;
    }
}

class Db
{
    public static bool $available = true;
    public static bool $writesSucceed = true;
    public static bool $ddlSucceeds = true;
    public static array $sql = [];
    public static array $readQueries = [];
    /** @var array|false */
    public static $rows = [];

    public static function getInstance(): self
    {
        if (!self::$available) {
            throw new RuntimeException('Connection unavailable');
        }

        return new self();
    }

    public function execute(string $sql): bool
    {
        self::$sql[] = $sql;
        $GLOBALS['events'][] = 0 === strpos($sql, 'INSERT') ? 'save' : 'schema';
        if (isset($GLOBALS['sql_engine'])) {
            if (is_callable($GLOBALS['sql_fail'] ?? null) && ($GLOBALS['sql_fail'])($sql)) { return false; }
            if (!self::$writesSucceed && !(0 === strpos($sql, 'CREATE'))) { return false; }
            return $GLOBALS['sql_engine']->execute($sql);
        }

        return 0 === strpos($sql, 'CREATE') ? self::$ddlSucceeds : self::$writesSucceed;
    }

    /** @return array|false */
    public function executeS(string $sql, bool $array = true, bool $cache = false)
    {
        self::$readQueries[] = $sql;
        if (isset($GLOBALS['sql_engine'])) { return $GLOBALS['sql_engine']->fetchAll($sql); }
        return self::$rows;
    }

    /** @return array|false */
    public function getRow(string $sql)
    {
        self::$readQueries[] = $sql;
        return self::$rows[0] ?? false;
    }
}

class PrestaShopLogger
{
    public static array $logs = [];
    public static bool $available = true;
    public static array $severities = [];

    public static function addLog(string $message, int $severity, ?int $code, string $type, int $id, bool $duplicates): bool
    {
        if (!self::$available) {
            throw new RuntimeException('Logger unavailable');
        }

        self::$logs[] = $message;
        self::$severities[] = $severity;

        return true;
    }
}

final class FakeClient implements ClientInterface
{
    public array $responses;
    public array $requests = [];

    public function __construct(array $responses)
    {
        $this->responses = $responses;
    }

    public function get(string $path): HttpResponse
    {
        return $this->respond($path, null);
    }

    public function postJson(string $path, string $body): HttpResponse
    {
        return $this->respond($path, $body);
    }

    public function postForm(string $path, array $fields): HttpResponse
    {
        return $this->respond($path, $fields);
    }

    /** @param array|string|null $fields */
    private function respond(string $path, $fields): HttpResponse
    {
        if (!(is_array($fields) || is_string($fields) || null === $fields)) {
            throw new \TypeError('Invalid type for $fields.');
        }
        $this->requests[] = [$path, $fields];
        $GLOBALS['events'][] = $path;
        $response = array_shift($this->responses);
        if ($response instanceof Closure) { $response = $response($path, $fields); }

        if ($response instanceof Throwable) {
            throw $response;
        }

        if (!$response instanceof HttpResponse) {
            throw new LogicException('Unexpected extra HTTP request');
        }

        return $response;
    }
    public function responses(): array
    {
        return $this->responses;
    }
}
