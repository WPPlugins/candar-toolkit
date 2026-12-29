/**
 * Candar Toolkit: product filters without page reloads (API §11.3).
 * Form [data-ctk-filters] (GET). The page parts [data-ctk-filters], [data-ctk-results], [data-ctk-count],
 * [data-ctk-count-text], [data-ctk-chips] and [data-ctk-swap="name"] are replaced from the loaded page.
 * Without JavaScript the form is sent as a normal GET request.
 */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var PARTS = ['[data-ctk-filters]', '[data-ctk-results]', '[data-ctk-count]', '[data-ctk-count-text]', '[data-ctk-chips]'];
  var controller = null;

  root.classList.add('ctk-js');

  function forms() {
    return doc.querySelectorAll('form[data-ctk-filters]');
  }

  /* The submit button is only needed without JavaScript. */
  function prepare() {
    Array.prototype.forEach.call(forms(), function (form) {
      Array.prototype.forEach.call(form.querySelectorAll('[type="submit"]'), function (b) {
        b.hidden = true;
      });
    });
  }

  /* Address of the form: groups as key=a,b; the current orderby stays. */
  function formUrl(form) {
    var url = new URL(form.getAttribute('action') || location.href, location.href);
    var values = {};
    var order = [];
    Array.prototype.forEach.call(form.elements, function (f) {
      if (!f.name || f.disabled || f.type === 'submit' || f.type === 'button') { return; }
      if ((f.type === 'checkbox' || f.type === 'radio') && !f.checked) { return; }
      if (f.value === '') { return; }
      var key = f.name.replace(/\[\]$/, '');
      if (!values[key]) { values[key] = []; order.push(key); }
      if (values[key].indexOf(f.value) === -1) { values[key].push(f.value); }
    });
    url.search = '';
    var current = new URL(location.href);
    var orderby = current.searchParams.get('orderby');
    order.forEach(function (key) { url.searchParams.set(key, values[key].join(',')); });
    if (orderby && !url.searchParams.has('orderby')) { url.searchParams.set('orderby', orderby); }
    return url.toString();
  }

  function openGroups() {
    var open = [];
    Array.prototype.forEach.call(doc.querySelectorAll('[data-ctk-filters] details[open]'), function (d) {
      var input = d.querySelector('input[name]');
      if (input) { open.push(input.name); }
    });
    return open;
  }

  function reopen(names) {
    Array.prototype.forEach.call(doc.querySelectorAll('[data-ctk-filters] details'), function (d) {
      var input = d.querySelector('input[name]');
      if (input && names.indexOf(input.name) !== -1) { d.open = true; }
    });
  }

  function swap(fresh) {
    var selectors = PARTS.slice();
    Array.prototype.forEach.call(fresh.querySelectorAll('[data-ctk-swap]'), function (n) {
      selectors.push('[data-ctk-swap="' + n.getAttribute('data-ctk-swap').replace(/"/g, '') + '"]');
    });
    selectors.forEach(function (sel) {
      var olds = doc.querySelectorAll(sel);
      var news = fresh.querySelectorAll(sel);
      Array.prototype.forEach.call(olds, function (old, i) {
        if (news[i]) {
          old.replaceWith(doc.importNode(news[i], true));
        }
      });
    });
  }

  function busy(on) {
    Array.prototype.forEach.call(doc.querySelectorAll('[data-ctk-results]'), function (r) {
      if (on) { r.setAttribute('aria-busy', 'true'); } else { r.removeAttribute('aria-busy'); }
    });
  }

  function load(url, push, scroll) {
    if (controller) { controller.abort(); }
    controller = typeof AbortController === 'function' ? new AbortController() : null;
    busy(true);
    var open = openGroups();
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }, signal: controller ? controller.signal : undefined })
      .then(function (r) {
        if (!r.ok && r.status !== 404) { throw new Error(String(r.status)); }
        return r.text();
      })
      .then(function (html) {
        var fresh = new DOMParser().parseFromString(html, 'text/html');
        swap(fresh);
        if (fresh.title) { doc.title = fresh.title; }
        if (push) { history.pushState({ ctk: 1 }, '', url); }
        reopen(open);
        prepare();
        busy(false);
        if (scroll) {
          var res = doc.querySelector('[data-ctk-results]');
          if (res && res.getBoundingClientRect().top < 0) { res.scrollIntoView({ block: 'start' }); }
        }
        doc.dispatchEvent(new CustomEvent('ctk:filters-updated', { detail: { url: url } }));
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') { return; }
        busy(false);
        location.href = url; // Fall back to a normal page load.
      });
  }

  /* Links that load the list again: chips, clear, option links, pagination inside the results. */
  function isListLink(a) {
    if (!a || !a.href || a.target || a.hasAttribute('download')) { return false; }
    var url;
    try { url = new URL(a.href, location.href); } catch (e) { return false; }
    if (url.origin !== location.origin) { return false; }
    if (a.hasAttribute('data-ctk-filter-link')) { return true; }
    return !!a.closest('[data-ctk-filters], [data-ctk-chips], [data-ctk-results]') && !a.closest('[data-ctk-compare], .ctk-no-ajax') && sameList(url);
  }

  function sameList(url) {
    var form = forms()[0];
    var base = new URL(form ? (form.getAttribute('action') || location.href) : location.href, location.href);
    var path = url.pathname.replace(/\/page\/\d+\/?$/, '/').replace(/\/?$/, '/');
    return path === base.pathname.replace(/\/?$/, '/');
  }

  doc.addEventListener('change', function (e) {
    var form = e.target && e.target.form;
    if (form && form.hasAttribute('data-ctk-filters') && window.fetch) {
      load(formUrl(form), true, false);
    }
  });

  doc.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.hasAttribute && form.hasAttribute('data-ctk-filters') && window.fetch) {
      e.preventDefault();
      load(formUrl(form), true, false);
    }
  });

  doc.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || !window.fetch) { return; }
    var a = e.target.closest && e.target.closest('a[href]');
    if (a && isListLink(a)) {
      e.preventDefault();
      load(a.href, true, true);
      return;
    }
    var opener = e.target.closest && e.target.closest('[data-ctk-filters-open], [data-ctk-filters-close]');
    if (opener) {
      var id = opener.getAttribute('aria-controls');
      var panel = id ? doc.getElementById(id) : null;
      if (!panel) { return; }
      var open = opener.hasAttribute('data-ctk-filters-open') ? !panel.classList.contains('is-open') : false;
      panel.classList.toggle('is-open', open);
      Array.prototype.forEach.call(doc.querySelectorAll('[data-ctk-filters-open][aria-controls="' + id + '"]'), function (b) {
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }
  });

  window.addEventListener('popstate', function () {
    if (forms().length) { load(location.href, false, false); }
  });

  prepare();
}());
