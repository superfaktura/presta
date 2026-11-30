<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Infrastructure\PrestaShop;

use SensitiveParameter;
use SuperFaktura\PrestaShop\Application\Handler\RecordOrderInvoicePaymentHandler;
use SuperFaktura\PrestaShop\Infrastructure\Api\Service\JsonParser;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\CreatedInvoiceResponseMapper;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\InvoiceGateway;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\LegacyApiRequest;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\PeppolInvoiceGatewayFactory;
use SuperFaktura\PrestaShop\Infrastructure\SuperFaktura\SuperFakturaClientFactory;
use SuperFaktura\PrestaShop\Application\Handler\GetOrderInvoicePeppolStatusHandler;
use SuperFaktura\PrestaShop\Application\Handler\PollPeppolInvoiceStatusHandler;
final class ModuleServiceFactory
{
    private string $moduleVersion;
    private string $prestaShopVersion;
    private string $applicationTitle;

    public function __construct(string $moduleVersion, string $prestaShopVersion, string $applicationTitle)
    {
        $this->moduleVersion = $moduleVersion;
        $this->prestaShopVersion = $prestaShopVersion;
        $this->applicationTitle = $applicationTitle;
    }

    /** @param array<string, string|int|bool> $configuration */
    public function createOrderInvoiceService(
        #[SensitiveParameter]
        array $configuration
    ): CreateOrderInvoiceService {
        $options = (new InvoiceCreationOptionsFactory())
            ->fromConfiguration($configuration);

        $invoices = new DbOrderInvoiceRepository(new PrestaShopDb());

        return new CreateOrderInvoiceService(
            new InvoicePayloadBuilder(
                new InvoiceClientMapper(new LegacyCountryIdMapper()),
                new PaymentMethodMapper(),
            ),
            $this->createInvoiceGateway($configuration),
            $invoices,
            new OrderInvoiceLogger(),
            $options,
            1 == $configuration['send_invoice'],
            new PrestaShopPeppolInvoiceGatewayResolver(
                new PeppolInvoiceGatewayFactory(),
                'PrestaShop ' . $this->moduleVersion,
            ),
            1 == $configuration['send_peppol'],
            new DbPeppolStatusRepository(new PrestaShopDb()),
        );
    }

    /** @param array<string, string|int|bool> $configuration */
    public function createInvoiceGateway(
        #[SensitiveParameter]
        array $configuration
    ): InvoiceGateway {
        $parser = new JsonParser();
        $useSandbox = 1 == $configuration['use_sandbox'];

        $client = (new SuperFakturaClientFactory())->create(
            (string) $configuration['email'],
            (string) $configuration['apikey'],
            (string) $configuration['company_id'],
            'PrestaShop ' . $this->moduleVersion,
            $useSandbox,
        );

        return new InvoiceGateway(
            new LegacyApiRequest(
                $client,
                $parser,
                $this->applicationTitle,
                'PrestaShop: ' . $this->prestaShopVersion
                                      . ' module: ' . $this->moduleVersion . ' ',
            ),
            $parser,
            new CreatedInvoiceResponseMapper(),
            $useSandbox,
        );
    }

    public function createPeppolStatusPollingWorker(): PeppolStatusPollingWorker
    {
        return new PeppolStatusPollingWorker(
            new DbPeppolStatusRepository(new PrestaShopDb()),
            new PollPeppolInvoiceStatusHandler(
                new GetOrderInvoicePeppolStatusHandler(
                    new DbOrderInvoiceRepository(new PrestaShopDb()),
                    new PrestaShopPeppolInvoiceGatewayResolver(
                        new PeppolInvoiceGatewayFactory(),
                        'PrestaShop ' . $this->moduleVersion,
                    ),
                ),
            ),
            new OrderInvoiceLogger(),
        );
    }

    /** @param array<string, string|int|bool> $configuration */
    public function createRecordOrderInvoicePaymentHandler(
        #[SensitiveParameter]
        array $configuration
    ): RecordOrderInvoicePaymentHandler {
        return new RecordOrderInvoicePaymentHandler(
            new DbOrderPaymentDetailsRepository(new PrestaShopDb()),
            $this->createInvoiceGateway($configuration),
        );
    }

    public function createPeppolStatusRepository(): DbPeppolStatusRepository
    {
        return new DbPeppolStatusRepository(new PrestaShopDb());
    }

    public function createAdminPeppolAccess(int $moduleId): AdminPeppolAccess
    {
        return new AdminPeppolAccess($moduleId, new PrestaShopDb());
    }

    public function createManualPeppolStatusRefreshService(): ManualPeppolStatusRefreshService
    {
        return new ManualPeppolStatusRefreshService(
            $this->createPeppolStatusRepository(),
            new GetOrderInvoicePeppolStatusHandler(
                new DbOrderInvoiceRepository(new PrestaShopDb()),
                new PrestaShopPeppolInvoiceGatewayResolver(
                    new PeppolInvoiceGatewayFactory(),
                    'PrestaShop ' . $this->moduleVersion,
                ),
            ),
            new OrderInvoiceLogger(),
        );
    }
}