<?php
declare(strict_types=1);

/**
 * Mise à jour en un clic.
 *
 * Ce que fait l'installation, dans l'ordre, et ce qui la protège :
 * 1. elle lit la dernière release publiée du dépôt officiel (constante UPDATE_REPO, non modifiable depuis l'interface) ;
 * 2. elle télécharge l'archive « shaarlite-<tag>.zip » de cette release, en HTTPS, uniquement depuis GitHub ;
 * 3. elle vérifie l'empreinte SHA-256 annoncée par GitHub, le contenu de l'archive (chemins, taille, version) ;
 * 4. elle sauvegarde le code actuel, la configuration et la base dans data/backup/ ;
 * 5. elle remplace les fichiers du code, sans jamais écrire dans data/ ;
 * 6. au moindre échec pendant le remplacement, elle remet les fichiers sauvegardés.
 * Elle n'est accessible qu'à l'administrateur connecté, avec jeton de formulaire et mot de passe redemandé.
 */

const UPDATE_MAX_ZIP = 8 * 1024 * 1024;      // archive téléchargée
const UPDATE_MAX_UNPACKED = 24 * 1024 * 1024; // contenu décompressé
const UPDATE_MAX_FILES = 400;
const UPDATE_KEEP_BACKUPS = 3;

/** Adresse de test : seulement sur le serveur de développement de PHP (jamais en production). */
function update_test_base(): ?string
{
    $u = PHP_SAPI === 'cli-server' ? (string) getenv('SHAARLITE_UPDATE_API') : '';
    return $u !== '' ? (string) preg_replace('~/[^/]*$~', '', $u) : null;
}

/** Raisons qui empêchent la mise à jour en un clic sur ce serveur (liste vide = possible). */
function update_blockers(): array
{
    $b = [];
    if (!function_exists('curl_init')) {
        $b[] = 'l’extension PHP « curl » est absente';
    }
    if (!class_exists('ZipArchive')) {
        $b[] = 'l’extension PHP « zip » est absente';
    }
    foreach (['index.php', 'app/lib.php', 'app'] as $f) {
        if (!is_writable(ROOT . '/' . $f)) {
            $b[] = 'le serveur web n’a pas le droit d’écrire dans les fichiers du site';
            break;
        }
    }
    return $b;
}

/** Téléchargement borné, redirections suivies à la main : chaque saut doit rester en HTTPS chez GitHub. */
function update_http_get(string $url, int $max, array $headers = []): string
{
    $test = update_test_base();
    for ($hop = 0; $hop < 5; $hop++) {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        $isTest = $test !== null && str_starts_with($url, $test . '/');
        $okHost = $host === 'github.com' || $host === 'api.github.com' || str_ends_with($host, '.githubusercontent.com');
        if (!$isTest && (($p['scheme'] ?? '') !== 'https' || !$okHost)) {
            throw new RuntimeException('adresse de téléchargement refusée (' . ($host ?: '?') . ').');
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 60,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => array_merge(['User-Agent: Shaarlite-updater'], $headers),
            CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$body, $max) {
                $body .= $data;
                return strlen($body) > $max ? 0 : strlen($data);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $err = curl_errno($ch);
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $next !== '') {
            $url = $next;
            continue;
        }
        if (strlen($body) > $max) {
            throw new RuntimeException('fichier trop volumineux.');
        }
        if ($code !== 200 || $err !== 0) {
            throw new RuntimeException('GitHub a répondu ' . ($code ?: 'une erreur réseau') . '.');
        }
        return $body;
    }
    throw new RuntimeException('trop de redirections.');
}

