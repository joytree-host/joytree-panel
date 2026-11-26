/* Joytree theme switch. Loaded in <head> (blocking) so the saved theme is applied before first paint.
 * Stored in localStorage "jt-theme" = "light" | "dark"; with nothing stored the system preference is used. */
(function () {
    var KEY = 'jt-theme', root = document.documentElement;
    function saved() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
    function system() { return window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark'; }
    function current() { return root.getAttribute('data-theme') || system(); }
    function apply(t) {
        root.setAttribute('data-theme', t);
        var m = document.querySelector('meta[name="theme-color"]');
        if (m) m.setAttribute('content', t === 'light' ? '#ffffff' : '#0d1117');
    }
    apply(saved() || system());
    window.JTTheme = {
        get: current,
        set: function (t) { try { localStorage.setItem(KEY, t); } catch (e) {} apply(t); },
        toggle: function () { this.set(current() === 'light' ? 'dark' : 'light'); }
    };
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-jt-theme-toggle]');
        if (b) { e.preventDefault(); window.JTTheme.toggle(); }
    });
})();
