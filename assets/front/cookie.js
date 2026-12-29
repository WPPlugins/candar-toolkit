/**
 * Candar Toolkit: cookie consent (API §11.3, §19.5). Choice in the "candar_toolkit_consent" cookie: a1 = analytics accepted, a0 = not.
 * Google Analytics 4 loads from Google only after "a1". No inline script: settings come from #ctk-config.
 */
(function () {
  'use strict';

  var doc = document;
  var cfg = {};
  try {
    var el = doc.getElementById('ctk-config');
    cfg = (el ? JSON.parse(el.textContent) : {}).cookie || {};
  } catch (e) {
    cfg = {};
  }
  var NAME = cfg.name || 'candar_toolkit_consent';
  var banner = doc.querySelector('[data-ctk-cookie-banner]');
  var dialog = doc.querySelector('[data-ctk-cookie-dialog]');
  var gaLoaded = false;

  function read() {
    var m = doc.cookie.match(new RegExp('(?:^|; )' + NAME + '=(a[01])'));
    return m ? m[1] : '';
  }

  function write(v) {
    var d = new Date();
    d.setTime(d.getTime() + (cfg.days || 180) * 864e5);
    doc.cookie = NAME + '=' + v + '; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' + (cfg.secure ? '; Secure' : '');
  }

  function loadGa() {
    if (gaLoaded || !cfg.ga) { return; }
    gaLoaded = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    window.gtag('config', cfg.ga, { anonymize_ip: true });
    var s = doc.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(cfg.ga);
    doc.head.appendChild(s);
  }

  function dropGaCookies() {
    var host = window.location.hostname;
    var parts = host.split('.');
    var domains = ['', host, '.' + host];
    for (var i = 1; i < parts.length - 1; i++) { domains.push('.' + parts.slice(i).join('.')); }
    doc.cookie.split('; ').forEach(function (c) {
      var n = c.split('=')[0];
      if (!/^_ga/.test(n)) { return; }
      domains.forEach(function (dm) {
        doc.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (dm ? '; domain=' + dm : '');
      });
    });
  }

  function apply(v, changed) {
    if (cfg.ga) {
      window['ga-disable-' + cfg.ga] = v !== 'a1';
      if (v === 'a1') {
        loadGa();
      } else {
        dropGaCookies();
        if (changed && gaLoaded) { window.location.reload(); return; }
      }
    }
    if (changed) {
      doc.dispatchEvent(new CustomEvent('ctk:consent', { detail: { analytics: v === 'a1' } }));
    }
  }

  function choose(v) {
    write(v);
    if (banner) { banner.hidden = true; }
    apply(v, true);
  }

  function openDialog() {
    if (!dialog) { return false; }
    var box = dialog.querySelector('[data-ctk-cookie-analytics]');
    if (box) { box.checked = read() === 'a1'; }
    if (typeof dialog.showModal === 'function') { dialog.showModal(); } else { dialog.setAttribute('open', ''); }
    return true;
  }

  function closeDialog() {
    if (!dialog) { return; }
    if (typeof dialog.close === 'function') { dialog.close(); } else { dialog.removeAttribute('open'); }
  }

  doc.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-ctk-cookie-open],[data-ctk-cookie-accept],[data-ctk-cookie-reject],[data-ctk-cookie-ok],[data-ctk-cookie-prefs],[data-ctk-cookie-save],[data-ctk-cookie-close]') : null;
    if (!t) { return; }
    if (t.hasAttribute('data-ctk-cookie-open')) {
      if (cfg.mode === 'complianz') {
        var c = doc.querySelector('.cmplz-manage-consent');
        if (c) { e.preventDefault(); c.click(); }
        return;
      }
      if (openDialog()) { e.preventDefault(); }
      return;
    }
    e.preventDefault();
    if (t.hasAttribute('data-ctk-cookie-accept')) { choose('a1'); }
    else if (t.hasAttribute('data-ctk-cookie-reject') || t.hasAttribute('data-ctk-cookie-ok')) { choose('a0'); }
    else if (t.hasAttribute('data-ctk-cookie-prefs')) { openDialog(); }
    else if (t.hasAttribute('data-ctk-cookie-close')) { closeDialog(); }
    else if (t.hasAttribute('data-ctk-cookie-save')) {
      var box = dialog ? dialog.querySelector('[data-ctk-cookie-analytics]') : null;
      closeDialog();
      choose(box && box.checked ? 'a1' : 'a0');
    }
  });

  var current = read();
  if (cfg.mode === 'toolkit') {
    if (current) { apply(current, false); } else if (banner) { banner.hidden = false; }
  }
}());
