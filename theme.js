// Thème : « light », « dark » ou rien (= réglage du système). Choix gardé dans ce navigateur.
(function () {
    var root = document.documentElement, key = 'theme';
    function read() { try { return localStorage.getItem(key); } catch (e) { return null; } }
    function apply(t) {
        if (t === 'light' || t === 'dark') { root.setAttribute('data-theme', t); } else { root.removeAttribute('data-theme'); }
    }
    apply(read());
    document.addEventListener('DOMContentLoaded', function () {
        var box = document.querySelector('.theme');
        if (!box) { return; }
        var buttons = box.querySelectorAll('button');
        function mark() {
            var cur = read() || 'auto';
            buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.value === cur ? 'true' : 'false'); });
        }
        buttons.forEach(function (b) {
            b.addEventListener('click', function () {
                try { if (b.value === 'auto') { localStorage.removeItem(key); } else { localStorage.setItem(key, b.value); } } catch (e) {}
                apply(b.value); mark();
            });
        });
        mark(); box.hidden = false;
    });
})();
