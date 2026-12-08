<?php
/** SILONG - portal/index.php : Tenant Portal home (own information, balance and latest bills/payments). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal.php';
$t = requirePortalTenant();
refreshOverdueBills();
$db = getDB(); $tid = (int)$t['id'];

$q = $db->prepare('SELECT COALESCE(SUM(balance),0) FROM bills WHERE tenant_id = ?'); $q->execute([$tid]); $balance = (float)$q->fetchColumn();
$q = $db->prepare("SELECT COUNT(*) FROM bills WHERE tenant_id = ? AND status = 'overdue'"); $q->execute([$tid]); $overdue = (int)$q->fetchColumn();
$q = $db->prepare('SELECT due_date, balance FROM bills WHERE tenant_id = ? AND balance > 0 ORDER BY due_date LIMIT 1'); $q->execute([$tid]); $next = $q->fetch();
$q = $db->prepare('SELECT * FROM bills WHERE tenant_id = ? ORDER BY billing_year DESC, billing_month DESC LIMIT 6'); $q->execute([$tid]); $bills = $q->fetchAll();
$q = $db->prepare("SELECT p.id, p.receipt_number, p.payment_date, p.amount, p.payment_method, b.billing_month, b.billing_year
                   FROM payments p JOIN bills b ON b.id = p.bill_id WHERE p.tenant_id = ? AND p.status = 'valid' ORDER BY p.payment_date DESC, p.id DESC LIMIT 5");
$q->execute([$tid]); $pays = $q->fetchAll();
$name = trim($t['first_name'] . ' ' . $t['last_name']);

$pageTitle = 'My Account'; $activeNav = 'portal'; $needStats = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Welcome, <?= e($t['first_name']) ?></h2><span class="muted">Tenant Portal · you can only see your own records</span></div>

<div class="stat-grid">
  <div class="stat"><div class="stat-icon navy"><i class="fa-solid fa-door-open"></i></div><div><span>My room</span><strong><?= e($t['room_number'] ? $t['room_number'] . ' (' . $t['room_type'] . ')' : 'Not assigned') ?></strong></div></div>
  <div class="stat"><div class="stat-icon"><i class="fa-solid fa-calendar-check"></i></div><div><span>Monthly rent</span><strong><?= e(peso($t['monthly_rent'])) ?></strong></div></div>
  <div class="stat"><div class="stat-icon <?= $balance > 0 ? 'red' : 'green' ?>"><i class="fa-solid fa-hourglass-half"></i></div><div><span>Outstanding balance</span><strong><?= e(peso($balance)) ?></strong></div></div>
  <div class="stat"><div class="stat-icon amber"><i class="fa-solid fa-clock"></i></div><div><span>Next due date</span><strong><?= $next ? e(formatDate($next['due_date'])) : 'All paid' ?></strong></div></div>
</div>
<?php if ($overdue > 0): ?><div class="alert alert-danger">You have <strong><?= $overdue ?></strong> overdue bill(s). Please settle them with the owner or staff.</div><?php endif; ?>

<div class="card"><h3>My details</h3><div class="kv">
  <div><span>Tenant ID</span><strong><?= e($t['tenant_code']) ?></strong></div>
  <div><span>Name</span><strong><?= e($name) ?></strong></div>
  <div><span>Contact number</span><strong><?= e($t['contact_number']) ?></strong></div>
  <div><span>Move-in date</span><strong><?= e(formatDate($t['move_in_date'])) ?></strong></div>
  <div><span>Security deposit</span><strong><?= e(peso($t['security_deposit'])) ?></strong></div>
  <div><span>Status</span><strong><?= statusBadge($t['status']) ?></strong></div></div>
  <p class="muted" style="margin-top:.8rem">To correct your details, please ask the owner or staff.</p></div>

<div class="grid-2">
  <div class="card"><h3>My latest bills</h3>
    <?php if (!$bills): ?><div class="empty">No bills yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Period</th><th>Due</th><th class="num">Balance</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($bills as $b): ?><tr><td><?= e(monthName((int)$b['billing_month']) . ' ' . $b['billing_year']) ?></td><td><?= e(formatDate($b['due_date'])) ?></td>
      <td class="num"><?= e(peso($b['balance'])) ?></td><td><?= statusBadge($b['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p style="margin-top:.7rem"><a href="bills.php">See all my bills &rarr;</a></p></div>
  <div class="card"><h3>My latest payments</h3>
    <?php if (!$pays): ?><div class="empty">No payments yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th class="num">Amount</th></tr></thead><tbody>
    <?php foreach ($pays as $p): ?><tr><td><a href="receipt.php?id=<?= (int)$p['id'] ?>"><?= e($p['receipt_number']) ?></a></td><td><?= e(formatDate($p['payment_date'])) ?></td><td class="num"><?= e(peso($p['amount'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p style="margin-top:.7rem"><a href="payments.php">See all my payments &rarr;</a></p></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
