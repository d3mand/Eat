FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql && a2enmod headers
COPY . /var/www/app
RUN sed -ri 's#/var/www/html#/var/www/app/public_html#' /etc/apache2/sites-available/000-default.conf
CMD ["sh", "/var/www/app/start.sh"]
