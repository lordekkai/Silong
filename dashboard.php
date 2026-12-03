<?php
/** SILONG - dashboard.php : every number comes from real database queries. */
require_once __DIR__ . '/includes/bootstrap.php';
requirePermission('dashboard.view');
refreshOverdueBills();
$db = getDB();

$one = fn(string $sql) => $db->query($sql)->fetchColumn();
$stats = [
    'tenants'     => (int)$one('SELECT COUNT(*) FROM tenants WHERE is_deleted = 0'),
    'active'      => (int)$one("SELECT COUNT(*) FROM tenants WHERE is_deleted = 0 AND status = 'active'"),
    'rooms'       => (int)$one('SELECT COUNT(*) FROM rooms'),
    'occupied'    => (int)$one("SELECT COUNT(*) FROM rooms WHERE status IN ('occupied','full')"),
    'available'   => (int)$one("SELECT COUNT(*) FROM rooms WHERE status = 'available'"),
    'maintenance' => (int)$one("SELECT COUNT(*) FROM rooms WHERE status = 'maintenance'"),
    'expected'    => (float)$one("SELECT COALESCE(SUM(monthly_rent),0) FROM tenants WHERE is_deleted = 0 AND status = 'active'"),
    'collected'   => (float)$one("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'valid'"),
    'outstanding' => (float)$one('SELECT COALESCE(SUM(balance),0) FROM bills'),
];

// ---- chart data ----
$year = (int)date('Y');
$monthly = array_fill(1, 12, 0.0);
$st = $db->prepare("SELECT MONTH(payment_date) m, SUM(amount) s FROM payments WHERE status='valid' AND YEAR(payment_date) = ? GROUP BY m");
$st->execute([$year]);
foreach ($st as $r) { $monthly[(int)$r['m']] = (float)$r['s']; }

$annual = $db->query("SELECT YEAR(payment_date) y, SUM(amount) s FROM payments WHERE status='valid' GROUP BY y ORDER BY y")->fetchAll();

$roomStatus = ['full' => 0, 'occupied' => 0, 'available' => 0, 'maintenance' => 0];
foreach ($db->query('SELECT status, COUNT(*) c FROM rooms GROUP BY status') as $r) { $roomStatus[$r['status']] = (int)$r['c']; }

$billStatus = ['paid' => 0, 'partial' => 0, 'unpaid' => 0, 'overdue' => 0];
foreach ($db->query('SELECT status, COUNT(*) c FROM bills GROUP BY status') as $r) { $billStatus[$r['status']] = (int)$r['c']; }

$charts = [
    'monthly' => ['type' => 'bar', 'money' => true, 'labels' => array_map('monthName', range(1, 12)),
                  'datasets' => [['label' => "Collected $year", 'data' => array_values($monthly)]]],
    'annual'  => ['type' => 'bar', 'money' => true, 'labels' => array_map(fn($r) => (string)$r['y'], $annual),
                  'datasets' => [['label' => 'Income', 'data' => array_map(fn($r) => (float)$r['s'], $annual), 'color' => '#172554']]],
    'rooms'   => ['type' => 'doughnut', 'labels' => ['Full', 'Occupied', 'Available', 'Maintenance'],
                  'datasets' => [['label' => 'Rooms', 'data' => array_values($roomStatus), 'colors' => ['#DC2626', '#F59E0B', '#16A34A', '#64748B']]]],
    'bills'   => ['type' => 'doughnut', 'labels' => ['Paid', 'Partial', 'Unpaid', 'Overdue'],
                  'datasets' => [['label' => 'Bills', 'data' => array_values($billStatus), 'colors' => ['#16A34A', '#F59E0B', '#94A3B8', '#DC2626']]]],
];

