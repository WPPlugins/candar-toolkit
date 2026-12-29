/**
 * Candar Toolkit: product compare (API §11.3). The choice lives in the browser (localStorage "ctk_compare").
 * Buttons carry candar_toolkit_compare_attrs(); the bar and the notice are theme markup (data-ctk-compare-*).
 */
(function () {
  'use strict';

  var doc = document;
  var KEY = 'ctk_compare';
  var cfg = {};
  var hideTimer = null;

  doc.documentElement.classList.add('ctk-js');
  try {
    var el = doc.getElementById('ctk-config');
    cfg = (el ? JSON.parse(el.textContent) : {}).compare || {};
  } catch (e) {
    cfg = {};
  }
  var MAX = cfg.max || 4;

  function empty() {
    return { g: 0, gn: '', items: [] };
  }

  function read() {
    try {
      var v = JSON.parse(window.localStorage.getItem(KEY) || 'null');
      if (v && Array.isArray(v.items)) { return v; }
    } catch (e) { /* storage off */ }
    return empty();
  }

  function write(list) {
    try {
      if (list.items.length) {
        window.localStorage.setItem(KEY, JSON.stringify(list));
      } else {
        window.localStorage.removeItem(KEY);
      }
    } catch (e) { /* storage off */ }
  }

  function ids(list) {
    return list.items.map(function (i) { return i.id; });
  }

  function pageUrl(list) {
    if (!cfg.url) { return ''; }
    var url = new URL(cfg.url, location.href);
    if (list.items.length) { url.searchParams.set('ids', ids(list).join(',')); }
    return url.toString();
  }

  function all(sel, ctx) {
    return Array.prototype.slice.call((ctx || doc).querySelectorAll(sel));
  }

  function toast(message) {
    if (!message) { return; }
    all('[data-ctk-compare-toast]').forEach(function (t) {
      var m = t.querySelector('[data-ctk-compare-message]');
      if (m) { m.textContent = message; }
      t.hidden = false;
    });
    clearTimeout(hideTimer);
    hideTimer = setTimeout(function () {
      all('[data-ctk-compare-toast]').forEach(function (t) { t.hidden = true; });
    }, 6000);
  }

  function render(list) {
    var chosen = ids(list);
    all('[data-ctk-compare]').forEach(function (b) {
      var on = chosen.indexOf(parseInt(b.getAttribute('data-ctk-compare'), 10)) !== -1;
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.classList.toggle('is-active', on);
    });
    var has = list.items.length > 0;
    doc.documentElement.classList.toggle('has-cmp-bar', has);
    all('[data-ctk-compare-bar]').forEach(function (bar) {
      bar.hidden = !has;
      all('[data-ctk-compare-group]', bar).forEach(function (n) { n.textContent = list.gn || ''; });
      all('[data-ctk-compare-count]', bar).forEach(function (n) { n.textContent = list.items.length + '/' + MAX; });
      var tplItem = bar.querySelector('template[data-ctk-compare-item]');
      var tplEmpty = bar.querySelector('template[data-ctk-compare-empty]');
      all('[data-ctk-compare-list]', bar).forEach(function (ul) {
        while (ul.firstChild) { ul.removeChild(ul.firstChild); }
        list.items.forEach(function (item) {
          if (!tplItem) { return; }
          var frag = tplItem.content.cloneNode(true);
          var link = frag.querySelector('[data-ctk-compare-link]');
          var img = frag.querySelector('[data-ctk-compare-image]');
          var name = frag.querySelector('[data-ctk-compare-name]');
          var rm = frag.querySelector('[data-ctk-compare-remove]');
          if (link) { link.setAttribute('href', item.u || '#'); }
          if (img) {
            if (item.i) { img.setAttribute('src', item.i); } else { img.parentNode.removeChild(img); }
          }
          if (name) { name.textContent = item.n || ''; }
          if (rm) {
            rm.setAttribute('data-ctk-compare-remove', String(item.id));
            if (item.n) { rm.setAttribute('title', item.n); }
          }
          ul.appendChild(frag);
        });
        for (var i = list.items.length; i < MAX && tplEmpty; i++) {
          ul.appendChild(tplEmpty.content.cloneNode(true));
        }
      });
    });
    all('a[data-ctk-compare-go]').forEach(function (a) {
      a.setAttribute('href', pageUrl(list) || a.getAttribute('href'));
      if (list.items.length < 2) { a.setAttribute('aria-disabled', 'true'); } else { a.removeAttribute('aria-disabled'); }
    });
  }

  function changed(list, message) {
    write(list);
    render(list);
    toast(message);
    doc.dispatchEvent(new CustomEvent('ctk:compare-change', { detail: { ids: ids(list), group: list.g, message: message || '' } }));
  }

  function toggle(button) {
    var id = parseInt(button.getAttribute('data-ctk-compare'), 10);
    var info = {};
    try { info = JSON.parse(button.getAttribute('data-ctk-compare-info') || '{}'); } catch (e) { info = {}; }
    if (!id) { return; }
    var list = read();
    var at = ids(list).indexOf(id);
    if (at !== -1) {
      list.items.splice(at, 1);
      changed(list.items.length ? list : empty(), '');
      return;
    }
    var item = { id: id, n: info.n || '', u: info.u || '', i: info.i || '' };
    if (list.items.length && list.g && info.g && list.g !== info.g) {
      changed({ g: info.g, gn: info.gn || '', items: [item] }, cfg.msgOther || '');
      return;
    }
    if (list.items.length >= MAX) {
      toast(cfg.msgFull || '');
      return;
    }
    list.g = info.g || list.g;
    list.gn = info.gn || list.gn;
    list.items.push(item);
    changed(list, '');
  }

  doc.addEventListener('click', function (e) {
    var t = e.target;
    if (!t.closest) { return; }
    var button = t.closest('[data-ctk-compare]');
    if (button && button.tagName !== 'A') {
      e.preventDefault();
      toggle(button);
      return;
    }
    var rm = t.closest('[data-ctk-compare-remove]');
    if (rm) {
      var id = parseInt(rm.getAttribute('data-ctk-compare-remove'), 10);
      var list = read();
      list.items = list.items.filter(function (i) { return i.id !== id; });
      changed(list.items.length ? list : empty(), '');
      if (rm.tagName !== 'A') { e.preventDefault(); }
      return; // A link (compare page) goes on to the address without this product.
    }
    if (t.closest('[data-ctk-compare-clear]')) {
      var clear = t.closest('[data-ctk-compare-clear]');
      changed(empty(), '');
      if (clear.tagName !== 'A') { e.preventDefault(); }
      return;
    }
    var go = t.closest('a[data-ctk-compare-go]');
    if (go && read().items.length < 2) {
      e.preventDefault();
      toast(cfg.msgMin || '');
      return;
    }
    if (t.closest('[data-ctk-compare-toast-close]')) {
      all('[data-ctk-compare-toast]').forEach(function (n) { n.hidden = true; });
    }
  });

  window.addEventListener('storage', function (e) {
    if (e.key === KEY) { render(read()); }
  });
  doc.addEventListener('ctk:filters-updated', function () { render(read()); });

  /* Compare page: the products in the address win; without ?ids= the stored choice is opened. */
  if (cfg.page && cfg.current) {
    if (cfg.current.asked) {
      var cur = { g: cfg.current.g, gn: cfg.current.gn, items: cfg.current.items || [] };
      write(cur.items.length ? cur : empty());
    } else if (read().items.length) {
      location.replace(pageUrl(read()));
      return;
    }
  }
  render(read());
}());
