# pdo_mysql — база; pdo_sqlite (есть в образе) нужен только
# bin/sqlite-to-mysql.php для переезда со старой базы.
# Версия зафиксирована: плавающий тег молча живёт годами со старыми дырами.
FROM php:8.3-fpm-alpine

# ffmpeg — записи носителей и синтез приводятся к mp3 моно с выравниванием
# громкости: из iPhone приходит m4a, из Android — webm, и без приведения часть
# записей не играла бы на другой платформе.
RUN apk add --no-cache ffmpeg \
    && docker-php-ext-install pdo_mysql

COPY docker/php.ini /usr/local/etc/php/conf.d/arab.ini

WORKDIR /app
