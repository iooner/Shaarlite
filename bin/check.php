#!/usr/bin/env php
<?php
declare(strict_types=1);
// Contrôle des liens. Usage : php bin/check.php [--limit=300] [--recheck-days=30] [--concurrency=10] [--id=N] [-v]
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/lib.php';
require __DIR__ . '/../app/checker.php';
if (!is_installed()) {
    fwrite(STDERR, "Non installé : ouvrez le site dans un navigateur, ou lancez php bin/setup.php\n");
    exit(1);
}
cfg('title');
$o = getopt('v', ['limit::', 'recheck-days::', 'concurrency::', 'id::', 'allow-private']);
$limit = max(1, (int) ($o['limit'] ?? 300));
$days = max(1, (int) ($o['recheck-days'] ?? 30));
$conc = max(1, min(30, (int) ($o['concurrency'] ?? 10)));
$verbose = isset($o['v']);

$lock = fopen(data_dir() . '/check.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // une exécution est déjà en cours
}
$links = links_to_check($limit, $days, isset($o['id']) ? (int) $o['id'] : null);
$n = 0;
check_links($links, $conc, isset($o['allow-private']), function (array $job, string $res) use (&$n, $verbose) {
    $n++;
    if ($verbose) {
        echo str_pad($res, 28), ' ', $job['url'], "\n";
    }
});
$flagged = (int) q('SELECT COUNT(*) FROM links WHERE flagged=1')->fetchColumn();
echo date('c'), " : $n liens contrôlés, $flagged à vérifier au total\n";
