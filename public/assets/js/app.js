/* ALU ADAMS — global UI behaviour. Page-specific code goes in its own file, loaded via $scripts. */
(function () {
  'use strict';

  // Every jQuery AJAX request carries the CSRF token.
  if (window.jQuery) {
    jQuery.ajaxSetup({ headers: { 'X-CSRF-TOKEN': App.csrf, 'X-Requested-With': 'XMLHttpRequest' } });
  }

  App.url = function (path) {
    return App.baseUrl + '/' + String(path || '').replace(/^\/+/, '');
  };

  // Sidebar toggle (mobile)
  const shell = document.getElementById('appShell');
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sidebar-toggle]')) shell && shell.classList.toggle('sidebar-open');
    if (e.target.closest('[data-sidebar-close]')) shell && shell.classList.remove('sidebar-open');
  });

  // Ctrl/Cmd+K focuses global search
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      const input = document.querySelector('.app-search input');
      if (input) { e.preventDefault(); input.focus(); input.select(); }
    }
  });

  // Confirm dialogs: <button data-confirm="Delete this user?">
  document.addEventListener('submit', function (e) {
    const btn = e.submitter;
    const message = (btn && btn.dataset.confirm) || e.target.dataset.confirm;
    if (message && !window.confirm(message)) e.preventDefault();
  });

  // Clickable rows: <tr data-href="...">
  document.addEventListener('click', function (e) {
    const row = e.target.closest('tr[data-href]');
    if (!row || e.target.closest('a, button, input, select, label, form')) return;
    window.location = row.dataset.href;
  });

  // Enhanced selects and date pickers
  App.enhance = function (root) {
    root = root || document;
    if (window.TomSelect) {
      root.querySelectorAll('select.js-select:not(.tomselected)').forEach(function (el) {
        new TomSelect(el, { plugins: el.multiple ? ['remove_button'] : [], maxOptions: 500, allowEmptyOption: true });
      });
    }
    if (window.flatpickr) {
      root.querySelectorAll('input.js-date').forEach(function (el) {
        if (!el._flatpickr) flatpickr(el, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd-M-Y', allowInput: true });
      });
    }
  };
  document.addEventListener('DOMContentLoaded', function () { App.enhance(); });

  // Notification badge (polls a tiny endpoint once a minute)
  const badge = document.getElementById('notifCount');
  function refreshBadge() {
    fetch(App.url('/notifications/unread-count'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !badge) return;
        badge.textContent = data.count > 99 ? '99+' : data.count;
        badge.classList.toggle('d-none', !data.count);
      })
      .catch(function () {});
  }
  if (badge) { refreshBadge(); setInterval(refreshBadge, 60000); }
})();

/* File drop zones (partials/attachments.php) */
(function () {
  'use strict';
  document.querySelectorAll('.js-file-drop').forEach(function (form) {
    const input = form.querySelector('.js-file-input');
    const label = form.querySelector('.js-file-label');
    const show = function () {
      const n = input.files.length;
      if (n) label.textContent = n === 1 ? input.files[0].name : n + ' files selected';
    };
    input.addEventListener('change', show);
    ['dragenter', 'dragover'].forEach(function (ev) {
      form.addEventListener(ev, function (e) { e.preventDefault(); form.classList.add('dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      form.addEventListener(ev, function (e) { e.preventDefault(); form.classList.remove('dragover'); });
    });
    form.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); }
    });
  });
})();

/* Justification dialog: <form data-justify="Why edit this approved MTO?"> adds a required `_reason` field. */
(function () {
  'use strict';
  const modalEl = document.getElementById('justifyModal');
  if (!modalEl || !window.bootstrap) return;
  const modal = new bootstrap.Modal(modalEl);
  const reason = document.getElementById('justifyReason');
  let pending = null;

  document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!form.matches('form[data-justify]') || form.dataset.justified === '1') return;
    e.preventDefault();
    pending = { form: form, submitter: e.submitter };
    document.getElementById('justifyQuestion').textContent = form.dataset.justify || 'Why are you making this change?';
    reason.value = '';
    modal.show();
    setTimeout(function () { reason.focus(); }, 200);
  }, true);

  document.getElementById('justifyForm').addEventListener('submit', function (e) {
    e.preventDefault();
    if (!pending || !reason.reportValidity()) return;
    let field = pending.form.querySelector('input[name=_reason]');
    if (!field) {
      field = document.createElement('input');
      field.type = 'hidden';
      field.name = '_reason';
      pending.form.appendChild(field);
    }
    field.value = reason.value.trim();
    pending.form.dataset.justified = '1';
    modal.hide();
    if (pending.form.requestSubmit) pending.form.requestSubmit(pending.submitter || undefined); else pending.form.submit();
  });
})();

/* Global search suggestions in the top bar */
(function () {
  'use strict';
  const form = document.querySelector('.app-search');
  if (!form) return;
  const input = form.querySelector('input');
  const box = document.createElement('div');
  box.className = 'search-suggest d-none';
  form.appendChild(box);
  let timer, active = -1, items = [];

  function render(results) {
    items = results;
    active = -1;
    if (!results.length) {
      box.innerHTML = '<div class="search-empty">No matches. Press Enter for full search.</div>';
    } else {
      box.innerHTML = '';
      results.forEach(function (r) {
        const a = document.createElement('a');
        a.href = r.url;
        a.innerHTML = '<i class="ti ti-' + r.icon + '"></i><span><strong></strong><small></small></span><em></em>';
        a.querySelector('strong').textContent = r.title;
        a.querySelector('small').textContent = r.subtitle || '';
        a.querySelector('em').textContent = r.type;
        box.appendChild(a);
      });
    }
    box.classList.remove('d-none');
  }
  input.addEventListener('input', function () {
    clearTimeout(timer);
    const q = input.value.trim();
    if (q.length < 2) { box.classList.add('d-none'); return; }
    timer = setTimeout(function () {
      fetch(App.url('/search/suggest') + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.ok ? r.json() : { results: [] }; })
        .then(function (d) { if (input.value.trim() === q) render(d.results || []); });
    }, 200);
  });
  input.addEventListener('keydown', function (e) {
    const links = box.querySelectorAll('a');
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!links.length) return;
      e.preventDefault();
      active = (active + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      links.forEach(function (l, i) { l.classList.toggle('active', i === active); });
    } else if (e.key === 'Enter' && active >= 0 && links[active]) {
      e.preventDefault();
      window.location = links[active].href;
    } else if (e.key === 'Escape') {
      box.classList.add('d-none');
    }
  });
  document.addEventListener('click', function (e) { if (!form.contains(e.target)) box.classList.add('d-none'); });
})();
