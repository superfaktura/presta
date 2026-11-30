<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Infrastructure\Api\Service {
    // Intercept cURL at the I/O boundary. All production factories/clients stay real.
    function curl_init(string $url): object { return (object) ['url' => $url, 'options' => []]; }
    function curl_setopt_array(object $handle, array $options): bool { $handle->options = $options; return true; }
    /** @return string|false */
    function curl_exec(object $handle) {
        $GLOBALS['http_requests'][] = $handle;
        $response = array_shift($GLOBALS['http_responses']);
        if (!is_array($response)) { throw new \LogicException('Unexpected HTTP request'); }
        [$handle->status, $body] = $response;
        return $body;
    }
    function curl_getinfo(object $handle, int $option): int { return $handle->status; }
    function curl_errno(object $handle): int { return 28; }
    function curl_close(object $handle): void { $GLOBALS['http_closed']++; }
}

namespace {
    require __DIR__ . '/autoload.php';
    require __DIR__ . '/platform.php';
    require __DIR__ . '/base-platform.php';
    define('_PS_VERSION_', '8.1.7');
    define('_DB_PREFIX_', 'ps_');
    define('_DB_NAME_', 'isolated_test');
    require dirname(__DIR__, 2) . '/superfaktura/superfaktura.php';

    use SuperFaktura\PrestaShop\Application\Dto\CreatedInvoice;
    use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;
    use SuperFaktura\PrestaShop\Domain\ValueObject\OrderReference;
    use SuperFaktura\PrestaShop\Infrastructure\Api\Service\CurlClient;
    use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleConfigurationFields;
    use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleServiceFactory;
    use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PrestaShopPeppolInvoiceGatewayResolver;
    use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\PeppolInvoiceGatewayFactory;

