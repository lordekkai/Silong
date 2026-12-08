<?php
/** SILONG - portal/bills.php : the tenant's own bills only (tenant comes from the account, never from the URL). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal.php';
$t = requirePortalTenant();
refreshOverdueBills();
$db = getDB(); $tid = (int)$t['id'];

$year = toId($_GET['year'] ?? ''); $status = getStr('status');
$where = ['tenant_id = ?']; $params = [$tid];
if ($year) { $where[] = 'billing_year = ?'; $params[] = $year; }
if (in_array($status, ['paid', 'partial', 'unpaid', 'overdue'], true)) { $where[] = 'status = ?'; $params[] = $status; }
$w = implode(' AND ', $where);
$st = $db->prepare("SELECT * FROM bills WHERE $w ORDER BY billing_year DESC, billing_month DESC"); $st->execute($params); $bills = $st->fetchAll();
$sum = $db->prepare("SELECT COALESCE(SUM(amount_due),0) d, COALESCE(SUM(amount_paid),0) p, COALESCE(SUM(balance),0) b FROM bills WHERE $w"); $sum->execute($params); $tot = $sum->fetch();
$y = $db->prepare('SELECT DISTINCT billing_year FROM bills WHERE tenant_id = ? ORDER BY billing_year DESC'); $y->execute([$tid]); $years = $y->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'My Bills'; $activeNav = 'bills';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>My Bills</h2><button class="btn btn-light no-print" type="button" data-print><i class="fa-solid fa-print"></i> Print</button></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="year">Year</label><select id="year" name="year" data-autosubmit><option value="">All</option>
      <?php foreach ($years as $yy): ?><option <?= $year === (int)$yy ? 'selected' : '' ?>><?= (int)$yy ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit><option value="">All</option>
      <?php foreach (['paid', 'partial', 'unpaid', 'overdue'] as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <a class="btn btn-light" href="bills.php">Reset</a></form>
  <?php if (!$bills): ?><div class="empty">No bills found.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Period</th><th>Room</th><th>Due date</th><th class="num">Amount</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($bills as $b): ?><tr><td><?= e(monthName((int)$b['billing_month']) . ' ' . $b['billing_year']) ?></td><td><?= e($b['room_number'] ?? '—') ?></td><td><?= e(formatDate($b['due_date'])) ?></td>
    <td class="num"><?= e(peso($b['amount_due'])) ?></td><td class="num"><?= e(peso($b['amount_paid'])) ?></td><td class="num"><?= e(peso($b['balance'])) ?></td><td><?= statusBadge($b['status']) ?></td></tr><?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="3">Totals</td><td class="num"><?= e(peso($tot['d'])) ?></td><td class="num"><?= e(peso($tot['p'])) ?></td><td class="num"><?= e(peso($tot['b'])) ?></td><td></td></tr></tfoot></table></div><?php endif; ?>
  <?php if (demoMode()): ?><div class="print-demo">DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.</div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
