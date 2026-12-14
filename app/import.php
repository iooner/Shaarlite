<?php
declare(strict_types=1);

/**
 * Imports : datastore.php de Shaarli, JSON de l'API Shaarli, export HTML (Netscape).
 * Tout contenu importé est traité comme des données : rien n'est jamais exécuté.
 */

const IMPORT_MAX_BYTES = 64 * 1024 * 1024;

/**
 * Reconnaît le format et renvoie des liens normalisés.
 * @return array{format:string, items:array, error?:string}
 */
function parse_import(string $raw): array
{
    $head = ltrim(substr($raw, 0, 300));
    if (str_starts_with($head, '<?php')) {
        $items = parse_datastore($raw);
        return $items === null
            ? ['format' => 'datastore', 'items' => [], 'error' => 'Fichier datastore.php illisible.']
            : ['format' => 'datastore', 'items' => $items];
    }
    if ($head !== '' && ($head[0] === '[' || $head[0] === '{')) {
        $j = json_decode($raw, true);
        if (!is_array($j)) {
            return ['format' => 'json', 'items' => [], 'error' => 'JSON invalide.'];
        }
        // Forme étendue : {"links": [...], "tag_redirects": {"ancien": "nouveau"}} — liens et tags renommés en un seul fichier
        $redirects = [];
        if (!array_is_list($j) && isset($j['links']) && is_array($j['links'])) {
            foreach (is_array($j['tag_redirects'] ?? null) ? $j['tag_redirects'] : [] as $old => $new) {
                $o = normalize_tags((string) $old);
                $n = is_string($new) ? normalize_tags($new) : [];
                if (count($o) === 1 && count($n) === 1) {
                    $redirects[$o[0]] = $n[0];
                }
            }
            $j = $j['links'];
        }
        $items = [];
        foreach (array_is_list($j) ? $j : [$j] as $l) {
            if (is_array($l) && ($it = normalize_item($l)) !== null) {
                $items[] = $it;
            }
        }
        return ['format' => 'json', 'items' => $items, 'redirects' => $redirects];
    }
    if (stripos($head, 'NETSCAPE-Bookmark') !== false || stripos($raw, '<DT>') !== false) {
        return ['format' => 'html', 'items' => parse_netscape($raw)];
    }
    return ['format' => '?', 'items' => [], 'error' => 'Format non reconnu (attendu : datastore.php, JSON de l’API Shaarli ou export HTML).'];
}

