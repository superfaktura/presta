<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Infrastructure\PrestaShop;

use InvalidArgumentException;
use SensitiveParameter;
use SuperFaktura\PrestaShop\Application\Dto\InvoiceCreationOptions;

final class InvoiceCreationOptionsFactory
{
    /** @param array<string, string|int|bool> $values */
    public function fromConfiguration(
        #[SensitiveParameter]
        array $values): InvoiceCreationOptions
    {
        return new InvoiceCreationOptions(
            (string) $values['invoice_type'],
            'order' === $values['variable_source'],
            1 == $values['set_invoice_paid'],
            (bool) $values['update_addressbook'],
            (bool) $values['add_rounding'],
            (string) $values['invoice_language'],
            $this->identifier($values['sequence_id']),
            (string) ($values['issued_by'] ?: ''),
            (string) ($values['issued_by_phone'] ?: ''),
            (string) ($values['issued_by_web'] ?: ''),
            (string) ($values['issued_by_email'] ?: ''),
            $this->identifier($values['logo_id']),
            $values['bank_id'] ? $this->identifier($values['bank_id']) : null,
            $this->identifier($values['product_syntetic']),
            $this->identifier($values['product_analytic']),
            $this->identifier($values['carrier_syntetic']),
            $this->identifier($values['carrier_analytic']),
            $values['by_square'],
            $values['online_payment'],
            $values['paypal'],
            $values['callback_payment'],
        );
    }

    /**
     * @param string|int|bool $value
     * @return string|int
     */
    private function identifier($value)
    {
        if (!(is_string($value) || is_int($value) || is_bool($value))) {
            throw new \TypeError('Invalid type for $value.');
        }
        if (!$value) {
            return '';
        }

        if (is_bool($value)) {
            throw new InvalidArgumentException('An invoice configuration identifier must be a string or integer.');
        }

        return $value;
    }
}
