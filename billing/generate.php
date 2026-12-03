<?php
/** SILONG - billing/generate.php : create the monthly bills (safe to repeat: no duplicates). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('billing.generate');

$month = (int)date('n'); $year = (int)date('Y');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $month = toId($_POST['month'] ?? ''); $year = toId($_POST['year'] ?? '');
    if ($month < 1 || $month > 12 || $year < 2020 || $year > (int)date('Y') + 1) {
        flash('danger', 'Please choose a valid month and year.');
    } else {
        [$created, $skipped] = generateMonthlyBills($month, $year, currentUser()['id']);
        logAudit('Bill Generated', 'Billing', "Generated bills for " . monthName($month) . " $year: $created created, $skipped already existed");
        flash($created ? 'success' : 'info', "$created new bill(s) created for " . monthName($month) . " $year. $skipped already existed and were skipped.");
        redirect('billing/index.php?month=' . $month . '&year=' . $year);
    }
}
$pageTitle = 'Generate Bills'; $activeNav = 'billing';
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:620px"><h2>Generate monthly bills</h2>
  <p class="muted">One bill is created for every active tenant using the tenant's current monthly rent. Due date: day <?= (int)setting('default_due_day', '5') ?> of the month.
     Running this again for the same month never creates duplicates, and old bills never change.</p>
  <form method="post" data-confirm="Generate the bills for the selected month?">
    <?= csrfField() ?>
    <div class="form-grid">
      <div class="field"><label for="month">Billing month</label><select id="month" name="month">
        <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= e(monthName($m)) ?></option><?php endfor; ?></select></div>
      <div class="field"><label for="year">Billing year</label><input type="number" id="year" name="year" min="2020" max="<?= (int)date('Y') + 1 ?>" value="<?= $year ?>" required></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Generate Bills</button><a class="btn btn-light" href="index.php">Cancel</a></div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
