<?php
/**
 * SILONG - includes/billing_logic.php
 * Bill status, balances, billing generation and room occupancy.
 * All money rules live here so every page uses the same logic.
 */

/**
 * Status rule:  balance = 0 -> paid | balance > 0 and past due -> overdue
 *               | something paid -> partial | otherwise unpaid
 */
function billStatus(float $balance, float $paid, string $dueDate): string
{
    if ($balance <= 0)                  { return 'paid'; }
    if ($dueDate < date('Y-m-d'))       { return 'overdue'; }
    return $paid > 0 ? 'partial' : 'unpaid';
}

/**
 * Recalculate one bill from its VALID payments. Call inside a transaction.
 * The bill row is locked first so two cashiers cannot change it at once.
 */
function recalcBill(PDO $db, int $billId): array
{
    $b = $db->prepare('SELECT id, amount_due, due_date FROM bills WHERE id = ? FOR UPDATE');
    $b->execute([$billId]);
    $bill = $b->fetch();
    if (!$bill) {
        throw new RuntimeException('Bill not found.');
    }
    $s = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = ? AND status = 'valid'");
    $s->execute([$billId]);
    $paid    = round((float)$s->fetchColumn(), 2);
    $balance = round((float)$bill['amount_due'] - $paid, 2);
    $status  = billStatus($balance, $paid, $bill['due_date']);
    $db->prepare('UPDATE bills SET amount_paid = ?, balance = ?, status = ? WHERE id = ?')->execute([$paid, $balance, $status, $billId]);
    return ['paid' => $paid, 'balance' => $balance, 'status' => $status];
}

/** Bills that became overdue since the last visit. */
function refreshOverdueBills(): void
{
    getDB()->exec("UPDATE bills SET status = 'overdue' WHERE balance > 0 AND due_date < CURDATE() AND status <> 'overdue'");
}

/**
 * Generate the monthly bill for every active tenant (one transaction).
 * UNIQUE(tenant, month, year) + INSERT IGNORE = repeating it never duplicates.
 * Returns [created, skipped].
 */
function generateMonthlyBills(int $month, int $year, ?int $userId): array
{
    $db  = getDB();
    $dueDay = min(28, max(1, (int)setting('default_due_day', '5')));
    $due = sprintf('%04d-%02d-%02d', $year, $month, $dueDay);
    $first = sprintf('%04d-%02d-01', $year, $month);
    $last  = date('Y-m-t', strtotime($first));

    $db->beginTransaction();
    try {
        $tenants = $db->prepare("SELECT t.id, t.first_name, t.middle_name, t.last_name, t.monthly_rent, r.room_number
                                 FROM tenants t LEFT JOIN rooms r ON r.id = t.room_id
                                 WHERE t.status = 'active' AND t.is_deleted = 0 AND t.move_in_date <= ?
                                   AND (t.move_out_date IS NULL OR t.move_out_date >= ?)");
        $tenants->execute([$last, $first]);
        $ins = $db->prepare('INSERT IGNORE INTO bills (tenant_id, tenant_name, room_number, billing_month, billing_year,
                             amount_due, amount_paid, balance, due_date, status, created_by)
                             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)');
        $created = $skipped = 0;
        foreach ($tenants->fetchAll() as $t) {
            $name   = trim($t['first_name'] . ' ' . ($t['middle_name'] ?? '') . ' ' . $t['last_name']);
            $name   = preg_replace('/\s+/', ' ', $name);
            $status = billStatus((float)$t['monthly_rent'], 0, $due);
            $ins->execute([$t['id'], $name, $t['room_number'], $month, $year, $t['monthly_rent'], $t['monthly_rent'], $due, $status, $userId]);
            $ins->rowCount() > 0 ? $created++ : $skipped++;
        }
        $db->commit();
        return [$created, $skipped];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Keep a room's status in step with its active tenants (maintenance is manual). */
function syncRoomStatus(PDO $db, ?int $roomId): void
{
    if (!$roomId) {
        return;
    }
    $r = $db->prepare('SELECT capacity, status FROM rooms WHERE id = ?');
    $r->execute([$roomId]);
    $room = $r->fetch();
    if (!$room || $room['status'] === 'maintenance') {
        return;
    }
    $c = $db->prepare("SELECT COUNT(*) FROM tenants WHERE room_id = ? AND status = 'active' AND is_deleted = 0");
    $c->execute([$roomId]);
    $n = (int)$c->fetchColumn();
    $status = $n >= (int)$room['capacity'] ? 'full' : ($n > 0 ? 'occupied' : 'available');
    $db->prepare('UPDATE rooms SET status = ? WHERE id = ?')->execute([$status, $roomId]);
}

function roomOccupants(PDO $db, int $roomId, int $excludeTenantId = 0): int
{
    $c = $db->prepare("SELECT COUNT(*) FROM tenants WHERE room_id = ? AND status = 'active' AND is_deleted = 0 AND id <> ?");
    $c->execute([$roomId, $excludeTenantId]);
    return (int)$c->fetchColumn();
}
