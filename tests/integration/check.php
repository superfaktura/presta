<?php

declare(strict_types=1);

ob_start();
require __DIR__ . '/polling-regression.php';
require __DIR__ . '/admin-platform.php';
require dirname(__DIR__, 2) . '/superfaktura/controllers/admin/AdminSuperFakturaPeppolController.php';
require dirname(__DIR__, 2) . '/superfaktura/upgrade/upgrade-1.7.8.php';

use SuperFaktura\PrestaShop\Application\Dto\CreatedInvoice;
use SuperFaktura\PrestaShop\Application\Dto\PeppolInvoiceStatus;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusPollResult;
use SuperFaktura\PrestaShop\Application\Enum\ManualPeppolStatusRefreshOutcome;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;
use SuperFaktura\PrestaShop\Domain\Enum\PeppolSendStatus;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;
use SuperFaktura\PrestaShop\Domain\ValueObject\OrderReference;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Infrastructure\Api\HttpResponse;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\AdminPeppolAccess;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\DbOrderInvoiceRepository;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleServiceFactory;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\OrderPeppolPanelRenderer;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PeppolAdminTab;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\PrestaShopDb;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\PeppolInvoiceGatewayFactory;

class TestAdminPeppolController extends AdminSuperFakturaPeppolController
{
    /** @return never */
    protected function reject(int $status, string $message)
    {
        throw new TestHttpError($message, $status);
    }
}

$previousChecks = $checks;
$adminSetup = static function () use ($trackingSetup): array {
    [$module, $client, $peppol, $engine, $states] = $trackingSetup([], [], ['send_peppol' => '0']);
    $module->id = 9;
    $module->name = 'superfaktura';
    $module->version = '1.7.8';
    $module->displayName = 'SuperFaktura';
    $engine->pdo->exec('CREATE TABLE ps_module_shop (id_module INTEGER NOT NULL, id_shop INTEGER NOT NULL)');
    $engine->pdo->exec('INSERT INTO ps_module_shop VALUES (9, 2), (9, 3)');
    $order = new OrderReference(2, 45);
    $invoice = new CreatedInvoice(new InvoiceId(123), 77, false);
    (new DbOrderInvoiceRepository(new PrestaShopDb()))->save($order, $invoice);
    $context = new Context();
    $context->employee = new Employee();
    $context->cookie = new AdminCookie();
    $context->link = new Link();
    $context->language = new Language();
    Context::$instance = $context;
    Access::$roles = [
        'ROLE_MOD_TAB_ADMINORDERS_READ' => true,
        'ROLE_MOD_TAB_ADMINSUPERFAKTURAPEPPOL_READ' => true,
        'ROLE_MOD_TAB_ADMINSUPERFAKTURAPEPPOL_UPDATE' => true,
    ];
    Shop::setContext(Shop::CONTEXT_SHOP, 2);
    $_POST = $_GET = [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    Tools::$redirects = [];
    PeppolInvoiceGatewayFactory::$calls = [];
    PeppolInvoiceGatewayFactory::$clients = [];
    Tab::$rows = [];
    Tab::$saveSuccess = Tab::$deleteSuccess = true;
    return [$module, $client, $peppol, $engine, $states, $order, $invoice, $context];
};
$factory = static fn (): ModuleServiceFactory => new ModuleServiceFactory('1.7.8', _PS_VERSION_, '');
$formPost = static fn (): array => [
    'sf_peppol_token' => Tools::getAdminTokenLite(AdminPeppolAccess::CONTROLLER),
    'id_order' => '45', 'sf_invoice_id' => '123', 'sf_company_id' => '77', 'use_sandbox' => '0',
];
$parse = static function (string $html): DOMXPath {
    $prior = libxml_use_internal_errors(true);
    try {
        $dom = new DOMDocument();
        // libxml's HTML4 parser does not recognize HTML5 section elements.
        $html = str_replace(['<section', '</section>'], ['<div', '</div>'], $html);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        return new DOMXPath($dom);
    } finally { libxml_clear_errors(); libxml_use_internal_errors($prior); }
};
$posted = static function (SuperFaktura $module) use ($assert): string {
    try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('No redirect'); }
    catch (TestRedirect $redirect) { return $redirect->getMessage(); }
};

