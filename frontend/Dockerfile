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
# Serve o dist na raiz; o nginx-main tira o prefixo (/financial-bot/) antes de repassar.
FROM nginx:alpine AS production
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
