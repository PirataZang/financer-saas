# Stage 1: Base image
FROM node:20-alpine AS base
WORKDIR /app
COPY package*.json ./
RUN npm install

# Stage 2: Development image
FROM base AS development
COPY . .
EXPOSE 5174
CMD ["npm", "run", "dev"]

# Stage 3: Build image
# VITE_* são lidas no build (ficam no bundle): mudou o valor, rebuild da imagem.
FROM base AS build
ARG VITE_API_URL=/api
ARG VITE_BASE_PATH=/
ENV VITE_API_URL=$VITE_API_URL \
    VITE_BASE_PATH=$VITE_BASE_PATH
COPY . .
RUN npm run build

# Stage 4: Production image
# Serve o dist na raiz; o nginx-main repassa https://financial-saas.igorfronza.dev.br para cá.
# nginx-unprivileged: roda como usuário nginx (uid 101) na 8080, sem root nem capabilities.
FROM nginxinc/nginx-unprivileged:1-alpine AS production
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY security-headers.conf /etc/nginx/conf.d/security-headers.inc
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 8080
CMD ["nginx", "-g", "daemon off;"]
