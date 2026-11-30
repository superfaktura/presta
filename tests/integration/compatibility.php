<?php

declare(strict_types=1);

require __DIR__ . '/autoload.php';

use SuperFaktura\PrestaShop\Application\Dto\CreatedInvoice;
use SuperFaktura\PrestaShop\Application\Dto\CreatedInvoiceResult;
use SuperFaktura\PrestaShop\Application\Dto\OrderInvoicePeppolState;
use SuperFaktura\PrestaShop\Application\Dto\OrderPaymentDetails;
use SuperFaktura\PrestaShop\Application\Dto\PeppolInvoiceStatus;
use SuperFaktura\PrestaShop\Application\Dto\PeppolSendReceipt;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusJob;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusPollResult;
use SuperFaktura\PrestaShop\Application\Enum\ManualPeppolStatusRefreshOutcome;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;
use SuperFaktura\PrestaShop\Application\Exception\PeppolApiRejectedRequest;
use SuperFaktura\PrestaShop\Domain\Enum\PeppolSendStatus;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;
use SuperFaktura\PrestaShop\Domain\ValueObject\OrderReference;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Infrastructure\Api\HttpResponse;
use SuperFaktura\PrestaShop\Infrastructure\Api\Service\JsonParser;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\InvoiceCreationOptionsFactory;
use SuperFaktura\PrestaShop\Infrastructure\PrestaShop\ModuleConfigurationFields;
use SuperFaktura\PrestaShop\Infrastructure\Service\PeppolPayloadMapper;

$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void {
    $checks++;
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$throws = static function (callable $operation, string $type) use ($assert): void {
    try {
        $operation();
    } catch (Throwable $exception) {
        $assert($exception instanceof $type, 'Unexpected exception: ' . get_class($exception));
        return;
    }
    throw new RuntimeException('Expected exception: ' . $type);
};
set_error_handler(static function (int $level, string $message, string $file, int $line): void {
    throw new ErrorException($message, 0, $level, $file, $line);
});

foreach ([
    [PeppolSendStatus::class, ['queued', 'processing', 'pending', 'accepted', 'failed']],
    [PeppolStatusPollOutcome::class, ['finished', 'retry', 'exhausted']],
    [ManualPeppolStatusRefreshOutcome::class, ['updated', 'not_found', 'busy', 'failed']],
] as [$class, $values]) {
    foreach ($values as $value) {
        $state = $class::tryFrom($value);
        $method = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $value))));
        $assert(null !== $state && $value === $state->value(), 'State wire value is preserved');
        $assert($state === $class::$method() && $state === $class::tryFrom($value), 'State comparisons preserve identity');
        $assert(strtoupper($value) === $state->name(), 'State names remain stable');
        $throws(static function () use ($state): void { $copy = clone $state; }, Error::class);
    }
    foreach (['', 'QUEUED', 'unknown'] as $invalid) {
        $assert(null === $class::tryFrom($invalid), 'Unknown state is rejected');
    }
}

