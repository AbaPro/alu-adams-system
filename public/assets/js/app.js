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

  // Department lists and persistent desktop sidebar; mobile uses a drawer.
  const shell = document.getElementById('appShell');
  const sidebar = document.getElementById('appSidebar');
  const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
  const mobileSidebar = window.matchMedia('(max-width: 991.98px)');
  const sidebarKey = 'aluadams.sidebar.collapsed';
  function syncSidebar() {
    if (!shell || !sidebar || !sidebarToggle) return;
    const expanded = mobileSidebar.matches ? shell.classList.contains('sidebar-open') : !shell.classList.contains('sidebar-collapsed');
    const label = mobileSidebar.matches
      ? (expanded ? sidebarToggle.dataset.closeLabel : sidebarToggle.dataset.openLabel)
      : (expanded ? sidebarToggle.dataset.collapseLabel : sidebarToggle.dataset.expandLabel);
    sidebarToggle.setAttribute('aria-expanded', String(expanded));
    sidebarToggle.setAttribute('aria-label', label);
    sidebarToggle.title = label;
    sidebar.inert = mobileSidebar.matches && !expanded;
  }
  function rememberSidebar() {
    try { localStorage.setItem(sidebarKey, shell.classList.contains('sidebar-collapsed') ? '1' : '0'); } catch (_) { /* Storage may be unavailable. */ }
  }
  if (shell) {
    try { shell.classList.toggle('sidebar-collapsed', localStorage.getItem(sidebarKey) === '1'); } catch (_) { /* Use the expanded default. */ }
    syncSidebar();
  }
  document.querySelectorAll('[data-nav-group]').forEach(function (group) {
    const key = 'aluadams.sidebar.group.' + group.dataset.navGroup;
    try {
      if (!group.querySelector('[aria-current="page"]') && localStorage.getItem(key) !== null) group.open = localStorage.getItem(key) === '1';
    } catch (_) { /* Keep the active department open. */ }
    group.addEventListener('toggle', function () {
      try { localStorage.setItem(key, group.open ? '1' : '0'); } catch (_) { /* Optional persistence. */ }
    });
  });
  document.addEventListener('click', function (e) {
    if (!shell) return;
    if (e.target.closest('[data-sidebar-toggle]')) {
      if (mobileSidebar.matches) shell.classList.toggle('sidebar-open');
      else { shell.classList.toggle('sidebar-collapsed'); rememberSidebar(); }
      syncSidebar();
    }
    if (e.target.closest('[data-sidebar-close]')) { shell.classList.remove('sidebar-open'); syncSidebar(); }
    const heading = e.target.closest('.app-nav-heading');
    if (heading && !mobileSidebar.matches && shell.classList.contains('sidebar-collapsed')) {
      e.preventDefault();
      shell.classList.remove('sidebar-collapsed');
      heading.parentElement.open = true;
      rememberSidebar();
      syncSidebar();
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && shell && shell.classList.contains('sidebar-open')) {
      shell.classList.remove('sidebar-open');
      syncSidebar();
      sidebarToggle.focus();
    }
  });
  mobileSidebar.addEventListener('change', function () {
    if (shell) shell.classList.remove('sidebar-open');
    syncSidebar();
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

/* Detail tabs: keyboard navigation, shareable hashes and return to the last section. */
(function () {
  'use strict';
  document.querySelectorAll('[data-detail-tabs]').forEach(function (root) {
    const nav = root.querySelector('[role=tablist]');
    const tabs = Array.from(nav.querySelectorAll('[role=tab]'));
    const panels = tabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });
    const storageKey = 'aa.detail-tab.' + location.pathname + '.' + root.dataset.detailTabs;
    if (!tabs.length) return;

    function activate(index, updateUrl) {
      tabs.forEach(function (tab, i) {
        tab.setAttribute('aria-selected', String(i === index));
        tab.tabIndex = i === index ? 0 : -1;
        panels[i].hidden = i !== index;
      });
      try { sessionStorage.setItem(storageKey, panels[index].id); } catch (e) { /* Storage may be disabled. */ }
      if (updateUrl) {
        history.pushState(null, '', location.pathname + location.search + '#' + panels[index].id);
      }
      // Tables may have initialized while their section was hidden.
      if (window.jQuery && jQuery.fn.dataTable) jQuery.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    }
    function hashIndex() {
      let id;
      try { id = decodeURIComponent(location.hash.slice(1)); } catch (e) { return -1; }
      const target = document.getElementById(id);
      return panels.findIndex(function (panel) { return target && (panel === target || panel.contains(target)); });
    }
    let initial = hashIndex();
    if (initial < 0) {
      let saved;
      try { saved = sessionStorage.getItem(storageKey); } catch (e) { /* Use overview. */ }
      initial = panels.findIndex(function (panel) { return panel.id === saved; });
    }
    root.classList.add('is-enhanced');
    nav.hidden = false;
    activate(initial < 0 ? 0 : initial, false);
    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () { activate(index, true); });
      tab.addEventListener('keydown', function (e) {
        let next = index;
        const rtl = getComputedStyle(nav).direction === 'rtl';
        if (e.key === 'ArrowRight') next += rtl ? -1 : 1;
        else if (e.key === 'ArrowLeft') next += rtl ? 1 : -1;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabs.length - 1;
        else return;
        e.preventDefault();
        next = (next + tabs.length) % tabs.length;
        activate(next, true);
        tabs[next].focus();
        tabs[next].scrollIntoView({ block: 'nearest', inline: 'nearest' });
      });
    });
    window.addEventListener('hashchange', function () {
      const index = hashIndex();
      activate(index < 0 ? 0 : index, false);
    });
    root.addEventListener('invalid', function (e) {
      const index = panels.findIndex(function (panel) { return panel.contains(e.target); });
      if (index >= 0) activate(index, true);
    }, true);
  });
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

// Only show operation-specific fields; server validation remains authoritative.
(function () {
  document.querySelectorAll('form').forEach(function (form) {
    const groups = form.querySelectorAll('[data-field-when]');
    if (!groups.length) return;
    function refresh() {
      groups.forEach(function (group) {
        const rules = JSON.parse(group.dataset.fieldWhen);
        const visible = Object.keys(rules).every(function (name) {
          const control = form.elements.namedItem(name);
          return control && rules[name].includes(control.value);
        });
        group.hidden = !visible;
        group.querySelectorAll('input,select,textarea').forEach(function (control) {
          control.disabled = !visible;
          if (control.tomselect) visible ? control.tomselect.enable() : control.tomselect.disable();
        });
      });
    }
    form.addEventListener('change', refresh);
    refresh();
  });
})();
