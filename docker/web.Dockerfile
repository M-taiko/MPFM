FROM node:24-alpine AS assets
WORKDIR /src
COPY package*.json ./
RUN npm ci --ignore-scripts
COPY . .
RUN npm run build
FROM nginx:stable-alpine
COPY public /var/www/html/public
COPY --from=assets /src/public/assets /var/www/html/public/assets
COPY --from=assets /src/public/build /var/www/html/public/build
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
RUN rm -f /var/www/html/public/hot
