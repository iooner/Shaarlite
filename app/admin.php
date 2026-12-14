<?php
declare(strict_types=1);

/** Pages d'administration : installation, outils, réglages, import, contrôle des liens. */

/* ---------- installation par le navigateur ---------- */

function install_requirements(): array
{
    $err = [];
    if (PHP_VERSION_ID < 80100) {
        $err[] = 'PHP 8.1 ou plus récent est requis (version actuelle : ' . PHP_VERSION . ').';
    }
    if (!extension_loaded('pdo_sqlite')) {
        $err[] = 'L’extension PHP « pdo_sqlite » est requise.';
    }
    $dir = data_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        $err[] = 'Le dossier « ' . basename($dir) . ' » doit être accessible en écriture par le serveur web.';
    }
    return $err;
}

/** Page autonome, sans menu : utilisée tant que le site n'est pas installé. */
function bare_page(string $title, string $body): string
{
    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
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
    $errors = [];
    if ($post && !$req) {
        $p1 = str_param($_POST, 'password', 1000);
        if ($v['title'] === '') {
            $errors[] = 'Donnez un titre à votre site.';
        }
        if ($v['username'] === '') {
            $errors[] = 'Choisissez un identifiant.';
        }
        if (strlen($p1) < 12) {
            $errors[] = 'Le mot de passe doit faire au moins 12 caractères.';
        }
        if ($p1 !== str_param($_POST, 'password2', 1000)) {
            $errors[] = 'Les deux mots de passe ne sont pas identiques.';
        }
        if (!valid_base_url($v['base_url'])) {
            $errors[] = 'Adresse du site invalide.';
        }
        if (!in_array($v['timezone'], timezone_identifiers_list(), true)) {
            $errors[] = 'Fuseau horaire inconnu.';
        }
        if (!$errors) {
            $c = $v;
            if (!str_ends_with($c['title'], TITLE_SUFFIX)) {
                $c['title'] .= TITLE_SUFFIX;
            }
            $c += [
                'password_hash' => password_hash($p1, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT),
                'db' => 'links-' . bin2hex(random_bytes(12)) . '.db', // nom imprévisible : non téléchargeable même sans .htaccess
                'per_page' => 20, 'default_private' => 0, 'links_new_tab' => 0, 'lang' => 'fr', 'auto_check' => 0,
                'update_check' => empty($_POST['update_check']) ? 0 : 1,
            ];
            if (!config_write($c, true)) {
                $errors[] = is_installed() ? 'Le site vient d’être installé par quelqu’un d’autre.' : 'Écriture de la configuration impossible.';
            } else {
                db_init();
                @chmod(data_dir() . '/' . $c['db'], 0600);
                open_admin_session(); // la personne qui vient de créer le compte est connectée d'office
                redirect(url('/admin/security', ['first' => 1]));
            }
        }
    }
    $h = '<h1>Installation de Shaarlite</h1>';
    foreach (array_merge($req, $errors) as $m) {
        $h .= '<p class="notice warn">' . e($m) . '</p>';
    }
    if (!$req) {
        $h .= '<form class="form" method="post" action="' . e(url('/install')) . '">'
            . '<label>Titre du site <small>(« ' . e(trim(TITLE_SUFFIX)) . ' » sera ajouté à la fin ; vous pourrez le retirer dans les réglages)</small>'
            . '<input type="text" name="title" value="' . e($v['title']) . '" maxlength="80" placeholder="Les liens de…" required autofocus></label>'
            . '<label>Identifiant<input type="text" name="username" value="' . e($v['username']) . '" autocomplete="username" required></label>'
            . '<label>Mot de passe <small>(12 caractères minimum)</small><input type="password" name="password" autocomplete="new-password" minlength="12" required></label>'
            . '<label>Confirmez le mot de passe<input type="password" name="password2" autocomplete="new-password" minlength="12" required></label>'
            . '<label>Adresse du site <small>(détectée, à corriger si besoin)</small><input type="text" name="base_url" value="' . e($v['base_url']) . '" required></label>'
            . '<label>Fuseau horaire' . tz_select($v['timezone']) . '</label>'
            . '<label class="inline"><input type="checkbox" name="update_check" value="1"' . ((!$post || !empty($_POST['update_check'])) ? ' checked' : '') . '> '
            . 'Me prévenir quand une nouvelle version de Shaarlite est publiée <small>(le site interroge GitHub une fois par jour ; rien n’est installé automatiquement)</small></label>'
            . '<p><button class="primary">Installer</button></p></form>';
    }
    echo bare_page('Installation', $h);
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
        '0' => ['ok', 'Dossier des données inaccessible depuis le web', data_web_path() === null ? 'Il est placé hors du site.' : 'Un fichier témoin déposé dedans n’a pas pu être téléchargé.'],
        '1' => ['fail', 'Dossier des données ACCESSIBLE depuis le web', 'Votre serveur ignore le fichier .htaccess. La base garde un nom aléatoire, mais déplacez le dossier hors du site : voir le README, « Sécurité ».'],
        default => ['unknown', 'Dossier des données : non vérifiable d’ici', 'Le site ne peut pas s’interroger lui-même sur ce serveur. Vérifiez à la main avec les liens en bas de page.'],
    };

    // 2. code et scripts, 3. fichiers qui ne doivent pas être servis
    $probes = [
        ['/app/index.html', 'Dossier du code (app) inaccessible', fn($r) => $r[0] === 200, 'fail', 'Le dossier app est servi par le serveur web. Ajoutez la règle indiquée dans le README pour votre serveur.'],
        ['/bin/index.html', 'Dossier des scripts (bin) inaccessible', fn($r) => $r[0] === 200, 'fail', 'Le dossier bin est servi par le serveur web.'],
        ['/README.md', 'Documentation non servie', fn($r) => $r[0] === 200 && str_contains($r[1], 'Shaarlite'), 'warn', 'Le README est lisible par tous. Sans gravité, mais il révèle le logiciel utilisé : vous pouvez le supprimer du serveur.'],
    ];
    if (is_dir(ROOT . '/.git')) {
        $probes[] = ['/.git/config', 'Dépôt git non exposé', fn($r) => $r[0] === 200 && str_contains($r[1], '[core]'), 'fail',
            'Le dossier .git est téléchargeable : n’importe qui peut récupérer tout l’historique du site. Supprimez-le du serveur ou bloquez-le.'];
    }
    foreach ($probes as [$path, $label, $exposed, $level, $why]) {
        $r = ($self && $reach) ? self_request($path) : null;
        if ($r === null) {
            $reach = false;
            $c[] = ['unknown', $label . ' : non vérifiable d’ici', 'À contrôler à la main : ' . $path];
        } elseif ($exposed($r)) {
            $c[] = [$level, str_replace(['inaccessible', 'non servie', 'non exposé'], ['ACCESSIBLE', 'servie', 'EXPOSÉ'], $label), $why];
        } else {
            $c[] = ['ok', $label, 'Réponse du serveur : ' . $r[0] . '.'];
        }
    }

    // 4. HTTPS
    $host = (string) parse_url(base(), PHP_URL_HOST);
    if (is_https()) {
        $c[] = ['ok', 'Connexion chiffrée (HTTPS)', 'Le mot de passe et la session voyagent chiffrés.'];
    } elseif (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
        $c[] = ['ok', 'HTTP sur une adresse locale', 'Sans importance sur votre propre machine. En ligne, utilisez HTTPS.'];
    } else {
        $c[] = ['fail', 'Pas de HTTPS', 'Le mot de passe circule en clair à chaque connexion. Activez HTTPS chez votre hébergeur, puis mettez l’adresse en https:// dans les réglages.'];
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
            ? ['warn', 'Fichiers lisibles par les autres comptes du serveur', implode(', ', $loose) . ' : sur un hébergement partagé, limitez les droits à 600.']
            : ['ok', 'Droits des fichiers de données', 'Configuration et base réservées au compte du site.'];
    }

    // 6. nom de base
    $c[] = preg_match('/^links-[a-f0-9]{16,}\.db$/', (string) cfg('db', 'links.db'))
        ? ['ok', 'Nom de base imprévisible', 'Même sans protection du dossier, le fichier ne peut pas être deviné.']
        : ['warn', 'Nom de base prévisible', 'La base s’appelle « ' . cfg('db', 'links.db') . ' ». Renommez-la avec un nom aléatoire et indiquez-le dans data/config.php (clé « db »).'];

    // 7. affichage des erreurs PHP
    $de = strtolower((string) (ini_get_all(null, true)['display_errors']['global_value'] ?? '0'));
    $c[] = in_array($de, ['1', 'on', 'stdout', 'yes', 'true'], true)
        ? ['warn', 'Affichage des erreurs PHP activé sur le serveur', 'Shaarlite le coupe pour ses propres pages, mais une erreur de démarrage pourrait révéler des chemins. Désactivez display_errors chez l’hébergeur.']
        : ['ok', 'Erreurs PHP non affichées aux visiteurs', 'Elles vont dans le journal du serveur.'];

    // 8. version de PHP
    $c[] = PHP_VERSION_ID >= 80300
        ? ['ok', 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'Version récente.']
        : ['warn', 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'Vérifiez sur php.net/supported-versions que cette version reçoit encore des correctifs de sécurité, et passez à une plus récente si votre hébergeur le permet.'];

    return $c;
}