/** Date sous n'importe quelle forme rencontrée -> timestamp, ou null. */
function to_ts(mixed $v, ?string $tz = null): ?int
{
    if ($v === null || $v === '' || $v === false) {
        return null;
    }
    if (is_int($v) || (is_string($v) && ctype_digit($v) && strlen($v) <= 11)) {
        return (int) $v;
    }
    if (is_array($v) && isset($v['date'])) { // DateTime sérialisé
        try {
            $zone = isset($v['timezone']) ? new DateTimeZone((string) $v['timezone']) : null;
            return (new DateTimeImmutable((string) $v['date'], $zone))->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }
    if (is_string($v)) {
        if (preg_match('/^\d{8}_\d{6}$/', $v)) { // très ancien format Shaarli
            $d = DateTimeImmutable::createFromFormat('Ymd_His', $v, new DateTimeZone($tz ?: date_default_timezone_get()));
            return $d ? $d->getTimestamp() : null;
        }
        $t = strtotime($v);
        return $t === false ? null : $t;
    }
    return null;
}

/** Tableau de lien (API ou datastore) -> forme normalisée. */
function normalize_item(array $l): ?array
{
    $l = array_change_key_case($l, CASE_LOWER);
    if (!isset($l['url']) && !isset($l['shorturl'])) {
        return null;
    }
    $created = to_ts($l['created'] ?? null) ?? to_ts($l['linkdate'] ?? null);
    if ($created === null) {
        return null;
    }
    // Les anciens Shaarli enregistraient URL et titres déjà échappés (&amp; &quot;...). On les remet au propre :
    // Shaarlite stocke le texte brut et échappe à l'affichage.
    $dec = fn(mixed $s): string => htmlspecialchars_decode((string) $s, ENT_QUOTES | ENT_HTML401);
    $tags = $l['tags'] ?? [];
    $hash = is_string($l['shorturl'] ?? null) && preg_match('~^[A-Za-z0-9_-]{4,40}$~', $l['shorturl']) ? $l['shorturl'] : null;
    return [
        'id' => isset($l['id']) && is_numeric($l['id']) ? (int) $l['id'] : null,
        'shorturl' => $hash,
        'url' => trim($dec($l['url'] ?? '')),
        'title' => trim($dec($l['title'] ?? '')),
        'description' => str_replace("\r\n", "\n", $dec($l['description'] ?? '')),
        'tags' => normalize_tags(is_array($tags) ? array_map('strval', array_filter($tags, 'is_scalar')) : (string) $tags),
        'private' => !empty($l['private']),
        'created' => $created,
        'updated' => to_ts($l['updated'] ?? null),
    ];
}

/** Objet désérialisé sans sa classe -> tableau aux clés propres. */
function plain_array(mixed $v): ?array
{
    if (is_object($v)) {
        $v = (array) $v;
    }
    if (!is_array($v)) {
        return null;
    }
    $out = [];
    foreach ($v as $k => $val) {
        $k = (string) $k;
        if (($p = strrpos($k, "\0")) !== false) { // propriétés protégées/privées : "\0*\0nom"
            $k = substr($k, $p + 1);
        }
        if ($k !== '__PHP_Incomplete_Class_Name') {
            $out[$k] = $val;
        }
    }
    return $out;
}

/**
 * datastore.php de Shaarli : un fichier PHP dont le seul contenu est un commentaire renfermant
 * base64(gzdeflate(serialize(liens))). On en extrait le commentaire comme du texte, sans jamais l'inclure.
 * Les objets sont désérialisés SANS leurs classes (allowed_classes=false) : aucun code n'est exécuté.
 */
function parse_datastore(string $raw): ?array
{
    // découpage par positions (pas d'expression régulière : le bloc fait souvent plus d'un mégaoctet)
    $start = strpos($raw, '/*');
    $end = strrpos($raw, '*/');
    if ($start === false || $end === false || $end <= $start || !str_starts_with(ltrim($raw), '<?php')
        || trim(substr($raw, 0, $start)) !== '<?php' || trim(substr($raw, $end + 2)) !== '?>') {
        return null; // autre chose qu'un simple commentaire : on refuse
    }
    $b64 = preg_replace('/\s+/', '', substr($raw, $start + 2, $end - $start - 2)) ?? '';
    $bin = base64_decode($b64, true);
    if ($bin === false || $bin === '') {
        return null;
    }
    $ser = @gzinflate($bin, 512 * 1024 * 1024);
    if ($ser === false) {
        return null;
    }
    $data = @unserialize($ser, ['allowed_classes' => false, 'max_depth' => 16]);
    if ($data === false) {
        return null;
    }
    $found = [];
    $walk = function (mixed $node, int $depth) use (&$walk, &$found): void {
        $a = plain_array($node);
        if ($a === null || $depth > 5) {
            return;
        }
        $keys = array_change_key_case($a, CASE_LOWER);
        if (array_key_exists('url', $keys) && array_key_exists('shorturl', $keys)) {
            foreach (['created', 'updated'] as $k) { // DateTime sans classe -> tableau
                if (isset($keys[$k]) && is_object($keys[$k])) {
                    $keys[$k] = plain_array($keys[$k]);
                }
            }
            if (($it = normalize_item($keys)) !== null) {
                $found[$it['shorturl'] ?? ('#' . count($found))] = $it;
            }
            return;
        }
        foreach ($a as $child) {
            if (is_array($child) || is_object($child)) {
                $walk($child, $depth + 1);
            }
        }
    };
    $walk($data, 0);
    return array_values($found);
}

/**
 * Enregistre des redirections de tags venues d'un import. Une redirection n'est gardée que si l'ancien tag
 * n'est plus porté par aucun lien et si le nouveau existe : sinon elle masquerait du contenu ou mènerait à une page vide.
 * @return int nombre de redirections enregistrées
 */
function import_tag_redirects(array $redirects): int
{
    $n = 0;
    tag_redirect_target(''); // crée la table si besoin
    foreach ($redirects as $old => $new) {
        $old = (string) $old;
        if (mb_strtolower($old) === mb_strtolower($new)
            || q('SELECT 1 FROM tags WHERE tag=? LIMIT 1', [$old])->fetchColumn()
            || !q('SELECT 1 FROM tags WHERE tag=? LIMIT 1', [$new])->fetchColumn()) {
            continue;
        }
        q('INSERT INTO tag_redirect(old,new) VALUES(?,?) ON CONFLICT(old) DO UPDATE SET new=excluded.new', [$old, $new]);
        $n++;
    }
    if ($n) {
        bump_rev();
    }
    return $n;
}

/** Export HTML « Netscape » (Shaarli, navigateurs, Pocket...). Pas de permalien dans ce format. */
function parse_netscape(string $raw): array
{
    $items = [];
    if (!preg_match_all('~<DT>\s*<A\s+([^>]*)>(.*?)</A>(?:\s*<DD>(.*?))?(?=\s*<DT>|\s*</?DL|\s*<H\d|\z)~is', $raw, $mm, PREG_SET_ORDER)) {
        return [];
    }
    $dec = fn(string $s) => html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    foreach ($mm as $m) {
        $attr = [];
        if (preg_match_all('~([A-Za-z_]+)\s*=\s*"([^"]*)"~', $m[1], $am, PREG_SET_ORDER)) {
            foreach ($am as $x) {
                $attr[strtolower($x[1])] = $dec($x[2]);
            }
        }
        $created = to_ts($attr['add_date'] ?? null) ?? time();
        if ($created > 99999999999) { // certains exports sont en millisecondes ou microsecondes
            $created = (int) substr((string) $created, 0, 10);
        }
        $items[] = [
            'id' => null, 'shorturl' => null,
            'url' => trim($attr['href'] ?? ''),
            'title' => trim($dec(strip_tags($m[2]))),
            'description' => trim($dec(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $m[3] ?? '')))),
            'tags' => normalize_tags($attr['tags'] ?? ''),
            'private' => ($attr['private'] ?? '0') === '1',
            'created' => $created,
            'updated' => to_ts($attr['last_modified'] ?? null),
        ];
    }
    return $items;
}

