FROM php:8.2-apache
COPY build/ /var/www/html/
EXPOSE 80
