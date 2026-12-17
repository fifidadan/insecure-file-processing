FROM php:8.3-apache-bookworm

COPY uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY apache-lab.conf /etc/apache2/conf-available/lab.conf
RUN a2enconf lab

RUN printf 'CWE-434-LAB-MARKER: isolated-file-upload-container\n' > /var/www/lab-marker.txt \
    && chown root:root /var/www/lab-marker.txt \
    && chmod 0644 /var/www/lab-marker.txt

COPY src/ /var/www/html/
RUN chown -R root:root /var/www/html \
    && find /var/www/html -type d -exec chmod 0755 {} + \
    && find /var/www/html -type f -exec chmod 0644 {} + \
    && mkdir -p /var/www/html/uploads \
    && chown www-data:www-data /var/www/html/uploads \
    && chmod 0755 /var/www/html/uploads

EXPOSE 80
