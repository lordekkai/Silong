<?php
/** SILONG - reports/index.php : 8 reports with filters, print and CSV export. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('reports.view');
refreshOverdueBills();
$db = getDB();

$REPORTS = [
    'monthly_income'     => 'Monthly Income Report',
    'annual_income'      => 'Annual Income Report',
    'tenant_info'        => 'Tenant Information Report',
    'room_occupancy'     => 'Room Occupancy Report',
    'unpaid_bills'       => 'Unpaid Bills Report',
    'overdue'            => 'Overdue Payments Report',
    'payment_history'    => 'Payment History Report',
    'staff_transactions' => 'Staff Transaction Report',
];
// Staff may open only some reports. The check is on the server, not just in the menu.
$allowed = can('users.manage') ? array_keys($REPORTS) : STAFF_REPORTS;
$key = getStr('report') !== '' ? getStr('report') : $allowed[0];
if (!isset($REPORTS[$key])) { invalidRequest('Unknown report requested'); }
if (!in_array($key, $allowed, true)) { denyAccess('reports.' . $key); }

// ---- filters (all validated) ----
$month = toId($_GET['month'] ?? '') ?: (int)date('n'); if ($month > 12) { $month = (int)date('n'); }
$year  = toId($_GET['year'] ?? '') ?: (int)date('Y'); if ($year < 2000 || $year > 2100) { $year = (int)date('Y'); }
$from = getStr('from'); $to = getStr('to'); $tenantId = toId($_GET['tenant'] ?? ''); $userId = toId($_GET['user'] ?? '');
$status = getStr('status');
if (!isValidDate($from)) { $from = ''; }
if (!isValidDate($to))   { $to = ''; }

$cols = []; $rows = []; $summary = []; $money = [];
switch ($key) {
    case 'monthly_income':
        $cols = ['Date', 'Receipt', 'Tenant', 'Room', 'Method', 'Reference', 'Received by', 'Amount']; $money = [7];
        $st = $db->prepare("SELECT p.payment_date, p.receipt_number, b.tenant_name, b.room_number, p.payment_method, p.reference_number, u.full_name, p.amount
            FROM payments p JOIN bills b ON b.id=p.bill_id JOIN users u ON u.id=p.received_by
            WHERE p.status='valid' AND MONTH(p.payment_date)=? AND YEAR(p.payment_date)=? ORDER BY p.payment_date, p.id");
        $st->execute([$month, $year]); $rows = $st->fetchAll(PDO::FETCH_NUM);
        $by = $db->prepare("SELECT payment_method, SUM(amount) FROM payments WHERE status='valid' AND MONTH(payment_date)=? AND YEAR(payment_date)=? GROUP BY payment_method");
        $by->execute([$month, $year]);
        foreach ($by->fetchAll(PDO::FETCH_NUM) as [$m, $s]) { $summary["Collected by $m"] = peso($s); }
        $subtitle = monthName($month) . ' ' . $year;
        break;
    case 'annual_income':
        $cols = ['Month', 'Billed', 'Collected', 'Outstanding (bills of the month)']; $money = [1, 2, 3];
        $billed = $db->prepare('SELECT billing_month, SUM(amount_due), SUM(balance) FROM bills WHERE billing_year=? GROUP BY billing_month');
        $billed->execute([$year]); $bm = [];
        foreach ($billed->fetchAll(PDO::FETCH_NUM) as [$m, $d, $b]) { $bm[(int)$m] = [(float)$d, (float)$b]; }
        $coll = $db->prepare("SELECT MONTH(payment_date), SUM(amount) FROM payments WHERE status='valid' AND YEAR(payment_date)=? GROUP BY MONTH(payment_date)");
        $coll->execute([$year]); $cm = [];
        foreach ($coll->fetchAll(PDO::FETCH_NUM) as [$m, $s]) { $cm[(int)$m] = (float)$s; }
        for ($m = 1; $m <= 12; $m++) { $rows[] = [monthName($m), $bm[$m][0] ?? 0, $cm[$m] ?? 0, $bm[$m][1] ?? 0]; }
        $subtitle = (string)$year;
        break;
    case 'tenant_info':
        $cols = ['Tenant ID', 'Name', 'Gender', 'Contact', 'Room', 'Move-in', 'Monthly rent', 'Deposit', 'Status']; $money = [6, 7];
        $w = ['t.is_deleted = 0']; $pr = [];
        if (in_array($status, ['active', 'inactive', 'moved_out'], true)) { $w[] = 't.status = ?'; $pr[] = $status; }
        if ($tenantId) { $w[] = 't.id = ?'; $pr[] = $tenantId; }
        $st = $db->prepare("SELECT t.tenant_code, CONCAT_WS(' ', t.first_name, t.last_name), t.gender, t.contact_number, r.room_number, t.move_in_date, t.monthly_rent, t.security_deposit, t.status
            FROM tenants t LEFT JOIN rooms r ON r.id=t.room_id WHERE " . implode(' AND ', $w) . ' ORDER BY t.last_name');
        $st->execute($pr); $rows = $st->fetchAll(PDO::FETCH_NUM);
        $subtitle = 'All tenants' . ($status ? " · status: $status" : '');
        break;
    case 'room_occupancy':
        $cols = ['Room', 'Type', 'Rate', 'Capacity', 'Occupants', 'Free slots', 'Status', 'Tenants\' rent total']; $money = [2, 7];
        $rows = $db->query("SELECT r.room_number, r.room_type, r.monthly_rate, r.capacity,
              (SELECT COUNT(*) FROM tenants t WHERE t.room_id=r.id AND t.status='active' AND t.is_deleted=0) occ, 0, r.status,
              (SELECT COALESCE(SUM(t.monthly_rent),0) FROM tenants t WHERE t.room_id=r.id AND t.status='active' AND t.is_deleted=0)
              FROM rooms r ORDER BY r.room_number")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as &$r) { $r[5] = $r[6] === 'maintenance' ? 0 : max(0, (int)$r[3] - (int)$r[4]); } unset($r);
        $subtitle = 'Current occupancy';
        break;
    case 'unpaid_bills':
    case 'overdue':
        $cols = ['Bill', 'Tenant', 'Room', 'Period', 'Due date', 'Amount', 'Paid', 'Balance', 'Status']; $money = [5, 6, 7];
        $w = ['b.balance > 0']; $pr = [];
        if ($key === 'overdue') { $w[] = 'b.due_date < CURDATE()'; $cols[] = 'Days overdue'; }
        elseif (in_array($status, ['unpaid', 'partial', 'overdue'], true)) { $w[] = 'b.status = ?'; $pr[] = $status; }
        if ($tenantId) { $w[] = 'b.tenant_id = ?'; $pr[] = $tenantId; }
        if ($from !== '') { $w[] = 'b.due_date >= ?'; $pr[] = $from; }
        if ($to !== '')   { $w[] = 'b.due_date <= ?'; $pr[] = $to; }
        $st = $db->prepare("SELECT b.id, b.tenant_name, b.room_number, CONCAT(b.billing_year,'-',LPAD(b.billing_month,2,'0')), b.due_date, b.amount_due, b.amount_paid, b.balance, b.status,
              DATEDIFF(CURDATE(), b.due_date) FROM bills b WHERE " . implode(' AND ', $w) . ' ORDER BY b.due_date, b.tenant_name');
        $st->execute($pr); $rows = $st->fetchAll(PDO::FETCH_NUM);
        if ($key !== 'overdue') { foreach ($rows as &$r) { array_pop($r); } unset($r); }
        $subtitle = 'As of ' . date('M j, Y');
        break;
    case 'payment_history':
        $cols = ['Date', 'Receipt', 'Tenant', 'Period', 'Method', 'Reference', 'Received by', 'Amount', 'Status']; $money = [7];
        $w = ['1=1']; $pr = [];
        if ($from !== '') { $w[] = 'p.payment_date >= ?'; $pr[] = $from; }
        if ($to !== '')   { $w[] = 'p.payment_date <= ?'; $pr[] = $to; }
        if ($tenantId)    { $w[] = 'p.tenant_id = ?'; $pr[] = $tenantId; }
        if (in_array($status, ['valid', 'voided'], true)) { $w[] = 'p.status = ?'; $pr[] = $status; }
        $st = $db->prepare("SELECT p.payment_date, p.receipt_number, b.tenant_name, CONCAT(b.billing_year,'-',LPAD(b.billing_month,2,'0')), p.payment_method, p.reference_number, u.full_name, p.amount, p.status
            FROM payments p JOIN bills b ON b.id=p.bill_id JOIN users u ON u.id=p.received_by WHERE " . implode(' AND ', $w) . ' ORDER BY p.payment_date DESC, p.id DESC');
        $st->execute($pr); $rows = $st->fetchAll(PDO::FETCH_NUM);
        $subtitle = ($from ?: 'start') . ' to ' . ($to ?: 'today');
        break;
    case 'staff_transactions':
        $cols = ['Staff', 'Date', 'Receipt', 'Tenant', 'Method', 'Amount', 'Status']; $money = [5];
        $w = ['1=1']; $pr = [];
        if ($from !== '') { $w[] = 'p.payment_date >= ?'; $pr[] = $from; }
        if ($to !== '')   { $w[] = 'p.payment_date <= ?'; $pr[] = $to; }
        if ($userId)      { $w[] = 'p.received_by = ?'; $pr[] = $userId; }
        $st = $db->prepare("SELECT u.full_name, p.payment_date, p.receipt_number, b.tenant_name, p.payment_method, p.amount, p.status
            FROM payments p JOIN bills b ON b.id=p.bill_id JOIN users u ON u.id=p.received_by WHERE " . implode(' AND ', $w) . ' ORDER BY u.full_name, p.payment_date, p.id');
        $st->execute($pr); $rows = $st->fetchAll(PDO::FETCH_NUM);
        $per = [];
        foreach ($rows as $r) { if ($r[6] === 'valid') { $per[$r[0]] = ($per[$r[0]] ?? 0) + (float)$r[5]; } }
        foreach ($per as $n => $s) { $summary["Collected by $n"] = peso($s); }
        $subtitle = ($from ?: 'start') . ' to ' . ($to ?: 'today');
        break;
}
// Totals row for every money column
$totals = [];
foreach ($money as $i) { $totals[$i] = array_sum(array_map(fn($r) => in_array($key, ['payment_history', 'staff_transactions'], true) && end($r) === 'voided' ? 0 : (float)$r[$i], $rows)); }
if ($key === 'room_occupancy') { unset($totals[2]); }    // a total of room rates is meaningless
if ($key === 'tenant_info') { $totals = []; }

// ---- CSV export ----
if (getStr('export') === 'csv') {
    logAudit('Report Exported', 'Reports', $REPORTS[$key] . ' exported to CSV (' . count($rows) . ' rows)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="silong_' . $key . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");                                           // UTF-8 BOM for Excel
    fputcsv($out, ['SILONG - ' . $REPORTS[$key] . ' (' . $subtitle . ')']);
    if (demoMode()) { fputcsv($out, ['DEMO MODE - fictional data for academic demonstration only']); }
    fputcsv($out, $cols);
    foreach ($rows as $r) { fputcsv($out, array_map('csvCell', $r)); }
    if ($totals) { $t = array_fill(0, count($cols), ''); $t[0] = 'TOTAL'; foreach ($totals as $i => $v) { $t[$i] = number_format($v, 2, '.', ''); } fputcsv($out, $t); }
    fclose($out);
    exit;
}

$tenants = $db->query('SELECT id, first_name, last_name FROM tenants WHERE is_deleted = 0 ORDER BY last_name, first_name')->fetchAll();
$users = can('users.manage') ? $db->query('SELECT id, full_name FROM users ORDER BY full_name')->fetchAll() : [];
$show = [   // which filters each report uses
    'monthly_income' => ['month', 'year'], 'annual_income' => ['year'], 'tenant_info' => ['tenant', 'tstatus'],
    'room_occupancy' => [], 'unpaid_bills' => ['tenant', 'bstatus', 'range'], 'overdue' => ['tenant', 'range'],
    'payment_history' => ['tenant', 'pstatus', 'range'], 'staff_transactions' => ['user', 'range'],
][$key];

$pageTitle = 'Reports'; $activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head no-print"><h2>Reports</h2>
  <div class="actions"><button class="btn btn-light" type="button" data-print><i class="fa-solid fa-print"></i> Print</button>
    <a class="btn btn-primary" href="?<?= e(qs(['export' => 'csv', 'report' => $key])) ?>"><i class="fa-solid fa-file-csv"></i> Export CSV</a></div></div>
<div class="card no-print">
  <form class="filters" method="get">
    <div class="field"><label for="report">Report</label><select id="report" name="report" data-autosubmit>
      <?php foreach ($allowed as $k): ?><option value="<?= e($k) ?>" <?= $k === $key ? 'selected' : '' ?>><?= e($REPORTS[$k]) ?></option><?php endforeach; ?></select></div>
    <?php if (in_array('month', $show, true)): ?><div class="field"><label for="month">Month</label><select id="month" name="month">
      <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= e(monthName($m)) ?></option><?php endfor; ?></select></div><?php endif; ?>
    <?php if (in_array('year', $show, true)): ?><div class="field"><label for="year">Year</label><input type="number" id="year" name="year" min="2000" max="2100" value="<?= $year ?>"></div><?php endif; ?>
    <?php if (in_array('range', $show, true)): ?>
      <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
      <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div><?php endif; ?>
    <?php if (array_intersect(['tenant'], $show)): ?><div class="field"><label for="tenant">Tenant</label><select id="tenant" name="tenant"><option value="">All</option>
      <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $tenantId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?php if (in_array('user', $show, true)): ?><div class="field"><label for="user">Staff</label><select id="user" name="user"><option value="">All</option>
      <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $userId === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?php
      $opts = ['tstatus' => ['active', 'inactive', 'moved_out'], 'bstatus' => ['unpaid', 'partial', 'overdue'], 'pstatus' => ['valid', 'voided']];
      foreach ($opts as $flag => $list): if (in_array($flag, $show, true)): ?>
      <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">All</option>
        <?php foreach ($list as $o): ?><option value="<?= e($o) ?>" <?= $status === $o ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $o))) ?></option><?php endforeach; ?></select></div>
    <?php endif; endforeach; ?>
    <button class="btn btn-primary" type="submit">Apply</button>
  </form>
</div>

<div class="card">
  <div style="text-align:center;margin-bottom:1rem"><h2 style="margin:0">SILONG – <?= e($REPORTS[$key]) ?></h2>
    <div class="muted"><?= e($subtitle) ?> · Generated <?= e(date('M j, Y g:i A')) ?> by <?= e(currentUser()['full_name']) ?></div></div>
  <?php if ($summary): ?><div class="kv" style="margin-bottom:1rem"><?php foreach ($summary as $l => $v): ?><div><span><?= e($l) ?></span><strong><?= e($v) ?></strong></div><?php endforeach; ?></div><?php endif; ?>
  <?php if (!$rows): ?><div class="empty">No records match these filters.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr>
    <?php foreach ($cols as $i => $c): ?><th class="<?= in_array($i, $money, true) ? 'num' : '' ?>"><?= e($c) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <?php foreach ($r as $i => $v): ?>
        <?php if (in_array($i, $money, true)): ?><td class="num"><?= e(peso($v)) ?></td>
        <?php elseif (in_array($v, ['active','inactive','moved_out','paid','partial','unpaid','overdue','valid','voided','available','occupied','full','maintenance'], true)): ?><td><?= statusBadge($v) ?></td>
        <?php elseif (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)): ?><td><?= e(formatDate($v)) ?></td>
        <?php else: ?><td><?= e($v === null ? '—' : $v) ?></td><?php endif; ?>
      <?php endforeach; ?></tr><?php endforeach; ?></tbody>
    <?php if ($totals): ?><tfoot><tr><?php foreach ($cols as $i => $c): ?><td class="<?= isset($totals[$i]) ? 'num' : '' ?>"><?= $i === 0 ? 'TOTAL' : (isset($totals[$i]) ? e(peso($totals[$i])) : '') ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
  </table></div><?php endif; ?>
  <?php if (demoMode()): ?><div class="print-demo">DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.</div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
