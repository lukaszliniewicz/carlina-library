ARG CLI_BASE
ARG WORDPRESS_BASE
FROM ${CLI_BASE} AS wpcli
FROM ${WORDPRESS_BASE}
RUN docker-php-ext-install pdo_mysql
RUN install -d -o 33 -g 33 -m 0750 /run/mcp-editor-runtime \
    && printf '%s\n' 'sendmail_path = /bin/false' > /usr/local/etc/php/conf.d/zz-mcp-editor-no-mail.ini
COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp
