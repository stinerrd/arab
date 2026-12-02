# pdo_sqlite в официальном образе уже есть, своих расширений не нужно.
# Версия зафиксирована: плавающий тег молча живёт годами со старыми дырами.
FROM php:8.3-fpm-alpine

COPY docker/php.ini /usr/local/etc/php/conf.d/arab.ini

WORKDIR /app
