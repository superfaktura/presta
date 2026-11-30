<?php

declare(strict_types=1);

namespace SuperFaktura\PrestaShop\Infrastructure\PrestaShop;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use SuperFaktura\PrestaShop\Application\Contract\PeppolStatusTrackingRepositoryInterface;
use SuperFaktura\PrestaShop\Application\Dto\CreatedInvoice;
use SuperFaktura\PrestaShop\Application\Dto\PeppolInvoiceStatus;
use SuperFaktura\PrestaShop\Application\Dto\PeppolSendReceipt;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusJob;
use SuperFaktura\PrestaShop\Application\Dto\PeppolStatusPollResult;
use SuperFaktura\PrestaShop\Application\Handler\PollPeppolInvoiceStatusHandler;
use SuperFaktura\PrestaShop\Domain\ValueObject\InvoiceId;
use SuperFaktura\PrestaShop\Domain\ValueObject\OrderReference;
use SuperFaktura\PrestaShop\Domain\ValueObject\PeppolOperationId;
use SuperFaktura\PrestaShop\Application\Dto\OrderInvoicePeppolState;
use SuperFaktura\PrestaShop\Application\Enum\PeppolStatusPollOutcome;
use SuperFaktura\PrestaShop\Infrastructure\Api\Service\JsonParser;
use SuperFaktura\PrestaShop\Infrastructure\Service\PeppolPayloadMapper;

final class DbPeppolStatusRepository implements PeppolStatusTrackingRepositoryInterface
{
    private PrestaShopDb $db;

    public function __construct(PrestaShopDb $db)
    {
        $this->db = $db;
    }

