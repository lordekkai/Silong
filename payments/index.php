<?php
/** SILONG - payments/index.php : payment list, filters, total collections. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('payments.view');
require_once __DIR__ . '/PaymentLib.php';
$db = getDB();

$q = getStr('q'); $method = getStr('method'); $status = getStr('status'); $tenantId = toId($_GET['tenant'] ?? '');
$from = getStr('from'); $to = getStr('to');
$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(b.tenant_name LIKE ? OR p.receipt_number LIKE ? OR p.reference_number LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (in_array($method, PAYMENT_METHODS, true)) { $where[] = 'p.payment_method = ?'; $params[] = $method; }
if (in_array($status, ['valid', 'voided'], true)) { $where[] = 'p.status = ?'; $params[] = $status; }
if ($tenantId) { $where[] = 'p.tenant_id = ?'; $params[] = $tenantId; }
if ($from !== '' && isValidDate($from)) { $where[] = 'p.payment_date >= ?'; $params[] = $from; } else { $from = ''; }
if ($to !== '' && isValidDate($to))     { $where[] = 'p.payment_date <= ?'; $params[] = $to; }     else { $to = ''; }
$w = implode(' AND ', $where);

$base = "FROM payments p JOIN bills b ON b.id = p.bill_id JOIN users u ON u.id = p.received_by WHERE $w";
$cnt = $db->prepare("SELECT COUNT(*) $base"); $cnt->execute($params);
[$page, $pages, $offset] = paginate((int)$cnt->fetchColumn(), 15);
$sum = $db->prepare("SELECT COALESCE(SUM(CASE WHEN p.status='valid' THEN p.amount END),0) $base"); $sum->execute($params);
$collections = (float)$sum->fetchColumn();

$stmt = $db->prepare("SELECT p.*, b.tenant_name, b.room_number, b.billing_month, b.billing_year, u.full_name AS receiver $base
                      ORDER BY p.payment_date DESC, p.id DESC LIMIT 15 OFFSET $offset");
$stmt->execute($params); $rows = $stmt->fetchAll();
$tenants = $db->query('SELECT id, first_name, last_name FROM tenants WHERE is_deleted = 0 ORDER BY last_name, first_name')->fetchAll();

$pageTitle = 'Payments'; $activeNav = 'payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2>Payments</h2>
  <?php if (can('payments.add')): ?><a class="btn btn-primary" href="<?= e(baseUrl('payments/add.php')) ?>"><i class="fa-solid fa-plus"></i> Record Payment</a><?php endif; ?></div>
<div class="stat-grid" style="margin-bottom:1rem"><div class="stat"><div class="stat-icon green"><i class="fa-solid fa-peso-sign"></i></div>
  <div><span>Total collections (this filter, valid payments)</span><strong><?= e(peso($collections)) ?></strong></div></div></div>
<style>.stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem}.stat{background:#fff;border:1px solid var(--border);border-radius:12px;padding:1rem 1.2rem;display:flex;gap:.9rem;align-items:center}.stat-icon{width:44px;height:44px;border-radius:11px;display:grid;place-items:center;color:#fff;background:var(--success)}.stat span{display:block;font-size:.78rem;color:var(--muted)}.stat strong{font-size:1.4rem;color:var(--primary)}</style>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Tenant, receipt or reference"></div>
    <div class="field"><label for="tenant">Tenant</label><select id="tenant" name="tenant" data-autosubmit><option value="">All</option>
      <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $tenantId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['last_name'] . ', ' . $t['first_name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="method">Method</label><select id="method" name="method" data-autosubmit><option value="">All</option>
      <?php foreach (PAYMENT_METHODS as $m): ?><option <?= $method === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status" data-autosubmit><option value="">All</option>
      <option value="valid" <?= $status === 'valid' ? 'selected' : '' ?>>Valid</option><option value="voided" <?= $status === 'voided' ? 'selected' : '' ?>>Voided</option></select></div>
    <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <button class="btn btn-light" type="submit">Filter</button><a class="btn btn-light" href="index.php">Reset</a>
  </form>
  <?php if (!$rows): ?><div class="empty">No payments found.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Receipt</th><th>Date</th><th>Tenant</th><th>Period</th><th>Method / Ref</th><th>Received by</th><th class="num">Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['receipt_number']) ?></td><td><?= e(formatDate($r['payment_date'])) ?></td>
        <td><?= e($r['tenant_name']) ?><br><small>Room <?= e($r['room_number'] ?? '—') ?></small></td>
        <td><?= e(monthName((int)$r['billing_month']) . ' ' . $r['billing_year']) ?></td>
        <td><?= e($r['payment_method']) ?><br><small><?= e($r['reference_number'] ?: '') ?></small></td><td><?= e($r['receiver']) ?></td>
        <td class="num"><?= e(peso($r['amount'])) ?></td><td><?= statusBadge($r['status']) ?></td>
        <td><div class="row-actions">
          <?php if ($r['status'] === 'valid' && can('receipts.view')): ?><a class="btn btn-light btn-sm" href="<?= e(baseUrl('payments/receipt.php?id=' . (int)$r['id'])) ?>">Receipt</a><?php endif; ?>
          <?php if ($r['status'] === 'valid' && can('payments.edit')): ?><a class="btn btn-light btn-sm" href="<?= e(baseUrl('payments/edit.php?id=' . (int)$r['id'])) ?>">Edit</a><?php endif; ?>
          <?php if ($r['status'] === 'valid' && can('payments.void')): ?>
            <button class="btn btn-danger btn-sm" type="button" data-open="voidModal" data-fill="<?= e(json_encode(['id' => (int)$r['id'], 'receipt' => $r['receipt_number']])) ?>">Void</button><?php endif; ?>
          <?php if ($r['status'] === 'voided'): ?><small title="<?= e($r['void_reason']) ?>">Voided: <?= e($r['void_reason']) ?></small><?php endif; ?>
        </div></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= pagerHtml($page, $pages) ?><?php endif; ?>
</div>

<?php if (can('payments.void')): ?>
<div class="modal" id="voidModal" hidden><div class="modal-box modal-sm">
  <form method="post" action="<?= e(baseUrl('payments/void.php')) ?>" class="js-validate" novalidate>
    <?= csrfField() ?><input type="hidden" name="id" value="">
    <div class="modal-head"><h3>Void payment <span data-fill-text="receipt"></span></h3><button type="button" class="modal-close" data-close>&times;</button></div>
    <div class="modal-body"><p class="muted">The payment stays in the records as <strong>voided</strong> and the bill balance is restored.</p>
      <div class="field"><label for="void_reason">Reason <span class="req">*</span></label><input type="text" id="void_reason" name="reason" maxlength="255" minlength="3" required></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-danger">Void payment</button></div>
  </form></div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