$id = new InvoiceId(123);
$order = new OrderReference(2, 45);
$operation = new PeppolOperationId('11111111-1111-4111-8111-111111111111');
$invoice = new CreatedInvoice($id, 77, false);
$receipt = new PeppolSendReceipt($id, $operation);
$job = new PeppolStatusJob($order, $invoice, str_repeat('a', 32), $operation, 0);
$poll = new PeppolStatusPollResult(PeppolStatusPollOutcome::retry(), null);
$state = new OrderInvoicePeppolState($invoice, $job, null, null, null, PeppolStatusPollOutcome::retry(), null);
$values = array_map(static fn (array $field) => $field['default'], ModuleConfigurationFields::definitions());
$options = (new InvoiceCreationOptionsFactory())->fromConfiguration($values);
$objects = [
    $id, $order, $operation, $invoice, $receipt, $job, $poll, $state, $options,
    new CreatedInvoiceResult($invoice, 'buyer@example.test'),
    new OrderPaymentDetails('99.90', 'EUR'),
    new HttpResponse(200, '{}'),
    PeppolSendStatus::queued(), PeppolStatusPollOutcome::retry(), ManualPeppolStatusRefreshOutcome::updated(),
];
foreach ($objects as $object) {
    $reflection = new ReflectionObject($object);
    foreach ($reflection->getProperties() as $property) {
        if ($property->isStatic()) {
            continue;
        }
        $assert($property->isPrivate(), 'Immutable data stays private: ' . $reflection->getName());
        $throws(static function () use ($object, $property): void {
            $object->{$property->getName()} = null;
        }, LogicException::class);
    }
    $throws(static function () use ($object): void { $object->unexpected = 1; }, LogicException::class);
}
$throws(static function (): void { new InvoiceId(0); }, InvalidArgumentException::class);
$throws(static function (): void { new OrderReference(0, 45); }, InvalidArgumentException::class);
$throws(static function (): void { new PeppolOperationId('invalid'); }, InvalidArgumentException::class);
$throws(static function (): void { new OrderPaymentDetails([], 'EUR'); }, TypeError::class);
$values['sequence_id'] = [];
$throws(static function () use ($values): void { (new InvoiceCreationOptionsFactory())->fromConfiguration($values); }, TypeError::class);
$assert('99.90' === (new OrderPaymentDetails('99.90', 'EUR'))->amount(), 'Decimal amounts stay strings');

$mapper = new PeppolPayloadMapper();
$base = [
    'invoice_id' => 123, 'operation_id' => $operation->value(), 'status' => 'pending',
    'outbound_document_id' => 456, 'provider_document_id' => null, 'provider_status' => null,
    'failure_code' => null, 'created_at' => null, 'completed_at' => null,
];
foreach ([null, '2026-11-24T09:00:00Z', '2026-11-24T10:00:00+01:00', '2026-11-24T09:00:00.123456Z'] as $date) {
    $data = (object) array_replace($base, ['created_at' => $date]);
    $status = $mapper->statusResponse($id, 200, (object) ['error' => 0, 'data' => $data]);
    $assert(null === $date ? null === $status->createdAt() : $status->createdAt() instanceof DateTimeImmutable, 'Valid date works on each PHP runtime');
    $assert(PeppolSendStatus::pending() === $status->status() && !$status->isFinal(), 'Mapped status retains type and finality');
}
foreach (['2026-02-30T09:00:00Z', '2026-11-24T25:00:00Z', '2026-11-24', 'not-a-date'] as $date) {
    $data = (object) array_replace($base, ['created_at' => $date]);
    $throws(static function () use ($mapper, $id, $data): void {
        $mapper->statusResponse($id, 200, (object) ['error' => 0, 'data' => $data]);
    }, UnexpectedValueException::class);
}
foreach ([['accepted', 'accepted'], ['failed', null], ['pending', 'rejected'], ['pending', 'failed_delivery']] as [$send, $provider]) {
    $data = (object) array_replace($base, ['status' => $send, 'provider_status' => $provider]);
    $assert($mapper->statusResponse($id, 200, (object) ['error' => 0, 'data' => $data])->isFinal(), 'Final status stops polling');
}
$assert(null === (new JsonParser())->parse('invalid'), 'Invalid JSON is rejected');
$assert('{"invoice_id":123}' === $mapper->submitRequest($id), 'Submission payload is unchanged');

$exception = new PeppolApiRejectedRequest(409, 'peppol.send_already_pending', null, null, $operation, PeppolSendStatus::queued(), 'first', 'second');
$assert(409 === $exception->httpStatus() && $operation === $exception->operationId(), 'Exception metadata uses getters');
$assert(['first', 'second'] === iterator_to_array($exception->issues()), 'Exception issues are preserved');
restore_error_handler();
printf("PASS: %d compatibility/immutability/date checks on PHP %s.\n", $checks, PHP_VERSION);
