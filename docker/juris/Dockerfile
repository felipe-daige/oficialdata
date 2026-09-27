# API do nó de jurisprudência — spec: docs/produtos/jurisprudencia/README.md
FROM node:22-bookworm-slim

ENV NODE_ENV=production \
    TZ=America/Sao_Paulo

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
COPY sql ./sql
COPY src ./src

USER node
EXPOSE 8080
CMD ["node", "src/servidor.js"]
