<?php

/**
 * Enforce global uniqueness for payment invoice/order numbers.
 *
 * generatePaymentOrderId() checks existing rows before returning a random
 * numeric code. This unique index closes the race between concurrent
 * requests that happen to generate the same candidate.
 */
return static function (PDO $pdo, Schema $schema): void {
    if (!$schema->tableExists('payment_report') || $schema->hasIndex('payment_report', 'uniq_payreport_id_order')) {
        return;
    }

    $duplicate = $pdo->query(
        "SELECT id_order, COUNT(*) AS total
         FROM payment_report
         WHERE id_order IS NOT NULL AND id_order <> ''
         GROUP BY id_order
         HAVING COUNT(*) > 1
         LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);

    if ($duplicate) {
        error_log('[db:migration:018_payment_order_unique] skipped: duplicate legacy id_order values exist; no historical payment IDs were modified');
        return;
    }

    $pdo->exec('ALTER TABLE payment_report ADD UNIQUE INDEX uniq_payreport_id_order (id_order)');
};
