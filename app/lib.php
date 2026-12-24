<?php
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const APP_VERSION = '1.3.1';
const SESSION_TTL = 2592000; // 30 jours

require_once __DIR__ . '/i18n.php';

/* ---------- config / base ---------- */

/**
 * Dossier des données. Par défaut « data/ », protégé par .htaccess et par un nom de base imprévisible.
 * Pour le sortir du site : créez « data-path.php » à la racine, contenant  <?php return '/chemin/absolu';
 */
function data_dir(): string
{
    static $d = null;
    if ($d === null) {
        $f = ROOT . '/data-path.php';
        $d = is_file($f) ? rtrim((string) (require $f), '/') : ROOT . '/data';
    }
    return $d;
}

function is_installed(): bool
{
    return is_file(data_dir() . '/config.php');
}

/** Toute la configuration (null avant l'installation). $reload : la relire après une écriture. */
function config_all(bool $reload = false): ?array
{
    static $c = null;
    if ($reload) {
        $c = null;
    }
    if ($c === null && is_installed()) {
        $c = require data_dir() . '/config.php';
        date_default_timezone_set($c['timezone'] ?? 'UTC');
    }
    return $c;
}

function cfg(string $k, mixed $default = null): mixed
{
    $c = config_all();
    return $c === null ? $default : ($c[$k] ?? $default); // avant l'installation : valeurs par défaut uniquement
}