    public function begin(
        OrderReference $order,
        CreatedInvoice $invoice,
        DateTimeImmutable $now
    ): PeppolStatusJob {
        $job = new PeppolStatusJob(
            $order,
            $invoice,
            bin2hex(random_bytes(16)),
            null,
            0,
        );

        $table = $this->db->table(PeppolStatusTable::NAME);
        $date = $this->date($now);
        $next = $this->date($now->add(
            new DateInterval('PT' . PollPeppolInvoiceStatusHandler::INTERVAL_SECONDS . 'S'),
        ));

        $this->execute(sprintf(
            'INSERT INTO %s
                (id_shop, id_order, use_sandbox, sf_company_id, sf_invoice_id, generation,
                 operation_id, attempt_count, poll_outcome, status_payload, last_error,
                 next_poll_at, checked_at, created_at, updated_at)
             VALUES (%d, %d, %d, %d, %d, %s, NULL, 0, \'retry\', NULL, NULL, %s, NULL, %s, %s)
             ON DUPLICATE KEY UPDATE generation = VALUES(generation), operation_id = NULL,
                attempt_count = 0, poll_outcome = \'retry\', status_payload = NULL, last_error = NULL,
                next_poll_at = VALUES(next_poll_at), checked_at = NULL,
                created_at = VALUES(created_at), updated_at = VALUES(updated_at)',
            $table,
            $order->shopId(),
            $order->orderId(),
            (int) $invoice->useSandbox(),
            $invoice->companyId(),
            $invoice->invoiceId()->value(),
            $this->quote($job->generation()),
            $next,
            $date,
            $date,
        ));

        return $job;
    }

    /** @param PeppolSendReceipt|PeppolInvoiceStatus $result */
    public function recordSubmission(
        PeppolStatusJob $job,
        $result,
        DateTimeImmutable $now
    ): void {
        if (!($result instanceof PeppolSendReceipt || $result instanceof PeppolInvoiceStatus)) {
            throw new \TypeError('Invalid type for $result.');
        }
        $this->execute(sprintf(
            'UPDATE %s SET operation_id = %s, status_payload = %s, updated_at = %s
             WHERE %s AND attempt_count = 0',
            $this->db->table(PeppolStatusTable::NAME),
            $this->quote(null === $result->operationId() ? null : $result->operationId()->value()),
            $this->quote($this->payload($result)),
            $this->date($now),
            $this->where($job),
        ));
    }

    /** @return list<PeppolStatusJob> */
    public function findDue(DateTimeImmutable $now, int $limit): array
    {
        if (1 > $limit || 100 < $limit) {
            throw new InvalidArgumentException(
                'Polling batch size must be between 1 and 100.',
            );
        }

        $rows = $this->db->fetchAll(sprintf(
            'SELECT id_shop, id_order, use_sandbox, sf_company_id, sf_invoice_id,
                    generation, operation_id, attempt_count
             FROM %s
             WHERE next_poll_at IS NOT NULL AND next_poll_at <= %s AND attempt_count < %d
             ORDER BY next_poll_at, id_shop, id_order, sf_invoice_id LIMIT %d',
            $this->db->table(PeppolStatusTable::NAME),
            $this->date($now),
            PollPeppolInvoiceStatusHandler::MAX_ATTEMPTS,
            $limit,
        ));

        if (false === $rows) {
            throw new RuntimeException('Unable to load due Peppol status checks.');
        }

        $jobs = [];

        foreach ($rows as $row) {
            $jobs[] = new PeppolStatusJob(
                new OrderReference(
                    (int) $row['id_shop'],
                    (int) $row['id_order'],
                ),
                new CreatedInvoice(
                    new InvoiceId((int) $row['sf_invoice_id']),
                    (int) $row['sf_company_id'],
                    1 === (int) $row['use_sandbox'],
                ),
                (string) $row['generation'],
                null === $row['operation_id']
                    ? null
                    : new PeppolOperationId((string) $row['operation_id']),
                (int) $row['attempt_count'],
            );
        }

        return $jobs;
    }

    /** @return list<OrderInvoicePeppolState> */
    public function findByOrder(OrderReference $order): array
    {
        $rows = $this->db->fetchAll(sprintf(
            'SELECT i.use_sandbox, i.sf_company_id, i.sf_invoice_id,
                s.generation, s.operation_id, s.attempt_count, s.status_payload,
                s.checked_at, s.next_poll_at, s.poll_outcome, s.last_error
         FROM %s i LEFT JOIN %s s
           ON s.id_shop = i.id_shop AND s.id_order = i.id_order
          AND s.use_sandbox = i.use_sandbox AND s.sf_company_id = i.sf_company_id
          AND s.sf_invoice_id = i.sf_invoice_id
         WHERE i.id_shop = %d AND i.id_order = %d
         ORDER BY i.use_sandbox, i.sf_company_id, i.sf_invoice_id',
            $this->db->table(OrderInvoiceTable::NAME),
            $this->db->table(PeppolStatusTable::NAME),
            $order->shopId(),
            $order->orderId(),
        ));

        if (false === $rows) {
            throw new RuntimeException('Unable to load order invoice Peppol states.');
        }

        $states = [];

        foreach ($rows as $row) {
            $invoice = new CreatedInvoice(
                new InvoiceId((int) $row['sf_invoice_id']),
                (int) $row['sf_company_id'],
                1 === (int) $row['use_sandbox'],
            );
            $status = null;

            if (is_string($row['status_payload'])) {
                $data = (new JsonParser())->parse($row['status_payload']);

                if (null === $data) {
                    throw new RuntimeException('Invalid stored Peppol status snapshot.');
                }

                $status = (new PeppolPayloadMapper())->statusResponse(
                    $invoice->invoiceId(),
                    200,
                    (object) ['error' => 0, 'data' => $data],
                );
            }

            $job = is_string($row['generation'])
                ? new PeppolStatusJob(
                    $order,
                    $invoice,
                    $row['generation'],
                    is_string($row['operation_id'])
                        ? new PeppolOperationId($row['operation_id'])
                        : null,
                    (int) $row['attempt_count'],
                )
                : null;

            $pollOutcome = $row['poll_outcome'];

            if (null !== $pollOutcome && !is_string($pollOutcome)) {
                throw new RuntimeException('Invalid stored Peppol polling outcome.');
            }

            $states[] = new OrderInvoicePeppolState(
                $invoice,
                $job,
                $status,
                $this->readDate(
                    is_string($row['checked_at']) ? $row['checked_at'] : null,
                ),
                $this->readDate(
                    is_string($row['next_poll_at']) ? $row['next_poll_at'] : null,
                ),
                $this->readPollOutcome($pollOutcome),
                is_string($row['last_error']) ? $row['last_error'] : null,
            );
        }

        return $states;
    }

    public function ensureManualJob(
        OrderReference $order,
        CreatedInvoice $invoice,
        DateTimeImmutable $now
    ): PeppolStatusJob {
        $this->execute(sprintf(
            'INSERT INTO %s
            (id_shop, id_order, use_sandbox, sf_company_id, sf_invoice_id,
             generation, attempt_count, poll_outcome, created_at, updated_at)
         SELECT id_shop, id_order, use_sandbox, sf_company_id, sf_invoice_id,
                %s, 0, \'finished\', %s, %s
         FROM %s WHERE id_shop = %d AND id_order = %d AND use_sandbox = %d
           AND sf_company_id = %d AND sf_invoice_id = %d
         ON DUPLICATE KEY UPDATE sf_invoice_id = %s.sf_invoice_id',
            $this->db->table(PeppolStatusTable::NAME),
            $this->quote(bin2hex(random_bytes(16))),
            $this->date($now),
            $this->date($now),
            $this->db->table(OrderInvoiceTable::NAME),
            $order->shopId(),
            $order->orderId(),
            (int) $invoice->useSandbox(),
            $invoice->companyId(),
            $invoice->invoiceId()->value(),
            $this->db->table(PeppolStatusTable::NAME),
        ));

        foreach ($this->findByOrder($order) as $state) {
            if (
                null !== $state->job()
                && $state->invoice()->invoiceId()->value() === $invoice->invoiceId()->value()
                && $state->invoice()->companyId() === $invoice->companyId()
                && $state->invoice()->useSandbox() === $invoice->useSandbox()
            ) {
                return $state->job();
            }
        }

        throw new RuntimeException('Unable to prepare manual Peppol status tracking.');
    }

    public function recordManual(
        PeppolStatusJob $job,
        ?PeppolInvoiceStatus $status,
        DateTimeImmutable $now,
        ?string $error = null
    ): void {
        $assignments = 'generation = ' . $this->quote(bin2hex(random_bytes(16)))
                       . ', checked_at = ' . $this->date($now)
                       . ', updated_at = ' . $this->date($now)
                       . ', last_error = ' . $this->quote($error ?? (
            null === $status ? 'status_unavailable' : null
            ));

        if (null !== $status) {
            $assignments .= ', operation_id = '
                            . $this->quote(null === $status->operationId() ? null : $status->operationId()->value())
                            . ', status_payload = '
                            . $this->quote($this->payload($status));

            if ($status->isFinal()) {
                $assignments .= ', poll_outcome = \'finished\', next_poll_at = NULL';
            }
        }

        $this->execute(sprintf(
            'UPDATE %s SET %s WHERE %s AND attempt_count = %d',
            $this->db->table(PeppolStatusTable::NAME),
            $assignments,
            $this->where($job),
            $job->attemptCount(),
        ));
    }

    private function readDate(?string $value): ?DateTimeImmutable
    {
        return null === $value
            ? null
            : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    public function recordPoll(
        PeppolStatusJob $job,
        PeppolStatusPollResult $result,
        DateTimeImmutable $now,
        ?string $error = null
    ): void {
        $assignments = sprintf(
            'attempt_count = %d, poll_outcome = %s, next_poll_at = %s,
             last_error = %s, checked_at = %s, updated_at = %s',
            $job->attemptCount() + 1,
            $this->quote(strtolower($result->outcome()->name())),
            null === $result->nextPollAt()
                ? 'NULL'
                : $this->date($result->nextPollAt()),
            $this->quote($error ?? (
            null === $result->status() ? 'status_unavailable' : null
            )),
            $this->date($now),
            $this->date($now),
        );

        if (null !== $result->status()) {
            $assignments .= ', operation_id = '
                            . $this->quote(null === $result->status()->operationId() ? null : $result->status()->operationId()->value())
                            . ', status_payload = '
                            . $this->quote($this->payload($result->status()));
        }

        $this->execute(sprintf(
            'UPDATE %s SET %s WHERE %s AND attempt_count = %d',
            $this->db->table(PeppolStatusTable::NAME),
            $assignments,
            $this->where($job),
            $job->attemptCount(),
        ));
    }

    public function acquireWorkerLock(): bool
    {
        $rows = $this->db->fetchAll(
            'SELECT GET_LOCK(' . $this->quote($this->lockName()) . ', 0) AS acquired',
        );
        $acquired = false === $rows ? null : ($rows[0]['acquired'] ?? null);

        if (in_array($acquired, [1, '1'], true)) {
            return true;
        }

        if (in_array($acquired, [0, '0'], true)) {
            return false;
        }

        throw new RuntimeException('Unable to acquire the Peppol polling lock.');
    }

    private function readPollOutcome(?string $value): ?PeppolStatusPollOutcome
    {
        if (null === $value) {
            return null;
        }

        $outcome = PeppolStatusPollOutcome::tryFrom($value);

        if (null === $outcome) {
            throw new RuntimeException('Invalid stored Peppol polling outcome.');
        }

        return $outcome;
    }

    public function releaseWorkerLock(): void
    {
        $rows = $this->db->fetchAll(
            'SELECT RELEASE_LOCK(' . $this->quote($this->lockName()) . ') AS released',
        );

        if (false === $rows || !in_array($rows[0]['released'] ?? null, [1, '1'], true)) {
            throw new RuntimeException('Unable to release the Peppol polling lock.');
        }
    }

    private function where(PeppolStatusJob $job): string
    {
        return sprintf(
            'id_shop = %d AND id_order = %d AND use_sandbox = %d
             AND sf_company_id = %d AND sf_invoice_id = %d AND generation = %s',
            $job->order()->shopId(),
            $job->order()->orderId(),
            (int) $job->invoice()->useSandbox(),
            $job->invoice()->companyId(),
            $job->invoice()->invoiceId()->value(),
            $this->quote($job->generation()),
        );
    }

    /** @param PeppolSendReceipt|PeppolInvoiceStatus $result */
    private function payload($result): string
    {
        if (!($result instanceof PeppolSendReceipt || $result instanceof PeppolInvoiceStatus)) {
            throw new \TypeError('Invalid type for $result.');
        }

        $status = $result instanceof PeppolInvoiceStatus ? $result : null;
        $operationId = $result->operationId();
        $createdAt = null === $status ? null : $status->createdAt();
        $completedAt = null === $status ? null : $status->completedAt();

        return json_encode([
            'invoice_id' => $result->invoiceId()->value(),
            'operation_id' => null === $operationId ? null : $operationId->value(),
            'status' => null === $status ? 'queued' : $status->status()->value(),
            'outbound_document_id' => null === $status ? null : $status->outboundDocumentId(),
            'provider_document_id' => null === $status ? null : $status->providerDocumentId(),
            'provider_status' => null === $status ? null : $status->providerStatus(),
            'failure_code' => null === $status ? null : $status->failureCode(),
            'created_at' => null === $createdAt ? null : $createdAt->format('Y-m-d\TH:i:s.uP'),
            'completed_at' => null === $completedAt ? null : $completedAt->format('Y-m-d\TH:i:s.uP'),
        ], JSON_THROW_ON_ERROR);
    }

    private function lockName(): string
    {
        return 'sf.peppol.' . substr(hash(
                'sha256',
                _DB_NAME_ . ':' . $this->db->table(PeppolStatusTable::NAME),
            ), 0, 48);
    }

    private function date(DateTimeImmutable $date): string
    {
        return $this->quote(
            $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );
    }

    private function quote(?string $value): string
    {
        return null === $value ? 'NULL' : "'" . \pSQL($value, true) . "'";
    }

    private function execute(string $sql): void
    {
        if (!$this->db->execute($sql)) {
            throw new RuntimeException('Unable to persist Peppol status tracking.');
        }
    }
}
