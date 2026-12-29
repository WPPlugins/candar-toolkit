/* Candar Toolkit block editor (no build step).
   Registers every block of the active Candar theme from window.candarToolkitEditor:
   - preview with ServerSideRender (the theme's own template, exactly as on the site)
   - settings in the sidebar (every field type, lists with drag and drop)
   - click an item in the preview to edit it in a window (Up, Down, Duplicate, Delete, Done), "+ Add item",
     drag items in the preview to reorder them.
   Attributes are stored without defaults: a value equal to the default is removed. */
(function (wp) {
  'use strict';
  var DATA = window.candarToolkitEditor;
  if (!DATA || !wp || !wp.blocks) { return; }

  var el = wp.element.createElement, Fragment = wp.element.Fragment;
  var useState = wp.element.useState, useRef = wp.element.useRef, useEffect = wp.element.useEffect, useMemo = wp.element.useMemo;
  var __ = wp.i18n.__, sprintf = wp.i18n.sprintf;
  var be = wp.blockEditor, C = wp.components;
  var ServerSideRender = wp.serverSideRender;

  /* ------------------------------------------------------------ helpers */
  function clone(v) { return v === undefined ? undefined : JSON.parse(JSON.stringify(v)); }
  function ordered(fields, row) { var o = {}; fields.forEach(function (f) { o[f.key] = row && row[f.key] !== undefined ? row[f.key] : clone(f['default']); }); return o; }
  function same(field, a, b) {
    if (field.type === 'repeater') {
      var na = (a || []).map(function (r) { return ordered(field.fields, r); }), nb = (b || []).map(function (r) { return ordered(field.fields, r); });
      return JSON.stringify(na) === JSON.stringify(nb);
    }
    return JSON.stringify(a) === JSON.stringify(b);
  }
  function conditionMet(cond, values) {
    if (!cond) { return true; }
    var v = values[cond.field];
    if (typeof v === 'boolean') { v = v ? '1' : '0'; }
    var hit = v !== undefined && v !== null && cond.values.indexOf(String(v)) > -1;
    return cond.not ? !hit : hit;
  }
  function attrType(f) {
    if (f.type === 'checkbox') { return 'boolean'; }
    if (f.type === 'number') { return 'number'; }
    if (f.type === 'page' || f.type === 'image' || f.type === 'file') { return 'integer'; }
    if (f.type === 'repeater' || (f.type === 'select' && f.multiple)) { return 'array'; }
    return 'string';
  }
  function emptyRow(field) { var r = {}; field.fields.forEach(function (f) { r[f.key] = clone(f['default']); }); return r; }
  function summaryOf(field, row) {
    var keys = field.summary && field.summary.length ? field.summary : [];
    for (var i = 0; i < keys.length; i++) {
      var f = field.fields.filter(function (x) { return x.key === keys[i]; })[0], v = row[keys[i]];
      if (f && (f.type === 'select' || f.type === 'radio') && f.options) {
        var o = f.options.filter(function (x) { return x[0] === String(v); })[0];
        if (o) { v = o[1]; }
      }
      if (v !== undefined && v !== null && String(v).trim() !== '') { return String(v); }
    }
    return '';
  }

  /* ------------------------------------------------------------ icons */
  var ALL = window.candarToolkitIcons || [];
  var KNOWN = {};
  (DATA.icons || []).forEach(function (i) { KNOWN[i[0]] = i; });
  function iconClass(v) {
    if (!v) { return ''; }
    if (KNOWN[v]) { return KNOWN[v][1]; }
    if (/^fa-(solid|regular|brands) fa-/.test(v)) { return v; }
    return 'fa-solid fa-' + v;
  }
  function iconLabel(v) {
    if (!v) { return __('No icon', 'candar-toolkit'); }
    if (KNOWN[v]) { return KNOWN[v][3]; }
    for (var i = 0; i < ALL.length; i++) { if (ALL[i][0] === v) { return ALL[i][1]; } }
    return v;
  }
  function IconGlyph(props) {
    var k = KNOWN[props.value];
    if (k && k[2]) { return el('img', { src: k[2], alt: '', className: 'ctk-ed-icon-img' }); }
    var c = iconClass(props.value);
    return c ? el('i', { className: c, 'aria-hidden': true }) : el('i', { className: 'ctk-ed-icon-empty', 'aria-hidden': true });
  }
  function IconControl(props) {
    var q = useState(''), query = q[0], setQuery = q[1];
    var list = useMemo(function () {
      var words = query.toLocaleLowerCase('tr').trim().split(/\s+/).filter(Boolean), out = [];
      var match = function (t) { t = String(t).toLocaleLowerCase('tr'); return words.every(function (w) { return t.indexOf(w) > -1; }); };
      (DATA.icons || []).forEach(function (i) { if (!words.length || match(i[0] + ' ' + i[3] + ' ' + i[4])) { out.push({ v: i[0], c: i[1], img: i[2], l: i[3] }); } });
      if (words.length) {
        for (var i = 0; i < ALL.length && out.length < 240; i++) { if (match(ALL[i][0] + ' ' + ALL[i][1] + ' ' + ALL[i][2])) { out.push({ v: ALL[i][0], c: ALL[i][0], l: ALL[i][1] }); } }
      }
      return out;
    }, [query]);
    return el(C.BaseControl, { label: props.label, help: props.help, className: 'ctk-ed-field' },
      el(C.Dropdown, {
        className: 'ctk-ed-icon-dropdown',
        contentClassName: 'ctk-ed-icon-popover',
        renderToggle: function (t) {
          return el(C.Button, { variant: 'secondary', className: 'ctk-ed-icon-toggle', onClick: t.onToggle, 'aria-expanded': t.isOpen },
            el(IconGlyph, { value: props.value }), el('span', null, iconLabel(props.value)));
        },
        renderContent: function (t) {
          return el('div', { className: 'ctk-ed-icon-panel' },
            el(C.SearchControl, { value: query, onChange: setQuery, placeholder: __('Search icons: server, disk, network...', 'candar-toolkit'), __nextHasNoMarginBottom: true }),
            el('div', { className: 'ctk-ed-icon-grid' },
              !query && el('button', { type: 'button', className: 'ctk-ed-icon-item', onClick: function () { props.onChange(''); t.onClose(); } }, el('i', { className: 'ctk-ed-icon-empty' }), el('span', null, __('No icon', 'candar-toolkit'))),
              list.map(function (i) {
                return el('button', { type: 'button', key: i.v, title: i.l, className: 'ctk-ed-icon-item' + (i.v === props.value ? ' is-selected' : ''), onClick: function () { props.onChange(i.v); t.onClose(); } },
                  i.img ? el('img', { src: i.img, alt: '' }) : el('i', { className: i.c, 'aria-hidden': true }), el('span', null, i.l));
              })));
        }
      }));
  }

  /* ------------------------------------------------------------ media */
  function MediaControl(props) {
    var media = wp.data.useSelect(function (select) { return props.value ? select('core').getMedia(props.value) : null; }, [props.value]);
    var image = props.field.type === 'image';
    var url = media && (image ? ((media.media_details && media.media_details.sizes && (media.media_details.sizes.medium || media.media_details.sizes.thumbnail) || {}).source_url || media.source_url) : media.source_url);
    return el(C.BaseControl, { label: props.label, help: props.help, className: 'ctk-ed-field' },
      el('div', { className: 'ctk-ed-media' },
        url && (image ? el('img', { src: url, alt: '' }) : el('span', { className: 'ctk-ed-media__file' }, url.split('/').pop())),
        el(be.MediaUploadCheck, null, el(be.MediaUpload, {
          onSelect: function (m) { props.onChange(m.id); },
          allowedTypes: image ? ['image'] : undefined,
          value: props.value,
          render: function (o) { return el(C.Button, { variant: 'secondary', onClick: o.open }, image ? __('Select image', 'candar-toolkit') : __('Select file', 'candar-toolkit')); }
        })),
        props.value ? el(C.Button, { variant: 'link', isDestructive: true, onClick: function () { props.onChange(0); } }, __('Remove', 'candar-toolkit')) : null));
  }

  /* ------------------------------------------------------------ colour */
  function ColorControl(props) {
    return el(C.BaseControl, { label: props.label, help: props.help, className: 'ctk-ed-field' },
      el(C.Dropdown, {
        renderToggle: function (t) {
          return el('div', { className: 'ctk-ed-color' },
            el('button', { type: 'button', className: 'ctk-ed-color__swatch' + (props.value ? '' : ' is-empty'), style: { background: props.value || 'transparent' }, onClick: t.onToggle, 'aria-label': __('Choose color', 'candar-toolkit') }),
            el(C.TextControl, { value: props.value || '', onChange: function (v) { props.onChange(v.toUpperCase()); }, __nextHasNoMarginBottom: true }));
        },
        renderContent: function (t) {
          return el('div', { className: 'ctk-ed-color__panel' },
            el(C.ColorPicker, { color: props.value || props.field['default'] || '#C8202A', enableAlpha: false, onChange: function (v) { props.onChange(String(v).toUpperCase()); } }),
            el('div', { className: 'ctk-ed-color__foot' },
              props.field['default'] ? el(C.Button, { variant: 'link', onClick: function () { props.onChange(props.field['default']); } }, __('Default', 'candar-toolkit')) : null,
              el(C.Button, { variant: 'primary', onClick: t.onClose }, __('Done', 'candar-toolkit'))));
        }
      }));
  }

  /* ------------------------------------------------------------ searchable post select (products) */
  function SearchSelect(props) {
    var f = props.field, multi = f.multiple, ids = multi ? (props.value || []) : (props.value ? [props.value] : []);
    var s = useState(''), q = s[0], setQ = s[1];
    var r = useState([]), results = r[0], setResults = r[1];
    var n = useState({}), names = n[0], setNames = n[1];
    useEffect(function () {
      var missing = ids.filter(function (id) { return !names[id]; });
      if (!missing.length || !f.search) { return; }
      wp.apiFetch({ path: '/wp/v2/' + f.search + '?include=' + missing.join(',') + '&per_page=50&_fields=id,title&status=any&context=edit' }).then(function (rows) {
        var m = Object.assign({}, names); rows.forEach(function (p) { m[String(p.id)] = p.title.raw || p.title.rendered || ('#' + p.id); }); setNames(m);
      }).catch(function () {});
    }, [ids.join(',')]);
    useEffect(function () {
      if (!f.search) { return; }
      var t = setTimeout(function () {
        wp.apiFetch({ path: '/wp/v2/' + f.search + '?search=' + encodeURIComponent(q) + '&per_page=20&_fields=id,title' }).then(setResults).catch(function () { setResults([]); });
      }, 250);
      return function () { clearTimeout(t); };
    }, [q]);
    function pick(id) {
      id = String(id);
      if (multi) { if (ids.indexOf(id) < 0) { props.onChange(ids.concat([id])); } } else { props.onChange(id); }
    }
    return el(C.BaseControl, { label: props.label, help: props.help, className: 'ctk-ed-field ctk-ed-search' },
      el('ul', { className: 'ctk-ed-search__chosen' }, ids.map(function (id) {
        return el('li', { key: id }, el('span', null, names[id] || ('#' + id)),
          el(C.Button, { icon: 'no-alt', label: __('Remove', 'candar-toolkit'), size: 'small', onClick: function () { props.onChange(multi ? ids.filter(function (x) { return x !== id; }) : ''); } }));
      })),
      el(C.SearchControl, { value: q, onChange: setQ, placeholder: __('Search...', 'candar-toolkit'), __nextHasNoMarginBottom: true }),
      el('div', { className: 'ctk-ed-search__results' }, results.map(function (p) {
        return el(C.Button, { key: p.id, variant: 'link', onClick: function () { pick(p.id); } }, (p.title && (p.title.rendered || p.title.raw)) || ('#' + p.id));
      })));
  }

  /* ------------------------------------------------------------ repeater (sidebar) */
  function Repeater(props) {
    var field = props.field, rows = props.value || [];
    var o = useState(field.collapsed ? -1 : null), open = o[0], setOpen = o[1];
    var dragFrom = useRef(null);
    function set(next) { props.onChange(next); }
    function move(i, j) { if (j < 0 || j >= rows.length) { return; } var n = rows.slice(); var x = n.splice(i, 1)[0]; n.splice(j, 0, x); set(n); }
    return el(C.BaseControl, { label: props.label, help: props.help, className: 'ctk-ed-field ctk-ed-rep' },
      el('div', { className: 'ctk-ed-rep__rows' }, rows.map(function (row, i) {
        var isOpen = open === null || open === i;
        return el('div', {
          key: i, className: 'ctk-ed-rep__row' + (isOpen ? ' is-open' : ''),
          onDragOver: function (e) { if (dragFrom.current !== null) { e.preventDefault(); } },
          onDrop: function (e) { e.preventDefault(); if (dragFrom.current !== null && dragFrom.current !== i) { move(dragFrom.current, i); } dragFrom.current = null; }
        },
        el('div', { className: 'ctk-ed-rep__head' },
          el('span', { className: 'ctk-ed-rep__handle', draggable: true, title: __('Drag to move', 'candar-toolkit'), onDragStart: function (e) { dragFrom.current = i; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(i)); } catch (x) { /* ignore */ } }, onDragEnd: function () { dragFrom.current = null; } }),
          el('button', { type: 'button', className: 'ctk-ed-rep__toggle', onClick: function () { setOpen(open === i ? -1 : i); } }, el('span', { className: 'ctk-ed-rep__no' }, '#' + (i + 1)), el('span', null, summaryOf(field, row))),
          el(C.Button, { icon: 'arrow-up-alt2', label: __('Move up', 'candar-toolkit'), size: 'small', disabled: i === 0, onClick: function () { move(i, i - 1); } }),
          el(C.Button, { icon: 'arrow-down-alt2', label: __('Move down', 'candar-toolkit'), size: 'small', disabled: i === rows.length - 1, onClick: function () { move(i, i + 1); } }),
          el(C.Button, { icon: 'admin-page', label: __('Duplicate', 'candar-toolkit'), size: 'small', onClick: function () { var n = rows.slice(); n.splice(i + 1, 0, clone(row)); set(n); } }),
          el(C.Button, { icon: 'trash', label: __('Delete', 'candar-toolkit'), size: 'small', isDestructive: true, onClick: function () { var n = rows.slice(); n.splice(i, 1); set(n); } })),
        isOpen && el('div', { className: 'ctk-ed-rep__fields' }, el(Fields, {
          fields: field.fields, values: ordered(field.fields, row),
          onChange: function (k, v) { var n = rows.slice(); n[i] = Object.assign({}, ordered(field.fields, row)); n[i][k] = v; set(n); }
        })));
      })),
      rows.length < (field.max || 500) && el(C.Button, { variant: 'secondary', onClick: function () { set(rows.concat([emptyRow(field)])); setOpen(rows.length); } }, '+ ' + (field.addLabel || __('Add', 'candar-toolkit'))));
  }

  /* ------------------------------------------------------------ one field */
  function Field(props) {
    var f = props.field, v = props.value, onChange = props.onChange, help = f.desc || undefined;
    var common = { label: f.label, help: help, __nextHasNoMarginBottom: true, className: 'ctk-ed-field' };
    switch (f.type) {
      case 'text': case 'url': case 'email':
        return el(C.TextControl, Object.assign({}, common, {
          type: f.type === 'email' ? 'email' : 'text', value: f.emptyDefault && v === f['default'] ? '' : (v || ''),
          placeholder: f.emptyDefault ? f['default'] : f.placeholder, onChange: function (x) { onChange(f.emptyDefault && x === '' ? f['default'] : x); }
        }));
      case 'textarea':
        return el(C.TextareaControl, Object.assign({}, common, { rows: f.rows || 3, value: f.emptyDefault && v === f['default'] ? '' : (v || ''), placeholder: f.emptyDefault ? f['default'] : f.placeholder, onChange: function (x) { onChange(f.emptyDefault && x === '' ? f['default'] : x); } }));
      case 'number':
        return el(C.TextControl, Object.assign({}, common, { type: 'number', min: f.min, max: f.max, step: f.step || 'any', value: v === undefined || v === null ? '' : v, onChange: function (x) { var n = parseFloat(x); onChange(isNaN(n) ? f['default'] : n); } }));
      case 'checkbox':
        return el(C.ToggleControl, Object.assign({}, common, { label: f.label + (f.onLabel ? ': ' + f.onLabel : ''), checked: !!v, onChange: function (x) { onChange(!!x); } }));
      case 'radio':
        return el(C.RadioControl, Object.assign({}, common, { selected: v, options: f.options.map(function (o) { return { value: o[0], label: o[1] }; }), onChange: onChange }));
      case 'select': case 'page':
        if (f.search) { return el(SearchSelect, { field: f, label: f.label, help: help, value: v, onChange: onChange }); }
        if (f.multiple) {
          var cur = v || [];
          return el(C.BaseControl, { label: f.label, help: help, className: 'ctk-ed-field ctk-ed-multi' }, f.options.map(function (o) {
            return el(C.CheckboxControl, { key: o[0], label: o[1], checked: cur.indexOf(o[0]) > -1, __nextHasNoMarginBottom: true, onChange: function (on) { onChange(on ? cur.concat([o[0]]) : cur.filter(function (x) { return x !== o[0]; })); } });
          }));
        }
        var opts = [{ value: '', label: __('- Select -', 'candar-toolkit') }].concat(f.options.map(function (o) { return { value: o[0], label: o[1] }; }));
        var sv = f.type === 'page' ? (v ? String(v) : '') : (v || '');
        if (sv && !f.options.some(function (o) { return o[0] === sv; })) { opts.push({ value: sv, label: sprintf(/* translators: %s: saved value. */ __('%s (not in list)', 'candar-toolkit'), sv) }); }
        return el(C.SelectControl, Object.assign({}, common, { value: sv, options: opts, onChange: function (x) { onChange(f.type === 'page' ? (parseInt(x, 10) || 0) : x); } }));
      case 'image': case 'file':
        return el(MediaControl, { field: f, label: f.label, help: help, value: v, onChange: onChange });
      case 'icon':
        return el(IconControl, { label: f.label, help: help, value: v, onChange: onChange });
      case 'color':
        return el(ColorControl, { field: f, label: f.label, help: help, value: v, onChange: onChange });
      case 'repeater':
        return el(Repeater, { field: f, label: f.label, help: help, value: v, onChange: onChange });
      default:
        return null;
    }
  }
  function Fields(props) {
    return el(Fragment, null, props.fields.map(function (f) {
      if (!conditionMet(f.showIf, props.values)) { return null; }
      return el('div', { key: f.key, className: 'ctk-ed-cell ctk-ed-cell--' + f.type + (f.width ? ' ctk-ed-w' + f.width : '') }, el(Field, { field: f, value: props.values[f.key], onChange: function (v) { props.onChange(f.key, v); } }));
    }));
  }

  /* ------------------------------------------------------------ block edit */
  function makeEdit(key, def) {
    var byKey = {};
    def.fields.forEach(function (f) { byKey[f.key] = f; });
    return function Edit(props) {
      var a = props.attributes, set = props.setAttributes;
      var modal = useState(null), dlg = modal[0], setDlg = modal[1];
      var preview = useRef(null), drag = useRef(null);
      var blockProps = be.useBlockProps({ className: 'ctk-ed-block' + (a.hidden ? ' is-hidden' : '') });

      function value(k) {
        if (a[k] !== undefined) { return a[k]; }
        if (def.sourceRows && def.sourceRows[k]) { return clone(def.sourceRows[k]); }
        return clone(byKey[k]['default']);
      }
      function values() { var o = {}; def.fields.forEach(function (f) { o[f.key] = value(f.key); }); return o; }
      function setValue(k, v) {
        var o = {}, f = byKey[k], hasSource = def.sourceRows && def.sourceRows[k];
        o[k] = !hasSource && same(f, v, f['default']) ? undefined : v;
        set(o);
      }
      function rows(list) { return (value(list) || []).slice(); }
      function setRows(list, r) { setValue(list, r); }

      // Preview: links do nothing, marked items open the editing window, items can be dragged.
      useEffect(function () {
        var root = preview.current;
        if (!root || !window.MutationObserver) { return; }
        var mark = function () { root.querySelectorAll('[data-ctk-i]').forEach(function (n) { n.setAttribute('draggable', 'true'); }); };
        mark();
        var mo = new window.MutationObserver(mark);
        mo.observe(root, { childList: true, subtree: true });
        return function () { mo.disconnect(); };
      }, []);
      function parseItem(n) { var p = String(n.getAttribute('data-ctk-i')).split(':'); return { list: p[0], index: parseInt(p[1], 10) }; }
      function onClick(e) {
        var t = e.target.closest ? e.target.closest('a, button, [data-ctk-i], [data-ctk-f], [data-ctk-s]') : null;
        if (!t) { return; }
        var mk = t.closest('[data-ctk-i], [data-ctk-f], [data-ctk-s]');
        if (t.tagName === 'A' || t.tagName === 'BUTTON' || mk) { e.preventDefault(); }
        if (!mk) { return; }
        e.stopPropagation();
        if (!props.isSelected) { wp.data.dispatch('core/block-editor').selectBlock(props.clientId); }
        if (mk.hasAttribute('data-ctk-i')) { var it = parseItem(mk); if (byKey[it.list]) { setDlg({ type: 'item', list: it.list, index: it.index }); } return; }
        if (mk.hasAttribute('data-ctk-f')) { setDlg({ type: 'fields', keys: mk.getAttribute('data-ctk-f').split(',').filter(function (k) { return byKey[k]; }) }); return; }
        if (mk.hasAttribute('data-ctk-s')) { window.open(mk.getAttribute('data-ctk-s'), '_blank', 'noopener'); }
      }
      function onDragStart(e) {
        var n = e.target.closest && e.target.closest('[data-ctk-i]');
        if (!n) { return; }
        e.stopPropagation();
        drag.current = parseItem(n);
        try { e.dataTransfer.setData('text/plain', 'ctk'); e.dataTransfer.effectAllowed = 'move'; } catch (x) { /* ignore */ }
      }
      function onDragOver(e) {
        var n = e.target.closest && e.target.closest('[data-ctk-i]');
        if (drag.current && n && parseItem(n).list === drag.current.list) { e.preventDefault(); e.stopPropagation(); }
      }
      function onDrop(e) {
        var n = e.target.closest && e.target.closest('[data-ctk-i]');
        if (!drag.current || !n) { return; }
        e.preventDefault(); e.stopPropagation();
        var to = parseItem(n), from = drag.current; drag.current = null;
        if (to.list !== from.list || to.index === from.index) { return; }
        var r = rows(from.list), x = r.splice(from.index, 1)[0]; r.splice(to.index, 0, x); // insert, not swap
        setRows(from.list, r);
      }

      // Editing window for a list item or a group of fields.
      var dialog = null;
      if (dlg && dlg.type === 'item') {
        var lf = byKey[dlg.list], r = rows(dlg.list), row = r[dlg.index];
        if (lf && row) {
          var upd = function (k, v) { var n = rows(dlg.list); n[dlg.index] = Object.assign({}, ordered(lf.fields, row)); n[dlg.index][k] = v; setRows(dlg.list, n); };
          var mv = function (j) { if (j < 0 || j >= r.length) { return; } var n = rows(dlg.list), x = n.splice(dlg.index, 1)[0]; n.splice(j, 0, x); setRows(dlg.list, n); setDlg({ type: 'item', list: dlg.list, index: j }); };
          dialog = el(C.Modal, { title: (lf.label || def.title) + ' #' + (dlg.index + 1), onRequestClose: function () { setDlg(null); }, className: 'ctk-ed-modal' },
            el('div', { className: 'ctk-ed-grid' }, el(Fields, { fields: lf.fields, values: ordered(lf.fields, row), onChange: upd })),
            el('div', { className: 'ctk-ed-modal__actions' },
              el(C.Button, { variant: 'secondary', disabled: dlg.index === 0, onClick: function () { mv(dlg.index - 1); } }, __('Up', 'candar-toolkit')),
              el(C.Button, { variant: 'secondary', disabled: dlg.index >= r.length - 1, onClick: function () { mv(dlg.index + 1); } }, __('Down', 'candar-toolkit')),
              el(C.Button, { variant: 'secondary', onClick: function () { var n = rows(dlg.list); n.splice(dlg.index + 1, 0, clone(row)); setRows(dlg.list, n); setDlg({ type: 'item', list: dlg.list, index: dlg.index + 1 }); } }, __('Duplicate', 'candar-toolkit')),
              el(C.Button, { variant: 'secondary', isDestructive: true, onClick: function () { var n = rows(dlg.list); n.splice(dlg.index, 1); setRows(dlg.list, n); setDlg(null); } }, __('Delete', 'candar-toolkit')),
              el(C.Button, { variant: 'primary', onClick: function () { setDlg(null); } }, __('Done', 'candar-toolkit'))));
        }
      } else if (dlg && dlg.type === 'fields' && dlg.keys.length) {
        dialog = el(C.Modal, { title: def.title, onRequestClose: function () { setDlg(null); }, className: 'ctk-ed-modal' },
          el('div', { className: 'ctk-ed-grid' }, el(Fields, { fields: def.fields.filter(function (f) { return dlg.keys.indexOf(f.key) > -1; }), values: values(), onChange: setValue })),
          el('div', { className: 'ctk-ed-modal__actions' }, el(C.Button, { variant: 'primary', onClick: function () { setDlg(null); } }, __('Done', 'candar-toolkit'))));
      }

      var resettable = def.fields.filter(function (f) { return f.type === 'repeater' && a[f.key] !== undefined; });
      var inspector = el(be.InspectorControls, null,
        def.fields.length ? el(C.PanelBody, { title: __('Settings', 'candar-toolkit'), initialOpen: true }, el(Fields, { fields: def.fields, values: values(), onChange: setValue })) : null,
        el(C.PanelBody, { title: __('Section', 'candar-toolkit'), initialOpen: !def.fields.length },
          el(C.ToggleControl, { label: __('Hide section', 'candar-toolkit'), help: __('The section stays in the page but is not shown on the site.', 'candar-toolkit'), checked: !!a.hidden, onChange: function (v) { set({ hidden: v ? true : undefined }); }, __nextHasNoMarginBottom: true }),
          el(C.ToggleControl, { label: __('Less top and bottom spacing', 'candar-toolkit'), checked: !!a.tight, onChange: function (v) { set({ tight: v ? true : undefined }); }, __nextHasNoMarginBottom: true }),
          resettable.map(function (f) {
            return el(C.Button, { key: f.key, variant: 'link', className: 'ctk-ed-reset', onClick: function () { var o = {}; o[f.key] = undefined; set(o); } }, sprintf(/* translators: %s: field label. */ __('Reset "%s" to default', 'candar-toolkit'), f.label));
          })));

      var addItem = null;
      if (props.isSelected && def.items && byKey[def.items]) {
        var lf2 = byKey[def.items];
        addItem = el('div', { className: 'ctk-ed-additem' }, el(C.Button, { variant: 'secondary', icon: 'plus-alt2', onClick: function () {
          var n = rows(def.items).concat([emptyRow(lf2)]); setRows(def.items, n); setDlg({ type: 'item', list: def.items, index: n.length - 1 });
        } }, lf2.addLabel || __('Add item', 'candar-toolkit')));
      }

      var body;
      if (def.inner) {
        body = el('div', { className: 'ctk-ed-inner' + (a.style ? ' ctk-ed-inner--' + a.style : '') }, el(be.InnerBlocks, null));
      } else {
        var attrs = {};
        Object.keys(a).forEach(function (k) { if (a[k] !== undefined && k !== 'className' && k !== 'anchor') { attrs[k] = a[k]; } });
        body = el('div', { ref: preview, className: 'ctk-ed-preview', onClickCapture: onClick, onDragStartCapture: onDragStart, onDragOverCapture: onDragOver, onDropCapture: onDrop },
          el(ServerSideRender, { block: 'candar/' + key, attributes: attrs, httpMethod: 'POST' }));
      }
      return el('div', blockProps, inspector, body, addItem, dialog);
    };
  }

  /* ------------------------------------------------------------ register */
  Object.keys(DATA.blocks).forEach(function (key) {
    var def = DATA.blocks[key], attributes = { hidden: { type: 'boolean' }, tight: { type: 'boolean' }, bid: { type: 'string' } };
    def.fields.forEach(function (f) { attributes[f.key] = { type: attrType(f) }; });
    wp.blocks.registerBlockType('candar/' + key, {
      apiVersion: 3,
      title: def.title,
      description: def.description,
      category: 'candar',
      icon: def.icon,
      keywords: def.keywords,
      attributes: attributes,
      supports: { html: false, anchor: true },
      edit: makeEdit(key, def),
      save: def.inner ? function () { return el(be.InnerBlocks.Content); } : function () { return null; }
    });
  });
}(window.wp));
