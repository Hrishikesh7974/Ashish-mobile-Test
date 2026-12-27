FROM php:8.2-apache

# Apache rewrite enable karne ke liye (optional but useful)
RUN a2enmod rewrite

# Apni sari files server folder mein copy karein
COPY . /var/www/html/

# Folder ko write permission dein (products.json wagera save karne ke liye)
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 80
