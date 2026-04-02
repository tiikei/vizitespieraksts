FROM node:20-alpine AS frontend-builder
WORKDIR /app/frontend
COPY frontend/package*.json ./
RUN npm install
COPY frontend/ ./
RUN npm run build

FROM php:8.2-apache
RUN docker-php-ext-install pdo pdo_mysql
RUN a2enmod rewrite headers
WORKDIR /var/www/html
COPY backend/ /var/www/html/
COPY --from=frontend-builder /app/frontend/dist/ /var/www/html/
RUN chown -R www-data:www-data /var/www/html
