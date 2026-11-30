<?php

declare(strict_types=1);

require __DIR__ . '/regression.php';
require __DIR__ . '/sql-engine.php';
require dirname(__DIR__, 2) . '/superfaktura/upgrade/upgrade-1.7.7.php';
define('_DB_NAME_', 'test_prestashop');

use SuperFaktura\PrestaShop\Application\Dto\PeppolInvoiceStatus;
use SuperFaktura\PrestaShop\Application\Dto\PeppolSendReceipt;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusPollResult;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;
use SuperFaktura\PrestaShop\Application\Handler\GetOrderInvoicePeppolStatusHandler;
use SuperFaktura\PrestaShop\Application\Handler\PollPeppolInvoiceStatusHandler;
use SuperFaktura\PrestaShop\Domain\Enum\PeppolSendStatus;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Infrastructure\Api\HttpResponse;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\DbOrderInvoiceRepository;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\DbPeppolStatusRepository;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\OrderInvoiceLogger;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\OrderInvoiceTable;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PeppolStatusPollingWorker;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PeppolStatusTable;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PrestaShopDb;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PrestaShopPeppolInvoiceGatewayResolver;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\PeppolInvoiceGatewayFactory;

$previousChecks = $checks;
$operationId = '01a1a5b8-2db8-7634-8a52-b5ed1cd49bc7';
$queued = new HttpResponse(202, json_encode(['error' => 0, 'data' => ['invoice_id' => 123, 'operation_id' => $operationId, 'status' => 'queued']]));
$status = static fn (string $state = 'pending', ?string $provider = null, string $operation = '01a1a5b8-2db8-7634-8a52-b5ed1cd49bc7'): HttpResponse => new HttpResponse(200, json_encode([
    'error' => 0, 'data' => [
        'invoice_id' => 123, 'operation_id' => $operation, 'status' => $state,
        'outbound_document_id' => 5, 'provider_document_id' => 'provider-id', 'provider_status' => $provider,
        'failure_code' => null, 'created_at' => '2026-11-24T12:00:00Z', 'completed_at' => null,
    ],
], JSON_THROW_ON_ERROR));
$trackingSetup = static function (array $invoiceResponses, array $peppolResponses = [], array $overrides = []) use ($setup): array {
    unset($GLOBALS['sql_engine']);
    [$module, $client] = $setup($invoiceResponses, array_replace(['send_peppol' => '1'], $overrides));
    $engine = new SqlEngine();
    $GLOBALS['sql_engine'] = $engine;
    $GLOBALS['sql_fail'] = null;
    $db = new PrestaShopDb();
    (new OrderInvoiceTable($db))->create();
    (new PeppolStatusTable($db))->create();
    $GLOBALS['events'] = [];
    Db::$sql = [];
    PeppolInvoiceGatewayFactory::$calls = [];
    $peppol = new FakeClient($peppolResponses);
    PeppolInvoiceGatewayFactory::$clients = [$peppol];
    return [$module, $client, $peppol, $engine, new DbPeppolStatusRepository($db)];
};
$row = static fn (SqlEngine $engine): array => $engine->pdo->query('SELECT * FROM ps_superfaktura_peppol_status')->fetch(PDO::FETCH_ASSOC);
$newWorker = static function (DbPeppolStatusRepository $jobs, DateTimeImmutable &$now): PeppolStatusPollingWorker {
    return new PeppolStatusPollingWorker(
        $jobs,
        new PollPeppolInvoiceStatusHandler(new GetOrderInvoicePeppolStatusHandler(
            new DbOrderInvoiceRepository(new PrestaShopDb()),
            new PrestaShopPeppolInvoiceGatewayResolver(new PeppolInvoiceGatewayFactory(), 'PrestaShop 1.7.7'),
        )),
        new OrderInvoiceLogger(),
        static function () use (&$now): DateTimeImmutable { return $now; },
    );
};
$utc = new DateTimeZone('UTC');