function page_security(): void
{
    $first = !empty($_GET['first']);
    $checks = security_checks();
    $n = array_count_values(array_column($checks, 0)) + ['ok' => 0, 'warn' => 0, 'fail' => 0, 'unknown' => 0];
    $label = ['ok' => 'OK', 'warn' => 'À améliorer', 'fail' => 'À corriger', 'unknown' => 'Non vérifiable'];
    $h = ($first ? '' : admin_tabs('security')) . '<h1>Vérification de sécurité</h1>';
    if ($first) {
        $h .= '<p>Shaarlite est installé. Avant d’y mettre vos liens, voici un contrôle de la configuration de ce serveur.</p>';
    }
    $h .= '<p class="notice' . ($n['fail'] ? ' warn' : ($n['warn'] ? '' : ' ok')) . '">' . $n['ok'] . ' point' . ($n['ok'] > 1 ? 's' : '') . ' OK'
        . ($n['fail'] ? ', <b>' . $n['fail'] . ' à corriger</b>' : '') . ($n['warn'] ? ', ' . $n['warn'] . ' à améliorer' : '')
        . ($n['unknown'] ? ', ' . $n['unknown'] . ' non vérifiable' . ($n['unknown'] > 1 ? 's' : '') : '') . '.</p><ul class="checks">';
    foreach ($checks as [$st, $title, $detail]) {
        $h .= '<li class="' . $st . '"><span class="st">' . $label[$st] . '</span><div><b>' . e($title) . '</b><br><small>' . e($detail) . '</small></div></li>';
    }
    $h .= '</ul>';
    if ($n['unknown']) {
        $h .= '<h2>À vérifier à la main</h2><p>Ouvrez chaque lien dans une fenêtre de navigation privée : il doit afficher une <b>erreur</b> (403 ou 404), jamais un contenu ni une page blanche.</p><ul>';
        $manual = ['/app/index.html', '/bin/index.html', '/README.md'];
        if (($w = data_web_path()) !== null) {
            array_unshift($manual, $w . '/index.html');
        }
        foreach ($manual as $p) {
            $h .= '<li><a href="' . e(url($p)) . '" rel="noopener">' . e(abs_url($p)) . '</a></li>';
        }
        $h .= '</ul>' . (PHP_SAPI === 'cli-server' ? '<p><small>Vous utilisez le serveur de test de PHP, qui ne traite qu’une requête à la fois : il ne peut pas s’interroger lui-même. Sur un vrai hébergement, ces contrôles se font seuls.</small></p>' : '');
    }
    $again = url('/admin/security', ['first' => $first ? 1 : null]);
    $h .= '<p>' . ($first
            ? '<a class="btn" href="' . e(url('/admin/welcome')) . '">Continuer : importer mes liens</a> <a href="' . e($again) . '">Relancer la vérification</a>'
            : '<a class="btn" href="' . e($again) . '">Relancer la vérification</a>') . '</p>'
        . '<p><small>Ce contrôle porte sur la configuration du serveur. Il repère les erreurs d’installation courantes, ce n’est pas un audit.</small></p>';
    echo layout('Sécurité', $h, ['noindex' => true]);
}

