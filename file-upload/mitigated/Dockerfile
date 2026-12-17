FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd \
    && rm -rf /var/lib/apt/lists/*

COPY uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY apache-lab.conf /etc/apache2/conf-available/zz-lab.conf
RUN a2enconf zz-lab

RUN printf 'CWE-434-LAB-MARKER: isolated-file-upload-container\n' > /var/www/lab-marker.txt \
    && chown root:root /var/www/lab-marker.txt \
    && chmod 0644 /var/www/lab-marker.txt

COPY src/ /var/www/html/
RUN chown -R root:root /var/www/html \
    && find /var/www/html -type d -exec chmod 0755 {} + \
    && find /var/www/html -type f -exec chmod 0644 {} + \
    && mkdir -p /var/www/uploads \
    && chown www-data:www-data /var/www/uploads \
    && chmod 0750 /var/www/uploads

EXPOSE 80
