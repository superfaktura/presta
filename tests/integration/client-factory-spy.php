<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Infrastructure\SuperFaktura;

final class SuperFakturaClientFactory
{
    public static array $calls = [];
    public static array $clients = [];

    public function create(string $email, string $apiKey, string $companyId, string $moduleName, bool $useSandbox): ClientInterface
    {
        self::$calls[] = [$email, $apiKey, $companyId, $moduleName, $useSandbox];

        if ('' === trim($email) || '' === trim($apiKey)) {
            throw new \InvalidArgumentException('Missing test credentials');
        }

        $client = array_shift(self::$clients);
        if (!$client instanceof ClientInterface) {
            throw new \LogicException('No simulated HTTP client queued');
        }

        return $client;
    }
}
