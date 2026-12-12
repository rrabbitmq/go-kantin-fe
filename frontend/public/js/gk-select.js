(function () {
  function closeAll(except) {
    document.querySelectorAll('.gk-select-menu').forEach(function (menu) {
      if (menu === except) return;
      menu.hidden = true;
      var btn = menu.parentElement && menu.parentElement.querySelector('.gk-select-btn');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    });
  }

  function sync(select) {
    var wrap = select.closest('.gk-select');
    if (!wrap) return;
    var label = wrap.querySelector('.gk-select-btn span');
    var menu = wrap.querySelector('.gk-select-menu');
    var selected = select.options[select.selectedIndex];
    if (label) label.textContent = selected ? selected.text : '';
    if (!menu) return;
    menu.querySelectorAll('button').forEach(function (button) {
      button.classList.toggle('is-selected', button.getAttribute('data-value') === select.value);
    });
  }

  function rebuild(select) {
    var wrap = select.closest('.gk-select');
    if (!wrap) return;
    var menu = wrap.querySelector('.gk-select-menu');
    if (!menu) return;
    menu.innerHTML = '';
    Array.prototype.forEach.call(select.options, function (option) {
      var item = document.createElement('li');
      var button = document.createElement('button');
      button.type = 'button';
      button.setAttribute('data-value', option.value);
      button.textContent = option.text;
      item.appendChild(button);
      menu.appendChild(item);
    });
    sync(select);
  }

  function enhance(select) {
    if (select.dataset.gkSelect === '1') {
      rebuild(select);
      return;
    }
    select.dataset.gkSelect = '1';

    var wrap = document.createElement('div');
    wrap.className = 'gk-select';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('gk-select-native');

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'gk-select-btn';
    button.setAttribute('aria-expanded', 'false');
    button.innerHTML = '<span></span><i class="fas fa-chevron-down" aria-hidden="true"></i>';

    var menu = document.createElement('ul');
    menu.className = 'gk-select-menu';
    menu.hidden = true;
    menu.setAttribute('role', 'listbox');

    wrap.appendChild(button);
    wrap.appendChild(menu);
    rebuild(select);

    button.addEventListener('click', function (event) {
      event.stopPropagation();
      var willOpen = menu.hidden;
      closeAll(menu);
      menu.hidden = !willOpen;
      button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    menu.addEventListener('click', function (event) {
      var choice = event.target.closest('button');
      if (!choice) return;
      select.value = choice.getAttribute('data-value') || '';
      select.dispatchEvent(new Event('change', { bubbles: true }));
      sync(select);
      menu.hidden = true;
      button.setAttribute('aria-expanded', 'false');
    });

    select.addEventListener('change', function () { sync(select); });
    select.addEventListener('gk-select-sync', function () { rebuild(select); });

    new MutationObserver(function () { rebuild(select); }).observe(select, {
      childList: true,
      subtree: true
    });
  }

  function enhanceAll(root) {
    (root || document).querySelectorAll('select.gk-admin-select').forEach(enhance);
  }

  window.gkEnhanceSelects = enhanceAll;

  if (window.jQuery) {
    var jqVal = window.jQuery.fn.val;
    window.jQuery.fn.val = function (value) {
      var result = jqVal.apply(this, arguments);
      if (arguments.length) {
        this.filter('select.gk-admin-select').each(function () {
          this.dispatchEvent(new Event('gk-select-sync'));
        });
      }
      return result;
    };
  }

  document.addEventListener('click', function (event) {
    if (event.target.closest('.gk-select')) return;
    closeAll(null);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { enhanceAll(document); });
  } else {
    enhanceAll(document);
  }
})();
