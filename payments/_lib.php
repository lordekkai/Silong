<?php
/** SILONG - payments/_lib.php : shared payment constants and filters. */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

const PAYMENT_METHODS = ['Cash', 'GCash', 'Maya', 'Bank Transfer', 'Other'];

/** Validate the fields that can be typed for a payment. Returns [errors, clean]. */
function paymentValidateCommon(): array
{
    $errors = [];
    $c = ['payment_date' => postStr('payment_date'), 'payment_method' => postStr('payment_method'),
          'reference_number' => postStr('reference_number'), 'remarks' => postStr('remarks')];
    if (!isValidDate($c['payment_date']))                      { $errors[] = 'Payment date is not a valid date.'; }
    elseif ($c['payment_date'] > date('Y-m-d'))                { $errors[] = 'Payment date cannot be in the future.'; }
    if (!in_array($c['payment_method'], PAYMENT_METHODS, true)) { $errors[] = 'Please choose a valid payment method.'; }
    if ($c['payment_method'] !== 'Cash' && $c['reference_number'] === '') { $errors[] = 'A reference number is required for non-cash payments.'; }
    if ($c['reference_number'] !== '' && !preg_match('/^[A-Za-z0-9 _\-]{3,50}$/', $c['reference_number'])) {
        $errors[] = 'Reference number: 3-50 letters, numbers, spaces or dashes.';
    }
    if (mb_strlen($c['remarks']) > 255)                        { $errors[] = 'Remarks are too long (max 255 characters).'; }
    return [$errors, $c];
}

function paymentFormFields(array $p, bool $editing): void
{ ?>
  <div class="field"><label for="payment_date">Payment date <span class="req">*</span></label>
    <input type="date" id="payment_date" name="payment_date" required max="<?= e(date('Y-m-d')) ?>" value="<?= e($p['payment_date'] ?? date('Y-m-d')) ?>"></div>
  <div class="field"><label for="payment_method">Payment method <span class="req">*</span></label>
    <select id="payment_method" name="payment_method" required>
      <?php foreach (PAYMENT_METHODS as $m): ?><option <?= ($p['payment_method'] ?? 'Cash') === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="reference_number">Reference number</label>
    <input type="text" id="reference_number" name="reference_number" maxlength="50" value="<?= e($p['reference_number'] ?? '') ?>">
    <span class="hint">Required for GCash, Maya, Bank Transfer and Other. Use a fictional reference in demo mode.</span></div>
  <div class="field"><label for="remarks">Remarks (optional)</label>
    <input type="text" id="remarks" name="remarks" maxlength="255" value="<?= e($p['remarks'] ?? '') ?>"></div>
<?php }
