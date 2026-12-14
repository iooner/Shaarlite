<?php
declare(strict_types=1);

/** Vérificateur de liens morts. Ne supprime jamais rien : il signale. */

const CHECK_UA = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';
const FLAG_AFTER = 3;        // échecs, sur des jours différents
const MAX_HOPS = 6;

/** Liens à contrôler : jamais vus d'abord ; ceux en échec chaque jour, les autres tous les N jours. */
function links_to_check(int $limit, int $days, ?int $id = null): array
{
    if ($id !== null) {
        return q("SELECT id,url FROM links WHERE id=? AND url LIKE 'http%'", [$id])->fetchAll();
    }
    $now = time();
    return q("SELECT id,url FROM links WHERE check_ignore=0 AND url LIKE 'http%' AND (
                last_checked IS NULL
                OR (fail_count>0 AND flagged=0 AND last_checked < ?)
                OR last_checked < ?)
              ORDER BY last_checked IS NOT NULL, last_checked LIMIT ?",
        [$now - 82800, $now - $days * 86400, $limit])->fetchAll();
}

function ip_is_public(string $ip): bool
{
    if (str_starts_with(strtolower($ip), '::ffff:')) { // IPv4 encapsulée
        $ip = substr($ip, 7);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $n = ip2long($ip);
        foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 3]] as [$net, $bits]) {
            if (($n >> (32 - $bits)) === (ip2long($net) >> (32 - $bits))) {
                return false;
            }
        }
        return true;
    }
    $b = inet_pton($ip);
    // fc00::/7 (ULA), fe80::/10 (lien local), ff00::/8 (multicast), 64:ff9b::/96 (NAT64)
    return !((ord($b[0]) & 0xfe) === 0xfc || (ord($b[0]) === 0xfe && (ord($b[1]) & 0xc0) === 0x80)
        || ord($b[0]) === 0xff || str_starts_with($b, "\x00\x64\xff\x9b"));
}

/** @return array{0:?string,1:string} [ip publique ou null, raison] */
function resolve_public(string $host, bool $allowPrivate): array
{
    $h = trim($host, '[]');
    if (filter_var($h, FILTER_VALIDATE_IP)) {
        $ips = [$h];
    } else {
        $ips = gethostbynamel($h) ?: [];
        if (!$ips) {
            foreach (@dns_get_record($h, DNS_AAAA) ?: [] as $r) {
                $ips[] = $r['ipv6'];
            }
        }
        if (!$ips) {
            return [null, 'dns'];
        }
    }
    foreach ($ips as $ip) {
        if (!$allowPrivate && !ip_is_public($ip)) {
            return [null, 'private']; // anti-SSRF : jamais d'adresse interne
        }
    }
    return [$ips[0], ''];
}

function classify(int $code): string
{
    return match (true) {
        $code >= 200 && $code < 300 => 'ok',
        $code === 404 || $code === 410 => 'dead',
        in_array($code, [401, 403, 405, 406, 429, 451, 999], true) => 'blocked',
        default => 'error',
    };
}

