FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg-dev \
 && docker-php-ext-configure gd --with-jpeg \
 && docker-php-ext-install -j2 mysqli zip gd \
 && a2enmod rewrite \
 && rm -rf /var/lib/apt/lists/*
RUN printf '<Directory /var/www/html>\nAllowOverride All\nRequire all granted\nOptions FollowSymLinks\n</Directory>\n' > /etc/apache2/conf-available/brendy.conf \
 && a2enconf brendy \
 && printf 'upload_max_filesize=24M\npost_max_size=26M\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/brendy-qa.ini
COPY --chown=www-data:www-data site/ /var/www/html/
RUN chown www-data:www-data /var/www/html
COPY mail-capture.php /usr/local/lib/brendy-qa-mail.php
RUN install -d -m 0700 -o www-data -g www-data /var/lib/brendy-qa-mail /var/lib/brendy-qa-backups \
 && printf 'sendmail_path="/usr/local/bin/php /usr/local/lib/brendy-qa-mail.php"\n' > /usr/local/etc/php/conf.d/brendy-qa-mail.ini
COPY start.sh /usr/local/bin/brendy-qa-start
RUN chmod 755 /usr/local/bin/brendy-qa-start
ENTRYPOINT ["brendy-qa-start"]
CMD ["apache2-foreground"]
