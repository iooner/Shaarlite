<?php
declare(strict_types=1);

/** Pages d'administration : installation, outils, réglages, import, contrôle des liens. */

/* ---------- installation par le navigateur ---------- */

function install_requirements(): array
{
    $err = [];
    if (PHP_VERSION_ID < 80100) {
        $err[] = t('install.php_version', ['ver' => PHP_VERSION]);
    }
    if (!extension_loaded('pdo_sqlite')) {
        $err[] = t('install.pdo_sqlite');
    }
    $dir = data_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        $err[] = t('install.data_writable', ['dir' => basename($dir)]);
    }
    return $err;
}

/** Page autonome, sans menu : utilisée tant que le site n'est pas installé. */
function bare_page(string $title, string $body): string
{
    return '<!doctype html><html lang="' . e(lang_code()) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($title) . '</title>'
        . '<link rel="stylesheet" href="' . e(asset_url('/style.css')) . '">'
        . '<link rel="icon" type="image/svg+xml" href="' . e(asset_url('/logo.svg')) . '">'
        . '<link rel="icon" type="image/png" sizes="180x180" href="' . e(asset_url('/icon.png')) . '">'
        . '<link rel="apple-touch-icon" href="' . e(asset_url('/icon.png')) . '">'
        . '<script src="' . e(asset_url('/site.js')) . '"></script></head><body><main>' . $body . '</main></body></html>';
}

function tz_select(string $current): string
{
    $h = '<select name="timezone">';
    foreach (timezone_identifiers_list() as $tz) {
        $h .= '<option' . ($tz === $current ? ' selected' : '') . '>' . e($tz) . '</option>';
    }
    return $h . '</select>';
}

function valid_base_url(string $u): bool
{
    return (bool) preg_match('~^https?://[a-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._\~/-]*)?$~i', $u);
}

/** Ajouté d'office au titre à l'installation ; se retire ensuite dans les réglages. */
const TITLE_SUFFIX = ' - Shaarli(te)';

function page_install(bool $post): void
{
    header('Cache-Control: no-store');
    $req = install_requirements();
    $v = [
        'title' => trim(str_param($_POST, 'title', 100)),
        'base_url' => rtrim(trim(str_param($_POST, 'base_url', 300)), '/') ?: detect_base_url(),
        'timezone' => str_param($_POST, 'timezone', 60) ?: (date_default_timezone_get() ?: 'UTC'),
        'username' => trim(str_param($_POST, 'username', 60)),
    ];
    $langs = lang_available();
    $curLang = isset($langs[(string) ($_POST['lang'] ?? '')]) ? (string) $_POST['lang'] : lang_code();
    $errors = [];
    if ($post && !$req) {
        $p1 = str_param($_POST, 'password', 1000);
        if ($v['title'] === '') {
            $errors[] = t('install.need_title');
        }
        if ($v['username'] === '') {
            $errors[] = t('install.need_user');
        }
        if (strlen($p1) < 12) {
            $errors[] = t('install.pw_short');
        }
        if ($p1 !== str_param($_POST, 'password2', 1000)) {
            $errors[] = t('install.pw_mismatch');
        }
        if (!valid_base_url($v['base_url'])) {
            $errors[] = t('err.bad_base_url');
        }
        if (!in_array($v['timezone'], timezone_identifiers_list(), true)) {
            $errors[] = t('err.bad_timezone');
        }
        if (!$errors) {
            $c = $v;
            if (!str_ends_with($c['title'], TITLE_SUFFIX)) {
                $c['title'] .= TITLE_SUFFIX;
            }
            $c += [
                'password_hash' => password_hash($p1, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT),
                'db' => 'links-' . bin2hex(random_bytes(12)) . '.db', // nom imprévisible : non téléchargeable même sans .htaccess
                'per_page' => 20, 'default_private' => 0, 'links_new_tab' => 0, 'lang' => $curLang, 'auto_check' => 0,
                'update_check' => empty($_POST['update_check']) ? 0 : 1,
            ];
            if (!config_write($c, true)) {
                $errors[] = is_installed() ? t('install.taken') : t('err.config_write');
            } else {
                db_init();
                @chmod(data_dir() . '/' . $c['db'], 0600);
                open_admin_session(); // la personne qui vient de créer le compte est connectée d'office
                redirect(url('/admin/security', ['first' => 1]));
            }
        }
    }
    $h = '<h1>' . t('install.title') . '</h1>';
    foreach (array_merge($req, $errors) as $m) {
        $h .= '<p class="notice warn">' . e($m) . '</p>';
    }
    if (!$req) {
        $h .= '<form class="form" method="post" action="' . e(url('/install')) . '">'
            . '<label>' . t('install.title_label') . ' <small>' . t('install.title_hint', ['suffix' => e(trim(TITLE_SUFFIX))]) . '</small>'
            . '<input type="text" name="title" value="' . e($v['title']) . '" maxlength="80" placeholder="' . t('install.title_placeholder') . '" required autofocus></label>'
            . '<label>' . t('login.user') . '<input type="text" name="username" value="' . e($v['username']) . '" autocomplete="username" required></label>'
            . '<label>' . t('login.password') . ' <small>' . t('install.pw_hint') . '</small><input type="password" name="password" autocomplete="new-password" minlength="12" required></label>'
            . '<label>' . t('install.pw2_label') . '<input type="password" name="password2" autocomplete="new-password" minlength="12" required></label>'
            . '<label>' . t('install.base_label') . ' <small>' . t('install.base_hint') . '</small><input type="text" name="base_url" value="' . e($v['base_url']) . '" required></label>'
            . '<label>' . t('settings.timezone') . tz_select($v['timezone']) . '</label>'
            . (count($langs) > 1 ? '<label>' . t('settings.language') . '<select name="lang">'
                . implode('', array_map(fn($k, $vv) => '<option value="' . e($k) . '"' . ($k === $curLang ? ' selected' : '') . '>' . e($vv) . '</option>', array_keys($langs), array_values($langs)))
                . '</select></label>' : '')
            . '<label class="inline"><input type="checkbox" name="update_check" value="1"' . ((!$post || !empty($_POST['update_check'])) ? ' checked' : '') . '> '
            . t('install.update_label') . ' <small>' . t('install.update_hint') . '</small></label>'
            . '<p><button class="primary">' . t('install.submit') . '</button></p></form>';
    }
    echo bare_page(t('install.page_title'), $h);
}

