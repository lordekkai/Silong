<?php
/** SILONG - payments/receipt.php : printable official receipt for staff and admin (valid payments only). */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('receipts.view');
require_once __DIR__ . '/../includes/ReceiptView.php';
$id = toId($_GET['id'] ?? '');
if (!$id) { invalidRequest('Payment id is missing or not a number'); }
showReceipt($id, null, 'payments/index.php', 'payments');
