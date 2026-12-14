#!/usr/bin/env bash
# Tests de non-régression et de sécurité de Shaarlite.
# Usage : bash tests/run.sh      (demande php >= 8.1 avec pdo_sqlite, et curl)
# Le script copie le projet dans un dossier temporaire, l'installe, l'attaque, puis nettoie. Rien n'est modifié ici.
set -u
SRC="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"; PORT="${PORT:-8765}"; B="http://localhost:$PORT"; J="$TMP/admin.jar"; PASS='un-mot-de-passe-de-test'
ok=0; ko=0
cleanup() { [ -n "${PID:-}" ] && kill "$PID" 2>/dev/null; rm -rf "$TMP"; }
trap cleanup EXIT
t() { # t "intitulé" attendu obtenu
    if [ "$2" = "$3" ]; then ok=$((ok+1)); else ko=$((ko+1)); echo "ÉCHEC  $1 : attendu « $2 », obtenu « $3 »"; fi
}
has() { # has "intitulé" motif texte   |   hasnt : le motif doit être absent
    if printf '%s' "$3" | grep -q -- "$2"; then ok=$((ok+1)); else ko=$((ko+1)); echo "ÉCHEC  $1 : « $2 » introuvable"; fi
}
hasnt() {
    if printf '%s' "$3" | grep -q -- "$2"; then ko=$((ko+1)); echo "ÉCHEC  $1 : « $2 » présent"; else ok=$((ok+1)); fi
}
anon() { curl -s --noproxy '*' "$@"; }
adm() { curl -s --noproxy '*' -b "$J" -c "$J" "$@"; }
code() { "$@" -o /dev/null -w '%{http_code}'; }
tok() { grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
sessions() { ls "$TMP/site/data/sessions" 2>/dev/null | grep -c '^sess_'; }
sql() { (cd "$TMP/site" && php -r 'require "app/lib.php"; cfg("title"); $r=q($argv[1])->fetchColumn(); echo $r===false?"":$r;' "$1"); }

mkdir "$TMP/site" && cp -R "$SRC"/. "$TMP/site"/ && cd "$TMP/site" || exit 1
rm -rf .git data/config.php data/*.db* data/sessions data/import data-path.php
PHP_CLI_SERVER_WORKERS=3 php -S "localhost:$PORT" index.php >"$TMP/server.log" 2>&1 & PID=$!
for i in 1 2 3 4 5 6 7 8 9 10; do anon -o /dev/null "$B/" && break; sleep 0.3; done

# ---------- avant l'installation ----------
t "tout renvoie vers /install" 302 "$(code anon "$B/")"
H="$(anon -D- -o /dev/null "$B/install")"
has "install : script-src autorisé (thème)" "script-src 'self'" "$H"
t "install : mot de passe trop court refusé" 0 "$(anon -o /dev/null -d 'title=T&username=moi&password=court&password2=court&base_url='"$B"'&timezone=UTC' "$B/install"; [ -f data/config.php ] && echo 1 || echo 0)"
adm -o /dev/null -d "title=Test&username=moi&password=$PASS&password2=$PASS&base_url=$B&timezone=Europe/Brussels" "$B/install"
t "installation faite" 1 "$([ -f data/config.php ] && echo 1 || echo 0)"
t "config.php en 600" 600 "$(stat -c %a data/config.php 2>/dev/null || stat -f %Lp data/config.php)"
t "seconde installation refusée" 403 "$(code anon -d "title=X&username=pirate&password=$PASS&password2=$PASS&base_url=$B&timezone=UTC" "$B/install")"
has "identifiant inchangé après tentative" "'moi'" "$(cat data/config.php)"

# ---------- contenu ----------
T="$(adm "$B/admin/tools" | tok)"
add() { adm -o /dev/null -w '%{http_code}' -d "csrf=$T" --data-urlencode "url=$1" --data-urlencode "title=$2" --data-urlencode "description=${4:-}" -d "tags=$3" ${5:+-d private=1} "$B/admin/shaare"; }
t "ajout d'un lien public" 303 "$(add 'https://example.org/public' 'Lien public' 'alpha beta')"
t "ajout d'un lien privé" 303 "$(add 'https://example.org/secret' 'TITRESECRET' 'tagsecret' 'DESCSECRETE' 1)"
t "URL avec apostrophe acceptée" 303 "$(add "https://fr.wikipedia.org/wiki/L'Étranger" 'Apostrophe' 'livre')"
add 'https://example.org/a b' 'Espace' '' >/dev/null
t "URL avec espace : encodée" 1 "$(sql "SELECT COUNT(*) FROM links WHERE url='https://example.org/a%20b'")"
t "javascript: refusé" 422 "$(add 'javascript:alert(1)' 'x' '')"
t "data: refusé" 422 "$(add 'data:text/html,<script>alert(1)</script>' 'x' '')"
t "URL avec chevrons refusée" 422 "$(add 'https://example.org/<script>' 'x' '')"
add 'https://example.org/xss' '<script>alert(1)</script><img src=x onerror=alert(2)>' 'x"onmouseover=alert(3)' '<script>alert(4)</script> "><svg onload=alert(5)> https://ok.example/?a=1&b=2' >/dev/null
PRIV="$(sql "SELECT shorturl FROM links WHERE private=1 LIMIT 1")"; PUB="$(sql "SELECT shorturl FROM links WHERE title='Lien public'")"

# ---------- confidentialité des liens privés ----------
for p in / "/?searchterm=TITRESECRET" "/?searchterm=DESCSECRETE" "/?searchtags=tagsecret" "/?visibility=private" "/?notes=1&visibility=private" "/?check=unchecked" "/?flagged=1" /tags/cloud /feed/atom /feed/rss "/feed/atom?nb=all" "/feed/rss?searchterm=TITRESECRET" /sitemap.xml; do
    R="$(anon "$B$p")"
    # (le mot cherché est réaffiché dans la page : on vérifie donc l'adresse, le permalien et le compte de résultats)
    hasnt "privé invisible sur $p" 'example.org/secret\|shaare/'"$PRIV"'\|>TITRESECRET<\|>DESCSECRETE<' "$R"
    case "$p" in
        '/?search'*) has "recherche d'un privé : 0 résultat sur $p" '0 résultat' "$R";;
        /feed/*search*) hasnt "flux filtré sur un privé : vide ($p)" '<entry>\|<item>' "$R";;
        /tags/cloud) hasnt "tag privé absent du nuage" 'tagsecret' "$R";;
    esac
done
t "permalien privé : 404 pour un visiteur" 404 "$(code anon "$B/shaare/$PRIV")"
t "ancien permalien privé /?hash : 404 au bout" 404 "$(code anon -L "$B/?$PRIV")"
t "permalien privé : 200 pour l'admin" 200 "$(code adm "$B/shaare/$PRIV")"
t "permalien public : 200" 200 "$(code anon "$B/shaare/$PUB")"
t "ancien permalien /?hash : 301" 301 "$(code anon "$B/?$PUB")"

# ---------- pages d'administration fermées aux visiteurs ----------
for p in /admin/tools /admin/settings /admin/security /admin/welcome /admin/shaare /admin/shaare/1 /admin/export "/admin/export?format=json"; do
    t "GET $p sans session : redirigé vers la connexion" 303 "$(code anon "$B$p")"
done
AT="$(anon "$B/login" | tok)"
for p in /admin/shaare /admin/shaare/delete /admin/check /admin/import /admin/settings /admin/check/run /admin/update/check; do
    t "POST $p sans session (jeton visiteur valide)" 303 "$(code anon -d "csrf=$AT&id=1&confirm=1&do=ignore&title=x&url=https://evil.example/" "$B$p")"
done
t "aucun lien créé ni supprimé par un visiteur" 5 "$(sql 'SELECT COUNT(*) FROM links')"

# ---------- CSRF et origine ----------
t "POST sans jeton" 403 "$(code adm -d 'title=x' "$B/admin/shaare")"
t "POST avec faux jeton" 403 "$(code adm -d 'csrf=0000&title=x' "$B/admin/shaare")"
t "admin : jeton visiteur refusé" 403 "$(code adm -d "csrf=$AT&title=x" "$B/admin/shaare")"
t "origine étrangère refusée" 403 "$(code adm -H 'Origin: https://evil.example' -d "csrf=$T&title=x" "$B/admin/shaare")"
t "jeton visiteur falsifié" 403 "$(code anon -d "csrf=$(date +%s).$(printf '0%.0s' $(seq 64))&login=moi&password=x" "$B/login")"
t "jeton visiteur périmé" 403 "$(code anon -d "csrf=1000000000.$(printf 'a%.0s' $(seq 64))&login=moi&password=x" "$B/login")"
t "suppression sans confirmation" 400 "$(code adm -d "csrf=$T&id=1" "$B/admin/shaare/delete")"
t "méthode PUT refusée" 405 "$(code anon -X PUT "$B/")"

# ---------- XSS ----------
R="$(anon "$B/")$(anon "$B/?searchterm=%3Cscript%3Ealert(9)%3C/script%3E")$(anon "$B/?searchtags=%22%3E%3Cscript%3E")$(anon "$B/login?r=%22%3E%3Cscript%3Ealert(8)%3C/script%3E")$(anon "$B/tags/cloud")"
hasnt "aucune balise script injectée" '<script>alert\|<img src=x\|<svg onload' "$R"
hasnt "aucun attribut injecté" '"onmouseover=\|" onerror=' "$R"
has "lien dans la description : esperluette échappée" 'href="https://ok.example/?a=1&amp;b=2"' "$R"
F="$(anon "$B/feed/atom")"
t "flux Atom bien formé" 0 "$(printf '%s' "$F" | php -r '$d=new DOMDocument; echo @$d->loadXML(stream_get_contents(STDIN))?0:1;')"
t "flux RSS bien formé" 0 "$(anon "$B/feed/rss" | php -r '$d=new DOMDocument; echo @$d->loadXML(stream_get_contents(STDIN))?0:1;')"
t "sitemap bien formé" 0 "$(anon "$B/sitemap.xml" | php -r '$d=new DOMDocument; echo @$d->loadXML(stream_get_contents(STDIN))?0:1;')"

# ---------- en-têtes ----------
H="$(anon -D- -o /dev/null "$B/")"
has "CSP stricte" "default-src 'none'" "$H"; hasnt "CSP sans unsafe-inline" "unsafe-inline" "$H"
has "X-Frame-Options" "X-Frame-Options: DENY" "$H"; has "nosniff" "X-Content-Type-Options: nosniff" "$H"
has "Referrer-Policy" "Referrer-Policy: no-referrer" "$H"; hasnt "pas de cookie pour un visiteur" "Set-Cookie" "$H"
has "pages admin non mises en cache" "no-store" "$(adm -D- -o /dev/null "$B/admin/tools")"
E1="$(printf '%s' "$H" | grep -i '^etag:' | cut -d' ' -f2 | tr -d '\r')"
t "ETag : 304 si inchangé" 304 "$(code anon -H "If-None-Match: $E1" "$B/")"
has "adresse du CSS liée au contenu du fichier" 'style.css?v=[0-9.]*-[0-9a-f]\{6,\}' "$(anon "$B/")"

# ---------- fichiers jamais servis ----------
for p in /data/config.php /data/ /app/lib.php /bin/setup.php /tests/run.sh /README.md /LICENSE /.gitignore /.htaccess /.git/config /data-path.php "/data/$(ls data | grep '\.db$' | head -1)"; do
    R="$(anon -w '\n%{http_code}' "$B$p")"
    t "$p : 404" 404 "$(printf '%s' "$R" | tail -1)"; hasnt "$p : aucun contenu sensible" 'password_hash\|SQLite format\|declare(strict' "$R"
done
has ".htaccess : dossiers bloqués" 'app|data|bin|tests' "$(cat .htaccess)"; has ".htaccess : fichiers cachés bloqués" 'well-known' "$(cat .htaccess)"

# ---------- redirections ----------
for r in '//evil.example' 'https://evil.example' '/\evil.example' '%2F%2Fevil.example'; do
    L="$(adm -D- -o /dev/null "$B/login?r=$r" | grep -i '^location:' | tr -d '\r')"
    hasnt "pas de redirection ouverte ($r)" 'evil' "$L"
done

# ---------- robustesse ----------
for p in '/?check[]=x' '/?searchterm[]=x' '/?searchtags[]=x' '/?page[]=2' '/?visibility[]=private' '/?do[]=rss' '/feed/atom?nb[]=1' '/?page=999999999999999999999' '/?searchterm=%22%20OR%20NEAR(%20*' "/?searchterm=%27%3B%20DROP%20TABLE%20links%3B--" '/?searchtags=%00' '/shaare/..%2F..%2Fdata%2Fconfig.php' '/admin/shaare?post[]=x'; do
    c="$(code adm -g "$B$p")"; [ "$c" = 500 ] && { ko=$((ko+1)); echo "ÉCHEC  erreur 500 sur $p"; } || ok=$((ok+1))
done
t "table links intacte après tentatives d'injection" 5 "$(sql 'SELECT COUNT(*) FROM links')"
t "import : fichier PHP exécutable refusé" 5 "$(printf '<?php system("id"); /* x */ ?>' > "$TMP/evil.php"; adm -o /dev/null -F "csrf=$T" -F "file=@$TMP/evil.php" "$B/admin/import"; sql 'SELECT COUNT(*) FROM links')"
t "import : objet sérialisé piégé sans effet" 5 "$(php -r 'echo "<?php /* ".base64_encode(gzdeflate(serialize(new ArrayObject([1]))))." */ ?>";' > "$TMP/obj.php"; adm -o /dev/null -F "csrf=$T" -F "file=@$TMP/obj.php" "$B/admin/import"; sql 'SELECT COUNT(*) FROM links')"
t "import : chemin hors de data/import ignoré" 5 "$(adm -o /dev/null -d "csrf=$T" --data-urlencode 'server_file=../config.php' "$B/admin/import"; sql 'SELECT COUNT(*) FROM links')"

# ---------- sessions ----------
N0="$(sessions)"
for i in 1 2 3 4 5 6 7 8 9 10; do anon -o /dev/null "$B/login"; anon -o /dev/null -b 'sid=AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' "$B/"; anon -o /dev/null -b 'sid=../../config' "$B/admin/tools"; done
t "aucun fichier de session créé par des visiteurs" "$N0" "$(sessions)"
t "cookie de session inventé : pas admin" 303 "$(code anon -b 'sid=AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' "$B/admin/tools")"
has "cookie de session HttpOnly et SameSite" 'HttpOnly; SameSite=Lax' "$(grep -c . "$J" >/dev/null; anon -D- -o /dev/null -d "csrf=$(anon "$B/login" | tok)&login=moi&password=$PASS" "$B/login")"

# ---------- connexion ----------
login() { anon -o /dev/null -w '%{http_code}' ${3:+-b "$3" -c "$3"} -d "csrf=$(anon "$B/login" | tok)&login=$1" --data-urlencode "password=$2" "$B/login"; }
sql "DELETE FROM login_fail" >/dev/null
t "mauvais mot de passe" 401 "$(login moi faux)"
t "mauvais identifiant" 401 "$(login admin "$PASS")"
for i in 1 2 3; do login moi faux >/dev/null; done
t "6e tentative de la même adresse : bloquée" 429 "$(login moi faux)"
t "adresse bloquée : même le bon mot de passe attend" 429 "$(login moi "$PASS")"
sql "DELETE FROM login_fail" >/dev/null
D="$TMP/dev.jar"; t "connexion réussie" 303 "$(login moi "$PASS" "$D")"
has "navigateur mémorisé après connexion" 'dev' "$(cat "$D")"
(cd "$TMP/site" && php -r 'require "app/lib.php"; cfg("title"); for($i=0;$i<40;$i++) q("INSERT INTO login_fail(ip,ts) VALUES(?,?)",["203.0.113.".$i,time()]);')
t "attaque en cours : navigateur inconnu refusé" 429 "$(login moi "$PASS")"
grep -v 'sid' "$D" > "$TMP/dev-only.jar"
t "attaque en cours : le propriétaire entre quand même" 303 "$(login moi "$PASS" "$TMP/dev-only.jar")"
t "cookie de navigateur inventé : refusé" 429 "$(anon -o /dev/null -w '%{http_code}' -b "dev=$(printf 'a%.0s' $(seq 64))" -d "csrf=$(anon "$B/login" | tok)&login=moi&password=$PASS" "$B/login")"
sql "DELETE FROM login_fail" >/dev/null

# ---------- mot de passe ----------
S="$(adm "$B/admin/settings" | tok)"
set_pw() { adm -d "csrf=$S&title=Test&base_url=$B&timezone=Europe/Brussels&per_page=20&username=moi" --data-urlencode "current=$1" --data-urlencode "password=$2" --data-urlencode "password2=$2" "$B/admin/settings"; }
has "changement refusé sans le mot de passe actuel" 'actuel incorrect' "$(set_pw faux 'nouveau-mot-de-passe-1')"
has "changement refusé si trop court" 'au moins 12' "$(set_pw "$PASS" court)"
has "changement accepté" 'enregistr' "$(set_pw "$PASS" 'nouveau-mot-de-passe-1')"
t "autre session fermée après changement" 303 "$(code anon -b "$D" "$B/admin/tools")"
t "ancien mot de passe refusé" 401 "$(login moi "$PASS")"
t "nouveau mot de passe accepté" 303 "$(login moi 'nouveau-mot-de-passe-1')"
has "adresse du site : caractères dangereux refusés" 'invalide' "$(adm -d "csrf=$(adm "$B/admin/settings" | tok)&title=T&timezone=UTC&per_page=20" --data-urlencode "base_url=$B/x');alert(1);//" "$B/admin/settings")"

# ---------- déconnexion ----------
t "déconnexion" 303 "$(code adm -d "csrf=$(adm "$B/admin/tools" | tok)" "$B/admin/logout")"
t "session détruite" 303 "$(code adm "$B/admin/tools")"

# ---------- tags renommés : les anciennes adresses redirigent ----------
(cd "$TMP/site" && php -r 'require "app/lib.php"; cfg("title"); foreach([["pi","alpha"],["vieux","intermediaire"],["intermediaire","beta"],["boucle1","boucle2"],["boucle2","boucle1"],["beta","autre"],["Élec","alpha beta"]] as [$o,$n]) q("INSERT OR REPLACE INTO tag_redirect(old,new) VALUES(?,?)",[$o,$n]);')
loc() { anon -D- -o /dev/null "$B$1" | grep -i '^location:' | cut -d' ' -f2 | tr -d '\r'; }
t "ancien tag : 301" 301 "$(code anon "$B/?searchtags=pi")"
t "ancien tag : vers le nouveau" "/?searchtags=alpha" "$(loc '/?searchtags=pi')"
t "renommages en chaîne" "/?searchtags=beta" "$(loc '/?searchtags=vieux')"
t "tag encore utilisé : jamais redirigé" 200 "$(code anon "$B/?searchtags=beta")"
t "casse différente : adresse de référence" "/?searchtags=alpha" "$(loc '/?searchtags=ALPHA')"
t "plusieurs tags, recherche conservée" "/?searchtags=alpha%20beta&searchterm=x" "$(loc '/?searchtags=pi+beta&searchterm=x')"
t "un tag vers deux, sans doublon" "/?searchtags=alpha%20beta" "$(loc '/?searchtags=%C3%89lec+alpha')"
t "flux : ancien tag redirigé" "/feed/atom?searchtags=alpha" "$(loc '/feed/atom?searchtags=pi')"
t "ancienne adresse /add-tag : suit jusqu'au bout" 200 "$(code anon -L "$B/add-tag/pi")"
t "redirections en boucle : pas de blocage" 200 "$(code anon -L --max-redirs 5 "$B/?searchtags=boucle1")"
t "tag inconnu : page normale" 200 "$(code anon "$B/?searchtags=inconnu")"
t "ancien tag : rien d'un lien privé" 0 "$(anon -L "$B/?searchtags=pi" | grep -c 'TITRESECRET')"

# ---------- renommer et fusionner un tag ----------
t "page des tags fermée aux visiteurs" 303 "$(code anon "$B/admin/tags")"
t "renommage par un visiteur sans effet" 303 "$(code anon -d "csrf=$(anon "$B/login" | tok)&old=alpha&new=pirate" "$B/admin/tags")"
adm -o /dev/null -d "csrf=$(anon "$B/login" | tok)&login=moi" --data-urlencode 'password=nouveau-mot-de-passe-1' "$B/login"
G="$(adm "$B/admin/tags" | tok)"; ren() { adm -d "csrf=$G" --data-urlencode "old=$1" --data-urlencode "new=$2" ${3:+-d do=$3} "$B/admin/tags"; }
has "renommer : message" 'renommé en « gamma »' "$(ren alpha gamma)"
t "renommer : le lien porte le nouveau tag" "gamma beta" "$(sql "SELECT tags FROM links WHERE title='Lien public'")"
t "renommer : index des tags à jour" 0 "$(sql "SELECT COUNT(*) FROM tags WHERE tag='alpha'")"
t "renommer : l'ancienne adresse redirige" "/?searchtags=gamma" "$(loc '/?searchtags=alpha')"
t "renommer : une redirection plus ancienne suit" "/?searchtags=gamma" "$(loc '/?searchtags=pi')"
t "renommer : la recherche trouve le nouveau tag" 1 "$(anon "$B/?searchterm=gamma" | grep -c 'Lien public')"
has "fusionner : message" 'fusionné avec « beta »' "$(ren gamma beta)"
t "fusionner : pas de doublon sur le lien" "beta" "$(sql "SELECT tags FROM links WHERE title='Lien public'")"
t "fusionner : chaîne alpha vers beta" "/?searchtags=beta" "$(loc '/?searchtags=alpha')"
has "changer seulement la casse" 'renommé en « Beta »' "$(ren beta Beta)"
t "casse : adresse de référence" "/?searchtags=Beta" "$(loc '/?searchtags=beta')"
has "tag inexistant refusé" 'existe pas' "$(ren nexistepas x)"
has "nouveau nom à plusieurs mots refusé" 'un seul tag' "$(ren Beta 'a b')"
has "nom identique refusé" 'identique' "$(ren Beta Beta)"
hasnt "nom de tag affiché sans injection" '<script>alert' "$(ren '<script>alert(1)</script>' x)"
ren Beta "x'\";DROP TABLE tags;--" >/dev/null; t "injection SQL sans effet" 1 "$(sql "SELECT COUNT(*) FROM tags WHERE link_id=(SELECT id FROM links WHERE title='Lien public')")"
has "retirer une redirection" 'retirée' "$(ren alpha '' forget)"
t "redirection retirée : plus de 301" 200 "$(code anon "$B/?searchtags=alpha")"
t "tag privé : renommage sans fuite" 0 "$(ren tagsecret secretbis >/dev/null; anon -L "$B/?searchtags=tagsecret" | grep -c 'TITRESECRET')"
t "renommer sans jeton" 403 "$(code adm -d 'old=livre&new=x' "$B/admin/tags")"

# ---------- flux : mêmes adresses et mêmes identifiants que Shaarli ----------
t "/feed/atom répond" 200 "$(code anon "$B/feed/atom")"; t "/feed/rss répond" 200 "$(code anon "$B/feed/rss")"
has "flux Atom : type de contenu" 'application/atom+xml' "$(anon -D- -o /dev/null "$B/feed/atom")"
has "flux RSS : type de contenu" 'application/rss+xml' "$(anon -D- -o /dev/null "$B/feed/rss")"
FP="$(sql "SELECT shorturl FROM links WHERE url='https://example.org/a%20b'")"
has "Atom : identifiant d'entrée = permalien" "<id>$B/shaare/$FP</id>" "$(anon "$B/feed/atom")"
has "RSS : guid = permalien" "<guid isPermaLink=\"true\">$B/shaare/$FP</guid>" "$(anon "$B/feed/rss")"
has "Atom : le lien pointe vers la page" '<link href="https://example.org/a%20b"/>' "$(anon "$B/feed/atom")"
has "Atom ?permalinks : le lien pointe vers le permalien" "<link href=\"$B/shaare/$FP\"/>" "$(anon "$B/feed/atom?permalinks")"
t "ancien /?do=atom" "/feed/atom" "$(loc '/?do=atom')"; t "ancien /?do=rss" "/feed/rss" "$(loc '/?do=rss')"
t "ancien /?do=rss avec filtres" "/feed/rss?searchtags=livre&nb=all" "$(loc '/?do=rss&searchtags=livre&nb=all')"
t "ancien /?do=atom&permalinks" "/feed/atom?permalinks" "$(loc '/?do=atom&permalinks')"
t "ancien /daily-rss" "/feed/rss" "$(loc '/daily-rss')"; t "ancien /?do=dailyrss" "/feed/rss" "$(loc '/?do=dailyrss')"
t "flux filtré par tag" 1 "$(anon "$B/feed/atom?searchtags=livre" | grep -c '<entry>')"
t "flux limité par nb" 1 "$(anon "$B/feed/rss?nb=1" | grep -c '<item>')"

# ---------- autres adresses de Shaarli ----------
for pair in '/?do=daily|/' '/?do=picwall|/' '/daily|/' '/picture-wall|/' '/tags/list|/tags/cloud' '/?do=taglist|/tags/cloud' '/?do=tagcloud|/tags/cloud' \
            '/remove-tag/x|/' '/links-per-page?nb=50|/' '/untagged-only|/' '/?linksperpage=100|/' '/?linksperpage=100&searchtags=livre|/?searchtags=livre' \
            '/?do=opensearch|/open-search' '/?do=login|/login' '/?do=tools|/admin/tools' '/?do=addlink|/admin/shaare' '/add-tag/livre|/?searchtags=livre'; do
    t "ancienne adresse ${pair%%|*}" "${pair##*|}" "$(loc "${pair%%|*}")"
done
t "/open-search : description valide" 0 "$(anon "$B/open-search" | php -r '$d=new DOMDocument; echo @$d->loadXML(stream_get_contents(STDIN))?0:1;')"
has "/open-search : modèle de recherche" 'searchterm={searchTerms}' "$(anon "$B/open-search")"
t "/tags/cloud répond" 200 "$(code anon "$B/tags/cloud")"

# ---------- suppression depuis la liste ----------
adm -o /dev/null -d "csrf=$G" --data-urlencode 'url=https://example.org/a-supprimer' -d 'title=Jetable&tags=jetable' "$B/admin/shaare"
DI="$(sql "SELECT id FROM links WHERE title='Jetable'")"
has "bouton supprimer à côté d'éditer" 'Confirmer ?' "$(adm "$B/?searchtags=jetable")"
hasnt "pas de bouton supprimer pour un visiteur" 'Confirmer ?\|class="del"' "$(anon "$B/")"
t "suppression par un visiteur refusée" 1 "$(anon -o /dev/null -d "csrf=$(anon "$B/login" | tok)&id=$DI&confirm=1" "$B/admin/shaare/delete"; sql "SELECT COUNT(*) FROM links WHERE id=$DI")"
t "suppression sans jeton refusée" 403 "$(code adm -d "id=$DI&confirm=1" "$B/admin/shaare/delete")"
t "suppression : retour à la liste d'origine" "/?searchtags=livre&page=1" "$(adm -D- -o /dev/null -d "csrf=$G&id=$DI&confirm=1" --data-urlencode 'back=/?searchtags=livre&page=1' "$B/admin/shaare/delete" | grep -i '^location:' | cut -d' ' -f2 | tr -d '\r')"
t "lien supprimé" 0 "$(sql "SELECT COUNT(*) FROM links WHERE id=$DI")"
t "tags du lien supprimés" 0 "$(sql "SELECT COUNT(*) FROM tags WHERE tag='jetable'")"
hasnt "retour après suppression : pas de redirection externe" 'evil' "$(adm -D- -o /dev/null -d "csrf=$G&id=999999&confirm=1" --data-urlencode 'back=//evil.example' "$B/admin/shaare/delete" | grep -i '^location:')"

# ---------- pictogramme des liens complétés par une IA ----------
adm -o /dev/null -d "csrf=$G" --data-urlencode 'url=https://example.org/revu' -d 'title=Revu&tags=.ia-review+capteur+.lang-en+.a-verifier' "$B/admin/shaare"
R="$(anon "$B/?searchtags=capteur")"
hasnt "tag marqueur absent de la liste des tags" '>ia-review<' "$R"
has "le pictogramme mène aux liens revus" 'class="aimark" href="/?searchtags=.ia-review"' "$(adm "$B/?searchtags=capteur")"
hasnt "pas de pictogramme sur un lien ordinaire" 'aimark' "$(anon "$B/?searchtags=livre")"
t "visiteur : filtre sur un tag réservé sans résultat" 0 "$(anon "$B/?searchtags=.ia-review" | grep -c '<article')"
t "visiteur : flux filtré sur un tag réservé vide" 0 "$(anon "$B/feed/atom?searchtags=.lang-en" | grep -c '<entry>')"
t "admin : filtre sur un tag réservé" 1 "$(adm "$B/?searchtags=.lang-en" | grep -c '<article')"
has "admin : tags réservés affichés à part" 'class="tag hid"' "$(adm "$B/?searchtags=capteur")"
hasnt "visiteur : aucun tag réservé sur la fiche" 'lang-en\|a-verifier\|tag hid' "$R"
hasnt "visiteur : aucun tag réservé dans le nuage ni les flux" 'lang-en\|a-verifier' "$(anon "$B/tags/cloud")$(anon "$B/feed/atom")$(anon "$B/feed/rss")"
has "admin : tags réservés présents dans le nuage" '.lang-en' "$(adm "$B/tags/cloud")"

hasnt "pictogramme IA caché aux visiteurs" 'aimark' "$R"
has "pictogramme IA visible une fois connecté" 'class="aimark"' "$(adm "$B/?searchtags=capteur")"
hasnt "tag marqueur absent du nuage public" 'ia-review' "$(anon "$B/tags/cloud")"
hasnt "tag marqueur absent des flux" 'ia-review' "$(anon "$B/feed/atom")$(anon "$B/feed/rss")"

# ---------- bouton « Proposer une description » ----------
has "bouton présent dans le formulaire" 'name="suggest"' "$(adm "$B/admin/shaare")"
N0="$(sql 'SELECT COUNT(*) FROM links')"
sug() { adm -d "csrf=$G&suggest=1" --data-urlencode "url=$1" --data-urlencode "description=ma note" -d 'title=' "$B/admin/shaare"; }
has "adresse interne refusée (localhost)" 'adresse interne' "$(sug "$B/")"
has "adresse interne refusée (métadonnées cloud)" 'adresse interne' "$(sug 'http://169.254.169.254/latest/meta-data/')"
has "adresse interne refusée (réseau privé)" 'adresse interne' "$(sug 'http://192.168.1.1/')"
has "adresse invalide signalée" 'adresse http' "$(sug 'javascript:alert(1)')"
has "le texte déjà saisi est conservé en cas d'échec" '>ma note</textarea>' "$(sug 'http://10.0.0.1/')"
t "proposer n'enregistre rien" "$N0" "$(sql 'SELECT COUNT(*) FROM links')"
t "proposer : réservé à l'admin" 303 "$(code anon -d "csrf=$(anon "$B/login" | tok)&suggest=1&url=https://example.org/" "$B/admin/shaare")"
t "proposer : jeton exigé" 403 "$(code adm -d 'suggest=1&url=https://example.org/' "$B/admin/shaare")"
PM() { php -r 'require "app/lib.php"; require "app/checker.php"; $r=parse_page_meta(stream_get_contents(STDIN), $argv[1] ?? ""); echo $r["title"],"|",$r["desc"];' "${1:-}"; }
t "og:description préférée" "Titre OG|Résumé OG & co" "$(printf '<html><head><title>Titre page</title><meta name="description" content="Résumé meta"><meta property="og:title" content="Titre OG"><meta content="R&eacute;sum&eacute; OG &amp; co" property="og:description"></head>' | PM)"
t "meta description à défaut" "Titre page|Résumé meta" "$(printf '<title> Titre\n page </title><META NAME="Description" CONTENT="Résumé meta">' | PM)"
t "page sans description" "T|" "$(printf '<title>T</title><p>texte</p>' | PM)"
t "balises et scripts neutralisés" "x|alert(1) gras" "$(printf '<title>x</title><meta name="description" content="&lt;script&gt;alert(1)&lt;/script&gt; &lt;b&gt;gras&lt;/b&gt;">' | PM)"
t "encodage latin-1 converti" "é|café" "$(printf '<title>\xe9</title><meta name="description" content="caf\xe9">' | PM 'text/html; charset=ISO-8859-1')"

# ---------- import étendu : liens et redirections de tags ----------
LP="$(sql "SELECT shorturl FROM links WHERE title='Lien public'")"
printf '{"links":[{"shorturl":"%s","url":"https://example.org/public","title":"Lien public","description":"Revue","tags":["nouveau-nom",".ia-review"],"private":false,"created":"2026-01-01T10:00:00+01:00"}],"tag_redirects":{"Beta":"nouveau-nom","livre":"nouveau-nom","fantome":"inexistant","nouveau-nom":"nouveau-nom"}}' "$LP" > "$TMP/etendu.json"
R="$(adm -F "csrf=$G" -F "file=@$TMP/etendu.json" "$B/admin/import")"
has "import étendu : lien mis à jour" '0 ajoutés, 1 mis à jour' "$R"
has "import étendu : une seule redirection valable" '1 redirection de tags' "$R"
t "import étendu : permalien inchangé" "$LP" "$(sql "SELECT shorturl FROM links WHERE title='Lien public'")"
t "import étendu : nouveaux tags" "nouveau-nom .ia-review" "$(sql "SELECT tags FROM links WHERE title='Lien public'")"
t "import étendu : ancien tag redirigé" "/?searchtags=nouveau-nom" "$(loc '/?searchtags=Beta')"
t "import étendu : tag encore utilisé non redirigé" 200 "$(code anon "$B/?searchtags=livre")"
t "import étendu : cible inexistante refusée" 0 "$(sql "SELECT COUNT(*) FROM tag_redirect WHERE old='fantome'")"

# ---------- un seul script ----------
t "site.js servi" 200 "$(code anon "$B/site.js")"; t "anciens scripts absents" "404404" "$(code anon "$B/theme.js")$(code anon "$B/close.js")"
BK="$(adm -d "csrf=$G&source=bookmarklet" --data-urlencode 'url=https://example.org/depuis-bookmarklet' -d 'title=Bookmarklet' "$B/admin/shaare")"
has "bookmarklet : la fenêtre se ferme" '<html lang="fr" data-close>' "$BK"; hasnt "bookmarklet : aucun script dans le corps" '<body.*<script' "$BK"
hasnt "page ordinaire : pas de fermeture" 'data-close' "$(anon "$B/")"

# ---------- ouvrir dans un nouvel onglet (option) ----------
adm -o /dev/null -d "csrf=$G" --data-urlencode 'url=https://example.org/nt' -d 'title=Onglet' "$B/admin/shaare"
hasnt "par défaut : pas de target _blank" 'target="_blank"' "$(anon "$B/?searchterm=Onglet")"
adm -o /dev/null -d "csrf=$(adm "$B/admin/settings" | tok)&title=Test&base_url=$B&timezone=Europe/Brussels&per_page=20&username=moi&links_new_tab=1" "$B/admin/settings"
has "option activée : target _blank + noopener" 'target="_blank" rel="noopener noreferrer"' "$(anon "$B/?searchterm=Onglet")"
hasnt "note interne : pas de nouvel onglet" 'shaare/[A-Za-z0-9_-]*" target="_blank"' "$(anon "$B/?notes=1")"
has "thème en icônes dans l'en-tête" 'class="theme" role="group"' "$(anon "$B/")"
has "champ Tags marqué pour les bulles" 'name="tags"[^>]*data-tags' "$(adm "$B/admin/shaare")"
has "aide sur les tags réservés" 'reste visible de vous seul' "$(adm "$B/admin/shaare")"
adm -o /dev/null -d "csrf=$(adm "$B/admin/settings" | tok)&title=Test&base_url=$B&timezone=Europe/Brussels&per_page=20&username=moi&links_new_tab=0" "$B/admin/settings"

# ---------- sous-dossier ----------
t "préfixe de sous-dossier exact" "/liensfoo/x" "$(php -r '$_SERVER["REQUEST_URI"]="/liensfoo/x"; require "app/lib.php"; echo req_path("/liens");')"
t "préfixe de sous-dossier retiré" "/x" "$(php -r '$_SERVER["REQUEST_URI"]="/liens/x"; require "app/lib.php"; echo req_path("/liens");')"

# ---------- contrôle des liens : pas d'accès au réseau interne ----------
R="$(php -r 'require "app/lib.php"; require "app/checker.php"; foreach(["127.0.0.1","10.0.0.1","192.168.1.1","172.16.0.1","169.254.169.254","100.64.0.1","0.0.0.0","::1","fe80::1","fc00::1","::ffff:127.0.0.1","::ffff:10.0.0.1","224.0.0.1"] as $ip) if(ip_is_public($ip)) echo "$ip "; foreach(["8.8.8.8","2606:4700:4700::1111"] as $ip) if(!ip_is_public($ip)) echo "!$ip ";')"
t "adresses internes refusées, publiques acceptées" "" "$R"
t "nom local refusé" "private" "$(php -r 'require "app/lib.php"; require "app/checker.php"; echo resolve_public("localhost", false)[1];')"

# ---------- journal du serveur ----------
t "aucune erreur PHP dans le journal" 0 "$(grep -ci 'fatal\|warning\|deprecated\|notice:' "$TMP/server.log")"

echo "$ok réussis, $ko échecs"
[ "$ko" = 0 ]
