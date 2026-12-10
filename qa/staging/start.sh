#!/bin/sh
set -eu
case "${BRENDY_QA_PORT:-}" in ''|*[!0-9]*) exit 2;; esac
sed -i "s/^Listen 80$/Listen ${BRENDY_QA_PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${BRENDY_QA_PORT}>/" /etc/apache2/sites-available/000-default.conf
exec docker-php-entrypoint "$@"
