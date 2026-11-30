<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Application\Dto;

final class InvoiceCreationOptions
{
    use \SuperFaktura\PrestaShop\Domain\ValueObject\ImmutableProperties;

    private string $invoiceType;
    private bool $useOrderIdAsVariable;
    private bool $alreadyPaid;
    private bool $updateAddressBook;
    private bool $addCashOnDeliveryRounding;
    private string $language;
    /** @var int|string */
    private $sequenceId;
    private string $issuedBy;
    private string $issuedByPhone;
    private string $issuedByWeb;
    private string $issuedByEmail;
    /** @var int|string */
    private $logoId;
    /** @var int|string|null */
    private $bankId;
    /** @var int|string */
    private $productSyntheticAccount;
    /** @var int|string */
    private $productAnalyticAccount;
    /** @var int|string */
    private $carrierSyntheticAccount;
    /** @var int|string */
    private $carrierAnalyticAccount;
    /** @var bool|int|string|null */
    private $bySquare;
    /** @var bool|int|string|null */
    private $onlinePayment;
    /** @var bool|int|string|null */
    private $paypal;
    /** @var bool|int|string|null */
    private $callbackPayment;

    /**
     * @param int|string $sequenceId
     * @param int|string $logoId
     * @param int|string|null $bankId
     * @param int|string $productSyntheticAccount
     * @param int|string $productAnalyticAccount
     * @param int|string $carrierSyntheticAccount
     * @param int|string $carrierAnalyticAccount
     * @param bool|int|string|null $bySquare
     * @param bool|int|string|null $onlinePayment
     * @param bool|int|string|null $paypal
     * @param bool|int|string|null $callbackPayment
     */
    public function __construct(
        string $invoiceType,
        bool $useOrderIdAsVariable,
        bool $alreadyPaid,
        bool $updateAddressBook,
        bool $addCashOnDeliveryRounding,
        string $language,
        $sequenceId,
        string $issuedBy,
        string $issuedByPhone,
        string $issuedByWeb,
        string $issuedByEmail,
        $logoId,
        $bankId,
        $productSyntheticAccount,
        $productAnalyticAccount,
        $carrierSyntheticAccount,
        $carrierAnalyticAccount,
        $bySquare,
        $onlinePayment,
        $paypal,
        $callbackPayment
    ) {
        if (!(is_int($sequenceId) || is_string($sequenceId))) {
            throw new \TypeError('Invalid type for $sequenceId.');
        }
        if (!(is_int($logoId) || is_string($logoId))) {
            throw new \TypeError('Invalid type for $logoId.');
        }
        if (!(is_int($bankId) || is_string($bankId) || null === $bankId)) {
            throw new \TypeError('Invalid type for $bankId.');
        }
        if (!(is_int($productSyntheticAccount) || is_string($productSyntheticAccount))) {
            throw new \TypeError('Invalid type for $productSyntheticAccount.');
        }
        if (!(is_int($productAnalyticAccount) || is_string($productAnalyticAccount))) {
            throw new \TypeError('Invalid type for $productAnalyticAccount.');
        }
        if (!(is_int($carrierSyntheticAccount) || is_string($carrierSyntheticAccount))) {
            throw new \TypeError('Invalid type for $carrierSyntheticAccount.');
        }
        if (!(is_int($carrierAnalyticAccount) || is_string($carrierAnalyticAccount))) {
            throw new \TypeError('Invalid type for $carrierAnalyticAccount.');
        }
        if (!(is_bool($bySquare) || is_int($bySquare) || is_string($bySquare) || null === $bySquare)) {
            throw new \TypeError('Invalid type for $bySquare.');
        }
        if (!(is_bool($onlinePayment) || is_int($onlinePayment) || is_string($onlinePayment) || null === $onlinePayment)) {
            throw new \TypeError('Invalid type for $onlinePayment.');
        }
        if (!(is_bool($paypal) || is_int($paypal) || is_string($paypal) || null === $paypal)) {
            throw new \TypeError('Invalid type for $paypal.');
        }
        if (!(is_bool($callbackPayment) || is_int($callbackPayment) || is_string($callbackPayment) || null === $callbackPayment)) {
            throw new \TypeError('Invalid type for $callbackPayment.');
        }
        $this->invoiceType = $invoiceType;
        $this->useOrderIdAsVariable = $useOrderIdAsVariable;
        $this->alreadyPaid = $alreadyPaid;
        $this->updateAddressBook = $updateAddressBook;
        $this->addCashOnDeliveryRounding = $addCashOnDeliveryRounding;
        $this->language = $language;
        $this->sequenceId = $sequenceId;
        $this->issuedBy = $issuedBy;
        $this->issuedByPhone = $issuedByPhone;
        $this->issuedByWeb = $issuedByWeb;
        $this->issuedByEmail = $issuedByEmail;
        $this->logoId = $logoId;
        $this->bankId = $bankId;
        $this->productSyntheticAccount = $productSyntheticAccount;
        $this->productAnalyticAccount = $productAnalyticAccount;
        $this->carrierSyntheticAccount = $carrierSyntheticAccount;
        $this->carrierAnalyticAccount = $carrierAnalyticAccount;
        $this->bySquare = $bySquare;
        $this->onlinePayment = $onlinePayment;
        $this->paypal = $paypal;
        $this->callbackPayment = $callbackPayment;
    }

    public function invoiceType(): string
    {
        return $this->invoiceType;
    }

    public function useOrderIdAsVariable(): bool
    {
        return $this->useOrderIdAsVariable;
    }

    public function alreadyPaid(): bool
    {
        return $this->alreadyPaid;
    }

    public function updateAddressBook(): bool
    {
        return $this->updateAddressBook;
    }

    public function addCashOnDeliveryRounding(): bool
    {
        return $this->addCashOnDeliveryRounding;
    }

    public function language(): string
    {
        return $this->language;
    }

    /** @return int|string */
    public function sequenceId()
    {
        return $this->sequenceId;
    }

    public function issuedBy(): string
    {
        return $this->issuedBy;
    }

    public function issuedByPhone(): string
    {
        return $this->issuedByPhone;
    }

    public function issuedByWeb(): string
    {
        return $this->issuedByWeb;
    }

    public function issuedByEmail(): string
    {
        return $this->issuedByEmail;
    }

    /** @return int|string */
    public function logoId()
    {
        return $this->logoId;
    }

    /** @return int|string|null */
    public function bankId()
    {
        return $this->bankId;
    }

    /** @return int|string */
    public function productSyntheticAccount()
    {
        return $this->productSyntheticAccount;
    }

    /** @return int|string */
    public function productAnalyticAccount()
    {
        return $this->productAnalyticAccount;
    }

    /** @return int|string */
    public function carrierSyntheticAccount()
    {
        return $this->carrierSyntheticAccount;
    }

    /** @return int|string */
    public function carrierAnalyticAccount()
    {
        return $this->carrierAnalyticAccount;
    }

    /** @return bool|int|string|null */
    public function bySquare()
    {
        return $this->bySquare;
    }

    /** @return bool|int|string|null */
    public function onlinePayment()
    {
        return $this->onlinePayment;
    }

    /** @return bool|int|string|null */
    public function paypal()
    {
        return $this->paypal;
    }

    /** @return bool|int|string|null */
    public function callbackPayment()
    {
        return $this->callbackPayment;
    }
}