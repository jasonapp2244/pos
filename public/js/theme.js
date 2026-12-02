/* Applies the saved theme before first paint (loaded as a blocking script in <head>).
   Stored value: "light" | "dark" | "auto" (default). Served from 'self' so it passes the CSP. */
(function () {
  var KEY = 'cp-theme';
  function resolve(pref) {
    if (pref === 'light' || pref === 'dark') return pref;
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  function apply(pref) {
    var root = document.documentElement;
    var mode = resolve(pref);
    root.setAttribute('data-bs-theme', mode);
    if (pref === 'auto') root.removeAttribute('data-theme'); else root.setAttribute('data-theme', mode);
    root.setAttribute('data-theme-pref', pref);
  }
  var pref = 'auto';
  try { pref = localStorage.getItem(KEY) || 'auto'; } catch (e) { /* storage blocked */ }
  apply(pref);
  window.cpTheme = {
    get: function () { try { return localStorage.getItem(KEY) || 'auto'; } catch (e) { return 'auto'; } },
    set: function (p) { try { localStorage.setItem(KEY, p); } catch (e) { /* ignore */ } apply(p); },
    next: function () { var order = ['auto', 'light', 'dark']; var p = order[(order.indexOf(this.get()) + 1) % 3]; this.set(p); return p; },
  };
  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if (window.cpTheme.get() === 'auto') apply('auto');
    });
  }
})();