[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success), $ok], [$queued]);
$peppol->responses = [static function () use ($engine, $queued, $assert): HttpResponse {
    $count = (int) $engine->pdo->query('SELECT COUNT(*) FROM ps_superfaktura_peppol_status')->fetchColumn();
    $assert(1 === $count, 'Recovery row already exists when submission POST starts');
    return $queued;
}];
$invoke($module);
$stored = $row($engine);
$assert($operationId === $stored['operation_id'] && 0 === (int) $stored['attempt_count'], 'Submission operation is persisted before any status check');
$assert('queued' === json_decode($stored['status_payload'], true)['status'], 'Queued snapshot is persisted');
$assert(120 === strtotime($stored['next_poll_at'] . ' UTC') - strtotime($stored['created_at'] . ' UTC'), 'Initial check is scheduled 120 seconds later');
$assert(32 === strlen($stored['generation']) && 'retry' === $stored['poll_outcome'], 'Tracking row has a generation and active polling state');
$assert(77 === (int) $stored['sf_company_id'] && 123 === (int) $stored['sf_invoice_id'], 'Tracking row uses actual response company and invoice');
$insertIndex = null;
foreach (Db::$sql as $i => $sql) { if (false !== strpos($sql, 'INSERT INTO `ps_superfaktura_peppol_status`')) { $insertIndex = $i; } }
$assert(null !== $insertIndex && 1 === count($peppol->requests) && 2 === count($client->requests), 'Tracking persists alongside normal submission/email flow');

$now = new DateTimeImmutable($stored['next_poll_at'], $utc);
$worker = $newWorker($jobs, $now);
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status()])];
$assert(1 === $worker->run(), 'Worker processes a due status job');
$after = $row($engine);
$assert(1 === (int) $after['attempt_count'] && 'retry' === $after['poll_outcome'], 'Pending state increments attempts and remains scheduled');
$assert($now->add(new DateInterval('PT120S'))->format('Y-m-d H:i:s') === $after['next_poll_at'], 'Retry is scheduled two minutes from the check');
$assert('pending' === json_decode($after['status_payload'], true)['status'] && null === $after['last_error'], 'Current status replaces the queued snapshot');
$assert(!$engine->held && 1 === $engine->releases, 'Worker releases its lock');
$assert(0 === $worker->run(), 'Job is not checked again before its due time');

$now = new DateTimeImmutable($after['next_poll_at'], $utc);
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status('accepted', 'accepted')])];
$assert(1 === $worker->run(), 'Due final status is read');
$final = $row($engine);
$assert('finished' === $final['poll_outcome'] && null === $final['next_poll_at'], 'Final provider status stops automatic checks');
$assert('accepted' === json_decode($final['status_payload'], true)['provider_status'], 'Final provider status is retained');
$now = $now->add(new DateInterval('P1D'));
$assert(0 === $worker->run(), 'Final jobs stay unscheduled');

foreach ([['failed', null], ['accepted', 'rejected'], ['accepted', 'failed_delivery']] as [$state, $provider]) {
    [$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
    $invoke($module);
    $now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
    PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status($state, $provider)])];
    $newWorker($jobs, $now)->run();
    $assert('finished' === $row($engine)['poll_outcome'] && null === $row($engine)['next_poll_at'], 'Terminal status stops polling: ' . $state . '/' . $provider);
}

// Ten pending checks exhaust monitoring without converting the invoice to failed.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
$invoke($module);
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
$worker = $newWorker($jobs, $now);
for ($attempt = 1; $attempt <= 10; $attempt++) {
    PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status('accepted')])];
    $assert(1 === $worker->run(), 'Due attempt runs: ' . $attempt);
    $current = $row($engine);
    $assert($attempt === (int) $current['attempt_count'], 'Attempt is persisted: ' . $attempt);
    if ($attempt < 10) { $now = new DateTimeImmutable($current['next_poll_at'], $utc); }
}
$assert('exhausted' === $current['poll_outcome'] && null === $current['next_poll_at'], 'Tenth nonterminal check exhausts the automatic schedule');
$assert('accepted' === json_decode($current['status_payload'], true)['status'], 'Exhaustion preserves observed Peppol status');
$assert(0 === $worker->run(), 'No eleventh automatic check is made');

// Ambiguous POST timeout retains an operation-less job; worker only reads status.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success), $ok], [new RuntimeException('Ambiguous timeout')]);
$invoke($module);
$pending = $row($engine);
$assert(null === $pending['operation_id'] && null !== $pending['next_poll_at'], 'Timeout retains durable recovery check without operation ID');
$now = new DateTimeImmutable($pending['next_poll_at'], $utc);
$statusClient = new FakeClient([$status()]);
PeppolInvoiceGatewayFactory::$clients = [$statusClient];
$newWorker($jobs, $now)->run();
$assert([['/invoices/getPeppolStatus/123', null]] === $statusClient->requests, 'Recovery performs GET only');
$assert($operationId === $row($engine)['operation_id'], 'Unknown operation ID is recovered from status response');
$assert(2 === count($client->requests) && 1 === count($peppol->requests), 'Recovery neither creates a new invoice nor repeats submission');

