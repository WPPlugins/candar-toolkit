/* Candar Toolkit admin screens: tabs, conditional fields, repeaters (add, duplicate, move, drag and drop, open / close),
   section lists, managed lists, media picker, colour palette, icon picker, searchable select, "Add to list", bulk paste.
   Without JavaScript every screen is a plain form. */
(function ($) {
  'use strict';

  var C = window.candarToolkitAdmin || { i18n: {}, icons: [] };
  var T = C.i18n || {};
  var counter = Date.now();

  function esc(s) { return $('<span>').text(String(s == null ? '' : s)).html(); }

  /* ------------------------------------------------------------ Tabs
     Panels [data-ctk-panel]; #tab-<id> or the id of a field inside a panel opens that tab. After saving, the same tab. */
  function openTab(id, focus) {
    var nav = $('.ctk-tabs');
    if (!nav.length) { return; }
    var panel = $('[data-ctk-panel="' + id + '"]');
    if (!panel.length || nav.find('[data-ctk-tab="' + id + '"]').prop('hidden')) {
      id = nav.find('.nav-tab:not([hidden])').first().data('ctkTab');
      panel = $('[data-ctk-panel="' + id + '"]');
    }
    $('[data-ctk-panel]').prop('hidden', true);
    $('[data-ctk-panel-extra]').each(function () { $(this).prop('hidden', String($(this).data('ctkPanelExtra')) !== String(id)); });
    panel.prop('hidden', false);
    nav.find('.nav-tab').removeClass('nav-tab-active').attr({ 'aria-selected': 'false', tabindex: '-1' });
    var tab = nav.find('[data-ctk-tab="' + id + '"]').addClass('nav-tab-active').attr({ 'aria-selected': 'true', tabindex: '0' });
    $('.ctk-current-tab').val(id);
    if (focus) { tab.trigger('focus'); }
  }
  function tabFromHash() {
    var h = decodeURIComponent(location.hash || '').replace(/^#/, '');
    if (!h) { return null; }
    if (h.indexOf('tab-') === 0) { return h.slice(4); }
    var el = document.getElementById(h);
    var p = el ? $(el).closest('[data-ctk-panel]') : $();
    return p.length ? p.data('ctkPanel') : null;
  }
  $(function () {
    if (!$('.ctk-tabs').length) { return; }
    $('.ctk-wrap').addClass('ctk-tabbed');
    openTab(tabFromHash() || $('.ctk-tabs .nav-tab').first().data('ctkTab'));
  });
  $(document).on('click', '.ctk-tabs .nav-tab', function (e) {
    e.preventDefault();
    var id = $(this).data('ctkTab');
    openTab(id);
    if (history.replaceState) { history.replaceState(null, '', '#tab-' + id); }
  });
  $(document).on('keydown', '.ctk-tabs .nav-tab', function (e) {
    var tabs = $('.ctk-tabs .nav-tab:not([hidden])'), i = tabs.index(this), next = null;
    if (e.key === 'ArrowRight') { next = tabs.eq((i + 1) % tabs.length); }
    if (e.key === 'ArrowLeft') { next = tabs.eq((i - 1 + tabs.length) % tabs.length); }
    if (e.key === 'Home') { next = tabs.first(); }
    if (e.key === 'End') { next = tabs.last(); }
    if (next) { e.preventDefault(); next.trigger('click').trigger('focus'); }
  });
  $(window).on('hashchange', function () { var id = tabFromHash(); if (id) { openTab(id); } });

  /* ------------------------------------------------------------ Conditions: data-ctk-if='{"field":"x","values":["1"],"not":false}'
     Inside a row the field is looked up in the same row, otherwise in the form. */
  function fieldValue(wrap) {
    var cb = wrap.find('input[type=checkbox]').first();
    if (cb.length && !wrap.find('select, input[type=text], input[type=radio]').length) { return cb.is(':checked') ? '1' : '0'; }
    var radio = wrap.find('input[type=radio]');
    if (radio.length) { return String(radio.filter(':checked').val() || ''); }
    var el = wrap.find('select, input[type=text], input[type=email], input[type=number], textarea').first();
    var v = el.val();
    return $.isArray(v) ? (v[0] || '') : String(v == null ? '' : v);
  }
  function conditions(root) {
    $(root || document).find('[data-ctk-if]').each(function () {
      var el = $(this), c = el.data('ctkIf'), row = el.parent().closest('.ctk-row'), wrap;
      if (row.length) {
        wrap = row.children('.ctk-row__fields').children('[data-ctk-key="' + c.field + '"]');
      } else {
        wrap = el.closest('form').find('.ctk-field[data-ctk-key="' + c.field + '"]').first();
      }
      if (!wrap.length) { return; }
      var hit = c.values.indexOf(fieldValue(wrap)) > -1;
      el.prop('hidden', c.not ? hit : !hit);
    });
    // A tab whose cards are all hidden is hidden too.
    $('[data-ctk-panel]').each(function () {
      var cards = $(this).children('.ctk-card'), hidden = cards.length && cards.filter('[hidden]').length === cards.length;
      $('.ctk-tabs [data-ctk-tab="' + $(this).data('ctkPanel') + '"]').prop('hidden', !!hidden);
      if (hidden && !$(this).prop('hidden')) { openTab(null); }
    });
  }
  $(function () { conditions(); });
  $(document).on('change input', '.ctk-form :input, .ctk-fields-box :input', function () { conditions(); });

  /* ------------------------------------------------------------ Unsaved changes */
  var dirty = false;
  $(document).on('change input', '.ctk-form :input', function () { dirty = true; });
  $(document).on('submit', '.ctk-form', function () { dirty = false; });
  $(document).on('submit', '.ctk-reset-form', function (e) {
    if (!$(this).find('input[type=checkbox]:checked').length) { e.preventDefault(); return; }
    if (!window.confirm(T.confirmReset || '')) { e.preventDefault(); }
  });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = T.unsaved || ''; } });
  // A validation error in a closed row or a hidden tab opens it.
  document.addEventListener('invalid', function (e) {
    var t = $(e.target);
    t.closest('.ctk-row.is-closed').removeClass('is-closed').find('.ctk-row__toggle').first().attr('aria-expanded', 'true');
    var p = t.closest('[data-ctk-panel]');
    if (p.length && p.prop('hidden')) { openTab(p.data('ctkPanel')); }
  }, true);

  /* ------------------------------------------------------------ Repeaters, section lists, managed lists */
  function renameRow(row, rep, key) {
    var base = rep.data('ctkName');
    var re = function (v) { return v.indexOf(base + '[') === 0 ? base + v.slice(base.length).replace(/^\[[^\]]*\]/, '[' + key + ']') : v; };
    row.find('[name]').each(function () { this.name = re(this.name); this.removeAttribute('id'); });
    // Nested lists (a repeater inside a page section): their base name and row template move with the row.
    row.find('.ctk-rep[data-ctk-name]').each(function () {
      var old = $(this).attr('data-ctk-name'), nu = re(old);
      $(this).attr('data-ctk-name', nu).removeData('ctkName');
      $(this).children('template').each(function () { this.innerHTML = this.innerHTML.split(old + '[').join(nu + '['); });
    });
  }
  function fromTemplate(tpl) {
    var ph = tpl.getAttribute('data-ctk-ph') || '__i__';
    var html = tpl.innerHTML.split(ph).join('n' + (counter++));
    return $($.parseHTML($.trim(html))).filter('.ctk-row');
  }
  function prepare(row) {
    row.removeClass('is-closed').find('.ctk-row__toggle').first().attr('aria-expanded', 'true');
    setupColors(row); setupIcons(row); setupSearchSelects(row); conditions(row); listButtons(row);
  }
  function full(rep) {
    var max = parseInt(rep.data('ctkMax'), 10) || 500;
    if (rep.children('.ctk-rep__rows').children('.ctk-row').length >= max) { window.alert(T.maxRows || ''); return true; }
    return false;
  }
  $(document).on('click', '.ctk-rep__add', function () {
    var rep = $(this).closest('.ctk-rep'), tpl = rep.children('template.ctk-rep__template')[0];
    if (!tpl || full(rep)) { return; }
    var row = fromTemplate(tpl), last = rep.children('.ctk-rep__rows').children('.ctk-row').last();
    // carry: the new row takes these values from the row above (e.g. the spec group).
    String(rep.attr('data-ctk-carry') || '').split(',').forEach(function (k) {
      if (!k || !last.length) { return; }
      var pick = function (r) { return r.find('[name$="[' + k + ']"]').first(); };
      var from = pick(last), to = pick(row), v = from.val();
      if (!from.length || !to.length || !v) { return; }
      if (to.is('select') && !to.find('option').filter(function () { return this.value === v; }).length) { to.append($('<option>').val(v).text(v)); }
      to.val(v);
    });
    rep.children('.ctk-rep__rows').append(row);
    prepare(row);
    row.find(':input:visible').not('button, [type=hidden]').first().trigger('focus');
    dirty = true;
  });
  $(document).on('click', '.ctk-sections__add-button', function () {
    var rep = $(this).closest('.ctk-sections'), kind = rep.find('.ctk-sections__kind').val();
    var tpl = rep.find('.ctk-sections__templates template').filter(function () { return $(this).attr('data-ctk-kind') === kind; })[0];
    if (!tpl || full(rep)) { return; }
    var row = fromTemplate(tpl);
    rep.children('.ctk-rep__rows').append(row);
    prepare(row);
    singleKinds(rep);
    row[0].scrollIntoView({ block: 'nearest' });
    dirty = true;
  });
  function singleKinds(rep) {
    rep.find('.ctk-sections__templates template[data-ctk-single]').each(function () {
      var kind = $(this).attr('data-ctk-kind');
      var used = rep.children('.ctk-rep__rows').children('.ctk-row[data-ctk-kind="' + kind + '"]').length > 0;
      rep.find('.ctk-sections__kind option[value="' + kind + '"]').prop('disabled', used);
    });
    var sel = rep.find('.ctk-sections__kind');
    if (sel.find('option:selected').prop('disabled')) { sel.val(sel.find('option:not(:disabled)').first().val()); }
  }
  $(function () { $('.ctk-sections').each(function () { singleKinds($(this)); }); });
  $(document).on('change', '.ctk-section__show input[type=checkbox]', function () { $(this).closest('.ctk-section').toggleClass('is-hidden', !this.checked); });

  $(document).on('click', '.ctk-row__delete', function () {
    var row = $(this).closest('.ctk-row'), rep = row.closest('.ctk-rep');
    row.remove();
    if (rep.hasClass('ctk-sections')) { singleKinds(rep); }
    dirty = true;
  });
  $(document).on('click', '.ctk-row__up', function () { var r = $(this).closest('.ctk-row'); r.prev('.ctk-row').before(r); sorted(r.parent()); });
  $(document).on('click', '.ctk-row__down', function () { var r = $(this).closest('.ctk-row'); r.next('.ctk-row').after(r); sorted(r.parent()); });
  $(document).on('click', '.ctk-row__copy', function () {
    var row = $(this).closest('.ctk-row'), rep = row.closest('.ctk-rep');
    if (rep.hasClass('ctk-sections') && row.closest('.ctk-sections').find('template[data-ctk-kind="' + row.attr('data-ctk-kind') + '"][data-ctk-single]').length) { return; }
    if (full(rep)) { return; }
    $('.ctk-palette').remove();
    var copy = row.clone(false), a = row.find(':input'), b = copy.find(':input');
    b.each(function (i) {
      var o = a.eq(i);
      if (o.is(':checkbox, :radio')) { this.checked = o.prop('checked'); } else if (this.tagName === 'SELECT') { $(this).val(o.val()); } else if (this.tagName !== 'BUTTON') { this.value = o.val(); }
    });
    copy.find('.ctk-icon-picker-button, .ctk-search-select__box, .ctk-listadd').remove();
    copy.find('.ctk-icon-field__input').prop('hidden', false);
    copy.find('.ctk-section__id, .ctk-section__ref').val('');
    copy.find('.ctk-list__orig').val('');
    renameRow(copy, rep, 'n' + (counter++));
    row.after(copy);
    prepare(copy);
    dirty = true;
  });
  $(document).on('click', '.ctk-row__toggle', function () {
    var row = $(this).closest('.ctk-row'), close = !row.hasClass('is-closed');
    row.toggleClass('is-closed', close);
    $(this).attr('aria-expanded', close ? 'false' : 'true');
  });
  $(document).on('click', '[data-ctk-all]', function () {
    var close = $(this).data('ctkAll') === 'close';
    $(this).closest('.ctk-rep').children('.ctk-rep__rows').children('.ctk-row').toggleClass('is-closed', close)
      .children('.ctk-row__head').find('.ctk-row__toggle').attr('aria-expanded', close ? 'false' : 'true');
  });
  // Summary in the row head: first filled summary field (option label for selects).
  $(document).on('input change', '[data-ctk-summary] :input', function () {
    var row = $(this).closest('.ctk-row'), text = '';
    row.children('.ctk-row__fields').children('[data-ctk-summary]').sort(function (a, b) { return $(a).data('ctkSummary') - $(b).data('ctkSummary'); }).each(function () {
      var el = $(this).find('select, input[type=text], textarea').first(), v = $.trim(el.val() || '');
      if (v && el.is('select')) { v = $.trim(el.find('option:selected').text()); }
      if (v) { text = v; return false; }
    });
    row.children('.ctk-row__head').find('.ctk-row__summary').text(text);
  });
  function sorted(list) { dirty = true; list.trigger('ctk:sorted'); }

  /* ------------------------------------------------------------ Drag and drop for every sortable list.
     A row is dragged by its handle, or with a mouse by its head strip. The order in the DOM is the order that is saved. */
  var drag = null, lastDrag = 0, lastRow = null;
  function siblings(el) { return $(el.parentNode).children('.ctk-row').get(); }
  function interactive(t) { return $(t).closest('input, select, textarea, a, label, .ctk-row__tools, .ctk-row__toggle').length > 0; }
  $(document).on('pointerdown', '.ctk-row__handle, .ctk-row__head', function (e) {
    if (e.button !== 0 || drag) { return; }
    var onHandle = $(e.target).closest('.ctk-row__handle').length > 0;
    if (!onHandle && (e.pointerType !== 'mouse' || interactive(e.target))) { return; }
    var row = $(e.target).closest('.ctk-row')[0];
    if (!row || siblings(row).length < 2) { return; }
    if (onHandle) { e.preventDefault(); }
    e.stopPropagation();
    drag = { row: row, x: e.clientX, y: e.clientY, started: false, threshold: onHandle ? 3 : 6, id: e.pointerId, speed: 0 };
  });
  function dragStart() {
    drag.started = true;
    drag.row.classList.add('is-dragging');
    document.documentElement.classList.add('ctk-dragging');
    var step = function () {
      if (!drag || !drag.started) { return; }
      if (drag.speed) { window.scrollBy(0, drag.speed); }
      drag.raf = window.requestAnimationFrame(step);
    };
    drag.raf = window.requestAnimationFrame(step);
  }
  document.addEventListener('pointermove', function (e) {
    if (!drag || e.pointerId !== drag.id) { return; }
    if (!drag.started) {
      if (Math.abs(e.clientX - drag.x) + Math.abs(e.clientY - drag.y) < drag.threshold) { return; }
      dragStart();
    }
    e.preventDefault();
    var row = drag.row, list = siblings(row), i = list.indexOf(row), r0 = row.getBoundingClientRect();
    drag.speed = e.clientY < 70 ? -14 : (e.clientY > window.innerHeight - 70 ? 14 : 0);
    for (var j = 0; j < list.length; j++) {
      if (list[j] === row) { continue; }
      var r = list[j].getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) { continue; }
      var horizontal = Math.abs(r.top - r0.top) < 6; // Same line in a multi column list.
      var mid = horizontal ? r.left + r.width / 2 : r.top + r.height / 2, p = horizontal ? e.clientX : e.clientY;
      if (j > i && p > mid) { list[j].after(row); } else if (j < i && p < mid) { list[j].before(row); }
      break;
    }
  }, { passive: false });
  function dragEnd() {
    if (!drag) { return; }
    var d = drag; drag = null;
    if (d.raf) { window.cancelAnimationFrame(d.raf); }
    if (!d.started) { return; }
    d.row.classList.remove('is-dragging');
    document.documentElement.classList.remove('ctk-dragging');
    lastDrag = Date.now(); lastRow = d.row;
    sorted($(d.row.parentNode));
  }
  document.addEventListener('pointerup', dragEnd);
  document.addEventListener('pointercancel', dragEnd);
  // The click at the end of a drag must not open or close the row.
  document.addEventListener('click', function (e) { if (lastRow && Date.now() - lastDrag < 350 && lastRow.contains(e.target)) { e.preventDefault(); e.stopPropagation(); } }, true);
  $(document).on('keydown', '.ctk-row__handle', function (e) {
    if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') { return; }
    e.preventDefault();
    var row = $(this).closest('.ctk-row');
    if (e.key === 'ArrowUp') { row.prev('.ctk-row').before(row); } else { row.next('.ctk-row').after(row); }
    $(this).trigger('focus');
    sorted(row.parent());
  });
  $(document).on('click', '.ctk-row__handle', function (e) { e.preventDefault(); e.stopPropagation(); });

  /* ------------------------------------------------------------ Bulk paste into a compact repeater */
  $(document).on('click', '.ctk-rep__paste-open', function () { var p = $(this).closest('.ctk-rep').children('.ctk-paste'); p.prop('hidden', !p.prop('hidden')); p.find('textarea').trigger('focus'); });
  function pasteLines(text) {
    var out = [], group = '';
    String(text || '').split(/\r\n|\r|\n/).forEach(function (line) {
      var l = $.trim(line);
      if (!l) { return; }
      var g = l.match(/^#\s*(.+)$/) || l.match(/^([^:|\t]+):\s*$/);
      if (g) { group = $.trim(g[1]); return; }
      var parts = l.indexOf('\t') > -1 ? l.split('\t') : (l.indexOf(' | ') > -1 ? l.split(' | ') : (l.indexOf(': ') > -1 ? [l.slice(0, l.indexOf(': ')), l.slice(l.indexOf(': ') + 2)] : [l]));
      out.push({ group: group, parts: parts.map(function (x) { return $.trim(x); }) });
    });
    return out;
  }
  $(document).on('click', '.ctk-paste__add', function () {
    var box = $(this).closest('.ctk-paste'), rep = box.closest('.ctk-rep'), rows = rep.children('.ctk-rep__rows'), tpl = rep.children('template.ctk-rep__template')[0];
    var lines = pasteLines(box.find('textarea').val());
    if (!lines.length || !tpl) { return; }
    if (box.find('.ctk-paste__replace').is(':checked')) { rows.empty(); }
    lines.forEach(function (ln) {
      var row = fromTemplate(tpl), inputs = row.children('.ctk-row__fields').children('.ctk-row__field').filter(function () {
        return $(this).find('input[type=text], select').length > 0 && !$(this).hasClass('ctk-row__field--icon');
      });
      var values = inputs.length > ln.parts.length && ln.group ? [ln.group].concat(ln.parts) : ln.parts;
      inputs.each(function (i) {
        if (i >= values.length) { return; }
        var el = $(this).find('input[type=text], select').first(), v = values[i];
        if (el.is('select') && v && !el.find('option').filter(function () { return this.value === v; }).length) { el.append($('<option>').val(v).text(v)); }
        el.val(v);
      });
      rows.append(row);
      prepare(row);
    });
    box.find('textarea').val('');
    box.find('.ctk-paste__result').text((T.rowsAdded || '%d').replace('%d', lines.length));
    dirty = true;
  });

  /* ------------------------------------------------------------ Media picker */
  $(document).on('click', '.ctk-media__select', function (e) {
    e.preventDefault();
    var box = $(this).closest('.ctk-media'), image = box.data('ctkMedia') === 'image';
    var frame = wp.media({ title: image ? T.selectImage : T.selectFile, library: image ? { type: 'image' } : {}, multiple: false, button: { text: T.use } });
    frame.on('select', function () {
      var a = frame.state().get('selection').first().toJSON();
      box.find('input[type=hidden]').val(a.id).trigger('change');
      var prev = box.find('.ctk-media__preview').empty();
      if (image) {
        var u = (a.sizes && (a.sizes.medium || a.sizes.thumbnail || a.sizes.full) || a).url;
        prev.append($('<img alt="">').attr('src', u));
      } else {
        prev.append($('<span class="ctk-media__file">').text(a.filename || a.title || ''));
      }
      box.find('.ctk-media__remove').prop('hidden', false);
    });
    frame.open();
  });
  $(document).on('click', '.ctk-media__remove', function () {
    var box = $(this).closest('.ctk-media');
    box.find('input[type=hidden]').val('').trigger('change');
    box.find('.ctk-media__preview').empty();
    $(this).prop('hidden', true);
  });

  /* ------------------------------------------------------------ Colour field: in-page palette (no browser colour window) */
  var PRESETS = ['#C8202A', '#D7262E', '#A8171F', '#FF6A70', '#16235A', '#0E1633', '#1665C2', '#0F766E',
    '#15803D', '#6646D0', '#C25E0A', '#BE185D', '#334155', '#596175', '#DCDFE7', '#F3F4F7', '#FFFFFF', '#1B2133', '#000000'];
  function hex(v) { v = $.trim(v || '').toUpperCase(); if (/^[0-9A-F]{6}$/.test(v)) { v = '#' + v; } if (/^#[0-9A-F]{3}$/.test(v)) { v = '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3]; } return /^#[0-9A-F]{6}$/.test(v) ? v : ''; }
  function rgb2hsv(h) {
    var r = parseInt(h.substr(1, 2), 16) / 255, g = parseInt(h.substr(3, 2), 16) / 255, b = parseInt(h.substr(5, 2), 16) / 255, mx = Math.max(r, g, b), mn = Math.min(r, g, b), d = mx - mn, hh = 0;
    if (d) { hh = mx === r ? ((g - b) / d) % 6 : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; hh *= 60; if (hh < 0) { hh += 360; } }
    return [hh, mx ? d / mx : 0, mx];
  }
  function hsv2hex(h, s, v) { var f = function (n) { var k = (n + h / 60) % 6, c = v - v * s * Math.max(0, Math.min(k, 4 - k, 1)); return ('0' + Math.round(c * 255).toString(16)).slice(-2); }; return ('#' + f(5) + f(3) + f(1)).toUpperCase(); }
  function setupColors(root) {
    $(root || document).find('.ctk-color').each(function () {
      var v = hex($(this).find('.ctk-color__value').val());
      $(this).find('.ctk-color__swatch').css('background', v || 'transparent').toggleClass('is-empty', !v);
    });
  }
  $(function () { setupColors(); });
  function closePalette() { $('.ctk-palette').remove(); $('.ctk-color__swatch[aria-expanded=true]').attr('aria-expanded', 'false'); }
  $(document).on('input change', '.ctk-color__value', function () { var v = hex(this.value); $(this).siblings('.ctk-color__swatch').css('background', v || 'transparent').toggleClass('is-empty', !v); });
  $(document).on('blur', '.ctk-color__value', function () { var v = hex(this.value); if (v) { this.value = v; } });
  $(document).on('click', '.ctk-color__swatch', function (e) {
    e.stopPropagation();
    var box = $(this).closest('.ctk-color'), input = box.find('.ctk-color__value'), open = box.find('.ctk-palette').length;
    closePalette();
    if (open) { return; }
    $(this).attr('aria-expanded', 'true');
    var hsv = rgb2hsv(hex(input.val()) || hex(input.data('default')) || '#C8202A');
    var p = $('<div class="ctk-palette" role="dialog"><div class="ctk-palette__sv"><span></span></div><div class="ctk-palette__hue"><span></span></div><div class="ctk-palette__presets"></div><div class="ctk-palette__foot"><input type="text" maxlength="7" spellcheck="false" aria-label="HEX"><button type="button" class="button-link ctk-palette__default"></button><button type="button" class="button button-primary ctk-palette__done"></button></div></div>');
    p.attr('aria-label', T.chooseColor || '');
    p.find('.ctk-palette__default').text(T['default'] || '');
    p.find('.ctk-palette__done').text(T.done || '');
    PRESETS.forEach(function (c) { $('<button type="button" class="ctk-palette__preset">').css('background', c).attr({ title: c, 'aria-label': c, 'data-color': c }).appendTo(p.find('.ctk-palette__presets')); });
    if (!hex(input.data('default'))) { p.find('.ctk-palette__default').remove(); }
    box.append(p);
    function draw(write) {
      var h = hsv2hex(hsv[0], hsv[1], hsv[2]);
      p.find('.ctk-palette__sv').css('background-color', hsv2hex(hsv[0], 1, 1));
      p.find('.ctk-palette__sv span').css({ left: (hsv[1] * 100) + '%', top: ((1 - hsv[2]) * 100) + '%', background: h });
      p.find('.ctk-palette__hue span').css('left', (hsv[0] / 360 * 100) + '%');
      if (write !== false) { p.find('.ctk-palette__foot input').val(h); input.val(h).trigger('change'); }
    }
    draw(false); p.find('.ctk-palette__foot input').val(hex(input.val()));
    function track(el, fn) {
      el.on('pointerdown', function (ev) {
        ev.preventDefault();
        if (el[0].setPointerCapture) { el[0].setPointerCapture(ev.pointerId); }
        var r = el[0].getBoundingClientRect();
        var go = function (e2) { fn(Math.max(0, Math.min(1, (e2.clientX - r.left) / r.width)), Math.max(0, Math.min(1, (e2.clientY - r.top) / r.height))); draw(); };
        go(ev); el.on('pointermove.ctk', go); el.one('pointerup pointercancel', function () { el.off('pointermove.ctk'); });
      });
    }
    track(p.find('.ctk-palette__sv'), function (x, y) { hsv[1] = x; hsv[2] = 1 - y; });
    track(p.find('.ctk-palette__hue'), function (x) { hsv[0] = Math.min(359.9, x * 360); });
    p.on('click', '.ctk-palette__preset', function () { hsv = rgb2hsv($(this).data('color')); draw(); });
    p.on('input', '.ctk-palette__foot input', function () { var v = hex(this.value); if (v) { hsv = rgb2hsv(v); draw(false); input.val(v).trigger('change'); } });
    p.on('click', '.ctk-palette__default', function () { input.val(hex(input.data('default'))).trigger('change'); closePalette(); });
    p.on('click', '.ctk-palette__done', function () { closePalette(); box.find('.ctk-color__swatch').trigger('focus'); });
    p.on('click', function (ev) { ev.stopPropagation(); });
  });
  $(document).on('click', closePalette);
  $(document).on('keydown', function (e) { if (e.key === 'Escape' && $('.ctk-palette').length) { var b = $('.ctk-palette').closest('.ctk-color').find('.ctk-color__swatch'); closePalette(); b.trigger('focus'); } });

  /* ------------------------------------------------------------ Icon picker: the text input becomes a button with a searchable grid.
     First view: my icons, theme icons, common icons. Typing also searches all Font Awesome Free icons. */
  var ALL = window.candarToolkitIcons || [];
  var KNOWN = {};
  (C.icons || []).forEach(function (i) { KNOWN[i[0]] = i; });
  function iconClass(v) {
    if (!v) { return ''; }
    if (KNOWN[v]) { return KNOWN[v][1]; }
    if (/^fa-(solid|regular|brands) fa-/.test(v)) { return v; }
    return 'fa-solid fa-' + v;
  }
  function iconLabel(v) {
    if (!v) { return T.noIcon || ''; }
    if (KNOWN[v]) { return KNOWN[v][3]; }
    for (var i = 0; i < ALL.length; i++) { if (ALL[i][0] === v) { return ALL[i][1]; } }
    return v;
  }
  function iconHtml(v, img) {
    if (img) { return '<img src="' + esc(img) + '" alt="">'; }
    var c = iconClass(v);
    return c ? '<i class="' + esc(c) + '" aria-hidden="true"></i>' : '<i class="ctk-icon-empty" aria-hidden="true"></i>';
  }
  function buttonContent(input) {
    var v = input.val(), k = KNOWN[v];
    return iconHtml(v, k && k[2]) + '<span>' + esc(iconLabel(v)) + '</span>';
  }
  function setupIcons(root) {
    $(root || document).find('.ctk-icon-field__input').each(function () {
      var input = $(this);
      if (input.closest('template').length) { return; }
      if (!input.next('.ctk-icon-picker-button').length) {
        input.prop('hidden', true).after('<button type="button" class="button ctk-icon-picker-button" aria-haspopup="dialog" aria-expanded="false"></button>');
      }
      input.next('.ctk-icon-picker-button').html(buttonContent(input)).attr('aria-label', (T.chooseIcon || '') + ': ' + iconLabel(input.val()));
    });
  }
  $(function () { setupIcons(); });
  function closeIcons(focus) {
    var p = $('.ctk-icon-panel');
    if (!p.length) { return; }
    var b = p.data('button');
    p.remove();
    if (b) { b.attr('aria-expanded', 'false'); if (focus) { b.trigger('focus'); } }
  }
  function iconItem(value, cls, img, label, selected) {
    return $('<button type="button" class="ctk-icon-panel__item">').toggleClass('is-selected', value === selected).attr({ 'data-value': value, title: label })
      .html((img ? '<img src="' + esc(img) + '" alt="">' : (cls ? '<i class="' + esc(cls) + '" aria-hidden="true"></i>' : '<i class="ctk-icon-empty" aria-hidden="true"></i>')) + '<span>' + esc(label) + '</span>');
  }
  function fillIcons(panel, q) {
    var grid = panel.find('.ctk-icon-panel__grid').empty(), sel = panel.data('input').val(), groups = { custom: [], theme: [], common: [] };
    q = String(q || '').toLocaleLowerCase('tr').trim();
    var words = q.split(/\s+/).filter(Boolean);
    var match = function (text) { text = String(text).toLocaleLowerCase('tr'); return words.every(function (w) { return text.indexOf(w) > -1; }); };
    (C.icons || []).forEach(function (i) {
      if (q && !match(i[0] + ' ' + i[3] + ' ' + i[4])) { return; }
      groups[i[4].indexOf('custom') === 0 ? 'custom' : (i[4].indexOf('theme') === 0 ? 'theme' : 'common')].push(i);
    });
    if (!q) { grid.append(iconItem('', '', '', T.noIcon || '', sel)); }
    [['custom', T.myIcons], ['theme', T.themeIcons], ['common', T.commonIcons]].forEach(function (g) {
      if (!groups[g[0]].length) { return; }
      $('<p class="ctk-icon-panel__group">').text(g[1] || '').appendTo(grid);
      groups[g[0]].forEach(function (i) { grid.append(iconItem(i[0], i[1], i[2], i[3], sel)); });
    });
    if (q) {
      var n = 0, head = false;
      for (var i = 0; i < ALL.length && n < 240; i++) {
        if (!match(ALL[i][0] + ' ' + ALL[i][1] + ' ' + ALL[i][2])) { continue; }
        if (!head) { $('<p class="ctk-icon-panel__group">').text(T.allIcons || '').appendTo(grid); head = true; }
        grid.append(iconItem(ALL[i][0], ALL[i][0], '', ALL[i][1], sel));
        n++;
      }
      if (!grid.children('.ctk-icon-panel__item').length) { $('<p class="ctk-icon-panel__none">').text(T.noResults || '').appendTo(grid); }
    }
  }
  $(document).on('click', '.ctk-icon-picker-button', function (e) {
    e.stopPropagation();
    var b = $(this), input = b.prev('.ctk-icon-field__input'), open = $('.ctk-icon-panel').data('button');
    closeIcons();
    if (open && open[0] === b[0]) { return; }
    var p = $('<div class="ctk-icon-panel" role="dialog"><input type="search" class="ctk-icon-panel__search"><div class="ctk-icon-panel__grid"></div></div>');
    p.attr('aria-label', T.chooseIcon || '');
    p.find('.ctk-icon-panel__search').attr({ placeholder: T.searchIcons || '', 'aria-label': T.searchIcons || '' });
    p.data('button', b).data('input', input);
    $('body').append(p);
    fillIcons(p, '');
    var o = b.offset(), w = Math.min(460, $(window).width() - 24);
    p.css({ top: o.top + b.outerHeight() + 4, left: Math.max(12, Math.min(o.left, $(window).width() - w - 12)), width: w });
    b.attr('aria-expanded', 'true');
    p.find('.ctk-icon-panel__search').trigger('focus');
    var s = p.find('.is-selected')[0]; if (s) { s.scrollIntoView({ block: 'nearest' }); }
  });
  var iconTimer = null;
  $(document).on('input', '.ctk-icon-panel__search', function () {
    var p = $(this).closest('.ctk-icon-panel'), q = this.value;
    clearTimeout(iconTimer);
    iconTimer = setTimeout(function () { fillIcons(p, q); }, 120);
  });
  $(document).on('keydown', '.ctk-icon-panel__search', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); $(this).next().children('.ctk-icon-panel__item').first().trigger('click'); }
    if (e.key === 'ArrowDown') { e.preventDefault(); $(this).next().children('.ctk-icon-panel__item').first().trigger('focus'); }
  });
  $(document).on('click', '.ctk-icon-panel__item', function () {
    var p = $(this).closest('.ctk-icon-panel'), input = p.data('input');
    input.val($(this).attr('data-value')).trigger('change');
    setupIcons(input.parent());
    closeIcons(true);
  });
  $(document).on('click', '.ctk-icon-panel', function (e) { e.stopPropagation(); });
  $(document).on('click', function () { closeIcons(); });
  $(document).on('keydown', function (e) { if (e.key === 'Escape' && $('.ctk-icon-panel').length) { closeIcons(true); } });
  $(window).on('resize', function () { closeIcons(); });

  /* ------------------------------------------------------------ Searchable select (products): search box above, results are added as options */
  function setupSearchSelects(root) {
    $(root || document).find('select[data-ctk-search]').each(function () {
      var sel = $(this);
      if (sel.closest('template').length || sel.prev('.ctk-search-select__box').length) { return; }
      var box = $('<div class="ctk-search-select__box"><input type="search" class="ctk-search-select__q"><div class="ctk-search-select__results" role="listbox"></div></div>');
      box.find('input').attr({ placeholder: T.search || '', 'aria-label': T.search || '' });
      sel.before(box);
    });
  }
  $(function () { setupSearchSelects(); });
  var searchTimer = null;
  $(document).on('input', '.ctk-search-select__q', function () {
    var input = $(this), box = input.parent(), sel = box.next('select'), q = this.value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function () {
      $.post(C.ajax, { action: 'candar_toolkit_find_posts', nonce: C.nonce, source: sel.data('ctkSearch'), q: q }).done(function (r) {
        var list = box.find('.ctk-search-select__results').empty();
        if (!r || !r.success || !r.data.length) { list.append($('<span class="description">').text(T.noResults || '')); return; }
        r.data.forEach(function (item) {
          $('<button type="button" class="button-link ctk-search-select__item">').attr('data-id', item.id).text(item.text).appendTo(list);
        });
      });
    }, 250);
  });
  $(document).on('click', '.ctk-search-select__item', function () {
    var sel = $(this).closest('.ctk-search-select__box').next('select'), id = String($(this).data('id'));
    var opt = sel.find('option').filter(function () { return this.value === id; });
    if (!opt.length) { opt = $('<option>').val(id).text($(this).text()).appendTo(sel); }
    if (sel.prop('multiple')) { opt.prop('selected', true); } else { sel.val(id); }
    sel.trigger('change');
    dirty = true;
  });

  /* ------------------------------------------------------------ "Add to list" next to selects bound to a managed list */
  function listButtons(root) {
    $(root || document).find('select[data-ctk-list]').each(function () {
      var sel = $(this);
      if (sel.closest('template').length || sel.next('.ctk-listadd').length) { return; }
      var box = $('<span class="ctk-listadd"><button type="button" class="button-link ctk-listadd__open"></button><span class="ctk-listadd__form" hidden><input type="text" class="ctk-listadd__name"><button type="button" class="button ctk-listadd__save"></button></span><span class="ctk-listadd__result" role="status"></span></span>');
      box.find('.ctk-listadd__open').text('+ ' + (T.addToList || ''));
      box.find('.ctk-listadd__name').attr({ placeholder: T.newName || '', 'aria-label': T.newName || '' });
      box.find('.ctk-listadd__save').text(T.addToList || '');
      sel.after(box);
    });
  }
  $(function () { listButtons(); });
  $(document).on('click', '.ctk-listadd__open', function () { var f = $(this).siblings('.ctk-listadd__form'); f.prop('hidden', !f.prop('hidden')); f.find('input').trigger('focus'); });
  $(document).on('keydown', '.ctk-listadd__name', function (e) { if (e.key === 'Enter') { e.preventDefault(); $(this).siblings('.ctk-listadd__save').trigger('click'); } });
  $(document).on('click', '.ctk-listadd__save', function () {
    var box = $(this).closest('.ctk-listadd'), sel = box.prev('select'), list = sel.data('ctkList'), name = $.trim(box.find('.ctk-listadd__name').val()), res = box.find('.ctk-listadd__result');
    if (!name) { return; }
    $.post(C.ajax, { action: 'candar_toolkit_list_add', nonce: C.nonce, list: list, name: name }).done(function (r) {
      if (!r || !r.success) { res.text(T.failed || ''); return; }
      var add = function (root) {
        $(root).find('select[data-ctk-list="' + list + '"]').each(function () {
          if (!$(this).find('option').filter(function () { return this.value === r.data.name; }).length) { $(this).append($('<option>').val(r.data.name).text(r.data.name)); }
        });
      };
      add(document);
      $('template').each(function () { add(this.content); });
      sel.val(r.data.name).trigger('change');
      box.find('.ctk-listadd__name').val('');
      box.find('.ctk-listadd__form').prop('hidden', true);
      res.text(T.added || '');
    }).fail(function () { res.text(T.failed || ''); });
  });
}(jQuery));
