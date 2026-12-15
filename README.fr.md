<p align="center"><img src="logo.svg" width="96" height="96" alt="Shaarlite"></p>

# Shaarlite

*[Read in English](README.md)*

Vos liens, chez vous, dans un seul dossier.

Shaarlite est un gestionnaire de favoris personnel et minimaliste. Vous déposez le dossier sur n'importe quel
hébergement PHP, vous ouvrez la page, et c'est installé : pas de serveur de base de données, pas de dépendance,
pas de ligne de commande.

Il reprend l'esprit et les adresses de [Shaarli](https://github.com/shaarli/Shaarli). Si vous en venez, vos
liens, vos tags et vos permaliens sont repris tels quels, et rien de ce qui est déjà référencé ne casse.

- **Simple** : un dossier à copier, une installation dans le navigateur.
- **Léger** : PHP et SQLite, des pages servies en quelques millisecondes.
- **Soigneux** : contrôle des liens morts, copies archive.org, vérification de sécurité à l'installation.
- **À vous** : vos données restent dans un fichier que vous pouvez sauvegarder ou emporter.

> L'interface est fournie en six langues — français, anglais, espagnol, italien, allemand et néerlandais — et d'autres peuvent être ajoutées (voir Traductions).

## Pourquoi repartir de zéro ?

Shaarlite est né d'un Shaarli installé en 2013, arrivé à plus de 5 000 liens. L'objectif était de le
moderniser sans perdre une seule adresse déjà connue des moteurs de recherche.

Réécrire plutôt que mettre à jour est un choix, pas une critique de Shaarli, qui fait bien plus que Shaarlite
ne fera jamais. L'idée était de ne garder que ce dont une collection de liens personnelle a besoin, et
d'obtenir quatre choses en échange :

- **Un code qui se lit d'une traite.** Environ 2 000 lignes de PHP simple : pas de framework, pas de moteur
  de gabarits, pas d'étape de compilation, rien à installer d'autre que le dossier.
- **Une vraie recherche sur des milliers de liens.** SQLite et son index plein texte, au lieu d'un gros
  fichier chargé à chaque requête.
- **Du soin pour les vieilles collections.** Au bout de dix ans, un lien sur cinq est mort. Contrôler les
  liens, les signaler et proposer leur copie archivée fait partie de l'outil, pas d'une extension.
- **Une installation à la portée de tous.** Un accès FTP suffit : installation, import, réglages et contrôle
  des liens se font dans le navigateur.

Ce que Shaarlite laisse volontairement de côté : les extensions, les thèmes, l'API REST, les miniatures,
la vue quotidienne et le mur d'images. Si vous en avez besoin, Shaarli est le bon outil.

## Origine et crédits