// Missing status remains pending; later check can recover it.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [new RuntimeException('Timeout')], ['send_invoice' => '0']);
$invoke($module);
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([new HttpResponse(404, '{"error":1,"error_code":"peppol.send_status_not_found"}')])];
$newWorker($jobs, $now)->run();
$assert('retry' === $row($engine)['poll_outcome'] && 'status_unavailable' === $row($engine)['last_error'], 'Not-yet-visible submission is retried without POST');

// Unknown or stale remote operations must not overwrite a known tracked operation.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
$invoke($module);
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status('failed', null, 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa')])];
$newWorker($jobs, $now)->run();
$stored = $row($engine);
$assert($operationId === $stored['operation_id'] && 'queued' === json_decode($stored['status_payload'], true)['status'], 'Different API operation is ignored and last known snapshot retained');
$assert('retry' === $stored['poll_outcome'], 'Different operation does not falsely finish tracking');

// Simulate failed acknowledgement persistence after accepted POST: initial row survives.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success), $ok], [$queued]);
$GLOBALS['sql_fail'] = static fn (string $sql): bool => false !== strpos($sql, 'UPDATE `ps_superfaktura_peppol_status` SET operation_id');
$invoke($module);
$assert(null === $row($engine)['operation_id'] && 2 === count($client->requests), 'Failed receipt persistence keeps recovery row and permits email');
$assert(false !== strpos(implode(' ', PrestaShopLogger::$logs), 'save_peppol_submission_failed'), 'Receipt persistence failure is logged distinctly');
$GLOBALS['sql_fail'] = null;

// Never submit if the pre-submission tracking row cannot be written.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success), $ok], [$queued]);
$GLOBALS['sql_fail'] = static fn (string $sql): bool => false !== strpos($sql, 'INSERT INTO `ps_superfaktura_peppol_status`');
$invoke($module);
$assert([] === $peppol->requests && 2 === count($client->requests), 'Tracking failure stops POST but preserves email');
$GLOBALS['sql_fail'] = null;

// Worker lock and cleanup behavior.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
$invoke($module);
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
$worker = $newWorker($jobs, $now);
$engine->busy = true;
$before = count(PeppolInvoiceGatewayFactory::$calls);
$assert(0 === $worker->run() && $before === count(PeppolInvoiceGatewayFactory::$calls) && 0 === $engine->releases, 'Busy lock skips all API work');
$engine->busy = false;
$engine->failDue = true;
try { $worker->run(); throw new LogicException('Expected database read error'); }
catch (RuntimeException $ignored) { $assert(!$engine->held && 1 === $engine->releases, 'Due-read failure releases worker lock'); }
$engine->failDue = false;
$engine->failAcquire = true;
try { $worker->run(); throw new LogicException('Expected lock error'); }
catch (RuntimeException $ignored) { $assert(!$engine->held, 'Lock errors are not mistaken for busy lock'); }
$engine->failAcquire = false;
try { $worker->run(0); throw new LogicException('Expected invalid limit'); }
catch (InvalidArgumentException $ignored) { $assert(!$engine->held, 'Invalid batch limit releases acquired lock'); }

// Permanent or unexpected API errors are bounded too, and stored as diagnostics.
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([new HttpResponse(401, '{"error":1,"error_code":"unauthorized"}')])];
$assert(1 === $worker->run(), 'API authorization failure records an attempt');
$assert(false !== strpos($row($engine)['last_error'], 'PeppolApiRejectedRequest') && 'retry' === $row($engine)['poll_outcome'], 'API exception is stored without the raw response');
$assert(!$engine->held, 'API failure also releases lock');

foreach ([new HttpResponse(503, '{}'), new \SuperFaktura\PrestaShop\Application\Exception\SuperFakturaTransportException('Network failure')] as $response) {
    [$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
    $invoke($module);
    $now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
    PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$response])];
    $newWorker($jobs, $now)->run();
    $assert(1 === (int) $row($engine)['attempt_count'] && 'retry' === $row($engine)['poll_outcome'] && 'status_unavailable' === $row($engine)['last_error'], 'Transient status failures remain bounded retries');
}