[$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
$untracked = $states->findByOrder($order);
$assert(1 === count($untracked) && null === $untracked[0]->job() && null === $untracked[0]->status(), 'Linked invoice without automatic tracking is readable');
$html = $module->hookDisplayAdminOrder(['id_order' => 45]);
$xpath = $parse($html);
$assert(1 === $xpath->query('//*[@id="sf-peppol-status"]')->length && false !== strpos($html, 'Stav zatiaľ nebol overený'), 'Order hook renders unknown status panel');
$assert(1 === $xpath->query('//form[@method="post"]')->length && 1 === $xpath->query('//button')->length, 'Authorized staff receives a POST refresh form');
$assert(Tools::getAdminTokenLite(AdminPeppolAccess::CONTROLLER) === $xpath->query('//input[@name="sf_peppol_token"]')->item(0)->getAttribute('value'), 'Form contains an employee/controller-bound token');
$assert([] === PeppolInvoiceGatewayFactory::$calls && [] === $client->requests, 'Opening order performs no API requests');
$assert('77' === $xpath->query('//input[@name="sf_company_id"]')->item(0)->getAttribute('value') && '0' === $xpath->query('//input[@name="use_sandbox"]')->item(0)->getAttribute('value'), 'Form uses the stored invoice company/environment');

Access::$roles['ROLE_MOD_TAB_ADMINSUPERFAKTURAPEPPOL_UPDATE'] = false;
$html = $module->hookDisplayAdminOrder(['id_order' => 45]);
$assert(false !== strpos($html, 'sf-peppol-status') && 0 === $parse($html)->query('//form')->length, 'Read-only staff can see cached state without a refresh form');
$_POST = $formPost();
try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('Read-only refresh accepted'); }
catch (TestHttpError $exception) { $assert(403 === $exception->getCode() && [] === PeppolInvoiceGatewayFactory::$calls, 'POST repeats update permission check'); }

// Request validation happens before calling the remote API.
foreach ([
    ['method' => 'GET', 'post' => [], 'code' => 405],
    ['post' => ['sf_peppol_token' => 'invalid'], 'code' => 403],
    ['post' => ['sf_peppol_token' => []], 'code' => 403],
    ['post' => ['id_order' => []], 'code' => 400],
    ['post' => ['sf_invoice_id' => '-1'], 'code' => 400],
    ['post' => ['sf_company_id' => '0'], 'code' => 400],
    ['post' => ['use_sandbox' => ['0']], 'code' => 400],
    ['post' => ['use_sandbox' => 'yes'], 'code' => 400],
] as $case) {
    [$module] = $adminSetup();
    $_POST = array_replace($formPost(), $case['post']);
    $_SERVER['REQUEST_METHOD'] = $case['method'] ?? 'POST';
    try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('Invalid request accepted'); }
    catch (TestHttpError $exception) { $assert($case['code'] === $exception->getCode() && [] === PeppolInvoiceGatewayFactory::$calls, 'Malformed request is rejected without API access'); }
}
[$module] = $adminSetup();
$_GET['sf_peppol_token'] = $formPost()['sf_peppol_token'];
$_POST = $formPost();
unset($_POST['sf_peppol_token']);
try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('GET token accepted'); }
catch (TestHttpError $exception) { $assert(403 === $exception->getCode(), 'Token must be supplied in POST, not query string'); }

foreach (['logged_out', 'inactive', 'missing_employee', 'orders_denied', 'shop_denied', 'selector_denied', 'module_disabled', 'hidden_read_denied'] as $case) {
    [$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
    $_POST = $formPost();
    switch ($case) {
        case 'logged_out': $context->employee->logged = false; break;
        case 'inactive': $context->employee->active = 0; break;
        case 'missing_employee': $context->employee->id = 0; $_POST = $formPost(); break;
        case 'orders_denied': Access::$roles['ROLE_MOD_TAB_ADMINORDERS_READ'] = false; break;
        case 'shop_denied': $context->employee->shops = [3]; Shop::setContext(Shop::CONTEXT_ALL); break;
        case 'selector_denied': $context->employee->shops = [2, 3]; Shop::setContext(Shop::CONTEXT_SHOP, 3); break;
        case 'module_disabled': $engine->pdo->exec('DELETE FROM ps_module_shop WHERE id_shop = 2'); break;
        case 'hidden_read_denied': Access::$roles['ROLE_MOD_TAB_ADMINSUPERFAKTURAPEPPOL_READ'] = false; break;
    }
    try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('Forbidden refresh accepted: ' . $case); }
    catch (TestHttpError $exception) { $assert(403 === $exception->getCode() && [] === PeppolInvoiceGatewayFactory::$calls, 'Forbidden refresh is rejected: ' . $case); }
    if ('hidden_read_denied' !== $case) { $assert('' === $module->hookDisplayAdminOrder(['id_order' => 45]), 'Cached state stays hidden when order/scope access fails: ' . $case); }
}

