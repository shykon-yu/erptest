FROM php:8.2-fpm

#RUN sed -i 's/deb.debian.org/mirrors.aliyun.com/g' /etc/apt/sources.list.d/debian.sources

# 安装系统依赖 (适配 Debian Trixie / ARM64)
RUN apt-get update && apt-get install -y \
    git curl zip unzip \
    libpng-dev libjpeg62-turbo-dev libfreetype-dev \
    libzip-dev libicu-dev libonig-dev linux-headers-arm64 \
    && rm -rf /var/lib/apt/lists/*

# 安装 PHP 扩展
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql mbstring exif pcntl bcmath gd intl zip opcache

# 安装 Redis 扩展 (使用 pecl)
RUN pecl install redis \
    && docker-php-ext-enable redis

# 配置 OPcache
RUN echo "opcache.enable=1" > /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.memory_consumption=256" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.validate_timestamps=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.revalidate_freq=0" >> /usr/local/etc/php/conf.d/opcache.ini

# 安装 Composer 并设置阿里云源
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer
RUN composer config -g repo.packagist composer https://mirrors.aliyun.com/composer/

WORKDIR /var/www/html

# 注意：此处不再执行 chown，改由 entrypoint 或 compose 启动命令处理
# USER www-data 也建议移至 entrypoint 脚本中动态切换