    $checks = 0;
    $assert = static function (bool $ok, string $label) use (&$checks): void {
        if (!$ok) { throw new RuntimeException($label); }
        $checks++;
    };
    set_error_handler(static function (int $level, string $message, string $file, int $line) {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    $values = array_map(static fn (array $field) => $field['default'], ModuleConfigurationFields::definitions());
    $values = array_replace($values, ['email' => 'test@example.test', 'apikey' => 'test-only', 'company_id' => '77']);
    $factory = new ModuleServiceFactory('1.7.8', _PS_VERSION_, 'shop.example.test');
    foreach (['createOrderInvoiceService', 'createInvoiceGateway', 'createRecordOrderInvoicePaymentHandler'] as $method) {
        $assert(is_object($factory->$method($values)), 'Real factory construction: ' . $method);
    }
    foreach (['createPeppolStatusPollingWorker', 'createPeppolStatusRepository', 'createManualPeppolStatusRefreshService'] as $method) {
        $assert(is_object($factory->$method()), 'Real factory construction: ' . $method);
    }
    $assert(is_object($factory->createAdminPeppolAccess(9)), 'Real admin-access construction');
    $module = (new ReflectionClass(SuperFaktura::class))->newInstanceWithoutConstructor();
    $module->version = '1.7.8';
    $factoryMethod = new ReflectionMethod($module, 'createServiceFactory');
    if (PHP_VERSION_ID < 80100) {
        $factoryMethod->setAccessible(true);
    }
    $assert($factoryMethod->invoke($module) instanceof ModuleServiceFactory, 'Main module factory helper exists and returns real factory');

    $GLOBALS['http_requests'] = [];
    $GLOBALS['http_closed'] = 0;
    $operation = '11111111-1111-4111-8111-111111111111';
    $GLOBALS['http_responses'] = [[202, json_encode(['error' => 0, 'data' => [
        'invoice_id' => 123, 'operation_id' => $operation, 'status' => 'queued',
    ]], JSON_THROW_ON_ERROR)]];
    $gateway = (new PeppolInvoiceGatewayFactory())->create('test@example.test', 'test-only', '77', 'PrestaShop 1.7.8', true);
    $receipt = $gateway->submit(new InvoiceId(123));
    $assert($receipt->operationId()->value() === $operation, 'Real Peppol submit response mapped');
    $request = $GLOBALS['http_requests'][0];
    $assert('https://sandbox.superfaktura.sk/invoices/sendPeppol' === $request->url, 'Sandbox base URL and submit path');
    $assert('POST' === $request->options[CURLOPT_CUSTOMREQUEST] && '{"invoice_id":123}' === $request->options[CURLOPT_POSTFIELDS], 'JSON submit method/body');
    $assert(in_array('Content-Type: application/json', $request->options[CURLOPT_HTTPHEADER], true), 'JSON submit header');
    $assert(in_array('Authorization: SFAPI email=test%40example.test&apikey=test-only&module=PrestaShop%201.7.8&company_id=77', $request->options[CURLOPT_HTTPHEADER], true), 'Encoded authorization from real factory');
    $assert(false === $request->options[CURLOPT_FOLLOWLOCATION] && true === $request->options[CURLOPT_SSL_VERIFYPEER], 'Transport preserves TLS and redirect options');

    $GLOBALS['http_responses'] = [[200, json_encode(['error' => 0, 'data' => [
        'invoice_id' => 123, 'operation_id' => $operation, 'status' => 'accepted',
        'outbound_document_id' => 456, 'provider_document_id' => 'provider-id', 'provider_status' => 'accepted',
        'failure_code' => null, 'created_at' => '2026-11-24T09:00:00Z', 'completed_at' => '2026-11-24T09:01:00Z',
    ]], JSON_THROW_ON_ERROR)]];
    $status = $gateway->status(new InvoiceId(123));
    $request = $GLOBALS['http_requests'][1];
    $assert($status->isFinal(), 'Real status mapper returns final result');
    $assert('https://sandbox.superfaktura.sk/invoices/getPeppolStatus/123' === $request->url && 'GET' === $request->options[CURLOPT_CUSTOMREQUEST], 'Status is a GET to the expected endpoint');
    $assert(!array_key_exists(CURLOPT_POSTFIELDS, $request->options), 'Status GET sends no body');

    $GLOBALS['http_responses'] = [[200, '{"error":0,"data":{"Invoice":{"id":"123","user_profile_id":"77"},"Client":{"email":"buyer@example.test"}}}']];
    $created = $factory->createInvoiceGateway($values)->create('{"Invoice":{"type":"regular"}}');
    $request = $GLOBALS['http_requests'][2];
    $assert(null !== $created && 123 === $created->invoice()->invoiceId()->value() && 77 === $created->invoice()->companyId(), 'Real legacy request and creation mapper');
    $assert('https://moja.superfaktura.sk/invoices/create' === $request->url, 'Production invoice creation URL');
    $fields = $request->options[CURLOPT_POSTFIELDS];
    $payload = json_decode($fields['data'], true, 512, JSON_THROW_ON_ERROR);
    $assert('shop.example.test' === $payload['apptitle'] && 'PrestaShop: 8.1.7 module: 1.7.8 ' === $payload['module'], 'Real legacy metadata mapping');
    $assert((PHP_VERSION_ID < 80000 ? 3 : 0) === $GLOBALS['http_closed'], 'Legacy resources are closed; PHP 8 uses automatic handle cleanup');

    $GLOBALS['http_responses'] = [[0, false]];
    try { $gateway->status(new InvoiceId(123)); throw new LogicException('Timeout accepted'); }
    catch (SuperFaktura\PrestaShop\Application\Exception\SuperFakturaTransportException $exception) {
        $assert(28 === $exception->getCode() && (PHP_VERSION_ID < 80000 ? 4 : 0) === $GLOBALS['http_closed'], 'Real timeout exception and version-appropriate handle cleanup');
    }
    $assert([] === $GLOBALS['http_responses'], 'All simulated responses consumed');
    restore_error_handler();
    printf("PASS: %d real-client/factory checks on PHP %s; cURL I/O and PrestaShop core simulated; no API calls.\n", $checks, PHP_VERSION);
}
