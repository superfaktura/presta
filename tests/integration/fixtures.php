<?php
#[AllowDynamicProperties]
class FixtureModel
{
    public static array $fixtures = [];

    /** @param int|string $id */
    public function __construct($id)
    {
        if (!(is_int($id) || is_string($id))) {
            throw new \TypeError('Invalid type for $id.');
        }
        foreach ((self::$fixtures[static::class][$id] ?? []) as $field => $value) {
            $this->$field = $value;
        }
    }
}

class Customer extends FixtureModel {}
class Address extends FixtureModel {}
class Carrier extends FixtureModel {}
class Currency extends FixtureModel {}
class Cart extends FixtureModel {}
class Order extends FixtureModel
{
    /** @var int|string|null */
    public $id = null;
    /** @var int|string|null */
    public $id_shop = null;
    public function getCartProducts(): array
    {
        return $this->products;
    }
}

$settings = [
    'invoice_type' => 'regular',
    'variable_source' => 'order',
    'set_invoice_paid' => '1',
    'update_addressbook' => '1',
    'add_rounding' => '1',
    'invoice_language' => 'slo',
    'sequence_id' => '10',
    'issued_by' => 'Maria',
    'issued_by_phone' => '+421900000000',
    'issued_by_web' => 'https://shop.example.test',
    'issued_by_email' => 'shop@example.test',
    'logo_id' => '20',
    'bank_id' => '30',
    'product_syntetic' => '604',
    'product_analytic' => '001',
    'carrier_syntetic' => '602',
    'carrier_analytic' => '002',
    'by_square' => '1',
    'online_payment' => 0,
    'paypal' => false,
    'callback_payment' => 'https://callback.example.test',
    'send_invoice' => '1',
    'use_sandbox' => '0',
];

$billing = [
    'company' => 'Acme s.r.o.',
    'firstname' => 'Maria',
    'lastname' => 'Testova',
    'address1' => 'Hlavna 1',
    'address2' => 'Poschodie 2',
    'city' => 'Bratislava',
    'postcode' => '81101',
    'country' => 'Slovensko',
    'id_country' => 231,
    'dni' => '12345678',
    'phone_mobile' => '+421900111222',
    'phone' => '+421200000000',
    'vat_number' => 'SK2021234567',
];

$products = [[
    'product_reference' => 'REF-1',
    'product_upc' => 'UPC-1',
    'product_ean13' => '1234567890123',
    'attributes_small' => '<b>Farba</b>: modra',
    'product_name' => 'Produkt',
    'product_quantity' => '2',
    'unit_price_tax_excl' => '12.340000',
    'tax_rate' => '23',
]];

$order = [
    'id' => 45,
    'id_shop' => 2,
    'id_carrier' => 3,
    'id_currency' => 4,
    'payment' => 'Cash on delivery',
    'total_discounts' => '1.20',
    'total_shipping' => '6.15',
    'carrier_tax_rate' => '23',
    'products' => $products,
];
