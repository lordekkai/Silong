<?php
/** SILONG - portal/receipt.php : a tenant opens one of THEIR OWN receipts (anyone else's is refused and logged). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal.php';
require_once __DIR__ . '/../includes/ReceiptView.php';
$t = requirePortalTenant();
$id = toId($_GET['id'] ?? '');
if (!$id) { invalidRequest('Payment id is missing or not a number'); }
showReceipt($id, (int)$t['id'], 'portal/payments.php', 'payments');
