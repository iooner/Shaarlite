<?php

declare(strict_types=1);

// Contrôle des fichiers de langue. Compare chaque app/lang/<code>.json au français (référence).
// Erreurs (code de sortie non nul) : JSON invalide, « _name » manquant, valeur vide, clé inconnue.
// Une traduction INCOMPLÈTE (clés manquantes) n'est pas une erreur : les clés absentes retombent
// sur le français. Le nombre de clés manquantes est seulement signalé.
// Usage : php bin/lang.php        php bin/lang.php --missing <code>   (liste les clés manquantes)

$dir = __DIR__ . '/../app/lang';
$ref = $dir . '/fr.json';

if (!is_file($ref)) {
    fwrite(STDERR, "fr.json (référence) introuvable\n");
    exit(2);
}
$refData = json_decode((string) file_get_contents($ref), true);
if (!is_array($refData)) {
    fwrite(STDERR, "fr.json : JSON invalide\n");
    exit(2);
}
$refKeys = array_keys($refData);

// Mode « liste des clés manquantes » pour une langue, pratique pour compléter une traduction.
if (($argv[1] ?? '') === '--missing' && isset($argv[2])) {
    $f = $dir . '/' . preg_replace('/[^a-z_]/', '', (string) $argv[2]) . '.json';
    $data = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    $have = is_array($data) ? array_keys($data) : [];
    foreach (array_diff($refKeys, $have) as $k) {
        echo $k . "\t" . ($refData[$k] ?? '') . "\n";
    }
    exit(0);
}

$errors = 0;
$err = function (string $file, string $line) use (&$errors): void {
    echo $file . ' : ' . $line . "\n";
    $errors++;
};

foreach (glob($dir . '/*.json') ?: [] as $f) {
    $code = basename($f, '.json');
    $data = json_decode((string) file_get_contents($f), true);

    if ($code === 'fr') {
        foreach ($refData as $k => $v) {
            if (!is_string($v) || $v === '') {
                $err('fr.json', "valeur vide ou non texte : $k");
            }
        }
        if (!isset($refData['_name'])) {
            $err('fr.json', 'clé « _name » manquante');
        }
        continue;
    }

    if (!is_array($data)) {
        $err(basename($f), 'JSON invalide');
        continue;
    }
    if (!isset($data['_name']) || !is_string($data['_name']) || $data['_name'] === '') {
        $err(basename($f), 'clé « _name » manquante (nom affiché de la langue)');
    }
    foreach (array_diff(array_keys($data), $refKeys) as $extra) {
        $err(basename($f), "clé inconnue (absente de fr.json) : $extra");
    }
    foreach ($data as $k => $v) {
        if (!is_string($v) || $v === '') {
            $err(basename($f), "valeur vide ou non texte : $k");
        }
    }
    $missing = count(array_diff($refKeys, array_keys($data)));
    $done = count($refKeys) - $missing;
    $pct = (int) round(100 * $done / max(1, count($refKeys)));
    echo basename($f) . " : $done/" . count($refKeys) . " clés ($pct %)"
        . ($missing ? " — $missing manquante(s), repli sur le français (php bin/lang.php --missing $code)" : " — complète") . "\n";
}

if ($errors) {
    echo "\n$errors erreur(s).\n";
    exit(1);
}
echo "OK (" . count($refKeys) . " clés de référence).\n";
