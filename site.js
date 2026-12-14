// Le seul script du site (la politique de sécurité interdit tout script écrit dans les pages).
// 1. Thème : « light », « dark » ou rien (= réglage du système), gardé dans ce navigateur.
// 2. Fenêtre du bookmarklet : elle se ferme une fois le lien enregistré.
// 4. Clics sortants : compteur anonyme (option des réglages).
// 3. Champ Tags : amélioré en bulles si JavaScript est actif ; sinon le champ texte simple reste utilisable.
(function () {
    if (document.documentElement.hasAttribute('data-close')) { window.close(); }
    var root = document.documentElement, key = 'theme';
    function readTheme() { try { return localStorage.getItem(key); } catch (e) { return null; } }
    function applyTheme(t) {
        if (t === 'light' || t === 'dark') { root.setAttribute('data-theme', t); } else { root.removeAttribute('data-theme'); }
    }
    applyTheme(readTheme());

    function initTheme() {
        var box = document.querySelector('.theme');
        if (!box) { return; }
        var buttons = box.querySelectorAll('button');
        function mark() {
            var cur = readTheme() || 'auto';
            buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.value === cur ? 'true' : 'false'); });
        }
        buttons.forEach(function (b) {
            b.addEventListener('click', function () {
                try { if (b.value === 'auto') { localStorage.removeItem(key); } else { localStorage.setItem(key, b.value); } } catch (e) {}
                applyTheme(b.value); mark();
            });
        });
        mark(); box.hidden = false;
    }

    // --- bulles de tags ---
    // Le champ texte d'origine reste la seule source : on le garde synchronisé, donc l'envoi du formulaire
    // fonctionne à l'identique, avec ou sans JavaScript.
    function initTags() {
        var input = document.querySelector('input[data-tags]');
        if (!input) { return; }
        var box = document.createElement('div');
        box.className = 'tagbox';
        var inner = document.createElement('input');
        inner.type = 'text';
        inner.setAttribute('autocapitalize', 'off');
        inner.setAttribute('autocomplete', 'off');
        inner.setAttribute('aria-label', input.getAttribute('aria-label') || 'Tags');
        if (input.getAttribute('list')) { inner.setAttribute('list', input.getAttribute('list')); }
        var L_reserved = input.getAttribute('data-l-reserved') || 'Tag réservé, invisible pour les visiteurs';
        var L_remove = input.getAttribute('data-l-remove') || 'Retirer {tag}';
        input.type = 'hidden';
        input.parentNode.insertBefore(box, input);

        var tags = input.value.split(/[\s,]+/).filter(Boolean);

        function sync() { input.value = tags.join(' '); }
        function render() {
            box.querySelectorAll('.chip').forEach(function (c) { c.remove(); });
            tags.forEach(function (t, i) {
                var chip = document.createElement('span');
                chip.className = 'chip' + (t.charAt(0) === '.' ? ' hid' : '');
                if (t.charAt(0) === '.') { chip.title = L_reserved; }
                chip.appendChild(document.createTextNode(t));
                var x = document.createElement('button');
                x.type = 'button';
                x.setAttribute('aria-label', L_remove.replace('{tag}', t));
                x.appendChild(document.createTextNode('×'));
                x.addEventListener('click', function () { tags.splice(i, 1); sync(); render(); inner.focus(); });
                chip.appendChild(x);
                box.insertBefore(chip, inner);
            });
            sync();
        }
        function commit() {
            inner.value.split(/[\s,]+/).filter(Boolean).forEach(function (t) {
                if (tags.indexOf(t) === -1) { tags.push(t); }
            });
            inner.value = '';
            render();
        }
        inner.addEventListener('keydown', function (e) {
            var typing = inner.value.trim() !== '';
            if (e.key === 'Enter') {
                e.preventDefault();
                if (typing) {
                    commit();            // on valide le tag en cours
                } else if (input.form) {  // champ vide : Entrée enregistre le lien
                    if (input.form.requestSubmit) { input.form.requestSubmit(); } else { input.form.submit(); }
                }
            } else if ((e.key === ',' || e.key === ' ') && typing) {
                e.preventDefault(); commit();
            } else if (e.key === 'Tab' && typing) {
                commit();                // garde le focus suivant naturel
            } else if (e.key === 'Backspace' && inner.value === '' && tags.length) {
                tags.pop(); render(); e.preventDefault();
            }
        });
        inner.addEventListener('blur', commit);
        box.addEventListener('click', function (e) { if (e.target === box) { inner.focus(); } });
        if (input.form) { input.form.addEventListener('submit', commit); }

        box.appendChild(inner);
        render();
    }

    // --- compteur de clics sortants : un signal sans contenu, le lien reste un vrai lien direct ---
    function hit(e) {
        var a = e.target.closest ? e.target.closest('a[data-hit]') : null;
        if (!a || (e.type === 'auxclick' && e.button !== 1) || !navigator.sendBeacon) { return; }
        var base = (document.querySelector('link[rel=stylesheet]').getAttribute('href') || '').replace(/\/style\.css.*$/, '');
        try { navigator.sendBeacon(base + '/hit/' + encodeURIComponent(a.getAttribute('data-hit'))); } catch (err) {}
    }
    document.addEventListener('click', hit);
    document.addEventListener('auxclick', hit);

    document.addEventListener('DOMContentLoaded', function () { initTheme(); initTags(); });
})();