/** Écrit la configuration de façon atomique. $exclusive : échoue si elle existe déjà (installation). */
function config_write(array $c, bool $exclusive = false): bool
{
    $dir = data_dir();
    foreach ([$dir, $dir . '/sessions'] as $d) {
        if (!is_dir($d) && !@mkdir($d, 0700, true)) {
            return false;
        }
        if (!is_file($d . '/index.html')) {
            @file_put_contents($d . '/index.html', ''); // pas de listage du dossier, même sans .htaccess
        }
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $file = $dir . '/config.php';
    $php = "<?php\nreturn " . var_export($c, true) . ";\n";
    if ($exclusive) {
        $h = @fopen($file, 'x'); // « x » : un seul installateur peut gagner
        if (!$h) {
            return false;
        }
        fwrite($h, $php);
        fclose($h);
    } else {
        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
    }
    @chmod($file, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    config_all(true);
    return true;
}

/** Adresse du site déduite de la requête (sert à l'installation et de repli). */
function detect_base_url(): string
{
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || ($_SERVER['SERVER_PORT'] ?? '') == 443;
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (!preg_match('~^[a-z0-9.-]+(:\d{1,5})?$~', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function base(): string
{
    $b = (string) cfg('base_url', '');
    return rtrim($b !== '' ? $b : detect_base_url(), '/');
}

/** Chemin du site dans le domaine ('' à la racine, '/liens' dans un sous-dossier). */
function base_path(): string
{
    return rtrim((string) (parse_url(base(), PHP_URL_PATH) ?? ''), '/');
}

/** Adresse interne, relative au domaine : fonctionne quel que soit l'hôte par lequel on arrive. */
function url(string $path = '/', array $params = []): string
{
    $params = array_filter($params, fn($v) => $v !== null && $v !== '' && $v !== false);
    return base_path() . $path . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
}

/** Adresse complète, pour ce qui sort du site : flux, sitemap, balises canoniques, bookmarklet. */
function abs_url(string $path = '/', array $params = []): string
{
    return substr(base(), 0, strlen(base()) - strlen(base_path())) . url($path, $params);
}

/** Adresse d'un fichier statique : change dès que le fichier change, donc jamais de vieille version en cache. */
function asset_url(string $path): string
{
    $f = ROOT . $path;
    return url($path, ['v' => APP_VERSION . '-' . (is_file($f) ? dechex((int) filemtime($f)) : '0')]);
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    return str_starts_with(base(), 'https://');
}

/* ---------- base de données ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . data_dir() . '/' . cfg('db', 'links.db'), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    }
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function db_init(): void
{
    db()->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS links(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  shorturl TEXT NOT NULL UNIQUE,
  url TEXT NOT NULL,
  title TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  tags TEXT NOT NULL DEFAULT '',
  private INTEGER NOT NULL DEFAULT 0,
  created INTEGER NOT NULL,
  updated INTEGER,
  check_state TEXT,
  http_status INTEGER,
  check_info TEXT,
  final_url TEXT,
  last_checked INTEGER,
  last_fail_day TEXT,
  fail_count INTEGER NOT NULL DEFAULT 0,
  flagged INTEGER NOT NULL DEFAULT 0,
  check_ignore INTEGER NOT NULL DEFAULT 0,
  hits INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS links_pub ON links(private, created DESC);
CREATE INDEX IF NOT EXISTS links_created ON links(created DESC);
CREATE INDEX IF NOT EXISTS links_url ON links(url);
CREATE INDEX IF NOT EXISTS links_flag ON links(flagged) WHERE flagged = 1;
CREATE TABLE IF NOT EXISTS tags(
  tag TEXT NOT NULL COLLATE NOCASE,
  link_id INTEGER NOT NULL REFERENCES links(id) ON DELETE CASCADE,
  PRIMARY KEY(tag, link_id)
) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS tags_link ON tags(link_id);
CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT) WITHOUT ROWID;
CREATE TABLE IF NOT EXISTS tag_redirect(old TEXT PRIMARY KEY COLLATE NOCASE, new TEXT NOT NULL) WITHOUT ROWID;
CREATE TABLE IF NOT EXISTS login_fail(ip TEXT NOT NULL, ts INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS login_fail_ip ON login_fail(ip);
SQL);
    try {
        db()->exec(<<<'SQL'
CREATE VIRTUAL TABLE IF NOT EXISTS links_fts USING fts5(
  title, description, url, tags, content='links', content_rowid='id',
  tokenize="unicode61 remove_diacritics 2");
CREATE TRIGGER IF NOT EXISTS links_ai AFTER INSERT ON links BEGIN
  INSERT INTO links_fts(rowid,title,description,url,tags) VALUES(new.id,new.title,new.description,new.url,new.tags);
END;
CREATE TRIGGER IF NOT EXISTS links_ad AFTER DELETE ON links BEGIN
  INSERT INTO links_fts(links_fts,rowid,title,description,url,tags) VALUES('delete',old.id,old.title,old.description,old.url,old.tags);
END;
CREATE TRIGGER IF NOT EXISTS links_au AFTER UPDATE OF title,description,url,tags ON links BEGIN
  INSERT INTO links_fts(links_fts,rowid,title,description,url,tags) VALUES('delete',old.id,old.title,old.description,old.url,old.tags);
  INSERT INTO links_fts(rowid,title,description,url,tags) VALUES(new.id,new.title,new.description,new.url,new.tags);
END;
SQL);
        meta_set('fts', '1');
    } catch (PDOException $ex) {
        meta_set('fts', '0'); // SQLite sans FTS5 : repli sur LIKE
    }
    try { // colonnes ajoutées après la 1.0.0 : sans effet si elles existent déjà
        db()->exec('ALTER TABLE links ADD COLUMN hits INTEGER NOT NULL DEFAULT 0');
    } catch (PDOException $ex) {
    }
}

function meta_get(string $k, ?string $default = null): ?string
{
    $v = q('SELECT v FROM meta WHERE k=?', [$k])->fetchColumn();
    return $v === false ? $default : (string) $v;
}

function meta_set(string $k, string $v): void
{
    q('INSERT INTO meta(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v', [$k, $v]);
}

/** Révision du contenu : sert aux ETag. */
function bump_rev(): void
{
    meta_set('rev', (string) (((int) meta_get('rev', '0')) + 1));
}

/* ---------- liens ---------- */

/** Même algorithme que Shaarli : les permaliens existants et futurs restent cohérents. */
function small_hash(string $text): string
{
    return strtr(rtrim(base64_encode(hash('crc32', $text, true)), '='), '+/', '-_');
}

function valid_http_url(string $u): bool
{
    if (strlen($u) > 2000 || preg_match('/[\x00-\x20\x7f<>"`\\\\]/', $u)) {
        return false;
    }
    $p = parse_url($u);
    return $p !== false && in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) && !empty($p['host']);
}

/** URL affichable comme lien : http(s) ou note interne. */
function link_href(array $l): string
{
    if (valid_http_url($l['url'])) {
        return $l['url'];
    }
    return url('/shaare/' . $l['shorturl']);
}

function abs_link_href(array $l): string
{
    return valid_http_url($l['url']) ? $l['url'] : abs_url('/shaare/' . $l['shorturl']);
}

/**
 * Tag réservé : comme dans Shaarli, un tag qui commence par un point n'est visible qu'une fois connecté.
 * Il sert à l'organisation personnelle (« .a-verifier », « .lang-en »…) sans apparaître aux visiteurs.
 */
function is_hidden_tag(string $t): bool
{
    return str_starts_with($t, '.');
}

function normalize_tags(string|array $tags): array
{
    $parts = is_array($tags) ? $tags : (preg_split('/[\s,]+/u', $tags) ?: []);
    $out = [];
    foreach ($parts as $t) {
        $t = ltrim(trim((string) $t, " \t\n\r,"), '-');
        $t = preg_replace('/[\s,]+/u', '', $t) ?? '';
        if ($t === '' || mb_strlen($t) > 60) {
            continue;
        }
        $out[mb_strtolower($t)] ??= $t;
    }
    return array_values($out);
}

/** Nouveau nom d'un tag renommé ou fusionné, ou null. La table est créée au besoin (installations plus anciennes). */
function tag_redirect_target(string $tag): ?string
{
    try {
        $v = q('SELECT new FROM tag_redirect WHERE old=?', [$tag])->fetchColumn();
    } catch (PDOException $ex) {
        db_init();
        $v = q('SELECT new FROM tag_redirect WHERE old=?', [$tag])->fetchColumn();
    }
    return $v === false ? null : (string) $v;
}

/**
 * Forme de référence d'une liste de tags demandée dans une adresse :
 * - un tag encore utilisé garde son nom, avec la casse enregistrée ;
 * - un tag disparu (renommé, fusionné) est remplacé par sa cible dans tag_redirect.
 * Si le résultat diffère de la demande, l'appelant redirige en 301 : les anciennes adresses restent valables.
 */
function canonical_tags(array $tags): array
{
    $out = [];
    foreach ($tags as $t) {
        $cur = [$t];
        $seen = [mb_strtolower($t) => true];
        for ($hop = 0; $hop < 6; $hop++) { // chaînes de renommages
            $next = [];
            $changed = false;
            foreach ($cur as $c) {
                $stored = q('SELECT MIN(tag) FROM tags WHERE tag=?', [$c])->fetchColumn();
                if (is_string($stored) && $stored !== '') {
                    $next[] = $stored;
                } elseif (($to = tag_redirect_target($c)) !== null && ($new = normalize_tags($to))) {
                    foreach ($new as $n) {
                        if (isset($seen[mb_strtolower($n)])) {
                            $cur = [$t]; // redirections en boucle : on garde le tag demandé, sans rediriger
                            break 3;
                        }
                        $seen[mb_strtolower($n)] = true;
                        $next[] = $n;
                    }
                    $changed = true;
                } else {
                    $next[] = $c;
                }
            }
            $cur = $next;
            if (!$changed) {
                break;
            }
            if ($hop === 5) {
                $cur = [$t]; // chaîne trop longue : même prudence
            }
        }
        foreach ($cur as $c) {
            $out[mb_strtolower($c)] ??= $c;
        }
    }
    return array_values($out);
}

/**
 * Renomme un tag sur tous les liens. Si le nouveau nom existe déjà, les deux tags sont fusionnés.
 * L'ancien nom est mémorisé dans tag_redirect : les adresses qui le demandent redirigent vers le nouveau.
 * @return int nombre de liens modifiés
 */
function rename_tag(string $old, string $new): int
{
    $pdo = db();
    $oldKey = mb_strtolower($old);
    $pdo->beginTransaction();
    try {
        $n = 0;
        foreach (q('SELECT l.id, l.tags FROM links l JOIN tags t ON t.link_id=l.id WHERE t.tag=?', [$old])->fetchAll() as $l) {
            $tags = [];
            foreach (array_filter(explode(' ', (string) $l['tags']), 'strlen') as $t) {
                $t = mb_strtolower($t) === $oldKey ? $new : $t;
                $tags[mb_strtolower($t)] ??= $t; // fusion : pas de doublon sur un même lien
            }
            if (isset($tags[mb_strtolower($new)])) {
                $tags[mb_strtolower($new)] = $new;
            }
            $tags = array_values($tags);
            q('UPDATE links SET tags=? WHERE id=?', [implode(' ', $tags), $l['id']]);
            set_tags((int) $l['id'], $tags);
            $n++;
        }
        tag_redirect_target($old); // crée la table si l'installation est plus ancienne
        q('DELETE FROM tag_redirect WHERE old=?', [$new]); // le nouveau nom est vivant : il ne redirige plus nulle part
        if ($oldKey !== mb_strtolower($new)) {
            q('UPDATE tag_redirect SET new=? WHERE new=? COLLATE NOCASE', [$new, $old]); // d'anciens renommages suivent
            q('INSERT INTO tag_redirect(old,new) VALUES(?,?) ON CONFLICT(old) DO UPDATE SET new=excluded.new', [$old, $new]);
        }
        bump_rev();
        $pdo->commit();
        return $n;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Compte un clic sortant. Aucune donnée sur le visiteur n'est gardée : seulement un compteur par lien. */
function count_hit(string $shorturl): void
{
    try {
        q('UPDATE links SET hits=hits+1 WHERE shorturl=?', [$shorturl]);
    } catch (PDOException $ex) { // installation plus ancienne : la colonne n'existe pas encore
        db()->exec('ALTER TABLE links ADD COLUMN hits INTEGER NOT NULL DEFAULT 0');
        q('UPDATE links SET hits=hits+1 WHERE shorturl=?', [$shorturl]);
    }
}

/** Couleurs d'accent personnalisées [clair, sombre], ou null si le thème d'origine est gardé. */
function accent_colors(): ?array
{
    $l = (string) cfg('accent_light', '');
    $d = (string) cfg('accent_dark', '');
    $ok = fn(string $c) => (bool) preg_match('/^#[0-9a-f]{6}$/i', $c);
    if (!$ok($l) && !$ok($d)) {
        return null;
    }
    return [$ok($l) ? strtolower($l) : '#0b6e4f', $ok($d) ? strtolower($d) : '#5fc9a0'];
}

function set_tags(int $id, array $tags): void
{
    q('DELETE FROM tags WHERE link_id=?', [$id]);
    $st = db()->prepare('INSERT OR IGNORE INTO tags(tag,link_id) VALUES(?,?)');
    foreach ($tags as $t) {
        $st->execute([$t, $id]);
    }
}

function get_link(int $id): ?array
{
    return q('SELECT * FROM links WHERE id=?', [$id])->fetch() ?: null;
}

function get_link_by_hash(string $h): ?array
{
    return q('SELECT * FROM links WHERE shorturl=?', [$h])->fetch() ?: null;
}

/** Crée ou met à jour un lien. Renvoie son id. */
function save_link(?int $id, string $url, string $title, string $desc, array $tags, bool $private): int
{
    $pdo = db();
    $now = time();
    $tagStr = implode(' ', $tags);
    $pdo->beginTransaction();
    try {
        if ($id === null) {
            q('INSERT INTO links(shorturl,url,title,description,tags,private,created) VALUES(?,?,?,?,?,?,?)',
                ['tmp' . bin2hex(random_bytes(8)), $url, $title, $desc, $tagStr, (int) $private, $now]);
            $id = (int) $pdo->lastInsertId();
            $stamp = date('Ymd_His', $now);
            $hash = small_hash($stamp . $id);
            for ($i = 0; q('SELECT 1 FROM links WHERE shorturl=?', [$hash])->fetchColumn(); $i++) {
                $hash = small_hash($stamp . $id . '-' . $i);
            }
            if ($url === '') { // note sans URL : pointe sur son propre permalien
                q('UPDATE links SET shorturl=?, url=?, check_ignore=1 WHERE id=?', [$hash, '/shaare/' . $hash, $id]);
            } else {
                q('UPDATE links SET shorturl=? WHERE id=?', [$hash, $id]);
            }
        } else {
            $old = get_link($id);
            q('UPDATE links SET url=?,title=?,description=?,tags=?,private=?,updated=? WHERE id=?',
                [$url, $title, $desc, $tagStr, (int) $private, $now, $id]);
            if ($old && $old['url'] !== $url) { // URL modifiée : l'état de vérification repart de zéro
                reset_check($id);
            }
        }
        set_tags($id, $tags);
        bump_rev();
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $id;
}

function reset_check(int $id): void
{
    q('UPDATE links SET check_state=NULL,http_status=NULL,check_info=NULL,final_url=NULL,last_checked=NULL,
       last_fail_day=NULL,fail_count=0,flagged=0 WHERE id=?', [$id]);
}

function delete_link(int $id): void
{
    q('DELETE FROM links WHERE id=?', [$id]);
    bump_rev();
}

function fts_query(string $term): string
{
    $out = [];
    foreach (preg_split('/\s+/u', trim($term)) ?: [] as $tok) {
        $tok = str_replace('"', '', $tok);
        if (preg_match('/[\p{L}\p{N}]/u', $tok)) {
            $out[] = '"' . $tok . '"*';
        }
    }
    return implode(' ', $out);
}

/**
 * Recherche paginée.
 * $f : term, tags[], flagged(bool), admin(bool), visibility('private'|'public'), notes(bool),
 *      check('ok'|'blocked'|'failing'|'ignored'|'unchecked')
 * @return array{0: array, 1: int} [liens, total]
 */
function find_links(array $f, int $page, int $perPage): array
{
    $where = [];
    $args = [];
    if (empty($f['admin'])) {
        $where[] = 'private=0';
    }
    if (!empty($f['flagged'])) {
        $where[] = 'flagged=1';
    }
    if (!empty($f['admin'])) { // filtres réservés à l'administrateur
        if (($f['visibility'] ?? '') === 'private') {
            $where[] = 'private=1';
        } elseif (($f['visibility'] ?? '') === 'public') {
            $where[] = 'private=0';
        }
        if (!empty($f['notes'])) {
            $where[] = "url LIKE '/shaare/%'"; // une note est un lien sans adresse externe
        }
        $byCheck = [ // états du contrôle des liens
            'ok' => "check_state='ok'",
            'blocked' => "check_state='blocked'",
            'failing' => 'fail_count>0 AND flagged=0',
            'ignored' => 'check_ignore=1',
            'unchecked' => "last_checked IS NULL AND check_ignore=0 AND url LIKE 'http%'",
        ];
        if (isset($byCheck[$f['check'] ?? ''])) {
            $where[] = '(' . $byCheck[$f['check']] . ')';
        }
    }
    foreach ($f['tags'] ?? [] as $t) {
        if (empty($f['admin']) && is_hidden_tag($t)) {
            $where[] = '0'; // tag réservé : aucun résultat pour un visiteur
            continue;
        }
        $where[] = 'id IN (SELECT link_id FROM tags WHERE tag=?)';
        $args[] = $t;
    }
    $term = trim((string) ($f['term'] ?? ''));
    if ($term !== '') {
        $fq = meta_get('fts') === '1' ? fts_query($term) : '';
        if ($fq !== '') {
            $where[] = 'id IN (SELECT rowid FROM links_fts WHERE links_fts MATCH ?)';
            $args[] = $fq;
        } else {
            foreach (array_slice(preg_split('/\s+/u', $term) ?: [], 0, 8) as $tok) {
                $like = '%' . addcslashes($tok, '%_\\') . '%';
                $where[] = "(title LIKE ? ESCAPE '\\' OR description LIKE ? ESCAPE '\\' OR url LIKE ? ESCAPE '\\' OR tags LIKE ? ESCAPE '\\')";
                array_push($args, $like, $like, $like, $like);
            }
        }
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int) q("SELECT COUNT(*) FROM links $w", $args)->fetchColumn();
    $rows = q("SELECT * FROM links $w ORDER BY created DESC, id DESC LIMIT ? OFFSET ?",
        [...$args, $perPage, max(0, ($page - 1) * $perPage)])->fetchAll();
    return [$rows, $total];
}

/* ---------- session / auth ---------- */

function session_name_(): string
{
    return is_https() ? '__Host-sid' : 'sid';
}

function session_boot(bool $force = false): bool
{
    static $started = false;
    if ($started) {
        return true;
    }
    $dir = data_dir() . '/sessions';
    if (!$force) {
        // Les visiteurs n'ont jamais de session. On n'en rouvre une que si elle existe déjà sur le disque :
        // un cookie inventé ne crée donc aucun fichier.
        $sid = $_COOKIE[session_name_()] ?? '';
        if (!is_string($sid) || !preg_match('/^[A-Za-z0-9,-]{22,128}$/', $sid) || !is_file($dir . '/sess_' . $sid)) {
            return false;
        }
    }
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) SESSION_TTL);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    if (PHP_VERSION_ID < 80400) { // réglages retirés à partir de PHP 8.4, dont les valeurs par défaut suffisent
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
    }
    session_save_path($dir);
    session_name(session_name_());
    // Lax et non Strict : le bookmarklet ouvre le site depuis une autre page.
    // Toute écriture est en POST avec jeton CSRF + contrôle d'Origin.
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    $started = true;
    if (isset($_SESSION['seen']) && $_SESSION['seen'] < time() - SESSION_TTL) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
    return true;
}

function is_admin(): bool
{
    return session_boot() && !empty($_SESSION['admin']);
}

/** Secret propre à l'installation, créé au premier besoin. */
function app_secret(): string
{
    $s = meta_get('secret');
    if ($s === null || strlen($s) < 64) {
        q('INSERT OR IGNORE INTO meta(k,v) VALUES(?,?)', ['secret', bin2hex(random_bytes(32))]);
        $s = (string) meta_get('secret');
    }
    return $s;
}

/** Jeton de formulaire sans session, pour la page de connexion : signé, valable 2 heures. */
function anon_token(): string
{
    $ts = (string) time();
    return $ts . '.' . hash_hmac('sha256', 'csrf|' . $ts, app_secret());
}

function anon_token_valid(string $t): bool
{
    if (!preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $t, $m)) {
        return false;
    }
    $age = time() - (int) $m[1];
    return $age >= -60 && $age <= 7200 && hash_equals(hash_hmac('sha256', 'csrf|' . $m[1], app_secret()), $m[2]);
}

function csrf_token(): string
{
    if (is_admin()) {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }
    return anon_token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** À appeler pour tout POST : contrôle d'origine + jeton CSRF. */
function check_post(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && $origin !== 'null') {
        // l'origine doit être la nôtre : celle configurée, ou celle de l'hôte réellement interrogé
        $p = parse_url(base());
        $own = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        $sent = (string) preg_replace('~^https?://~i', '', $origin);
        if (!hash_equals($own, $origin) && !hash_equals((string) ($_SERVER['HTTP_HOST'] ?? ''), $sent)) {
            fail(403, t('err.origin'));
        }
    }
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || $sent === '') {
        fail(403, t('err.csrf'));
    }
    // Connecté : seul le jeton de la session est accepté. Visiteur : jeton signé (il ne sert qu'à la connexion).
    $ok = is_admin()
        ? (!empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $sent))
        : anon_token_valid($sent);
    if (!$ok) {
        fail(403, t('err.csrf'));
    }
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '?');
}

/** Clé de limitation : l'adresse en IPv4, le réseau /64 en IPv6 (un abonné y dispose de milliards d'adresses). */
function ip_key(): string
{
    $ip = client_ip();
    $bin = @inet_pton($ip);
    return ($bin !== false && strlen($bin) === 16) ? 'v6:' . bin2hex(substr($bin, 0, 8)) : $ip;
}

function device_cookie(): string
{
    return is_https() ? '__Host-dev' : 'dev';
}

/** Navigateurs depuis lesquels une connexion a déjà réussi : [empreinte => date]. */
function known_devices(): array
{
    $l = json_decode((string) meta_get('devices', '[]'), true);
    return is_array($l) ? $l : [];
}

/** Clé de ce navigateur s'il est connu, sinon null. Le cookie ne donne aucun accès : il évite seulement le verrou global. */
function device_key(): ?string
{
    $v = $_COOKIE[device_cookie()] ?? '';
    if (!is_string($v) || !preg_match('/^[a-f0-9]{64}$/', $v)) {
        return null;
    }
    $h = hash('sha256', $v);
    return isset(known_devices()[$h]) ? 'dev:' . substr($h, 0, 32) : null;
}

function remember_device(): void
{
    $v = $_COOKIE[device_cookie()] ?? '';
    if (!is_string($v) || !preg_match('/^[a-f0-9]{64}$/', $v)) {
        $v = bin2hex(random_bytes(32));
    }
    $l = known_devices();
    $l[hash('sha256', $v)] = time();
    arsort($l);
    meta_set('devices', (string) json_encode(array_slice($l, 0, 10, true)));
    setcookie(device_cookie(), $v, ['expires' => time() + 31536000, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function login_fails(string $key): int
{
    return (int) q('SELECT COUNT(*) FROM login_fail WHERE ip=?', [$key])->fetchColumn();
}

/**
 * Limitation des tentatives sur 15 minutes :
 * - 5 échecs par adresse (ou par navigateur connu) ;
 * - 30 échecs au total : la connexion est fermée aux navigateurs inconnus, mais reste ouverte à ceux depuis
 *   lesquels le propriétaire s'est déjà connecté. Une attaque ne peut donc pas l'enfermer dehors.
 */
function login_blocked(): bool
{
    q('DELETE FROM login_fail WHERE ts < ?', [time() - 900]);
    $dev = device_key();
    if ($dev !== null && login_fails($dev) < 5) {
        return false;
    }
    if (login_fails(ip_key()) >= 5) {
        return true;
    }
    return (int) q("SELECT COUNT(*) FROM login_fail WHERE ip NOT LIKE 'dev:%'")->fetchColumn() >= 30;
}

function try_login(string $user, string $pass, bool $remember): bool
{
    $okUser = hash_equals((string) cfg('username'), $user);
    $okPass = password_verify($pass, (string) cfg('password_hash'));
    if (!($okUser && $okPass)) {
        q('INSERT INTO login_fail(ip,ts) VALUES(?,?)', [ip_key(), time()]);
        if (($dev = device_key()) !== null) {
            q('INSERT INTO login_fail(ip,ts) VALUES(?,?)', [$dev, time()]);
        }
        usleep(random_int(200000, 400000));
        return false;
    }
    q('DELETE FROM login_fail WHERE ip=?', [ip_key()]);
    if (($dev = device_key()) !== null) {
        q('DELETE FROM login_fail WHERE ip=?', [$dev]);
    }
    remember_device();
    open_admin_session($remember);
    return true;
}

/** Ouvre la session d'administration (après un mot de passe vérifié, ou juste après l'installation). */
function open_admin_session(bool $remember = false): void
{
    session_boot(true);
    session_regenerate_id(true);
    $_SESSION = ['admin' => true, 'seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
    if ($remember) {
        setcookie(session_name_(), session_id(), [
            'expires' => time() + SESSION_TTL, 'path' => '/', 'secure' => is_https(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

function logout(): void
{
    if (session_boot()) {
        $_SESSION = [];
        session_destroy();
    }
    setcookie(session_name_(), '', ['expires' => 1, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/* ---------- HTTP ---------- */

function security_headers(): void
{
    header_remove('X-Powered-By');
    // Hôtes externes autorisés par l'admin (scripts, requêtes, images), p. ex. un service d'analytics.
    $extra = trim(preg_replace('/[\r\n]+/', ' ', (string) cfg('csp_hosts', '')));
    $extra = $extra !== '' ? ' ' . $extra : '';
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'$extra; img-src 'self'$extra; connect-src 'self'$extra; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    if (cfg('noindex')) {
        header('X-Robots-Tag: noindex'); // site de test : couvre aussi les flux et le sitemap
    }
}

/** Chemin demandé, relatif à la racine de l'appli. */
function req_path(?string $basePath = null): string
{
    $raw = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';
    $path = rawurldecode($raw);
    $basePath ??= base_path();
    if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
        $path = substr($path, strlen($basePath));
    }
    return '/' . ltrim($path, '/');
}

function redirect(string $to, int $code = 303): never
{
    header('Location: ' . $to, true, $code);
    exit;
}

/** Redirection vers un chemin local uniquement (pas de redirection ouverte). */
function local_target(?string $r, string $default = '/'): string
{
    if (!is_string($r) || !preg_match('~^/(?![/\\\\])[^\x00-\x1f]*$~', $r)) {
        $r = $default;
    }
    return base_path() . $r;
}

function require_admin(): void
{
    if (!is_admin()) {
        $here = req_path() . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
        redirect(url('/login', ['r' => $here]));
    }
    header('Cache-Control: private, no-store');
}

/** Pages publiques : ETag basé sur la révision du contenu. */
function public_cache(): void
{
    if (is_admin()) {
        header('Cache-Control: private, no-store');
        return;
    }
    $etag = 'W/"' . APP_VERSION . '-' . meta_get('rev', '0') . '-' . substr(md5((string) ($_SERVER['REQUEST_URI'] ?? '')), 0, 12) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=0, must-revalidate');
    header('Vary: Cookie');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
}

function fail(int $code, string $msg): never
{
    http_response_code($code);
    header('Cache-Control: no-store');
    if (function_exists('layout')) {
        echo layout($code . ' – ' . $msg, '<p class="notice warn">' . e($msg) . '</p><p><a href="' . e(url('/')) . '">' . t('err.back_home') . '</a></p>', ['noindex' => true]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg, "\n";
    }
    exit;
}

function str_param(array $src, string $k, int $max = 5000): string
{
    $v = $src[$k] ?? '';
    return is_string($v) ? mb_substr(str_replace("\0", '', $v), 0, $max) : '';
}
