<?php
/** SILONG - payments/history.php : payment history per tenant. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('payments.view');
refreshOverdueBills();
$db = getDB();
$tenantId = toId($_GET['tenant'] ?? '');
$tenants = $db->query('SELECT id, tenant_code, first_name, last_name FROM tenants WHERE is_deleted = 0 ORDER BY last_name, first_name')->fetchAll();

$tenant = null; $rows = []; $summary = null; $overview = [];
if ($tenantId) {
    $s = $db->prepare('SELECT * FROM tenants WHERE id = ? AND is_deleted = 0'); $s->execute([$tenantId]);
    $tenant = $s->fetch();
}
if ($tenant) {
    $st = $db->prepare("SELECT p.*, b.billing_month, b.billing_year, u.full_name AS receiver FROM payments p
        JOIN bills b ON b.id = p.bill_id JOIN users u ON u.id = p.received_by WHERE p.tenant_id = ? ORDER BY p.payment_date DESC, p.id DESC");
    $st->execute([$tenantId]); $rows = $st->fetchAll();
    $sm = $db->prepare("SELECT COALESCE(SUM(amount_due),0) due, COALESCE(SUM(amount_paid),0) paid, COALESCE(SUM(balance),0) bal FROM bills WHERE tenant_id = ?");
    $sm->execute([$tenantId]); $summary = $sm->fetch();
} else {
    $overview = $db->query("SELECT t.id, t.tenant_code, t.first_name, t.last_name,
        COALESCE((SELECT SUM(b.amount_due) FROM bills b WHERE b.tenant_id=t.id),0) due,
        COALESCE((SELECT SUM(b.amount_paid) FROM bills b WHERE b.tenant_id=t.id),0) paid,
        COALESCE((SELECT SUM(b.balance) FROM bills b WHERE b.tenant_id=t.id),0) bal,
        (SELECT MAX(p.payment_date) FROM payments p WHERE p.tenant_id=t.id AND p.status='valid') last_payment
        FROM tenants t WHERE t.is_deleted = 0 ORDER BY t.last_name, t.first_name")->fetchAll();
}
$pageTitle = 'Payment History'; $activeNav = 'history';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Payment History</h2></div>
<div class="card"><form class="filters" method="get">
  <div class="field"><label for="tenant">Tenant</label><select id="tenant" name="tenant" data-autosubmit><option value="">All tenants (overview)</option>
    <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $tenantId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['tenant_code'] . ' – ' . $t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select></div>
  <button class="btn btn-light" type="submit">Show</button></form>

<?php if ($tenant): ?>
  <div class="kv" style="margin-bottom:1.2rem">
    <div><span>Tenant</span><strong><?= e($tenant['first_name'] . ' ' . $tenant['last_name']) ?></strong></div>
    <div><span>Total billed</span><strong><?= e(peso($summary['due'])) ?></strong></div>
    <div><span>Total paid</span><strong><?= e(peso($summary['paid'])) ?></strong></div>
    <div><span>Outstanding</span><strong><?= e(peso($summary['bal'])) ?></strong></div></div>
  <?php if (!$rows): ?><div class="empty">No payments recorded for this tenant.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Period</th><th>Method</th><th>Reference</th><th>Received by</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['receipt_number']) ?></td><td><?= e(formatDate($r['payment_date'])) ?></td><td><?= e(monthName((int)$r['billing_month']) . ' ' . $r['billing_year']) ?></td>
      <td><?= e($r['payment_method']) ?></td><td><?= e($r['reference_number'] ?: '—') ?></td><td><?= e($r['receiver']) ?></td>
      <td class="num"><?= e(peso($r['amount'])) ?></td><td><?= statusBadge($r['status']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Tenant</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Balance</th><th>Last payment</th><th></th></tr></thead><tbody>
  <?php foreach ($overview as $o): ?>
    <tr><td><?= e($o['tenant_code'] . ' – ' . $o['first_name'] . ' ' . $o['last_name']) ?></td><td class="num"><?= e(peso($o['due'])) ?></td><td class="num"><?= e(peso($o['paid'])) ?></td>
      <td class="num"><?= e(peso($o['bal'])) ?></td><td><?= e(formatDate($o['last_payment'])) ?></td>
      <td><a class="btn btn-light btn-sm" href="?tenant=<?= (int)$o['id'] ?>">History</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php endif; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