/* ---------- outils ---------- */

/** Onglets communs aux pages d'administration. */
function admin_tabs(string $current): string
{
    $n = (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn();
    $tabs = [
        'tools' => ['Outils', url('/admin/tools')],
        'tags' => ['Tags', url('/admin/tags')],
        'settings' => ['Réglages', url('/admin/settings')],
        'security' => ['Sécurité', url('/admin/security')],
        'flagged' => ['À vérifier' . ($n ? ' <b class="count">' . $n . '</b>' : ''), url('/', ['flagged' => 1])],
    ];
    $h = '<nav class="tabs" aria-label="Administration">';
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
        $h .= '<p class="notice warn"><b>Attention :</b> le dossier « data » est joignable depuis le web. Votre serveur ignore le fichier .htaccess. '
            . 'La base reste difficile à trouver (son nom est aléatoire), mais déplacez ce dossier hors du site : voir le README, « Sécurité ».</p>';
    }

    // vue d'ensemble : chaque chiffre mène à la liste correspondante
    $tile = fn(int $n, string $label, string $href) => '<a class="stat" href="' . e($href) . '"><b>' . number_format($n, 0, ',', ' ') . '</b><span>' . $label . '</span></a>';
    $h .= '<div class="stats">'
        . $tile((int) $s['total'], 'liens', url('/'))
        . $tile((int) $s['priv'], 'privés', url('/', ['visibility' => 'private']))
        . $tile((int) $s['notes'], 'notes', url('/', ['notes' => 1]))
        . $tile($tags, 'tags', url('/tags/cloud'))
        . $tile((int) $s['flagged'], 'à vérifier', url('/', ['flagged' => 1]))
        . '</div><div class="cards">';

    // ajouter depuis le navigateur
    $h .= '<section class="card"><h2>Ajouter depuis le navigateur</h2>'
        . '<p>Glissez ce bouton dans votre barre de favoris, puis cliquez dessus sur n’importe quelle page pour l’enregistrer.</p>'
        . '<p><a class="bm" href="' . e($bm) . '">✚ Shaarli(te)</a></p>'
        . '<p class="hint">Un bookmarklet Shaarli existant continue de fonctionner tel quel.</p></section>';

    // contrôle des liens
    $h .= '<section class="card"><h2>Contrôle des liens</h2>';
    if (function_exists('curl_multi_init')) {
        $kv = fn(string $k, string $label) => '<a href="' . e(url('/', ['check' => $k])) . '"><b>' . (int) $s[$k] . '</b> ' . $label . '</a>';
        $h .= '<p class="kv"><span><b>' . (int) $s['checked'] . '</b> contrôlés :</span>' . $kv('ok', 'OK') . $kv('blocked', 'bloquent les robots')
            . $kv('failing', 'en échec') . $kv('ignored', 'exclus')
            . '<a href="' . e(url('/', ['flagged' => 1])) . '"><b>' . (int) $s['flagged'] . '</b> à vérifier</a></p>'
            . '<form method="post" action="' . e(url('/admin/check/run')) . '">' . csrf_field() . '<p><button>Vérifier 40 liens maintenant</button></p></form>'
            . '<p class="hint">Environ 30 secondes. Un lien est signalé après 3 échecs sur 3 jours différents, jamais supprimé.</p>'
            . '<details><summary>Automatiser le contrôle</summary><p class="hint">Activez le contrôle en arrière-plan dans les <a href="' . e(url('/admin/settings')) . '">réglages</a>, '
            . 'ou programmez cette tâche cron une fois par heure :</p><pre>php ' . e((realpath(ROOT) ?: ROOT) . '/bin/check.php') . ' --limit=300</pre></details>';
    } else {
        $h .= '<p class="notice">Le contrôle des liens demande l’extension PHP « curl », absente sur ce serveur.</p>';
    }
    $h .= '</section>';

    // importer
    $files = [];
    foreach (glob(data_dir() . '/import/*') ?: [] as $f) {
        if (is_file($f) && filesize($f) <= IMPORT_MAX_BYTES) {
            $files[] = basename($f);
        }
    }
    $h .= '<section class="card"><h2>Importer</h2>'
        . '<p>Un <code>datastore.php</code> de Shaarli, le JSON de son API ou un export HTML de favoris. Sans doublon si vous recommencez.</p>'
        . '<form class="form" method="post" action="' . e(url('/admin/import')) . '" enctype="multipart/form-data">' . csrf_field()
        . '<input type="file" name="file" aria-label="Fichier à importer">';
    if ($files) {
        $h .= '<label><span>Ou un fichier déjà sur le serveur <small>(dossier <code>data/import</code>)</small></span>'
            . '<select name="server_file"><option value="">Aucun</option>';
        foreach ($files as $f) {
            $h .= '<option>' . e($f) . '</option>';
        }
        $h .= '</select></label>';
    }
    $h .= '<p><button class="primary">Importer</button> <a href="' . e(url('/admin/welcome')) . '">Assistant pas à pas</a></p></form>'
        . '<p class="hint">' . e(upload_limit()) . ' maximum par envoi sur ce serveur'
        . ($files ? '.' : '. Fichier plus gros ? Déposez-le par FTP dans <code>data/import/</code>, il apparaîtra ici.') . '</p></section>';

    // exporter
    $h .= '<section class="card"><h2>Exporter</h2><p>Tous vos liens, privés compris, pour une sauvegarde ou pour un autre outil.</p>'
        . '<p><a class="btn" href="' . e(url('/admin/export')) . '">HTML de favoris</a><a class="btn" href="' . e(url('/admin/export', ['format' => 'json'])) . '">JSON</a></p>'
        . '<p class="hint">Le JSON conserve les permaliens. Pour une sauvegarde complète, copiez aussi le dossier <code>data</code>.</p></section>';

    // version
    $last = (int) meta_get('update_checked_at', '0');
    $up = update_available();
    $h .= '<section class="card"><h2>Version</h2><p>Shaarlite <b>' . e(APP_VERSION) . '</b>'
        . ($up ? ' · <a href="' . e($up['url']) . '" target="_blank" rel="noopener noreferrer"><b>version ' . e($up['version']) . ' disponible</b></a>' : '') . '</p>'
        . update_form($up)
        . '<form method="post" action="' . e(url('/admin/update/check')) . '">' . csrf_field() . '<p><button>Vérifier maintenant</button></p></form>'
        . '<p class="hint">' . (cfg('update_check') ? ($last ? 'Dernière vérification le ' . e(fmt_date($last)) . '.' : 'Pas encore vérifié.')
            : 'Avis de mise à jour désactivé, à activer dans les <a href="' . e(url('/admin/settings')) . '">réglages</a>.') . '</p></section>';

    // sécurité
    $h .= '<section class="card"><h2>Sécurité</h2><p>Dossier des données : <b class="' . ($exp === '1' ? 'bad' : ($exp === '0' ? 'good' : '')) . '">'
        . ['1' => 'exposé', '0' => 'protégé', '?' => 'non vérifié'][$exp] . '</b></p>'
        . '<p><a class="btn" href="' . e(url('/admin/security')) . '">Lancer la vérification</a></p>'
        . '<p class="hint">Contrôle l’accès aux dossiers, HTTPS, les droits des fichiers et la version de PHP.</p></section>';

    $h .= '</div>';
    echo layout('Outils', $h, ['noindex' => true]);
}

