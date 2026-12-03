<?php
/** SILONG - billing/index.php : all bills with search and filters. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('billing.view');
refreshOverdueBills();
$db = getDB();

$q = getStr('q'); $month = toId($_GET['month'] ?? ''); $year = toId($_GET['year'] ?? '');
$tenantId = toId($_GET['tenant'] ?? ''); $status = getStr('status');
$where = ['1=1']; $params = [];
if ($q !== '')  { $where[] = '(b.tenant_name LIKE ? OR b.room_number LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
if ($month >= 1 && $month <= 12) { $where[] = 'b.billing_month = ?'; $params[] = $month; }
if ($year)      { $where[] = 'b.billing_year = ?'; $params[] = $year; }
if ($tenantId)  { $where[] = 'b.tenant_id = ?'; $params[] = $tenantId; }
if (in_array($status, ['paid', 'partial', 'unpaid', 'overdue'], true)) { $where[] = 'b.status = ?'; $params[] = $status; }
$w = implode(' AND ', $where);

$cnt = $db->prepare("SELECT COUNT(*) FROM bills b WHERE $w"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 15);
$tot = $db->prepare("SELECT COALESCE(SUM(amount_due),0) d, COALESCE(SUM(amount_paid),0) p, COALESCE(SUM(balance),0) b FROM bills b WHERE $w");
$tot->execute($params); $totals = $tot->fetch();

$stmt = $db->prepare("SELECT b.* FROM bills b WHERE $w ORDER BY b.billing_year DESC, b.billing_month DESC, b.tenant_name LIMIT 15 OFFSET $offset");
$stmt->execute($params); $bills = $stmt->fetchAll();
$tenants = $db->query("SELECT id, first_name, last_name FROM tenants WHERE is_deleted = 0 ORDER BY last_name, first_name")->fetchAll();
$years = $db->query('SELECT DISTINCT billing_year FROM bills ORDER BY billing_year DESC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Billing'; $activeNav = 'billing';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Billing</h2>
  <?php if (can('billing.generate')): ?><a class="btn btn-primary" href="<?= e(baseUrl('billing/generate.php')) ?>"><i class="fa-solid fa-file-circle-plus"></i> Generate Monthly Bills</a><?php endif; ?></div>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Tenant or room"></div>
    <div class="field"><label for="month">Month</label><select id="month" name="month" data-autosubmit><option value="">All</option>
      <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>><?= e(monthName($m)) ?></option><?php endfor; ?></select></div>
    <div class="field"><label for="year">Year</label><select id="year" name="year" data-autosubmit><option value="">All</option>
      <?php foreach ($years as $y): ?><option <?= $year === (int)$y ? 'selected' : '' ?>><?= (int)$y ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="tenant">Tenant</label><select id="tenant" name="tenant" data-autosubmit><option value="">All</option>
      <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $tenantId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit><option value="">All</option>
      <?php foreach (['paid', 'partial', 'unpaid', 'overdue'] as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-light" type="submit">Search</button><a class="btn btn-light" href="index.php">Reset</a>
  </form>
  <?php if (!$bills): ?><div class="empty">No bills found.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Bill</th><th>Tenant</th><th>Room</th><th>Period</th><th>Due</th><th class="num">Amount</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($bills as $b): ?>
      <tr><td>#<?= (int)$b['id'] ?></td><td><?= e($b['tenant_name']) ?></td><td><?= e($b['room_number'] ?? '—') ?></td>
        <td><?= e(monthName((int)$b['billing_month']) . ' ' . $b['billing_year']) ?></td><td><?= e(formatDate($b['due_date'])) ?></td>
        <td class="num"><?= e(peso($b['amount_due'])) ?></td><td class="num"><?= e(peso($b['amount_paid'])) ?></td><td class="num"><?= e(peso($b['balance'])) ?></td>
        <td><?= statusBadge($b['status']) ?></td>
        <td><div class="row-actions"><a class="btn btn-light btn-sm" href="<?= e(baseUrl('billing/view.php?id=' . (int)$b['id'])) ?>">View</a>
          <?php if (can('payments.add') && (float)$b['balance'] > 0): ?><a class="btn btn-primary btn-sm" href="<?= e(baseUrl('payments/add.php?bill_id=' . (int)$b['id'])) ?>">Pay</a><?php endif; ?></div></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="5">Totals for this filter</td><td class="num"><?= e(peso($totals['d'])) ?></td><td class="num"><?= e(peso($totals['p'])) ?></td><td class="num"><?= e(peso($totals['b'])) ?></td><td colspan="2"></td></tr></tfoot>
  </table></div><?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
