/* GMM Page Form: finds fields by their names, so it does not depend on the page markup. */
(function () {
  'use strict';
  function ready(fn) { document.readyState !== 'loading' ? fn() : document.addEventListener('DOMContentLoaded', fn); }
  function slug(text) { return String(text).toLowerCase().replace(/&[a-z]+;/g, ' ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }
  function rowOf(el) { return el ? (el.closest('.row') || el.closest('.mb-3') || el.parentNode) : null; }

  ready(function () {
    var form = document.getElementById('form-information') || document.querySelector('form[action*="catalog/information"]');
    if (!form) { return; }
    var titles = form.querySelectorAll('input[name^="information_description["][name$="[title]"]');
    if (!titles.length) { return; }

    document.body.classList.add('gpf');
    form.classList.add('gpf-form');

    var langs = [];
    titles.forEach(function (t) { langs.push(t.name.match(/\[(\d+)\]/)[1]); });
    var first = langs[0];

    function field(lang, key) { return form.querySelector('[name="information_description[' + lang + '][' + key + ']"]'); }

    /* only the first language is shown; the others are filled in for you when you save */
    langs.slice(1).forEach(function (lang) {
      ['title', 'description', 'meta_title', 'meta_description', 'meta_keyword'].forEach(function (key) {
        var r = rowOf(field(lang, key)); if (r) { r.classList.add('gpf-hide'); }
      });
    });
    ['meta_title', 'meta_description', 'meta_keyword'].forEach(function (key) {
      var r = rowOf(field(first, key)); if (r) { r.classList.add('gpf-hide'); }
    });
    form.querySelectorAll('.tab-pane .nav-tabs').forEach(function (n) { n.classList.add('gpf-hide'); });

    /* stores and layouts are not needed here */
    form.querySelectorAll('[name="information_store[]"],[name^="information_layout"]').forEach(function (el) { var r = rowOf(el); if (r) { r.classList.add('gpf-hide'); } });
    var main = form.querySelector('[name="information_store[]"][value="0"]');
    if (main) { main.checked = true; }

    /* settings card on the right */
    var side = document.createElement('aside');
    side.className = 'gpf-side';
    var seoFirst = form.querySelector('[name^="information_seo_url[0]["]') ;
    var seoName = seoFirst ? seoFirst.name : '';
    var order = ['[name="status"]', '[name="sort_order"]', '[name="bottom"]'];
    order.forEach(function (sel) {
      var el = form.querySelector(sel);
      var r = rowOf(el);
      if (r) { side.appendChild(r); }
    });
    var seoEl = seoName ? form.querySelector('[name="' + seoName + '"]') : null;
    var seoRow = rowOf(seoEl);
    if (seoRow) { side.appendChild(seoRow); }
    form.appendChild(side);

    /* the title also becomes the meta title and the address, until you edit them */
    var title = field(first, 'title');
    var slugTouched = !!(seoEl && seoEl.value);
    if (seoEl) { seoEl.classList.add('gpf-slug'); seoEl.addEventListener('input', function () { slugTouched = true; }); }
    title.addEventListener('input', function () {
      var mt = field(first, 'meta_title'); if (mt) { mt.value = title.value; }
      if (seoEl && !slugTouched) { seoEl.value = slug(title.value); }
    });

    /* copy to the other languages just before saving */
    form.addEventListener('submit', function () {
      var ed = window.CKEDITOR && window.CKEDITOR.instances;
      Object.keys(ed || {}).forEach(function (n) { try { ed[n].updateElement(); } catch (e) {} });
      var t = title.value, d = field(first, 'description') ? field(first, 'description').value : '';
      var mt = field(first, 'meta_title'); if (mt && !mt.value) { mt.value = t; }
      langs.slice(1).forEach(function (lang, i) {
        var set = function (key, value) { var f = field(lang, key); if (f && (!f.value || key === 'title' || key === 'description' || key === 'meta_title')) { f.value = value; } };
        set('title', t); set('description', d); set('meta_title', t);
        var other = form.querySelector('[name^="information_seo_url[0][' + lang + ']"]');
        if (other && !other.value && seoEl) { other.value = (seoEl.value || slug(t)) + '-' + (i + 2); }
      });
      if (seoEl && !seoEl.value) { seoEl.value = slug(t); }
    }, true);

    /* editor keeps style and script, with a bigger writing area */
    function rebuild() {
      if (!window.CKEDITOR) { return; }
      var areas = form.querySelectorAll('textarea[name^="information_description["][name$="[description]"]');
      areas.forEach(function (area) {
        var id = area.id || area.name;
        var inst = window.CKEDITOR.instances[id] || window.CKEDITOR.instances[area.name];
        var lang = inst && inst.config ? inst.config.language : undefined;
        var data = inst ? inst.getData() : area.value;
        if (inst) { try { inst.destroy(true); } catch (e) {} }
        area.value = data;
        window.CKEDITOR.replace(area, {
          language: lang,
          height: 440,
          allowedContent: true,
          protectedSource: [/<script[\s\S]*?<\/script>/gi],
          removePlugins: 'elementspath',
          resize_enabled: true
        });
      });
    }
    setTimeout(rebuild, 700);
  });
})();
