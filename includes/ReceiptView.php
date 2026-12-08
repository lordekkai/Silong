<?php
/**
 * SILONG - includes/ReceiptView.php
 * ONE printable receipt page used by staff/admin (payments/receipt.php) and by tenants (portal/receipt.php).
 * When $onlyTenantId is given (tenants), a receipt that belongs to someone else is refused and logged.
 */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

function showReceipt(int $id, ?int $onlyTenantId, string $backPath, string $activeNav): void
{
    $db = getDB();
    $s = $db->prepare("SELECT p.*, b.tenant_name, b.room_number, b.billing_month, b.billing_year, b.amount_due, t.tenant_code, u.full_name AS receiver
                       FROM payments p JOIN bills b ON b.id = p.bill_id JOIN tenants t ON t.id = p.tenant_id JOIN users u ON u.id = p.received_by WHERE p.id = ?");
    $s->execute([$id]);
    $p = $s->fetch();

    // A tenant may only open THEIR OWN receipts (stops "change the number in the URL" attacks).
    if ($onlyTenantId !== null && $p && (int)$p['tenant_id'] !== $onlyTenantId) {
        logAudit('Unauthorized Access Attempt', 'Security', "Tenant portal user tried to open receipt id $id of another tenant");
        createAlert('Unauthorized Access Attempt', 'medium', "A tenant tried to open another tenant's receipt", currentUser()['id'] ?? null, 10);
        $p = false;                                   // answer exactly like "does not exist"
    }
    if (!$p) { showErrorPage(404, 'Receipt not found', 'That receipt does not exist.'); }
    if ($p['status'] !== 'valid') { showErrorPage(400, 'No receipt', 'This payment was voided, so no official receipt is available.'); }

    // Balance remaining right after THIS payment (counts valid payments up to and including it).
    $r = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE bill_id = ? AND status = 'valid' AND id <= ?");
    $r->execute([$p['bill_id'], $id]);
    $remaining = max(0, round((float)$p['amount_due'] - (float)$r->fetchColumn(), 2));

    $pageTitle = 'Receipt ' . $p['receipt_number'];
    require __DIR__ . '/header.php';
    ?>
<style>.receipt{max-width:560px;margin:0 auto;border:2px solid var(--primary)}.receipt h2{text-align:center;letter-spacing:.2em;margin:0}.receipt .sub{text-align:center;color:var(--muted);margin-bottom:.8rem}
.receipt .title{text-align:center;font-weight:700;border-top:1px dashed #94A3B8;border-bottom:1px dashed #94A3B8;padding:.5rem 0;margin:.8rem 0}
.receipt dl{display:grid;grid-template-columns:1fr 1.4fr;gap:.45rem .8rem;margin:0}.receipt dt{color:var(--muted)}.receipt dd{margin:0;font-weight:600;text-align:right}
.receipt .total{font-size:1.4rem;color:var(--primary)}.sign{margin-top:2.2rem;text-align:center;font-size:.85rem}.sign div{border-top:1px solid #333;width:220px;margin:0 auto;padding-top:.2rem}</style>
<div class="page-head no-print"><h2>Official Receipt</h2><div class="actions">
  <button class="btn btn-primary" type="button" data-print><i class="fa-solid fa-print"></i> Print Receipt</button>
  <a class="btn btn-light" href="<?= e(baseUrl($backPath)) ?>">Back</a></div></div>
<div class="card receipt">
  <h2>SILONG</h2><div class="sub">Boarding House Management System<br><?= e(setting('boarding_house_name')) ?></div>
  <div class="title">OFFICIAL PAYMENT RECEIPT</div>
  <dl>
    <dt>Receipt No.</dt><dd><?= e($p['receipt_number']) ?></dd>
    <dt>Tenant</dt><dd><?= e($p['tenant_name']) ?></dd>
    <dt>Tenant ID</dt><dd><?= e($p['tenant_code']) ?></dd>
    <dt>Room</dt><dd><?= e($p['room_number'] ?? '—') ?></dd>
    <dt>Payment date</dt><dd><?= e(formatDate($p['payment_date'])) ?></dd>
    <dt>Billing month</dt><dd><?= e(monthName((int)$p['billing_month']) . ' ' . $p['billing_year']) ?></dd>
    <dt>Payment method</dt><dd><?= e($p['payment_method']) ?></dd>
    <dt>Reference no.</dt><dd><?= e($p['reference_number'] ?: '—') ?></dd>
    <dt>Amount paid</dt><dd class="total"><?= e(peso($p['amount'])) ?></dd>
    <dt>Remaining balance</dt><dd><?= e(peso($remaining)) ?></dd>
    <dt>Received by</dt><dd><?= e($p['receiver']) ?></dd>
  </dl>
  <div class="sign"><div>Authorized signature</div></div>
  <?php if (demoMode()): ?><div class="print-demo" style="display:block;margin-top:1.4rem">DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.</div><?php endif; ?>
</div>
<?php
    require __DIR__ . '/footer.php';
}
