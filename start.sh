#!/bin/sh
set -e
php /var/www/app/init-db.php
a2dismod -f mpm_event mpm_worker >/dev/null 2>&1 || true
a2enmod mpm_prefork >/dev/null 2>&1
sed -ri "s/^Listen 80$/Listen ${PORT:-80}/" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT:-80}>/" /etc/apache2/sites-available/000-default.conf
exec apache2-foreground
