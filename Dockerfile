FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libcurl4-openssl-dev libxml2-dev \
    && docker-php-ext-install pdo_mysql curl soap \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY . /app
COPY docker-apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite
