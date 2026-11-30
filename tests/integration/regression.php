<?php

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message, string $file, int $line): void {
    throw new ErrorException($message, 0, $level, $file, $line);
});

require __DIR__ . '/autoload.php';
require __DIR__ . '/support.php';
require __DIR__ . '/platform.php';
require __DIR__ . '/fixtures.php';
require __DIR__ . '/base-platform.php';
require __DIR__ . '/client-factory-spy.php';
require __DIR__ . '/peppol-client-factory-spy.php';
define('_PS_VERSION_', '8.1.7');
define('_DB_PREFIX_', 'ps_');
require dirname(__DIR__, 2) . '/superfaktura/superfaktura.php';

use SuperFaktura\PrestaShop\Application\Dto\InvoiceCreationOptions;
use SuperFaktura\PrestaShop\Infrastructure\Api\HttpResponse;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\InvoiceCreationOptionsFactory;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleConfigurationFields;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleConfigurationStore;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleServiceFactory;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\SuperFakturaClientFactory;

$checks = 0;
$assert = static function (bool $condition, string $description) use (&$checks): void {
    $checks++;
    if (!$condition) { throw new RuntimeException($description); }
};
$success = '{"error":0,"data":{"Invoice":{"id":123,"user_profile_id":77},"Client":{"email":" buyer@example.test "}}}';
$ok = new HttpResponse(200, '{"error":0}');
$setup = static function (array $responses = [], array $overrides = []) use ($settings, $billing, $order): array {
    Db::$available = Db::$writesSucceed = true;
    Db::$sql = Db::$readQueries = [];
    Db::$rows = [];
    PrestaShopLogger::$logs = [];
    PrestaShopLogger::$available = true;
    $GLOBALS['events'] = $GLOBALS['fallback_logs'] = [];
    Configuration::$globalValues = Configuration::$groupValues = Configuration::$shopValues = [];
    Configuration::$reads = Configuration::$writes = [];
    Configuration::$readFailure = false;
    Shop::$featureActive = true;
    Shop::$shops = [1 => 1, 2 => 1, 3 => 2];
    Shop::setContext(Shop::CONTEXT_SHOP, 3);
    $values = array_replace($settings, [
        'email' => 'shop2@example.test', 'apikey' => 'test-key-2', 'company_id' => '999',
        'id_order_state_invoice' => '0', 'id_order_state_refund' => '8', 'cancel_sequence_id' => '',
    ], $overrides);
    foreach (ModuleConfigurationFields::definitions() as $field => $definition) {
        Configuration::$shopValues[2][$definition['key']] = $values[$field] ?? $definition['default'];
    }
    FixtureModel::$fixtures = [
        Customer::class => [1 => ['email' => 'buyer@example.test']],
        Address::class => [11 => $billing, 12 => $billing],
        Carrier::class => [3 => ['name' => 'DPD']],
        Currency::class => [4 => ['iso_code' => 'EUR']],
        Cart::class => [1 => ['id_customer' => 1, 'id_address_invoice' => 11, 'id_address_delivery' => 12]],
        Order::class => [45 => array_replace($order, ['id_cart' => 1])],
    ];
    SuperFakturaClientFactory::$calls = [];
    $client = new FakeClient($responses);
    SuperFakturaClientFactory::$clients = [$client];
    $_SERVER['SERVER_NAME'] = 'shop.example.test';
    $module = (new ReflectionClass(SuperFaktura::class))->newInstanceWithoutConstructor();
    $module->version = '1.7.6';
    return [$module, $client];
};
$invoke = static fn (SuperFaktura $module) => $module->hookNewOrder(['order' => new Order(45), 'cart' => new Cart(1)]);

[$module, $client] = $setup([new HttpResponse(200, $success), $ok]);
$invoke($module);
$assert(['/invoices/create', 'save', '/invoices/send'] === $GLOBALS['events'], 'Created invoice is linked before email delivery');
$assert(1 === count(Db::$sql) && false !== strpos(Db::$sql[0], 'VALUES (2, 45, 0, 77, 123)'), 'Reference uses actual response company and invoice IDs');
$assert([['shop2@example.test', 'test-key-2', '999', 'PrestaShop 1.7.6', false]] === SuperFakturaClientFactory::$calls, 'Factory uses explicit order-shop credentials');
$assert(1 === count(Configuration::$reads), 'Hook reads one configuration snapshot');
$payload = json_decode($client->requests[0][1]['data'], true, 512, JSON_THROW_ON_ERROR);
$assert('shop.example.test' === $payload['apptitle'] && 'PrestaShop: 8.1.7 module: 1.7.6 ' === $payload['module'], 'Legacy metadata is unchanged');
$assert('regular' === $payload['Invoice']['type'] && '10' === $payload['Invoice']['sequence_id'] && 45 === $payload['Invoice']['import_id'], 'Legacy invoice options are mapped');
$assert('001' === $payload['InvoiceItem'][0]['AccountingDetail']['analytics_account'], 'Leading zeros in accounting identifiers are retained');
$assert('buyer@example.test' === json_decode($client->requests[1][1]['data'], true)['Email']['to'], 'Email uses the created invoice recipient');
$assert([] === PrestaShopLogger::$logs && 3 === Shop::getContextShopID(), 'Successful flow logs no failure and restores ambient shop');

[$module, $client] = $setup([new HttpResponse(200, $success)], ['send_invoice' => '0']);
$invoke($module);
$assert(['/invoices/create', 'save'] === $GLOBALS['events'] && 1 === count($client->requests), 'Email can be disabled while saving reference');

foreach ([
    new HttpResponse(500, '{}'), new HttpResponse(200, 'invalid!'), new HttpResponse(200, '[]'),
    new HttpResponse(200, '{"error":1}'), new HttpResponse(200, '{"error":0,"data":{"Invoice":{"id":123}}}'),
    new RuntimeException('Simulated timeout'), new Error('Simulated transport crash'),
] as $response) {
    [$module, $client] = $setup([$response]);
    $invoke($module);
    $assert(1 === count($client->requests) && [] === Db::$sql, 'Unconfirmed create is not retried, linked, or emailed');
    $assert(false !== strpos(PrestaShopLogger::$logs[0], 'invoice_creation_unconfirmed'), 'Unconfirmed creation keeps diagnostic operation');
    $assert(3 === Shop::getContextShopID(), 'Ambient context is restored after creation failure');
}

[$module, $client] = $setup([new HttpResponse(200, $success), $ok]);
Db::$writesSucceed = false;
$invoke($module);
$assert(2 === count($client->requests) && ['/invoices/create', 'save', '/invoices/send'] === $GLOBALS['events'], 'Reference failure still attempts email and does not repeat invoice creation');
$assert(false !== strpos(PrestaShopLogger::$logs[0], 'save_invoice_reference_failed') && false !== strpos(PrestaShopLogger::$logs[0], 'sf_invoice_id=123'), 'Reference failure logs recovery identifiers');

foreach ([new HttpResponse(200, '{"error":1}'), new RuntimeException('Email timeout'), new Error('Email transport crash')] as $response) {
    [$module, $client] = $setup([new HttpResponse(200, $success), $response]);
    $invoke($module);
    $assert(1 === count(Db::$sql) && 2 === count($client->requests), 'Email failure preserves reference and avoids retries');
    $assert(false !== strpos(PrestaShopLogger::$logs[0], 'invoice_email_unconfirmed'), 'Email failure keeps diagnostic operation');
}
[$module, $client] = $setup([new HttpResponse(200, str_replace(' buyer@example.test ', '', $success))]);
$invoke($module);
$assert(1 === count(Db::$sql) && 1 === count($client->requests), 'Missing recipient preserves reference without an email request');
$assert(false !== strpos(PrestaShopLogger::$logs[0], 'invoice_email_unconfirmed'), 'Missing recipient reports unconfirmed email');