function record_check(array $job, string $state, int $code, string $info): void
{
    $final = $job['cur'] !== $job['url'] ? $job['cur'] : null;
    if ($state === 'ok' && $final !== null) { // redirection vers la page d'accueil = « faux 404 » probable
        $op = parse_url($job['url']);
        $fp = parse_url($final);
        if (strlen(trim($op['path'] ?? '', '/')) > 0 && trim($fp['path'] ?? '', '/') === '' && empty($fp['query'])) {
            $state = 'soft';
        }
    }
    $now = time();
    $today = date('Y-m-d', $now);
    if ($state === 'ok') {
        q('UPDATE links SET check_state=?,http_status=?,check_info=?,final_url=?,last_checked=?,fail_count=0,flagged=0,last_fail_day=NULL WHERE id=?',
            [$state, $code ?: null, $info, $final, $now, $job['id']]);
    } elseif (in_array($state, ['blocked', 'skipped'], true)) { // indéterminé : ni échec ni succès
        q('UPDATE links SET check_state=?,http_status=?,check_info=?,final_url=?,last_checked=? WHERE id=?',
            [$state, $code ?: null, $info, $final, $now, $job['id']]);
    } else {
        q('UPDATE links SET check_state=?,http_status=?,check_info=?,final_url=?,last_checked=?,
             fail_count = fail_count + (COALESCE(last_fail_day,\'\') <> ?),
             flagged = (fail_count + (COALESCE(last_fail_day,\'\') <> ?)) >= ' . FLAG_AFTER . ',
             last_fail_day=? WHERE id=?',
            [$state, $code ?: null, $info, $final, $now, $today, $today, $today, $job['id']]);
    }
}

function make_handle(array $job, string $ip, int $timeout = 15): CurlHandle
{
    $p = parse_url($job['cur']);
    $port = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
    $ch = curl_init($job['cur']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false, // redirections suivies à la main, chaque saut est recontrôlé
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . (str_contains($ip, ':') ? "[$ip]" : $ip)], // épingle l'IP validée
        CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => CHECK_UA,
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,*/*;q=0.8', 'Accept-Language: fr,en;q=0.7'],
        CURLOPT_ENCODING => '',
        CURLOPT_COOKIEFILE => '',
        CURLOPT_WRITEFUNCTION => fn($ch, $data) => 0, // seul le statut nous intéresse : on coupe au premier octet
    ]);
    return $ch;
}

/**
 * @param array<int,array{id:int,url:string}> $links
 */
function check_links(array $links, int $concurrency, bool $allowPrivate, callable $log, ?int $deadline = null, int $timeout = 15): void
{
    $queue = [];
    foreach ($links as $l) {
        $queue[] = ['id' => (int) $l['id'], 'url' => $l['url'], 'cur' => $l['url'], 'hops' => 0];
    }
    $mh = curl_multi_init();
    while ($queue) {
        if ($deadline !== null && time() >= $deadline) {
            break; // temps imparti écoulé : le reste sera contrôlé au prochain passage
        }
        // un lot = au plus N requêtes, une seule par domaine (politesse)
        $batch = [];
        $hosts = [];
        foreach ($queue as $k => $job) {
            $host = strtolower((string) parse_url($job['cur'], PHP_URL_HOST));
            if (isset($hosts[$host])) {
                continue;
            }
            $hosts[$host] = true;
            $batch[] = $job;
            unset($queue[$k]);
            if (count($batch) >= $concurrency) {
                break;
            }
        }
        $running = [];
        foreach ($batch as $job) {
            if (!valid_http_url($job['cur'])) {
                record_check($job, 'error', 0, 'redirection invalide');
                continue;
            }
            [$ip, $why] = resolve_public((string) parse_url($job['cur'], PHP_URL_HOST), $allowPrivate);
            if ($ip === null) {
                $why === 'dns' ? record_check($job, 'dns', 0, 'DNS') : record_check($job, 'skipped', 0, 'adresse interne');
                $log($job, $why);
                continue;
            }
            $ch = make_handle($job, $ip, $timeout);
            curl_multi_add_handle($mh, $ch);
            $running[spl_object_id($ch)] = [$ch, $job];
        }
        do {
            $st = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 1.0);
            }
        } while ($active && $st === CURLM_OK);
        while ($info = curl_multi_info_read($mh)) {
            [$ch, $job] = $running[spl_object_id($info['handle'])];
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = $info['result'];
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            if ($code >= 300 && $code < 400 && $next !== '') {
                if ($job['hops'] + 1 >= MAX_HOPS) {
                    record_check($job, 'error', $code, 'trop de redirections');
                } else {
                    $job['cur'] = $next;
                    $job['hops']++;
                    $queue[] = $job;
                    continue;
                }
            } elseif ($code > 0 && ($errno === CURLE_OK || $errno === CURLE_WRITE_ERROR)) {
                record_check($job, classify($code), $code, '');
            } else {
                $state = $errno === CURLE_COULDNT_RESOLVE_HOST ? 'dns' : 'error';
                record_check($job, $state, 0, curl_strerror($errno) ?? 'erreur réseau');
            }
            $log($job, $code ? (string) $code : curl_strerror($errno));
        }
    }
    curl_multi_close($mh);
}