/* ---------- vérification de sécurité ---------- */

/** Le site s'interroge lui-même comme le ferait un visiteur. Renvoie [code HTTP, corps] ou null si impossible. */
function self_request(string $path): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init(abs_url($path));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_USERAGENT => 'Shaarlite-autotest']);
    $out = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ($out === false || $code === 0) ? null : [$code, (string) $out];
}

/** Chemin web du dossier de données, ou null s'il est hors du site. */
function data_web_path(): ?string
{
    $root = realpath(ROOT);
    $data = realpath(data_dir());
    if ($root === false || $data === false || !str_starts_with($data, $root . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return '/' . trim(str_replace(DIRECTORY_SEPARATOR, '/', substr($data, strlen($root))), '/');
}

/** Peut-on se tester soi-même ? Pas avec le serveur de test de PHP à un seul processus (il se bloquerait). */
function can_self_test(): bool
{
    return function_exists('curl_init') && !(PHP_SAPI === 'cli-server' && (int) getenv('PHP_CLI_SERVER_WORKERS') < 2);
}

/** Renvoie '1' (exposé), '0' (protégé) ou '?' (test impossible) et mémorise le résultat. */
function data_probe(): string
{
    $res = '?';
    $web = data_web_path();
    if ($web === null) {
        $res = '0'; // dossier hors du site
    } elseif (can_self_test()) {
        $token = bin2hex(random_bytes(16));
        $name = 'probe-' . bin2hex(random_bytes(6)) . '.txt';
        @file_put_contents(data_dir() . '/' . $name, $token);
        $r = self_request($web . '/' . $name);
        @unlink(data_dir() . '/' . $name);
        if ($r !== null) {
            $res = str_contains($r[1], $token) ? '1' : '0';
        }
    }
    meta_set('data_exposed', $res);
    return $res;
}

/**
 * Liste des contrôles : chaque élément = [état, intitulé, explication].
 * États : ok, warn (à améliorer), fail (à corriger), unknown (non vérifiable ici).
 */
function security_checks(): array
{
    $c = [];
    $self = can_self_test();
    $reach = true; // devient faux si le site n'arrive pas à s'appeler lui-même

    // 1. données
    $d = data_probe();
    if ($d === '?') {
        $reach = false;
    }
    $c[] = match ($d) {
        '0' => ['ok', t('sec.data.ok_title'), data_web_path() === null ? t('sec.data.ok_out') : t('sec.data.ok_probe')],
        '1' => ['fail', t('sec.data.bad_title'), t('sec.data.bad_why')],
        default => ['unknown', t('sec.data.unknown_title'), t('sec.data.unknown_why')],
    };

    // 2. code et scripts, 3. fichiers qui ne doivent pas être servis
    $probes = [
        ['/app/index.html', t('sec.app.ok'), t('sec.app.bad'), fn($r) => $r[0] === 200, 'fail', t('sec.app.why')],
        ['/bin/index.html', t('sec.bin.ok'), t('sec.bin.bad'), fn($r) => $r[0] === 200, 'fail', t('sec.bin.why')],
        ['/README.md', t('sec.readme.ok'), t('sec.readme.bad'), fn($r) => $r[0] === 200 && str_contains($r[1], 'Shaarlite'), 'warn', t('sec.readme.why')],
    ];
    if (is_dir(ROOT . '/.git')) {
        $probes[] = ['/.git/config', t('sec.git.ok'), t('sec.git.bad'), fn($r) => $r[0] === 200 && str_contains($r[1], '[core]'), 'fail', t('sec.git.why')];
    }
    foreach ($probes as [$path, $okLabel, $badLabel, $exposed, $level, $why]) {
        $r = ($self && $reach) ? self_request($path) : null;
        if ($r === null) {
            $reach = false;
            $c[] = ['unknown', t('sec.unverifiable', ['label' => $okLabel]), t('sec.check_manually', ['path' => $path])];
        } elseif ($exposed($r)) {
            $c[] = [$level, $badLabel, $why];
        } else {
            $c[] = ['ok', $okLabel, t('sec.server_response', ['code' => $r[0]])];
        }
    }

    // 4. HTTPS
    $host = (string) parse_url(base(), PHP_URL_HOST);
    if (is_https()) {
        $c[] = ['ok', t('sec.https.ok_title'), t('sec.https.ok_why')];
    } elseif (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
        $c[] = ['ok', t('sec.https.local_title'), t('sec.https.local_why')];
    } else {
        $c[] = ['fail', t('sec.https.bad_title'), t('sec.https.bad_why')];
    }

    // 5. droits des fichiers (sans objet sous Windows)
    if (DIRECTORY_SEPARATOR === '/') {
        $loose = [];
        foreach ([data_dir() . '/config.php', data_dir() . '/' . cfg('db', 'links.db')] as $f) {
            if (is_file($f) && (fileperms($f) & 0007)) {
                $loose[] = basename($f);
            }
        }
        $c[] = $loose
            ? ['warn', t('sec.perms.warn_title'), t('sec.perms.warn_why', ['files' => implode(', ', $loose)])]
            : ['ok', t('sec.perms.ok_title'), t('sec.perms.ok_why')];
    }

    // 6. nom de base
    $c[] = preg_match('/^links-[a-f0-9]{16,}\.db$/', (string) cfg('db', 'links.db'))
        ? ['ok', t('sec.db.ok_title'), t('sec.db.ok_why')]
        : ['warn', t('sec.db.warn_title'), t('sec.db.warn_why', ['db' => cfg('db', 'links.db')])];

    // 7. affichage des erreurs PHP
    $de = strtolower((string) (ini_get_all(null, true)['display_errors']['global_value'] ?? '0'));
    $c[] = in_array($de, ['1', 'on', 'stdout', 'yes', 'true'], true)
        ? ['warn', t('sec.errors.warn_title'), t('sec.errors.warn_why')]
        : ['ok', t('sec.errors.ok_title'), t('sec.errors.ok_why')];

    // 8. version de PHP
    $c[] = PHP_VERSION_ID >= 80300
        ? ['ok', 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, t('sec.php.ok_why')]
        : ['warn', 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, t('sec.php.warn_why')];

    return $c;
}

function page_security(): void
{
    $first = !empty($_GET['first']);
    $checks = security_checks();
    $n = array_count_values(array_column($checks, 0)) + ['ok' => 0, 'warn' => 0, 'fail' => 0, 'unknown' => 0];
    $label = ['ok' => t('sec.state.ok'), 'warn' => t('sec.state.warn'), 'fail' => t('sec.state.fail'), 'unknown' => t('sec.state.unknown')];
    $h = ($first ? '' : admin_tabs('security')) . '<h1>' . t('sec.page_title') . '</h1>';
    if ($first) {
        $h .= '<p>' . t('sec.first_intro') . '</p>';
    }
    $h .= '<p class="notice' . ($n['fail'] ? ' warn' : ($n['warn'] ? '' : ' ok')) . '">'
        . t($n['ok'] > 1 ? 'sec.points_other' : 'sec.points_one', ['n' => $n['ok']])
        . ($n['fail'] ? t('sec.sum_fail', ['n' => $n['fail']]) : '') . ($n['warn'] ? t('sec.sum_warn', ['n' => $n['warn']]) : '')
        . ($n['unknown'] ? t($n['unknown'] > 1 ? 'sec.sum_unknown_other' : 'sec.sum_unknown_one', ['n' => $n['unknown']]) : '') . '.</p><ul class="checks">';
    foreach ($checks as [$st, $title, $detail]) {
        $h .= '<li class="' . $st . '"><span class="st">' . $label[$st] . '</span><div><b>' . e($title) . '</b><br><small>' . e($detail) . '</small></div></li>';
    }
    $h .= '</ul>';
    if ($n['unknown']) {
        $h .= '<h2>' . t('sec.manual_title') . '</h2><p>' . t('sec.manual_intro') . '</p><ul>';
        $manual = ['/app/index.html', '/bin/index.html', '/README.md'];
        if (($w = data_web_path()) !== null) {
            array_unshift($manual, $w . '/index.html');
        }
        foreach ($manual as $p) {
            $h .= '<li><a href="' . e(url($p)) . '" rel="noopener">' . e(abs_url($p)) . '</a></li>';
        }
        $h .= '</ul>' . (PHP_SAPI === 'cli-server' ? '<p><small>' . t('sec.manual_cli') . '</small></p>' : '');
    }
    $again = url('/admin/security', ['first' => $first ? 1 : null]);
    $h .= '<p>' . ($first
            ? '<a class="btn" href="' . e(url('/admin/welcome')) . '">' . t('sec.continue_import') . '</a> <a href="' . e($again) . '">' . t('sec.recheck') . '</a>'
            : '<a class="btn" href="' . e($again) . '">' . t('sec.recheck') . '</a>') . '</p>'
        . '<p><small>' . t('sec.not_audit') . '</small></p>';
    echo layout(t('tab.security'), $h, ['noindex' => true]);
}

/* ---------- outils ---------- */

/** Onglets communs aux pages d'administration. */
function admin_tabs(string $current): string
{
    $n = (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn();
    $tabs = [
        'tools' => [t('tab.tools'), url('/admin/tools')],
        'tags' => [t('nav.tags'), url('/admin/tags')],
        'settings' => [t('tab.settings'), url('/admin/settings')],
        'security' => [t('tab.security'), url('/admin/security')],
        'flagged' => [t('home.to_verify') . ($n ? ' <b class="count">' . $n . '</b>' : ''), url('/', ['flagged' => 1])],
    ];
    $h = '<nav class="tabs" aria-label="' . t('tab.admin_aria') . '">';
    foreach ($tabs as $k => [$label, $href]) {
        $h .= '<a' . ($k === $current ? ' class="on" aria-current="page"' : '') . ' href="' . e($href) . '">' . $label . '</a>';
    }
    return $h . '</nav>';
}

function page_tools(string $flash = '', bool $error = false): void
{
    if (meta_get('schema_for') !== APP_VERSION) { // première page d'admin après une mise à jour (en un clic ou par FTP)
        db_init();
        meta_set('schema_for', APP_VERSION);
    }
    if ($flash === '' && ($f = (string) meta_get('flash', '')) !== '') {
        $flash = $f;
        meta_set('flash', '');
    }
    $s = q("SELECT COUNT(*) total, COALESCE(SUM(private),0) priv, COALESCE(SUM(url LIKE '/shaare/%'),0) notes,
            COALESCE(SUM(last_checked IS NOT NULL),0) checked,
            COALESCE(SUM(flagged),0) flagged, COALESCE(SUM(check_state='ok'),0) ok, COALESCE(SUM(check_state='blocked'),0) blocked,
            COALESCE(SUM(fail_count>0 AND flagged=0),0) failing, COALESCE(SUM(check_ignore),0) ignored FROM links")->fetch();
    $tags = (int) q('SELECT COUNT(DISTINCT tag) FROM tags')->fetchColumn();
    $bm = "javascript:(function(){var u=location.href,t=document.title||u,d=String(document.getSelection()).slice(0,4000);"
        . "window.open(" . json_encode(abs_url('/admin/shaare'), JSON_UNESCAPED_SLASHES) . "+'?post='+encodeURIComponent(u)+'&title='+encodeURIComponent(t)+'&description='+encodeURIComponent(d)+'&source=bookmarklet','_blank','menubar=no,height=800,width=600,toolbar=no,scrollbars=yes,status=no');})();";
    $h = admin_tabs('tools');
    if ($flash !== '') {
        $h .= '<p class="notice ' . ($error ? 'warn' : 'ok') . '">' . e($flash) . '</p>';
    }
    $exp = meta_get('data_exposed', '?');
    if ($exp === '1') {
        $h .= '<p class="notice warn">' . t('tools.data_warn') . '</p>';
    }

    // vue d'ensemble : chaque chiffre mène à la liste correspondante
    $tile = fn(int $n, string $label, string $href) => '<a class="stat" href="' . e($href) . '"><b>' . number_format($n, 0, ',', ' ') . '</b><span>' . $label . '</span></a>';
    $h .= '<div class="stats">'
        . $tile((int) $s['total'], t('stat.links'), url('/'))
        . $tile((int) $s['priv'], t('stat.private'), url('/', ['visibility' => 'private']))
        . $tile((int) $s['notes'], t('stat.notes'), url('/', ['notes' => 1]))
        . $tile($tags, t('stat.tags'), url('/tags/cloud'))
        . $tile((int) $s['flagged'], t('stat.flagged'), url('/', ['flagged' => 1]))
        . '</div><div class="cards">';

    // ajouter depuis le navigateur
    $h .= '<section class="card"><h2>' . t('tools.bm_title') . '</h2>'
        . '<p>' . t('tools.bm_intro') . '</p>'
        . '<p><a class="bm" href="' . e($bm) . '">✚ Shaarli(te)</a></p>'
        . '<p class="hint">' . t('tools.bm_note') . '</p></section>';

    // contrôle des liens
    $h .= '<section class="card"><h2>' . t('tools.check_title') . '</h2>';
    if (function_exists('curl_multi_init')) {
        $kv = fn(string $k, string $label) => '<a href="' . e(url('/', ['check' => $k])) . '"><b>' . (int) $s[$k] . '</b> ' . $label . '</a>';
        $h .= '<p class="kv"><span><b>' . (int) $s['checked'] . '</b> ' . t('tools.checked') . '</span>' . $kv('ok', t('check.filter.ok')) . $kv('blocked', t('check.filter.blocked'))
            . $kv('failing', t('check.filter.failing')) . $kv('ignored', t('tools.kv_excluded'))
            . '<a href="' . e(url('/', ['flagged' => 1])) . '"><b>' . (int) $s['flagged'] . '</b> ' . t('home.to_verify') . '</a></p>'
            . '<form method="post" action="' . e(url('/admin/check/run')) . '">' . csrf_field() . '<p><button>' . t('tools.check_now') . '</button></p></form>'
            . '<p class="hint">' . t('tools.check_hint') . '</p>'
            . '<details><summary>' . t('tools.automate') . '</summary><p class="hint">' . t('tools.automate_hint', ['settings' => '<a href="' . e(url('/admin/settings')) . '">' . t('tools.settings_word') . '</a>']) . '</p><pre>php ' . e((realpath(ROOT) ?: ROOT) . '/bin/check.php') . ' --limit=300</pre></details>';
    } else {
        $h .= '<p class="notice">' . t('tools.no_curl') . '</p>';
    }
    $h .= '</section>';

    // importer
    $files = [];
    foreach (glob(data_dir() . '/import/*') ?: [] as $f) {
        if (is_file($f) && filesize($f) <= IMPORT_MAX_BYTES) {
            $files[] = basename($f);
        }
    }
    $h .= '<section class="card"><h2>' . t('tools.import_title') . '</h2>'
        . '<p>' . t('tools.import_intro') . '</p>'
        . '<form class="form" method="post" action="' . e(url('/admin/import')) . '" enctype="multipart/form-data">' . csrf_field()
        . '<input type="file" name="file" aria-label="' . t('tools.import_file_label') . '">';
    if ($files) {
        $h .= '<label><span>' . t('tools.import_server') . '</span>'
            . '<select name="server_file"><option value="">' . t('tools.none') . '</option>';
        foreach ($files as $f) {
            $h .= '<option>' . e($f) . '</option>';
        }
        $h .= '</select></label>';
    }
    $h .= '<p><button class="primary">' . t('tools.import_btn') . '</button> <a href="' . e(url('/admin/welcome')) . '">' . t('tools.wizard') . '</a></p></form>'
        . '<p class="hint">' . t('tools.upload_limit', ['max' => e(upload_limit())])
        . ($files ? '.' : t('tools.upload_bigger')) . '</p></section>';

    // exporter
    $h .= '<section class="card"><h2>' . t('tools.export_title') . '</h2><p>' . t('tools.export_intro') . '</p>'
        . '<p><a class="btn" href="' . e(url('/admin/export')) . '">' . t('tools.export_html') . '</a><a class="btn" href="' . e(url('/admin/export', ['format' => 'json'])) . '">JSON</a></p>'
        . '<p class="hint">' . t('tools.export_hint') . '</p></section>';

    // version
    $last = (int) meta_get('update_checked_at', '0');
    $up = update_available();
    $h .= '<section class="card"><h2>Version</h2><p>Shaarlite <b>' . e(APP_VERSION) . '</b>'
        . ($up ? ' · <a href="' . e($up['url']) . '" target="_blank" rel="noopener noreferrer"><b>' . t('tools.version_available', ['version' => e($up['version'])]) . '</b></a>' : '') . '</p>'
        . update_form($up)
        . '<form method="post" action="' . e(url('/admin/update/check')) . '">' . csrf_field() . '<p><button>' . t('tools.check_update_now') . '</button></p></form>'
        . '<p class="hint">' . (cfg('update_check') ? ($last ? t('tools.last_check', ['date' => e(fmt_date($last))]) : t('tools.not_checked'))
            : t('tools.update_disabled', ['settings' => '<a href="' . e(url('/admin/settings')) . '">' . t('tools.settings_word') . '</a>'])) . '</p></section>';

    // sauvegardes créées par les mises à jour
    $backups = list_backups();
    if ($backups) {
        $h .= '<section class="card"><h2>' . t('tools.backups_title') . '</h2>'
            . '<p class="hint">' . t('tools.backups_hint') . '</p><ul class="backups">';
        foreach ($backups as $b) {
            $h .= '<li><span>' . e($b['name']) . ' <small>(' . human_size($b['size']) . ')</small></span>'
                . '<details class="del"><summary>' . t('form.delete') . '</summary>'
                . '<form method="post" action="' . e(url('/admin/backups')) . '">' . csrf_field()
                . '<input type="hidden" name="name" value="' . e($b['name']) . '">'
                . '<button class="linklike">' . t('link.delete_confirm') . '</button></form></details></li>';
        }
        $h .= '</ul><p><details class="del"><summary>' . t('tools.backups_clear') . '</summary>'
            . '<form method="post" action="' . e(url('/admin/backups')) . '">' . csrf_field()
            . '<input type="hidden" name="do" value="clear"><button class="linklike">' . t('link.delete_confirm') . '</button></form></details></p></section>';
    }

    // sécurité
    $h .= '<section class="card"><h2>' . t('tab.security') . '</h2><p>' . t('tools.sec_data') . ' <b class="' . ($exp === '1' ? 'bad' : ($exp === '0' ? 'good' : '')) . '">'
        . ['1' => t('tools.exposed'), '0' => t('tools.protected'), '?' => t('tools.unverified')][$exp] . '</b></p>'
        . '<p><a class="btn" href="' . e(url('/admin/security')) . '">' . t('tools.run_check') . '</a></p>'
        . '<p class="hint">' . t('tools.sec_hint') . '</p></section>';

    $h .= '</div>';
    echo layout(t('tab.tools'), $h, ['noindex' => true]);
}

/** Formulaire « Installer la version X », ou la raison pour laquelle ce n'est pas possible sur ce serveur. */
function update_form(?array $up): string
{
    if ($up === null) {
        return '';
    }
    require_once __DIR__ . '/update.php';
    if ($b = update_blockers()) {
        return '<p class="hint">' . t('update.unavailable', ['reasons' => e(implode(', ', $b))]) . '</p>';
    }
    return '<form class="form" method="post" action="' . e(url('/admin/update/install')) . '">' . csrf_field()
        . '<label>' . t('update.password_label') . ' <small>' . t('update.password_hint') . '</small><input type="password" name="current" autocomplete="current-password" required></label>'
        . '<p><button class="primary">' . t('update.install_btn', ['version' => e($up['version'])]) . '</button></p></form>'
        . '<p class="hint">' . t('update.backup_note') . '</p>';
}

/* ---------- accueil après installation : d'où viennent vos liens ? ---------- */

function page_welcome(string $flash = '', bool $done = false): void
{
    $n = (int) q('SELECT COUNT(*) FROM links')->fetchColumn();
    $h = '<h1>' . t('welcome.title') . '</h1>';
    if ($flash !== '') {
        $h .= '<p class="notice ' . ($done ? 'ok' : 'warn') . '">' . e($flash) . '</p>';
    }
    if ($done) {
        $priv = (int) q('SELECT COUNT(*) FROM links WHERE private=1')->fetchColumn();
        $h .= '<p>' . t('welcome.now_has', ['n' => $n]) . ($priv ? t('welcome.of_which_private', ['n' => $priv]) : '') . '.</p>'
            . '<p><a class="btn" href="' . e(url('/')) . '">' . t('welcome.see_links') . '</a> · <a href="' . e(url('/admin/tools')) . '">' . t('welcome.tools') . '</a></p>'
            . '<p><small>' . t('welcome.again') . '</small></p>';
    } else {
        $h .= '<p>' . ($n ? t('welcome.intro_count', ['n' => $n]) : t('welcome.intro')) . '</p>';
    }
    $form = fn(string $label, string $accept) => '<form class="form" method="post" action="' . e(url('/admin/import')) . '" enctype="multipart/form-data">'
        . csrf_field() . '<input type="hidden" name="from" value="welcome">'
        . '<label>' . $label . '<input type="file" name="file" accept="' . $accept . '" required></label>'
        . '<p><button class="primary">' . t('tools.import_btn') . '</button></p></form>';
    $max = e(upload_limit());
    $h .= '<section class="choice"><h2>' . t('welcome.from_shaarli') . '</h2>'
        . '<p>' . t('welcome.from_shaarli_text') . '</p>'
        . $form(t('welcome.datastore_file'), '.php') . '</section>'
        . '<section class="choice"><h2>' . t('welcome.from_bookmarks') . '</h2>'
        . '<p>' . t('welcome.from_bookmarks_text') . '</p>'
        . $form(t('welcome.bookmarks_file'), '.html,.htm') . '</section>'
        . '<section class="choice"><h2>' . t('welcome.from_scratch') . '</h2>'
        . '<p><a class="btn" href="' . e(url('/admin/tools')) . '">' . t('welcome.skip') . '</a> ' . t('welcome.skip_note') . '</p></section>'
        . '<p><small>' . t('welcome.max_upload', ['max' => $max]) . '</small></p>';
    echo layout(t('welcome.title'), $h, ['noindex' => true]);
}

/** Taille maximale d'un envoi, lue dans la configuration PHP du serveur : la plus petite des deux limites qui s'appliquent. */
// Sauvegardes présentes dans data/backup/ (créées par les mises à jour), plus récentes d'abord.
function list_backups(): array
{
    $out = [];
    foreach (array_filter(glob(data_dir() . '/backup/*') ?: [], 'is_dir') as $dir) {
        $size = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            $size += $f->isFile() ? $f->getSize() : 0;
        }
        $out[] = ['name' => basename($dir), 'mtime' => (int) filemtime($dir), 'size' => $size];
    }
    usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

function human_size(int $b): string
{
    return $b >= 1 << 20 ? round($b / (1 << 20), 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
}

function upload_limit(): string
{
    $bytes = function (string $v): int {
        $n = (int) $v;
        return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    };
    $up = (string) ini_get('upload_max_filesize');
    $post = (string) ini_get('post_max_size');
    $b = $bytes($up);
    if ($bytes($post) > 0 && $bytes($post) < $b) { // post_max_size à 0 = pas de limite
        $b = $bytes($post);
    }
    return $b >= 1 << 20 ? round($b / (1 << 20), 1) . ' Mo' : max(1, (int) round($b / 1024)) . ' Ko';
}

/* ---------- import ---------- */

function page_import(): void
{
    // la réponse s'affiche là d'où l'on vient : l'assistant d'installation ou la page Outils
    $welcome = ($_POST['from'] ?? '') === 'welcome';
    $back = fn(string $msg, bool $ok = false) => $welcome ? page_welcome($msg, $ok) : page_tools($msg, !$ok);
    $raw = null;
    $name = '';
    $f = $_FILES['file'] ?? null;
    if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $f['tmp_name'])) {
        if ((int) $f['size'] > IMPORT_MAX_BYTES) {
            $back(t('import.too_big'));
            return;
        }
        $raw = (string) file_get_contents((string) $f['tmp_name']);
        $name = (string) $f['name'];
    } elseif (is_array($f) && in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        $back(t('import.rejected', ['limit' => upload_limit()]));
        return;
    } elseif (($sf = str_param($_POST, 'server_file', 200)) !== '') {
        $path = data_dir() . '/import/' . basename($sf); // basename : jamais hors de data/import/
        if (is_file($path) && filesize($path) <= IMPORT_MAX_BYTES) {
            $raw = (string) file_get_contents($path);
            $name = basename($sf);
        }
    }
    if ($raw === null) {
        $back(t('import.no_file'));
        return;
    }
    @set_time_limit(120);
    $r = parse_import($raw);
    if (isset($r['error']) || !$r['items']) {
        $back(t('import.failed', ['reason' => $r['error'] ?? t('import.no_links')]));
        return;
    }
    $st = import_links($r['items']);
    $red = !empty($r['redirects']) ? import_tag_redirects($r['redirects']) : 0;
    $label = ['datastore' => t('import.fmt_datastore'), 'json' => 'JSON', 'html' => t('import.fmt_html')][$r['format']] ?? $r['format'];
    $msg = t('import.result', ['name' => $name, 'label' => $label, 'added' => $st['added'], 'updated' => $st['updated'], 'skipped' => $st['skipped']]);
    if ($red) {
        $msg .= ' ' . t($red > 1 ? 'import.redirects_other' : 'import.redirects_one', ['n' => $red]);
    }
    if ($r['format'] === 'html') {
        $msg .= ' ' . t('import.html_note');
    }
    $back($msg, true);
}

/* ---------- tags : renommer, fusionner ---------- */

function page_tags(bool $post): void
{
    $ok = '';
    $err = '';
    $old = trim(str_param($post ? $_POST : $_GET, $post ? 'old' : 'tag', 60));
    $new = '';
    if ($post && str_param($_POST, 'do', 20) === 'forget') { // retirer une redirection
        tag_redirect_target('');
        q('DELETE FROM tag_redirect WHERE old=?', [$old]);
        bump_rev();
        $ok = t('tags.redirect_removed', ['old' => $old]);
        $old = '';
    } elseif ($post) {
        $new = trim(str_param($_POST, 'new', 200));
        $clean = normalize_tags($new);
        $stored = $old === '' ? false : q('SELECT MIN(tag) FROM tags WHERE tag=?', [$old])->fetchColumn();
        if (!is_string($stored) || $stored === '') {
            $err = t('tags.not_exist', ['old' => $old]);
        } elseif (count($clean) !== 1) {
            $err = t('tags.one_only');
        } elseif ($clean[0] === $stored && (int) q('SELECT COUNT(DISTINCT tag COLLATE BINARY) FROM tags WHERE tag=?', [$old])->fetchColumn() < 2) {
            $err = t('tags.same');
        } else {
            $merge = mb_strtolower($clean[0]) !== mb_strtolower($stored)
                && (bool) q('SELECT 1 FROM tags WHERE tag=? LIMIT 1', [$clean[0]])->fetchColumn();
            $n = rename_tag($stored, $clean[0]);
            $ok = t($n > 1 ? 'tags.result_other' : 'tags.result_one', ['a' => $stored, 'verb' => $merge ? t('tags.verb_merged') : t('tags.verb_renamed'), 'b' => $clean[0], 'n' => $n])
                . (mb_strtolower($clean[0]) !== mb_strtolower($stored) ? t('tags.redirect_note') : '');
            $old = $new = '';
        }
    }
    $tags = q('SELECT MIN(t.tag) tag, COUNT(*) n FROM tags t GROUP BY t.tag COLLATE NOCASE ORDER BY t.tag COLLATE NOCASE')->fetchAll();
    tag_redirect_target('');
    $redirs = q('SELECT old, new FROM tag_redirect ORDER BY old COLLATE NOCASE')->fetchAll();

    $h = admin_tabs('tags');
    if ($ok !== '') {
        $h .= '<p class="notice ok">' . e($ok) . '</p>';
    }
    if ($err !== '') {
        $h .= '<p class="notice warn">' . e($err) . '</p>';
    }
    $list = '<datalist id="taglist">';
    foreach ($tags as $t) {
        $list .= '<option value="' . e($t['tag']) . '">';
    }
    $list .= '</datalist>';
    $h .= '<div class="cards"><section class="card form wide"><h2>' . t('tags.rename_title') . '</h2>'
        . '<p class="hint">' . t('tags.rename_hint') . '</p>'
        . '<form method="post" action="' . e(url('/admin/tags')) . '">' . csrf_field() . $list . '<div class="cols">'
        . '<label>' . t('tags.current') . '<input type="text" name="old" list="taglist" value="' . e($old) . '" autocapitalize="off" autocomplete="off" required></label>'
        . '<label>' . t('tags.new_name') . '<input type="text" name="new" list="taglist" value="' . e($new) . '" autocapitalize="off" autocomplete="off" maxlength="60" required></label>'
        . '</div><p><button class="primary">' . t('tags.rename_btn') . '</button></p></form></section>';

    $h .= '<section class="card wide"><h2>' . t('tags.redirects_title') . ' <small>(' . count($redirs) . ')</small></h2>';
    if (!$redirs) {
        $h .= '<p class="hint">' . t('tags.no_redirects') . '</p>';
    } else {
        $h .= '<p class="hint">' . t('tags.redirects_hint') . '</p><ul class="redirs">';
        foreach ($redirs as $r) {
            $h .= '<li><span class="tag">' . e($r['old']) . '</span> → <a class="tag" href="' . e(url('/', ['searchtags' => $r['new']])) . '">' . e($r['new']) . '</a>'
                . '<form method="post" action="' . e(url('/admin/tags')) . '">' . csrf_field() . '<input type="hidden" name="old" value="' . e($r['old']) . '">'
                . '<button class="linklike" name="do" value="forget">' . t('tags.remove') . '</button></form></li>';
        }
        $h .= '</ul>';
    }
    $h .= '</section><section class="card wide"><h2>' . t('tags.all_title') . ' <small>(' . count($tags) . ')</small></h2>'
        . '<p class="hint">' . t('tags.all_hint') . '</p><p class="cloud pick">';
    foreach ($tags as $t) {
        $h .= '<a class="tag" href="' . e(url('/admin/tags', ['tag' => $t['tag']])) . '">' . e($t['tag']) . '<sup>' . (int) $t['n'] . '</sup></a> ';
    }
    $h .= '</p></section></div>';
    echo layout(t('nav.tags'), $h, ['noindex' => true]);
}

/* ---------- réglages ---------- */

function page_settings(bool $post): void
{
    $c = (config_all() ?? []) + ['count_hits' => 1]; // compteur de clics : activé tant qu'on ne l'a pas décoché
    $msg = [];
    $ok = '';
    if ($post) {
        $new = $c;
        $new['title'] = trim(str_param($_POST, 'title', 100)) ?: $c['title'];
        $new['base_url'] = rtrim(trim(str_param($_POST, 'base_url', 300)), '/');
        $new['timezone'] = str_param($_POST, 'timezone', 60);
        $new['per_page'] = max(5, min(100, (int) ($_POST['per_page'] ?? 20)));
        $langs = lang_available();
        $lc = (string) ($_POST['lang'] ?? '');
        $new['lang'] = isset($langs[$lc]) ? $lc : ($c['lang'] ?? 'fr');
        $new['default_private'] = empty($_POST['default_private']) ? 0 : 1;
        $new['links_new_tab'] = empty($_POST['links_new_tab']) ? 0 : 1;
        $new['count_hits'] = empty($_POST['count_hits']) ? 0 : 1;
        $new['public_hits'] = empty($_POST['public_hits']) ? 0 : 1;
        foreach (['accent_light' => '#0b6e4f', 'accent_dark' => '#5fc9a0'] as $k => $def) { // couleur d'origine = rien à stocker
            $v = strtolower(str_param($_POST, $k, 7));
            $new[$k] = (!empty($_POST['accent_reset']) || !preg_match('/^#[0-9a-f]{6}$/', $v) || $v === $def) ? '' : $v;
        }
        $new['auto_check'] = empty($_POST['auto_check']) ? 0 : 1;
        $new['noindex'] = empty($_POST['noindex']) ? 0 : 1;
        $new['head_code'] = trim((string) ($_POST['head_code'] ?? ''));
        $hosts = preg_split('/\s+/', (string) ($_POST['csp_hosts'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $new['csp_hosts'] = implode(' ', array_filter($hosts, fn($h) => (bool) preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $h)));
        $new['update_check'] = empty($_POST['update_check']) ? 0 : 1;
        if (!valid_base_url($new['base_url'])) {
            $msg[] = t('err.bad_base_url');
        }
        if (!in_array($new['timezone'], timezone_identifiers_list(), true)) {
            $msg[] = t('err.bad_timezone');
        }
        $p1 = str_param($_POST, 'password', 1000);
        $userNew = trim(str_param($_POST, 'username', 60));
        if ($p1 !== '' || ($userNew !== '' && $userNew !== $c['username'])) { // changement sensible : mot de passe actuel exigé
            if (!password_verify(str_param($_POST, 'current', 1000), (string) $c['password_hash'])) {
                $msg[] = t('settings.pw_current_bad');
            } elseif ($p1 !== '' && strlen($p1) < 12) {
                $msg[] = t('settings.pw_new_short');
            } elseif ($p1 !== str_param($_POST, 'password2', 1000)) {
                $msg[] = t('settings.pw_new_mismatch');
            } else {
                if ($p1 !== '') {
                    $new['password_hash'] = password_hash($p1, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
                }
                if ($userNew !== '') {
                    $new['username'] = $userNew;
                }
            }
        }
        if (!$msg) {
            if (config_write($new)) {
                if (($new['password_hash'] ?? '') !== ($c['password_hash'] ?? '')) {
                    // mot de passe changé : toutes les autres sessions ouvertes sont fermées
                    session_regenerate_id(true);
                    meta_set('devices', '[]');
                    remember_device();
                    foreach (glob(data_dir() . '/sessions/sess_*') ?: [] as $sf) {
                        if (basename($sf) !== 'sess_' . session_id()) {
                            @unlink($sf);
                        }
                    }
                }
                cfg('title'); // recharge
                $c = config_all(true) ?? [];
                bump_rev();
                $ok = t('settings.saved');
            } else {
                $msg[] = t('err.config_write');
            }
        } else {
            $c = array_merge($c, array_intersect_key($new, array_flip(['title', 'base_url', 'timezone', 'per_page', 'lang', 'default_private', 'links_new_tab', 'count_hits', 'public_hits', 'accent_light', 'accent_dark', 'auto_check', 'noindex', 'update_check', 'head_code', 'csp_hosts'])));
        }
    }
    $h = admin_tabs('settings');
    if ($ok !== '') {
        $h .= '<p class="notice ok">' . e($ok) . '</p>';
    }
    foreach ($msg as $m) {
        $h .= '<p class="notice warn">' . e($m) . '</p>';
    }
    $chk = fn(string $k) => !empty($c[$k]) ? ' checked' : '';
    $opt = fn(string $k, string $label, string $hint) => '<label class="opt"><input type="checkbox" name="' . $k . '" value="1"' . $chk($k) . '>'
        . '<span>' . $label . '<small>' . $hint . '</small></span></label>';
    $h .= '<form method="post" action="' . e(url('/admin/settings')) . '">' . csrf_field() . '<div class="cards">'
        . '<section class="card form"><h2>' . t('settings.site') . '</h2>'
        . '<label>' . t('settings.title_label') . '<input type="text" name="title" value="' . e((string) $c['title']) . '" maxlength="100" required></label>'
        . '<label>' . t('settings.address') . ' <small>' . t('settings.address_hint') . '</small><input type="text" name="base_url" value="' . e((string) ($c['base_url'] ?? '')) . '" required></label>'
        . '<label>' . t('settings.timezone') . tz_select((string) ($c['timezone'] ?? 'UTC')) . '</label>'
        . '<label>' . t('settings.per_page') . '<input type="text" name="per_page" value="' . (int) ($c['per_page'] ?? 20) . '" inputmode="numeric" class="short"></label>'
        . (count($ls = lang_available()) > 1 ? '<label>' . t('settings.language') . '<select name="lang">'
            . implode('', array_map(fn($k, $v) => '<option value="' . e($k) . '"' . (($c['lang'] ?? 'fr') === $k ? ' selected' : '') . '>' . e($v) . '</option>', array_keys($ls), array_values($ls)))
            . '</select></label>' : '')
        . '</section>'
        . '<section class="card form"><h2>' . t('settings.options') . '</h2>'
        . $opt('default_private', t('settings.opt_default_private'), t('settings.opt_default_private_h'))
        . $opt('links_new_tab', t('settings.opt_new_tab'), t('settings.opt_new_tab_h'))
        . $opt('count_hits', t('settings.opt_count_hits'), t('settings.opt_count_hits_h'))
        . $opt('public_hits', t('settings.opt_public_hits'), t('settings.opt_public_hits_h'))
        . $opt('auto_check', t('settings.opt_auto_check'), t('settings.opt_auto_check_h'))
        . $opt('update_check', t('settings.opt_update_check'), t('settings.opt_update_check_h'))
        . $opt('noindex', t('settings.opt_noindex'), t('settings.opt_noindex_h'))
        . '</section>'
        . '<section class="card form wide"><h2>' . t('settings.appearance') . '</h2><p class="hint">' . t('settings.appearance_hint') . '</p>'
        . '<div class="colors"><label>' . t('settings.accent_light') . '<input type="color" name="accent_light" value="' . e(($c['accent_light'] ?? '') ?: '#0b6e4f') . '"></label>'
        . '<label>' . t('settings.accent_dark') . '<input type="color" name="accent_dark" value="' . e(($c['accent_dark'] ?? '') ?: '#5fc9a0') . '"></label>'
        . '<label class="opt"><input type="checkbox" name="accent_reset" value="1"><span>' . t('settings.accent_reset') . '</span></label></div></section>'
        . '<section class="card form wide"><h2>' . t('settings.advanced') . '</h2>'
        . '<label>' . t('settings.head_code') . ' <small>' . t('settings.head_code_h') . '</small>'
        . '<textarea name="head_code" rows="4" spellcheck="false">' . e((string) ($c['head_code'] ?? '')) . '</textarea></label>'
        . '<label>' . t('settings.csp_hosts') . ' <small>' . t('settings.csp_hosts_h') . '</small>'
        . '<input type="text" name="csp_hosts" value="' . e((string) ($c['csp_hosts'] ?? '')) . '" autocapitalize="off" autocomplete="off" spellcheck="false"></label></section>'
        . '<section class="card form wide"><h2>' . t('settings.credentials') . '</h2><p class="hint">' . t('settings.credentials_hint') . '</p>'
        . '<div class="cols">'
        . '<label>' . t('login.user') . '<input type="text" name="username" value="' . e((string) $c['username']) . '" autocomplete="username"></label>'
        . '<label>' . t('settings.current_pw') . ' <small>' . t('settings.current_pw_h') . '</small><input type="password" name="current" autocomplete="current-password"></label>'
        . '<label>' . t('settings.new_pw') . ' <small>' . t('settings.new_pw_h') . '</small><input type="password" name="password" autocomplete="new-password"></label>'
        . '<label>' . t('settings.confirm_pw') . '<input type="password" name="password2" autocomplete="new-password"></label>'
        . '</div></section></div>'
        . '<p class="actions"><button class="primary">' . t('settings.save_btn') . '</button></p></form>';
    echo layout(t('tab.settings'), $h, ['noindex' => true]);
}

/* ---------- avis de mise à jour (information seulement : rien n'est jamais téléchargé ni installé) ---------- */

const UPDATE_REPO = 'iooner/Shaarlite';

function update_api_url(): string
{
    $official = 'https://api.github.com/repos/' . UPDATE_REPO . '/releases/latest';
    return PHP_SAPI === 'cli-server' ? (getenv('SHAARLITE_UPDATE_API') ?: $official) : $official; // surcharge : tests locaux seulement
}

/** Version plus récente connue, ou null. Lit uniquement le résultat mémorisé : aucun appel réseau ici. */
function update_available(): ?array
{
    if (!cfg('update_check')) {
        return null;
    }
    $v = (string) meta_get('update_version', '');
    if ($v === '' || !version_compare($v, APP_VERSION, '>')) {
        return null;
    }
    return ['version' => $v, 'url' => (string) meta_get('update_url', 'https://github.com/' . UPDATE_REPO . '/releases')];
}

/** Interroge la dernière release publiée. Renvoie un message lisible. */
function update_check_run(): string
{
    meta_set('update_checked_at', (string) time());
    if (!function_exists('curl_init')) {
        return t('update.check_no_curl');
    }
    $ch = curl_init(update_api_url());
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => 2000000,
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'User-Agent: Shaarlite-update-check']]);
    $out = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($out === false || $code === 0) {
        return t('update.check_no_response');
    }
    if ($code === 404) {
        return t('update.check_none');
    }
    $j = json_decode((string) $out, true);
    $tag = is_array($j) ? ltrim((string) ($j['tag_name'] ?? ''), 'vV') : '';
    if ($code !== 200 || !preg_match('/^\d+(\.\d+){1,3}$/', $tag)) { // on n'enregistre qu'un numéro de version bien formé
        return t('update.check_bad_response');
    }
    $url = (string) ($j['html_url'] ?? '');
    if (!str_starts_with($url, 'https://github.com/' . UPDATE_REPO . '/')) { // jamais de lien vers ailleurs que le dépôt officiel
        $url = 'https://github.com/' . UPDATE_REPO . '/releases';
    }
    meta_set('update_version', $tag);
    meta_set('update_url', $url);
    return version_compare($tag, APP_VERSION, '>')
        ? t('update.check_available', ['tag' => $tag, 'ver' => APP_VERSION])
        : t('update.check_uptodate', ['ver' => APP_VERSION]);
}

/** Une vérification par jour au plus, quand l'administrateur est connecté. */
function update_check_if_due(): void
{
    if (!cfg('update_check') || (int) meta_get('update_checked_at', '0') > time() - 86400) {
        return;
    }
    try {
        update_check_run();
    } catch (Throwable $ex) {
        error_log('shaarlite update-check: ' . $ex->getMessage());
    }
}

/* ---------- contrôle des liens depuis le navigateur ---------- */

function run_check_now(int $limit, int $budget): string
{
    require_once __DIR__ . '/checker.php';
    @set_time_limit($budget + 30);
    $links = links_to_check($limit, 30);
    if (!$links) {
        return t('check.none_now');
    }
    $n = 0;
    check_links($links, 10, false, function () use (&$n) {
        $n++;
    }, time() + $budget, 10);
    return t('check.ran', ['n' => $n, 'total' => (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn()]);
}

function can_finish_response(): bool
{
    return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
}

/** Envoie la page au visiteur tout de suite ; la suite du script ne le fait plus attendre. */
function finish_response(): void
{
    session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    }
}

/** Contrôle discret après l'envoi de la page (si le serveur le permet), au plus toutes les 10 minutes. */
function auto_check_after_response(): void
{
    if (!cfg('auto_check') || !can_finish_response() || !function_exists('curl_multi_init')) {
        return;
    }
    if ((int) meta_get('auto_check_at', '0') > time() - 600) {
        return;
    }
    meta_set('auto_check_at', (string) time());
    finish_response();
    ignore_user_abort(true);
    try {
        run_check_now(8, 25);
    } catch (Throwable $ex) {
        error_log('shaarlite auto-check: ' . $ex->getMessage());
    }
}
