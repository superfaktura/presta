<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Handler;

use SuperFaktura\PrestaShop\Application\Contract\PeppolInvoiceGatewayInterface;
use SuperFaktura\PrestaShop\Application\Dto\PeppolInvoiceStatus;
use SuperFaktura\PrestaShop\Application\Dto\PeppolSendReceipt;
use SuperFaktura\PrestaShop\Application\Exception\PeppolApiRejectedRequest;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;

final class SubmitPeppolInvoiceHandler
{
    private PeppolInvoiceGatewayInterface $gateway;

    public function __construct(PeppolInvoiceGatewayInterface $gateway)
    {
        $this->gateway = $gateway;
    }

    /** @return PeppolSendReceipt|PeppolInvoiceStatus */
    public function __invoke(InvoiceId $invoiceId)
    {
        try {
            return $this->gateway->submit($invoiceId);
        } catch (PeppolApiRejectedRequest $exception) {
            if (in_array($exception->errorCode(), [
                'peppol.send_already_pending',
                'peppol.invoice_already_sent',
            ], true)) {
                return $this->gateway->status($invoiceId);
            }

            throw $exception;
        }
    }
}
