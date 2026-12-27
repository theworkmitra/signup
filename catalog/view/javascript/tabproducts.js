document.querySelectorAll('.wtp').forEach(function (box) {
  var tabs = box.querySelectorAll('.wtp-tab'), panes = box.querySelectorAll('.wtp-pane'),
      modal = box.querySelector('dialog'), body = box.querySelector('.wtp-body');
  function dots(pane) {
    var row = pane.querySelector('.wtp-row'), holder = pane.querySelector('.wtp-dots');
    var count = Math.ceil((row.scrollWidth - 5) / row.clientWidth) || 1;
    holder.innerHTML = '';
    function mark() {
      var n = Math.ceil(row.scrollLeft / row.clientWidth - .05);
      [].forEach.call(holder.children, function (d, i) { d.classList.toggle('on', i === n); });
    }
    for (var i = 0; i < count && count > 1; i++) {
      var d = document.createElement('button');
      d.type = 'button';
      d.setAttribute('aria-label', 'Page ' + (i + 1));
      d.onclick = (function (n) { return function () { row.scrollTo({left: n * row.clientWidth, behavior: 'smooth'}); }; })(i);
      holder.appendChild(d);
    }
    row.onscroll = mark;
    mark();
  }
  tabs.forEach(function (tab, n) {
    tab.onclick = function () {
      tabs.forEach(function (x, i) { x.classList.toggle('on', i === n); panes[i].classList.toggle('on', i === n); });
      dots(panes[n]);
    };
  });
  dots(panes[0]);
  box.querySelector('.wtp-x').onclick = function () { modal.close(); };
  box.addEventListener('click', function (e) {
    var size = e.target.closest('.wtp-size');
    if (size) {
      var panel = size.closest('.wtp-mini');
      panel.querySelectorAll('.wtp-size').forEach(function (b) { b.classList.toggle('on', b === size); });
      panel.querySelector('.wtp-val').textContent = size.textContent;
    }
    if (e.target.closest('[data-quick]')) {
      body.innerHTML = e.target.closest('.wtp-card').querySelector('template').innerHTML;
      var chosen = e.target.closest('.wtp-card').querySelector('.wtp-size.on');
      if (chosen) {
        var radio = body.querySelector('input[type=radio][value="' + chosen.dataset.id + '"]');
        if (radio) radio.checked = true;
      }
      modal.showModal();
    }
    if (e.target.matches('.wtp-thumbs img')) body.querySelector('.wtp-main').src = e.target.src;
  });
  box.addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = e.target.querySelector('.wtp-msg');
    fetch(e.target.getAttribute('action'), {method: 'POST', body: new FormData(e.target)})
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (json.redirect) { location = json.redirect; return; }
        var error = json.error ? Object.values(json.error).join(' ') : '';
        msg.innerHTML = error || json.success || '';
        if (!error && window.jQuery) jQuery('#cart').load(box.dataset.info);
      })
      .catch(function () { msg.textContent = 'Cart mein add nahi hua, dobara try karo.'; });
  });
});