/** Dernière release publiée : version, adresse de l'archive propre, empreinte si GitHub la fournit. */
function update_release(): array
{
    $j = json_decode(update_http_get(update_api_url(), 2000000, ['Accept: application/vnd.github+json']), true);
    $tag = is_array($j) ? (string) ($j['tag_name'] ?? '') : '';
    $version = ltrim($tag, 'vV');
    if (!preg_match('/^\d+(\.\d+){1,3}$/', $version) || !preg_match('/^[vV]?[\d.]+$/', $tag)) {
        throw new RuntimeException('numéro de version illisible dans la release.');
    }
    $prefix = (update_test_base() ?? 'https://github.com/' . UPDATE_REPO . '/releases/download') . '/';
    foreach (is_array($j['assets'] ?? null) ? $j['assets'] : [] as $a) {
        $name = (string) ($a['name'] ?? '');
        $url = (string) ($a['browser_download_url'] ?? '');
        if ($name === 'shaarlite-' . $tag . '.zip' && str_starts_with($url, $prefix)) {
            $digest = (string) ($a['digest'] ?? '');
            return ['version' => $version, 'tag' => $tag, 'zip' => $url,
                'sha256' => preg_match('/^sha256:([a-f0-9]{64})$/', $digest, $m) ? $m[1] : null];
        }
    }
    throw new RuntimeException('la release ' . $tag . ' ne contient pas l’archive « shaarlite-' . $tag . '.zip ».');
}

/**
 * Contrôle l'archive et renvoie [chemin relatif => index dans l'archive] pour les fichiers à installer.
 * Refuse tout ce qui sort du dossier « shaarlite/ », tout lien symbolique, et ignore le dossier data/.
 */
function update_plan(ZipArchive $zip, string $version): array
{
    if ($zip->numFiles > UPDATE_MAX_FILES) {
        throw new RuntimeException('archive anormale (trop de fichiers).');
    }
    $plan = [];
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        $name = (string) $st['name'];
        if (!str_starts_with($name, 'shaarlite/') || str_contains($name, '\\') || str_contains($name, "\0")) {
            throw new RuntimeException('archive anormale (chemin « ' . substr($name, 0, 60) . ' »).');
        }
        $rel = substr($name, 10);
        if ($rel === '' || str_ends_with($rel, '/')) {
            continue; // dossier
        }
        $opsys = 0;
        $attr = 0;
        if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0xF000) === 0xA000) {
            throw new RuntimeException('archive anormale (lien symbolique).');
        }
        $parts = explode('/', $rel);
        foreach ($parts as $seg) {
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $seg) || $seg === '.' || $seg === '..') {
                throw new RuntimeException('archive anormale (chemin « ' . substr($rel, 0, 60) . ' »).');
            }
        }
        if (count($parts) > 4) {
            throw new RuntimeException('archive anormale (dossiers trop profonds).');
        }
        if (in_array($parts[0], ['data', 'data-path.php', '.git', '.github', 'tests'], true)) {
            continue; // jamais touché par une mise à jour
        }
        $total += (int) $st['size'];
        $plan[$rel] = $i;
    }
    if ($total > UPDATE_MAX_UNPACKED) {
        throw new RuntimeException('archive anormale (trop volumineuse une fois décompressée).');
    }
    if (!isset($plan['index.php'], $plan['app/lib.php'])) {
        throw new RuntimeException('archive incomplète.');
    }
    if (!str_contains((string) $zip->getFromIndex($plan['app/lib.php']), "const APP_VERSION = '" . $version . "';")) {
        throw new RuntimeException('le contenu de l’archive ne correspond pas à la version ' . $version . '.');
    }
    return $plan;
}

/** Sauvegarde le code qui va être remplacé, la configuration et la base. Renvoie le dossier de sauvegarde. */
function update_backup(array $plan): string
{
    $base = data_dir() . '/backup';
    $dir = $base . '/' . APP_VERSION . '-' . date('Ymd-His');
    if (!is_dir($dir . '/code') && !mkdir($dir . '/code', 0700, true)) {
        throw new RuntimeException('impossible de créer le dossier de sauvegarde.');
    }
    if (!is_file($base . '/.htaccess')) {
        @file_put_contents($base . '/.htaccess', "Require all denied\n");
        @file_put_contents($base . '/index.html', '');
    }
    foreach (array_keys($plan) as $rel) {
        $src = ROOT . '/' . $rel;
        if (is_file($src)) {
            @mkdir(dirname($dir . '/code/' . $rel), 0700, true);
            if (!copy($src, $dir . '/code/' . $rel)) {
                throw new RuntimeException('sauvegarde impossible de « ' . $rel . ' ».');
            }
        }
    }
    copy(data_dir() . '/config.php', $dir . '/config.php');
    @chmod($dir . '/config.php', 0600);
    // copie cohérente de la base, même si quelqu'un écrit dedans au même instant
    db()->exec('VACUUM INTO ' . db()->quote($dir . '/' . basename((string) cfg('db', 'links.db'))));
    @chmod($dir . '/' . basename((string) cfg('db', 'links.db')), 0600);
    // on ne garde que les sauvegardes les plus récentes
    $all = array_filter(glob($base . '/*') ?: [], 'is_dir');
    usort($all, fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($all, UPDATE_KEEP_BACKUPS) as $old) {
        update_rmdir($old);
    }
    return $dir;
}