/**
 * Importe des liens normalisés. Relançable : jamais de doublon.
 * - Avec permalien (datastore, JSON) : mise à jour si le permalien existe, sinon création avec le même permalien.
 * - Sans permalien (HTML) : ignoré si l'URL existe déjà, sinon création d'un nouveau permalien.
 * @return array{added:int, updated:int, skipped:int, notes:int}
 */
function import_links(array $items): array
{
    db_init();
    $pdo = db();
    $st = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'notes' => 0];
    usort($items, fn($a, $b) => [$a['created'], $a['id'] ?? 0] <=> [$b['created'], $b['id'] ?? 0]);
    $pdo->beginTransaction();
    try {
        foreach ($items as $it) {
            $url = $it['url'];
            $note = !valid_http_url($url);
            if ($note && $it['shorturl'] === null && trim($it['title'] . $it['description']) === '') {
                $st['skipped']++;
                continue;
            }
            $tagStr = implode(' ', $it['tags']);
            $title = $it['title'] !== '' ? $it['title'] : ($note ? 'Note' : $url);
            if ($it['shorturl'] !== null) {
                $hash = $it['shorturl'];
                if ($note) {
                    $url = '/shaare/' . $hash;
                }
                $id = q('SELECT id FROM links WHERE shorturl=?', [$hash])->fetchColumn();
                if ($id !== false) {
                    q('UPDATE links SET url=?,title=?,description=?,tags=?,private=?,created=?,updated=? WHERE id=?',
                        [$url, $title, $it['description'], $tagStr, (int) $it['private'], $it['created'], $it['updated'], $id]);
                    $st['updated']++;
                } else {
                    $free = $it['id'] !== null && !q('SELECT 1 FROM links WHERE id=?', [$it['id']])->fetchColumn();
                    q('INSERT INTO links(id,shorturl,url,title,description,tags,private,created,updated) VALUES(?,?,?,?,?,?,?,?,?)',
                        [$free ? $it['id'] : null, $hash, $url, $title, $it['description'], $tagStr, (int) $it['private'], $it['created'], $it['updated']]);
                    $id = $pdo->lastInsertId();
                    $st['added']++;
                }
            } else {
                // déjà présent ? on compare aussi la variante http/https de la même adresse
                $alt = str_starts_with($url, 'https://') ? 'http://' . substr($url, 8) : 'https://' . substr($url, 7);
                if (!$note && q('SELECT 1 FROM links WHERE url=? OR url=? LIMIT 1', [$url, $alt])->fetchColumn()) {
                    $st['skipped']++;
                    continue;
                }
                if ($note && q('SELECT 1 FROM links WHERE created=? AND title=? LIMIT 1', [$it['created'], $title])->fetchColumn()) {
                    $st['skipped']++; // note déjà importée (même date, même titre)
                    continue;
                }
                q('INSERT INTO links(shorturl,url,title,description,tags,private,created,updated) VALUES(?,?,?,?,?,?,?,?)',
                    ['tmp' . bin2hex(random_bytes(8)), $note ? '' : $url, $title, $it['description'], $tagStr, (int) $it['private'], $it['created'], $it['updated']]);
                $id = (int) $pdo->lastInsertId();
                $stamp = date('Ymd_His', $it['created']);
                $hash = small_hash($stamp . $id);
                for ($i = 0; q('SELECT 1 FROM links WHERE shorturl=?', [$hash])->fetchColumn(); $i++) {
                    $hash = small_hash($stamp . $id . '-' . $i);
                }
                q('UPDATE links SET shorturl=?, url=? WHERE id=?', [$hash, $note ? '/shaare/' . $hash : $url, $id]);
                $st['added']++;
            }
            if ($note) {
                q('UPDATE links SET check_ignore=1 WHERE id=?', [$id]);
                $st['notes']++;
            }
            set_tags((int) $id, $it['tags']);
        }
        bump_rev();
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if (meta_get('fts') === '1') {
        $pdo->exec("INSERT INTO links_fts(links_fts) VALUES('rebuild')");
    }
    return $st;
}