/** Formulaire « Installer la version X », ou la raison pour laquelle ce n'est pas possible sur ce serveur. */
function update_form(?array $up): string
{
    if ($up === null) {
        return '';
    }
    require_once __DIR__ . '/update.php';
    if ($b = update_blockers()) {
        return '<p class="hint">Mise à jour en un clic indisponible ici (' . e(implode(', ', $b)) . '). Téléchargez l’archive depuis la page de la version et remplacez les fichiers.</p>';
    }
    return '<form class="form" method="post" action="' . e(url('/admin/update/install')) . '">' . csrf_field()
        . '<label>Votre mot de passe <small>(pour confirmer)</small><input type="password" name="current" autocomplete="current-password" required></label>'
        . '<p><button class="primary">Installer la version ' . e($up['version']) . '</button></p></form>'
        . '<p class="hint">Avant de remplacer quoi que ce soit, le code actuel, la configuration et la base sont copiés dans <code>data/backup</code>. Vos données ne sont pas touchées.</p>';
}

/* ---------- accueil après installation : d'où viennent vos liens ? ---------- */

function page_welcome(string $flash = '', bool $done = false): void
{
    $n = (int) q('SELECT COUNT(*) FROM links')->fetchColumn();
    $h = '<h1>Vos liens</h1>';
    if ($flash !== '') {
        $h .= '<p class="notice ' . ($done ? 'ok' : 'warn') . '">' . e($flash) . '</p>';
    }
    if ($done) {
        $priv = (int) q('SELECT COUNT(*) FROM links WHERE private=1')->fetchColumn();
        $h .= '<p>Votre site contient maintenant <b>' . $n . ' liens</b>' . ($priv ? ', dont ' . $priv . ' privés' : '') . '.</p>'
            . '<p><a class="btn" href="' . e(url('/')) . '">Voir mes liens</a> · <a href="' . e(url('/admin/tools')) . '">Outils et bookmarklet</a></p>'
            . '<p><small>Un autre fichier à ajouter ? Utilisez de nouveau cette page, l’import ne crée pas de doublon.</small></p>';
    } else {
        $h .= '<p>Shaarlite est installé' . ($n ? ' et contient ' . $n . ' liens' : '') . '. D’où viennent vos liens ?</p>';
    }
    $form = fn(string $label, string $accept) => '<form class="form" method="post" action="' . e(url('/admin/import')) . '" enctype="multipart/form-data">'
        . csrf_field() . '<input type="hidden" name="from" value="welcome">'
        . '<label>' . $label . '<input type="file" name="file" accept="' . $accept . '" required></label>'
        . '<p><button class="primary">Importer</button></p></form>';
    $max = e(upload_limit());
    $h .= '<section class="choice"><h2>Je viens de Shaarli</h2>'
        . '<p>Envoyez le fichier <code>datastore.php</code>. Il se trouve dans le dossier <code>data</code> de votre Shaarli : récupérez-le par FTP ou avec le gestionnaire de fichiers de votre hébergeur. '
        . 'Tout est repris : liens publics et privés, tags, dates et permaliens, donc vos adresses déjà référencées restent valides.</p>'
        . $form('Fichier datastore.php', '.php') . '</section>'
        . '<section class="choice"><h2>J’ai un export de favoris</h2>'
        . '<p>Envoyez le fichier HTML exporté depuis un navigateur (Firefox, Chrome, Safari) ou un autre service de favoris. Les tags et les dates sont repris quand le fichier les contient.</p>'
        . $form('Fichier de favoris (.html)', '.html,.htm') . '</section>'
        . '<section class="choice"><h2>Je pars de zéro</h2>'
        . '<p><a class="btn" href="' . e(url('/admin/tools')) . '">Passer cette étape</a> Vous pourrez importer plus tard depuis Outils.</p></section>'
        . '<p><small>Taille maximale d’envoi sur ce serveur : ' . $max . '. Au-delà, déposez le fichier dans <code>data/import/</code> et importez-le depuis Outils.</small></p>';
    echo layout('Vos liens', $h, ['noindex' => true]);
}