function update_rmdir(string $dir): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/**
 * Installe la dernière version. Renvoie un message de réussite ; lève RuntimeException avec la raison sinon.
 * En cas d'échec pendant le remplacement, les fichiers déjà modifiés sont remis depuis la sauvegarde.
 */
function update_install(): string
{
    if ($b = update_blockers()) {
        throw new RuntimeException('mise à jour en un clic impossible ici : ' . implode(', ', $b) . '.');
    }
    $lock = fopen(data_dir() . '/update.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('une mise à jour est déjà en cours.');
    }
    @set_time_limit(180);
    $rel = update_release();
    if (!version_compare($rel['version'], APP_VERSION, '>')) {
        throw new RuntimeException('aucune version plus récente que la ' . APP_VERSION . ' n’est publiée.');
    }
    $bin = update_http_get($rel['zip'], UPDATE_MAX_ZIP);
    if ($rel['sha256'] !== null && !hash_equals($rel['sha256'], hash('sha256', $bin))) {
        throw new RuntimeException('l’archive téléchargée ne correspond pas à l’empreinte annoncée par GitHub.');
    }
    $tmp = data_dir() . '/update-' . bin2hex(random_bytes(6)) . '.zip';
    file_put_contents($tmp, $bin);
    $zip = new ZipArchive();
    try {
        if ($zip->open($tmp, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('archive illisible.');
        }
        $plan = update_plan($zip, $rel['version']);
        foreach (array_keys($plan) as $r) { // tout doit être inscriptible avant de commencer
            $t = ROOT . '/' . $r;
            $d = dirname($t);
            if ((is_file($t) && !is_writable($t)) || (!is_file($t) && is_dir($d) && !is_writable($d))) {
                throw new RuntimeException('le fichier « ' . $r . ' » n’est pas modifiable par le serveur web.');
            }
        }
        $backup = update_backup($plan);
        $done = [];
        try {
            foreach ($plan as $r => $i) {
                $t = ROOT . '/' . $r;
                if (!is_dir(dirname($t)) && !mkdir(dirname($t), 0755, true)) {
                    throw new RuntimeException('création du dossier de « ' . $r . ' » impossible.');
                }
                $data = $zip->getFromIndex($i);
                $part = $t . '.maj-' . bin2hex(random_bytes(4));
                if ($data === false || file_put_contents($part, $data) === false || !rename($part, $t)) {
                    @unlink($part);
                    throw new RuntimeException('écriture de « ' . $r . ' » impossible.');
                }
                $done[] = $r;
            }
        } catch (Throwable $ex) { // retour arrière : on remet ce qui a déjà été remplacé
            foreach ($done as $r) {
                is_file($backup . '/code/' . $r) ? @copy($backup . '/code/' . $r, ROOT . '/' . $r) : @unlink(ROOT . '/' . $r);
            }
            throw new RuntimeException($ex->getMessage() . ' Les fichiers d’origine ont été remis en place.');
        }
    } finally {
        $zip->close();
        @unlink($tmp);
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    meta_set('update_version', $rel['version']);
    meta_set('updated_from', APP_VERSION);
    return 'Shaarlite ' . $rel['version'] . ' est installé (' . count($plan) . ' fichiers). Sauvegarde de la version ' . APP_VERSION
        . ' et de vos données dans data/backup/' . basename($backup) . '.';
}
