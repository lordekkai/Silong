<?php
/** SILONG - payments/void.php : admin voids a payment (kept in history, balance restored). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('payments.void');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('payments/index.php'); }
verifyCsrf();
$db = getDB();
$id = toId($_POST['id'] ?? ''); $reason = postStr('reason');
if (!$id) { invalidRequest('Payment id is missing or not a number'); }
if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) { flash('danger', 'Please give a reason (3-255 characters).'); redirect('payments/index.php'); }

$db->beginTransaction();
try {
    $s = $db->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE'); $s->execute([$id]);
    $pay = $s->fetch();
    if (!$pay || $pay['status'] !== 'valid') {
        $db->rollBack(); flash('danger', 'That payment cannot be voided.'); redirect('payments/index.php');
    }
    $db->prepare("UPDATE payments SET status='voided', voided_by=?, voided_at=NOW(), void_reason=? WHERE id=?")->execute([currentUser()['id'], $reason, $id]);
    $new = recalcBill($db, (int)$pay['bill_id']);
    $db->commit();
} catch (Throwable $e) { if ($db->inTransaction()) { $db->rollBack(); } throw $e; }

logAudit('Payment Voided', 'Payments', "Voided {$pay['receipt_number']} (" . peso($pay['amount']) . "). Reason: $reason");
flash('success', 'Payment ' . $pay['receipt_number'] . ' was voided. The bill balance is now ' . peso($new['balance']) . '.');
redirect('payments/index.php');