[$module, $client] = $setup([]);
Db::$available = false;
$invoke($module);
$assert([] === $client->requests && [] === SuperFakturaClientFactory::$calls, 'Unavailable DB is detected before preparing HTTP client or creating invoice');
$assert(false !== strpos(PrestaShopLogger::$logs[0], 'prepare_invoice_failed') && 3 === Shop::getContextShopID(), 'Factory failure is logged and context restored');

[$module, $client] = $setup([], ['issued_by' => "bad\xFF"]);
$invoke($module);
$assert([] === $client->requests && [] === Db::$sql, 'JSON failure makes no create or persistence call');
$assert(false !== strpos(PrestaShopLogger::$logs[0], 'JsonException') && 3 === Shop::getContextShopID(), 'JSON failure preserves diagnostics and restores context');

[$module, $client] = $setup([], ['apikey' => '']);
$invoke($module);
$assert([] === $client->requests && false !== strpos(PrestaShopLogger::$logs[0], 'prepare_invoice_failed'), 'Credential preparation failure stops before create');
[$module, $client] = $setup([], ['sequence_id' => true]);
$invoke($module);
$assert([] === SuperFakturaClientFactory::$calls && false !== strpos(PrestaShopLogger::$logs[0], 'prepare_invoice_failed'), 'Invalid identifier type is caught before remote side effects');

[$module, $client] = $setup([new HttpResponse(200, $success), $ok]);
PrestaShopLogger::$available = false;
Db::$writesSucceed = false;
$invoke($module);
$assert(2 === count($client->requests) && 1 === count($GLOBALS['fallback_logs']), 'Platform logger failure still permits the email attempt');
$assert(!(false !== strpos($GLOBALS['fallback_logs'][0], 'test-key-2')) && !(false !== strpos($GLOBALS['fallback_logs'][0], '@example.test')), 'Fallback log contains no credentials or customer email');

[$module, $client] = $setup([new HttpResponse(200, $success)], ['send_invoice' => '0', 'use_sandbox' => '1']);
$invoke($module);
$assert(true === SuperFakturaClientFactory::$calls[0][4] && false !== strpos(Db::$sql[0], 'VALUES (2, 45, 1, 77, 123)'), 'Sandbox uses matching client and stored environment');

[$module, $client2] = $setup([new HttpResponse(200, $success)], ['send_invoice' => '0']);
Configuration::$shopValues[3] = array_replace(Configuration::$shopValues[2], [
    'SUPERFAKTURA_EMAIL' => 'shop3@example.test', 'SUPERFAKTURA_APIKEY' => 'test-key-3',
    'SUPERFAKTURA_USE_SANDBOX' => '1', 'SUPERFAKTURA_INVOICE_LANGUAGE' => 'eng',
]);
FixtureModel::$fixtures[Order::class][46] = array_replace(FixtureModel::$fixtures[Order::class][45], ['id' => 46, 'id_shop' => 3]);
$client3 = new FakeClient([new HttpResponse(200, str_replace('123', '124', $success))]);
SuperFakturaClientFactory::$clients = [$client2, $client3];
$invoke($module);
$module->hookNewOrder(['order' => new Order(46), 'cart' => new Cart(1)]);
$assert('shop2@example.test' === SuperFakturaClientFactory::$calls[0][0] && 'shop3@example.test' === SuperFakturaClientFactory::$calls[1][0], 'Reused module creates a new credential-bound service for each shop');
$assert(false === SuperFakturaClientFactory::$calls[0][4] && true === SuperFakturaClientFactory::$calls[1][4], 'Environment does not leak between shops');
$assert(false !== strpos(Db::$sql[0], 'VALUES (2, 45, 0, 77, 123)') && false !== strpos(Db::$sql[1], 'VALUES (3, 46, 1, 77, 124)'), 'References remain bound to their orders and environments');
$assert('eng' === json_decode(json_decode($client3->requests[0][1]['data'], true)['InvoiceSetting']['settings'], true)['language'], 'Options also follow the correct shop');

