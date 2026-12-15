<?php
declare(strict_types=1);

// Serveur de dev PHP (php -S localhost:8000 index.php) : seuls ces fichiers statiques sont servis tels quels.
if (PHP_SAPI === 'cli-server' && in_array(strtok($_SERVER['REQUEST_URI'], '?'), ['/style.css', '/site.js', '/logo.svg', '/icon.png'], true)) {
    return false;
}

require __DIR__ . '/app/lib.php';
require __DIR__ . '/app/views.php';
require __DIR__ . '/app/import.php';
require __DIR__ . '/app/admin.php';

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'HEAD') {
    $method = 'GET';
}

// Premier accès : installation par le navigateur. Rien d'autre n'est servi tant qu'elle n'est pas faite.
if (!is_installed()) {
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if (req_path() !== '/install') {
        redirect(url('/install'), 302);
    }
    page_install($method === 'POST');
    exit;
}

cfg('title');
security_headers();
if (!in_array($method, ['GET', 'POST'], true)) {
    fail(405, t('err.method'));
}
$path = req_path();

try {
    // Le compteur de clics reçoit un signal sans formulaire ni jeton : il ne fait qu'incrémenter un nombre.
    $isHit = $method === 'POST' && preg_match('~^/hit/[A-Za-z0-9_-]{4,40}$~', $path);
    if ($method === 'POST' && !$isHit) {
        check_post();
    }
    route($method, $path);
    if ($method === 'GET' && is_admin()) {
        // tâches discrètes, après l'envoi de la page quand le serveur le permet
        if (cfg('update_check') && (int) meta_get('update_checked_at', '0') <= time() - 86400) {
            finish_response();
            update_check_if_due();
        }
        auto_check_after_response();
    }
} catch (Throwable $ex) {
    error_log('shaarlite: ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    fail(500, t('err.internal'));
}

function route(string $m, string $path): void
{
    $get = $m === 'GET';

    /* ---------- public ---------- */
    if ($get && $path === '/') {
        home();
        return;
    }
    if ($get && preg_match('~^/shaare/([A-Za-z0-9_-]{4,40})$~', $path, $mm)) {
        $l = get_link_by_hash($mm[1]);
        if (!$l || ($l['private'] && !is_admin())) {
            fail(404, t('err.not_found_link'));
        }
        public_cache();
        $desc = trim(mb_substr(preg_replace('/\s+/u', ' ', $l['description']) ?? '', 0, 200));
        echo layout($l['title'], render_link($l, is_admin(), '/shaare/' . $l['shorturl']), [
            'canonical' => abs_url('/shaare/' . $l['shorturl']), 'desc' => $desc, 'noindex' => (bool) $l['private'],
        ]);
        return;
    }
    if ($get && preg_match('~^/feed/(atom|rss)$~', $path, $mm)) {
        public_cache();
        $nb = $_GET['nb'] ?? 50;
        $nb = $nb === 'all' ? 1000 : max(1, min(1000, (int) $nb));
        $tags = normalize_tags(str_param($_GET, 'searchtags', 300));
        if ($tags && ($canon = canonical_tags($tags)) !== $tags) { // tag renommé : le flux suit
            redirect(url($path, ['searchtags' => implode(' ', $canon), 'searchterm' => str_param($_GET, 'searchterm', 200),
                'nb' => isset($_GET['nb']) ? str_param($_GET, 'nb', 5) : null]), 301);
        }
        [$rows] = find_links(['tags' => $tags, 'term' => str_param($_GET, 'searchterm', 200)], 1, $nb); // flux toujours public
        header('Content-Type: application/' . $mm[1] . '+xml; charset=utf-8');
        echo feed($mm[1], $rows, abs_url($path), isset($_GET['permalinks'])); // ?permalinks : comme Shaarli, les entrées pointent vers le permalien
        return;
    }
    if ($get && ($path === '/tags/cloud' || $path === '/tags')) {
        public_cache();
        $admin = is_admin();
        $rows = q('SELECT MIN(t.tag) tag, COUNT(*) n FROM tags t JOIN links l ON l.id=t.link_id '
            . ($admin ? '' : 'WHERE l.private=0 ') . 'GROUP BY t.tag COLLATE NOCASE ORDER BY t.tag COLLATE NOCASE')->fetchAll();
        $max = $rows ? max(array_column($rows, 'n')) : 1;
        $h = '<h1>' . t('nav.tags') . ' <small>(' . count($rows) . ')</small></h1><p class="cloud">';
        foreach ($rows as $r) {
            $s = 1 + (int) floor(4 * log((int) $r['n']) / max(1, log($max)));
            if (!$admin && is_hidden_tag($r['tag'])) {
                continue; // tag réservé
            }
            $h .= '<a class="s' . $s . '" href="' . e(url('/', ['searchtags' => $r['tag']])) . '">' . e($r['tag']) . '<sup>' . (int) $r['n'] . '</sup></a> ';
        }
        echo layout(t('nav.tags'), $h . '</p>', ['canonical' => abs_url('/tags/cloud')]);
        return;
    }
    if ($get && preg_match('~^/add-tag/(.+)$~', $path, $mm)) {
        redirect(url('/', ['searchtags' => $mm[1]]), 301);
    }
    if ($get && $path === '/sitemap.xml') {
        public_cache();
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>' . x(abs_url('/')) . "</loc></url>\n";
        foreach (q('SELECT shorturl, COALESCE(updated,created) u FROM links WHERE private=0 ORDER BY created DESC') as $r) {
            echo '<url><loc>' . x(abs_url('/shaare/' . $r['shorturl'])) . '</loc><lastmod>' . date('Y-m-d', (int) $r['u']) . "</lastmod></url>\n";
        }
        echo '</urlset>';
        return;
    }
    if (!$get && preg_match('~^/hit/([A-Za-z0-9_-]{4,40})$~', $path, $mm)) { // clic sortant (signal envoyé par site.js)
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $own = (string) preg_replace('~^https?://~i', '', $origin);
        if ($origin !== '' && !hash_equals((string) ($_SERVER['HTTP_HOST'] ?? ''), $own)) {
            fail(403, t('err.origin'));
        }
        if (cfg('count_hits', 1)) {
            count_hit($mm[1]);
        }
        http_response_code(204);
        header('Cache-Control: no-store');
        return;
    }
    if ($get && $path === '/custom.css') { // couleurs d'accent choisies dans les réglages (pas de style en ligne : CSP)
        $c = accent_colors() ?? fail(404, t('err.page'));
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=31536000, immutable'); // l'adresse change avec les couleurs
        $tag = fn(string $v) => '--acc:' . $v . ';--tag:color-mix(in srgb,' . $v . ' 12%,var(--card))';
        echo ':root{' . $tag($c[0]) . '}'
            . '@media(prefers-color-scheme:dark){:root:not([data-theme=light]){' . $tag($c[1]) . '}}'
            . ':root[data-theme=dark]{' . $tag($c[1]) . '}';
        return;
    }
    if ($get && $path === '/robots.txt') {
        header('Content-Type: text/plain; charset=utf-8');
        echo cfg('noindex') ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nDisallow: " . base_path() . "/admin/\nSitemap: " . abs_url('/sitemap.xml') . "\n";
        return;
    }
    if ($get && in_array($path, ['/daily', '/picture-wall', '/picwall'], true)) {
        redirect(url('/'), 301);
    }
    if ($get && $path === '/open-search') { // même adresse que Shaarli : recherche du site depuis la barre du navigateur
        public_cache();
        header('Content-Type: application/opensearchdescription+xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?><OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">'
            . '<ShortName>' . x(mb_substr((string) cfg('title'), 0, 16)) . '</ShortName><Description>' . x((string) cfg('title')) . '</Description>'
            . '<InputEncoding>UTF-8</InputEncoding><Image width="180" height="180" type="image/png">' . x(abs_url('/icon.png')) . '</Image>'
            . '<Url type="text/html" template="' . x(abs_url('/')) . '?searchterm={searchTerms}"/>'
            . '<Url type="application/atom+xml" template="' . x(abs_url('/feed/atom')) . '?searchterm={searchTerms}"/></OpenSearchDescription>';
        return;
    }
    if ($get && (preg_match('~^/remove-tag/.+$~', $path) || in_array($path, ['/links-per-page', '/untagged-only', '/tags/list'], true))) {
        redirect(url($path === '/tags/list' ? '/tags/cloud' : '/'), 301); // filtres de session de Shaarli, sans équivalent ici
    }
    if ($get && $path === '/daily-rss') { // résumé quotidien de Shaarli : remplacé par le flux RSS
        redirect(url('/feed/rss'), 301);
    }

    /* ---------- connexion ---------- */
    if ($path === '/login') {
        header('Cache-Control: no-store');
        $r = str_param($get ? $_GET : $_POST, 'r', 2500);
        if (is_admin()) {
            redirect(local_target($r));
        }
        if ($get) {
            echo layout(t('login.title'), view_login($r), ['noindex' => true]);
            return;
        }
        if (login_blocked()) {
            http_response_code(429);
            echo layout(t('login.title'), view_login($r, t('login.too_many')), ['noindex' => true]);
            return;
        }
        if (try_login(str_param($_POST, 'login', 200), str_param($_POST, 'password', 1000), !empty($_POST['remember']))) {
            redirect(local_target($r));
        }
        http_response_code(401);
        echo layout(t('login.title'), view_login($r, t('login.bad')), ['noindex' => true]);
        return;
    }

    /* ---------- admin ---------- */
    if (!$get && $path === '/admin/logout') {
        logout();
        redirect(url('/'));
    }
    if ($get && $path === '/admin/shaare') { // formulaire d'ajout, cible du bookmarklet Shaarli
        require_admin();
        $u = trim(str_param($_GET, 'post', 2000));
        $source = str_param($_GET, 'source', 20) === 'bookmarklet' ? 'bookmarklet' : '';
        $existing = $u !== '' ? (q('SELECT * FROM links WHERE url=? LIMIT 1', [$u])->fetch() ?: null) : null;
        if ($existing) {
            echo layout(t('pg.edit'), view_link_form($existing, (int) $existing['id'], $source, t('link.exists', ['date' => fmt_date((int) $existing['created'])])), ['noindex' => true, 'minimal' => true]);
            return;
        }
        $l = ['url' => $u, 'title' => str_param($_GET, 'title', 500), 'description' => str_param($_GET, 'description'),
            'tags' => implode(' ', normalize_tags(str_param($_GET, 'tags', 500))), 'private' => (int) cfg('default_private', 0)];
        echo layout(t('nav.add'), view_link_form($l, null, $source), ['noindex' => true, 'minimal' => true]);
        return;
    }
    if ($get && preg_match('~^/admin/shaare/(\d+)$~', $path, $mm)) {
        require_admin();
        $l = get_link((int) $mm[1]) ?? fail(404, t('err.not_found_link'));
        if (!valid_http_url($l['url'])) {
            $l['url'] = ''; // note
        }
        echo layout(t('pg.edit'), view_link_form($l, (int) $l['id'], ''), ['noindex' => true]);
        return;
    }
    if (!$get && $path === '/admin/shaare') {
        require_admin();
        $id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : null;
        $u = str_replace(' ', '%20', trim(str_param($_POST, 'url', 2000)));
        $l = ['url' => $u, 'title' => trim(str_param($_POST, 'title', 500)), 'description' => trim(str_replace("\r\n", "\n", str_param($_POST, 'description', 20000))),
            'tags' => implode(' ', normalize_tags(str_param($_POST, 'tags', 1000))), 'private' => !empty($_POST['private']) ? 1 : 0];
        $source = str_param($_POST, 'source', 20) === 'bookmarklet' ? 'bookmarklet' : '';
        $old = $id ? (get_link($id) ?? fail(404, t('err.not_found_link'))) : null;
        if (!empty($_POST['suggest'])) { // « Proposer une description » : on lit la page, on préremplit, on n'enregistre rien
            require_once __DIR__ . '/app/checker.php';
            $m = valid_http_url($u) ? fetch_page_meta($u) : ['error' => t('suggest.need_url')];
            if (isset($m['error'])) {
                $msg = t('suggest.none', ['error' => $m['error']]);
            } elseif ($m['desc'] === '') {
                $msg = t('suggest.no_desc');
            } else {
                $l['description'] = $m['desc'];
                $msg = t('suggest.ok');
            }
            if ($l['title'] === '' && ($m['title'] ?? '') !== '') {
                $l['title'] = $m['title'];
            }
            echo layout($id ? t('pg.edit') : t('nav.add'), view_link_form($l, $id, $source, $msg), ['noindex' => true, 'minimal' => $id === null]);
            return;
        }
        if ($u !== '' && !valid_http_url($u)) {
            http_response_code(422);
            echo layout(t('pg.link'), view_link_form($l, $id, $source, t('link.bad_url')), ['noindex' => true, 'minimal' => $id === null]);
            return;
        }
        if ($u === '' && $old) {
            $u = '/shaare/' . $old['shorturl'];
        }
        if ($l['title'] === '') {
            $l['title'] = $u !== '' && $u[0] !== '/' ? $u : t('note.default_title');
        }
        $id = save_link($id, $u, $l['title'], $l['description'], explode(' ', $l['tags']) === [''] ? [] : explode(' ', $l['tags']), (bool) $l['private']);
        if ($source === 'bookmarklet') {
            echo layout(t('pg.saved'), '<p class="notice ok">' . t('bookmarklet.saved') . '</p>', ['noindex' => true, 'minimal' => true, 'close' => true]);
            return;
        }
        redirect(url('/shaare/' . get_link($id)['shorturl']));
    }
    if (!$get && $path === '/admin/shaare/delete') {
        require_admin();
        if (empty($_POST['confirm']) || !ctype_digit((string) ($_POST['id'] ?? ''))) {
            fail(400, t('err.delete_unconfirmed'));
        }
        delete_link((int) $_POST['id']);
        redirect(local_target(str_param($_POST, 'back', 2500))); // retour à la liste d'où l'on vient
    }
    if (!$get && $path === '/admin/check') {
        require_admin();
        $l = ctype_digit((string) ($_POST['id'] ?? '')) ? get_link((int) $_POST['id']) : null;
        $l ?? fail(404, t('err.not_found_link'));
        switch ($_POST['do'] ?? '') {
            case 'recheck':
                reset_check((int) $l['id']);
                q('UPDATE links SET check_ignore=0 WHERE id=?', [$l['id']]);
                break;
            case 'ignore':
                reset_check((int) $l['id']);
                q('UPDATE links SET check_ignore=1 WHERE id=?', [$l['id']]);
                break;
            case 'archive':
                if (valid_http_url($l['url']) && !str_starts_with($l['url'], 'https://web.archive.org/')) {
                    q('UPDATE links SET url=?, updated=?, check_ignore=1 WHERE id=?', [archive_url($l), time(), $l['id']]);
                    reset_check((int) $l['id']);
                    bump_rev();
                }
                break;
            default:
                fail(400, t('err.unknown_action'));
        }
        redirect(local_target(str_param($_POST, 'back', 2500)));
    }
    if ($get && $path === '/admin/tools') {
        require_admin();
        page_tools();
        return;
    }
    if ($get && $path === '/admin/welcome') {
        require_admin();
        page_welcome();
        return;
    }
    if (!$get && $path === '/admin/import') {
        require_admin();
        page_import();
        return;
    }
    if ($path === '/admin/tags') {
        require_admin();
        page_tags(!$get);
        return;
    }
    if ($path === '/admin/settings') {
        require_admin();
        page_settings(!$get);
        return;
    }
    if (!$get && $path === '/admin/check/run') {
        require_admin();
        function_exists('curl_multi_init') ? page_tools(run_check_now(40, 45)) : page_tools(t('err.no_curl'), true);
        return;
    }
    if (!$get && $path === '/admin/update/install') { // mise à jour en un clic : mot de passe redemandé
        require_admin();
        require_once __DIR__ . '/app/update.php';
        if (!password_verify(str_param($_POST, 'current', 1000), (string) cfg('password_hash'))) {
            usleep(random_int(200000, 400000));
            page_tools(t('update.bad_password'), true);
            return;
        }
        try {
            $msg = update_install();
        } catch (RuntimeException $ex) {
            page_tools(t('update.cancelled', ['msg' => $ex->getMessage()]), true);
            return;
        }
        meta_set('flash', $msg); // affiché par la page suivante, servie par le nouveau code
        redirect(url('/admin/tools'));
    }
    if (!$get && $path === '/admin/update/check') {
        require_admin();
        $m = update_check_run();
        page_tools($m, in_array($m, [t('update.check_no_curl'), t('update.check_no_response'), t('update.check_bad_response')], true));
        return;
    }
    if (!$get && $path === '/admin/backups') { // supprimer une sauvegarde, ou toutes
        require_admin();
        require_once __DIR__ . '/app/update.php';
        if (($_POST['do'] ?? '') === 'clear') {
            $n = 0;
            foreach (list_backups() as $b) {
                if (delete_backup($b['name'])) {
                    $n++;
                }
            }
            page_tools(t($n > 1 ? 'backup.cleared_other' : 'backup.cleared_one', ['n' => $n]));
        } else {
            $ok = delete_backup(str_param($_POST, 'name', 200));
            page_tools($ok ? t('backup.deleted') : t('backup.not_found'), !$ok);
        }
        return;
    }
    if ($get && $path === '/admin/security') {
        require_admin();
        page_security();
        return;
    }
    if ($path === '/install') {
        redirect(url('/'), 302);
    }
    if ($get && $path === '/admin/export') {
        require_admin();
        $rows = q('SELECT * FROM links ORDER BY created DESC, id DESC')->fetchAll();
        $name = 'bookmarks_' . date('Ymd_His');
        if (($_GET['format'] ?? '') === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '.json"');
            echo json_encode(array_map(fn($l) => [
                'id' => (int) $l['id'], 'url' => $l['url'], 'shorturl' => $l['shorturl'], 'title' => $l['title'],
                'description' => $l['description'], 'tags' => array_values(array_filter(explode(' ', $l['tags']))),
                'private' => (bool) $l['private'], 'created' => date('c', (int) $l['created']),
                'updated' => $l['updated'] ? date('c', (int) $l['updated']) : '',
            ], $rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.html"');
        echo netscape_export($rows);
        return;
    }

    fail(404, t('err.page'));
}

function home(): void
{
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    // Anciennes URL Shaarli : /?HASH, /?post=…, /?do=…
    if (preg_match('~^[A-Za-z0-9_-]{6}$~', $qs)) {
        redirect(url('/shaare/' . $qs), 301);
    }
    if (isset($_GET['post'])) {
        redirect(url('/admin/shaare') . '?' . $qs, 302);
    }
    $do = str_param($_GET, 'do', 20);
    if ($do === 'rss' || $do === 'atom') { // très anciens flux Shaarli : mêmes filtres, nouvelle adresse
        redirect(url('/feed/' . $do, ['searchtags' => str_param($_GET, 'searchtags', 300), 'searchterm' => str_param($_GET, 'searchterm', 200),
            'nb' => isset($_GET['nb']) ? str_param($_GET, 'nb', 5) : null]) . (isset($_GET['permalinks']) ? (count(array_intersect_key($_GET, ['searchtags' => 1, 'searchterm' => 1, 'nb' => 1])) ? '&' : '?') . 'permalinks' : ''), 301);
    }
    if ($do === 'dailyrss') {
        redirect(url('/feed/rss'), 301);
    }
    if ($do === 'login') {
        redirect(url('/login'), 302);
    }
    if ($do === 'tagcloud' || $do === 'taglist') {
        redirect(url('/tags/cloud'), 301);
    }
    if ($do === 'opensearch') {
        redirect(url('/open-search'), 301);
    }
    if (in_array($do, ['daily', 'picwall'], true)) { // pages de Shaarli sans équivalent : retour à l'accueil
        redirect(url('/'), 301);
    }
    if (in_array($do, ['tools', 'configure', 'addlink', 'changepasswd', 'changetag', 'import', 'export', 'pluginadmin', 'logout'], true)) {
        redirect(url($do === 'addlink' ? '/admin/shaare' : '/admin/tools'), 302);
    }
    if (isset($_GET['linksperpage']) || isset($_GET['untaggedonly'])) { // anciens réglages d'affichage passés dans l'adresse
        redirect(url('/', ['searchtags' => str_param($_GET, 'searchtags', 300), 'searchterm' => str_param($_GET, 'searchterm', 200)]), 301);
    }

    public_cache();
    $admin = is_admin();
    $term = trim(str_param($_GET, 'searchterm', 200));
    $tags = normalize_tags(str_param($_GET, 'searchtags', 300));
    if ($tags && ($canon = canonical_tags($tags)) !== $tags) { // tag renommé, fusionné ou écrit avec une autre casse
        redirect(url('/', ['searchtags' => implode(' ', $canon), 'searchterm' => $term]), 301);
    }
    $flagged = $admin && !empty($_GET['flagged']);
    $vis = $admin && in_array(str_param($_GET, 'visibility', 10), ['private', 'public'], true) ? str_param($_GET, 'visibility', 10) : '';
    $notes = $admin && !empty($_GET['notes']);
    $checks = ['failing' => t('check.filter.failing'), 'blocked' => t('check.filter.blocked'), 'ok' => t('check.filter.ok'), 'ignored' => t('check.filter.ignored'), 'unchecked' => t('check.filter.unchecked')];
    $check = $admin && isset($checks[str_param($_GET, 'check', 12)]) ? str_param($_GET, 'check', 12) : '';
    $page = max(1, min(1000000, (int) str_param($_GET, 'page', 12))); // borné : pas de dépassement dans le calcul du décalage
    $per = max(1, (int) cfg('per_page', 20));
    [$rows, $total] = find_links(['term' => $term, 'tags' => $tags, 'flagged' => $flagged, 'admin' => $admin,
        'visibility' => $vis, 'notes' => $notes, 'check' => $check], $page, $per);
    $pages = max(1, (int) ceil($total / $per));
    if ($page > $pages) {
        fail(404, t('err.page'));
    }
    $params = ['searchterm' => $term, 'searchtags' => implode(' ', $tags), 'flagged' => $flagged ? 1 : null,
        'visibility' => $vis ?: null, 'notes' => $notes ? 1 : null, 'check' => $check ?: null];
    $back = substr(url('/', $params + ['page' => $page > 1 ? $page : null]), strlen(base_path()));

    $h = '';
    $title = '';
    if ($flagged || $check) { // vue « contrôle des liens » : onglets d'admin + un filtre par état
        $n = q("SELECT COALESCE(SUM(flagged),0) flagged, COALESCE(SUM(fail_count>0 AND flagged=0),0) failing,
                COALESCE(SUM(check_state='blocked'),0) blocked, COALESCE(SUM(check_state='ok'),0) ok, COALESCE(SUM(check_ignore),0) ignored,
                COALESCE(SUM(last_checked IS NULL AND check_ignore=0 AND url LIKE 'http%'),0) unchecked FROM links")->fetch();
        $h .= admin_tabs('flagged') . '<nav class="filters" aria-label="' . t('filter.check_aria') . '">'
            . '<a' . ($flagged ? ' class="on" aria-current="true"' : '') . ' href="' . e(url('/', ['flagged' => 1])) . '">' . t('home.to_verify') . ' <small>' . (int) $n['flagged'] . '</small></a>';
        foreach ($checks as $k => $label) {
            $h .= '<a' . ($check === $k ? ' class="on" aria-current="true"' : '') . ' href="' . e(url('/', ['check' => $k])) . '">' . ucfirst($label) . ' <small>' . (int) $n[$k] . '</small></a>';
        }
        $h .= '</nav>';
    }
    if ($admin && !$flagged && !$check) { // filtres rapides, visibles seulement une fois connecté
        $keep = ['searchterm' => $term, 'searchtags' => implode(' ', $tags)];
        $n = q("SELECT COALESCE(SUM(private),0) priv, COALESCE(SUM(url LIKE '/shaare/%'),0) notes, COUNT(*) total FROM links")->fetch();
        $opt = [
            [t('filter.all'), $keep, !$vis && !$notes && !$flagged, (int) $n['total']],
            [t('filter.private'), $keep + ['visibility' => 'private'], $vis === 'private' && !$notes, (int) $n['priv']],
            [t('filter.public'), $keep + ['visibility' => 'public'], $vis === 'public' && !$notes, (int) $n['total'] - (int) $n['priv']],
            [t('filter.notes'), $keep + ['notes' => 1], $notes, (int) $n['notes']],
        ];
        $h .= '<nav class="filters" aria-label="' . t('filter.aria') . '">';
        foreach ($opt as [$label, $p, $on, $count]) {
            $h .= '<a' . ($on ? ' class="on" aria-current="true"' : '') . ' href="' . e(url('/', $p)) . '">' . $label . ' <small>' . $count . '</small></a>';
        }
        $h .= '</nav>';
    }
    if ($flagged || $term !== '' || $tags || $vis || $notes || $check) {
        $bits = [];
        if ($flagged) {
            $bits[] = t('home.bit_flagged');
        }
        if ($check) {
            $bits[] = t('home.bit_check', ['state' => $checks[$check]]);
        }
        if ($vis) {
            $bits[] = $vis === 'private' ? t('home.bit_private') : t('home.bit_public');
        }
        if ($notes) {
            $bits[] = t('home.bit_notes');
        }
        if ($term !== '') {
            $bits[] = t('home.bit_term', ['term' => e($term)]);
        }
        foreach ($tags as $t) {
            $bits[] = '<span class="tag">' . e($t) . '</span>';
        }
        $h .= '<p class="filter">' . t($total > 1 ? 'home.results_other' : 'home.results_one', ['n' => $total]) . ' ' . implode(' + ', $bits)
            . ' · <a href="' . e(url('/')) . '">' . t('home.show_all') . '</a></p>';
        $title = $flagged ? t('home.to_verify') : trim(($notes ? t('filter.notes') . ' ' : '') . ($vis === 'private' ? t('filter.private') . ' ' : ($vis === 'public' ? t('filter.public') . ' ' : '')) . $term . ' ' . implode(' ', $tags));
    }
    if (!$rows) {
        $h .= '<p class="notice">' . t('home.empty') . '</p>';
    }
    foreach ($rows as $l) {
        $h .= render_link($l, $admin, $back);
    }
    $h .= pager($page, $pages, $params);
    if ($page > 1) {
        $title = trim($title . ' – ' . t('home.page_n', ['n' => $page]), ' –');
        $title = $title === t('home.page_n', ['n' => $page]) ? t('pager.page_short', ['n' => $page]) : $title;
    }
    echo layout($title, $h, [
        'term' => $term,
        'noindex' => $term !== '' || $flagged || $vis || $notes || $check,
        'canonical' => abs_url('/', $params + ['page' => $page > 1 ? $page : null]),
        'prev' => $page > 1 ? abs_url('/', $params + ['page' => $page - 1 > 1 ? $page - 1 : null]) : null,
        'next' => $page < $pages ? abs_url('/', $params + ['page' => $page + 1]) : null,
    ]);
}
