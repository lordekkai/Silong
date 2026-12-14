
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };


  function toast(message, type) {
    var stack = $('#toastStack');
    if (!stack) { return; }
    var el = document.createElement('div');
    el.className = 'toast toast-' + (type || 'info');
    el.textContent = message;
    stack.appendChild(el);
    setTimeout(function () { el.remove(); }, 5500);
  }
  var stack = $('#toastStack');
  if (stack && stack.dataset.flash) {
    try { JSON.parse(stack.dataset.flash).forEach(function (f) { toast(f.message, f.type); }); } catch (e) {}
  }


  var menu = $('#menuToggle');
  if (menu) { menu.addEventListener('click', function () { $('#sidebar').classList.toggle('open'); }); }


  var notificationToggle = $('#notificationToggle');
  var notificationDropdown = $('#notificationDropdown');
  function closeNotificationDropdown() {
    if (!notificationToggle || !notificationDropdown) { return; }
    notificationDropdown.hidden = true;
    notificationToggle.setAttribute('aria-expanded', 'false');
  }
  if (notificationToggle && notificationDropdown) {
    notificationToggle.addEventListener('click', function (ev) {
      ev.stopPropagation();
      notificationDropdown.hidden = !notificationDropdown.hidden;
      notificationToggle.setAttribute('aria-expanded', notificationDropdown.hidden ? 'false' : 'true');
    });
    document.addEventListener('click', function (ev) {
      if (!ev.target.closest('#notificationWrap')) { closeNotificationDropdown(); }
    });
  }


  function openModal(id, trigger) {
    var m = document.getElementById(id);
    if (!m) { return; }
    if (trigger && trigger.dataset.fill) {
      try {
        var data = JSON.parse(trigger.dataset.fill);
        Object.keys(data).forEach(function (k) {
          $$('[name="' + k + '"]', m).forEach(function (f) { if (f.type !== 'password') { f.value = data[k] == null ? '' : data[k]; } });
          $$('[data-fill-text="' + k + '"]', m).forEach(function (t) { t.textContent = data[k]; });
        });
      } catch (e) {}
    }
    m.hidden = false;
    var first = $('input:not([type=hidden]),select,textarea', m);
    if (first) { first.focus(); }
  }
  document.addEventListener('click', function (ev) {
    var open = ev.target.closest('[data-open]');
    if (open) { ev.preventDefault(); openModal(open.dataset.open, open); return; }
    if (ev.target.closest('[data-close]') || ev.target.classList.contains('modal')) {
      var m = ev.target.closest('.modal'); if (m) { m.hidden = true; }
    }
    var pr = ev.target.closest('[data-print]');
    if (pr) { window.print(); }
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      $$('.modal').forEach(function (m) { m.hidden = true; });
      closeNotificationDropdown();
    }
  });


  var pending = null;
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var btn = ev.submitter;
    var msg = (btn && btn.dataset.confirm) || form.dataset.confirm;
    if (msg && !form.dataset.confirmed) {
      ev.preventDefault();
      pending = form;
      $('#confirmText').textContent = msg;
      $('#confirmModal').hidden = false;
      return;
    }
  }, true);
  var ok = $('#confirmOk');
  if (ok) {
    ok.addEventListener('click', function () {
      if (pending) { pending.dataset.confirmed = '1'; $('#confirmModal').hidden = true; pending.requestSubmit ? pending.requestSubmit() : pending.submit(); pending = null; }
    });
  }


  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (form.classList.contains('js-validate') && !form.checkValidity()) {
      ev.preventDefault();
      form.reportValidity();
      toast('Please fix the highlighted fields.', 'danger');
      return;
    }
    var pw = $('[data-match]', form);
    if (pw) {
      var other = $('[name="' + pw.dataset.match + '"]', form);
      if (other && other.value !== pw.value) { ev.preventDefault(); toast('The two passwords do not match.', 'danger'); return; }
    }
    if (form.dataset.sent) { ev.preventDefault(); return; }
    if (!ev.defaultPrevented) { form.dataset.sent = '1'; }
  });


  $$('.pw-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = document.getElementById(b.dataset.target);
      if (!input) { return; }
      input.type = input.type === 'password' ? 'text' : 'password';
      b.querySelector('i').className = input.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
    });
  });
  $$('[data-pw-policy]').forEach(function (input) {
    var list = input.parentElement.parentElement.querySelector('.pw-rules') || input.parentElement.querySelector('.pw-rules');
    if (!list) { return; }
    var field = input.closest('.field');
    var meter = field && $('[data-pw-strength]', field);
    var strengthLabel = field && $('[data-pw-strength-label]', field);
    input.addEventListener('input', function () {
      var v = input.value;
      var tests = [v.length >= 8, /[A-Z]/.test(v), /[a-z]/.test(v), /[0-9]/.test(v), /[^A-Za-z0-9]/.test(v)];
      $$('li', list).forEach(function (li, i) { li.classList.toggle('ok', !!tests[i]); });
      var score = tests.filter(Boolean).length;
      if (meter) { meter.value = score; }
      if (strengthLabel) { strengthLabel.textContent = v ? ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'][Math.max(0, score - 1)] : 'Not entered'; }
    });
  });


  $$('select[data-balance-target]').forEach(function (sel) {
    function fill() {
      var opt = sel.options[sel.selectedIndex];
      var target = document.getElementById(sel.dataset.balanceTarget);
      if (opt && opt.dataset.balance && target) { target.value = opt.dataset.balance; target.max = opt.dataset.balance; }
    }
    sel.addEventListener('change', fill);
  });


  $$('select[data-rate-target]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      var target = document.getElementById(sel.dataset.rateTarget);
      if (opt && opt.dataset.rate && target && (target.value === '' || target.dataset.auto === '1')) {
        target.value = opt.dataset.rate; target.dataset.auto = '1';
      }
    });
    var t = document.getElementById(sel.dataset.rateTarget);
    if (t) { t.addEventListener('input', function () { t.dataset.auto = '0'; }); }
  });


  $$('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });
})();
