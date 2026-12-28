FROM php:8.2-apache

# Extra MPM modules disable karke sirf mpm_prefork enable karein
RUN a2dismod mpm_event mpm_worker 2>/dev/null || true \
    && a2enmod mpm_prefork rewrite

# Apni website files copy karein
COPY . /var/www/html/

# Permissions set karein (JSON/uploads write karne ke liye)
RUN chown -R www-data:www-data /var/www/html

# Apache port 80 par chalega
EXPOSE 80
