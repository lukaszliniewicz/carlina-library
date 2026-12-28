# Carlina Library as an application of its own (ADR-0211): WordPress, the plugin, the theme and the
# programs they use, sealed. A new version of any of them is a new image.
#
#   docker build -t carlina-library --build-context packages=dist container
#
# `packages` holds free-library.zip and carlina-library-app.zip, as `npm run zip` and
# `npm run zip:theme` make them.

FROM wordpress:7.2.0-php8.4-apache@sha256:0e2cddfaa14243973d6954a01d82f73e6c493cb350b4458a1a9230694118b311 AS base

FROM base AS parts
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=packages free-library.zip carlina-library-app.zip /packages/
RUN unzip -q /packages/free-library.zip -d /packages && unzip -q /packages/carlina-library-app.zip -d /packages
# WordPress's own words in the languages the Library speaks.
ARG WP_LANGUAGES="de_DE_formal en_GB hi_IN hu_HU ja nl_NL pl_PL"
RUN set -eu; \
    version="$(sed -n "s/^\$wp_version = '\(.*\)';/\1/p" /usr/src/wordpress/wp-includes/version.php)"; \
    mkdir /languages; \
    for language in $WP_LANGUAGES; do \
        curl -fsSL --retry 3 -o /tmp/language.zip "https://downloads.wordpress.org/translation/core/$version/$language.zip" \
            || { echo "WordPress $version has no language pack $language" >&2; exit 1; }; \
        unzip -q -o /tmp/language.zip -d /languages; \
    done
RUN curl -fsSL --retry 3 -o /usr/local/bin/wp https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar \
    && echo 'ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c  /usr/local/bin/wp' | sha256sum --check \
    && chmod 755 /usr/local/bin/wp

FROM base
# Poppler reads PDFs, cwebp makes light covers, the database client makes and reads backups.
RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client poppler-utils webp \
    && rm -rf /var/lib/apt/lists/*

# WordPress without the plugins and themes it brings along. Nothing here belongs to the web server.
# Not in /var/www/html: the base image declares that as a volume, and Compose hands such a volume on
# to the next container, so an update would go on running the old program.
RUN mv /usr/src/wordpress /srv/library \
    && rm -rf /srv/library/wp-config-docker.php /srv/library/wp-content/plugins/* /srv/library/wp-content/themes/* \
    && chown -R root:root /srv/library
WORKDIR /srv/library
COPY --from=parts /packages/free-library /srv/library/wp-content/plugins/free-library
COPY --from=parts /packages/carlina-library-app /srv/library/wp-content/themes/carlina-library-app
COPY --from=parts /languages /srv/library/wp-content/languages
COPY --from=parts /usr/local/bin/wp /usr/local/bin/wp
COPY mu-plugins /srv/library/wp-content/mu-plugins
COPY etc/configuration.php /srv/library/wp-config.php
COPY etc/php.ini /usr/local/etc/php/conf.d/zz-library.ini
COPY etc/apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod -q headers
COPY bin/library /usr/local/bin/library

# What is kept: public files, and everything else (keys, private files, copies made before an update).
RUN install -d -o www-data -g www-data -m 755 /srv/library/wp-content/uploads \
    && install -d -o www-data -g www-data -m 700 /var/lib/library \
    && install -d -m 755 /books \
    && chown -R www-data:www-data /var/run/apache2 /var/log/apache2 /var/lock/apache2
VOLUME ["/srv/library/wp-content/uploads", "/var/lib/library"]

USER www-data
ENTRYPOINT ["library"]
CMD ["start"]
# A first start or an update may take minutes on a small machine.
HEALTHCHECK --interval=30s --timeout=10s --start-period=900s --start-interval=3s CMD ["library", "healthy"]
