# syntax=docker/dockerfile:1.7
FROM wordpress:6.9-php8.2-apache@sha256:29a3af5db27d8c1716367575280bbf449cd231ced707daf8ce411895c042ed76

# WordPress.org publishes SHA-1 81b3c1939dfbf0e18acb64b1284e217786b3f5d3
# for this archive. The matching download's SHA-256 is enforced by BuildKit.
ADD --checksum=sha256:9324ca095ff3e51b4a9ab11c01d6fc94fb6eb65a010a3387092153370142187f \
  https://wordpress.org/wordpress-6.9.6.tar.gz /tmp/wordpress-6.9.6.tar.gz

RUN set -eux; \
  tar -xzf /tmp/wordpress-6.9.6.tar.gz -C /tmp; \
  php -r 'require "/tmp/wordpress/wp-includes/version.php"; exit("6.9.6" === $wp_version ? 0 : 1);'; \
  test -f /usr/src/wordpress/wp-config-docker.php; \
  test -f /usr/src/wordpress/.htaccess; \
  cp /usr/src/wordpress/wp-config-docker.php /tmp/wp-config-docker.php; \
  cp /usr/src/wordpress/.htaccess /tmp/wordpress.htaccess; \
  test -f /usr/src/wordpress/wp-includes/version.php; \
  rm -rf /usr/src/wordpress; \
  mv /tmp/wordpress /usr/src/wordpress; \
  mv /tmp/wp-config-docker.php /usr/src/wordpress/wp-config-docker.php; \
  mv /tmp/wordpress.htaccess /usr/src/wordpress/.htaccess; \
  chown -R www-data:www-data /usr/src/wordpress; \
  rm -f /tmp/wordpress-6.9.6.tar.gz
