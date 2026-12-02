# pdo_sqlite в официальном образе уже есть.
# Версия зафиксирована: плавающий тег молча живёт годами со старыми дырами.
FROM php:8.3-fpm-alpine

# ffmpeg — записи носителей и синтез приводятся к mp3 моно с выравниванием
# громкости: из iPhone приходит m4a, из Android — webm, и без приведения часть
# записей не играла бы на другой платформе.
RUN apk add --no-cache ffmpeg

COPY docker/php.ini /usr/local/etc/php/conf.d/arab.ini

WORKDIR /app
