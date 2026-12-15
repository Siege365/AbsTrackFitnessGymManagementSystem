# Use official PHP with Apache
FROM php:8.2-apache

# Install required system packages and PHP extensions (including gd for DomPDF)
RUN apt-get update && apt-get install -y \
    git unzip zip curl \
    libpq-dev libzip-dev libsqlite3-dev \
    libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql pdo_pgsql pdo_sqlite zip gd \
    && rm -rf /var/lib/apt/lists/*

# Install Node.js 20 (needed to build Vite/Tailwind frontend assets)
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && rm -rf /var/lib/apt/lists/*

# Enable apache mod_rewrite (needed for Laravel)
RUN a2enmod rewrite

# Set working directory
WORKDIR /var/www/html

# Copy app code
COPY . /var/www/html

# Set apache DocumentRoot to public and default listen port (overridden dynamically by $PORT in start.sh)
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf \
    && sed -i 's/80/10000/g' /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|g' /etc/apache2/sites-available/000-default.conf

# Add Directory configuration to allow .htaccess overrides for Laravel routing (disable directory listing)
RUN printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' >> /etc/apache2/sites-available/000-default.conf

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install Laravel PHP dependencies (production only)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Install npm dependencies, build Vite assets, and prune node_modules to keep image small
RUN (npm ci || npm install) && npm run build && rm -rf node_modules

# Copy .env.example to .env if no .env is present and enforce safe production defaults
# (Railway/Render/host environment variables always take precedence at runtime)
RUN cp -n .env.example .env \
    && sed -i 's/^APP_ENV=.*/APP_ENV=production/' .env \
    && sed -i 's/^APP_DEBUG=.*/APP_DEBUG=false/' .env \
    && sed -i 's/^LOG_STACK=.*/LOG_STACK=stderr/' .env

# Create SQLite database file if using SQLite (fallback)
RUN mkdir -p /var/www/html/database \
    && touch /var/www/html/database/database.sqlite

# Create storage symlink
RUN php artisan storage:link --force --env=production 2>/dev/null || php artisan storage:link --force

# Create uploads directory and set permissions
RUN mkdir -p /var/www/html/storage/app/public/uploads \
    && chown -R www-data:www-data /var/www/html/storage/app/public/uploads \
    && chmod -R 775 /var/www/html/storage/app/public/uploads

# Set permissions for storage, database, and bootstrap cache
RUN chown -R www-data:www-data \
    /var/www/html/storage \
    /var/www/html/bootstrap/cache \
    /var/www/html/database \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Default port (Railway dynamically supplies $PORT at runtime)
EXPOSE 10000

# Copy startup script, normalize Windows CRLF endings, and make executable
COPY start.sh /start.sh
RUN sed -i 's/\r$//' /start.sh && chmod +x /start.sh

# Run migrations and start Apache
CMD ["/start.sh"]
