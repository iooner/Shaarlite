#!/usr/bin/env php
<?php
declare(strict_types=1);
// Import en ligne de commande (facultatif : la page Outils fait la même chose).
// Usage : php bin/import.php fichier   — datastore.php de Shaarli, JSON de l'API Shaarli ou export HTML
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/lib.php';
require __DIR__ . '/../app/import.php';
if (!is_installed()) {
    fwrite(STDERR, "Non installé : ouvrez le site dans un navigateur, ou lancez php bin/setup.php\n");
    exit(1);
}
cfg('title');
$file = $argv[1] ?? '';
if (!is_file($file)) {
    fwrite(STDERR, "Usage : php bin/import.php fichier (datastore.php, JSON de l'API Shaarli ou export HTML)\n");
    exit(1);
}
$r = parse_import((string) file_get_contents($file));
if (isset($r['error']) || !$r['items']) {
    fwrite(STDERR, 'Import impossible : ' . ($r['error'] ?? 'aucun lien trouvé') . "\n");
    exit(1);
}
$st = import_links($r['items']);
$red = !empty($r['redirects']) ? import_tag_redirects($r['redirects']) : 0;
echo "Format {$r['format']} : {$st['added']} ajoutés, {$st['updated']} mis à jour, {$st['skipped']} ignorés, $red redirections de tags. Total en base : "
    . q('SELECT COUNT(*) FROM links')->fetchColumn() . "\n";
