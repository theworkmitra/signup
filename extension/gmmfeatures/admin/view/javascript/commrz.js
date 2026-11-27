/* GMM panel: sidebar search box */
(function () {
  function init() {
    var nav = document.getElementById('column-left');
    var menu = document.getElementById('menu');
    if (!nav || !menu || nav.querySelector('.gm-search')) { return; }
    var box = document.createElement('div');
    box.className = 'gm-search';
    box.innerHTML = '<input type="search" placeholder="Search..." aria-label="Search menu"/>';
    nav.insertBefore(box, menu);
    var input = box.querySelector('input');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      var items = menu.querySelectorAll('li');
      items.forEach(function (li) { li.style.display = ''; });
      if (!q) { return; }
      items.forEach(function (li) {
        var own = (li.firstElementChild ? li.firstElementChild.textContent : '').toLowerCase();
        var all = li.textContent.toLowerCase();
        if (all.indexOf(q) === -1) { li.style.display = 'none'; }
        else if (li.querySelector('ul') && own.indexOf(q) === -1) {
          li.querySelectorAll('ul').forEach(function (ul) { ul.classList.add('show'); });
        }
      });
    });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