// ---- lists ----
$recentPayments = $db->query("SELECT p.receipt_number, p.payment_date, p.amount, p.payment_method, b.tenant_name
    FROM payments p JOIN bills b ON b.id = p.bill_id WHERE p.status = 'valid' ORDER BY p.payment_date DESC, p.id DESC LIMIT 6")->fetchAll();
$recentTenants = $db->query("SELECT t.id, t.tenant_code, t.first_name, t.last_name, t.move_in_date, r.room_number
    FROM tenants t LEFT JOIN rooms r ON r.id = t.room_id WHERE t.is_deleted = 0 ORDER BY t.created_at DESC, t.id DESC LIMIT 5")->fetchAll();
$upcoming = $db->query("SELECT id, tenant_name, room_number, balance, due_date FROM bills
    WHERE balance > 0 AND due_date >= CURDATE() ORDER BY due_date, id LIMIT 6")->fetchAll();
$overdue = $db->query("SELECT id, tenant_name, room_number, balance, due_date FROM bills
    WHERE balance > 0 AND due_date < CURDATE() ORDER BY due_date, id LIMIT 6")->fetchAll();
$alerts = can('security.view')
    ? $db->query("SELECT id, alert_type, severity, description, status, detected_at FROM security_alerts
                  ORDER BY (status = 'open') DESC, detected_at DESC LIMIT 5")->fetchAll() : [];

$pageTitle  = 'Dashboard';
$activeNav  = 'dashboard';
$needCharts = true;
require __DIR__ . '/includes/header.php';

$cards = [
    ['Total Tenants',        $stats['tenants'],              'fa-users',           ''],
    ['Active Tenants',       $stats['active'],               'fa-user-check',      'green'],
    ['Total Rooms',          $stats['rooms'],                'fa-building',        'navy'],
    ['Occupied Rooms',       $stats['occupied'],             'fa-bed',             'amber'],
    ['Available Rooms',      $stats['available'],            'fa-door-open',       'green'],
    ['Expected Monthly Income', peso($stats['expected']),    'fa-calendar-check',  ''],
    ['Total Payments Collected', peso($stats['collected']),  'fa-peso-sign',       'green'],
    ['Outstanding Balances', peso($stats['outstanding']),    'fa-hourglass-half',  'red'],
];
?>
<div class="stat-grid">
  <?php foreach ($cards as [$label, $value, $icon, $color]): ?>
    <div class="stat"><div class="stat-icon <?= e($color) ?>"><i class="fa-solid <?= e($icon) ?>"></i></div>
      <div><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div></div>
  <?php endforeach; ?>
</div>
<p class="muted" style="margin-top:-.6rem"><?= (int)$stats['maintenance'] ?> room(s) under maintenance. Figures are calculated live from the database.</p>

<div class="grid-2">
  <div class="card chart-card"><h3>Monthly Payment Collection (<?= $year ?>)</h3>
    <div class="chart-box"><canvas data-chart="<?= e(json_encode($charts['monthly'])) ?>"></canvas></div></div>
  <div class="card chart-card"><h3>Annual Income Overview</h3>
    <div class="chart-box"><canvas data-chart="<?= e(json_encode($charts['annual'])) ?>"></canvas></div></div>
  <div class="card chart-card"><h3>Room Occupancy Statistics</h3>
    <div class="chart-box"><canvas data-chart="<?= e(json_encode($charts['rooms'])) ?>"></canvas></div></div>
  <div class="card chart-card"><h3>Paid vs Unpaid Bills</h3>
    <div class="chart-box"><canvas data-chart="<?= e(json_encode($charts['bills'])) ?>"></canvas></div></div>
</div>

<div class="grid-2">
  <div class="card"><h3>Recent Payment Transactions</h3>
    <?php if (!$recentPayments): ?><div class="empty">No payments yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Tenant</th><th>Date</th><th class="num">Amount</th></tr></thead><tbody>
    <?php foreach ($recentPayments as $p): ?>
      <tr><td><?= e($p['receipt_number']) ?></td><td><?= e($p['tenant_name']) ?></td><td><?= e(formatDate($p['payment_date'])) ?></td><td class="num"><?= e(peso($p['amount'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div>

  <div class="card"><h3>Recently Registered Tenants</h3>
    <?php if (!$recentTenants): ?><div class="empty">No tenants yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Name</th><th>Room</th><th>Move-in</th></tr></thead><tbody>
    <?php foreach ($recentTenants as $t): ?>
      <tr><td><?= e($t['tenant_code']) ?></td><td><a href="<?= e(baseUrl('tenants/view.php?id=' . (int)$t['id'])) ?>"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></a></td>
        <td><?= e($t['room_number'] ?? '—') ?></td><td><?= e(formatDate($t['move_in_date'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div>

  <div class="card"><h3>Upcoming Payment Due Dates</h3>
    <?php if (!$upcoming): ?><div class="empty">Nothing due soon.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Tenant</th><th>Room</th><th>Due</th><th class="num">Balance</th></tr></thead><tbody>
    <?php foreach ($upcoming as $b): ?>
      <tr><td><a href="<?= e(baseUrl('billing/view.php?id=' . (int)$b['id'])) ?>"><?= e($b['tenant_name']) ?></a></td><td><?= e($b['room_number'] ?? '—') ?></td>
        <td><?= e(formatDate($b['due_date'])) ?></td><td class="num"><?= e(peso($b['balance'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div>

  <div class="card"><h3>Overdue Payments</h3>
    <?php if (!$overdue): ?><div class="empty">No overdue payments.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Tenant</th><th>Room</th><th>Was due</th><th class="num">Balance</th></tr></thead><tbody>
    <?php foreach ($overdue as $b): ?>
      <tr><td><a href="<?= e(baseUrl('billing/view.php?id=' . (int)$b['id'])) ?>"><?= e($b['tenant_name']) ?></a></td><td><?= e($b['room_number'] ?? '—') ?></td>
        <td><?= e(formatDate($b['due_date'])) ?></td><td class="num"><?= e(peso($b['balance'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div>
</div>

<?php if (can('security.view')): ?>
<div class="card"><h3>Recent Security Alerts</h3>
  <?php if (!$alerts): ?><div class="empty">No security alerts.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Alert</th><th>Severity</th><th>Status</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($alerts as $a): ?>
    <tr><td><?= e(formatDateTime($a['detected_at'])) ?></td><td><?= e($a['alert_type']) ?></td><td><?= statusBadge($a['severity']) ?></td>
      <td><?= statusBadge($a['status']) ?></td><td><?= e($a['description']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p style="margin-top:.8rem"><a href="<?= e(baseUrl('security/alerts.php')) ?>">Manage alerts &rarr;</a></p>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