// Tampering with invoice/company/environment cannot reach another reference.
foreach ([['sf_invoice_id' => '999'], ['sf_company_id' => '88'], ['use_sandbox' => '1']] as $tampered) {
    [$module] = $adminSetup();
    $_POST = array_replace($formPost(), $tampered);
    try { (new TestAdminPeppolController($module))->postProcess(); throw new LogicException('Unlinked tuple accepted'); }
    catch (TestHttpError $exception) { $assert(404 === $exception->getCode() && [] === PeppolInvoiceGatewayFactory::$calls, 'Full invoice identity must belong to the order'); }
}

// Successful manual refresh only sends GET, stores snapshot and redirects canonically.
[$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
$readClient = new FakeClient([$status('accepted', 'accepted')]);
PeppolInvoiceGatewayFactory::$clients = [$readClient];
$_POST = $formPost();
$_POST['back'] = 'https://evil.example/';
$url = $posted($module);
$assert([['/invoices/getPeppolStatus/123', null]] === $readClient->requests && [] === $client->requests, 'Manual action performs GET only and never creates or sends an invoice');
$assert(0 === strpos($url, 'https://shop.example.test/admin/') && false !== strpos($url, 'id_order=45') && '#sf-peppol-status' === substr($url, -strlen('#sf-peppol-status')) && !(false !== strpos($url, 'evil.example')), 'Redirect ignores user-provided back URL');
$current = $states->findByOrder($order)[0];
$assert((null === ($__sfOptional1 = $current->status()) ? null : $__sfOptional1->isFinal()) && null !== $current->checkedAt() && null === $current->nextPollAt(), 'Manual final status is persisted without scheduling automatic checks');
$assert(0 === (null === ($__sfOptional2 = $current->job()) ? null : $__sfOptional2->attemptCount()) && PeppolStatusPollOutcome::finished() === $current->pollOutcome(), 'Manual-only tracking consumes no automatic attempts');
$assert('updated' === $context->cookie->sf_peppol_result_45 && 1 === $context->cookie->writes, 'Redirect carries a server-written outcome notice');
$html = $module->hookDisplayAdminOrder(['id_order' => 45]);
$assert(false !== strpos($html, 'Stav bol obnovený.') && !isset($context->cookie->sf_peppol_result_45), 'Order hook consumes the notice once');
$assert(!(false !== strpos($module->hookDisplayAdminOrder(['id_order' => 45]), 'Stav bol obnovený.')), 'Reload does not repeat the notice');
$assert(1 === count($readClient->requests), 'Rendering the refreshed panel adds no API calls');

// Exhausted monitoring remains exhausted after an explicit nonterminal refresh.
[$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
$job = $states->begin($order, $invoice, new DateTimeImmutable('2000-01-01T00:00:00Z'));
$engine->pdo->exec("UPDATE ps_superfaktura_peppol_status SET attempt_count = 10, poll_outcome = 'exhausted', next_poll_at = NULL");
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([$status()])];
$_POST = $formPost();
$posted($module);
$current = $states->findByOrder($order)[0];
$assert(10 === (null === ($__sfOptional3 = $current->job()) ? null : $__sfOptional3->attemptCount()) && PeppolStatusPollOutcome::exhausted() === $current->pollOutcome() && null === $current->nextPollAt(), 'Manual refresh does not restart exhausted monitoring');
$assert(PeppolSendStatus::pending() === (null === ($__sfOptional4 = $current->status()) ? null : $__sfOptional4->status()), 'Manual refresh still updates actual status after ten attempts');
$html = $module->hookDisplayAdminOrder(['id_order' => 45]);
$assert(false !== strpos($html, 'Limit kontrol vyčerpaný') && false !== strpos($html, 'Čaká na potvrdenie') && false !== strpos($html, 'Obnoviť stav'), 'UI distinguishes exhausted monitoring from actual send status');

// Busy worker and initial in-flight submission do not race with manual GET.
foreach (['lock', 'submission'] as $case) {
    [$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
    if ('lock' === $case) { $engine->busy = true; }
    else { $states->begin($order, $invoice, new DateTimeImmutable('now', new DateTimeZone('UTC'))); }
    $_POST = $formPost();
    $posted($module);
    $assert('busy' === $context->cookie->sf_peppol_result_45 && [] === PeppolInvoiceGatewayFactory::$calls, 'Concurrent/in-flight work is reported as busy: ' . $case);
    if ('submission' === $case) { $assert(!$engine->held, 'Early busy result releases acquired lock'); }
}

// API failures preserve cached status and never schedule POST retries.
foreach ([new HttpResponse(404, '{"error":1,"error_code":"peppol.send_status_not_found"}'), new RuntimeException('Status timeout')] as $response) {
    [$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
    $job = $states->ensureManualJob($order, $invoice, new DateTimeImmutable('2000-01-01T00:00:00Z'));
    $old = new PeppolInvoiceStatus($invoice->invoiceId(), new PeppolOperationId($operationId), PeppolSendStatus::pending(), null, null, null, null, null, null);
    $states->recordManual($job, $old, new DateTimeImmutable('2000-01-01T00:00:00Z'));
    $readClient = new FakeClient([$response]);
    PeppolInvoiceGatewayFactory::$clients = [$readClient];
    $_POST = $formPost();
    $posted($module);
    $current = $states->findByOrder($order)[0];
    $assert(PeppolSendStatus::pending() === (null === ($__sfOptional5 = $current->status()) ? null : $__sfOptional5->status()) && null !== $current->lastError() && null === $current->nextPollAt(), 'Failed/not-found refresh retains last known status without scheduling sends');
    $assert(1 === count($readClient->requests) && !$engine->held && [] === $client->requests, 'Failed refresh releases lock and makes only one status request');
    $assert(false !== strpos($module->hookDisplayAdminOrder(['id_order' => 45]), 'alert-warning'), 'Refresh failure is visible on order panel');
}

// Manual write changes generation so an older fetched cron result is ignored.
[$module, $client, $peppol, $engine, $states, $order, $invoice] = $adminSetup();
$job = $states->begin($order, $invoice, new DateTimeImmutable('2000-01-01T00:00:00Z'));
$old = new PeppolInvoiceStatus($invoice->invoiceId(), new PeppolOperationId($operationId), PeppolSendStatus::pending(), null, null, null, null, null, null);
$states->recordManual($job, $old, new DateTimeImmutable('now'));
$states->recordPoll($job, new PeppolStatusPollResult(PeppolStatusPollOutcome::exhausted(), null), new DateTimeImmutable('now'));
$current = $states->findByOrder($order)[0];
$assert($job->generation() !== (null === ($__sfOptional6 = $current->job()) ? null : $__sfOptional6->generation()) && PeppolStatusPollOutcome::retry() === $current->pollOutcome() && 0 === (null === ($__sfOptional7 = $current->job()) ? null : $__sfOptional7->attemptCount()), 'Stale cron write cannot replace manual observation');

// A new submission appearing during manual GET wins over the manual response.
[$module, $client, $peppol, $engine, $states, $order, $invoice] = $adminSetup();
$job = $states->ensureManualJob($order, $invoice, new DateTimeImmutable('now'));
$newGeneration = null;
PeppolInvoiceGatewayFactory::$clients = [new FakeClient([static function () use ($states, $order, $invoice, &$newGeneration, $status): HttpResponse {
    $newGeneration = $states->begin($order, $invoice, new DateTimeImmutable('now'))->generation();
    return $status('accepted', 'accepted');
}])];
$_POST = $formPost();
$posted($module);
$current = $states->findByOrder($order)[0];
$assert($newGeneration === (null === ($__sfOptional8 = $current->job()) ? null : $__sfOptional8->generation()) && null === $current->status() && null !== $current->nextPollAt(), 'Older manual GET cannot overwrite newer submission generation');

// Provider values and translated strings are always escaped in the view.
[$module, $client, $peppol, $engine, $states, $order, $invoice] = $adminSetup();
$job = $states->ensureManualJob($order, $invoice, new DateTimeImmutable('now'));
$attack = '<script>alert(1)</script><img src=x onerror=alert(1)> "&';
$malicious = new PeppolInvoiceStatus($invoice->invoiceId(), new PeppolOperationId($operationId), PeppolSendStatus::failed(), null, null, $attack, $attack, null, null);
$states->recordManual($job, $malicious, new DateTimeImmutable('2030-01-01T12:00:00Z'));
$labels = $module->peppolAdminLabels();
$labels['title'] = $attack;
$level = ob_get_level();
ob_start();
$html = (new OrderPeppolPanelRenderer())->render($order, $states->findByOrder($order), '/admin?x=" onsubmit="evil', '" autofocus onfocus="evil', true, $labels, null, new DateTimeZone('Europe/Bratislava'));
$leak = ob_get_clean();
$xpath = $parse($html);
$assert('' === $leak && $level === ob_get_level(), 'Panel renderer returns HTML without leaking output/buffers');
$assert(0 === $xpath->query('//script|//img|//*[@onsubmit or @onerror or @onfocus or @autofocus]')->length, 'Provider/translation/action/token data cannot inject markup');
$assert(false !== strpos($html, '01.01.2030 13:00:00'), 'UTC check timestamp is shown in requested timezone');

// Same invoice ID in a different company/shop/environment remains separate.
[$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
$otherInvoice = new CreatedInvoice(new InvoiceId(123), 88, true);
(new DbOrderInvoiceRepository(new PrestaShopDb()))->save($order, $otherInvoice);
$assert(2 === count($states->findByOrder($order)), 'Panel retains separate references for the same invoice ID in different companies/environments');
$otherOrder = new OrderReference(3, 46);
(new DbOrderInvoiceRepository(new PrestaShopDb()))->save($otherOrder, $invoice);
$assert(2 === count($states->findByOrder($order)) && 1 === count($states->findByOrder($otherOrder)), 'Repository reads are scoped to both shop and order');

// Hidden tab/hook registration is idempotent and preserves ownership.
$assert($module->installPeppolAdminUi() && upgrade_module_1_7_8($module), 'Install and upgrade register the same admin integration');
$assert(1 === count(Tab::$rows) && in_array('displayAdminOrder', $module->hooks, true), 'Hidden tab is unique and order hook is registered');
$tab = array_values(Tab::$rows)[0];
$assert(-1 === $tab['id_parent'] && 'superfaktura' === $tab['module'] && 2 === count($tab['name']), 'Hidden controller is attached to the module and named in installed languages');
Tab::$rows[1]['module'] = 'another_module';
$assert(false === (new PeppolAdminTab())->install('superfaktura') && false === (new PeppolAdminTab())->uninstall('superfaktura'), 'Installer cannot hijack or remove another module tab');
Tab::$rows[1]['module'] = 'superfaktura';
$assert((new PeppolAdminTab())->uninstall('superfaktura') && (new PeppolAdminTab())->uninstall('superfaktura'), 'Tab removal is idempotent');
Tab::$saveSuccess = false;
$assert(false === upgrade_module_1_7_8($module), 'Upgrade reports hidden-tab installation failures');

foreach ([
    'module-final.php', 'controllers/admin/AdminSuperFakturaPeppolController.php', 'upgrade/upgrade-1.7.8.php',
    'src/Application/Dto/OrderInvoicePeppolState.php', 'src/Application/Enum/ManualPeppolStatusRefreshOutcome.php',
    'src/Infrastructure/PrestaShop/ManualPeppolStatusRefreshService.php', 'src/Infrastructure/PrestaShop/AdminPeppolAccess.php',
    'src/Infrastructure/PrestaShop/PeppolAdminTab.php', 'src/Infrastructure/PrestaShop/OrderPeppolPanelRenderer.php',
    'views/templates/admin/order-peppol.php', 'src/Infrastructure/PrestaShop/DbPeppolStatusRepository.php',
] as $file) {
    token_get_all(file_get_contents(dirname(__DIR__, 2) . '/superfaktura/' . ('module-final.php' === $file ? 'superfaktura.php' : $file)), TOKEN_PARSE);
    $assert(true, 'PHP syntax: ' . $file);
}
// Configuration rendering uses the native context, without a legacy global cookie.
[$module, $client, $peppol, $engine, $states, $order, $invoice, $context] = $adminSetup();
unset($GLOBALS['cookie']);
$context->language->id = 2;
$_SERVER['REQUEST_URI'] = '/admin/index.php?configure=superfaktura&token=test';
$html = $module->getContent();
$assert(false !== strpos($html, 'name="send_peppol"') && 2 === end(OrderState::$languageIds), 'Configuration form uses the current language and keeps the Peppol toggle');
$assert([] === $client->requests && [] === $peppol->requests, 'Opening configuration performs no API requests');
$_SERVER['REQUEST_URI'] = [];
$html = $module->getContent();
$assert(false !== strpos($html, 'action=""'), 'Invalid server metadata cannot become an invalid form action');

printf("PASS: %d new admin/manual-status checks; %d total with prior workflow/polling on PHP %s. Real panel/controller/service/repository; core admin routing/permissions/CSRF APIs and HTTP simulated; SQL on translated SQLite. No live PrestaShop/MySQL; PHPStan is a separate command.\n", $checks - $previousChecks, $checks, PHP_VERSION);

ob_end_flush();
