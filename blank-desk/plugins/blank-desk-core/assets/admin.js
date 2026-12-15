/**
 * Blank Desk admin shell (UI phase 1).
 * No jQuery. The menu works without this script; the script only adds group
 * headings and submits the top-bar edition/language form on change.
 */
(function () {
  'use strict';

  function topMenuItem() {
    var items = document.querySelectorAll('#adminmenu > li.menu-top');
    for (var i = 0; i < items.length; i++) {
      if (items[i].id === 'toplevel_page_bd') return items[i];
      var link = items[i].querySelector('a');
      var href = link ? (link.getAttribute('href') || '') : '';
      if (/[?&]page=bd(&|$)/.test(href)) return items[i];
    }
    return null;
  }

  function groupMenu() {
    var data = window.bdUi || {};
    if (!Array.isArray(data.nav) || data.nav.length === 0) return;
    var top = topMenuItem();
    if (!top) return;
    var sub = top.querySelector('.wp-submenu');
    if (!sub) return;

    var bySlug = {};
    var items = sub.querySelectorAll(':scope > li');
    for (var i = 0; i < items.length; i++) {
      var link = items[i].querySelector('a');
      if (!link) continue;
      var url;
      try { url = new URL(link.href, document.baseURI); } catch (e) { continue; }
      var slug = url.searchParams.get('page');
      if (slug) bySlug[slug] = items[i];
    }

    var frag = document.createDocumentFragment();
    var last = '';
    data.nav.forEach(function (row) {
      var li = bySlug[row.slug];
      if (!li) return;
      if (row.group !== last) {
        var heading = document.createElement('li');
        heading.className = 'bd-ui-nav-heading';
        heading.setAttribute('aria-hidden', 'true');
        heading.textContent = row.group;
        frag.appendChild(heading);
        last = row.group;
      }
      frag.appendChild(li);
      delete bySlug[row.slug];
    });
    Object.keys(bySlug).forEach(function (slug) { frag.appendChild(bySlug[slug]); });
    while (sub.firstChild) sub.removeChild(sub.firstChild);
    sub.appendChild(frag);
  }

  function prefs() {
    var forms = document.querySelectorAll('.bd-ui-global-selector');
    for (var f = 0; f < forms.length; f++) {
      (function (form) {
        var selects = form.querySelectorAll('select');
        for (var i = 0; i < selects.length; i++) {
          selects[i].addEventListener('change', function () {
            if (form.requestSubmit) form.requestSubmit();
          });
        }
      })(forms[f]);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { groupMenu(); prefs(); });
  } else {
    groupMenu();
    prefs();
  }
})();
