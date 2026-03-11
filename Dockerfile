FROM php:8.2-apache

# Enable Apache modules
RUN a2enmod rewrite

# Set working directory
WORKDIR /var/www/html

# Copy all files
COPY . /var/www/html/

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod 666 /var/www/html/*.json \
    && chmod 666 /var/www/html/*.csv \
    && chmod 777 /var/www/html/backups/

# Configure Apache to use index.php as default
RUN sed -i 's/DirectoryIndex index.html/DirectoryIndex index.php index.html/' /etc/apache2/mods-enabled/dir.conf

# Expose port 10000 (Render uses this)
EXPOSE 10000

# Use Render's PORT environment variable
CMD sed -i "s/80/${PORT:-10000}/g" /etc/apache2/ports.conf && apache2-foreground
