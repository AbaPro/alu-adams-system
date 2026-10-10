/* Server-side lists (partials/list.php). Filters, search and sort are mirrored in the URL so a view can be
   bookmarked, shared, saved and exported exactly as seen. */
(function ($) {
  'use strict';

  function formPairs(form) {
    const pairs = [];
    if (!form) return pairs;
    const counters = {};
    $(form).serializeArray().forEach(function (p) {
      if (p.value === '') return;
      let name = p.name;
      if (name.endsWith('[]')) {
        const base = name.slice(0, -2);
        counters[base] = (counters[base] || 0);
        name = base + '[' + counters[base]++ + ']';
      }
      pairs.push([name, p.value]);
    });
    return pairs;
  }

  function initList(panel) {
    const key = panel.dataset.list;
    const columns = JSON.parse(panel.dataset.columns);
    const form = panel.querySelector('.js-list-filters');
    const searchInput = panel.querySelector('.js-list-search');
    const tableEl = panel.querySelector('.js-list-table');
    const storageKey = 'aa.cols.' + key;
    const params = new URLSearchParams(window.location.search);

    // Initial order: URL (?sort=&dir=) or the list default
    let order = JSON.parse(panel.dataset.order);
    const urlSort = params.get('sort');
    if (urlSort) {
      const idx = columns.findIndex(function (c) { return c.data === urlSort; });
      if (idx >= 0) order = [idx, params.get('dir') === 'desc' ? 'desc' : 'asc'];
    }

    // Column visibility remembered per user/browser
    let hidden = [];
    try { hidden = JSON.parse(localStorage.getItem(storageKey) || '[]'); } catch (e) { hidden = []; }
    columns.forEach(function (c) { if (hidden.indexOf(c.data) >= 0) c.visible = false; });

    const table = new DataTable(tableEl, {
      serverSide: true,
      processing: true,
      columns: columns,
      order: [order],
      pageLength: parseInt(panel.dataset.pageSize, 10) || 25,
      lengthMenu: [25, 50, 100, 250],
      search: { search: searchInput ? searchInput.value : '' },
      layout: { topStart: null, topEnd: null, bottomStart: ['pageLength', 'info'], bottomEnd: 'paging' },
      language: { emptyTable: 'No records yet.', zeroRecords: 'No records match these filters.', processing: 'Loading…' },
      ajax: {
        url: App.url('/lists/' + encodeURIComponent(key) + '/data'),
        data: function (d) { formPairs(form).forEach(function (p) { d[p[0]] = p[1]; }); }
      }
    });

    function currentQuery() {
      const q = new URLSearchParams();
      const s = searchInput ? searchInput.value.trim() : '';
      if (s) q.set('q', s);
      formPairs(form).forEach(function (p) { q.append(p[0], p[1]); });
      const ord = table.order()[0];
      if (ord) { q.set('sort', columns[ord[0]].data); q.set('dir', ord[1]); }
      return q.toString();
    }
    function syncUrl() {
      const qs = currentQuery();
      history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
    }
    table.on('draw', syncUrl);

    // Search box (debounced)
    let timer;
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { table.search(searchInput.value.trim()).draw(); }, 300);
      });
    }

    // Filters
    if (form) {
      form.addEventListener('submit', function (e) { e.preventDefault(); table.ajax.reload(); });
      const clear = panel.querySelector('.js-clear-filters');
      clear && clear.addEventListener('click', function () {
        form.querySelectorAll('input').forEach(function (i) { i._flatpickr ? i._flatpickr.clear() : (i.value = ''); });
        form.querySelectorAll('select').forEach(function (s) { s.tomselect ? s.tomselect.clear(true) : (s.value = ''); });
        table.ajax.reload();
      });
    }

    // Export uses exactly the current view
    panel.querySelectorAll('.js-export').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        const qs = currentQuery();
        window.location = App.url('/lists/' + encodeURIComponent(key) + '/export') + '?' + (qs ? qs + '&' : '') + 'format=' + a.dataset.format;
      });
    });

    // Save view stores the current query string
    const saveForm = panel.querySelector('.js-save-view');
    saveForm && saveForm.addEventListener('submit', function () { saveForm.querySelector('[name=query]').value = currentQuery(); });

    // Column toggle menu
    const menu = panel.querySelector('.js-col-toggle');
    if (menu) {
      columns.forEach(function (c, i) {
        const id = 'col-' + key + '-' + i;
        const wrap = document.createElement('div');
        wrap.className = 'form-check';
        wrap.innerHTML = '<input class="form-check-input" type="checkbox" id="' + id + '"' + (c.visible === false ? '' : ' checked') + '>' +
          '<label class="form-check-label" for="' + id + '"></label>';
        wrap.querySelector('label').textContent = c.title || '(actions)';
        wrap.querySelector('input').addEventListener('change', function (e) {
          table.column(i).visible(e.target.checked);
          const off = columns.filter(function (col, j) { return !table.column(j).visible(); }).map(function (col) { return col.data; });
          try { localStorage.setItem(storageKey, JSON.stringify(off)); } catch (err) { /* private mode */ }
        });
        menu.appendChild(wrap);
      });
    }
  }

  $(function () { document.querySelectorAll('.list-panel[data-list]').forEach(initList); });
})(jQuery);