[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
$invoke($module);
$engine->pdo->exec('UPDATE ps_superfaktura_peppol_status SET attempt_count = 9');
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([new Error('Unexpected API crash')])];
$newWorker($jobs, $now)->run();
$assert(10 === (int) $row($engine)['attempt_count'] && 'exhausted' === $row($engine)['poll_outcome'] && null === $row($engine)['next_poll_at'], 'Unexpected errors also stop on the tenth attempt');
$assert('queued' === json_decode($row($engine)['status_payload'], true)['status'], 'Exhaustion after errors retains last observed API status');

// Polling keeps shop/company/environment context even from a different ambient shop.
[$module, $client2, $peppol2, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
Configuration::$shopValues[3] = array_replace(Configuration::$shopValues[2], [
    'SUPERFAKTURA_EMAIL' => 'shop3@example.test', 'SUPERFAKTURA_APIKEY' => 'test-key-3', 'SUPERFAKTURA_USE_SANDBOX' => '1',
]);
FixtureModel::$fixtures[Order::class][46] = array_replace(FixtureModel::$fixtures[Order::class][45], ['id' => 46, 'id_shop' => 3]);
$client3 = new FakeClient([new HttpResponse(200, str_replace(['123', '77'], ['124', '88'], $success))]);
$secondReceipt = json_decode($queued->body(), true);
$secondReceipt['data']['invoice_id'] = 124;
$secondReceipt['data']['operation_id'] = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
$peppol3 = new FakeClient([new HttpResponse(202, json_encode($secondReceipt))]);
\SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\SuperFakturaClientFactory::$clients = [$client2, $client3];
PeppolInvoiceGatewayFactory::$clients = [$peppol2, $peppol3];
$invoke($module);
$module->hookNewOrder(['order' => new Order(46), 'cart' => new Cart(1)]);
$now = new DateTimeImmutable($engine->pdo->query('SELECT MAX(next_poll_at) FROM ps_superfaktura_peppol_status')->fetchColumn(), $utc);
$secondStatus = json_decode($status()->body(), true);
$secondStatus['data']['invoice_id'] = 124;
$secondStatus['data']['operation_id'] = $secondReceipt['data']['operation_id'];
$read2 = new FakeClient([$status()]);
$read3 = new FakeClient([new HttpResponse(200, json_encode($secondStatus))]);
PeppolInvoiceGatewayFactory::$calls = [];
PeppolInvoiceGatewayFactory::$clients = [$read2, $read3];
Shop::setContext(Shop::CONTEXT_SHOP, 1);
$assert(2 === $newWorker($jobs, $now)->run(), 'Worker processes jobs from multiple shops in one batch');
$assert(['shop2@example.test', 'shop3@example.test'] === array_column(PeppolInvoiceGatewayFactory::$calls, 0) && ['77', '88'] === array_column(PeppolInvoiceGatewayFactory::$calls, 2), 'Worker uses each stored invoice company and order-shop credentials');
$assert([false, true] === array_column(PeppolInvoiceGatewayFactory::$calls, 4) && 1 === Shop::getContextShopID(), 'Worker respects each invoice environment without changing ambient shop');
$assert('/invoices/getPeppolStatus/124' === $read3->requests[0][0], 'Second-shop status request targets its own invoice');

// Generation and attempt compare-and-set prevents stale updates.
[$module, $client, $peppol, $engine, $jobs] = $trackingSetup([new HttpResponse(200, $success)], [$queued], ['send_invoice' => '0']);
$invoke($module);
$now = new DateTimeImmutable($row($engine)['next_poll_at'], $utc);
$oldJob = $jobs->findDue($now, 25)[0];
$newJob = $jobs->begin($oldJob->order(), $oldJob->invoice(), $now);
$jobs->recordSubmission($oldJob, new PeppolSendReceipt(new \SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId(123), new PeppolOperationId($operationId)), $now);
$jobs->recordPoll($oldJob, new PeppolStatusPollResult(PeppolStatusPollOutcome::exhausted(), null), $now);
$assert($newJob->generation() === $row($engine)['generation'] && null === $row($engine)['operation_id'] && 'retry' === $row($engine)['poll_outcome'], 'Old generation cannot overwrite a newer submission');
$retry = new PeppolStatusPollResult(PeppolStatusPollOutcome::retry(), null, $now->add(new DateInterval('PT120S')));
$jobs->recordPoll($newJob, $retry, $now);
$jobs->recordPoll($newJob, new PeppolStatusPollResult(PeppolStatusPollOutcome::exhausted(), null), $now);
$assert(1 === (int) $row($engine)['attempt_count'] && 'retry' === $row($engine)['poll_outcome'], 'Same fetched attempt cannot overwrite a newer persisted attempt');
$jobs->recordSubmission($newJob, new PeppolSendReceipt($newJob->invoice()->invoiceId(), new PeppolOperationId($operationId)), $now);
$assert(null === $row($engine)['operation_id'], 'Delayed submission response cannot overwrite a worker result');

// UTC conversion and SQL quoting, including malicious-looking provider data.
$zoned = new DateTimeImmutable('2030-01-01T12:00:00+02:00');
$quoteJob = $jobs->begin($newJob->order(), $newJob->invoice(), $zoned);
$malicious = "received'; DROP TABLE ps_superfaktura_order_invoice; -- \\ \"&<>";
$snapshot = new PeppolInvoiceStatus($quoteJob->invoice()->invoiceId(), new PeppolOperationId($operationId), PeppolSendStatus::pending(), null, $malicious, $malicious, null, null, null);
$jobs->recordSubmission($quoteJob, $snapshot, $zoned);
$quoted = $row($engine);
$assert('2030-01-01 10:00:00' === $quoted['created_at'] && '2030-01-01 10:02:00' === $quoted['next_poll_at'], 'Database dates are UTC regardless of caller timezone');
$assert($malicious === json_decode($quoted['status_payload'], true)['provider_status'], 'Provider data round-trips through SQL quoting and JSON snapshot');
$assert(1 === (int) $engine->pdo->query('SELECT COUNT(*) FROM ps_superfaktura_order_invoice')->fetchColumn(), 'Quoted provider content cannot execute SQL');

// Factory wiring, schema creation and upgrade are idempotent.
$assert($module->installPeppolStatusStorage() && upgrade_module_1_7_7($module), 'Fresh install and upgrade use the same idempotent schema builder');
$GLOBALS['sql_fail'] = static fn (string $sql): bool => false !== strpos($sql, 'CREATE TABLE IF NOT EXISTS `ps_superfaktura_peppol_status`');
$assert(false === upgrade_module_1_7_7($module), 'Upgrade reports schema creation failures');
$GLOBALS['sql_fail'] = null;
$factoryMethod = new ReflectionMethod(\SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleServiceFactory::class, 'createPeppolStatusPollingWorker');
$assert('SuperFaktura\\PrestaShop\\Infrastructure\\PrestaShop\\PeppolStatusPollingWorker' === $factoryMethod->getReturnType()->getName(), 'Factory exposes the polling worker');
foreach (['bin/poll-peppol.php', 'module-final.php', 'upgrade/upgrade-1.7.7.php', 'src/Application/Dto/PeppolStatusJob.php', 'src/Application/Contract/PeppolStatusTrackingRepositoryInterface.php', 'src/Application/Handler/PollPeppolInvoiceStatusHandler.php', 'src/Infrastructure/PrestaShop/PeppolStatusTable.php', 'src/Infrastructure/PrestaShop/DbPeppolStatusRepository.php', 'src/Infrastructure/PrestaShop/PeppolStatusPollingWorker.php', 'src/Infrastructure/PrestaShop/CreateOrderInvoiceService.php', 'src/Infrastructure/PrestaShop/ModuleServiceFactory.php'] as $file) {
    token_get_all(file_get_contents(dirname(__DIR__, 2) . '/superfaktura/' . ('module-final.php' === $file ? 'superfaktura.php' : $file)), TOKEN_PARSE);
    $assert(true, 'PHP syntax: ' . $file);
}
printf("PASS: %d new durable-polling checks; %d total including prior workflow on PHP %s. SQL evaluated on SQLite after MySQL syntax translation; named locks, HTTP and PrestaShop simulated. No live MySQL/shop/cron; PHPStan is a separate command.\n", $checks - $previousChecks, $checks, PHP_VERSION);
