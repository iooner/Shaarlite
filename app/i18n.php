<?php

declare(strict_types=1);

// Internationalisation. Chaque langue est un fichier app/lang/<code>.json de paires « clé → texte ».
// Le français (fr.json) est la référence : toute clé absente d'une traduction y retombe, donc une
// traduction partielle reste utilisable. Déposer un fichier suffit à ajouter une langue.

function lang_dir(): string
{
    return __DIR__ . '/lang';
}

// Langue active : réglage global fixé par l'administrateur, français par défaut.
// Avant l'installation (aucun réglage), on suit la langue du navigateur parmi celles disponibles.
function lang_code(): string
{
    $c = (string) cfg('lang', '');
    if ($c === '') {
        return (function_exists('is_installed') && is_installed()) ? 'en' : lang_from_accept();
    }
    return preg_match('/^[a-z]{2}(_[a-z]{2})?$/', $c) ? $c : 'en';
}

// Meilleure langue disponible d'après l'en-tête Accept-Language du navigateur.
function lang_from_accept(): string
{
    $avail = lang_available();
    foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = str_replace('-', '_', strtolower(trim(explode(';', $part)[0])));
        if (isset($avail[$code])) {
            return $code;
        }
        $base = substr($code, 0, 2);
        if (isset($avail[$base])) {
            return $base;
        }
    }
    return 'en';
}

function lang_strings(string $code): array
{
    static $cache = [];
    if (array_key_exists($code, $cache)) {
        return $cache[$code];
    }
    $file = lang_dir() . '/' . $code . '.json';
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return $cache[$code] = is_array($data) ? $data : [];
}

// Traduit une clé dans la langue active, avec repli sur le français puis sur la clé elle-même.
// Les variables {nom} sont remplacées par $vars['nom'].
function t(string $key, array $vars = []): string
{
    static $cur = null;
    if ($cur === null) {
        $en = lang_strings('en');
        $code = lang_code();
        // langue active, puis repli anglais, puis français, puis la clé elle-même
        $cur = ($code === 'en' ? $en : lang_strings($code) + $en) + lang_strings('fr');
    }
    $s = $cur[$key] ?? $key;
    if ($vars) {
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
    }
    return $s;
}

// Langues disponibles : code => nom affiché (clé « _name » du fichier). Le français est toujours présent.
function lang_available(): array
{
    $out = [];
    foreach (glob(lang_dir() . '/*.json') ?: [] as $f) {
        $code = basename($f, '.json');
        if (!preg_match('/^[a-z]{2}(_[a-z]{2})?$/', $code)) {
            continue;
        }
        $data = json_decode((string) file_get_contents($f), true);
        if (is_array($data)) {
            $out[$code] = is_string($data['_name'] ?? null) ? $data['_name'] : $code;
        }
    }
    if (!isset($out['fr'])) {
        $out = ['fr' => 'Français'] + $out;
    }
    asort($out);
    return $out;
}
