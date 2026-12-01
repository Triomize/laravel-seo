/* Triomize score panel: tab switching and the optional Re-analyze button. No dependencies. */
(function () {
  if (window.__triomizePanel) { return; }
  window.__triomizePanel = true;

  function select(root, key) {
    root.querySelectorAll('[data-tmz-tab]').forEach(function (tab) {
      var on = tab.getAttribute('data-tmz-tab') === key;
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
      var panel = document.getElementById(tab.getAttribute('aria-controls'));
      if (panel) { panel.hidden = !on; }
    });
  }

  document.addEventListener('click', function (event) {
    var tab = event.target.closest('[data-tmz-tab]');
    if (tab) {
      var root = tab.closest('[data-tmz]');
      if (root) { select(root, tab.getAttribute('data-tmz-tab')); }
      return;
    }

    var button = event.target.closest('[data-tmz-reanalyze]');
    if (!button) { return; }

    var csrf = document.querySelector('meta[name="csrf-token"]');
    button.disabled = true;
    button.textContent = 'Analyzing…';

    fetch(button.getAttribute('data-tmz-reanalyze'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
      }
    }).then(function (response) {
      if (!response.ok) { throw new Error('HTTP ' + response.status); }
      window.location.reload();
    }).catch(function () {
      button.disabled = false;
      button.textContent = 'Failed, retry';
    });
  });

  document.addEventListener('keydown', function (event) {
    var tab = event.target.closest && event.target.closest('[data-tmz-tab]');
    if (!tab || (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft')) { return; }
    var tabs = Array.prototype.slice.call(tab.parentNode.querySelectorAll('[data-tmz-tab]'));
    var next = tabs[(tabs.indexOf(tab) + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
    next.focus();
    select(tab.closest('[data-tmz]'), next.getAttribute('data-tmz-tab'));
  });
})();
