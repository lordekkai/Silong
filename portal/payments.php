<?php
/** SILONG - portal/payments.php : the tenant's own payment history and receipts only. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal.php';
$t = requirePortalTenant();
$db = getDB(); $tid = (int)$t['id'];

$st = $db->prepare("SELECT p.id, p.receipt_number, p.payment_date, p.amount, p.payment_method, p.reference_number, p.status, b.billing_month, b.billing_year
                    FROM payments p JOIN bills b ON b.id = p.bill_id WHERE p.tenant_id = ? ORDER BY p.payment_date DESC, p.id DESC");
$st->execute([$tid]); $rows = $st->fetchAll();
$total = array_sum(array_map(fn($r) => $r['status'] === 'valid' ? (float)$r['amount'] : 0, $rows));

$pageTitle = 'My Payments'; $activeNav = 'payments'; $needStats = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>My Payments</h2></div>
<div class="stat-grid"><div class="stat"><div class="stat-icon green"><i class="fa-solid fa-peso-sign"></i></div><div><span>Total paid</span><strong><?= e(peso($total)) ?></strong></div></div></div>
<div class="card">
  <?php if (!$rows): ?><div class="empty">No payments recorded yet.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>For</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><?php if ($r['status'] === 'valid'): ?><a href="receipt.php?id=<?= (int)$r['id'] ?>"><?= e($r['receipt_number']) ?></a><?php else: ?><?= e($r['receipt_number']) ?><?php endif; ?></td>
    <td><?= e(formatDate($r['payment_date'])) ?></td><td><?= e(monthName((int)$r['billing_month']) . ' ' . $r['billing_year']) ?></td><td><?= e($r['payment_method']) ?></td>
    <td><?= e($r['reference_number'] ?: '—') ?></td><td class="num"><?= e(peso($r['amount'])) ?></td><td><?= statusBadge($r['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
