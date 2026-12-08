<?php
/**
 * SILONG - payments/edit.php : admin corrects date, method, reference or remarks.
 * The AMOUNT cannot be edited: to change an amount, void the payment and record a new one
 * (this keeps the financial trail honest).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('payments.edit');
require_once __DIR__ . '/PaymentLib.php';
$db = getDB();
$id = toId($_GET['id'] ?? ($_POST['id'] ?? ''));
if (!$id) { invalidRequest('Payment id is missing or not a number'); }
$s = $db->prepare('SELECT p.*, b.tenant_name FROM payments p JOIN bills b ON b.id = p.bill_id WHERE p.id = ?'); $s->execute([$id]);
$pay = $s->fetch();
if (!$pay) { showErrorPage(404, 'Payment not found', 'That payment does not exist.'); }
if ($pay['status'] !== 'valid') { showErrorPage(400, 'Payment voided', 'A voided payment cannot be edited.'); }
$errors = []; $p = $pay;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    [$errors, $c] = paymentValidateCommon();
    $p = array_merge($pay, $c);
    if (!$errors) {
        $db->prepare('UPDATE payments SET payment_date=?, payment_method=?, reference_number=?, remarks=? WHERE id=?')
           ->execute([$c['payment_date'], $c['payment_method'], $c['reference_number'] ?: null, $c['remarks'] ?: null, $id]);
        logAudit('Payment Updated', 'Payments', "Updated details of {$pay['receipt_number']}");
        flash('success', 'Payment ' . $pay['receipt_number'] . ' was updated.');
        redirect('payments/index.php');
    }
}
$pageTitle = 'Edit Payment'; $activeNav = 'payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:820px"><h2>Edit payment <?= e($pay['receipt_number']) ?></h2>
  <p class="muted"><?= e($pay['tenant_name']) ?> · Amount <strong><?= e(peso($pay['amount'])) ?></strong> (locked – void and re-record to change it)</p>
  <?php if ($errors): ?><div class="alert alert-danger"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="js-validate" novalidate><?= csrfField() ?><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid"><?php paymentFormFields($p, true); ?></div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save Changes</button><a class="btn btn-light" href="index.php">Cancel</a></div></form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
