/* DEFAULT KIT JS: sab themes me chalta hai. Sticky header ka shadow + back-to-top button. */
(function () {
  function init() {
    if (document.getElementById('gm-top')) { return; }
    var header = document.querySelector('header.hd');
    var top = document.createElement('button');
    top.id = 'gm-top';
    top.type = 'button';
    top.setAttribute('aria-label', 'Back to top');
    top.innerHTML = '&#8679;';
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    document.body.appendChild(top);
    function onScroll() {
      var y = window.pageYOffset || document.documentElement.scrollTop;
      if (header) { header.classList.toggle('is-stuck', y > 40); }
      top.classList.toggle('show', y > 400);
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