/** Taille maximale d'un envoi, lue dans la configuration PHP du serveur : la plus petite des deux limites qui s'appliquent. */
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
            $back('Fichier trop volumineux.');
            return;
        }
        $raw = (string) file_get_contents((string) $f['tmp_name']);
        $name = (string) $f['name'];
    } elseif (is_array($f) && in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        $back('Fichier refusé par le serveur : il dépasse la taille autorisée (' . upload_limit() . '). Déposez-le dans data/import/ par FTP, puis importez-le depuis Outils.');
        return;
    } elseif (($sf = str_param($_POST, 'server_file', 200)) !== '') {
        $path = data_dir() . '/import/' . basename($sf); // basename : jamais hors de data/import/
        if (is_file($path) && filesize($path) <= IMPORT_MAX_BYTES) {
            $raw = (string) file_get_contents($path);
            $name = basename($sf);
        }
    }
    if ($raw === null) {
        $back('Aucun fichier reçu.');
        return;
    }
    @set_time_limit(120);
    $r = parse_import($raw);
    if (isset($r['error']) || !$r['items']) {
        $back('Import impossible : ' . ($r['error'] ?? 'aucun lien trouvé dans le fichier.'));
        return;
    }
    $st = import_links($r['items']);
    $red = !empty($r['redirects']) ? import_tag_redirects($r['redirects']) : 0;
    $label = ['datastore' => 'datastore.php de Shaarli', 'json' => 'JSON', 'html' => 'export HTML'][$r['format']] ?? $r['format'];
    $msg = 'Import de « ' . $name . ' » (' . $label . ') : ' . $st['added'] . ' ajoutés, ' . $st['updated'] . ' mis à jour, ' . $st['skipped'] . ' ignorés (déjà présents ou vides).';
    if ($red) {
        $msg .= ' ' . $red . ' redirection' . ($red > 1 ? 's' : '') . ' de tags enregistrée' . ($red > 1 ? 's' : '') . '.';
    }
    if ($r['format'] === 'html') {
        $msg .= ' Ce format ne contient pas les permaliens : les liens ajoutés en ont reçu de nouveaux.';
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
        $ok = 'Redirection de « ' . $old . ' » retirée.';
        $old = '';
    } elseif ($post) {
        $new = trim(str_param($_POST, 'new', 200));
        $clean = normalize_tags($new);
        $stored = $old === '' ? false : q('SELECT MIN(tag) FROM tags WHERE tag=?', [$old])->fetchColumn();
        if (!is_string($stored) || $stored === '') {
            $err = 'Le tag « ' . $old . ' » n’existe pas.';
        } elseif (count($clean) !== 1) {
            $err = 'Indiquez un seul tag comme nouveau nom, sans espace ni virgule.';
        } elseif ($clean[0] === $stored && (int) q('SELECT COUNT(DISTINCT tag COLLATE BINARY) FROM tags WHERE tag=?', [$old])->fetchColumn() < 2) {
            $err = 'Le nouveau nom est identique à l’ancien.';
        } else {
            $merge = mb_strtolower($clean[0]) !== mb_strtolower($stored)
                && (bool) q('SELECT 1 FROM tags WHERE tag=? LIMIT 1', [$clean[0]])->fetchColumn();
            $n = rename_tag($stored, $clean[0]);
            $ok = '« ' . $stored . ' » ' . ($merge ? 'fusionné avec' : 'renommé en') . ' « ' . $clean[0] . ' » sur ' . $n . ' lien' . ($n > 1 ? 's' : '') . '.'
                . (mb_strtolower($clean[0]) !== mb_strtolower($stored) ? ' Les anciennes adresses redirigent vers le nouveau tag.' : '');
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
    $h .= '<div class="cards"><section class="card form wide"><h2>Renommer ou fusionner un tag</h2>'
        . '<p class="hint">Donnez un nouveau nom pour renommer. Si ce nom est déjà celui d’un autre tag, les deux sont fusionnés. '
        . 'Dans les deux cas, les adresses de l’ancien tag (pages et flux) redirigent vers le nouveau : rien n’est perdu côté moteurs de recherche.</p>'
        . '<form method="post" action="' . e(url('/admin/tags')) . '">' . csrf_field() . $list . '<div class="cols">'
        . '<label>Tag actuel<input type="text" name="old" list="taglist" value="' . e($old) . '" autocapitalize="off" autocomplete="off" required></label>'
        . '<label>Nouveau nom<input type="text" name="new" list="taglist" value="' . e($new) . '" autocapitalize="off" autocomplete="off" maxlength="60" required></label>'
        . '</div><p><button class="primary">Renommer</button></p></form></section>';

    $h .= '<section class="card wide"><h2>Redirections en place <small>(' . count($redirs) . ')</small></h2>';
    if (!$redirs) {
        $h .= '<p class="hint">Aucune pour le moment. Chaque renommage ou fusion en crée une.</p>';
    } else {
        $h .= '<p class="hint">Retirer une redirection ne modifie aucun lien : l’ancienne adresse affichera simplement « aucun lien ».</p><ul class="redirs">';
        foreach ($redirs as $r) {
            $h .= '<li><span class="tag">' . e($r['old']) . '</span> → <a class="tag" href="' . e(url('/', ['searchtags' => $r['new']])) . '">' . e($r['new']) . '</a>'
                . '<form method="post" action="' . e(url('/admin/tags')) . '">' . csrf_field() . '<input type="hidden" name="old" value="' . e($r['old']) . '">'
                . '<button class="linklike" name="do" value="forget">retirer</button></form></li>';
        }
        $h .= '</ul>';
    }
    $h .= '</section><section class="card wide"><h2>Tous les tags <small>(' . count($tags) . ')</small></h2>'
        . '<p class="hint">Cliquez sur un tag pour le placer dans le formulaire.</p><p class="cloud pick">';
    foreach ($tags as $t) {
        $h .= '<a class="tag" href="' . e(url('/admin/tags', ['tag' => $t['tag']])) . '">' . e($t['tag']) . '<sup>' . (int) $t['n'] . '</sup></a> ';
    }
    $h .= '</p></section></div>';
    echo layout('Tags', $h, ['noindex' => true]);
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
        $new['update_check'] = empty($_POST['update_check']) ? 0 : 1;
        if (!valid_base_url($new['base_url'])) {
            $msg[] = 'Adresse du site invalide.';
        }
        if (!in_array($new['timezone'], timezone_identifiers_list(), true)) {
            $msg[] = 'Fuseau horaire inconnu.';
        }
        $p1 = str_param($_POST, 'password', 1000);
        $userNew = trim(str_param($_POST, 'username', 60));
        if ($p1 !== '' || ($userNew !== '' && $userNew !== $c['username'])) { // changement sensible : mot de passe actuel exigé
            if (!password_verify(str_param($_POST, 'current', 1000), (string) $c['password_hash'])) {
                $msg[] = 'Mot de passe actuel incorrect.';
            } elseif ($p1 !== '' && strlen($p1) < 12) {
                $msg[] = 'Le nouveau mot de passe doit faire au moins 12 caractères.';
            } elseif ($p1 !== str_param($_POST, 'password2', 1000)) {
                $msg[] = 'Les deux nouveaux mots de passe ne sont pas identiques.';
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
                $ok = 'Réglages enregistrés.';
            } else {
                $msg[] = 'Écriture de la configuration impossible.';
            }
        } else {
            $c = array_merge($c, array_intersect_key($new, array_flip(['title', 'base_url', 'timezone', 'per_page', 'default_private', 'links_new_tab', 'count_hits', 'public_hits', 'accent_light', 'accent_dark', 'auto_check', 'noindex', 'update_check'])));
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
        . '<section class="card form"><h2>Site</h2>'
        . '<label>Titre<input type="text" name="title" value="' . e((string) $c['title']) . '" maxlength="100" required></label>'
        . '<label>Adresse <small>pour les flux, le sitemap et le bookmarklet</small><input type="text" name="base_url" value="' . e((string) ($c['base_url'] ?? '')) . '" required></label>'
        . '<label>Fuseau horaire' . tz_select((string) ($c['timezone'] ?? 'UTC')) . '</label>'
        . '<label>Liens par page<input type="text" name="per_page" value="' . (int) ($c['per_page'] ?? 20) . '" inputmode="numeric" class="short"></label>'
        . '</section>'
        . '<section class="card form"><h2>Options</h2>'
        . $opt('default_private', 'Nouveaux liens privés par défaut', 'La case « Privé » est cochée d’office à l’ajout.')
        . $opt('links_new_tab', 'Ouvrir les liens dans un nouvel onglet', 'Les liens de la liste s’ouvrent dans un onglet séparé.')
        . $opt('count_hits', 'Compter les clics sur les liens', 'Un simple compteur par lien, visible de vous seul. Rien n’est gardé sur les visiteurs.')
        . $opt('public_hits', 'Afficher le compteur aux visiteurs', 'Le nombre de clics est montré à tout le monde, pas seulement à vous. Sans effet si le comptage est désactivé.')
        . $opt('auto_check', 'Contrôle des liens en arrière-plan', 'Quelques liens sont vérifiés quand vous êtes connecté.')
        . $opt('update_check', 'Me prévenir des mises à jour', 'Le site interroge GitHub une fois par jour. Rien n’est installé automatiquement.')
        . $opt('noindex', 'Site de test', 'Demande aux moteurs de recherche de ne pas l’indexer.')
        . '</section>'
        . '<section class="card form wide"><h2>Apparence</h2><p class="hint">Couleur d’accent : liens, boutons, tags. Une pour le thème clair, une pour le sombre.</p>'
        . '<div class="colors"><label>Thème clair<input type="color" name="accent_light" value="' . e(($c['accent_light'] ?? '') ?: '#0b6e4f') . '"></label>'
        . '<label>Thème sombre<input type="color" name="accent_dark" value="' . e(($c['accent_dark'] ?? '') ?: '#5fc9a0') . '"></label>'
        . '<label class="opt"><input type="checkbox" name="accent_reset" value="1"><span>Revenir aux couleurs d’origine</span></label></div></section>'
        . '<section class="card form wide"><h2>Identifiant et mot de passe</h2><p class="hint">Laissez les champs « nouveau mot de passe » vides pour ne rien changer.</p>'
        . '<div class="cols">'
        . '<label>Identifiant<input type="text" name="username" value="' . e((string) $c['username']) . '" autocomplete="username"></label>'
        . '<label>Mot de passe actuel <small>requis pour changer l’un ou l’autre</small><input type="password" name="current" autocomplete="current-password"></label>'
        . '<label>Nouveau mot de passe <small>12 caractères minimum</small><input type="password" name="password" autocomplete="new-password"></label>'
        . '<label>Confirmez le nouveau mot de passe<input type="password" name="password2" autocomplete="new-password"></label>'
        . '</div></section></div>'
        . '<p class="actions"><button class="primary">Enregistrer les réglages</button></p></form>';
    echo layout('Réglages', $h, ['noindex' => true]);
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
        return 'Vérification impossible : extension PHP « curl » absente.';
    }
    $ch = curl_init(update_api_url());
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => 2000000,
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'User-Agent: Shaarlite-update-check']]);
    $out = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($out === false || $code === 0) {
        return 'Vérification impossible : GitHub n’a pas répondu.';
    }
    if ($code === 404) {
        return 'Aucune version publiée pour le moment.';
    }
    $j = json_decode((string) $out, true);
    $tag = is_array($j) ? ltrim((string) ($j['tag_name'] ?? ''), 'vV') : '';
    if ($code !== 200 || !preg_match('/^\d+(\.\d+){1,3}$/', $tag)) { // on n'enregistre qu'un numéro de version bien formé
        return 'Vérification impossible : réponse inattendue de GitHub.';
    }
    $url = (string) ($j['html_url'] ?? '');
    if (!str_starts_with($url, 'https://github.com/' . UPDATE_REPO . '/')) { // jamais de lien vers ailleurs que le dépôt officiel
        $url = 'https://github.com/' . UPDATE_REPO . '/releases';
    }
    meta_set('update_version', $tag);
    meta_set('update_url', $url);
    return version_compare($tag, APP_VERSION, '>')
        ? 'La version ' . $tag . ' est disponible (vous utilisez la ' . APP_VERSION . ').'
        : 'Shaarlite est à jour (version ' . APP_VERSION . ').';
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
        return 'Aucun lien à contrôler pour le moment.';
    }
    $n = 0;
    check_links($links, 10, false, function () use (&$n) {
        $n++;
    }, time() + $budget, 10);
    return $n . ' liens contrôlés. ' . (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn() . ' à vérifier au total.';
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
