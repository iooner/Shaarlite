# Shaarlite sous Docker — PHP + Apache, SQLite, mod_rewrite.
# Build : docker build -t shaarlite .
# Run   : docker run -p 8080:80 -v shaarlite-data:/var/www/html/data shaarlite
# (plus simple : docker compose up -d)
#
# Note : ce fichier et docker-compose.yml sont exclus de l'archive de release ;
# ils ne font pas partie d'une installation classique et ne sont pas touchés par
# la mise à jour en un clic (sous Docker, on met à jour en reconstruisant l'image).
FROM php:8.3-apache

RUN docker-php-ext-install pdo_sqlite \
    && a2enmod rewrite \
    && sed -ri 's!AllowOverride None!AllowOverride All!' /etc/apache2/apache2.conf \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

COPY . /var/www/html/

# Le dossier des données doit être inscriptible par le serveur web ; le reste non.
RUN rm -rf /var/www/html/.git /var/www/html/.github /var/www/html/tests \
           /var/www/html/Dockerfile /var/www/html/docker-compose.yml /var/www/html/.dockerignore \
    && mkdir -p /var/www/html/data \
    && chown -R www-data:www-data /var/www/html/data

EXPOSE 80