[$module, $client] = $setup([$ok], ['set_invoice_paid' => '0']);
Db::$rows = [['total_paid' => '99.90', 'iso_code' => 'EUR']];
$module->hookActionPaymentConfirmation(['id_order' => 45]);
$assert('/invoice_payments/add/ajax:1/api:1/import_type:prestashop/import_id:45' === $client->requests[0][0], 'Payment hook uses centrally composed gateway');
$payment = json_decode($client->requests[0][1]['data'], true)['InvoicePayment'];
$assert('99.90' === $payment['amount'] && 'EUR' === $payment['currency'], 'Payment amount/currency are preserved');
$assert(false !== strpos(Db::$readQueries[0], 'id_shop = 2') && 1 === count(Configuration::$reads), 'Payment reads remain scoped to the order and one config snapshot');
[$module, $client] = $setup([], ['set_invoice_paid' => '1']);
$module->hookActionPaymentConfirmation(['id_order' => 45]);
$assert([] === SuperFakturaClientFactory::$calls && [] === Db::$readQueries, 'Already-paid setting skips payment composition');
[$module, $client] = $setup([$ok], ['set_invoice_paid' => '0']);
Db::$rows = [];
$module->hookActionPaymentConfirmation(['id_order' => 45]);
$assert([] === $client->requests && [] === PrestaShopLogger::$logs, 'Missing payment details remain a no-op');

[$module, $client] = $setup([$ok], ['cancel_sequence_id' => '12', 'id_order_state_invoice' => '8']);
$module->hookActionOrderStatusUpdate(['id_order' => 45, 'newOrderStatus' => (object) ['id' => 8]]);
$assert('/invoices/cancelFromRegular/0/import_type:prestashop/import_id:45/sequence_id:12' === $client->requests[0][0], 'Refund keeps sequence and precedence over matching invoice trigger');
$assert([] === Db::$sql && 1 === count(Configuration::$reads), 'Refund performs no invoice creation and uses one snapshot');
[$module, $client] = $setup([new HttpResponse(200, $success)], ['send_invoice' => '0', 'id_order_state_invoice' => '2']);
$module->hookActionOrderStatusUpdate(['id_order' => 45, 'newOrderStatus' => (object) ['id' => '2']]);
$assert(['/invoices/create', 'save'] === $GLOBALS['events'] && 1 === count(Configuration::$reads), 'Invoice status trigger delegates to the same creation service');

foreach ([[], ['order' => new stdClass(), 'cart' => new Cart(1)], ['order' => new Order(45)], ['order' => new Order(45), 'cart' => new stdClass()]] as $params) {
    [$module, $client] = $setup([]);
    $module->hookNewOrder($params);
    $assert([] === Configuration::$reads && [] === SuperFakturaClientFactory::$calls, 'Malformed new-order hook is ignored before I/O');
}
[$module, $client] = $setup([]);
Configuration::$readFailure = true;
$invoke($module);
$assert([] === SuperFakturaClientFactory::$calls && false !== strpos(PrestaShopLogger::$logs[0], 'load_configuration_failed'), 'Configuration failure stops before service composition');
[$module, $client] = $setup([]);
$module->hookActionOrderStatusUpdate(['id_order' => 45, 'newOrderStatus' => (object) ['id' => 4]]);
$assert([] === SuperFakturaClientFactory::$calls, 'Unrelated status performs no HTTP composition');

