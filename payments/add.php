<?php
/**
 * SILONG - payments/add.php : record a payment.
 * Rules enforced here (server side): bill must exist, amount > 0, amount <= balance,
 * no duplicate submission, bill and payment saved together in ONE transaction.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('payments.add');
require_once __DIR__ . '/PaymentLib.php';
refreshOverdueBills();
$db = getDB();
$errors = []; $p = [];
$billId = toId($_GET['bill_id'] ?? ($_POST['bill_id'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $p = $_POST;
    [$errors, $c] = paymentValidateCommon();
    $amountText = postStr('amount');
    if (!$billId)                         { $errors[] = 'Please choose a bill.'; }
    if (!isValidMoney($amountText) || (float)$amountText <= 0) { $errors[] = 'Amount must be a positive number with up to 2 decimals.'; }

    // Duplicate-submission guard: each form carries a one-time token.
    $token = (string)($_POST['form_token'] ?? '');
    if (!hash_equals((string)($_SESSION['pay_token'] ?? ''), $token) || $token === '') {
        $errors[] = 'This form was already submitted. Check the payment list before trying again.';
    }

    if (!$errors) {
        $amount = round((float)$amountText, 2);
        $db->beginTransaction();
        try {
            $b = $db->prepare('SELECT id, tenant_id, balance FROM bills WHERE id = ? FOR UPDATE');
            $b->execute([$billId]);
            $bill = $b->fetch();
            if (!$bill) {
                $errors[] = 'That bill does not exist.';
            } elseif ($amount > round((float)$bill['balance'], 2) + 0.001) {
                $errors[] = 'The amount (' . peso($amount) . ') is more than the outstanding balance (' . peso($bill['balance']) . ').';
            }
            if (!$errors) {
                $hash = hash('sha256', $token);
                $db->prepare('INSERT INTO payments (receipt_number, bill_id, tenant_id, payment_date, amount, payment_method, reference_number,
                              received_by, remarks, request_token) VALUES (?,?,?,?,?,?,?,?,?,?)')
                   ->execute(['TMP-' . substr($hash, 0, 20), $billId, $bill['tenant_id'], $c['payment_date'], $amount, $c['payment_method'],
                              $c['reference_number'] ?: null, currentUser()['id'], $c['remarks'] ?: null, $hash]);
                $payId = (int)$db->lastInsertId();
                $receipt = sprintf('RCT-%s-%04d', date('Y'), $payId);
                $db->prepare('UPDATE payments SET receipt_number = ? WHERE id = ?')->execute([$receipt, $payId]);
                $new = recalcBill($db, $billId);                         // updates paid, balance and status
                $db->commit();
                unset($_SESSION['pay_token']);
                logAudit('Payment Recorded', 'Payments', "Recorded $receipt: " . peso($amount) . " by {$c['payment_method']} on bill #$billId (balance now " . peso($new['balance']) . ')');
                flash('success', "Payment recorded. Receipt $receipt. Remaining balance: " . peso($new['balance']) . '.');
                redirect(can('receipts.view') ? 'payments/receipt.php?id=' . $payId : 'payments/index.php');
            }
            $db->rollBack();
        } catch (PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if ($e->getCode() === '23000') { $errors[] = 'This payment was already recorded (duplicate submission blocked).'; }
            else { throw $e; }
        }
    }
}

if (empty($_SESSION['pay_token'])) {
    $_SESSION['pay_token'] = bin2hex(random_bytes(16));      // one-time form token (cleared after a successful save)
}
$bills = $db->query("SELECT b.id, b.tenant_name, b.room_number, b.billing_month, b.billing_year, b.balance, b.due_date, b.status
                     FROM bills b WHERE b.balance > 0 ORDER BY b.tenant_name, b.billing_year, b.billing_month")->fetchAll();

$pageTitle = 'Record Payment'; $activeNav = 'payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:820px"><h2>Record Payment</h2>
  <?php if (demoMode()): ?><p class="muted">All payments here are simulated entries. No real GCash, Maya or bank account is contacted.</p><?php endif; ?>
  <?php if ($errors): ?><div class="alert alert-danger"><strong>Please fix:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <?php if (!$bills): ?><div class="empty">There are no unpaid bills. Generate bills first.</div><?php else: ?>
  <form method="post" class="js-validate" novalidate>
    <?= csrfField() ?><input type="hidden" name="form_token" value="<?= e($_SESSION['pay_token']) ?>">
    <div class="form-grid">
      <div class="field full"><label for="bill_id">Bill <span class="req">*</span></label>
        <select id="bill_id" name="bill_id" required data-balance-target="amount"><option value="">Select a bill…</option>
          <?php foreach ($bills as $b): ?>
            <option value="<?= (int)$b['id'] ?>" data-balance="<?= e($b['balance']) ?>" <?= $billId === (int)$b['id'] ? 'selected' : '' ?>>
              <?= e($b['tenant_name'] . ' · Room ' . ($b['room_number'] ?? '—') . ' · ' . monthName((int)$b['billing_month']) . ' ' . $b['billing_year'] . ' · Balance ' . peso($b['balance']) . ' (' . $b['status'] . ')') ?></option>
          <?php endforeach; ?></select></div>
      <div class="field"><label for="amount">Amount paid (₱) <span class="req">*</span></label>
        <input type="number" id="amount" name="amount" min="0.01" step="0.01" required value="<?= e($p['amount'] ?? '') ?>">
        <span class="hint">Partial payments are allowed. It cannot exceed the balance.</span></div>
      <?php paymentFormFields($p, false); ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save Payment</button><a class="btn btn-light" href="index.php">Cancel</a></div>
  </form><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
