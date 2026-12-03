<?php
/** SILONG - includes/footer.php : closes the layout, adds toasts, confirm dialog and scripts. */
$flashes = takeFlashes();
?>
  </main>
<?php if (isLoggedIn()): ?>
  <footer class="footer">
    <?php if (setting('demo_mode', '1') === '1'): ?>
      <div class="demo-notice">DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.</div>
    <?php endif; ?>
    <div>&copy; <?= date('Y') ?> SILONG – Boarding House Tenant &amp; Payment Management System</div>
  </footer>
</div>
<?php endif; ?>

<div class="toast-stack" id="toastStack" data-flash="<?= e(json_encode($flashes)) ?>"></div>

<div class="modal" id="confirmModal" hidden>
  <div class="modal-box modal-sm">
    <div class="modal-head"><h3>Please confirm</h3><button type="button" class="modal-close" data-close aria-label="Close">&times;</button></div>
    <div class="modal-body"><p id="confirmText"></p></div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-close>Cancel</button>
      <button type="button" class="btn btn-danger" id="confirmOk">Yes, continue</button>
    </div>
  </div>
</div>

<?php if (!empty($needCharts)): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="<?= e(baseUrl('assets/js/charts.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(baseUrl('assets/js/script.js')) ?>"></script>
</body>
</html>
