<?php
/** SILONG - billing/view.php : bill details, its payments, printable statement. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('billing.view');
refreshOverdueBills();
$db = getDB();
$id = toId($_GET['id'] ?? '');
if (!$id) { invalidRequest('Bill id is missing or not a number'); }

$s = $db->prepare('SELECT b.*, t.tenant_code FROM bills b JOIN tenants t ON t.id = b.tenant_id WHERE b.id = ?');
$s->execute([$id]);
$bill = $s->fetch();
if (!$bill) { showErrorPage(404, 'Bill not found', 'That bill does not exist.'); }
$p = $db->prepare('SELECT p.*, u.full_name AS receiver FROM payments p JOIN users u ON u.id = p.received_by WHERE p.bill_id = ? ORDER BY p.payment_date, p.id');
$p->execute([$id]); $pays = $p->fetchAll();

$pageTitle = 'Bill #' . $bill['id']; $activeNav = 'billing';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head no-print"><h2>Bill #<?= (int)$bill['id'] ?> <?= statusBadge($bill['status']) ?></h2>
  <div class="actions"><?php if (can('payments.add') && (float)$bill['balance'] > 0): ?><a class="btn btn-primary" href="<?= e(baseUrl('payments/add.php?bill_id=' . $id)) ?>">Record Payment</a><?php endif; ?>
    <button class="btn btn-light" type="button" data-print><i class="fa-solid fa-print"></i> Print Statement</button>
    <a class="btn btn-light" href="<?= e(baseUrl('billing/index.php')) ?>">Back</a></div></div>

<div class="card">
  <div style="text-align:center;margin-bottom:1rem"><h2 style="margin:0">SILONG</h2><div class="muted">Billing Statement · <?= e(setting('boarding_house_name')) ?></div></div>
  <div class="kv">
    <div><span>Tenant</span><strong><?= e($bill['tenant_name']) ?> (<?= e($bill['tenant_code']) ?>)</strong></div>
    <div><span>Room</span><strong><?= e($bill['room_number'] ?? '—') ?></strong></div>
    <div><span>Billing period</span><strong><?= e(monthName((int)$bill['billing_month']) . ' ' . $bill['billing_year']) ?></strong></div>
    <div><span>Due date</span><strong><?= e(formatDate($bill['due_date'])) ?></strong></div>
    <div><span>Date created</span><strong><?= e(formatDate($bill['created_at'])) ?></strong></div>
    <div><span>Amount due</span><strong><?= e(peso($bill['amount_due'])) ?></strong></div>
    <div><span>Total paid</span><strong><?= e(peso($bill['amount_paid'])) ?></strong></div>
    <div><span>Remaining balance</span><strong style="color:<?= (float)$bill['balance'] > 0 ? 'var(--danger)' : 'var(--success)' ?>"><?= e(peso($bill['balance'])) ?></strong></div>
  </div>
  <h3 style="margin-top:1.5rem">Payments on this bill</h3>
  <?php if (!$pays): ?><div class="empty">No payments yet.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th>Reference</th><th>Received by</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($pays as $x): ?>
    <tr><td><?php if ($x['status'] === 'valid' && can('receipts.view')): ?><a href="<?= e(baseUrl('payments/receipt.php?id=' . (int)$x['id'])) ?>"><?= e($x['receipt_number']) ?></a><?php else: ?><?= e($x['receipt_number']) ?><?php endif; ?></td>
      <td><?= e(formatDate($x['payment_date'])) ?></td><td><?= e($x['payment_method']) ?></td><td><?= e($x['reference_number'] ?: '—') ?></td>
      <td><?= e($x['receiver']) ?></td><td class="num"><?= e(peso($x['amount'])) ?></td><td><?= statusBadge($x['status']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if (demoMode()): ?><div class="print-demo">DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.</div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
