<?php
/** SILONG - tenants/view.php : details, rental info, balance, bills and payment history. */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('tenants.view');
$db = getDB();
$id = toId($_GET['id'] ?? '');
if (!$id) { invalidRequest('Tenant id is missing or not a number'); }

$s = $db->prepare('SELECT t.*, r.room_number, r.room_type FROM tenants t LEFT JOIN rooms r ON r.id = t.room_id WHERE t.id = ? AND t.is_deleted = 0');
$s->execute([$id]);
$t = $s->fetch();
if (!$t) { showErrorPage(404, 'Tenant not found', 'That tenant does not exist.'); }
refreshOverdueBills();

// Decrypt the emergency number only for authorized users (Security Feature 06).
$emergency = 'Not on file';
if ($t['emergency_contact_enc'] !== null) {
    $plain = decryptData(['ciphertext' => $t['emergency_contact_enc'], 'iv' => $t['emergency_contact_iv'], 'tag' => $t['emergency_contact_tag']]);
    if ($plain === null) {
        $emergency = 'Unavailable (wrong key or data was altered)';
    } elseif (can('tenants.edit')) {                      // administrators see the full number
        $emergency = $plain;
        logAudit('Sensitive Data Viewed', 'Tenants', "Decrypted emergency contact of {$t['tenant_code']}");
    } else {                                              // staff see it masked
        $emergency = str_repeat('•', max(0, strlen($plain) - 4)) . substr($plain, -4);
    }
}

$bills = $db->prepare('SELECT * FROM bills WHERE tenant_id = ? ORDER BY billing_year DESC, billing_month DESC');
$bills->execute([$id]); $bills = $bills->fetchAll();
$pays = $db->prepare('SELECT p.*, b.billing_month, b.billing_year FROM payments p JOIN bills b ON b.id = p.bill_id
                      WHERE p.tenant_id = ? ORDER BY p.payment_date DESC, p.id DESC');
$pays->execute([$id]); $pays = $pays->fetchAll();
$balance = array_sum(array_map(fn($b) => (float)$b['balance'], $bills));
$name = trim($t['first_name'] . ' ' . ($t['middle_name'] ?? '') . ' ' . $t['last_name']);

$pageTitle = 'Tenant ' . $t['tenant_code']; $activeNav = 'tenants';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h2><?= e($name) ?> <?= statusBadge($t['status']) ?></h2>
  <div class="actions"><?php if (can('tenants.edit')): ?><a class="btn btn-primary" href="<?= e(baseUrl('tenants/edit.php?id=' . $id)) ?>">Edit</a><?php endif; ?>
  <a class="btn btn-light" href="<?= e(baseUrl('tenants/index.php')) ?>">Back</a></div></div>

<div class="grid-2">
  <div class="card"><h3>Personal details</h3><div class="kv">
    <div><span>Tenant ID</span><strong><?= e($t['tenant_code']) ?></strong></div>
    <div><span>Gender</span><strong><?= e($t['gender']) ?></strong></div>
    <div><span>Contact</span><strong><?= e($t['contact_number']) ?></strong></div>
    <div><span>Email</span><strong><?= e($t['email'] ?: '—') ?></strong></div>
    <div style="grid-column:1/-1"><span>Home address</span><strong><?= e($t['home_address']) ?></strong></div>
    <div><span>Emergency contact</span><strong><?= e($t['emergency_contact_name']) ?></strong></div>
    <div><span>Emergency number (encrypted in database)</span><strong><?= e($emergency) ?></strong></div></div></div>
  <div class="card"><h3>Rental information</h3><div class="kv">
    <div><span>Room</span><strong><?= e($t['room_number'] ? $t['room_number'] . ' (' . $t['room_type'] . ')' : 'Not assigned') ?></strong></div>
    <div><span>Monthly rent</span><strong><?= e(peso($t['monthly_rent'])) ?></strong></div>
    <div><span>Security deposit</span><strong><?= e(peso($t['security_deposit'])) ?></strong></div>
    <div><span>Move-in</span><strong><?= e(formatDate($t['move_in_date'])) ?></strong></div>
    <div><span>Move-out</span><strong><?= e(formatDate($t['move_out_date'])) ?></strong></div>
    <div><span>Outstanding balance</span><strong style="color:<?= $balance > 0 ? 'var(--danger)' : 'var(--success)' ?>"><?= e(peso($balance)) ?></strong></div></div></div>
</div>

<div class="card"><h3>Bills</h3>
  <?php if (!$bills): ?><div class="empty">No bills yet.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Period</th><th>Due</th><th class="num">Amount</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($bills as $b): ?>
    <tr><td><?= e(monthName((int)$b['billing_month']) . ' ' . $b['billing_year']) ?></td><td><?= e(formatDate($b['due_date'])) ?></td>
      <td class="num"><?= e(peso($b['amount_due'])) ?></td><td class="num"><?= e(peso($b['amount_paid'])) ?></td><td class="num"><?= e(peso($b['balance'])) ?></td>
      <td><?= statusBadge($b['status']) ?></td><td><a class="btn btn-light btn-sm" href="<?= e(baseUrl('billing/view.php?id=' . (int)$b['id'])) ?>">View</a></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<div class="card"><h3>Payment history</h3>
  <?php if (!$pays): ?><div class="empty">No payments recorded.</div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Period</th><th>Method</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($pays as $p): ?>
    <tr><td><?= e($p['receipt_number']) ?></td><td><?= e(formatDate($p['payment_date'])) ?></td><td><?= e(monthName((int)$p['billing_month']) . ' ' . $p['billing_year']) ?></td>
      <td><?= e($p['payment_method']) ?></td><td class="num"><?= e(peso($p['amount'])) ?></td><td><?= statusBadge($p['status']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