[$module, $client] = $setup([]);
$configuration = (new ModuleConfigurationStore())->loadForShop(2);
$options = (new InvoiceCreationOptionsFactory())->fromConfiguration($configuration);
$assert('10' === $options->sequenceId() && '30' === $options->bankId() && '001' === $options->productAnalyticAccount(), 'Options factory retains identifier strings and leading zeros');
foreach (['sequence_id', 'logo_id', 'product_syntetic', 'product_analytic', 'carrier_syntetic', 'carrier_analytic'] as $key) { $configuration[$key] = '0'; }
$configuration['bank_id'] = '0';
$options = (new InvoiceCreationOptionsFactory())->fromConfiguration($configuration);
$assert('' === $options->sequenceId() && '' === $options->logoId() && null === $options->bankId() && '' === $options->productAnalyticAccount(), 'Legacy zero/blank optional-ID fallback is preserved');
$configuration['sequence_id'] = 42;
$assert(42 === (new InvoiceCreationOptionsFactory())->fromConfiguration($configuration)->sequenceId(), 'Integer identifiers remain integers');

foreach (['createOrderInvoiceService', 'createInvoiceGateway', 'createRecordOrderInvoicePaymentHandler'] as $method) {
    $parameter = (new ReflectionMethod(ModuleServiceFactory::class, $method))->getParameters()[0];
    $assert(
        !method_exists($parameter, 'getAttributes') || 1 === count($parameter->getAttributes(SensitiveParameter::class)),
        'SensitiveParameter annotation remains available on supported PHP: ' . $method,
    );
}
$source = file_get_contents(dirname(__DIR__, 2) . '/superfaktura/superfaktura.php');
foreach (['_createInvoiceInShop', 'private function createInvoiceGateway', 'private function createPeppolInvoiceGateway', 'private function createRecordOrderInvoicePaymentHandler', 'new \\SuperFaktura\\PrestaShop\\Application\\Dto\\InvoiceCreationOptions'] as $removed) {
    $assert(!(false !== strpos($source, $removed)), 'Main module no longer contains old construction/orchestration: ' . $removed);
}
foreach (['module-final.php', 'src/Infrastructure/PrestaShop/InvoiceCreationOptionsFactory.php', 'src/Infrastructure/PrestaShop/CreateOrderInvoiceService.php', 'src/Infrastructure/PrestaShop/ModuleServiceFactory.php'] as $file) {
    token_get_all(file_get_contents(dirname(__DIR__, 2) . '/superfaktura/' . ('module-final.php' === $file ? 'superfaktura.php' : $file)), TOKEN_PARSE);
    $assert(true, 'PHP syntax: ' . $file);
}
// Validate the database boundary instead of trusting arbitrary row values.
$db = new \SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PrestaShopDb();
Db::$rows = [7 => ['id' => 1, 'amount' => '9.90', 'flag' => false, 'optional' => null]];
$assert([['id' => 1, 'amount' => '9.90', 'flag' => false, 'optional' => null]] === $db->fetchAll('SELECT fixture'), 'Database rows are normalized into a typed list');
Db::$rows = false;
$assert(false === $db->fetchAll('SELECT fixture'), 'Database failures remain distinguishable from an empty result');
foreach ([['invalid'], [['value' => new stdClass()]], [['value' => []]], [[0 => 'invalid-column']]] as $rows) {
    Db::$rows = $rows;
    $rejected = false;
    try { $db->fetchAll('SELECT fixture'); }
    catch (LogicException $exception) { $rejected = true; }
    $assert($rejected, 'Invalid database shapes are rejected before hydration');
}
Db::$rows = [];
$builder = new \SuperFaktura\PrestaShop\Infrastructure\PrestaShop\InvoicePayloadBuilder(
    new \SuperFaktura\PrestaShop\Infrastructure\PrestaShop\InvoiceClientMapper(new \SuperFaktura\PrestaShop\Infrastructure\PrestaShop\LegacyCountryIdMapper()),
    new \SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PaymentMethodMapper(),
);
$rejected = false;
try { $builder->build(new Order(9999), new Cart(1), $options); }
catch (InvalidArgumentException $exception) { $rejected = true; }
$assert($rejected, 'An unloaded order cannot produce a remote invoice payload');

printf("PASS: %d checks on PHP %s. Actual PR sources; API client factories, PrestaShop core, HTTP and DB simulated. No live shop or MySQL validation.\n", $checks, PHP_VERSION);
