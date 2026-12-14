#!/usr/bin/env php
<?php
declare(strict_types=1);
// Installation ou réglages en ligne de commande (facultatif : le navigateur fait la même chose).
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/lib.php';
$c = is_installed() ? require data_dir() . '/config.php' : [];

function ask(string $label, string $default = ''): string
{
    echo $label . ($default !== '' ? " [$default]" : '') . ' : ';
    $v = trim((string) fgets(STDIN));
    return $v === '' ? $default : $v;
}
function ask_secret(string $label): string
{
    // Saisie visible : aucune commande système n'est lancée. Pour ne rien afficher, passez le mot de passe
    // par la variable d'environnement SHAARLITE_PASSWORD.
    echo $label . ' (la saisie reste visible à l\'écran) : ';
    return rtrim((string) fgets(STDIN), "\r\n");
}

$c['title'] = ask('Titre du site', $c['title'] ?? 'Mes liens');
if (!str_ends_with($c['title'], ' - Shaarli(te)') && !is_installed()) {
    $c['title'] .= ' - Shaarli(te)'; // même suffixe qu'à l'installation par le navigateur ; retirable ensuite
}
do {
    $c['base_url'] = rtrim(ask('Adresse du site (ex. https://liens.example.org)', $c['base_url'] ?? ''), '/');
} while (!preg_match('~^https?://[^/\s]+(/[^\s?#]*)?$~', $c['base_url']) && print("Adresse invalide.\n"));
do {
    $c['timezone'] = ask('Fuseau horaire', $c['timezone'] ?? 'Europe/Brussels');
} while (!in_array($c['timezone'], timezone_identifiers_list(), true) && print("Fuseau inconnu.\n"));
$c['username'] = ask('Identifiant', $c['username'] ?? 'admin');
while (true) {
    $p = getenv('SHAARLITE_PASSWORD') ?: ask_secret('Mot de passe (12 caractères min.' . (isset($c['password_hash']) ? ', vide = inchangé' : '') . ')');
    if ($p === '' && isset($c['password_hash'])) {
        break;
    }
    if (strlen($p) < 12) {
        echo "Trop court.\n";
        continue;
    }
    if (!getenv('SHAARLITE_PASSWORD') && $p !== ask_secret('Confirmez')) {
        echo "Les deux saisies diffèrent.\n";
        continue;
    }
    $c['password_hash'] = password_hash($p, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    break;
}
$c += ['db' => 'links-' . bin2hex(random_bytes(12)) . '.db', 'per_page' => 20, 'default_private' => 0, 'lang' => 'fr', 'auto_check' => 0];
if (!config_write($c)) {
    fwrite(STDERR, "Écriture impossible dans " . data_dir() . "\n");
    exit(1);
}
cfg('title');
db_init();
@chmod(data_dir() . '/' . $c['db'], 0600);
echo "Configuration écrite, base prête.\n";