Shaarlite est librement inspiré de [Shaarli](https://github.com/shaarli/Shaarli), créé par
[Sébastien Sauvage](https://sebsauvage.net/) puis maintenu par
[ses contributeurs](https://github.com/shaarli/Shaarli/graphs/contributors). Il en reprend le principe,
la structure des adresses, le format des permaliens et le bookmarklet, pour pouvoir remplacer un Shaarli
existant sans rien casser. Le code, lui, est écrit de zéro.

## Installation

1. Envoyez le contenu de ce dossier sur votre hébergement (FTP ou gestionnaire de fichiers), à la racine
   du site ou dans un sous-dossier.
2. Ouvrez **tout de suite** l'adresse du site dans un navigateur (tant que ce n'est pas fait, le premier
   visiteur pourrait créer le compte) : la page d'installation demande un titre, un identifiant
   et un mot de passe.
3. Une vérification de sécurité contrôle la configuration du serveur.
4. L'étape suivante propose d'importer vos liens : depuis un Shaarli, depuis un export de favoris,
   ou de partir de zéro.

Aucun terminal, aucun réglage de domaine.

Prérequis : PHP 8.1 ou plus avec `pdo_sqlite` ; le dossier `data/` doit être accessible en écriture.
L'extension `curl` n'est nécessaire que pour le contrôle des liens et l'avis de mise à jour.

## Venir de Shaarli

Juste après l'installation (ou plus tard dans **Outils → Importer**), envoyez le fichier `data/datastore.php`
de votre Shaarli. Tout est repris : liens publics et privés, tags, dates, et surtout les permaliens, donc les
adresses déjà indexées restent valides.

Autres formats acceptés : le JSON de l'API Shaarli (mêmes garanties) et un export HTML de favoris
(« Netscape »), qui ne contient pas les permaliens : les liens reçoivent alors de nouvelles adresses.

L'import est relançable sans créer de doublon. Si le fichier dépasse la taille d'envoi autorisée par
l'hébergeur, déposez-le par FTP dans `data/import/` : il apparaîtra dans la page Outils.

Les anciens Shaarli enregistraient certains titres et adresses déjà échappés (`&amp;`, `&quot;`) :
ils sont remis au propre à l'import.

Pour remplacer un Shaarli en ligne : installez Shaarlite sur une adresse provisoire, cochez
« Site de test » dans les réglages (les moteurs de recherche l'ignorent), vérifiez, puis mettez-le
à la place de l'ancien et décochez l'option.

## Ce qui est conservé de Shaarli

- Permaliens `/shaare/<hash>` identiques ; l'ancien format `/?<hash>` est redirigé en 301.
- `?page=N`, `?searchtags=`, `?searchterm=`, `/feed/atom`, `/feed/rss`, `/tags/cloud`.
- Le bookmarklet existant (`/admin/shaare?post=…` et l'ancien `/?post=…`).
- En plus : `/sitemap.xml` et `/robots.txt`.

## Tags réservés

Tout tag qui commence par un point est **privé** : il n'apparaît qu'une fois connecté, jamais pour les visiteurs — ni sur les fiches, ni dans le nuage de tags, ni dans les flux, ni via un filtre. Pratique pour organiser votre collection sans l'exposer : `.a-lire`, `.perso`, un tag de langue ou d'état. Dans le formulaire d'ajout, ils s'affichent en pointillé. C'est la convention des tags privés de Shaarli.

## Apparence et options

Quelques réglages disponibles dans **Réglages**, une fois connecté :

- **Thème** : clair, sombre ou selon le système, changé via des pictogrammes dans l'en-tête.
- **Couleur d'accent** : une couleur à vous pour le thème clair et pour le thème sombre (Réglages → Apparence).
- **Ouvrir les liens dans un nouvel onglet** : le titre du lien et sa copie archive.org s'ouvrent dans un nouvel onglet.
- **Compteur de clics** : les clics sortants sont comptés par lien et affichés à l'administrateur seul ; activé par défaut, désactivable.

Dans les formulaires d'ajout et d'édition, le champ des tags affiche chaque tag sous forme de bulle supprimable.

## Traductions

L'interface est fournie en six langues : français, anglais, espagnol, italien, allemand et néerlandais. L'administrateur choisit la langue dans les réglages, et l'installateur suit celle du navigateur. Chaque langue est un fichier JSON dans `app/lang/` ; le français est la référence qui définit toutes les clés, et une clé absente retombe sur l'anglais, donc une traduction partielle reste utilisable. Ajouter une langue revient à copier `fr.json`, traduire les valeurs et ouvrir une pull request — elle apparaît alors seule dans les réglages. Voir `app/lang/README.md` ; `php bin/lang.php` contrôle un fichier et indique son taux de complétude.

## Mises à jour

Si vous le demandez (case cochée à l'installation, modifiable dans Réglages), Shaarlite regarde une fois par
jour si une nouvelle version a été publiée sur GitHub. Quand c'est le cas, un bandeau s'affiche pour
l'administrateur connecté, avec un lien vers les nouveautés. Rien n'est téléchargé ni installé automatiquement.

**Mise à jour en un clic.** Dans *Admin → Outils → Version*, le bouton installe la nouvelle version après vous avoir redemandé votre mot de passe. Avant de remplacer quoi que ce soit, le code actuel, la configuration et la base sont copiés dans `data/backup/` (les trois dernières sauvegardes sont gardées) ; le dossier de données n'est jamais modifié. L'archive est téléchargée en HTTPS depuis la release de ce dépôt uniquement, son empreinte SHA-256 est comparée à celle publiée par GitHub, et au moindre échec les fichiers d'origine sont remis en place. Il faut les extensions PHP `curl` et `zip`, et des fichiers modifiables par le serveur web. Ces sauvegardes se listent et se suppriment depuis *Outils → Sauvegardes*.

À la main : remplacez les fichiers par ceux de la nouvelle version, **sans toucher au dossier `data/`**.

## Docker

Pour lancer Shaarlite dans un conteneur : `docker compose up -d`, puis ouvrez `http://localhost:8080`. Les données (configuration et base) vivent dans le volume `shaarlite-data` et survivent aux reconstructions ; pour les garder dans un dossier du host, voir le commentaire dans `docker-compose.yml`. Sous Docker, on met à jour en reconstruisant l'image plutôt qu'avec la mise à jour en un clic. Les fichiers `Dockerfile`, `docker-compose.yml` et `.dockerignore` ne font pas partie d'une installation classique et sont exclus de l'archive de release.

## Contrôle des liens

Trois façons de le lancer, au choix :

- **Outils → « Vérifier 40 liens maintenant »**, à la main.
- **Réglages → contrôle en arrière-plan** : quelques liens sont vérifiés quand vous êtes connecté
  (au plus toutes les 10 minutes ; demande PHP-FPM).
- **Tâche cron** : `php /chemin/vers/bin/check.php --limit=300`, une fois par heure.

Les liens jamais vus passent d'abord ; ceux en échec sont revus chaque jour, les autres tous les 30 jours.
Un lien est marqué « à vérifier » après 3 échecs constatés sur 3 jours différents.
Rien n'est jamais supprimé automatiquement.

| État | Sens | Compte comme échec |
|---|---|---|
| ok | réponse 2xx | non (remet le compteur à zéro) |
| dead | 404 ou 410 | oui |
| dns | domaine introuvable | oui |
| error | 5xx, délai dépassé, TLS, boucle de redirections | oui |
| soft | redirigé vers la page d'accueil du site | oui |
| blocked | 401/403/429 : le site refuse les robots | non |
| skipped | adresse interne refusée (anti-SSRF) | non |

Connecté, le menu « À vérifier » liste les liens signalés avec trois actions : revérifier,
marquer OK (exclut le lien du contrôle), ou remplacer l'URL par la copie archive.org.

## Sécurité

Tout est dans le même dossier que le site, pour rester simple à installer. Les données sont protégées
sur trois niveaux :

1. `.htaccess` interdit `app/`, `data/` et `bin/` (Apache).
2. Le fichier de base porte un nom aléatoire (`links-….db`) : même sur un serveur qui ignore les
   `.htaccess`, il ne peut pas être téléchargé sans connaître ce nom. Le listage du dossier est bloqué.
3. La configuration et le code sont des fichiers PHP qui n'affichent rien s'ils sont appelés directement.

La connexion est limitée sur 15 minutes : 5 échecs par adresse (par réseau /64 en IPv6), et au-delà de
30 échecs au total la connexion se ferme aux navigateurs inconnus. Un navigateur depuis lequel vous vous êtes
déjà connecté reste admis : une attaque ne peut donc pas vous enfermer dehors. Les visiteurs ne reçoivent
jamais de session ni de cookie.

`bash tests/run.sh` lance environ 150 contrôles de non-régression et de sécurité (accès, liens privés, CSRF,
XSS, injection, sessions, limitation des connexions, fichiers jamais servis) sur une copie temporaire. Le
dossier `tests/` n'est pas utile sur le serveur et peut y être supprimé.

Juste après l'installation, une page **Vérification de sécurité** contrôle la configuration du serveur :
dossiers `data/`, `app/` et `bin/` inaccessibles depuis le web, dépôt `.git` non exposé, HTTPS actif,
droits des fichiers, nom de base aléatoire, affichage des erreurs PHP, version de PHP. Chaque point est
marqué OK, à améliorer ou à corriger, avec la marche à suivre. Elle reste accessible dans Outils.
Si l'hébergeur empêche le site de s'interroger lui-même, la page donne les liens à vérifier à la main.

**Sur nginx** (qui ignore les `.htaccess`), ajoutez à la configuration du site :

```
location ~ ^/(app|data|bin)/ { deny all; }
location / { try_files $uri /index.php$is_args$args; }
```

**Sortir les données du site** (facultatif) : déplacez `data/` ailleurs, puis créez à la racine un
fichier `data-path.php` contenant `<?php return '/chemin/absolu/vers/data';`

Par ailleurs :

- Mot de passe haché en Argon2id ; 5 essais par adresse IP et 30 au total par quart d'heure.
- Changer le mot de passe ferme toutes les autres sessions ouvertes.
- Écritures en POST uniquement, avec jeton CSRF et contrôle de l'en-tête `Origin`.
- Cookie de session `HttpOnly`, `Secure`, `SameSite=Lax` (Lax et non Strict, sinon le bookmarklet arrive
  déconnecté).
- CSP sans script ni style en ligne, requêtes préparées, sortie échappée, seules les URL `http(s)` sont acceptées.
- Les fichiers importés sont lus comme des données : un `datastore.php` n'est jamais exécuté,
  et ses objets sont désérialisés sans leurs classes.
- La page d'installation ne fonctionne que tant qu'aucune configuration n'existe.

Sauvegarde : copiez le dossier `data/`.

## Essai en local

Dans un terminal, placez-vous dans le dossier qui contient `index.php`, puis :

```
php -S localhost:8000 index.php
```

Ouvrez `http://localhost:8000` : l'installation se fait dans le navigateur. L'argument `index.php`
sert de routeur et remplace les règles `.htaccess`, ignorées par le serveur intégré de PHP.

Pour que la vérification de sécurité puisse se tester elle-même en local, lancez le serveur avec plusieurs
processus :

```
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 index.php
```

## Ligne de commande (facultatif)

- `php bin/setup.php` : installer ou modifier les réglages.
- `php bin/import.php fichier` : importer un `datastore.php`, un JSON ou un export HTML.
- `php bin/check.php --limit=300 [-v]` : contrôler des liens.

## Fichiers

- `index.php` (routeur), `style.css`, `site.js`, `.htaccess`
- `app/` : `lib.php` (base, session, sécurité), `views.php` (HTML, flux), `admin.php` (installation, outils,
  réglages, vérification de sécurité, avis de mise à jour), `import.php`, `checker.php`
- `bin/` : scripts en ligne de commande
- `data/` : `config.php`, `links-….db`, `sessions/`, `import/` (créés à l'installation)

## Licence

Licence zlib, la même que Shaarli : voir le fichier `LICENSE`.
